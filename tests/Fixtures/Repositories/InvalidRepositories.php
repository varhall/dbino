<?php

namespace Varhall\Dbino\Tests\Repositories;

use Varhall\Dbino\Attributes\Handle;
use Varhall\Dbino\Repository;
use Varhall\Dbino\Tests\Models\Book;
use Varhall\Dbino\Tests\Models\Post;

#[Handle(Post::class)]
class DuplicatePostsRepository extends Repository
{
}

#[Handle(\stdClass::class)]
class NotModelRepository extends Repository
{
}

#[Handle(Book::class)]
class ConflictingBooksRepository extends Repository
{
}
