<!doctype html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ [
        'login' => 'ログイン',
        'accounts' => 'アカウント一覧',
        'servers' => 'サーバー一覧',
        'server-form' => ($props['editing'] ?? false) ? 'サーバー編集' : 'サーバー登録',
        'monitoring' => '監視',
        'password-reset' => 'パスワード再設定',
        'account-create' => ($props['editing'] ?? false) ? 'アカウント編集' : 'アカウント作成',
    ][$page] }} | argus</title>
    @vite('resources/js/app.ts')
</head>
<body>
    <div id="app" data-page="{{ $page }}" data-props="{{ json_encode($props, JSON_THROW_ON_ERROR) }}"></div>
    <noscript>argus を使うには JavaScript を有効にしてください。</noscript>
</body>
</html>
