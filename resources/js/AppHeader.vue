<script setup lang="ts">
defineProps<{ csrfToken: string; current: 'dashboard' | 'servers' }>();
</script>

<template>
    <header class="topbar">
        <div class="topbar-content">
            <a class="brand" href="/">argus</a>
            <nav aria-label="メインナビゲーション">
                <a href="/" :aria-current="current === 'dashboard' ? 'page' : undefined">管理画面</a>
                <a href="/servers" :aria-current="current === 'servers' ? 'page' : undefined">サーバー</a>
            </nav>
            <form action="/logout" method="post">
                <input type="hidden" name="_token" :value="csrfToken">
                <button class="secondary" type="submit">ログアウト</button>
            </form>
        </div>
    </header>
</template>
