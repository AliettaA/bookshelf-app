<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexBookRequest;
use App\Http\Requests\Api\V1\StoreBookRequest;
use App\Http\Requests\Api\V1\UpdateBookRequest;
use App\Http\Resources\BookResource;
use App\Models\Book;
use App\Models\ReadingPlan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * 公開 API（v1）の書籍の一覧・詳細・登録・更新・削除を扱うコントローラー。
 *
 * 登録・更新・削除は Sanctum のトークン認証が必要。一覧・詳細は認証なしで使える。
 */
class BookController extends Controller
{
    /** 1ページの件数の初期値（per_page を指定しなかった場合） */
    private const DEFAULT_PER_PAGE = 20;

    /**
     * 書籍一覧を、キーワード検索・ジャンル絞り込みをして返す。
     *
     * keyword はタイトルまたは著者の部分一致（% と _ は文字として扱う）、genre_id はそのジャンルに紐付く書籍に絞り込む。
     * 並びは新しい順（created_at の降順、同じなら id の降順）。1ページの件数は per_page で、未指定なら20件。
     * ページのリンクには検索条件を引き継ぐ（withQueryString）。
     *
     * @param  IndexBookRequest  $request  検証済みの一覧リクエスト（keyword・genre_id・page・per_page）
     * @return AnonymousResourceCollection 書籍一覧（BookResource のコレクション。ページネーション付き）
     */
    public function index(IndexBookRequest $request): AnonymousResourceCollection
    {
        $keyword = $request->validated('keyword');
        $genreId = $request->validated('genre_id');

        $books = Book::with('genres')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->when($keyword !== null, function ($query) use ($keyword) {
                // LIKE のワイルドカード（% と _）は文字として扱う
                $pattern = '%'.addcslashes($keyword, '\\%_').'%';

                // OR で genre_id の絞り込みが外れないよう、keyword の条件はグループ化する
                $query->where(function ($query) use ($pattern) {
                    $query->where('title', 'like', $pattern)
                        ->orWhere('author', 'like', $pattern);
                });
            })
            ->when($genreId !== null, function ($query) use ($genreId) {
                $query->whereHas('genres', fn ($query) => $query->where('genres.id', $genreId));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->validated('per_page') ?? self::DEFAULT_PER_PAGE)
            ->withQueryString();

        return BookResource::collection($books);
    }

    /**
     * 書籍の詳細を、ジャンル・新しい順のレビュー・平均評価・レビュー件数と一緒に返す。
     *
     * @param  Book  $book  表示する書籍
     * @return BookResource 書籍の詳細
     */
    public function show(Book $book): BookResource
    {
        return new BookResource($this->loadDetail($book));
    }

    /**
     * 書籍を登録し、ジャンルを紐付けて、登録した書籍を返す。
     *
     * 登録者はトークンのユーザーにする。書籍の作成とジャンルの紐付けは1つのトランザクションで行う。
     *
     * @param  StoreBookRequest  $request  検証済みの登録リクエスト
     * @return JsonResponse 登録した書籍（BookResource）。ステータスは 201
     */
    public function store(StoreBookRequest $request): JsonResponse
    {
        $book = DB::transaction(function () use ($request) {
            $book = $request->user()->books()->create($request->safe()->except('genres'));
            $book->genres()->sync($request->validated('genres'));

            return $book;
        });

        return (new BookResource($this->loadDetail($book)))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * 書籍を全体更新し、ジャンルの紐付けを入れ替えて、更新後の書籍を返す。
     *
     * 送られなかった任意項目は null になる（UpdateBookRequest で補う）。
     * 書籍の更新とジャンルの紐付けは1つのトランザクションで行う。
     *
     * @param  UpdateBookRequest  $request  検証済みの更新リクエスト
     * @param  Book  $book  更新する書籍
     * @return BookResource 更新後の書籍
     *
     * @throws AuthorizationException 登録者本人でない場合（403）
     */
    public function update(UpdateBookRequest $request, Book $book): BookResource
    {
        $this->authorize('update', $book);

        DB::transaction(function () use ($request, $book) {
            $book->update($request->safe()->except('genres'));
            $book->genres()->sync($request->validated('genres'));
        });

        return new BookResource($this->loadDetail($book));
    }

    /**
     * 書籍を削除する。
     *
     * 読書計画は外部キーの cascadeOnDelete で一緒に消えるが、その通知は消えないため、
     * 書籍を削除する前に計画の ID を取り出して削除する。通知と書籍の削除は1つのトランザクションで行う。
     *
     * @param  Book  $book  削除する書籍
     * @return Response ボディなしの 204
     *
     * @throws AuthorizationException 登録者本人でない場合（403）
     */
    public function destroy(Book $book): Response
    {
        $this->authorize('delete', $book);

        DB::transaction(function () use ($book): void {
            ReadingPlan::deleteNotificationsFor($book->readingPlans()->pluck('id'));
            $book->delete();
        });

        return response()->noContent();
    }

    /**
     * 詳細・登録・更新で共通の形（ジャンル・新しい順のレビュー・平均評価・件数）にする。
     *
     * @param  Book  $book  読み込み対象の書籍
     * @return Book ジャンル・レビュー（投稿者つき）・平均評価・レビュー件数を読み込んだ書籍
     */
    private function loadDetail(Book $book): Book
    {
        return $book
            ->load([
                'genres',
                'reviews' => fn ($query) => $query->orderByDesc('created_at')->orderByDesc('id'),
                'reviews.user',
            ])
            ->loadAvg('reviews', 'rating')
            ->loadCount('reviews');
    }
}
