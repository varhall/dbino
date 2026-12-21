<?php

namespace Tests\Cases\DI;

use Nette\Bootstrap\Configurator;
use Nette\DI\Compiler;
use Nette\DI\InvalidConfigurationException;
use Nette\InvalidStateException;
use Tester\Assert;
use Tests\Engine\BaseTestCase;
use Varhall\Dbino\DI\DbinoExtension;
use Varhall\Dbino\Tests\Models\Book;
use Varhall\Dbino\Tests\Repositories\ConflictingBooksRepository;
use Varhall\Dbino\Tests\Repositories\DuplicatePostsRepository;
use Varhall\Dbino\Tests\Repositories\NotModelRepository;
use Varhall\Dbino\Tests\Repositories\PostsRepository;

require_once __DIR__ . '/../../bootstrap.php';

class DbinoExtensionTest extends BaseTestCase
{
    private function compile(array $services): Compiler
    {
        $compiler = new Compiler();
        $compiler->addExtension('dbino', new DbinoExtension());
        $compiler->addConfig([ 'services' => $services ]);
        $compiler->setClassName('DbinoExtensionTestContainer');
        $compiler->compile();

        return $compiler;
    }

    public function testRepositoryFileIsWatched()
    {
        $file = (new \ReflectionClass(PostsRepository::class))->getFileName();
        $dependencies = $this->compile([ PostsRepository::class ])->exportDependencies();

        Assert::true(array_key_exists($file, $dependencies[1]));
    }

    public function testDuplicateHandle()
    {
        Assert::exception(
            fn() => $this->compile([ PostsRepository::class, DuplicatePostsRepository::class ]),
            InvalidConfigurationException::class,
            '%a%handled by both%a%',
        );
    }

    public function testHandledClassMustBeModel()
    {
        Assert::exception(
            fn() => $this->compile([ NotModelRepository::class ]),
            InvalidConfigurationException::class,
            '%a%not subclass of%a%',
        );
    }

    public function testModelPointingToDifferentRepository()
    {
        $configurator = new Configurator();
        unset($configurator->defaultExtensions['security']); // its user storage requires nette/http
        $configurator->setTempDirectory(dirname(TMP_DIR));
        $configurator->addConfig(CONFIG_DIR . '/tests.neon');
        $configurator->addConfig([ 'services' => [ ConflictingBooksRepository::class ] ]);
        $configurator->addDynamicParameters([ 'env' => getenv() ]);
        $configurator->createContainer();

        Assert::exception(
            fn() => Book::configuration()->getRepository(),
            InvalidStateException::class,
            '%a%handled by%a%',
        );
    }
}

(new DbinoExtensionTest())->run();
