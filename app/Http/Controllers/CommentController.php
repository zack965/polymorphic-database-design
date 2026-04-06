<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Post;
use App\Models\Comment;

class CommentController extends Controller
{
    //
    public function addCommentToPost(Request $request, $postId)
    {
        $request->validate([
            'content' => 'required|string',
        ]);

        $post = Post::findOrFail($postId);

        $comment = $post->comments()->create([
            'body' => $request->content,
        ]);

        return response()->json([
            'message' => 'Comment added successfully',
            'data' => $comment,
        ], 201);
    }
    public function getParentOfComment(Comment $comment)
    {
        $comment->load('commentable');

        return response()->json([
            'comment' => $comment,
        ]);
    }
}
