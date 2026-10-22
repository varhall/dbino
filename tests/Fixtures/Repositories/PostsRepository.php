<?php

namespace Varhall\Dbino\Tests\Repositories;

use Varhall\Dbino\Attributes\Handle;
use Varhall\Dbino\Collections\Collection;
use Varhall\Dbino\Repository;
use Varhall\Dbino\Tests\Models\Post;

#[Handle(Post::class)]
class PostsRepository extends Repository
{
    public int $setups = 0;

    public int $creatingEvents = 0;

    public function setup(): void
    {
        $this->setups++;

        $this->on('creating', function() {
            $this->creatingEvents++;
        });
    }

    public function latest(): Collection
    {
        return $this->all()->order('id DESC');
    }
}
