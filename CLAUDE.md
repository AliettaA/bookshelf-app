# BookShelf 書籍レビューアプリ（模擬案件）

模擬案件。Blade テンプレートは完成品として提供済みで、**バックエンド（DB・認証・認可・CRUD・公開API・テスト）を実装する**のが仕事。
仕様の多くはクライアントPM（コーチ）へのヒアリングで確定している。このファイルに書かれた仕様を正とし、書かれていない判断が必要になったら**実装を止めて人間に確認する**こと。

---

## 1. 絶対に守るルール

- `resources/views/` 配下の Blade は**変更しない**。Blade が期待するルート名・変数名・リレーション名に、こちらが合わせる
- 要件にない機能を勝手に追加しない（管理者機能、論理削除、パスワードリセット等）
- `laravel-lang/*` 系パッケージは導入しない（日本語化は `lang/ja/` の手動配置で対応済み）
- バリデーションは必ず **FormRequest** に分離し、全 FormRequest に `messages()` で日本語メッセージを定義する（会員登録・ログインは Fortify 標準＋`lang/ja`）
- 認可は必ず **Policy** で実装し、コントローラーで `$this->authorize()` を使う
- DB操作は **Eloquent** を使う（クエリビルダ・生SQLは原則使わない）。N+1 を避けるため `with()` / `load()` / `withCount()` / `withAvg()` を使う
- コントローラーはリクエスト受付とレスポンス返却に専念させる
- 設定値（DB接続・APIキー等）は `.env` で管理し、ハードコーディングしない
- 命名は PSR-12 / Laravel 規約（変数・メソッド camelCase、クラス PascalCase、テーブル snake_case 複数形、カラム snake_case 単数形）。ローマ字や無意味な名前（a, x 等）は使わない
- コミット前に `sail bin pint` を実行する。採点基準は `sail bin pint --test` が「No fixable issues were found」
- 応用機能に着手済み。これから書く・変更するコードには、引数と戻り値の型宣言（リレーションは HasMany 等の具体的な型）と、日本語の PHPDoc（処理内容・引数・戻り値）を必ず付ける
- 既存コードへの日本語の PHPDoc は追加済み（feature/phpdoc）
- DB::transaction()：複数の SQL を1単位で扱う処理で使う。書籍の登録・更新（Web・API）、書籍・レビューの削除、読書計画の削除（通知も削除するため）、日次バッチ（失効＋通知）は必ず囲む（SQL が1文で完結する処理は対象外）
- Collection メソッド：foreach などの手続き的なループは使わず、map・filter・groupBy・each などで書く。Seeder とマイ読書レポートも対象
- .env は一時ファイルや別の場所にコピーしない（APP_KEY や API キーが含まれるため）

## 2. 環境

- PHP 8.5 / Laravel 10.x / MySQL 8.4 / Laravel Sail / phpMyAdmin（http://localhost:8080）
- フロント：Vite, Tailwind CSS ^3.4.0, @tailwindcss/forms, Alpine.js（`sail npm run dev` を起動しておく）
- コマンドはすべて `sail` 経由（例：`sail artisan migrate:fresh --seed`、`sail artisan test`）
- `config/app.php`：`locale` = `ja`、`timezone` = `Asia/Tokyo`
- `lang/ja/auth.php` の `failed` = `ログイン情報が登録されていません。`
- `lang/ja/validation.php`：`unique` = `その:attributeは既に使用されています。`、`url` = `:attributeは有効なURL形式で入力してください。`、`attributes` の `name` = `お名前`、`password_confirmation` = `パスワード確認`

## 3. Git 運用

- 機能ごとにブランチを作り、main にマージする
- ブランチ例：`feature/database` → `feature/auth` → `feature/books` → `feature/genres` → `feature/reviews` → `feature/favorites-likes` → `feature/ranking` → `feature/api` → `feature/tests`
- コミットメッセージは「何をしたか」が分かる形（例：`feat: 書籍一覧表示を実装`）

---

## 4. データベース

### テーブル

| テーブル | カラム | 補足 |
|---|---|---|
| users | id, name(255), email(255, UNIQUE), email_verified_at(null), password, remember_token, timestamps | |
| books | id, user_id(FK users, cascadeOnDelete), title(255), author(255), isbn(varchar 13, NOT NULL, UNIQUE), published_date(date, null), description(text, null), image_url(255, null), timestamps | |
| genres | id, name(255, UNIQUE), timestamps | |
| book_genre | id, book_id(FK books, cascadeOnDelete), genre_id(FK genres, restrictOnDelete), timestamps | UNIQUE(book_id, genre_id) |
| reviews | id, user_id(FK users, cascadeOnDelete), book_id(FK books, cascadeOnDelete), rating(tinyint unsigned), comment(text, NOT NULL), timestamps | **複合UNIQUEなし**（同じ書籍に同じユーザーが複数レビュー可） |
| favorites | id, user_id(FK users, cascadeOnDelete), book_id(FK books, cascadeOnDelete), timestamps | UNIQUE(user_id, book_id) |
| review_likes | id, user_id(FK users, cascadeOnDelete), review_id(FK reviews, cascadeOnDelete), timestamps | UNIQUE(user_id, review_id) |
| reading_plans | id, user_id(FK users, cascadeOnDelete), book_id(FK books, cascadeOnDelete), target_date(date), status(string, デフォルト `in_progress`), completed_at(datetime, null), timestamps | status は `ReadingPlanStatus`（Enum）で扱う |
| notifications | `sail artisan notifications:table` が作る Laravel 標準の構造（id(uuid), type, notifiable_type・notifiable_id, data(text), read_at(null), timestamps） | |

- `books.published_date` は **date キャストにする**（応用版では Blade が `->format('Y-m-d')` で日付として扱うため）
- 書籍削除時は、レビュー（とそのいいね）・お気に入り・ジャンル紐付けも削除される（外部キーの cascadeOnDelete で実現）
- 中間テーブルは `withTimestamps()` を付ける

### リレーション（名前は Blade で使われているので固定）

| モデル | メソッド |
|---|---|
| User | `books()` hasMany、`reviews()` hasMany、`favoriteBooks()` belongsToMany(Book, 'favorites')、`likedReviews()` belongsToMany(Review, 'review_likes')、`readingPlans()` hasMany |
| Book | `user()` belongsTo、`genres()` belongsToMany(Genre, 'book_genre')、`reviews()` hasMany、`readingPlans()` hasMany |
| Genre | `books()` belongsToMany(Book, 'book_genre') |
| Review | `user()` belongsTo、`book()` belongsTo、`likedByUsers()` belongsToMany(User, 'review_likes') |
| ReadingPlan | `user()` belongsTo、`book()` belongsTo |

### Seeder（シーディング要件どおり。DatabaseSeeder の実行順もこの順）

1. **UserSeeder**：山田太郎 yamada@example.com / 鈴木花子 suzuki@example.com / 田中一郎 tanaka@example.com / 佐藤美咲 sato@example.com / 高橋健太 takahashi@example.com（パスワードはすべて `password`、`Hash::make()`、`firstOrCreate` で email 重複防止）
2. **GenreSeeder**：小説、ビジネス、技術書、自己啓発、エッセイ、歴史、科学、芸術、料理、旅行（`firstOrCreate`）
3. **BookSeeder**：案件シートの11冊。登録者は書籍ごとにランダム（`$users->random()->id`。マイ読書レポートで複数ユーザーの所有書籍を表示するため）。description を設定、image_url は `https://placehold.co/200x300/e2e8f0/475569?text={番号}`（1〜11）。`firstOrCreate`（ISBN）＋ `genres()->sync()`
4. **ReviewSeeder**：各書籍に2〜4件（`rand(2, 4)`）、投稿者は `$users->random($reviewCount)` でランダム（重複なし）。rating は1〜5の全範囲でランダム、コメントは評価別の日本語テンプレート（5段階）からランダム。`create`
5. **FavoriteSeeder**：各ユーザー3〜5冊。`syncWithoutDetaching`
6. **ReviewLikeSeeder**：各レビューに0〜3人をランダムに選ぶ（自分のレビューを除く）。レビュー件数がランダムなので固定の配列は使わない。`syncWithoutDetaching`
7. **ReadingPlanSeeder**：6件。`create`。`target_date` は `Carbon::today()` 起点で動的に決め、実行日に関わらず同じ挙動にする。book_id は計画ごとに異なる書籍
   - 山田太郎（ID 1〜5）：①3日後・進行中（3日前リマインダー対象）②当日・進行中（当日リマインダー対象）③3日前・進行中（バッチで期限切れ化＋3日後の再エンゲージメント対象）④7日後・進行中（リマインダー対象外）⑤10日前・完了、`completed_at` は5日前
   - 鈴木花子（ID 6）：5日後・進行中（山田太郎でログインして `/reading-plans/6/edit` を直打ちし、403 になることを確認する用）

すべての Seeder は `foreach` を使わず Collection メソッドで書く（§1）。

（書籍データ・ISBN・出版日・ジャンルの詳細は案件シート⑨シーディング要件を参照）

### Enum

- `app/Enums/ReadingPlanStatus.php`（string backed enum）：`InProgress = 'in_progress'`（進行中）、`Completed = 'completed'`（完了）、`Expired = 'expired'`（期限切れ）
- `label()`：画面表示用の日本語ラベル（進行中／完了／期限切れ）
- `badgeClass()`：状態バッジ用の Tailwind クラス。`tailwind.config.js` の `content` に `./app/Enums/**/*.php` を入れてあり、Enum に書いたクラスも CSS に含まれる（クラス名は完全な文字列で書く。`'bg-'.$color` のような組み立ては検出されない）
- `ReadingPlan` の `status` にキャストして使う（`target_date` は date、`completed_at` は datetime）

---

## 5. 認証（Laravel Fortify）

- Fortify を導入し、`FortifyServiceProvider` で `loginView` → `auth.login`、`registerView` → `auth.register` を登録
- `config/fortify.php` の features は **registration のみ**（Blade にパスワードリセット等の画面がないため）
- ログイン・会員登録後の遷移先は `/`（`RouteServiceProvider::HOME` を `/` に）
- ログアウト後は `/login`
- ログイン済みで `/login`・`/register` にアクセス → `/`
- 未ログインで認証必須ページ → `/login`
- 会員登録のルール（CreateNewUser）：name `required|string|max:255`、email `required|string|email|max:255|unique:users`、password `required|string|min:8|confirmed`（Fortify 標準の Password ルール）
- ログインは Fortify 標準（email・password の必須チェックのみ）。失敗時のメッセージは `ログイン情報が登録されていません。`

---

## 6. ルーティング（web.php）

| メソッド | URI | ルート名 | ミドルウェア | 認可 |
|---|---|---|---|---|
| GET | `/` | （books.index と同じ画面） | — | — |
| GET | `/books` | books.index | — | — |
| GET | `/books/create` | books.create | auth | — |
| POST | `/books` | books.store | auth | — |
| GET | `/books/{book}` | books.show | — | — |
| GET | `/books/{book}/edit` | books.edit | auth | BookPolicy@update |
| PUT | `/books/{book}` | books.update | auth | BookPolicy@update |
| DELETE | `/books/{book}` | books.destroy | auth | BookPolicy@delete |
| POST | `/books/{book}/reviews` | reviews.store | auth | — |
| GET | `/reviews/{review}/edit` | reviews.edit | auth | ReviewPolicy@update |
| PUT | `/reviews/{review}` | reviews.update | auth | ReviewPolicy@update |
| DELETE | `/reviews/{review}` | reviews.destroy | auth | ReviewPolicy@delete |
| POST | `/reviews/{review}/like` | reviews.like | auth | —（自分のレビューにもいいね可） |
| POST | `/books/{book}/favorites` | favorites.toggle | auth | — |
| GET | `/favorites` | favorites.index | auth | — |
| resource | `/genres` | genres.* | auth | —（Policyなし。ログインユーザーなら誰でも操作可） |
| GET | `/ranking` | ranking.index | — | — |

`/books/create` は `/books/{book}` より先に定義する（resource を使えば自動で正しい順になる）。

---

## 7. 画面ごとに渡すデータ（Blade に合わせる）

| ビュー | 渡す変数 | 取得方法のポイント |
|---|---|---|
| books.index | `$books`, `$genres` | `$books`：`Book::with('genres')->withAvg('reviews', 'rating')->withCount('reviews')` を、keyword（タイトル OR 著者の部分一致。% と _ は普通の文字として扱う（エスケープする））・genre（ジャンルID）で絞り込み、sort で並び替えて、`paginate(10)->withQueryString()`。sort は newest（新しい順。同順位は id 降順）／oldest（古い順。同順位は id 昇順）／title（タイトル順。同順位は id 昇順）／rating（平均評価の高い順で、レビューがない書籍は最後。同順位はレビュー件数の多い順→ id 降順）。不正な sort は newest として扱う。genre が空（プルダウンの「すべて」）の場合は絞り込みなし。genre が数字でない値・存在しないジャンル ID の場合は0件。`$genres`：全ジャンル（id 順）。検索フォームのプルダウン用。0件のときは Blade が「書籍が見つかりませんでした。」と表示する |
| books.show | `$book` | `load(['genres', 'reviews.user', 'reviews.likedByUsers'])`。レビューは新しい順（※並び順は仮決定） |
| books.create | `$genres` | 全ジャンル。**`$book` は渡さない**（Blade が `isset($book)` で登録/編集を判定） |
| books.edit | `$book`, `$genres` | `$bookGenreIds` は Blade 内で作るので渡さない |
| reviews.edit | `$review` | `$review->book` を使う |
| genres.index | `$genres` | `withCount('books')`、ページネーションなし（`get()`） |
| genres.show | `$genre`, `$books` | `$books = $genre->books()->with('genres')->...->paginate(10)` |
| genres.create | — | |
| genres.edit | `$genre` | |
| favorites.index | `$books` | ログインユーザーの `favoriteBooks`、`paginate(10)` |
| ranking.index | `$rankedBooks` | `has('reviews')`＋`withAvg('reviews','rating')`＋`withCount('reviews')`、平均の降順、10件、ページネーションなし |

- **「新しい順」は `orderByDesc('created_at')->orderByDesc('id')`**（Seeder やテストで created_at が同じ秒になるため、id で順番を確定させる）
- 平均評価の表示形式（小数・星）は Blade 側で処理しているので、コントローラーは生の平均値を渡す

---

## 8. 画面遷移とフラッシュメッセージ（確定）

Blade でフラッシュを表示できるのは `books.index`（success）、`books.show`（success）、`genres.index`（success / error）のみ。

| 操作 | 成功時のリダイレクト先 | フラッシュ（キー：文言） |
|---|---|---|
| 書籍登録 | 登録した書籍の詳細 | success：`書籍を登録しました。` |
| 書籍更新 | 更新した書籍の詳細 | success：`書籍情報を更新しました。` |
| 書籍削除 | 書籍一覧 | success：`書籍を削除しました。` |
| レビュー投稿 | 対象書籍の詳細 | success：`レビューを投稿しました。` |
| レビュー更新 | 対象書籍の詳細 | success：`レビューを更新しました。` |
| レビュー削除 | 対象書籍の詳細 | success：`レビューを削除しました。` |
| お気に入り追加/解除 | **操作した画面に戻る**（`redirect()->back()`。書籍詳細・お気に入り一覧の両方にボタンがある） | success：`お気に入りに追加しました。` / `お気に入りを解除しました。`（`toggle()` の戻り値で出し分け） |
| いいね追加/取消 | 対象書籍の詳細 | **メッセージなし** |
| ジャンル登録 | ジャンル一覧 | success：`ジャンルを作成しました。` |
| ジャンル更新 | ジャンル一覧 | success：`ジャンルを更新しました。` |
| ジャンル削除（書籍の紐付けなし） | ジャンル一覧 | success：`ジャンルを削除しました。` |
| ジャンル削除（書籍の紐付けあり） | ジャンル一覧（削除しない） | error：`このジャンルには書籍が紐付いているため削除できません。` |
| 会員登録・ログイン | `/` | なし |
| ログアウト | `/login` | なし |

- バリデーションエラー時は、入力内容を保持して元の入力画面に戻す（レビュー投稿は書籍詳細、レビュー更新はレビュー編集画面）
- 他人の書籍・レビューの編集画面アクセス・更新・削除は **403**（Laravel 標準のエラー画面）

## 9. 認可（Policy）

- **BookPolicy**：`update` / `delete` → `$user->id === $book->user_id`
- **ReviewPolicy**：`update` / `delete` → `$user->id === $review->user_id`
- ジャンル・いいね・お気に入りには Policy を作らない
- 自分が登録した書籍にもレビューできる。同じ書籍に複数レビューできる。自分のレビューにもいいねできる
- 管理者権限は設けない

---

## 10. バリデーション（FormRequest・確定）

メッセージは「〇〇は必須です。」「〇〇は△△で入力してください。」の形で統一する。

### StoreBookRequest / UpdateBookRequest（Web）

| 項目 | ルール | メッセージ |
|---|---|---|
| title | `required\|string\|max:255` | タイトルは必須です。／タイトルは255文字以内で入力してください。 |
| author | `required\|string\|max:255` | 著者は必須です。／著者は255文字以内で入力してください。 |
| isbn | `required\|digits:13\|unique:books,isbn`（必須。更新時は `Rule::unique('books','isbn')->ignore($this->route('book'))`） | ISBNは必須です。／ISBNは13桁で入力してください。／そのISBNは既に使用されています。 |
| published_date | `nullable\|date`（任意。未来日も可） | 出版日は有効な日付形式で入力してください。 |
| description | `nullable\|string`（**文字数上限なし**） | — |
| image_url | `nullable\|url\|max:255`（形式のみ。存在確認や拡張子チェックはしない） | 画像URLは有効なURL形式で入力してください。／画像URLは255文字以内で入力してください。 |
| genres | `required\|array\|min:1` | ジャンルは1つ以上選択してください。 |
| genres.* | `integer\|distinct\|exists:genres,id` | 選択されたジャンルは存在しません。 |

ISBN は必須。**半角数字13桁のみ**受け付ける（全角数字・ハイフン入りはエラー）。出版日は任意。

Web の書籍更新は、フォームから全項目が送られる前提。任意項目（出版日・説明・画像URL）は、空で送った場合は null にし、送られなかった場合は変更しない（API の PUT の「送らなければ null」とは異なる）。必須項目（タイトル・著者・ISBN・ジャンル）が空、または送られていない場合は、更新せずに入力画面へ戻してエラーを表示する（§8。API では 422）。

### StoreReviewRequest / UpdateReviewRequest

| 項目 | ルール | メッセージ |
|---|---|---|
| rating | `required\|integer\|between:1,5` | 評価は必須です。／評価は1〜5の範囲で選択してください。 |
| comment | `required\|string\|max:1000` | コメントは必須です。／コメントは1000文字以内で入力してください。 |

### StoreGenreRequest / UpdateGenreRequest

| 項目 | ルール | メッセージ |
|---|---|---|
| name | `required\|string\|max:255\|unique:genres,name`（更新時は自身を除外） | ジャンル名は必須です。／ジャンル名は255文字以内で入力してください。／そのジャンル名は既に使用されています。 |

（ジャンルの `name` は会員登録の「お名前」と同じキーなので、必ず `messages()` で「ジャンル名」と明示する）

### 公開API（Api\V1）

- **IndexBookRequest**：keyword `nullable|string|max:255`、genre_id `nullable|integer|exists:genres,id`、page `nullable|integer|min:1`、per_page `nullable|integer|between:1,100`
- **StoreBookRequest / UpdateBookRequest**：Web 版と同じルール。user_id は「§16 で変更：受け取らず、トークンのユーザーを登録者にする」
- エラーメッセージは Web 版と同じ日本語

---

## 11. 公開API（確定：PM回答 確認⑥）

- `routes/api.php`、`Route::prefix('v1')` ＋ `apiResource('books', Api\V1\BookController::class)`、基本機能は認証なし
- API Resource（BookResource）で整形し、`data` キーで包む
- 各書籍の項目：id, title, author, isbn, published_date, description, image_url, average_rating, reviews_count, genres[{id, name}], created_at, updated_at
  - **登録者（user）はレスポンスに含めない**（確認⑥-1）
  - average_rating は小数第1位まで、レビューがない書籍は null（確認⑥-A）
- 詳細は上記に加えて reviews[{id, rating, comment, user_name, created_at}] を含める（新しい順）
  - レビューの投稿者は**名前のみ**（user_name）。IDやメールアドレスは含めない
- 一覧：デフォルト20件、per_page 1〜100（確認⑥-B）、新しい順（created_at 降順＋id 降順）
- 検索：keyword はタイトル OR 著者の部分一致、genre_id でジャンルの絞り込み。組み合わせ時に OR 条件で絞り込みが外れないよう、keyword の条件は where をグループ化する
- ステータス：取得200・登録201・更新200・削除204（ボディなし）・バリデーション422
- 存在しない書籍は 404 と `{"message": "書籍が見つかりませんでした。"}`（確認⑥-C。`app/Exceptions/Handler.php` で変換）
- `Accept: application/json` がなくても JSON で返すミドルウェアを api グループに追加
- user_id は「§16 で変更：受け取らず、トークンのユーザーを登録者にする」。登録・更新後は BookResource で書籍を返す
- 更新は PUT の全体更新（全必須項目が必要）。送らなかった任意項目（published_date、description、image_url）は null にする（ISBN は必須のため対象外）。PATCH は受け付けない

## 12. テスト（確定：確認⑧で認証済み）

設計済みのテストケースは別途管理表（BookShelf_ヒアリング管理.xlsx の「テスト設計」タブ、126件）にある。実装時の前提：

- `RefreshDatabase` ＋ Factory で必要なデータを作る（Seeder に依存しない）。BookFactory・GenreFactory・ReviewFactory を作成
- `tests/Unit` のモデルテストは `Tests\TestCase` を継承する（標準の `PHPUnit\Framework\TestCase` では DB が使えない）
- 認可エラーは 403 に加えて DB が変わっていないことを確認する
- 「新しい順」のテストは created_at を明示的にずらして作る
- カバレッジは `.env` を変えずに `sail exec -u sail -e XDEBUG_MODE=coverage laravel.test php artisan test --coverage` で計測する。目標は基本機能で 60% 超、応用機能では 80% 以上

## 13. 並び順（確定：自身の設計判断。PM了承済み 確認⑦）

- ランキングで平均評価が同じ場合：レビュー件数の多い順、それも同じ場合は id の降順（新しく登録された順）
- お気に入り一覧：お気に入りに追加した日時の新しい順（favorites.created_at 降順＋favorites.id 降順）
- 書籍詳細のレビュー一覧：投稿日時の新しい順
- ジャンル一覧：登録順（id 順）
- ジャンル詳細の書籍：新しい順

## 14. 読書計画（確認⑩で確定）

- 状態：in_progress（進行中）／completed（完了）／expired（期限切れ）。表示名は「進行中」「完了」「期限切れ」
- 期日は作成時・編集時とも今日以降のみ
- 同じユーザーが同じ書籍で進行中の計画を持てるのは1件まで。完了・期限切れの計画があっても新規作成できる
- 期限切れの計画の期日を今日以降に変更すると、状態を進行中に戻す。その際、同じ書籍で別の進行中の計画があればエラー
- 「読了する」は進行中・期限切れの計画で操作でき、状態を完了にし、操作日時を completed_at に記録する
- 完了の計画は編集できない（編集画面・更新とも 403）
- 削除はどの状態でもできる。削除すると、その計画の通知も一緒に削除する（§15）
- 他人の計画の編集・更新・読了・削除は 403（ReadingPlanPolicy）
- 更新の判定順は、権限（403）→ 入力内容（入力エラー）。UpdateReadingPlanRequest::authorize() で Policy（update）を呼び、コントローラーの `$this->authorize()` も残す。他人の計画・完了した計画は、入力が不正でも 403 にする
  - 理由：読書計画は本人しか見られないデータなので、入力チェックより先に権限を確かめ、他人の計画の有無や状態を漏らさないため（書籍は公開データなので、API の 422 → 403 の順はそのまま。§16）
- 作成画面の書籍プルダウンは全書籍をタイトル順
- 一覧は期日の近い順（同じなら id 順）
- 操作後は一覧へ戻り、success：「読書計画を作成しました。」「読書計画を更新しました。」「読書計画を完了しました。」「読書計画を削除しました。」
- エラーメッセージ：「書籍を選択してください。」「選択された書籍は存在しません。」「期日は必須です。」「期日は有効な日付形式で入力してください。」「期日は今日以降の日付を指定してください。」「この書籍は既に進行中の読書計画が存在します。」

## 15. リマインダー通知と日次バッチ（確認⑪で確定）

- 日次バッチは毎日 20:00（Asia/Tokyo）に Schedule で実行する。動作確認用にコマンドで手動実行もできる
- 処理の順番：① 期日を過ぎた進行中の計画を期限切れにする → ② 通知を送る（シーディングの計画3が「期限切れ化＋3日後の通知」の両方になるため）
- 通知は Notification（DatabaseChannel）で保存する。data に timing・title・body・reading_plan_id を入れる
- 通知の種類と条件：
  - three_days_before：進行中で、期日がちょうど3日後
  - on_due_date：進行中で、期日が今日
  - three_days_after：期限切れで、期日がちょうど3日前
- 通知の文言（PM 指定。記号・空白も正確に）：
  - three_days_before：タイトル「読書計画リマインド — 期限まであと 3 日」／本文「「{書籍タイトル}」の期限まで残り 3 日です。引き続き読書を進めましょう。」
  - on_due_date：タイトル「読書計画 — 本日が期限」／本文「「{書籍タイトル}」は本日が期限です。読了済みなら完了登録を、もう少し必要なら期限を変更してください。」
  - three_days_after：タイトル「読書計画 — 期限超過 3 日経過」／本文「「{書籍タイトル}」の期限から 3 日が経過しました。読了済みなら完了登録、続けるなら期限を変更してください。」
- 同日中の重複送信の防止は作らない（1日1回の実行が前提。README に記載）
- 実行しなかった日の通知は、後からまとめて送らない
- 完了した計画の通知は残す。読書計画を削除したら、その計画の通知も一緒に削除する（書籍の削除で計画が消える場合も含む）
- 通知一覧は新しい順で全件。既読後は通知一覧へ戻り「通知を既読にしました。」。他人の通知は 404

## 16. 公開APIの Sanctum 認証（確認⑫で確定）

- 書籍の登録・更新・削除（POST・PUT・DELETE）は auth:sanctum（Bearer トークン）。一覧・詳細（GET）は認証なし
- トークン発行用に POST /api/v1/tokens を追加する（email・password を受け取り、トークンを返す）。認証に失敗したら 422「ログイン情報が登録されていません。」
- トークン発行の成功は 201（POST で新しいものを作ったら 201、という API 全体のルールにそろえる）
- トークン発行の回数制限：Web のログイン（Fortify）と同じく、同じメールアドレスと IP の組み合わせで1分5回まで。超えたら 429
- 登録者はトークンのユーザー。リクエストの user_id は受け取らない
- 更新・削除は BookPolicy で登録者のみ
- 401 は Laravel 標準の「Unauthenticated.」のまま
- 403 は「この操作を実行する権限がありません。」
- エラーの判定順：認証（401）→ 書籍の存在（404）→ 入力内容（422）→ 権限（403）
- PATCH など登録されていないメソッドは、ルートを探す段階で 405 になるため、認証（401）より先に判定される
- トークンに有効期限は設けない
- README にトークンの発行方法と、トークンを使った API の呼び出し方を記載する

## 17. 確認⑬の回答（確定）

- ISBN は必須（出版日の任意はそのまま）。`books.isbn` は NOT NULL（UNIQUE のまま）。Web・API とも `required|digits:13|unique`（更新時は自分自身を除外）で、メッセージは「ISBNは必須です。」（§4・§10）
- API の PUT で、送らなかった任意項目を null にする対象は published_date・description・image_url のみ（ISBN は必須のため対象外。§11）。Web の更新は、送らなかった項目を変更しない（§10）
- ISBN 検索（GET `/books/isbn/{isbn}`、ルート名 `books.isbn`、auth）のエラーは `{"error": "メッセージ"}` で返す：
  - 形式エラー（422）：「ISBNは13桁で入力してください。」
  - 該当なし（404）：「書籍が見つかりませんでした。」
  - 通信失敗（502）：「API通信エラーが発生しました。」
- トークン発行の成功は 201。回数制限は、同じメールアドレスと IP の組み合わせで1分5回まで（超えたら 429）（§16）
- 書籍一覧（books.index）の `error` フラッシュは使わない
- CSV に関する機能は不要（作らない。確認⑬で実装不要と回答済み）