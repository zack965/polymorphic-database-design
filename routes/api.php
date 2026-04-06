<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');


use App\Http\Controllers\PostController;
use App\Http\Controllers\CommentController;

Route::prefix('posts')->name('posts.')->group(function () {

    Route::get('/', [PostController::class, 'getAllPostsWithoutComments'])
        ->name('index');

    Route::get('/with-comments', [PostController::class, 'getAllPostsWithComments'])
        ->name('with-comments');

    Route::post('/{postId}/comments', [CommentController::class, 'addCommentToPost'])
        ->name('comments.store');
    Route::get('/{comment}/comment-parent', [CommentController::class, 'getParentOfComment'])
        ->name('comments.store');
});
