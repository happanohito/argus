<script setup lang="ts">
defineProps<{ csrfToken: string; email: string; error: string; status: string }>();
</script>

<template>
    <main class="login">
        <section class="panel" aria-labelledby="heading">
            <p class="brand">argus</p>
            <h1 id="heading">ログイン</h1>
            <p v-if="status" class="status" role="status">{{ status }}</p>

            <form action="/login" method="post">
                <input type="hidden" name="_token" :value="csrfToken">

                <p v-if="error" id="login-error" class="error" role="alert">{{ error }}</p>

                <label for="email">メールアドレス</label>
                <input
                    id="email" name="email" type="email" autocomplete="username"
                    :value="email" :aria-describedby="error ? 'login-error' : undefined"
                    required maxlength="255"
                >

                <label for="password">パスワード</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required>

                <button type="submit">ログイン</button>
            </form>
            <a class="login-action" href="/forgot-password">パスワードを忘れた場合</a>
        </section>
    </main>
</template>
