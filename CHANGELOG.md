# Changelog

## 2.1.0 (unreleased)

### Changed

- `Collection::values()` returns models like the other collection methods. Previously it returned `ActiveRow` objects.
  Attributes now go through casts and accessors of the model, and methods of `ActiveRow` such as `ref()` or `related()`
  are not available on the items.
- `hasMany()`, `hasOne()` and `belongsToMany()` called on an unsaved model throw `Nette\InvalidStateException`
  instead of a PHP error.
- `Repository::findOrFail()` and `findOrDefault()` with an array of keys throw `Nette\NotSupportedException` instead of
  `TypeError`. Use `find()` for multiple keys.

### Fixed

- `Collection::values()` failed with `TypeError` on tables with a composite primary key.
- `Collection::keys()` on a table with a composite primary key throws `Nette\NotSupportedException` with a clear message
  instead of `TypeError`.
- `Collection::current()` returns `false` behind the last row instead of failing with `TypeError`.

### Development

- PHPStan 2 (level 8): configuration, `make phpstan`, PHPStan job in CI.
- PHPDoc types of `Configuration` properties, relations and static methods of `Model`.

## 2.0.9 (2026-12-21)

### Added

- `#[Handle(Model::class)]` attribute binds a repository registered in DI to its model. The repository can be injected,
  static calls of the model use the same instance and the model does not need to override `repository()`,
  see [documentation](.docs/dependency-injection.md).
- `DbinoLocator` - static access to `Dbino` where DI is not available.
- Collections of relations (`hasMany()`, `belongsToMany()`) support conditional calls (`whereIf()`) and custom query
  methods of the repository.
- Accessors of multi-word columns can be named in camel case (`getFirstNameAttribute()`), the original
  `getFirst_nameAttribute()` still works. Accessors work for computed attributes without a column too.
- Casts can be defined by an `AttributeCast` instance.

### Changed

- `Model::update()` on an unsaved model throws `Nette\InvalidStateException`.
- `hasOne()` returns `null` when the related row does not exist.
- `Repository::setup()` runs only once per instance, models without a custom repository never share one instance.
- The `hash` cast keeps `null` and values which are already hashed, e.g. in `duplicate()`.
- The nullable `json` cast stores only `null` and an empty string as `NULL`. Previously it did so for an empty array,
  `0` and `false` too.
- The `Uuid` trait generates identifiers using `random_bytes()`.
- `fillColumns()` of the traits is renamed to `fillTreeColumns()` (`TreeNode`) and `fillUuidColumns()` (`Uuid`),
  so both traits can be used in one model.

### Deprecated

- `Dbino::initialize()` and `Dbino::instance()`, use DI or `DbinoLocator`.

### Fixed

- `withoutScope()` removed the scope from the following queries of the same repository too.
- `Model::update()` left the updated attributes marked as unsaved changes.
- `isset()` on a saved model with unsaved changes returned `false` for unchanged attributes.
- Traits used by a parent model were not initialized.
- `Collection::fetchAssoc()` failed on nested arrays.
- Events of many-to-many relations (`beforeSync`, `afterSync`) could not be registered on the collection.
- `TreeNode`: `path()` ignored a different separator after the first call, `moveToEnd()` calculated a wrong position,
  explicitly set positions were overwritten when a node was created.

### Development

- Tested on PHP 8.6.
- `nette/http` is no longer needed for development.
- Code coverage in CI uses Xdebug instead of phpdbg.

### Documentation

- Rewritten documentation, new chapters [Dependency injection & testing](.docs/dependency-injection.md),
  [Events](.docs/events.md) and [Tree nodes](.docs/tree-node.md).
