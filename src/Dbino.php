<?php

namespace Varhall\Dbino;

use Nette\Database\Explorer;
use Nette\DI\Container;
use Nette\InvalidStateException;
use Varhall\Dbino\Casts\AttributeCast;
use Varhall\Dbino\Casts\AttributeCastFactory;

class Dbino
{
    /**
     * @param array<class-string<Model>, array{class: class-string<Repository>, service: string}> $repositories
     *        repositories bound to models using #[Handle], filled by DbinoExtension
     */
    public function __construct(private Container $container, private array $repositories = []) {}


    /// STATIC METHODS

    /**
     * @deprecated Use DbinoLocator::set(), DbinoExtension does it automatically
     */
    public static function initialize(Container $container): void
    {
        DbinoLocator::set(new static($container)); // @phpstan-ignore new.static
    }

    /**
     * @deprecated Inject Dbino via DI, or use DbinoLocator::get() where DI is not available
     */
    public static function instance(): self
    {
        return DbinoLocator::get();
    }


    /// PUBLIC METHODS

    public function repository(string $model): Repository
    {
        if (!is_subclass_of($model, Model::class)) {
            throw new InvalidStateException('Class ' . $model . ' is not subclass of ' . Model::class);
        }

        $config = $model::configuration();
        $class = $config->repository;
        $bound = $this->repositories[$model] ?? null;

        if ($bound !== null) {
            if ($class !== $bound['class']) {
                throw new InvalidStateException("Model {$model} is handled by {$bound['class']} (#[Handle]), but {$model}::repository() returns {$class}.");
            }

            /** @var Repository $repository */
            $repository = $this->container->getService($bound['service']);
            return $repository;
        }

        if ($class === Repository::class) {
            // the generic repository must never be shared, every model needs its own instance
            $repository = new Repository();

        } else if (in_array($class, array_column($this->repositories, 'class'), true)) {
            // the DI instance is bound to another model, this model needs its own one
            $repository = $this->container->createInstance($class);

        } else {
            $repository = $this->container->getByType($class, false) ?? new $class();
        }

        if (!($repository instanceof Repository)) {
            throw new InvalidStateException('Repository is not instance of ' . Repository::class);
        }

        return $repository->bootstrap($config, $this->explorer());
    }

    /**
     * Repository class bound to the model using #[Handle], if any
     */
    public function repositoryClass(string $model): ?string
    {
        return $this->repositories[$model]['class'] ?? null;
    }

    /**
     * @internal Called by DI when a repository with #[Handle] is created
     */
    public function bootstrapRepository(Repository $repository, string $model): void
    {
        $repository->bootstrap($model::configuration(), $this->explorer());
    }

    public function cast($type): ?AttributeCast
    {
        return $this->container->getByType(AttributeCastFactory::class)->create($type);
    }

    public function explorer(): Explorer
    {
        return $this->container->getByType(Explorer::class);
    }
}
