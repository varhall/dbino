# Models

- [Defining models](#defining-models)
- [Attributes](#attributes)
  - [Reading and writing](#reading-and-writing)
  - [Dynamic properties](#dynamic-properties)
  - [How a property is resolved](#how-a-property-is-resolved)
  - [Default values](#default-values)
- [Timestamps](#timestamps)
- [Retrieving models](#retrieving-models)
- [Inserting and updating](#inserting-and-updating)
  - [Model state](#model-state)
  - [Mass updates](#mass-updates)
- [Deleting models](#deleting-models)
  - [Soft deletes](#soft-deletes)
- [Duplicating models](#duplicating-models)
- [Scopes](#scopes)
  - [Scope trait](#scope-trait)
  - [Custom scopes](#custom-scopes)
  - [Querying without a scope](#querying-without-a-scope)

## Defining models

A model extends `Varhall\Dbino\Model` and implements `table()`. It wraps a Nette `ActiveRow`; columns are discovered from the database, so you don't declare them.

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

Everything else is optional. A model is configured by overriding these methods and properties:

| Member | Purpose | See |
|---|---|---|
| `table()` | Table name (required) | |
| `$casts` | Attribute casts | [Casting](casting.md#attribute-casting) |
| `defaults()` | Default attribute values | [Default values](#default-values) |
| `hiddenAttributes()` | Attributes left out of `toArray()` / `toJson()` | [Serialization](casting.md#serialization) |
| `serializationDateFormat()` | Date format used by `toArray()`, default `'c'` (ISO 8601) | [Serialization](casting.md#serialization) |
| `repository()` | Custom repository class | [Repositories](queries.md#repositories) |
| `setup()` | Called for every new instance; register events and scopes here | [Events](events.md), [Scopes](#scopes) |

> [!IMPORTANT]
> A model instance is created for every row Dbino reads, and also internally whenever the model's configuration is needed. Keep the constructor-like `setup()` cheap and free of side effects.

## Attributes

### Reading and writing

Columns are accessed as properties or using array access:

```php
$author = Author::find(1);

echo $author->name;
echo $author['name'];

$author->name = 'Johann';
$author['surname'] = 'Steiner';

isset($author->email);     // true if the column exists and is not null
```

Assigned values are kept in the model until you call `save()`. Reading an attribute returns the assigned value if there is one, otherwise the value loaded from the database.

Reading a column that doesn't exist throws `Nette\MemberAccessException` on a loaded model and returns `null` on a new one, unless the model defines a dynamic property or an accessor for it. `unset($author['name'])` is not supported and throws `Nette\NotSupportedException`.

### Dynamic properties

A public method can be read as a property. Use it for computed, read-only values:

```php
class Author extends Model
{
    public function full_name()
    {
        return "{$this->name} {$this->surname}";
    }

    protected function table()
    {
        return 'authors';
    }
}

echo $author->full_name;     // same as $author->full_name()
```

A snake_case property also finds a camelCase method, so `$author->full_name` would call `fullName()` as well. [Relations](relations.md) are dynamic properties too.

If you prefer typed getters, write ordinary methods. They are not called automatically when the property is read:

```php
public function getName(): string
{
    return $this->name;
}
```

### How a property is resolved

When you read `$model->foo_bar`, Dbino tries in this order:

1. a method named `foo_bar()`,
2. a method named `fooBar()`,
3. the attribute value: assigned but unsaved value, otherwise the database value, then the [default](#default-values) when the value is `null`, then the [cast](casting.md#attribute-casting),
4. if the model defines an [accessor](casting.md#accessors-and-mutators) for the attribute, the value from step 3 is passed through it; an accessor for an attribute without a column receives `null`.

> [!WARNING]
> Because methods win, a column whose name equals a model method cannot be read as a property. For example a column `path` on a `TreeNode` model, or columns named `update`, `delete` or `is_new` (which resolves to `isNew()`), call the method instead. Read such columns using `toArray()` or rename them.

Writing `$model->foo_bar = $value` calls the mutator `setFooBarAttribute($value)` if it exists, otherwise stores the value. See [Mutators](casting.md#defining-a-mutator).

### Default values

`defaults()` returns values used when an attribute is `null`, both on new instances and on loaded rows with a `NULL` column:

```php
protected function defaults()
{
    return [
        'enabled' => true,
        'role'    => 'reader',
    ];
}
```

```php
Author::instance()->enabled;     // true
```

Defaults affect only reading, they are not written to the database by themselves. For `json` casts the default array is merged with the stored value, see [JSON casting](casting.md#json-casting).

## Timestamps

The `Timestamps` trait fills `created_at` when a model is inserted and `updated_at` when it is updated. Both columns must exist in the table.

```php
use Varhall\Dbino\Traits\Timestamps;

class Author extends Model
{
    use Timestamps;

    protected function table()
    {
        return 'authors';
    }
}
```

On insert `updated_at` is set to `null`. To use different column names, override `timestampsColumns()`:

```php
protected function timestampsColumns()
{
    return [
        'created' => 'created',
        'updated' => 'modified',
    ];
}
```

Timestamps are not updated by [mass updates](#mass-updates).

## Retrieving models

```php
$author  = Author::find(1);                 // Author or null
$authors = Author::find([ 1, 2, 3 ]);       // Collection
$author  = Author::findOrFail(1);           // throws Nette\InvalidArgumentException if not found
$author  = Author::findOrDefault(1, [       // new unsaved Author with this data if not found
    'name' => 'Hans',
]);

$authors = Author::all();
$authors = Author::where('enabled', true);

$author  = Author::where('name', 'Hans')->first();    // first row or null
$author  = Author::where('name', 'Hans')->fetch();    // same, Nette way
$author  = Author::all()->get(1);                      // by primary key
$author  = Author::all()[1];                           // by primary key

$columns = Author::columns();               // [ 'id', 'name', ... ]
```

`all()` and `where()` return a lazy [Collection](queries.md#collections), so you can keep adding conditions before the query runs. [Scopes](#scopes) are applied to every query.

## Inserting and updating

`instance()` creates a new, unsaved model. `save()` inserts it:

```php
$author = Author::instance([
    'name'    => 'Hans',
    'surname' => 'Winkler',
]);

$author->email = 'hans@example.com';
$author->save();

echo $author->id;     // primary key is available after insert
```

`create()` does both in one call and returns the saved model:

```php
$author = Author::create([
    'name'    => 'Hans',
    'surname' => 'Winkler',
]);
```

To update, change attributes on a loaded model and call `save()`. `fill()` sets several attributes at once and returns the model:

```php
$author = Author::find(1);

$author->fill([
    'name'    => 'Johann',
    'surname' => 'Steiner',
])->save();
```

Only assigned attributes are sent to the database. `save()` does nothing if no attribute was assigned: a new model without attributes is not inserted, and no [events](events.md) are fired.

`update()` assigns and saves in one step, like `fill()->save()`, and returns whether the row was updated:

```php
Author::find(1)->update([ 'name' => 'Johann' ]);
```

Unlike `save()` it only updates: on a new, unsaved model it throws `Nette\InvalidStateException`.

### Model state

| Method | Returns `true` when |
|---|---|
| `isNew()` | the model has not been inserted yet |
| `isSaved()` | the model is loaded from the database **and** has no unsaved changes |

```php
$author = Author::instance([ 'name' => 'Hans' ]);
$author->isNew();       // true
$author->isSaved();     // false

$author->save();
$author->isNew();       // false
$author->isSaved();     // true

$author->name = 'Johann';
$author->isSaved();     // false, unsaved change

$author->save();
$author->isSaved();     // true
```

`getPrimary()` returns the primary key value, or `null` for a new model.

### Mass updates

A collection can update all matching rows with one query:

```php
Author::where('enabled', false)->update([ 'archived' => true ]);
```

This is a plain Nette Database update. No models are loaded, so events, timestamps, casts and mutators are not applied.

## Deleting models

```php
Author::find(1)->delete();

Author::where('enabled', false)->delete();     // mass delete, no events
```

A new, unsaved model cannot be deleted; `delete()` throws an exception.

### Soft deletes

With the `SoftDeletes` trait a deleted record stays in the table and its `deleted_at` column is set to the current time. The table needs a nullable `deleted_at` column.

```php
use Varhall\Dbino\Traits\SoftDeletes;

class Author extends Model
{
    use SoftDeletes;

    protected function table()
    {
        return 'authors';
    }
}
```

```php
$author->delete();          // sets deleted_at
$author->isTrashed();       // true
$author->restore();         // sets deleted_at back to null
$author->forceDelete();     // really deletes the row
```

Soft deleted rows are excluded from all queries, including [relations](relations.md) (except `belongsTo`, see there). To include them:

```php
Author::withTrashed();              // all rows
Author::onlyTrashed();              // only deleted rows
Author::withTrashed()->get(4)->restore();
```

`delete()` and `restore()` are implemented as an update, so besides `deleting` / `deleted` and `restoring` / `restored` they fire the update events and refresh `updated_at` when [Timestamps](#timestamps) are used. The `deleting` / `deleted` arguments have `$args->soft` set to `true`, see [Events](events.md).

To use another column, override `softDeleteColumn()`:

```php
protected function softDeleteColumn(): string
{
    return 'removed_at';
}
```

## Duplicating models

`duplicate()` inserts a copy of a saved model and returns it:

```php
$copy = $author->duplicate();

$copy = $author->duplicate(
    [ 'name' => 'Johann' ],     // values to override
    [ 'email' ],                // attributes to leave out
);
```

The primary key, timestamp columns and the soft delete column are never copied. Unsaved changes of the original are copied as well. Duplicating a new model throws `Nette\InvalidStateException`.

## Scopes

A scope is a condition added to every query of the model: `all()`, `where()`, `find()`, and the model's collections in relations.

### Scope trait

The `Scope` trait restricts the model to fixed column values, typically for multi-tenant tables:

```php
use Varhall\Dbino\Traits\Scope;

class Post extends Model
{
    use Scope;

    protected function scopeDefinition(): array
    {
        return [
            'customer_id' => 1,
        ];
    }

    protected function table()
    {
        return 'posts';
    }
}
```

All queries then contain `customer_id = 1`, and every saved post gets `customer_id` set to `1`:

```php
Post::create([ 'title' => 'Awesome post' ]);     // customer_id = 1
```

The value is written on every save and overwrites a value you assign. It is set using events, so mass operations ignore it.

To query without the restriction, pass the column or columns:

```php
Post::unscoped('customer_id');
```

### Custom scopes

Register a scope in `setup()` using `addScope()`. The optional second argument names the scope; without it the scope's class name is used.

```php
use Varhall\Dbino\Collections\Collection;
use Varhall\Dbino\Scopes\ClosureScope;
use Varhall\Dbino\Scopes\ColumnScope;

class Post extends Model
{
    protected function setup()
    {
        // WHERE published = 1
        $this->addScope(new ColumnScope('published', true), 'published');

        // any condition or ordering
        $this->addScope(new ClosureScope(fn(Collection $posts) => $posts->order('created_at DESC')), 'newest');
    }

    protected function table()
    {
        return 'posts';
    }
}
```

For reusable scopes implement `Varhall\Dbino\Scopes\Scope`:

```php
use Varhall\Dbino\Collections\Collection;
use Varhall\Dbino\Scopes\Scope;

class PublishedScope implements Scope
{
    public function filter(Collection $collection): void
    {
        $collection->where('published_at <= ?', new \DateTime());
    }
}
```

`removeScope($name)` removes a scope again, for example in a subclass.

### Querying without a scope

`withoutScope()` returns a collection without the named scope or scopes:

```php
Post::withoutScope('published');
Post::withoutScope([ 'published', 'newest' ]);
```

Built-in traits use these scope names:

| Trait | Scope name | Shortcut |
|---|---|---|
| `SoftDeletes` | `soft-delete` | `withTrashed()` |
| `Scope` | `scope.{column}` | `unscoped('{column}')` |
| `TreeNode` | `tree-node` (ordering by left position) | |
