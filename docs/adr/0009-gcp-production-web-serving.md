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

## 障害時の挙動

NginxまたはPHP-FPMの停止時はWebアクセスが失敗するが、PostgreSQLのデータは名前付きボリュームに保持する。Webサービスの再作成後に同じDBボリュームへ接続して復旧する。
