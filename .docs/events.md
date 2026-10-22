# Events

- [Lifecycle events](#lifecycle-events)
- [Model events](#model-events)
- [Event arguments](#event-arguments)
- [Repository events](#repository-events)
- [Custom events](#custom-events)

## Lifecycle events

| Event | When | Arguments |
|---|---|---|
| `creating` | before a new model is inserted | `InsertArgs` |
| `created` | after it is inserted | `InsertArgs` |
| `updating` | before a loaded model is updated | `UpdateArgs` |
| `updated` | after it is updated | `UpdateArgs` |
| `saving` | before an insert or update | `InsertArgs` or `UpdateArgs` |
| `saved` | after an insert or update | `InsertArgs` or `UpdateArgs` |
| `deleting` | before a model is deleted | `DeleteArgs` |
| `deleted` | after it is deleted | `DeleteArgs` |
| `restoring` | before a soft deleted model is restored | `RestoreArgs` |
| `restored` | after it is restored | `RestoreArgs` |

`saving` and `saved` accompany the insert and update events, so a handler that should run for both only needs to listen to `saving` / `saved`. `saving` is raised first, before the other `creating` / `updating` handlers.

Changes a `creating`, `updating` or `saving` handler makes to the model are saved with it:

```php
$this->on('saving', function(SaveArgs $args) {
    $this->slug = Strings::webalize($this->title);
});
```

Events are not fired when:

- `save()` has nothing to save, because no attribute was assigned,
- you use mass operations such as `Author::where(...)->update(...)` or `->delete()`.

With [soft deletes](models.md#soft-deletes), deleting and restoring are updates: `delete()` fires `deleting`, the update events, then `deleted`; `restore()` fires `restoring`, the update events, then `restored`.

## Model events

`on()` registers a handler on one model instance and returns the model:

```php
$author = Author::find(1);

$author->on('updated', function(UpdateArgs $args) {
    // ...
});

$author->update([ 'name' => 'Johann' ]);
```

To handle the events of every instance, register the handler in `setup()`, which runs for each new instance:

```php
use Varhall\Dbino\Events\UpdateArgs;

class Author extends Model
{
    protected function setup()
    {
        $this->on('updated', function(UpdateArgs $args) {
            if (isset($args->diff['email'])) {
                // e-mail changed
            }
        });
    }

    protected function table()
    {
        return 'authors';
    }
}
```

## Event arguments

All argument classes are in `Varhall\Dbino\Events` and have these public properties:

| Class | Property | Content |
|---|---|---|
| all | `instance` | the model |
| all | `id` | primary key; `null` in `creating` |
| `InsertArgs` | `data` | assigned attributes |
| `UpdateArgs` | `data` | all attributes, database values merged with assigned ones |
| `UpdateArgs` | `diff` | assigned attributes whose value differs from the database |
| `DeleteArgs` | `soft` | `true` for a soft delete, `false` for a real one |
| `RestoreArgs` | | no extra properties |

`InsertArgs` and `UpdateArgs` extend `SaveArgs`, so use `SaveArgs` as the type in `saving` / `saved` handlers.

## Repository events

Every model event is also raised on the model's [repository](queries.md#repositories). This lets you handle the events of all models of one type in one place, and use other services there:

```php
namespace App\Repositories;

use Varhall\Dbino\Events\UpdateArgs;
use Varhall\Dbino\Repository;

class AuthorRepository extends Repository
{
    public function __construct(
        private Notifier $notifier,
    ) {}

    public function setup(): void
    {
        $this->on('updated', function(UpdateArgs $args) {
            $this->notifier->authorChanged($args->instance);
        });
    }
}
```

`setup()` runs once per repository instance. A repository with constructor dependencies must be registered in DI, and the model must use it, either through `repository()` or [`#[Handle]`](dependency-injection.md#injecting-repositories):

```neon
services:
    - App\Repositories\AuthorRepository
```

## Custom events

You can raise your own events from a model or a repository using the protected `raise()` method. Events raised in a model are passed to its repository as well:

```php
class Order extends Model
{
    public function ship(): void
    {
        $this->update([ 'shipped_at' => new \DateTime() ]);
        $this->raise('shipped', $this);
    }

    protected function table()
    {
        return 'orders';
    }
}
```

```php
class OrderRepository extends Repository
{
    public function setup(): void
    {
        $this->on('shipped', function(Order $order) {
            // ...
        });
    }
}
```

Many-to-many relations fire `beforeSync` and `afterSync`, see [Sync events](relations.md#sync-events).
