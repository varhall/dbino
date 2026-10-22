<?php

namespace Tests\Cases;

use Nette\InvalidStateException;
use Tester\Assert;
use Tests\Engine\BaseTestCase;
use Tests\Engine\TestContainer;
use Varhall\Dbino\Dbino;
use Varhall\Dbino\DbinoLocator;

require_once __DIR__ . '/../bootstrap.php';

class DbinoLocatorTest extends BaseTestCase
{
    use TestContainer;

    public function testNotInitialized()
    {
        Assert::exception(fn() => DbinoLocator::get(), InvalidStateException::class);
    }

    public function testExtensionRegistersContainerInstance()
    {
        $dbino = $this->getContainer()->getByType(Dbino::class);

        Assert::same($dbino, DbinoLocator::get());
        Assert::same($dbino, Dbino::instance());
    }
}

(new DbinoLocatorTest())->run();
