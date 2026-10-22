# Mutators & casting

- [Accessors and mutators](#accessors-and-mutators)
  - [Defining an accessor](#defining-an-accessor)
  - [Defining a mutator](#defining-a-mutator)
- [Attribute casting](#attribute-casting)
  - [Built-in casts](#built-in-casts)
  - [JSON casting](#json-casting)
  - [UUID](#uuid)
  - [Hash casting](#hash-casting)
  - [Custom casts](#custom-casts)
- [Serialization](#serialization)
  - [Hiding attributes](#hiding-attributes)

## Accessors and mutators

Accessors and mutators transform a single attribute when it is read or assigned. For transformations you want to reuse across models, write a [cast](#attribute-casting) instead.

### Defining an accessor

An accessor is a method `get{Attribute}Attribute($value)` where `{Attribute}` is the attribute name in StudlyCase (`first_name` → `getFirstNameAttribute`). It receives the stored value, after the [default](models.md#default-values) and the cast have been applied, and returns the value you get when reading the attribute:

```php
class User extends Model
{
    public function getNameAttribute($value)
    {
        return ucfirst($value);
    }

    protected function table()
    {
        return 'users';
    }
}

echo User::find(1)->name;     // "Hans" even if stored as "hans"
```

The older form with the raw attribute name, `getFirst_nameAttribute`, is still recognized.

An accessor can also define a computed attribute that has no column; it then receives `null`:

```php
public function getFullNameAttribute()
{
    return "{$this->first_name} {$this->last_name}";
}

echo $user->full_name;
```

A [dynamic property](models.md#dynamic-properties) method `full_name()` does the same and is a little more direct.

Accessors are not applied by `toArray()`, see [Serialization](#serialization).

### Defining a mutator

A mutator is a method `set{Attribute}Attribute($value)` where `{Attribute}` is the attribute name in StudlyCase (`first_name` → `setFirstNameAttribute`). It is called when the attribute is assigned and must store the value into `$this->attributes` itself:

```php
class User extends Model
{
    public function setFirstNameAttribute($value)
    {
        $this->attributes['first_name'] = strtolower($value);
    }

    protected function table()
    {
        return 'users';
    }
}

$user->first_name = 'Hans';     // stored as "hans"
```

Assigning `$this->first_name` inside the mutator would call the mutator again; always write to `$this->attributes`. Mutators are also used by `fill()`, `instance()` and `create()`.

## Attribute casting

Casts convert attribute values without extra methods. Declare them in the `$casts` property, keyed by attribute name:

```php
class User extends Model
{
    protected $casts = [
        'is_admin' => 'bool',
        'options'  => 'json',
    ];

    protected function table()
    {
        return 'users';
    }
}

if (User::find(1)->is_admin) {     // true / false instead of 1 / 0
    // ...
}
```

A cast is applied when an attribute is read (including unsaved values), when the model is converted by `toArray()`, and before the value is written to the database.

### Built-in casts

| Cast | Aliases | Reading | Writing |
|---|---|---|---|
| `bool` | `boolean` | `boolval()` | unchanged |
| `int` | `integer` | `intval()` | unchanged |
| `float` | `real`, `number` | `floatval()` | unchanged |
| `double` | | `doubleval()` | unchanged |
| `string` | | `strval()` | unchanged |
| `json` | | decoded to `JsonObject` | encoded to JSON |
| `hash` | | unchanged | hashed with `Nette\Security\Passwords` |
| `uuid` | | unchanged | unchanged, see [UUID](#uuid) |

> [!WARNING]
> The scalar casts convert `NULL` as well: a `NULL` column is read as `false`, `0`, `0.0` or `''`. Don't cast nullable columns where `NULL` has its own meaning, or provide a [default value](models.md#default-values).

### JSON casting

The `json` cast decodes a JSON column into a `Varhall\Utilino\Utils\JsonObject`, which supports property and array access, `count()`, `toArray()` and `toJson()`:

```php
$options = $user->options;

echo $options->theme;
echo $options['theme'];
```

Every read returns a new object, so assign it back after changing it:

```php
$options = $user->options;
$options->invoice_name = 'Hans Ulrich';

$user->options = $options;
$user->save();
```

You can also assign a plain array. If the model has a [default value](models.md#default-values) for the attribute, the default array is merged with the stored one, so missing keys get their defaults:

```php
protected function defaults()
{
    return [
        'options' => [ 'theme' => 'light', 'lang' => 'en' ],
    ];
}
```

Options are appended after a colon, separated by commas:

```php
protected $casts = [
    'options'  => 'json:nullable',
    'settings' => 'json:nullable,primitive',
];
```

| Option | Effect |
|---|---|
| `nullable` | `NULL` is read as `null` instead of an empty object. `null` and `''` are written as `NULL` instead of `[]`. |
| `primitive` | JSON that doesn't decode to an object or array (`5`, `"text"`, `true`) is returned as is, and an invalid JSON string is returned unchanged. Without it such values are wrapped into an object and invalid JSON throws `Nette\Utils\JsonException`. |

> [!WARNING]
> Don't `foreach` over a `JsonObject` with string keys; the loop never ends. Iterate over `toArray()` instead. Lists with numeric keys iterate fine.

### UUID

The `uuid` cast doesn't convert values; it marks the columns the `Uuid` trait fills in. When a model is inserted, every `uuid` column that is empty gets a random UUID (version 4, RFC 4122):

```php
use Varhall\Dbino\Traits\Uuid;

class User extends Model
{
    use Uuid;

    protected $casts = [
        'id' => 'uuid',
    ];

    protected function table()
    {
        return 'users';
    }
}

$user = User::create([ 'name' => 'Hans' ]);
echo $user->id;     // e.g. 5d4a3b6c-7f8b-4d2e-9a1b-6c7d8e9f0a1b
```

Any column can be a UUID column, not only the primary key. A value you assign yourself is kept.

### Hash casting

The `hash` cast hashes the value with `Nette\Security\Passwords` when the model is saved. A saved model returns the hash; until it is saved, reading returns the assigned plain value. Verify a password using `Passwords::verify()`:

```php
protected $casts = [
    'password' => 'hash',
];
```

```php
$user = User::create([ 'name' => 'Hans', 'password' => 'secret' ]);

$passwords->verify('secret', $user->password);     // true
```

A value that is already a password hash is stored unchanged, so copying a user, for example with [`duplicate()`](models.md#duplicating-models), keeps the password working instead of hashing the hash. `null` is stored as `NULL`. Add the column to [hidden attributes](#hiding-attributes) so the hash doesn't end up in API responses.

### Custom casts

A custom cast extends `Varhall\Dbino\Casts\AttributeCast` and overrides `get()`, `set()` or both. `get()` converts the stored value when reading; `$args['defaults']` contains the attribute's default value. `set()` converts the value before it is written to the database.

```php
namespace App\Casts;

use Varhall\Dbino\Casts\AttributeCast;
use Varhall\Dbino\Model;

class MoneyCast extends AttributeCast
{
    public function __construct(
        private string $currency = 'CZK',
    ) {}

    public function get(Model $model, $property, $value, $args)
    {
        return $value === null ? null : new Money((int) $value, $this->currency);
    }

    public function set(Model $model, $property, $value)
    {
        return $value instanceof Money ? $value->cents : $value;
    }
}
```

Use it by class name:

```php
protected $casts = [
    'price' => MoneyCast::class,
];
```

Casts are created by the DI container, so constructor dependencies are autowired (the built-in `HashCast` gets `Passwords` this way). Cast arguments after a colon, or as an array, are passed to the constructor:

```php
protected $casts = [
    'price'    => MoneyCast::class . ':EUR',
    'settings' => [ 'json', 'nullable', 'primitive' ],
];
```

To configure a cast in code, pass an instance to `addCast()` in `setup()`:

```php
protected function setup()
{
    $this->addCast('price', new MoneyCast('EUR'));
}
```

## Serialization

`toArray()` returns all attributes, the database values merged with unsaved ones:

```php
$array = $user->toArray();
$json  = $user->toJson();
```

Each value is read with its [default](models.md#default-values) and [cast](#attribute-casting). Values implementing `Varhall\Utilino\ISerializable` (such as `JsonObject`) are converted by their `toArray()`, and `DateTime` values are formatted using `serializationDateFormat()`, ISO 8601 (`'c'`) by default. `DateTimeImmutable` values are left as objects.

```php
protected function serializationDateFormat()
{
    return 'Y-m-d H:i:s';
}
```

Accessors and dynamic properties are not included. Add them by overriding `toArray()`:

```php
public function toArray(): array
{
    return array_merge(parent::toArray(), [
        'full_name' => $this->full_name,
    ]);
}
```

Collections convert each model the same way, see [Converting to arrays](queries.md#converting-to-arrays).

### Hiding attributes

Attributes returned by `hiddenAttributes()` are left out of `toArray()` and `toJson()`:

```php
protected function hiddenAttributes()
{
    return [
        'password',
    ];
}
```
