# ADR 0009 Google Cloud上の本番Web実行構成

採用（2026-12-10）

## 背景

Google Cloud VM上でDocker Composeを使ってargusとPostgreSQLを実行している。Laravelの開発用サーバーはVM内のループバックにのみ公開されており、外部向けHTTPの受け口がない。

## 決定

- 本番アプリケーションはPHP-FPMで実行し、Nginxコンテナが公開HTTPを受けてPHP-FPMへ転送する。
- PHP-FPMとPostgreSQLはCompose内部ネットワークにのみ公開し、インターネットへ直接公開しない。
- PostgreSQLの既存Composeボリュームを継続利用し、DBデータを保持したまま実行方式を切り替える。
- 履歴削除のスケジューラーは専用コンテナで実行する。
- DNS切替後にTLSを有効化する。HTTPSを有効にするまでは本番データや認証情報をHTTPで送信しない。
- 公開用のホスト名を `happanohito.tokyo` に限定する。Nginx が直接受け取った接続元を PHP-FPM に渡し、Laravel の IP ベースのレート制限に使う。将来ロードバランサーを前段に置く場合は、信頼済みの転送元を個別に設定する。
- HTTPS では HSTS、`nosniff`、iframe 埋め込み防止を適用する。HSTS は初期値を24時間とする。CSP は利用者の操作を遮断せずに画面を確認できるよう Report-Only から始める。
- パスワード再設定リンクのトークンとメールアドレスがアクセスログに入らないよう、URL と Referer を記録対象から外す。ステータスや処理時間は運用調査に使い、Docker のログ保存容量に上限を設ける。

## 障害時の挙動

NginxまたはPHP-FPMの停止時はWebアクセスが失敗するが、PostgreSQLのデータは名前付きボリュームに保持する。Webサービスの再作成後に同じDBボリュームへ接続して復旧する。
