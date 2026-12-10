<script setup lang="ts">
import AppHeader from './AppHeader.vue';

const fields = [
    { name: 'name', label: '名前', type: 'text', autocomplete: 'name' },
    { name: 'email', label: 'メールアドレス', type: 'email', autocomplete: 'username' },
    { name: 'password', label: '初期パスワード', type: 'password', autocomplete: 'new-password' },
    { name: 'password_confirmation', label: 'パスワードの確認', type: 'password', autocomplete: 'new-password' },
] as const;

defineProps<{
    csrfToken: string;
    formAction: string;
    name: string;
    email: string;
    role: 'member' | 'admin';
    errors: Partial<Record<(typeof fields)[number]['name'] | 'role', string[]>>;
    status: string;
}>();
</script>

<template>
    <AppHeader :csrf-token="csrfToken" current="dashboard" />

    <main class="dashboard">
        <h1>アカウント作成</h1>
        <section class="panel account account-create" aria-label="アカウント作成フォーム">
            <p v-if="status" class="status" role="status">{{ status }}</p>

            <form :action="formAction" method="post">
                <input type="hidden" name="_token" :value="csrfToken">

                <div v-for="field in fields" :key="field.name">
                    <label :for="field.name">{{ field.label }}</label>
                    <input
                        :id="field.name" :name="field.name" :type="field.type" :autocomplete="field.autocomplete" required
                        :maxlength="field.type === 'password' ? undefined : 255"
                        :value="field.name === 'name' ? name : field.name === 'email' ? email : undefined"
                        :aria-invalid="errors[field.name] ? true : undefined"
                        :aria-describedby="field.name === 'password'
                            ? (errors.password ? 'password-hint password-error' : 'password-hint')
                            : errors[field.name] ? `${field.name}-error` : undefined"
                    >
                    <p v-if="field.name === 'password'" id="password-hint" class="empty">12文字以上、72バイト以内</p>
                    <p v-if="errors[field.name]" :id="`${field.name}-error`" class="error">{{ errors[field.name]?.[0] }}</p>
                </div>

                <div>
                    <label for="role">権限</label>
                    <select id="role" name="role" :aria-invalid="errors.role ? true : undefined" :aria-describedby="errors.role ? 'role-error' : undefined">
                        <option value="member" :selected="role === 'member'">一般ユーザー（閲覧のみ）</option>
                        <option value="admin" :selected="role === 'admin'">管理者</option>
                    </select>
                    <p v-if="errors.role" id="role-error" class="error">{{ errors.role[0] }}</p>
                </div>

                <div class="form-actions">
                    <button type="submit">作成</button>
                    <a href="/">管理画面に戻る</a>
                </div>
            </form>
        </section>
    </main>
</template>
