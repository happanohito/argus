<script setup lang="ts">
defineProps<{
    csrfToken: string;
    resetting: boolean;
    email: string;
    formAction: string;
    errors: Partial<Record<'email' | 'password' | 'request', string[]>>;
    status: string;
}>();
</script>

<template>
    <main class="login">
        <section class="panel password-settings" aria-labelledby="password-heading">
            <p class="brand">argus</p>
            <h1 id="password-heading">パスワードを再設定</h1>
            <p v-if="status" class="status" role="status">{{ status }}</p>
            <p v-if="errors.request" class="error" role="alert">{{ errors.request[0] }}</p>
            <form :action="formAction" method="post">
                <input type="hidden" name="_token" :value="csrfToken">

                <div>
                    <label for="reset-email">登録メールアドレス</label>
                    <input
                        id="reset-email" name="email" type="email" autocomplete="username" maxlength="255" required
                        :value="email" :aria-invalid="errors.email ? true : undefined"
                        :aria-describedby="errors.email ? 'reset-email-error' : undefined"
                    >
                    <p v-if="errors.email" id="reset-email-error" class="error">{{ errors.email[0] }}</p>
                </div>

                <template v-if="resetting">
                    <div>
                        <label for="new-password">新しいパスワード</label>
                        <input
                            id="new-password" name="password" type="password" autocomplete="new-password" required
                            :aria-invalid="errors.password ? true : undefined"
                            :aria-describedby="errors.password ? 'password-hint new-password-error' : 'password-hint'"
                        >
                        <p id="password-hint" class="empty">12文字以上、72バイト以内</p>
                        <p v-if="errors.password" id="new-password-error" class="error">{{ errors.password[0] }}</p>
                    </div>

                    <div>
                        <label for="password-confirmation">新しいパスワードの確認</label>
                        <input id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                    </div>
                </template>

                <button type="submit">{{ resetting ? '再設定する' : '再設定リンクを送信' }}</button>
            </form>
            <a class="login-action" href="/login">ログインに戻る</a>
        </section>
    </main>
</template>
