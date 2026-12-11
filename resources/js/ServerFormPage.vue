<script setup lang="ts">
import AppHeader from './AppHeader.vue';

type ServerFields = { name: string; host: string; notes: string };

defineProps<{
    csrfToken: string;
    editing: boolean;
    formAction: string;
    values: ServerFields;
    errors: Partial<Record<keyof ServerFields, string[]>>;
    agentSettings: {
        tokenAction: string;
        hasToken: boolean;
        newToken: string | null;
        endpoint: string | null;
    } | null;
}>();

const fields = [
    { key: 'name', label: '表示名', required: true },
    { key: 'host', label: '接続先（IPアドレスまたはホスト名）', required: true },
    { key: 'notes', label: '備考（任意）', required: false },
] as const;
</script>

<template>
    <AppHeader :csrf-token="csrfToken" current="servers" :can-administer="true" />

    <main class="dashboard">
        <h1 id="server-form-heading">{{ editing ? 'サーバー編集' : 'サーバー登録' }}</h1>
        <section id="server-form" class="panel server-form" aria-labelledby="server-form-heading">
            <form :action="formAction" method="post">
                <input type="hidden" name="_token" :value="csrfToken">
                <input v-if="editing" type="hidden" name="_method" value="PATCH">

                <div v-for="field in fields" :key="field.key">
                    <label :for="field.key">{{ field.label }}</label>
                    <input
                        :id="field.key" :name="field.key" type="text" maxlength="255"
                        :required="field.required" :value="values[field.key]"
                        :aria-invalid="errors[field.key] ? true : undefined"
                        :aria-describedby="errors[field.key] ? `${field.key}-error` : undefined"
                    >
                    <p v-if="errors[field.key]" :id="`${field.key}-error`" class="error" role="alert">
                        {{ errors[field.key]?.[0] }}
                    </p>
                </div>

                <div class="form-actions">
                    <button type="submit">{{ editing ? '変更を保存' : '登録' }}</button>
                    <a href="/servers">キャンセル</a>
                </div>
            </form>

            <details v-if="agentSettings" id="agent-settings" class="server-agent-settings" :open="agentSettings.newToken !== null">
                <summary>エージェント設定</summary>
                <p v-if="agentSettings.endpoint">送信先 <code>{{ agentSettings.endpoint }}</code></p>
                <p v-else>HTTPS で開くと送信先を確認できます。</p>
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
