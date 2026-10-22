# Dbino

Dbino is an Active Record layer for [Nette Database](https://doc.nette.org/en/database). Each database table has a corresponding *model* class used to query the table and to insert, update and delete its records. On top of Nette Database Explorer it adds attribute casting, events, scopes, relations and reusable behaviours such as timestamps or soft deletes.

## Installation

```bash
composer require varhall/dbino
```

Requires PHP 8.1+ and Nette Database 3.2+.

## Setup

Configure the database connection as usual in Nette and register the extension:

```neon
database:
    dsn: 'mysql:host=127.0.0.1;dbname=database'
    user: 'user'
    password: 'pass'

extensions:
    dbino: Varhall\Dbino\DI\DbinoExtension
```

No other configuration is needed.

## Quick start

Define a model class. The only required method is `table()`, which returns the name of the table the model maps to:

```php
namespace App\Models;

use Varhall\Dbino\Model;

class Author extends Model
{
    protected function table()
    {
        return 'authors';
    }
}
```

Columns are read from the database, so you don't declare them. Then you can query and modify records:

```php
use App\Models\Author;

$author  = Author::find(1);                     // by primary key, null if not found
$authors = Author::all();                       // all records
$authors = Author::where('name', 'Hans')        // any Nette Database condition
                 ->order('surname')
                 ->limit(10);

$author = Author::create([                      // insert and return the saved model
    'name'    => 'Hans',
    'surname' => 'Winkler',
]);

$author->surname = 'Müller';                    // change and save
$author->save();

$author->delete();
```

## How it fits together

| Class | Role |
|---|---|
| `Model` | One table row. Attribute access, saving, relations, events, casts. |
| `Repository` | Queries for one model: `all()`, `find()`, `create()`, your custom query methods. Static calls such as `Author::find()` are forwarded to it. |
| `Collection` | Query result. Wraps Nette `Selection`, so all its query methods work, and returns models instead of `ActiveRow`. Lazy, the SQL runs when you read the data. |
| `Dbino` | DI service that creates repositories and casts. Inject it, or a repository, into your services. |

## Topics

- [Models](models.md) – defining models, reading and writing attributes, saving, deleting, soft deletes, scopes
- [Queries](queries.md) – collections, repositories, custom query methods
- [Relations](relations.md) – one-to-many, one-to-one, many-to-many
- [Mutators & casting](casting.md) – accessors, mutators, casts, serialization
- [Events](events.md) – model and repository lifecycle events
- [Tree nodes](tree-node.md) – nested set trees with the `TreeNode` trait
- [Dependency injection & testing](dependency-injection.md) – injecting repositories, testing without a database
