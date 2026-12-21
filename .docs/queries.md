# Queries

- [Collections](#collections)
  - [Query methods](#query-methods)
  - [Fetching results](#fetching-results)
  - [Collection helpers](#collection-helpers)
  - [Converting to arrays](#converting-to-arrays)
- [Repositories](#repositories)
  - [Custom repository](#custom-repository)
  - [Custom query methods](#custom-query-methods)
  - [Conditional calls](#conditional-calls)

## Collections

`Model::all()`, `Model::where()` and relations return a `Varhall\Dbino\Collections\Collection`. It wraps a Nette `Selection`: you build the query with the usual Nette methods and the SQL runs only when you read the data. Rows are returned as model instances instead of `ActiveRow`.

```php
$authors = Author::all()
    ->where('name', 'John')
    ->where('age > ?', 30)
    ->order('age DESC')
    ->limit(10);

foreach ($authors as $author) {
    echo $author->name;     // $author is an Author
}
```

[Scopes](models.md#scopes) of the model are already applied to every collection.

### Query methods

All query methods of [Nette Selection](https://doc.nette.org/en/database/explorer) are available and return the same collection, so they can be chained: `where()`, `whereOr()`, `wherePrimary()`, `order()`, `limit()`, `page()`, `select()`, `group()`, `having()`, `alias()`, `joinWhere()`.

A collection can be used as a subquery parameter:

```php
$johns = Author::where('name', 'John')->select('id');
$books = Book::where('author_id', $johns);
```

`getSelection()` returns the underlying Nette `Selection` when you need it directly.

### Fetching results

| Method | Returns |
|---|---|
| iterating, `fetchAll()` | models |
| `fetch()`, `first()` | first model or `null` |
| `get($id)`, `$collection[$id]` | model by primary key or `null` |
| `count()` | number of rows; `count('*')` runs a `COUNT` query |
| `isEmpty()` | `true` if there are no rows |
| `min($column)`, `max($column)`, `sum($column)` | aggregate value |
| `fetchField($column)` | single value |
| `keys()` | primary keys |
| `values()` | models as a plain `ArrayCollection` |
| `fetchPairs($key, $value)` | raw Nette rows or values |
| `fetchAssoc($path)` | nested arrays of raw column values |

> [!NOTE]
> `fetchPairs()` and `fetchAssoc()` return Nette data, not models, so casts, accessors and dynamic properties are not applied. Use `fetchPairs($key, $value)` for scalar values, or build the array from models: `$authors->map(...)`.

`insert()`, `update()` and `delete()` on a collection are Nette mass operations, see [Mass updates](models.md#mass-updates).

### Collection helpers

Collections implement `Varhall\Utilino\Collections\ICollection`. These helpers run the query, then work with the fetched models in PHP:

```php
$names = Author::where('enabled', true)->map(fn(Author $author) => $author->name);

$hasAdult = Author::all()->any(fn(Author $author) => $author->age >= 18);
```

| Helper | Description |
|---|---|
| `map($fn)`, `filter($fn)`, `filterKeys($keys)` | transform or filter items |
| `every($fn)`, `any($fn)` | test items |
| `reduce($fn, $initial)` | fold items into one value |
| `sort($fn)`, `reverse()` | reorder items |
| `first($fn)`, `last($fn)` | first or last item, optionally matching `$fn` |
| `each($fn)` | call `$fn($item, $key, $index)` for every item; return `false` to stop |
| `merge($items)`, `push($item)`, `prepend($item)`, `pad($size, $value)`, `pop()`, `shift()`, `flatten()` | array-like operations |
| `pipe($fn)` | pass the collection to `$fn` and return its result |

Helpers that return a collection return an in-memory `ArrayCollection`, so you can't add SQL conditions after them, and they don't change the database. `push()`, `pop()` and similar work on a copy of the fetched data.

Because filtering in PHP loads all rows first, prefer `where()` for large tables.

`chunk()` processes large results in batches of separate queries:

```php
Author::all()->chunk(500, function(Collection $chunk, int $index) {
    foreach ($chunk as $author) {
        // ...
    }
});
```

### Converting to arrays

| Method | Returns |
|---|---|
| `asArray()` | list of models |
| `toArray()` | list of arrays, each model converted by its `toArray()` |
| `toJson()`, `json_encode($collection)` | JSON of `toArray()` |

See [Serialization](casting.md#serialization) for how models are converted.

## Repositories

Every model has a repository, an instance of `Varhall\Dbino\Repository`, which holds the queries for that model. Static calls on the model are forwarded to it, so these two lines are the same:

```php
Author::find(1);
$dbino->repository(Author::class)->find(1);
```

The base repository provides `all()`, `where()`, `find()`, `findOrFail()`, `findOrDefault()`, `instance()`, `create()`, `columns()` and `withoutScope()`.

### Custom repository

Put your own queries into a repository class:

```php
namespace App\Repositories;

use Varhall\Dbino\Collections\Collection;
use Varhall\Dbino\Repository;

class AuthorRepository extends Repository
{
    public function findByName(string $name): Collection
    {
        return $this->all()->where('name', $name);
    }
}
```

Tell the model to use it by overriding `repository()`:

```php
class Author extends Model
{
    protected function repository(): string
    {
        return AuthorRepository::class;
    }

    protected function table()
    {
        return 'authors';
    }
}
```

Every public repository method can then be called on the model:

```php
$authors = Author::findByName('John');
```

Instead of overriding `repository()`, the repository can declare its model using `#[Handle(Author::class)]` and be registered in DI. Then you can also inject it into your services; see [Injecting repositories](dependency-injection.md#injecting-repositories).

Override `setup()` in the repository to run code once after it is created, for example to register [repository events](events.md#repository-events). If the repository needs other services in its constructor, it must be registered in DI.

### Custom query methods

A repository method named `where{Name}` becomes a chainable method `{name}()` on the model's collections, including collections returned by [relations](relations.md). It receives the collection as the first argument:

```php
class AuthorRepository extends Repository
{
    public function whereEnabled(Collection $collection, bool $value = true): Collection
    {
        return $collection->where('enabled', $value);
    }
}
```

Call it without the `where` prefix:

```php
$authors = Author::where('name', 'John')->enabled();
$authors = Author::all()->enabled(false);
```

> [!WARNING]
> Call `->enabled()`, not `->whereEnabled()`; the second one would look for `whereWhereEnabled`. A method that is not found anywhere is silently ignored and returns the collection unchanged, so a typo removes the condition without an error. Check the result of new query methods in a test.

### Conditional calls

Appending `If` to any collection method makes it conditional. The first argument is the condition; if it is falsy, the call is skipped, otherwise the method is called with the remaining arguments:

```php
$authors = Author::all()
    ->whereIf($onlyActive, 'enabled', true)
    ->enabledIf($onlyActive)                  // custom query method
    ->orderIf($sort !== null, $sort);
```

This keeps filters from forms in one chain without `if` blocks.
