<?php

namespace Varhall\Dbino;

use Nette\Database\Table\ActiveRow;
use Varhall\Dbino\Casts\AttributeCast;
use Varhall\Dbino\Collections\Collection;
use Varhall\Dbino\Collections\GroupedCollection;
use Varhall\Dbino\Collections\ManyToManySelection;
use Varhall\Dbino\Events\DeleteArgs;
use Varhall\Dbino\Events\InsertArgs;
use Varhall\Dbino\Events\UpdateArgs;
use Varhall\Dbino\Scopes\Scope;
use Varhall\Dbino\Traits\Events;
use Varhall\Dbino\Traits\SoftDeletes;
use Varhall\Dbino\Traits\Timestamps;
use Varhall\Utilino\Collections\ICollection;
use Varhall\Utilino\ISerializable;
use Varhall\Utilino\Utils\Reflection;

/**
 * Base database model class
 *
 * @method static Collection all()
 * @method static Collection where($condition, ...$parameters)
 * @method static $this find($id)
 * @method static $this findOrDefault($id, array $data = [])
 * @method static $this findOrFail($id)
 * @method static static instance(array $data = [])
 * @method static static create(array $data = [])
 * @method static array columns()
 * @method static Collection withoutScope(string|array $name)
 * @method static Collection withTrashed()
 * @method static Collection onlyTrashed()
 */
abstract class Model implements ISerializable, \ArrayAccess
{
    use Events {
        Events::raise as private raise_Events;
    }

    private Dbino $dbino;

    private ?ActiveRow $row;

    protected array $attributes     = [];

    protected $casts                = [];

    protected $scopes               = [];


    ////////////////////////////////////////////////////////////////////////////
    /// MAGIC METHODS                                                        ///
    ////////////////////////////////////////////////////////////////////////////

    public function __construct(Dbino $dbino, ?ActiveRow $row = null)
    {
        $this->dbino = $dbino;
        $this->row = $row;

        $this->on('creating', function($args) { $this->raise('saving', $args); });
        $this->on('updating', function($args) { $this->raise('saving', $args); });

        $this->on('created', function($args) { $this->raise('saved', $args); });
        $this->on('updated', function($args) { $this->raise('saved', $args); });

        $this->initializeTraits();
        $this->setup();
    }

    public function __isset(string $name): bool
    {
        if (array_key_exists($name, $this->attributes)) {
            return $this->attributes[$name] !== null;
        }

        if ($this->isNew()) {
            return false;
        }

        return isset($this->row[$name]);
    }

    public function &__get(string $key): mixed
    {
        // call method with attribute name if exists
        if (method_exists($this, $key)) {
            $value = $this->$key();
            return $value;
        }

        $camelKey = $this->toCamelCase($key);

        // call camel case method with attribute name if exists
        if (method_exists($this, $camelKey)) {
            $value = $this->$camelKey();
            return $value;
        }

        $accessor = null;

        // getFirstNameAttribute, or the legacy getFirst_nameAttribute
        foreach ([ 'get' . ucfirst($camelKey) . 'Attribute', 'get' . ucfirst($key) . 'Attribute' ] as $method) {
            if (method_exists($this, $method)) {
                $accessor = $method;
                break;
            }
        }

        if ($accessor === null) {
            $value = $this->getAttribute($key);
            return $value;
        }

        try {
            $attribute = $this->getAttribute($key);

        } catch (\Nette\MemberAccessException $ex) {
            // computed attribute without a column
            $attribute = null;
        }

        $value = $this->$accessor($attribute);
        return $value;
    }

    public function __set(string $name, mixed $value): void
    {
        $camelName = $this->toCamelCase($name);

        // call mutator getter if exists
        $mutator = 'set' . ucfirst($camelName) . 'Attribute';
        if (method_exists($this, $mutator)) {
            $this->$mutator($value);

            // set value
        } else {
            $this->setAttribute($name, $value);
        }
    }

    public static function __callStatic(string $name, array $arguments): mixed
    {
        $repository = static::configuration()->getRepository();

        if (!method_exists($repository, $name)) {
            $hint = get_class($repository) === Repository::class
                ? ' If ' . static::class . ' has a custom repository, register it in DI with #[Handle(' . static::class . '::class)] or return it from ' . static::class . '::repository().'
                : '';

            throw new \Nette\MemberAccessException("Method {$name} not found in class " . get_class($repository) . '.' . $hint);
        }

        return $repository->$name(...$arguments);
    }


    public function offsetGet(mixed $offset): mixed
    {
        return $this->__get($offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->__set($offset, $value);
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->__isset($offset);
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \Nette\NotSupportedException('Unsetting attributes is not supported');
    }


    ////////////////////////////////////////////////////////////////////////////
    /// STATIC METHODS                                                       ///
    ////////////////////////////////////////////////////////////////////////////
    
    public static function configuration(): Configuration
    {
        return (new static(DbinoLocator::get()))->getConfiguration(); // @phpstan-ignore new.static
    }


    ////////////////////////////////////////////////////////////////////////////
    /// CONFIG METHODS                                                       ///
    ////////////////////////////////////////////////////////////////////////////

    protected abstract function table();

    protected function repository(): string
    {
        return $this->dbino->repositoryClass(static::class) ?? Repository::class;
    }

    protected function setup()
    {

    }

    protected function defaults()
    {
        return [];
    }

    protected function hiddenAttributes()
    {
        return [];
    }

    protected function serializationDateFormat()
    {
        return 'c';
    }

    public function addScope(Scope $scope, ?string $name = null): void
    {
        $this->scopes[$name ?? get_class($scope)] = $scope;
    }

    public function removeScope(string $name): void
    {
        unset($this->scopes[$name]);
    }


    ////////////////////////////////////////////////////////////////////////////
    /// PUBLIC INSTANCE METHODS                                              ///
    ////////////////////////////////////////////////////////////////////////////

    public function fill(array $data): static
    {
        $this->setAttributes($data);

        return $this;
    }

    public function isSaved(): bool
    {
        return !$this->isNew() && empty($this->attributes);
    }

    public function isNew(): bool
    {
        return !$this->row;
    }

    public function save(): static
    {
        if (empty($this->attributes)) {
            return $this;
        }

        if ($this->isNew()) {
            $this->insertInstance();

        } else {
            $this->updateInstance();
        }

        $this->attributes = [];

        return $this;
    }

    public function update(iterable $data): bool
    {
        if ($this->isNew()) {
            throw new \Nette\InvalidStateException('Cannot update unsaved model');
        }

        $this->setAttributes($data);

        $result = $this->updateInstance();
        $this->attributes = [];

        return $result;
    }

    public function delete(): int
    {
        if ($this->isNew()) {
            throw new \Nette\InvalidStateException('Cannot delete unsaved model');
        }

        $args = new DeleteArgs([
            'id'        => $this->getSavedRow()->getPrimary(),
            'instance'  => $this,
            'soft'      => false
        ]);

        $this->raise('deleting', $args);
        $result = $this->getSavedRow()->delete();
        $this->raise('deleted', $args);

        return $result;
    }

    public function duplicate(array $values = [], array $except = []): static
    {
        if ($this->isNew()) {
            throw new \Nette\InvalidStateException('Cannot duplicate unsaved model');
        }

        $except = array_merge(
            // @phpstan-ignore method.notFound (defined by the trait)
            Reflection::hasTrait($this, Timestamps::class) ? array_values($this->timestampsColumns()) : [],
            // @phpstan-ignore property.notFound (calls softDeleteColumn() of the trait)
            Reflection::hasTrait($this, SoftDeletes::class) ? (array) $this->softDeleteColumn : [],
            (array) $this->getSavedRow()->getTable()->getPrimary(false),
            $except
        );


        $data = $this->toNativeArray();

        foreach ($except as $property) {
            if (isset($data[$property])) {
                unset($data[$property]);
            }
        }

        return static::create(array_merge($data, $values));
    }

    public function getPrimary(): mixed
    {
        return $this->row ? $this->row->getPrimary() : null;
    }

    public function toArray(): array
    {
        $values = $this->toNativeArray();

        foreach ($values as $key => $value) {
            $values[$key] = $this->readField($key, $value);

            if ($values[$key] instanceof \Varhall\Utilino\ISerializable) {
                $values[$key] = $values[$key]->toArray();
            }

            if ($values[$key] instanceof \DateTime) {
                $values[$key] = $values[$key]->format($this->serializationDateFormat());
            }

            if (in_array($key, $this->hiddenAttributes())) {
                unset($values[$key]);
            }
        }

        return $values;
    }

    public function toJson()
    {
        return \Nette\Utils\Json::encode($this->toArray());
    }


    ////////////////////////////////////////////////////////////////////////////
    /// PRIVATE & PROTECTED METHODS                                          ///
    ////////////////////////////////////////////////////////////////////////////

    protected function insertInstance(): void
    {
        // raise events
        $this->raise('creating', new InsertArgs([
            'data' => $this->attributes,
            'instance' => $this
        ]));

        // insert
        $model = $this->getConfiguration()->getRepository()->all()->insert($this->prepareDbData($this->attributes));

        if ($model instanceof Model) {
            $this->row = $model->row;
        }

        // raise events
        $this->raise('created', new InsertArgs([
            'data'      => $this->attributes,
            'instance'  => $this,
            'id'        => $this->row ? $this->row->getPrimary() : null
        ]));
    }

    protected function updateInstance()
    {
        // prcompute data
        $row = $this->getSavedRow();
        $originals = $row->toArray();
        $diff = array_filter($this->attributes, function($value, $key) use ($originals) {
            return $value != $originals[$key];
        }, ARRAY_FILTER_USE_BOTH);

        // raise events
        $args = new UpdateArgs([
            'data'      => $this->toNativeArray(),
            'instance'  => $this,
            'id'        => $row->getPrimary(),
            'diff'      => $diff
        ]);

        $this->raise('updating', $args);

        // update
        $result = $row->update($this->prepareDbData($this->attributes));

        // raise events
        $this->raise('updated', $args);

        return $result;
    }

    /**
     * @param class-string<Model> $class
     * @return Collection
     */
    protected function hasMany(string $class, ?string $throughColumn = null): ICollection
    {
        $repository = $this->dbino->repository($class);
        $configuration = $repository->getConfiguration();
        $related = $this->getSavedRow()->related($configuration->table, $throughColumn);

        return $repository->prepareCollection(new GroupedCollection($related, $configuration));
    }

    /**
     * @param class-string<Model> $class
     */
    protected function hasOne(string $class, ?string $throughColumn = null): ?Model
    {
        return $this->hasMany($class, $throughColumn)->first();
    }

    /**
     * @param class-string<Model> $class
     */
    protected function belongsTo(string $class, ?string $throughColumn = null): ?Model
    {
        if ($this->isNew()) {
            return $this->dbino->repository($class)->all()->get($this->$throughColumn);
        }

        $table = $class::configuration()->table;
        $ref = $this->getSavedRow()->ref($table, $throughColumn);

        if (!$ref) {
            return null;
        }

        return new $class($this->dbino, $ref);
    }

    /**
     * Maps many to many relationship. Example reference from Student (current) to Course (related):
     *
     * @param class-string<Model> $class Target class Course::class
     * @param string $intermediateTable Intermediate table student_courses
     * @param string $foreignColumn Column in intermediate table pointing to current class (student_id)
     * @param string $referenceColumn Column in intermediate table pointing to related class (course_id)
     * @return Collection
     */
    protected function belongsToMany(string $class, string $intermediateTable, string $foreignColumn, string $referenceColumn): ICollection
    {
        $repository = $this->dbino->repository($class);
        $configuration = $repository->getConfiguration();

        $row = $this->getSavedRow();
        $intermediate = $row->related($intermediateTable, $foreignColumn);
        $result = new ManyToManySelection($intermediate, $intermediateTable, $configuration->table, $foreignColumn, $referenceColumn, $row->getPrimary());

        return $repository->prepareCollection(new GroupedCollection($result, $configuration));
    }

    protected function addCast(string $field, AttributeCast $cast): void
    {
        $this->casts[$field] = $cast;
    }

    protected function initializeTraits(): void
    {
        $traits = [];

        // traits of parent classes too, parents first, each trait once
        for ($class = new \ReflectionClass($this); $class !== false; $class = $class->getParentClass()) {
            $traits = $class->getTraits() + $traits;
        }

        foreach ($traits as $trait) {
            $method = 'initialize' . $trait->getShortName();

            if (method_exists($this, $method)) {
                $this->$method();
            }
        }
    }

    protected function getAttribute(string $key): mixed
    {
        // get unsaved value if set
        if (array_key_exists($key, $this->attributes)) {
            return $this->readField($key, $this->attributes[$key]);
        }

        // call parent getter
        $value = null;

        try {
            if ($this->row !== null) {
                $value = $this->row->$key;
            }

        } catch (\Nette\MemberAccessException $ex) { // @phpstan-ignore catch.neverThrown (thrown by ActiveRow::__get())
            $this->row?->accessColumn(null);
            $value = $this->row?->$key;
        }

        return $this->readField($key, $value);
    }

    protected function setAttribute(string $name, mixed $value): void
    {
        $this->attributes[$name] = $value;
    }

    protected function setAttributes(iterable $data): void
    {
        foreach ($data as $key => $value) {
            $this->__set($key, $value);
        }
    }

    protected function toNativeArray(): array
    {
        $values = array_merge($this->row?->toArray() ?? [], $this->attributes);

        if (!$values) {
            throw new \Nette\InvalidStateException('Unable convert row to array');
        }

        return $values;
    }

    protected function readField(string $key, mixed $value): mixed
    {
        $cast = $this->getCast($key);

        $defaults = array_key_exists($key, $this->defaults()) ? $this->defaults()[$key] : null;
        $value = $value ?? $defaults;

        return $cast ? $cast->get($this, $key, $value, [ 'defaults' => $defaults ]) : $value;
    }

    protected function toCamelCase(string $input): string
    {
        $case = implode('',
            array_map(
                function($item) { return ucfirst(strtolower($item)); },
                explode('_', $input)
            )
        );

        return lcfirst($case);
    }

    protected function fromCamelCase(string $input): string
    {
        $input = ucfirst($input);

        preg_match_all('/([A-Z][A-Z0-9]*(?=$|[A-Z][a-z0-9])|[A-Za-z][a-z0-9]+)/', $input, $matches);

        $ret = $matches[0];
        foreach ($ret as &$match) {
            $match = $match == strtoupper($match) ? strtolower($match) : lcfirst($match);
        }

        return strtolower(implode('_', $ret));
    }

    protected function raise(string $event, ...$args): void
    {
        $this->raise_Events($event, ...$args);
        Reflection::callPrivateMethod($this->getConfiguration()->getRepository(), 'raise', [ $event, ...$args ]);
    }

    protected function getCast(string $field): ?AttributeCast
    {
        return isset($this->casts[$field]) ? $this->dbino->cast($this->casts[$field]) : null;
    }

    protected function prepareDbData(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $cast = $this->getCast($key);
            $result[$key] = $cast ? $cast->set($this, $key, $value) : $value;
        }

        return $result;
    }
    
    private function getSavedRow(): ActiveRow
    {
        return $this->row ?? throw new \Nette\InvalidStateException('Model ' . static::class . ' is not saved');
    }

    protected function getConfiguration(): Configuration
    {
        return new Configuration($this->dbino, [
            'model'         => static::class,
            'table'         => $this->table(),
            'repository'    => $this->repository(),
            'casts'         => $this->casts,
            'scopes'        => $this->scopes,
            'events'        => $this->events,
        ]);
    }
}
