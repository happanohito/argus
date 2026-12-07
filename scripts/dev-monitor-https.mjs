import { spawn, spawnSync } from 'node:child_process';
import { X509Certificate } from 'node:crypto';
import { copyFileSync, existsSync, mkdirSync, readFileSync } from 'node:fs';
import http from 'node:http';
import https from 'node:https';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('..', import.meta.url));
const state = join(process.env.XDG_STATE_HOME || join(homedir(), '.local', 'state'), 'argus-monitoring');
const certificate = join(state, 'argus-monitoring.crt');
const key = join(state, 'argus-monitoring.key');
const publicCopy = join(root, 'storage/app/private/argus-monitoring.crt');
const host = '127.0.0.1';
const httpsPort = 8443;
const appPort = 18445;

mkdirSync(state, { recursive: true, mode: 0o700 });
if (!existsSync(key) || !existsSync(certificate)
    || Date.parse(new X509Certificate(readFileSync(certificate)).validTo) <= Date.now()) {
    const openssl = spawnSync('openssl', [
        'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '7',
        '-subj', `/CN=${host}`, '-addext', `subjectAltName=IP:${host}`,
        '-keyout', key, '-out', certificate,
    ], { encoding: 'utf8' });
    if (openssl.error || openssl.status !== 0) {
        throw new Error('Unable to generate an HTTPS certificate with OpenSSL', { cause: openssl.error ?? openssl.stderr });
    }
}
copyFileSync(certificate, publicCopy);

const server = https.createServer({ key: readFileSync(key), cert: readFileSync(certificate) }, (request, response) => {
    if (request.method !== 'POST' || !/^\/api\/servers\/\d+\/metrics$/.test(request.url ?? '')) {
        response.writeHead(404).end();
        return;
    }
    const length = Number(request.headers['content-length']);
    if (!Number.isInteger(length) || length < 1 || length > 4096) {
        response.writeHead(400).end();
        return;
    }

    const upstream = http.request({
        hostname: host,
        port: appPort,
        path: request.url,
        method: 'POST',
        headers: {
            authorization: request.headers.authorization ?? '',
            accept: 'application/json',
            'content-type': request.headers['content-type'] ?? 'application/json',
            'content-length': length,
            'x-forwarded-proto': 'https',
        },
    }, (result) => {
        response.writeHead(result.statusCode, result.headers);
        result.pipe(response);
    });
    upstream.on('error', () => {
        if (!response.headersSent) response.writeHead(502);
        response.end();
    });
    request.pipe(upstream);
});

const app = spawn('php', ['-S', `${host}:${appPort}`, '-t', 'public'], {
    cwd: root,
    env: { ...process.env, ARGUS_TRUSTED_PROXIES: host },
    stdio: 'inherit',
});
const stop = () => {
    server.close();
    server.closeAllConnections();
    app.kill();
};

process.once('SIGINT', stop);
process.once('SIGTERM', stop);
const fail = (error) => {
    console.error(error);
    process.exitCode = 1;
    stop();
};
app.on('error', fail);
app.on('exit', (code) => {
    if (code) process.exitCode = code;
    stop();
});
server.on('error', fail);
server.listen(httpsPort, host, () => {
    console.log(`HTTPS: https://${host}:${httpsPort}`);
    console.log(`Public certificate: ${publicCopy}`);
});
