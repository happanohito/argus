<script setup lang="ts">
import AppHeader from './AppHeader.vue';

type ServerFields = { name: string; host: string; notes: string | null };
type Server = ServerFields & { id: number };

defineProps<{
    csrfToken: string;
    canAdminister: boolean;
    servers: Server[];
    editing: boolean;
    formAction: string;
    values: ServerFields;
    errors: Partial<Record<keyof ServerFields, string[]>>;
    status: string;
    agentSettings: {
        tokenAction: string;
        hasToken: boolean;
        newToken: string | null;
        endpoint: string;
        endpointPath: string;
    } | null;
}>();

const fields = [
    { key: 'name', label: '表示名', required: true },
    { key: 'host', label: '接続先（IPアドレスまたはホスト名）', required: true },
    { key: 'notes', label: '備考（任意）', required: false },
] as const;
</script>

<template>
    <AppHeader :csrf-token="csrfToken" current="servers" :can-administer="canAdminister" />

    <main class="dashboard">
        <h1>サーバー</h1>
        <p v-if="status" class="status" role="status">{{ status }}</p>

        <section class="panel server-list" aria-labelledby="server-list-heading">
            <h2 id="server-list-heading">サーバー一覧</h2>
            <p v-if="!servers.length" class="empty">登録済みのサーバーはありません。</p>
            <div v-else class="table-scroll">
                <table aria-labelledby="server-list-heading">
                    <thead>
                        <tr>
                            <th scope="col">表示名</th>
                            <th scope="col">接続先</th>
                            <th scope="col">備考</th>
                            <th scope="col">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="server in servers" :key="server.id">
                            <th scope="row">{{ server.name }}</th>
                            <td>{{ server.host }}</td>
                            <td>{{ server.notes || '—' }}</td>
                            <td class="server-actions">
                                <a :href="`/servers/${server.id}/monitoring`" :aria-label="`${server.name}の監視`">監視</a>
                                <a v-if="canAdminister" :href="`/servers/${server.id}/edit#server-form`" :aria-label="`${server.name}を編集`">編集</a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="canAdminister" id="server-form" class="panel server-form" aria-labelledby="server-form-heading">
            <h2 id="server-form-heading">{{ editing ? 'サーバーを編集' : 'サーバーを登録' }}</h2>
            <form :action="formAction" method="post">
                <input type="hidden" name="_token" :value="csrfToken">
                <input v-if="editing" type="hidden" name="_method" value="PATCH">

                <div v-for="field in fields" :key="field.key">
                    <label :for="field.key">{{ field.label }}</label>
                    <input
                        :id="field.key" :name="field.key" type="text" maxlength="255"
                        :required="field.required" :value="values[field.key] ?? ''"
                        :aria-invalid="errors[field.key] ? true : undefined"
                        :aria-describedby="errors[field.key] ? `${field.key}-error` : undefined"
                    >
                    <p v-if="errors[field.key]" :id="`${field.key}-error`" class="error" role="alert">
                        {{ errors[field.key]?.[0] }}
                    </p>
                </div>

                <div class="form-actions">
                    <button type="submit">{{ editing ? '変更を保存' : '登録' }}</button>
                    <a v-if="editing" href="/servers">キャンセル</a>
                </div>
            </form>

            <details v-if="agentSettings" id="agent-settings" class="server-agent-settings" :open="agentSettings.newToken !== null">
                <summary>エージェント設定</summary>
                <p v-if="agentSettings.endpoint.startsWith('https://')">送信先 <code>{{ agentSettings.endpoint }}</code></p>
                <p v-else>VMから到達できるargusのHTTPS URLに <code>{{ agentSettings.endpointPath }}</code> を付けて送信先に設定します。</p>
                <template v-if="agentSettings.newToken">
                    <p>このトークンをエージェントの設定に保存してください。この画面でのみ表示されます。</p>
                    <code>{{ agentSettings.newToken }}</code>
                </template>
                <form v-else :action="`${agentSettings.tokenAction}#agent-settings`" method="post">
                    <input type="hidden" name="_token" :value="csrfToken">
                    <p v-if="agentSettings.hasToken">再発行すると、現在のトークンはすぐに無効になります。</p>
                    <div>
                        <button class="secondary" type="submit">{{ agentSettings.hasToken ? 'トークンを再発行' : 'トークンを発行' }}</button>
                    </div>
                </form>
            </details>
        </section>
    </main>
</template>
