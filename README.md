# BookShelf 書籍レビューアプリ

## 概要

本を登録して、みんなでレビューし合う書籍レビューアプリです。書籍の登録・管理、ジャンルによる分類、レビューの投稿、お気に入り、レビューへのいいね、評価ランキング、外部から書籍情報を扱える公開 API を備えています。さらに応用機能として、書籍の検索・並び替え、ISBN からの書籍情報の取得、マイ読書レポート、読書計画とリマインダー通知を使えます。

### 機能一覧（基本機能）

| 分類 | 機能 |
|---|---|
| 認証 | 会員登録、ログイン、ログアウト（Laravel Fortify） |
| 書籍 | 一覧（10件ずつのページネーション・平均評価つき）、詳細、登録、編集、削除 |
| ジャンル | 一覧、詳細（そのジャンルの書籍一覧）、登録、編集、削除 |
| レビュー | 投稿、編集、削除（評価 1〜5 とコメント） |
| お気に入り | 書籍の追加・解除、お気に入り一覧 |
| いいね | レビューへのいいね・取り消し |
| ランキング | 平均評価の高い書籍 TOP 10 |
| 公開 API | 書籍の一覧・詳細（認証なし） |

### 機能一覧（応用機能）

| 分類 | 機能 |
|---|---|
| 検索・並び替え | 書籍一覧で、キーワード（タイトル・著者の部分一致）とジャンルで絞り込み、新しい順・古い順・評価順・タイトル順に並び替え |
| ISBN 検索 | 書籍の登録・編集画面で ISBN を入力し、Google Books API から書籍情報を取得してフォームに反映 |
| マイ読書レポート | 自分のレビューの集計（総レビュー数・読了冊数（レビューした書籍の数）・平均評価、評価の分布、高評価の書籍、ジャンル別の評価） |
| 読書計画 | 一覧（状態で絞り込み）、作成、期日の変更、読了、削除 |
| リマインダー通知・日次バッチ | 期日を過ぎた計画の期限切れ化、期日の 3 日前・当日・3 日後の通知、通知の一覧と既読 |
| 公開 API の Sanctum 認証 | トークンの発行、書籍の登録・更新・削除（Bearer トークンが必要） |

主なルール:

- ログインしていないゲストが見られるのは、書籍一覧（検索・並び替えを含む）、書籍詳細（レビュー・いいね数を含む）、評価ランキングです。書籍の登録・編集・削除、ISBN 検索、レビューの投稿・編集・削除、お気に入り、いいね、ジャンル、マイ読書レポート、読書計画、通知の画面は、ログインが必要です（未ログインでアクセスするとログイン画面に移動します）。
- 書籍・レビューの編集と削除は、登録した本人だけができます（他のユーザーは 403）。
- 書籍の ISBN は必須で、半角数字 13 桁、他の書籍との重複はできません。
- 書籍には複数のジャンルを付けられます。書籍が紐付いているジャンルは削除できません。
- 同じ書籍に同じユーザーが複数のレビューを投稿できます。自分のレビューにもいいねできます。
- 読書計画の状態は「進行中」「完了」「期限切れ」です。期日は今日以降の日付だけを指定できます。同じ書籍で進行中の計画は、1 人につき 1 件までです。
- 期限切れの計画の期日を今日以降に変更すると、進行中に戻ります。完了した計画は編集できません（403）。
- 読書計画の編集・読了・削除は、本人だけができます（他のユーザーは 403）。他のユーザーの通知は操作できません（404）。
- 書籍を削除すると、その書籍のレビュー（とそのいいね）・お気に入り・ジャンルの紐付け・読書計画（とその通知）も削除されます。読書計画を削除した場合も、その計画の通知を削除します。
- 管理者機能はありません。ログインしたユーザーなら誰でもジャンルを操作できます。

## ER 図

![ER図](docs/er.png)

## 使用技術

| 区分 | 技術 |
|---|---|
| 言語 | PHP 8.5 |
| フレームワーク | Laravel 10.x |
| データベース | MySQL 8.4 |
| 開発環境 | Laravel Sail（Docker） |
| 認証 | Laravel Fortify（画面）、Laravel Sanctum（公開 API） |
| フロントエンド | Vite、Tailwind CSS 3.4、@tailwindcss/forms、Alpine.js |
| 外部 API | Google Books API（ISBN 検索） |
| DB 管理ツール | phpMyAdmin |

## 開発環境 URL

| 用途 | URL |
|---|---|
| アプリ | http://localhost |
| phpMyAdmin | http://localhost:8080 |

## 環境構築手順

GitHub から clone した直後（`vendor` と `.env` がない状態）から、アプリが動くところまでの手順です。

### 前提

- Docker Desktop（Docker Compose が使えること）
- Git
- 次のポートが空いていること: 80（アプリ）、5173（Vite）、3306（MySQL）、8080（phpMyAdmin）

### 手順

以下のコマンドはすべてプロジェクトのルートディレクトリで実行します。

**1. リポジトリを clone する**

```bash
git clone https://github.com/AliettaA/bookshelf-app.git
cd bookshelf-app
```

**2. Composer で依存パッケージをインストールする**

clone 直後は `vendor` がなく Sail も使えないため、Docker 上の Composer でインストールします。

```bash
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php84-composer:latest \
    composer install --ignore-platform-reqs
```

ローカルに PHP と Composer がある場合は、`composer install` でも構いません。

**3. `.env` を作成する**

```bash
cp .env.example .env
```

`.env.example` の DB 設定は Sail の MySQL コンテナ向けになっているため、そのまま使えます。ISBN 検索で使う API キーの設定は、[Google Books API キーの設定](#google-books-api-キーの設定) を参照してください。

**4. Sail を起動する**

```bash
./vendor/bin/sail up -d
```

初回は Docker イメージのビルドに数分かかります。

**5. アプリケーションキーを生成する**

```bash
./vendor/bin/sail artisan key:generate
```

**6. マイグレーションとシーディングを実行する**

```bash
./vendor/bin/sail artisan migrate --seed
```

初回は MySQL の起動に少し時間がかかります。接続エラーになった場合は、数十秒待ってからもう一度実行してください。

**7. フロントエンドをセットアップして Vite を起動する**

```bash
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

`npm run dev` は起動したままにしてください（画面のスタイルの反映に必要です）。

**8. ブラウザで確認する**

http://localhost を開き、下記のログイン情報でログインできれば完了です。

> ヒント: `./vendor/bin/sail` が長い場合は、`alias sail='sh $([ -f sail ] && echo sail || echo vendor/bin/sail)'` を設定すると `sail` だけで実行できます。

### 停止・初期化

```bash
./vendor/bin/sail down                       # 停止
./vendor/bin/sail artisan migrate:fresh --seed   # データベースを初期状態に戻す
```

## Google Books API キーの設定

書籍の登録・編集画面の ISBN 検索は、Google Books API を使います。

### キーの取得

1. [Google Cloud Console](https://console.cloud.google.com/) にログインし、プロジェクトを作成します。
2. 「API とサービス」→「ライブラリ」で「Books API」を検索し、有効にします。
   直接開く場合：https://console.cloud.google.com/apis/library/books.googleapis.com
3. 「API とサービス」→「認証情報」→「認証情報を作成」→「API キー」でキーを作成します。
   直接開く場合：https://console.cloud.google.com/apis/credentials
4. 作成したキーの「API の制限」で、Books API だけに制限します。API はサーバー（PHP）から呼び出すため、HTTP リファラー（ウェブサイト）による制限は付けないでください。

画面が変わっている場合は、Google の公式ドキュメント（https://developers.google.com/books/docs/v1/using）を参照してください。

### `.env` への設定

`.env` の次の行に、取得したキーを設定します（行がない場合は追加します）。

```
GOOGLE_BOOKS_API_KEY=
```

- キーは `.env` にだけ書きます。`.env.example`、ソースコード、README には書かず、コミットしないでください。
- 設定をキャッシュしている場合は、`./vendor/bin/sail artisan config:clear` を実行してください。
- 未設定の場合はキーなしで呼び出すため、利用上限により失敗することがあります。

### ISBN 検索の使い方

ログインして書籍の登録画面か編集画面を開き、ISBN 検索の欄に半角数字 13 桁の ISBN を入力して「検索」を押します。取得できた情報がフォームに反映されます（保存は、通常どおり登録・更新の操作が必要です）。

画面は `GET /books/isbn/{isbn}`（要ログイン）を呼び出します。エラーは `{"error": "メッセージ"}` の形で返します。

| コード | 内容 | メッセージ |
|---|---|---|
| 422 | ISBN が半角数字 13 桁でない | ISBNは13桁で入力してください。 |
| 404 | 該当する書籍がない | 書籍が見つかりませんでした。 |
| 502 | Google Books API との通信に失敗 | API通信エラーが発生しました。 |

## 日次バッチ（リマインダー通知）

読書計画の期限切れ化と、リマインダー通知の送信を行います。

1. 期日の翌日以降になっても「進行中」のままの計画を「期限切れ」にする（期日の当日は進行中のまま）
2. 次の条件に合う計画の登録者に通知を送る

| 通知 | 条件 |
|---|---|
| 3 日前 | 進行中で、期日がちょうど 3 日後 |
| 当日 | 進行中で、期日が今日 |
| 3 日後 | 期限切れで、期日がちょうど 3 日前 |

通知はデータベースに保存し、アプリの通知一覧で確認します（メールは送りません）。

### 定期実行

毎日 20:00（Asia/Tokyo）に実行するよう、スケジュールを登録しています。ローカルで定期実行するには、次のコマンドを起動したままにします。

```bash
./vendor/bin/sail artisan schedule:work
```

このコマンドは止めるまで動き続けます（止めるときは Ctrl+C）。ほかのコマンドは、別のターミナルで実行してください。

### 手動実行

```bash
./vendor/bin/sail artisan reading-plans:process-daily
```

### 注意

- **1 日 1 回の実行が前提です。同じ日に 2 回実行すると、同じ通知が重複して送られます。** 重複を防ぐ仕組みはありません。
- 実行しなかった日の通知を、後からまとめて送ることはしません。

### 動作確認の例

シーディングのサンプルの読書計画は、実行した日を基準に期日を設定します。データベースを初期状態に戻して、**同じ日のうちに** 手動実行します（`migrate:fresh` は、データベースの内容をすべて削除します）。

```bash
./vendor/bin/sail artisan migrate:fresh --seed
./vendor/bin/sail artisan reading-plans:process-daily
```

次のように表示されます。

```
期限切れにした計画：1件
通知（three_days_before）：1件
通知（on_due_date）：1件
通知（three_days_after）：1件
```

山田太郎（yamada@example.com）でログインすると、通知一覧で 3 件の通知を確認できます。

`migrate:fresh` を実行すると、発行した API のトークンも消えます。API を試す場合はトークンを発行し直してください。

## 動作確認用ログイン情報

シーディング（`migrate --seed`）で、次の 5 人のユーザーが作成されます。パスワードはすべて `password` です。

| 名前 | メールアドレス | パスワード |
|---|---|---|
| 山田太郎 | yamada@example.com | password |
| 鈴木花子 | suzuki@example.com | password |
| 田中一郎 | tanaka@example.com | password |
| 佐藤美咲 | sato@example.com | password |
| 高橋健太 | takahashi@example.com | password |

あわせて、次のサンプルデータも作成されます。

- ジャンル 10 件
- 書籍 11 冊（登録者は書籍ごとにランダム）
- レビュー（各書籍に 2〜4 件。投稿者・評価はランダム）
- お気に入り、いいね
- 読書計画 6 件（山田太郎 5 件、鈴木花子 1 件。期日はシーディングした日が基準）

通知は、日次バッチを実行すると作成されます。

## API エンドポイント一覧

書籍の登録・更新・削除には、トークンによる認証が必要です。一覧と詳細の取得は認証なしで使えます。リクエストに `Accept` ヘッダーがなくても、JSON で応答します。

| メソッド | パス | 認証 | 概要 |
|---|---|---|---|
| POST | `/api/v1/tokens` | 不要 | トークンを発行する |
| GET | `/api/v1/books` | 不要 | 書籍の一覧を取得する（検索・ページネーション対応） |
| GET | `/api/v1/books/{book}` | 不要 | 書籍の詳細を取得する（レビューを含む） |
| POST | `/api/v1/books` | 必要 | 書籍を登録する（トークンのユーザーが登録者になる） |
| PUT | `/api/v1/books/{book}` | 必要 | 書籍を更新する（全項目の更新。登録者のみ） |
| DELETE | `/api/v1/books/{book}` | 必要 | 書籍を削除する（登録者のみ） |

### トークンの発行方法

`email` と `password` を送ると、そのユーザーのトークンが返ります（ステータスは 201）。

```bash
curl -X POST http://localhost/api/v1/tokens \
    -H "Content-Type: application/json" \
    -d '{"email": "yamada@example.com", "password": "password"}'
```

行末の `\` の後ろに空白を入れないでください。うまくいかない場合は1行にまとめて実行してください。

```json
{"token": "1|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"}
```

- メールアドレスかパスワードが誤っている場合は、422 で「ログイン情報が登録されていません。」を返します。
- トークンの発行は、同じメールアドレスと IP の組み合わせで 1 分に 5 回までです（成功した回数も数えます）。超えた場合は 429 を返すので、1 分ほど待ってから実行してください。
- トークンに有効期限はありません。発行するたびに新しいトークンが作られ、以前のトークンも引き続き使えます。
- トークンはこのレスポンスでしか確認できません（DB にはハッシュ値だけを保存します）。

### トークンを使った呼び出し方

認証が必要な API には、`Authorization: Bearer 1|発行したトークン` ヘッダーを付けます。

```bash
TOKEN="1|ここに発行されたトークン"

# 書籍を登録
curl -X POST http://localhost/api/v1/books \
    -H "Authorization: Bearer $TOKEN" \
    -H "Content-Type: application/json" \
    -d '{"title": "サンプル書籍", "author": "サンプル著者", "isbn": "9784000000001", "genres": [1]}'

# 書籍を更新（{book} は書籍の ID。自分が登録した書籍のみ）
# 全体更新のため、この例では published_date・description・image_url が null になる
curl -X PUT http://localhost/api/v1/books/{book} \
    -H "Authorization: Bearer $TOKEN" \
    -H "Content-Type: application/json" \
    -d '{"title": "更新後のタイトル", "author": "サンプル著者", "isbn": "9784000000001", "genres": [1]}'

# 書籍を削除（自分が登録した書籍のみ）
curl -X DELETE http://localhost/api/v1/books/{book} \
    -H "Authorization: Bearer $TOKEN"
```

行末の `\` の後ろに空白を入れないでください。うまくいかない場合は1行にまとめて実行してください。

`{book}` は書籍の ID（例：12）に置き換えてください。

登録・更新のリクエストには、`title`、`author`、`isbn`（半角数字 13 桁）、`genres`（ジャンル ID の配列）が必須です。`isbn` は他の書籍と重複できません。`published_date`、`description`、`image_url` は任意です。登録者はトークンのユーザーになるため、`user_id` は送る必要がありません（送っても無視します）。

更新（PUT）は全体更新です。送らなかった任意項目（`published_date`、`description`、`image_url`）は `null` になります。値を残したい項目は、現在の値もあわせて送ってください。ジャンルは、送った `genres` の内容に入れ替わります。更新に使えるのは PUT だけです。PATCH は使えません（405 を返します）。

### 一覧の検索条件（クエリパラメータ）

| パラメータ | 内容 |
|---|---|
| `keyword` | タイトルまたは著者の部分一致（255 文字以内。`%` と `_` は普通の文字として扱う） |
| `genre_id` | ジャンルの ID で絞り込み（存在しない ID は 422） |
| `page` | ページ番号（1 以上） |
| `per_page` | 1 ページあたりの件数（1〜100、省略時は 20） |

### ステータスコード

| コード | 内容 |
|---|---|
| 200 | 取得・更新に成功 |
| 201 | 登録・トークン発行に成功 |
| 204 | 削除に成功（レスポンスボディなし） |
| 401 | トークンがない、または無効（`{"message": "Unauthenticated."}`） |
| 403 | 他のユーザーが登録した書籍の更新・削除（`{"message": "この操作を実行する権限がありません。"}`） |
| 404 | 書籍が存在しない（`{"message": "書籍が見つかりませんでした。"}`） |
| 405 | 使えないメソッドで送った場合（更新は PUT のみで、PATCH などは使えない）。メッセージは Laravel 標準の英語のまま |
| 422 | 入力内容が不正、またはトークン発行時のログイン情報が誤り |
| 429 | トークン発行の試行回数の制限（1 分に 5 回まで）を超えた。API 全体の制限（1 分に 60 回まで）を超えた場合も同じ |

エラーは、認証（401）→ 書籍の存在（404）→ 入力内容（422）→ 権限（403）の順に判定します。

PATCH など登録されていないメソッドは、ルートを探す段階で 405 になるため、認証（401）より先に判定されます。

### リクエスト例

```bash
# タイトルまたは著者に「物語」を含む書籍を 5 件ずつ取得
curl "http://localhost/api/v1/books?keyword=物語&per_page=5"

# 書籍の詳細を取得
curl http://localhost/api/v1/books/1
```

## テスト・コード整形

### Pint（コード整形チェック）

```bash
./vendor/bin/sail bin pint          # 整形を実行
./vendor/bin/sail bin pint --test   # 整形が必要な箇所がないか確認
```

### テスト

#### 実行方法

```bash
./vendor/bin/sail artisan test
```

#### テストの構成

| 種類 | ディレクトリ | 内容 |
|---|---|---|
| 単体テスト | `tests/Unit/Models` | モデルのリレーションなど |
| 単体テスト | `tests/Unit/Enums` | 読書計画の状態と、通知の種類 |
| 単体テスト | `tests/Unit/Services` | マイ読書レポートの集計 |
| 機能テスト | `tests/Feature` | 画面アクセス・書籍・レビュー・ジャンル・お気に入り・いいね・ランキング・認証・検索と並び替え・ISBN 検索・マイ読書レポート・読書計画・日次バッチ・通知 |
| 機能テスト（API） | `tests/Feature/Api` | 公開 API、Sanctum 認証 |

- テストは `RefreshDatabase` と Factory で必要なデータを作成します（Seeder には依存しません）。
- 開発用 DB ではなく、テスト用 DB（`testing`）を使います。
- ISBN 検索のテストは、実際の Google Books API を呼び出しません（API キーは不要です）。

#### 結果

390 件（388 passed、2 deprecated）で、失敗はありません。

`deprecated` は、PHP 8.5 で `config/database.php` の `PDO::MYSQL_ATTR_SSL_CA` が非推奨になったことによる警告で、テストの失敗ではありません。

#### カバレッジの計測

Sail を起動した状態で、次のコマンドを実行します。このコマンドの実行中だけ Xdebug のカバレッジを有効にするため、`.env` の変更やコンテナの再起動は不要です。

```bash
./vendor/bin/sail exec -u sail -e XDEBUG_MODE=coverage laravel.test php artisan test --coverage
```

カバレッジは 98.7% です。100% でないのは、次の部分をテストが通らないためです。

| ファイル | カバレッジ | テストが通らない部分 |
|---|---|---|
| `TrustHosts`、`BroadcastServiceProvider` | 0% | Laravel 標準のファイルで、使用していない |
| `FortifyServiceProvider` | 91.7% | 使用していない二要素認証の回数制限 |
| `GoogleBooksService` | 89.2% | Google Books の応答が想定外の場合（`volumeInfo` がない、JSON でない）と、著者・画像がない場合 |

## 作成者

(太田詠子)
