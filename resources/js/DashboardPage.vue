<script setup lang="ts">
import AppHeader from './AppHeader.vue';

defineProps<{ csrfToken: string; name: string; email: string }>();
</script>

<template>
    <AppHeader :csrf-token="csrfToken" current="dashboard" />

    <main class="dashboard">
        <h1>管理画面</h1>
        <section class="panel account" aria-labelledby="account">
            <h2 id="account">アカウント</h2>
            <dl>
                <div><dt>名前</dt><dd>{{ name }}</dd></div>
                <div><dt>メールアドレス</dt><dd>{{ email }}</dd></div>
            </dl>
        </section>
    </main>
</template>
