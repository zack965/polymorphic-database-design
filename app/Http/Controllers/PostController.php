<?php

namespace App\Http\Controllers;

use App\Models\Post;

class PostController extends Controller
{
    public function getAllPostsWithoutComments()
    {
        return response()->json(
            Post::all()
        );
    }
    public function getAllPostsWithComments()
    {
        return response()->json(
            Post::with('comments')->get()
        );
    }
}
