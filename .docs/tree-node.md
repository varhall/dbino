# Tree nodes

- [Setup](#setup)
- [Reading the tree](#reading-the-tree)
- [Paths](#paths)
- [Inserting and moving nodes](#inserting-and-moving-nodes)
- [Checking consistency](#checking-consistency)

The `TreeNode` trait stores a hierarchy, such as categories, as a [nested set](https://en.wikipedia.org/wiki/Nested_set_model). Every node has a left and a right position; a node's descendants are exactly the nodes whose positions lie between its own. This makes reading whole subtrees, ancestors or paths a single query, at the cost of more work when the tree changes.

## Setup

The table needs three columns besides the primary key, which must be named `id`:

| Column | Content |
|---|---|
| `lpos` | left position |
| `rpos` | right position |
| `parent` | primary key of the parent node, `NULL` for root nodes |

```php
use Varhall\Dbino\Traits\TreeNode;

class Category extends Model
{
    use TreeNode;

    protected function table()
    {
        return 'categories';
    }
}
```

To use other column names, override `treeColumns()`:

```php
protected function treeColumns()
{
    return (object) [
        'left'   => 'lft',
        'right'  => 'rgt',
        'parent' => 'parent_id',
    ];
}
```

All queries of the model are ordered by the left position, so collections come in tree order: each node is followed by its descendants. The ordering is the scope `tree-node`.

## Reading the tree

```php
$roots = Category::roots();                    // nodes without a parent

$category = Category::find(4);

$category->children;                           // direct children
$category->parent_node;                        // parent or null
$category->root_node;                          // top-level ancestor (the node itself for a root)
$category->ancestors();                        // from the root down to the parent
$category->ancestors(true);                    // including the node itself
$category->descendants();                      // the whole subtree
$category->descendants(true);                  // including the node itself
```

`children`, `ancestors()` and `descendants()` return collections, so you can add conditions:

```php
$category->descendants()->where('visible', true);
```

`children` uses the `parent` column; `ancestors()`, `descendants()` and `root_node` use the positions. They give the same answer only while the positions are consistent, see [Checking consistency](#checking-consistency).

## Paths

`path()` returns the names of the node's ancestors and the node itself, joined by a separator:

```php
Category::find(5)->path();         // "Computers > Drives > SSD"
```

The names are read from the `name` column, which must exist. Soft deleted nodes are skipped when the model uses [soft deletes](models.md#soft-deletes).

The paths of all nodes are computed in one query on the first call and kept in memory for the rest of the request, per model class and separator.

> [!WARNING]
> - `path()` requires MySQL or MariaDB (it uses `GROUP_CONCAT`). The rest of the trait works with any database.
> - Because of the cache, paths don't reflect changes made later in the same request.

## Inserting and moving nodes

A new node gets positions after the current maximum, so it is appended at the end of the tree:

```php
$tv = Category::create([ 'name' => 'TV' ]);    // a new root at the end
```

Positions you assign yourself are kept.

> [!IMPORTANT]
> Dbino doesn't renumber the tree. When you create a child (set `parent`) or move a node, you must compute its `lpos` / `rpos` and shift the positions of the other nodes yourself, ideally in a transaction. Setting only `parent` keeps `children` and `parent_node` working, but `ancestors()`, `descendants()`, `root_node` and `path()` will be wrong for that node.

`moveToEnd()` turns the node into a root and moves it after the last node of the tree. It moves only the node, not its descendants, so use it for leaves or move the descendants yourself.

## Checking consistency

`orphans()` returns the nodes that can't be reached from the roots by their positions, for example after a failed manual change:

```php
$broken = Category::orphans();
```

It loads all nodes into memory, so use it for maintenance, not in regular requests.
