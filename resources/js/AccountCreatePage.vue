<script setup lang="ts">
import { reactive } from 'vue';
import AppHeader from './AppHeader.vue';

const fields = [
    { name: 'name', label: '名前', type: 'text', autocomplete: 'name' },
    { name: 'email', label: 'メールアドレス', type: 'email', autocomplete: 'username' },
    { name: 'password', label: 'パスワード', type: 'password', autocomplete: 'new-password' },
    { name: 'password_confirmation', label: 'パスワードの確認', type: 'password', autocomplete: 'new-password' },
] as const;

const props = defineProps<{
    csrfToken: string;
    editing: boolean;
    formAction: string;
    name: string;
    email: string;
    role: 'member' | 'admin';
    errors: Partial<Record<(typeof fields)[number]['name'] | 'role', string[]>>;
}>();
const title = props.editing ? 'アカウント編集' : 'アカウント作成';
const values = reactive({ name: props.name, email: props.email, password: '', password_confirmation: '' });
const passwordVisible = reactive({ password: false, password_confirmation: false });
</script>

<template>
    <AppHeader :csrf-token="csrfToken" current="accounts" :can-administer="true" />

    <main class="dashboard">
        <h1>{{ title }}</h1>
        <section class="panel account account-create" :aria-label="`${title}フォーム`">
            <form :action="formAction" method="post">
                <input type="hidden" name="_token" :value="csrfToken">
                <input v-if="editing" type="hidden" name="_method" value="PATCH">

                <div v-for="field in fields" :key="field.name">
                    <div class="account-field-label">
                        <label :for="field.name">{{ editing && field.name === 'password' ? '新しいパスワード' : field.label }}</label>
                        <span v-if="field.name === 'password'" id="password-hint">
                            {{ editing ? '変更する場合は12文字以上' : '12文字以上' }}
                        </span>
                    </div>
                    <div :class="{ 'account-password-control': field.type === 'password' }">
                        <input
                            v-model="values[field.name]"
                            :id="field.name" :name="field.name" :autocomplete="field.autocomplete"
                            :type="field.type === 'password' && passwordVisible[field.name] ? 'text' : field.type"
                            :required="!editing || field.type !== 'password'"
                            :maxlength="field.type === 'password' ? undefined : 255"
                            :aria-invalid="errors[field.name] ? true : undefined"
                            :aria-describedby="field.name === 'password'
                                ? (errors.password ? 'password-hint password-error' : 'password-hint')
                                : errors[field.name] ? `${field.name}-error` : undefined"
                        >
                        <button
                            v-if="field.type === 'password'"
                            class="secondary"
                            type="button"
                            :aria-controls="field.name"
                            :aria-label="`${field.label}を${passwordVisible[field.name] ? '隠す' : '表示する'}`"
                            @click="passwordVisible[field.name] = !passwordVisible[field.name]"
                        >
                            <svg
                                aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"
                            >
                                <template v-if="passwordVisible[field.name]">
                                    <path d="M3 3l18 18M9 6.5c1-.3 2-.5 3-.5 5.7 0 9 6 9 6s-.8 1.4-2.2 2.8M15 17.5c-1 .3-2 .5-3 .5-5.7 0-9-6-9-6s.8-1.4 2.2-2.8" />
                                </template>
                                <template v-else>
                                    <path d="M3 12s3.3-6 9-6 9 6 9 6-3.3 6-9 6-9-6-9-6Z" />
                                    <circle cx="12" cy="12" r="2.5" />
                                </template>
                            </svg>
                        </button>
                    </div>
                    <p v-if="errors[field.name]" :id="`${field.name}-error`" class="error">{{ errors[field.name]?.[0] }}</p>
                </div>

                <div>
                    <label for="role">権限</label>
                    <select id="role" name="role" :aria-invalid="errors.role ? true : undefined" :aria-describedby="errors.role ? 'role-error' : undefined">
                        <option value="member" :selected="role === 'member'">一般ユーザー</option>
                        <option value="admin" :selected="role === 'admin'">管理者</option>
                    </select>
                    <p v-if="errors.role" id="role-error" class="error">{{ errors.role[0] }}</p>
                </div>

                <div class="form-actions">
                    <button type="submit">{{ editing ? '保存' : '作成' }}</button>
                    <a href="/accounts">アカウント一覧に戻る</a>
                </div>
            </form>
        </section>
    </main>
</template>
