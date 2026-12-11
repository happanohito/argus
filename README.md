# argus

小規模な開発チーム向けのサーバー統合運用管理プラットフォーム。現在は開発用コンテナとログイン・管理画面が利用できます。

## VS Codeで開発環境を開く

DockerとVS CodeのDev Containers拡張機能を使います。リポジトリを開き、コマンドパレットで **Dev Containers: Reopen in Container** を選びます。初回は依存関係のインストール、Vueのビルド、アプリケーションキーの生成を自動で行います。PostgreSQLとLaravelが起動し、DBマイグレーションも実行されます。

開発コンテナの起動時に、`APP_ENV=local` の開発DBへログイン用の管理者アカウントを自動で作成します。DBを作り直した場合も同じ情報でログインできます。既存のアカウントがある場合はそのパスワードを使ってください。

- メールアドレス `developer@example.test`
- 初期パスワード `argus-local-dev`

ブラウザーで [http://localhost:8000](http://localhost:8000) を開きます。別のポートに転送された場合は、VS Codeの「ポート」ビューで `argus` のURLを確認します。Vueを編集したときはコンテナ内で `npm run build` を実行すると画面に反映されます。

## アカウントを作成する

ローカル開発用の初期アカウント以外で最初の管理者を設定するには、既存アカウントのメールアドレスを指定して権限を付けます。

```bash
php artisan argus:user:grant-admin admin@example.com
```

Composeを使う場合は、アプリが動いているコンテナ内で実行します。管理者は「アカウント一覧」からアカウントを確認・作成・編集できます。作成時の初期値は一般ユーザーです。一般ユーザーはログイン後にサーバー一覧へ進み、サーバー一覧と監視を閲覧できます。

## パスワードを再設定する

ログイン画面の「パスワードを忘れた場合」から登録メールアドレスを入力し、届いたリンクを60分以内に開きます。

本番では `APP_URL` にブラウザーから開けるHTTPS URLを設定し、`MAIL_MAILER=smtp` と `MAIL_HOST`、`MAIL_PORT`、`MAIL_USERNAME`、`MAIL_PASSWORD`、`MAIL_FROM_ADDRESS` に利用する配信サービスの値を設定します。`log` または `array` を使う本番環境では再設定リンクを発行しません。

## テスト

```bash
php artisan test
```

Pestの認証テストはインメモリのSQLiteを使います。アプリ本体の開発用データはPostgreSQLに保存します。

管理者の同時更新と監視アラートの重複防止は、スキーマを作成できる専用の PostgreSQL テスト DB で検証できます。各テストが一時スキーマを作成し、終了時に削除します。

```bash
ARGUS_TEST_POSTGRES_URL='postgresql://USER:PASSWORD@127.0.0.1:5432/argus_test' \
  php artisan test tests/Feature/PostgresConcurrencyTest.php
```

## Google Cloud VMで本番構成を起動する

開発用Composeとは別に、PHP-FPM、Nginx、PostgreSQL、スケジューラーを起動できます。VM上の `.env` に既存の `DB_DATABASE` と `DB_USERNAME` を保持し、`APP_ENV=production`、`APP_DEBUG=false`、`APP_URL=https://happanohito.tokyo` を設定します。この構成ではVM上のNginxが直接HTTPSを受けるため、以前の手順で `ARGUS_TRUSTED_PROXIES=*` を設定していた場合は、その行を `.env` から削除して `app` と `scheduler` を再作成します。

`APP_KEY` と `DB_PASSWORD` は、VMのサービスアカウントを使って Secret Manager の `argus-prod-app-key` と `argus-prod-db-password` から取得します。VMには `curl`、`python3`、`gcloud`、`flock`、Docker Compose が必要です。シークレットが別のプロジェクトにある場合は `ARGUS_GCP_PROJECT_ID` を指定します。デフォルトではそれぞれバージョン `1` を使い、切り替える場合は `ARGUS_APP_KEY_VERSION` と `ARGUS_DB_PASSWORD_VERSION` で指定します。

リポジトリを更新した後、VM上で次を実行します。既存のPostgreSQLボリュームは同じComposeプロジェクト名で引き継ぎます。既存サービスを止めるタイミングで一時的に停止しますが、`down -v` は実行しないでください。

```bash
./scripts/deploy-prod.sh
```

スクリプトはVM内のロックを取得してから実行します。別の実行が進行中なら終了するため、同じVMでは同じデプロイ用ユーザーで実行してください。引数なしの実行では、コンテナ更新後にVM自身のNginxを経由して `/up` のHTTP 200を確認します。一時的な接続エラーなどでは最大5回再試行し、HTTPSへ転送された場合は証明書も検証します。確認できなければエラーで終了します。SSHが切れた場合や確認に失敗した場合は、`docker ps -a --filter label=com.docker.compose.project=argus` で状態を、`docker logs <コンテナ名>` でエラーを確認し、原因を解消してから再実行します。

NginxはHTTPの80番ポートを公開し、PHP-FPMとPostgreSQLはComposeネットワーク内に留まります。TLSを設定するまではログイン情報をHTTPで送信しないでください。

起動時に `argus-monitoring-https-1` がorphanとして表示されても、監視用トンネルのコンテナなので削除しないでください。初回管理者を作る場合は、VM上で次を実行します。既存の管理者がいる場合は作成せず、必要に応じて権限付与コマンドだけを実行します。

```bash
./scripts/deploy-prod.sh exec app php artisan argus:user:create admin@example.com --name=Admin
./scripts/deploy-prod.sh exec app php artisan argus:user:grant-admin admin@example.com
```

### HTTPSを有効にする

ドメインのAレコードがVMの固定IPを指し、HTTPでVMへ到達できてから実行します。VMにCertbotを入れ、Webrootを作成します。

```bash
sudo apt-get update
sudo apt-get install -y certbot
sudo install -d -m 0755 /var/www/certbot/.well-known/acme-challenge
```

Certbot連携を含むNginxイメージを更新し、HTTPのまま起動します。

```bash
./scripts/deploy-prod.sh build web
./scripts/deploy-prod.sh up -d --force-recreate web
```

有効なメールアドレスを指定して証明書を取得します。

```bash
sudo certbot certonly --webroot -w /var/www/certbot \
  -d happanohito.tokyo --email YOUR_EMAIL \
  --agree-tos --no-eff-email
```

証明書取得後にNginxを再作成すると、HTTPS設定へ切り替わります。更新タイマーと更新後のNginx再読み込みも有効にします。

```bash
./scripts/deploy-prod.sh up -d --force-recreate web
sudo systemctl enable --now certbot.timer
sudo ln -sfn "$(pwd)/scripts/reload-nginx-after-certbot.sh" \
  /etc/letsencrypt/renewal-hooks/deploy/reload-argus-nginx
sudo certbot renew --dry-run --run-deploy-hooks
curl -I --max-time 10 https://happanohito.tokyo/up
```

`YOUR_EMAIL` は証明書更新通知を受け取れるメールアドレスに置き換えてください。証明書を取得するまではNginxはHTTP設定で起動し、取得後の再作成でHTTPSへ切り替わります。

### Nginx設定を更新する

設定は `web` イメージに含まれます。リポジトリを更新したら、新しいイメージの構文を確認してから `web` を入れ替えます。構文確認時は、稼働中の `app` と取得済みの証明書を利用します。

```bash
./scripts/deploy-prod.sh build web &&
./scripts/deploy-prod.sh run --rm --no-deps web nginx -t &&
./scripts/deploy-prod.sh up -d --no-deps web
```

公開後は `/login` と `/up` を確認します。CSP は Report-Only で配信するため、ログイン、サーバー一覧、監視画面でブラウザーの開発者ツールに違反が出ないか確認してください。nginx のアクセスログはリクエストメソッド、ステータス、処理時間などを記録します。URL と Referer は記録対象から外し、Docker のログは1ファイル10 MB、最大3ファイルでローテーションします。

## Linux VMを監視する

サーバー一覧で対象VMの「編集」を開き、「エージェント設定」を展開してトークンを発行します。発行後の編集画面に一度だけ表示されるトークンを、VM上のエージェント実行ユーザーだけが読み取れるファイル（権限 `0600`）に保存します。再発行すると以前のトークンはすぐに無効になります。VM上のファイルを更新し、エージェントを再起動してください。

Go 1.22以降の環境で、リポジトリの `agent/` から `go build -o argus-agent .` を実行します。VMと異なる環境でビルドするときは、`GOOS=linux` とVMのCPUに合う `GOARCH` を指定します。生成したバイナリをVMに置き、エージェント設定に表示された送信先を指定して起動します。

```bash
./argus-agent -endpoint 'https://argus.example/api/servers/1/metrics' -token-file ./argus.token
```

送信先にはVMから到達できるargusのHTTPS URLを指定します。開発環境の `localhost` はVMからの送信先にできません。リバースプロキシでTLSを終端する構成では、Laravelプロセスの `ARGUS_TRUSTED_PROXIES` 環境変数に信頼するプロキシのIPアドレスまたはCIDRをカンマ区切りで指定します。

エージェントは30秒ごとにCPU・メモリ使用率を送信します。監視画面は表示した直後と、その後5秒ごとに、最新値と直近1時間のグラフを自動更新します。最終受信から2分以上経つと、次の更新で受信途絶と表示されます。更新に失敗した場合は、取得できなかったことを表示し、前回の測定値と履歴を残します。各グラフの「測定値と未受信区間」から時刻ごとの数値を確認できます。

`MAIL_MAILER=smtp` を設定すると、受信途絶が5分以上、CPUが95%以上で5分間、またはメモリが90%以上で5分間続いたときに、各管理者へメールを送ります。種別ごとに送信済みを記録して重複を抑え、復旧後は次の障害を通知します。SMTPがメールを受理してから送信済みを記録するまでの間にワーカーが終了すると、再試行で同じメールが届くことがあります。本番デプロイでは判定用のスケジューラーと送信用の `monitoring-worker` が起動します。配信失敗が続いた場合は `./scripts/deploy-prod.sh exec -T monitoring-worker php artisan queue:failed` で確認できます。

履歴を24時間で削除するには、Laravelのスケジューラを常時動かします。Compose環境では起動済みのアプリに対して `docker compose exec app php artisan schedule:work` を別プロセスとして実行できます。スケジューラは毎分、期限切れの履歴を削除します。

### WSLの開発環境とCompute Engine VMをSSHでつなぐ

VS Codeの開発コンテナ内で `node scripts/dev-monitor-https.mjs` を起動します。VS Codeの「ポート」ビューで `8443` を手動で転送し、アクセス範囲をプライベートにします。HTTPSの受け口は監視APIのPOSTだけを受け付けます。

WSLのターミナルでリポジトリを開き、次のコマンドでポートと証明書を確認します。`404` が返ればHTTPSの接続確認は成功です。

```bash
curl --cacert storage/app/private/argus-monitoring.crt \
  -o /dev/null -sS -w '%{http_code}\n' https://127.0.0.1:8443/
```

同じWSL側でGoogle Cloud CLIにログインし、VM名・ゾーン・プロジェクトIDを指定してトンネルを開きます。VMの外部IPがなくIAP経由で接続する場合は、`--` の手前に `--tunnel-through-iap` を追加します。監視中は、コンテナのHTTPS受け口とこのトンネルを起動したままにします。

```bash
gcloud compute ssh VM_NAME --zone ZONE --project PROJECT_ID \
  -- -N -o ExitOnForwardFailure=yes -R 127.0.0.1:8443:127.0.0.1:8443
```

VMへ転送するファイルはエージェントのバイナリと公開証明書 `storage/app/private/argus-monitoring.crt` です。VM側で `SSL_CERT_FILE` にその証明書を指定し、監視画面のURLにあるサーバーIDを下記の `SERVER_ID` に入れて起動します。証明書が更新された場合は、新しい公開証明書をVMにコピーします。

```bash
SSL_CERT_FILE="$PWD/argus-monitoring.crt" ./argus-agent \
  -endpoint 'https://127.0.0.1:8443/api/servers/SERVER_ID/metrics' \
  -token-file ./argus.token
```

設計判断は [docs/adr](docs/adr) に記録しています。
