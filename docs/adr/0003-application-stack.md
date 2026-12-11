# ADR 0003 argus 本体の技術構成

採用済み（2026-12-03）

## 決定

argus 本体は Vue 3・TypeScript・Vite、Laravel、PostgreSQL を採用し、開発環境を Docker Compose で起動する。

- 管理画面は Vue、認証・認可・デプロイの実行管理は Laravel が担当する。初期画面は Laravel のオリジンから配信し、ブラウザーの認証には Laravel のセッションとCSRF保護を利用する。
- PostgreSQL はアプリケーションのデータと初期のログインセッションを保存する。
- Controller と Artisan コマンドは入力と応答を扱う。複数の更新や業務ルールをまとめる処理は `app/Actions` に置き、トランザクションはその処理の中で管理する。単純な読み取りは Eloquent で行う。
- デプロイ対象アプリの言語は、argus 本体の技術構成と独立して選べる。

Laravel の認証とセッションを利用できるため、小規模チーム向けの運用フローと、デプロイの実行・復旧に実装時間を充てられる。
