<?php

namespace Tests\Cases\Model;

use Tester\Assert;
use Tests\Engine\DatabaseTestCase;
use Varhall\Dbino\Repository;
use Varhall\Dbino\Tests\Models\Author;
use Varhall\Dbino\Tests\Models\Book;
use Varhall\Dbino\Tests\Models\Tag;

require_once __DIR__ . '/../../bootstrap.php';

class RepositoryTest extends DatabaseTestCase
{
    public function testRepositoryMethod()
    {
        $data = Book::findAvailable();

        $expected = [
            'MySQL Queries',
            'Einfach JavaScript',
            'Web programming',
            'Oracle',
        ];

        Assert::equal($expected, $data->map(function($item) { return $item->title; })->toArray());
    }

    public function testFindMultiple()
    {
        $data = Book::find([1, 2, 3]);

        $expected = [
            'PHP Tips & Tricks',
            'MySQL Queries',
            'Einfach JavaScript',
        ];

        Assert::equal($expected, $data->map(function($item) { return $item->title; })->toArray());
    }

    public function testGenericRepositoryIsNotShared()
    {
        Assert::notSame($this->dbino->repository(Author::class), $this->dbino->repository(Tag::class));
    }

    public function testHeldRepositoryKeepsItsModel()
    {
        $authors = $this->dbino->repository(Author::class);
        Tag::find(1);

        Assert::type(Author::class, $authors->find(1));
    }

    public function testWithoutScopeDoesNotLeak()
    {
        $authors = $this->dbino->repository(Author::class);

        Assert::same(4, $authors->withoutScope('soft-delete')->count());
        Assert::same(3, $authors->all()->count());
    }

    public function testSetupRunsOnce()
    {
        $repository = new class extends Repository {
            public int $setups = 0;

            public function setup(): void
            {
                $this->setups++;
            }
        };

        $repository->bootstrap(Author::configuration(), $this->dbino->explorer());
        $repository->bootstrap(Author::configuration(), $this->dbino->explorer());

        Assert::same(1, $repository->setups);
    }
}

(new RepositoryTest())->run();
