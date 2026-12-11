<script setup lang="ts">
import AppHeader from './AppHeader.vue';

defineProps<{
    csrfToken: string;
    accounts: { id: number; name: string; email: string; is_admin: boolean }[];
    status: string;
}>();
</script>

<template>
    <AppHeader :csrf-token="csrfToken" current="dashboard" :can-administer="true" />

    <main class="dashboard">
        <h1>管理画面</h1>
        <p v-if="status" class="status" role="status">{{ status }}</p>
        <section class="panel account-list" aria-labelledby="accounts">
            <h2 id="accounts">アカウント一覧</h2>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr><th scope="col">名前</th><th scope="col">メールアドレス</th><th scope="col">権限</th><th scope="col">操作</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="account in accounts" :key="account.id">
                            <td>{{ account.name }}</td>
                            <td>{{ account.email }}</td>
                            <td>{{ account.is_admin ? '管理者' : '一般ユーザー' }}</td>
                            <td><a :href="`/accounts/${account.id}/edit`" :aria-label="`${account.name}のアカウントを編集`">編集</a></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <a class="account-action" href="/accounts/create">アカウント作成</a>
        </section>
    </main>
</template>
