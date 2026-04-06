# Stop Creating Duplicate Tables — Use Polymorphic Relationships in Laravel

*How one table can serve Posts, Courses, and Tickets — without repeating yourself*

---

Most developers building comment systems do something like this:

```
post_comments
course_comments
ticket_comments
```

Three tables. Three migrations. Three sets of relationships. And every time a new commentable resource appears, you create another one.

There's a better way.

---

## The Problem with Naive Schema Design

Imagine you're building a platform where users can comment on Posts, Courses, and Tickets. The naive approach is a separate comment table per resource:

```sql
CREATE TABLE post_comments (
    id, body, post_id, user_id, timestamps
);

CREATE TABLE course_comments (
    id, body, course_id, user_id, timestamps
);

CREATE TABLE ticket_comments (
    id, body, ticket_id, user_id, timestamps
);
```

This works, but it has serious problems:

- **Duplicated schema** — the same columns defined three times
- **Duplicated logic** — separate controllers, separate queries, separate validation for what is conceptually the same operation
- **High maintenance cost** — add a new commentable type and you're writing another table, another model, another relationship

The root issue: your database schema is encoding *type* into *table names*, instead of into *data*.

---

## What Is a Polymorphic Relationship?

A polymorphic relationship allows one table to associate with multiple other tables through a pair of columns: a **type** column and an **id** column.

Instead of `post_id`, `course_id`, `ticket_id`, you have:

| Column | Example Value |
|---|---|
| `commentable_type` | `App\Models\Post` |
| `commentable_id` | `5` |

Together, these two columns point to *any* record in *any* table. One `comments` table serves all three resources.

---

## Building It in Laravel

### Step 1: The Comments Migration

Laravel's `morphs()` helper does the heavy lifting:

```php
Schema::create('comments', function (Blueprint $table) {
    $table->id();
    $table->text('body');

    // Creates commentable_type (string) and commentable_id (unsignedBigInteger)
    // Also adds a composite index for performance
    $table->morphs('commentable');

    $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
    $table->timestamps();
});
```

That single `morphs('commentable')` call expands into:
- `commentable_type` — a string column storing the model class
- `commentable_id` — an unsigned big integer storing the record's primary key
- A composite index on both columns for fast lookups

Your Posts, Courses, and Tickets tables are completely normal:

```php
Schema::create('posts', function (Blueprint $table) {
    $table->id();
    $table->string('title');
    $table->text('description');
    $table->timestamps();
});
```

No foreign key references to comments. No pivot tables. The `comments` table carries all the relationship information.

---

### Step 2: The Models

**Parent side — any model that *has* comments:**

```php
// Post.php
class Post extends Model
{
    use HasFactory;

    protected $fillable = ['title', 'description'];

    public function comments()
    {
        return $this->morphMany(Comment::class, 'commentable');
    }
}
```

`Course` and `Ticket` are identical — they both define the same `comments()` method with `morphMany`. This is the key insight: the relationship definition is *the same* regardless of which model is asking for its comments.

**Child side — the Comment model:**

```php
// Comment.php
class Comment extends Model
{
    protected $fillable = ['body', 'user_id'];

    public function commentable()
    {
        return $this->morphTo();
    }
}
```

`morphTo()` is where the magic happens. Laravel reads the `commentable_type` value, resolves it to the correct model class, and returns the parent object. One method call dynamically returns a `Post`, a `Course`, or a `Ticket` depending on what the stored type string says.

---

### Step 3: Writing the Controllers

There are two controllers: `PostController` for listing posts, and `CommentController` for comment creation and parent resolution.

#### PostController

```php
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
```

`getAllPostsWithoutComments` is a plain collection endpoint — useful when the consumer only needs post metadata and will request comments separately.

`getAllPostsWithComments` uses `Post::with('comments')`, which eager-loads all comments in a second query and maps them onto each post. Without `with()`, accessing `$post->comments` inside a loop would fire one query per post — the classic N+1 problem. Eager loading collapses that into two queries regardless of how many posts exist.

#### CommentController

```php
class CommentController extends Controller
{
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
```

**`addCommentToPost`** has three distinct responsibilities:

1. **Validation** — ensures `content` is present and a string before touching the database.
2. **Parent lookup** — `Post::findOrFail($postId)` throws a 404 automatically if the post doesn't exist, no manual check needed.
3. **Relationship-scoped create** — `$post->comments()->create(...)` is the key line. By calling `create` *through the relationship*, Laravel automatically writes `commentable_type = 'App\Models\Post'` and `commentable_id = $post->id` into the new row. You only pass the data that belongs to the comment itself (`body`). The polymorphic columns are handled entirely by Eloquent.

The response returns `201 Created` with the newly created comment object.

**`getParentOfComment`** demonstrates polymorphic resolution in reverse:

1. **Route model binding** — Laravel resolves `Comment $comment` automatically from the route parameter, no manual `find()` needed.
2. **Lazy eager loading** — `$comment->load('commentable')` fires a single additional query to fetch the parent. Laravel reads `commentable_type`, maps it to the correct model class, then queries that table using `commentable_id`.
3. **Dynamic return type** — the loaded `commentable` property will be a `Post`, `Course`, or `Ticket` instance depending on what type the comment belongs to. The serialized JSON reflects the full parent object under the `commentable` key.

The caller never needs to know which type it is receiving — the data carries that information.

---

### Step 4: The Routes

```php
Route::prefix('posts')->name('posts.')->group(function () {
    Route::get('/', [PostController::class, 'getAllPostsWithoutComments'])
        ->name('index');

    Route::get('/with-comments', [PostController::class, 'getAllPostsWithComments'])
        ->name('with-comments');

    Route::post('/{postId}/comments', [CommentController::class, 'addCommentToPost'])
        ->name('comments.store');

    Route::get('/{comment}/comment-parent', [CommentController::class, 'getParentOfComment'])
        ->name('comments.parent');
});
```

---

## How It Looks in the Database

After seeding (15 posts, 10 courses, 20 tickets), a few comments might look like this:

| id | body | commentable_type | commentable_id | user_id |
|---|---|---|---|---|
| 1 | "Great post!" | App\Models\Post | 3 | null |
| 2 | "Really helpful" | App\Models\Course | 7 | null |
| 3 | "Needs attention" | App\Models\Ticket | 12 | null |
| 4 | "Agreed" | App\Models\Post | 3 | null |

Rows 1 and 4 are both comments on Post #3. Row 2 is a comment on Course #7. Row 3 is a comment on Ticket #12. All in the same table.

---

## Querying Polymorphic Relationships

**Get all comments for a post:**

```php
$post = Post::find(3);
$comments = $post->comments; // Collection of Comment models
```

**Get all comments with their parent, eager-loaded:**

```php
Post::with('comments')->get();
```

**Resolve a comment back to its parent:**

```php
$comment = Comment::find(1);
$parent = $comment->commentable; // Returns a Post instance
```

**Constrain to a specific morphable type (Laravel's `morphTo` constraint):**

```php
Comment::whereHasMorph('commentable', Post::class, function ($query) {
    $query->where('title', 'like', '%laravel%');
})->get();
```

---

## The N+1 Problem — and How to Avoid It

If you load comments without eager loading their parents, you'll hit N+1:

```php
// BAD: fires one query per comment to load the parent
$comments = Comment::all();
foreach ($comments as $comment) {
    echo $comment->commentable->title; // N queries
}
```

Fix it with `with`:

```php
// GOOD: two queries total
$comments = Comment::with('commentable')->get();
```

Laravel handles the grouping internally — it batches the IDs by type and fires one query per morph type.

---

## When Should You Use Polymorphic Relationships?

Use them when:

- Multiple unrelated models share the same child resource (comments, likes, tags, images, attachments, notifications)
- You want a single source of truth for a concept that applies across types
- Adding a new resource type should not require a new table

Avoid them when:

- You need strict foreign key enforcement at the database level (polymorphic columns can't have traditional FK constraints)
- The parent types have meaningfully different shapes for the child data (in that case, separate tables make the schema more explicit)
- Your query patterns require joining across the type boundary at scale — benchmark first

---

## Seeding the Database

The project includes seeders for quick local development:

```php
// DatabaseSeeder.php
public function run(): void
{
    $this->call([
        TicketSeeder::class,   // 20 tickets
        CourseSeeder::class,   // 10 courses
        PostSeeder::class,     // 15 posts
    ]);
}
```

Each seeder uses a factory:

```php
// PostSeeder.php
public function run(): void
{
    Post::factory(15)->create();
}
```

Spin up with:

```bash
php artisan migrate:fresh --seed
```

---

## Running the API

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Then try:

```bash
# List all posts
curl http://localhost:8000/api/posts

# List posts with their comments
curl http://localhost:8000/api/posts/with-comments

# Add a comment to post #1
curl -X POST http://localhost:8000/api/posts/1/comments \
  -H "Content-Type: application/json" \
  -d '{"content": "This is a comment"}'

# Resolve a comment's parent
curl http://localhost:8000/api/posts/1/comment-parent
```

---

## Extending the Pattern

The real power shows when you add a new commentable type. Want Video comments?

1. Create the `videos` migration and model (5 minutes)
2. Add `morphMany` to `Video` — one line
3. Done

No new comments table. No new comment controller. No migration changes to `comments`. The existing system absorbs the new type automatically.

---

## Summary

Polymorphic relationships solve a real design problem: when a concept (commenting, tagging, liking) applies to many unrelated models, duplicating tables is the wrong answer. Laravel's `morphMany` / `morphTo` pair gives you:

- **One table** for comments, regardless of how many commentable types exist
- **Type safety** via the `commentable_type` column
- **Automatic resolution** — Laravel figures out which model to instantiate
- **Eager loading** that avoids N+1 across all morph types

The implementation is clean, the schema stays flat, and adding new resource types costs almost nothing.

---

*The full source code is available at the project repository. Built with Laravel 13, PHP 8.5, and Pest v4.*
