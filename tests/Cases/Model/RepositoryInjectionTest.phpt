<?php

namespace Tests\Cases\Model;

use Nette\MemberAccessException;
use Tester\Assert;
use Tests\Engine\DatabaseTestCase;
use Varhall\Dbino\Tests\Models\ArchivedPost;
use Varhall\Dbino\Tests\Models\Post;
use Varhall\Dbino\Tests\Models\Tag;
use Varhall\Dbino\Tests\Repositories\PostsRepository;

require_once __DIR__ . '/../../bootstrap.php';

class RepositoryInjectionTest extends DatabaseTestCase
{
    private function injected(): PostsRepository
    {
        return $this->getContainer()->getByType(PostsRepository::class);
    }

    public function testInjectedRepositoryIsReady()
    {
        $repository = $this->injected();

        Assert::equal('Hello world', $repository->find(1)->title);
        Assert::null($repository->find(3));
    }

    public function testModelFindsRepositoryByAttribute()
    {
        Assert::same(PostsRepository::class, Post::configuration()->repository);
    }

    public function testStaticCallsUseInjectedInstance()
    {
        Assert::same($this->injected(), $this->dbino->repository(Post::class));

        $titles = Post::latest()->map(fn($post) => $post->title)->toArray();
        Assert::equal([ 'Bye world', 'Good morning world', 'Hello world' ], $titles);
    }

    public function testSetupAndEventsRunOnce()
    {
        $repository = $this->injected();
        $events = $repository->creatingEvents;

        Post::create([ 'title' => 'First' ]);
        Post::create([ 'title' => 'Second' ]);

        Assert::same(1, $repository->setups);
        Assert::same($events + 2, $repository->creatingEvents);
    }

    public function testWithoutScopeDoesNotLeak()
    {
        Assert::same(5, Post::unscoped('customer_id')->count());
        Assert::same(3, Post::all()->count());
    }

    public function testRepositoryClassReusedByAnotherModel()
    {
        $repository = $this->dbino->repository(ArchivedPost::class);

        Assert::type(PostsRepository::class, $repository);
        Assert::notSame($this->injected(), $repository);
        Assert::type(ArchivedPost::class, $repository->find(3));
    }

    public function testMissingMethodHint()
    {
        Assert::exception(fn() => Tag::findByName('PHP'), MemberAccessException::class, '%a%#[Handle(%a%');
    }
}

(new RepositoryInjectionTest())->run();
