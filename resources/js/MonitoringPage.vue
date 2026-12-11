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
    canAdminister: boolean;
    server: { id: number; name: string; host?: string };
    snapshotPath: string;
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
let sessionRetryAt = 0;
let refreshTimer: number | undefined;
let activeRequest: AbortController | undefined;

async function refreshMetrics() {
    if (document.hidden || activeRequest) return;

    const request = new AbortController();
    activeRequest = request;
    const timeout = window.setTimeout(() => request.abort(), 10_000);

    try {
        const response = await fetch(props.snapshotPath, {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            signal: request.signal,
        });

        if (response.status === 401) {
            refreshProblem.value = 'session';
            sessionRetryAt = window.performance.now() + 30_000;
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
    refreshTimer = window.setInterval(() => {
        if (refreshProblem.value !== 'session' || window.performance.now() >= sessionRetryAt) {
            void refreshMetrics();
        }
    }, 5_000);
    document.addEventListener('visibilitychange', refreshMetrics);
    window.addEventListener('focus', refreshMetrics);
    window.addEventListener('online', refreshMetrics);
    window.addEventListener('pageshow', refreshMetrics);
    void refreshMetrics();
});

onUnmounted(() => {
    window.clearInterval(refreshTimer);
    document.removeEventListener('visibilitychange', refreshMetrics);
    window.removeEventListener('focus', refreshMetrics);
    window.removeEventListener('online', refreshMetrics);
    window.removeEventListener('pageshow', refreshMetrics);
    activeRequest?.abort();
});

const formatPercent = (value: number | null) => value === null ? '—' : `${value.toFixed(1)}%`;
const formatDate = (value: string) => new Date(value).toLocaleString('ja-JP');
</script>

<template>
    <AppHeader :csrf-token="csrfToken" current="servers" :can-administer="canAdminister" />

    <main class="dashboard monitoring">
        <nav class="monitoring-navigation" aria-label="サーバー">
            <a href="/servers">サーバー一覧に戻る</a>
            <a v-if="canAdminister" :href="`/servers/${server.id}/edit`">編集</a>
        </nav>
        <h1>{{ server.name }} の監視</h1>
        <p v-if="server.host" class="empty">{{ server.host }}</p>

        <section class="panel" aria-labelledby="metrics-heading">
            <h2 id="metrics-heading">最新の測定値</h2>
            <div role="status">
                <p v-if="refreshProblem === 'session'" class="error">
                    セッションの有効期限が切れました。<a href="/login">ログイン</a>してください。
                </p>
                <p v-else-if="refreshProblem === 'connection'" class="error">
                    最新の受信状況を確認できません。自動で再試行します。
                </p>
                <p v-else :class="{ error: snapshot.receivedAt && !snapshot.receiving }">
                    {{ snapshot.receivedAt ? (snapshot.receiving ? '受信中' : '受信途絶') : '監視データはまだ届いていません。' }}
                </p>
            </div>
            <p v-if="refreshProblem" class="empty">最後に取得できた測定値と履歴を表示しています。</p>
            <dl class="metrics">
                <div><dt>CPU使用率</dt><dd>{{ formatPercent(snapshot.cpuPercent) }}</dd></div>
                <div><dt>メモリ使用率</dt><dd>{{ formatPercent(snapshot.memoryPercent) }}</dd></div>
                <div>
                    <dt>最終受信</dt>
                    <dd><time v-if="snapshot.receivedAt" :datetime="snapshot.receivedAt">{{ formatDate(snapshot.receivedAt) }}</time><span v-else>—</span></dd>
                </div>
            </dl>
        </section>

        <section class="monitoring-history" aria-labelledby="history-heading">
            <h2 id="history-heading">直近1時間の使用率</h2>
            <p v-if="snapshot.history.length === 0 && (!snapshot.receivedAt || snapshot.receiving)" class="panel empty">
                この時間帯の測定値はありません。
            </p>
            <template v-else>
                <MonitoringChart
                    class="panel" label="CPU使用率" metric="cpuPercent" color="#9ddbc2"
                    :end="snapshot.historyEnd" :last-received-at="snapshot.receivedAt" :points="snapshot.history"
                />
                <MonitoringChart
                    class="panel" label="メモリ使用率" metric="memoryPercent" color="#9cc8f0"
                    :end="snapshot.historyEnd" :last-received-at="snapshot.receivedAt" :points="snapshot.history"
                />
            </template>
        </section>
    </main>
</template>
