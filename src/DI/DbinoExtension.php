<?php

namespace Varhall\Dbino\DI;

use Nette\DI\CompilerExtension;
use Nette\DI\Definitions\Reference;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\DI\Definitions\Statement;
use Nette\DI\InvalidConfigurationException;
use Varhall\Dbino\Attributes\Handle;
use Varhall\Dbino\Dbino;
use Varhall\Dbino\Model;
use Varhall\Dbino\Repository;

class DbinoExtension extends CompilerExtension
{
    public function loadConfiguration()
    {
        $this->compiler->loadDefinitionsFromConfig(
            $this->loadFromFile(__DIR__ . '/dbino.neon')['services'],
        );

        $this->initialization->addBody('\Varhall\Dbino\DbinoLocator::set($this->getByType(\Varhall\Dbino\Dbino::class));');
    }

    public function beforeCompile()
    {
        $builder = $this->getContainerBuilder();
        $repositories = [];

        foreach ($builder->findByType(Repository::class) as $name => $definition) {
            $class = $definition->getType();

            if ($class === null) {
                continue;
            }

            $reflection = new \ReflectionClass($class);
            $attribute = $reflection->getAttributes(Handle::class)[0] ?? null;

            if ($attribute === null || !($definition instanceof ServiceDefinition)) {
                continue;
            }

            $model = $attribute->newInstance()->model;

            if (!is_subclass_of($model, Model::class)) {
                throw new InvalidConfigurationException("Repository {$class} handles {$model}, which is not subclass of " . Model::class . '.');
            }

            if (isset($repositories[$model])) {
                throw new InvalidConfigurationException("Model {$model} is handled by both {$repositories[$model]['class']} and {$class}.");
            }

            $repositories[$model] = [ 'class' => $class, 'service' => $name ];

            $definition->addSetup(new Statement(
                [ new Reference(Dbino::class), 'bootstrapRepository' ],
                [ new Reference(Reference::Self), $model ],
            ));

            // class attributes are not part of the hash Nette uses to detect changed classes
            $this->compiler->addDependencies(array_filter([ $reflection->getFileName() ]));
        }

        $dbino = $builder->getDefinitionByType(Dbino::class);
        assert($dbino instanceof ServiceDefinition);
        $dbino->setArgument('repositories', $repositories);
    }
}
