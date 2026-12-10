<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import AppHeader from './AppHeader.vue';
import MonitoringChart from './MonitoringChart.vue';

type MonitoringSnapshot = {
    cpuPercent: number | null;
    memoryPercent: number | null;
    receivedAt: string | null;
    receiving: boolean;
    history: Array<{ timestamp: number; cpuPercent: number; memoryPercent: number }>;
    historyEnd: number;
};

const props = defineProps<MonitoringSnapshot & {
    csrfToken: string;
    server: { id: number; name: string; host: string };
    snapshotPath: string;
    hasToken: boolean;
    newToken: string | null;
    endpoint: string;
    endpointPath: string;
}>();

const snapshot = ref<MonitoringSnapshot>({
    cpuPercent: props.cpuPercent,
    memoryPercent: props.memoryPercent,
    receivedAt: props.receivedAt,
    receiving: props.receiving,
    history: props.history,
    historyEnd: props.historyEnd,
});
const refreshProblem = ref<'connection' | 'session' | null>(null);
let refreshTimer: number | undefined;
let activeRequest: AbortController | undefined;

async function refreshMetrics() {
    if (document.hidden || activeRequest || refreshProblem.value === 'session') return;

    const request = new AbortController();
    activeRequest = request;
    const timeout = window.setTimeout(() => request.abort(), 10_000);

    try {
        const response = await fetch(props.snapshotPath, {
            headers: { Accept: 'application/json' },
            signal: request.signal,
        });

        if (response.status === 401) {
            refreshProblem.value = 'session';
            window.clearInterval(refreshTimer);
            return;
        }

        if (!response.ok) throw new Error('Unable to refresh monitoring metrics');

        snapshot.value = await response.json();
        refreshProblem.value = null;
    } catch {
        refreshProblem.value = 'connection';
    } finally {
        window.clearTimeout(timeout);
        activeRequest = undefined;
    }
}

onMounted(() => {
    refreshTimer = window.setInterval(refreshMetrics, 30_000);
    document.addEventListener('visibilitychange', refreshMetrics);
});

onUnmounted(() => {
    window.clearInterval(refreshTimer);
    document.removeEventListener('visibilitychange', refreshMetrics);
    activeRequest?.abort();
});

const formatPercent = (value: number | null) => value === null ? '—' : `${value.toFixed(1)}%`;
const formatDate = (value: string) => new Date(value).toLocaleString('ja-JP');
</script>

<template>
    <AppHeader :csrf-token="csrfToken" current="servers" />

    <main class="dashboard monitoring">
        <a href="/servers">サーバー一覧に戻る</a>
        <h1>{{ server.name }} の監視</h1>
        <p class="empty">{{ server.host }}</p>

        <section class="panel" aria-labelledby="metrics-heading">
            <h2 id="metrics-heading">最新の測定値</h2>
            <p :class="{ error: snapshot.receivedAt && !snapshot.receiving }" role="status">
                {{ snapshot.receivedAt ? (snapshot.receiving ? '受信中' : '受信途絶') : '監視データはまだ届いていません。' }}
            </p>
            <dl class="metrics">
                <div><dt>CPU使用率</dt><dd>{{ formatPercent(snapshot.cpuPercent) }}</dd></div>
                <div><dt>メモリ使用率</dt><dd>{{ formatPercent(snapshot.memoryPercent) }}</dd></div>
                <div>
                    <dt>最終受信</dt>
                    <dd><time v-if="snapshot.receivedAt" :datetime="snapshot.receivedAt">{{ formatDate(snapshot.receivedAt) }}</time><span v-else>—</span></dd>
                </div>
            </dl>
            <p v-if="refreshProblem === 'session'" class="error" role="status">
                セッションの有効期限が切れました。<a href="/login">ログイン</a>してください。
            </p>
            <p v-else-if="refreshProblem === 'connection'" class="error" role="status">
                最新の測定値を取得できません。自動で再試行します。
            </p>
        </section>

        <section class="panel monitoring-history" aria-labelledby="history-heading">
            <h2 id="history-heading">直近1時間の使用率</h2>
            <p v-if="snapshot.history.length === 0" class="empty">この時間帯の測定値はありません。</p>
            <template v-else>
                <MonitoringChart label="CPU使用率" metric="cpuPercent" color="#9ddbc2" :end="snapshot.historyEnd" :points="snapshot.history" />
                <MonitoringChart label="メモリ使用率" metric="memoryPercent" color="#9cc8f0" :end="snapshot.historyEnd" :points="snapshot.history" />
            </template>
        </section>

        <section class="panel" aria-labelledby="agent-heading">
            <h2 id="agent-heading">エージェント設定</h2>
            <p v-if="endpoint.startsWith('https://')">送信先 <code>{{ endpoint }}</code></p>
            <p v-else>VMから到達できるargusのHTTPS URLに <code>{{ endpointPath }}</code> を付けて送信先に設定します。</p>
            <template v-if="newToken">
                <p>このトークンをエージェントの設定に保存してください。この画面でのみ表示されます。</p>
                <code class="monitoring-token">{{ newToken }}</code>
            </template>
            <form v-else :action="`/servers/${server.id}/monitoring/token`" method="post">
                <input type="hidden" name="_token" :value="csrfToken">
                <p v-if="hasToken">再発行すると、現在のトークンはすぐに無効になります。</p>
                <button type="submit">{{ hasToken ? 'トークンを再発行' : 'トークンを発行' }}</button>
            </form>
        </section>
    </main>
</template>
