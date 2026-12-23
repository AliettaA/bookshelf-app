<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReviewRequest;
use App\Http\Requests\UpdateReviewRequest;
use App\Models\Book;
use App\Models\Review;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * レビューの投稿・編集・更新・削除を扱うコントローラー。
 *
 * 編集・更新・削除は、ReviewPolicy で投稿者本人だけに許可する。
 */
class ReviewController extends Controller
{
    /**
     * ログインユーザーのレビューを書籍に投稿して、書籍の詳細へ移動する。
     *
     * @param  StoreReviewRequest  $request  検証済みの投稿リクエスト（rating・comment）
     * @param  Book  $book  レビューする書籍
     * @return RedirectResponse 書籍詳細へのリダイレクト（success：レビューを投稿しました。）
     */
    public function store(StoreReviewRequest $request, Book $book): RedirectResponse
    {
        $book->reviews()->create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
        ]);

        return redirect()
            ->route('books.show', $book)
            ->with('success', 'レビューを投稿しました。');
    }

    /**
     * レビューの編集画面を表示する。
     *
     * @param  Review  $review  編集するレビュー
     * @return View 編集画面（reviews.edit）。対象の書籍を読み込んだ $review を渡す
     *
     * @throws AuthorizationException 投稿者本人でない場合（403）
     */
    public function edit(Review $review): View
    {
        $this->authorize('update', $review);

        $review->load('book');

        return view('reviews.edit', compact('review'));
    }

    /**
     * レビューを更新して、対象書籍の詳細へ移動する。
     *
     * @param  UpdateReviewRequest  $request  検証済みの更新リクエスト（rating・comment）
     * @param  Review  $review  更新するレビュー
     * @return RedirectResponse 書籍詳細へのリダイレクト（success：レビューを更新しました。）
     *
     * @throws AuthorizationException 投稿者本人でない場合（403）
     */
    public function update(UpdateReviewRequest $request, Review $review): RedirectResponse
    {
        $this->authorize('update', $review);

        $review->update($request->validated());

        return redirect()
            ->route('books.show', $review->book_id)
            ->with('success', 'レビューを更新しました。');
    }

    /**
     * レビューを削除して、対象書籍の詳細へ移動する。
     *
     * レビューへのいいねは外部キーの cascadeOnDelete で一緒に消える。
     * 削除は1つのトランザクションで行う。
     *
     * @param  Review  $review  削除するレビュー
     * @return RedirectResponse 書籍詳細へのリダイレクト（success：レビューを削除しました。）
     *
     * @throws AuthorizationException 投稿者本人でない場合（403）
     */
    public function destroy(Review $review): RedirectResponse
    {
        $this->authorize('delete', $review);

        DB::transaction(fn () => $review->delete());

        return redirect()
            ->route('books.show', $review->book_id)
            ->with('success', 'レビューを削除しました。');
    }
}
