# Dependency injection & testing

- [Services](#services)
- [How static calls work](#how-static-calls-work)
- [Injecting repositories](#injecting-repositories)
- [Testing](#testing)

Static calls such as `Author::find(1)` are convenient in presenters and templates. In services, receiving dependencies through the constructor keeps them explicit and lets you test them without a database. Dbino supports both.

## Services

`DbinoExtension` registers these services:

| Service | Use |
|---|---|
| `Varhall\Dbino\Dbino` | `repository($modelClass)` returns the repository of any model, `explorer()` the Nette `Explorer` |
| `Varhall\Dbino\Casts\AttributeCastFactory` | creates casts, used internally |

Inject `Dbino` when a service works with several models, or with models without a custom repository:

```php
class AuthorFacade
{
    public function __construct(
        private Dbino $dbino,
    ) {}

    public function enabled(): Collection
    {
        return $this->dbino->repository(Author::class)->where('enabled', true);
    }
}
```

## How static calls work

Static calls need to find `Dbino` without DI. When the container is created, the extension stores the `Dbino` service in `Varhall\Dbino\DbinoLocator`, and static calls take it from there. Using a model before the container exists throws `Nette\InvalidStateException`: "Dbino is not initialized".

This matters in scripts and tests that build their own container: create the container (or call `DbinoLocator::set($dbino)`) before the first static call.

> [!NOTE]
> `Dbino::initialize()` and `Dbino::instance()` from older versions still work and use the locator, but are deprecated.

## Injecting repositories

A repository can be injected directly if it declares the model it handles with the `#[Handle]` attribute and is registered in DI:

```php
namespace App\Repositories;

use App\Models\Author;
use Varhall\Dbino\Attributes\Handle;
use Varhall\Dbino\Collections\Collection;
use Varhall\Dbino\Repository;

#[Handle(Author::class)]
class AuthorRepository extends Repository
{
    public function findByEmail(string $email): ?Author
    {
        return $this->all()->where('email', $email)->first();
    }
}
```

```neon
services:
    - App\Repositories\AuthorRepository
```

The model then doesn't need to override `repository()`. The injected instance is the same one static calls use, so `Author::findByEmail()` keeps working and [repository events](events.md#repository-events) fire for both:

```php
class AuthorFacade
{
    public function __construct(
        private AuthorRepository $authors,
    ) {}

    public function displayName(string $email): string
    {
        $author = $this->authors->findByEmail($email);

        return $author ? "{$author->name} {$author->surname}" : 'unknown';
    }
}
```

Rules:

- `#[Handle]` binds exactly the given class. Subclasses of the model use the generic repository unless a repository handles them too.
- Only one repository may handle a model; otherwise the container fails to compile. The container also fails if the handled class is not a model.
- If the model overrides `repository()` as well, it must return the same class, otherwise the first use of the model throws `Nette\InvalidStateException`.
- A repository without `#[Handle]` keeps working through the model's `repository()`. It can still be registered in DI to get constructor dependencies, but then use it through the model or `Dbino` rather than injecting it, because it is configured only when Dbino hands it out.

You can let Nette find repositories automatically using the `search` section:

```neon
search:
    repositories:
        in: %appDir%/Repositories
        extends: Varhall\Dbino\Repository
```

> [!NOTE]
> In debug mode Nette rebuilds the container when a configuration file changes, and Dbino makes it rebuild when a repository with `#[Handle]` changes. A repository class *added* to a `search` directory is found only after the container is rebuilt for another reason, so clear `temp/cache` after adding one, or register it explicitly. In production mode the container is never rebuilt automatically; clear the cache on deploy as usual.

## Testing

### Services with injected repositories

Mock the repository; no database or container is needed. A model instance for the mock can be created directly with a mocked `Dbino`:

```php
use Mockery;
use Tester\Assert;
use Varhall\Dbino\Dbino;

$author = (new Author(Mockery::mock(Dbino::class)))->fill([
    'name'    => 'Hans',
    'surname' => 'Winkler',
]);

$authors = Mockery::mock(AuthorRepository::class);
$authors->shouldReceive('findByEmail')->with('hans@example.com')->andReturn($author);

$facade = new AuthorFacade($authors);

Assert::same('Hans Winkler', $facade->displayName('hans@example.com'));
```

Reading attributes that have a [cast](casting.md#attribute-casting) asks `Dbino` for the cast, so mock `Dbino::cast()` too, or use a real container in that case.

### Code using static calls

Code that calls models statically needs a database. Create the container from your test configuration, which also initializes the locator, and run the test against a test database:

```php
$container = $configurator->createContainer();

Assert::same('Hans', Author::find(1)->name);
```
