<script setup lang="ts">
import AppHeader from './AppHeader.vue';
import MonitoringChart from './MonitoringChart.vue';

defineProps<{
    csrfToken: string;
    server: { id: number; name: string; host: string };
    cpuPercent: number | null;
    memoryPercent: number | null;
    receivedAt: string | null;
    receiving: boolean;
    history: Array<{ timestamp: number; cpuPercent: number; memoryPercent: number }>;
    historyEnd: number;
    hasToken: boolean;
    newToken: string | null;
    endpoint: string;
    endpointPath: string;
}>();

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
            <p :class="{ error: receivedAt && !receiving }">
                {{ receivedAt ? (receiving ? '受信中' : '受信途絶') : '監視データはまだ届いていません。' }}
            </p>
            <dl class="metrics">
                <div><dt>CPU使用率</dt><dd>{{ formatPercent(cpuPercent) }}</dd></div>
                <div><dt>メモリ使用率</dt><dd>{{ formatPercent(memoryPercent) }}</dd></div>
                <div>
                    <dt>最終受信</dt>
                    <dd><time v-if="receivedAt" :datetime="receivedAt">{{ formatDate(receivedAt) }}</time><span v-else>—</span></dd>
                </div>
            </dl>
            <a :href="`/servers/${server.id}/monitoring`">最新の状態に更新</a>
        </section>

        <section class="panel monitoring-history" aria-labelledby="history-heading">
            <h2 id="history-heading">直近1時間の使用率</h2>
            <p v-if="history.length === 0" class="empty">この時間帯の測定値はありません。</p>
            <template v-else>
                <MonitoringChart label="CPU使用率" metric="cpuPercent" color="#9ddbc2" :end="historyEnd" :points="history" />
                <MonitoringChart label="メモリ使用率" metric="memoryPercent" color="#9cc8f0" :end="historyEnd" :points="history" />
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
