# Polymorphic Database Design with Laravel

A practical demonstration of **polymorphic relationships** in Laravel 13, showing how a single `comments` table can serve multiple unrelated models — Posts, Courses, and Tickets — without duplicating schema or logic.

## What Is a Polymorphic Relationship?

A polymorphic relationship allows a single model to belong to more than one other model using a single association. Instead of creating `post_comments`, `course_comments`, and `ticket_comments` tables, you have one `comments` table with two special columns:

| Column | Purpose |
|---|---|
| `commentable_type` | The model class name (e.g. `App\Models\Post`) |
| `commentable_id` | The primary key of the related model |

This pair together uniquely identifies any parent record across any table.

## Database Schema

```
posts        courses        tickets
-----        -------        -------
id           id             id
title        title          title
description  description    description
created_at   created_at     created_at
updated_at   updated_at     updated_at

comments
--------
id
body
commentable_type   <-- e.g. "App\Models\Post"
commentable_id     <-- e.g. 5
user_id (nullable)
created_at
updated_at
```

## Project Structure

```
app/
├── Http/Controllers/
│   ├── CommentController.php   # Add comment, resolve parent
│   └── PostController.php      # List posts with/without comments
└── Models/
    ├── Comment.php             # morphTo (child side)
    ├── Course.php              # morphMany (parent side)
    ├── Post.php                # morphMany (parent side)
    └── Ticket.php              # morphMany (parent side)

database/
├── factories/
│   ├── CourseFactory.php
│   ├── PostFactory.php
│   └── TicketFactory.php
├── migrations/
│   ├── create_posts_table.php
│   ├── create_courses_table.php
│   ├── create_tickets_table.php
│   └── create_comments_table.php
└── seeders/
    ├── PostSeeder.php          # 15 posts
    ├── CourseSeeder.php        # 10 courses
    ├── TicketSeeder.php        # 20 tickets
    └── DatabaseSeeder.php
```

## Key Implementation

### Migration — the `morphs()` helper

```php
Schema::create('comments', function (Blueprint $table) {
    $table->id();
    $table->text('body');
    $table->morphs('commentable');  // creates commentable_type + commentable_id
    $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
    $table->timestamps();
});
```

### Models — parent side (`morphMany`)

```php
// Post.php, Course.php, Ticket.php — all identical
public function comments()
{
    return $this->morphMany(Comment::class, 'commentable');
}
```

### Models — child side (`morphTo`)

```php
// Comment.php
public function commentable()
{
    return $this->morphTo();
}
```

## API Endpoints

| Method | URL | Description |
|---|---|---|
| GET | `/api/posts` | All posts (no comments) |
| GET | `/api/posts/with-comments` | Posts with eager-loaded comments |
| POST | `/api/posts/{postId}/comments` | Add a comment to a post |
| GET | `/api/posts/{comment}/comment-parent` | Resolve a comment's parent |

### Add a Comment

```http
POST /api/posts/1/comments
Content-Type: application/json

{
    "content": "Great post!"
}
```

### Resolve a Comment's Parent

```http
GET /api/posts/3/comment-parent
```

Returns the comment along with its fully loaded `commentable` — which could be a Post, Course, or Ticket.

## Getting Started

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
composer run dev
```

## Tech Stack

- PHP 8.5
- Laravel 13
- SQLite (default)
- Pest v4 (testing)
- Laravel Pint (code style)


