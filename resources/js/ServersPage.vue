<script setup lang="ts">
import AppHeader from './AppHeader.vue';

defineProps<{
    csrfToken: string;
    canAdminister: boolean;
    servers: { id: number; name: string; host?: string; notes: string | null }[];
    status: string;
}>();
</script>

<template>
    <AppHeader :csrf-token="csrfToken" current="servers" :can-administer="canAdminister" />

    <main class="dashboard">
        <div class="server-list-toolbar">
            <h1 id="server-list-heading">サーバー一覧</h1>
            <a v-if="canAdminister" class="server-create-action" href="/servers/create">サーバーを登録</a>
        </div>
        <p v-if="status" class="status" role="status">{{ status }}</p>

        <section class="panel server-list" aria-labelledby="server-list-heading">
            <p v-if="!servers.length" class="empty">登録済みのサーバーはありません。</p>
            <div v-else class="table-scroll">
                <table aria-labelledby="server-list-heading">
                    <thead>
                        <tr>
                            <th scope="col">表示名</th>
                            <th v-if="canAdminister" scope="col">接続先</th>
                            <th scope="col">備考</th>
                            <th scope="col">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="server in servers" :key="server.id">
                            <th scope="row">{{ server.name }}</th>
                            <td v-if="canAdminister">{{ server.host }}</td>
                            <td>{{ server.notes || '—' }}</td>
                            <td class="server-actions">
                                <a :href="`/servers/${server.id}/monitoring`" :aria-label="`${server.name}の監視`">監視</a>
                                <a v-if="canAdminister" :href="`/servers/${server.id}/edit`" :aria-label="`${server.name}を編集`">編集</a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
