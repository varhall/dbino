# Relations

- [Defining relations](#defining-relations)
- [One to many](#one-to-many)
- [Belongs to](#belongs-to)
- [One to one](#one-to-one)
- [Many to many](#many-to-many)
  - [Attaching, detaching, syncing](#attaching-detaching-syncing)
  - [Sync events](#sync-events)
- [Column conventions](#column-conventions)

## Defining relations

A relation is a public model method returning the result of `hasMany()`, `hasOne()`, `belongsTo()` or `belongsToMany()`. It can be called as a method or read as a [dynamic property](models.md#dynamic-properties):

```php
$books = $author->books();
$books = $author->books;     // same
```

Relations that return several models return a [Collection](queries.md#collections), so you can keep adding conditions:

```php
$book = $author->books
    ->where('title LIKE ?', '%PHP%')
    ->order('written DESC')
    ->first();
```

[Custom query methods](queries.md#custom-query-methods) and [conditional calls](queries.md#conditional-calls) of the related model's repository work here too, e.g. `$author->books->available(true)->whereIf($cheap, 'price < ?', 20)`.

Relations are built on Nette `related()` and `ref()`. When you iterate over a collection and access a relation of each model, Nette loads the related rows of all models in one query, so there is no N+1 problem. Use relation methods instead of querying related tables yourself to keep this benefit.

## One to many

An author has many books; the `books` table has an `author_id` column. Define `books()` on `Author`:

```php
class Author extends Model
{
    public function books()
    {
        return $this->hasMany(Book::class, 'author_id');
    }

    protected function table()
    {
        return 'authors';
    }
}
```

`hasMany($class, $column)` takes the related model class and the column **in the related table** that references this model's primary key. Scopes of the related model apply, so soft deleted books are not included.

```php
foreach (Author::find(1)->books as $book) {
    // $book is a Book
}
```

## Belongs to

The inverse side: a book belongs to an author through its own `author_id` column.

```php
class Book extends Model
{
    public function author()
    {
        return $this->belongsTo(Author::class, 'author_id');
    }

    protected function table()
    {
        return 'books';
    }
}
```

`belongsTo($class, $column)` takes the related model class and the column **in this model's table**. It returns the related model, or `null` if the column is empty.

```php
echo Book::find(1)->author->name;
```

It works on unsaved models too, as long as the column is set:

```php
$book = Book::instance([ 'author_id' => 1 ]);
echo $book->author->name;
```

> [!NOTE]
> On a loaded model `belongsTo` reads the referenced row directly, so the related model's scopes are not applied: a book of a soft deleted author still returns that author.

## One to one

`hasOne($class, $column)` is a `hasMany` that returns only the first related model, or `null` if there is none. The column is in the related table, as with `hasMany`:

```php
class Author extends Model
{
    public function book()
    {
        return $this->hasOne(Book::class, 'author_id');
    }

    protected function table()
    {
        return 'authors';
    }
}
```

If the foreign key is on this model's table instead (an author with a `book_id` column), use [`belongsTo`](#belongs-to).

## Many to many

A book has many tags and a tag belongs to many books. This needs an intermediate table:

```
books           tags            book_tags
    id              id              book_id
    title           name            tag_id
```

`belongsToMany()` takes the related model class, the intermediate table, the intermediate column pointing to **this** model and the intermediate column pointing to the **related** model:

```php
class Book extends Model
{
    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'book_tags', 'book_id', 'tag_id');
    }

    protected function table()
    {
        return 'books';
    }
}
```

The inverse is defined the same way with the columns swapped:

```php
class Tag extends Model
{
    public function books()
    {
        return $this->belongsToMany(Book::class, 'book_tags', 'tag_id', 'book_id');
    }

    protected function table()
    {
        return 'tags';
    }
}
```

The result is a collection of related models with their scopes applied:

```php
foreach (Book::find(1)->tags as $tag) {
    echo $tag->name;
}

$tags = Book::find(1)->tags()->order('name');
```

> [!NOTE]
> The related table's primary key must be named `id`. The collection is read-only: `insert()`, `update()` and `delete()` throw `Nette\NotSupportedException`. Use the methods below to change the relation.

### Attaching, detaching, syncing

The methods change only the intermediate table:

```php
$tags = Book::find(1)->tags;

$tags->attach(1);              // link tag 1
$tags->attach([ 1, 2, 3 ]);    // link tags 1, 2, 3

$tags->detach(1);              // unlink tag 1
$tags->detach([ 1, 2 ]);       // unlink tags 1, 2
$tags->detach();               // unlink all tags

$tags->sync([ 1, 2, 3 ]);      // link exactly tags 1, 2, 3
```

`attach()` skips tags that are already linked and `detach()` ignores tags that are not, so both are safe to repeat. `sync()` removes all links and attaches the given IDs; it returns nothing.

To synchronize in another way, pass a function as the second argument. It replaces the default detach-and-attach, while the [sync events](#sync-events) still fire:

```php
$tags->sync([ 1, 2, 3 ], function() use ($tags) {
    $tags->attach([ 1, 2, 3 ]);     // only add, never remove
});
```

`$tags->getSelection()->intermediateTable()` returns a selection of the intermediate rows for this model.

### Sync events

`sync()` fires `beforeSync` and `afterSync`. The handler receives the relation's selection and the synced values:

```php
Book::find(1)->tags
    ->on('beforeSync', function($selection, $values) {
        // before the intermediate table changes
    })
    ->on('afterSync', function($selection, $values) {
        // after
    })
    ->sync([ 1, 2, 3 ]);
```

Every access to `$book->tags` creates a new collection with no handlers, so register them on the same collection you call `sync()` on, as above or by keeping it in a variable.

## Column conventions

If foreign keys are defined in the database, Nette discovers the relations and the column argument of `hasMany()`, `hasOne()` and `belongsTo()` can be omitted:

```php
public function books()
{
    return $this->hasMany(Book::class);
}
```

`belongsTo()` on an unsaved model always needs the column.
