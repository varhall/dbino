<?php

namespace Varhall\Dbino\Tests\Models;

use Varhall\Dbino\Model;
use Varhall\Dbino\Tests\Repositories\PostsRepository;

/**
 * Reuses the repository class bound to Post
 */
class ArchivedPost extends Model
{
    protected function repository(): string
    {
        return PostsRepository::class;
    }

    protected function table()
    {
        return 'posts';
    }
}
