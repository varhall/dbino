![](https://heatbadger.now.sh/github/readme/varhall/dbino/)

<p align=center>
  <a href="https://github.com/varhall/dbino/actions"><img src="https://badgen.net/github/checks/varhall/dbino/master"></a>
  <a href="https://coveralls.io/r/varhall/dbino"><img src="https://badgen.net/coveralls/c/github/varhall/dbino"></a>
  <a href="https://packagist.org/packages/varhall/dbino"><img src="https://badgen.net/packagist/dm/varhall/dbino"></a>
  <a href="https://packagist.org/packages/varhall/dbino"><img src="https://badgen.net/packagist/v/varhall/dbino"></a>
</p>
<p align=center>
  <a href="https://packagist.org/packages/varhall/dbino"><img src="https://badgen.net/packagist/php/varhall/dbino"></a>
  <a href="https://github.com/varhall/dbino"><img src="https://badgen.net/github/license/varhall/dbino"></a>
</p>

Dbino is an Active Record layer for [Nette Database](https://doc.nette.org/en/database). Every table gets a model class you query and save through, with attribute casting, events, scopes, relations and ready-made behaviours on top of Nette Database Explorer.

```php
$author = Author::find(1);
$author->name = 'Johann';
$author->save();

$books = $author->books->where('available', true)->order('title');
```

## Features

- [Models](.docs/models.md): reading and writing attributes, saving, deleting, duplicating, scopes, timestamps, soft deletes
- [Queries](.docs/queries.md): lazy collections with all Nette `Selection` methods, repositories with custom query methods
- [Relations](.docs/relations.md): one-to-many, one-to-one, belongs-to and many-to-many with attach / detach / sync
- [Mutators & casting](.docs/casting.md): accessors, mutators, built-in and custom casts, JSON, UUID, password hashing, serialization
- [Events](.docs/events.md): model and repository lifecycle events
- [Tree nodes](.docs/tree-node.md): nested set hierarchies
- [Dependency injection & testing](.docs/dependency-injection.md): inject repositories into services and test them without a database

## Installation

```bash
composer require varhall/dbino
```

Register the extension next to your database configuration:

```neon
extensions:
    dbino: Varhall\Dbino\DI\DbinoExtension
```

Then define a model:

```php
use Varhall\Dbino\Model;

class Author extends Model
{
    protected function table()
    {
        return 'authors';
    }
}
```

See the [documentation](.docs/README.md) for everything else.

## Versions

| State  | Version | Branch | Nette Database | PHP  |
|--------|---------|--------|----------------|------|
| stable | `^1.0`  | `v1.0` | 3.1            | 8.0+ |
| stable | `^2.0`  | `v2.0` | 3.2+           | 8.1+ |

## Development

The tests are written for [Nette Tester](https://tester.nette.org) and run against a real MySQL / MariaDB server. Each test creates and drops its own database, so the configured user needs the rights to do that.

```bash
composer install
```

```bash
DATABASE_DSN='mysql:host=127.0.0.1' DATABASE_USER=root DATABASE_PASSWORD=secret make tests
```

Run a single file with `make tests FILE=Model/RepositoryTest.phpt`, or generate a coverage report with `make coverage`. Static analysis (PHPStan, level 8) runs with `make phpstan`. CI runs the suite on PHP 8.1–8.6 with MariaDB, see [`.github/workflows/tests.yml`](.github/workflows/tests.yml).

## Maintainers

<a href="https://github.com/varhall">
  <img width="80" height="80" src="https://avatars.githubusercontent.com/u/165651?v=4">
</a>

Thank you for using this package.
