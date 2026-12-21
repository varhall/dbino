<?php

namespace Tests\Cases\Model;

use Tester\Assert;
use Tests\Engine\DatabaseTestCase;
use Varhall\Dbino\Tests\Models\Author;
use Varhall\Dbino\Tests\Models\Book;
use Varhall\Dbino\Tests\Models\Tag;

require_once __DIR__ . '/../../bootstrap.php';

class HasOneAuthor extends Author
{
    public function first_book()
    {
        return $this->hasOne(Book::class, 'author_id');
    }
}

class RelationsTest extends DatabaseTestCase
{
    public function testBelongsTo()
    {
        $book = Book::find(1);
        $author = $book->author();

        Assert::equal($book->author_id, $author->id);
        Assert::equal('Smith', $author->surname);
    }

    public function testBelongsToUnsaved()
    {
        $book = Book::instance([ 'author_id' => 1 ]);
        $author = $book->author();

        Assert::equal($book->author_id, $author->id);
        Assert::equal('Smith', $author->surname);
    }

    public function testHasMany()
    {
        $author = Author::find(1);
        $books = $author->books();

        foreach ($books as $book) {
            Assert::type(Book::class, $book);
            Assert::equal($author->id, $book->author_id);
        }

        $expected = [
            'PHP Tips & Tricks',
            'MySQL Queries'
        ];

        Assert::equal($expected, $books->map(function($item) { return $item->title; })->toArray());
    }

    public function testHasOne()
    {
        Assert::equal('PHP Tips & Tricks', HasOneAuthor::find(1)->first_book->title);
    }

    public function testHasOneMissing()
    {
        Assert::null(HasOneAuthor::withTrashed()->get(4)->first_book);
    }

    public function testHasManyQueryMethods()
    {
        $titles = fn($books) => $books->map(fn($book) => $book->title)->toArray();

        Assert::equal([ 'MySQL Queries' ], $titles(Author::find(1)->books()->available(true)));
        Assert::equal([ 'PHP Tips & Tricks', 'MySQL Queries' ], $titles(Author::find(1)->books()->availableIf(false, true)));
        Assert::equal([ 'MySQL Queries' ], $titles(Author::find(1)->books()->whereIf(true, 'price > ?', 60)));
    }

    public function testBelongsToMany()
    {
        $book = Book::find(1);
        $tags = $book->tags();

        $expected = [
            'MySQL',
            'XML',
            'PHP'
        ];

        Assert::equal($expected, $tags->map(function($item) { return $item->name; })->toArray());
    }

    public function testBelongsToManySoftDeletes()
    {
        $tag = Tag::find(1);
        $books = $tag->books();

        $expected = [
            'Einfach JavaScript',
            'Web programming'
        ];

        Assert::equal($expected, $books->map(function($item) { return $item->title; })->toArray());
    }

    public function testHasManyUnsaved()
    {
        Assert::exception(fn() => Author::instance()->books(), \Nette\InvalidStateException::class, '%a%is not saved');
    }

    public function testBelongsToManyUnsaved()
    {
        Assert::exception(fn() => Book::instance()->tags(), \Nette\InvalidStateException::class, '%a%is not saved');
    }
}

(new RelationsTest())->run();
