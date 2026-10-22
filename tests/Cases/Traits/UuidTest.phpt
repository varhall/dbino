<?php

namespace Tests\Cases\Traits;

use Tester\Assert;
use Tests\Engine\DatabaseTestCase;
use Varhall\Dbino\Tests\Models\TreeUuidNode;
use Varhall\Dbino\Tests\Models\Visitor;

require_once __DIR__ . '/../../bootstrap.php';

class UuidTest extends DatabaseTestCase
{
    public function testCreate()
    {
        $visitor = Visitor::create([ 'name' => 'Steiner' ]);

        Assert::match('#^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$#', $visitor->id);
        Assert::equal('Steiner', Visitor::find($visitor->id)->name);
    }

    public function testUnique()
    {
        $first = Visitor::create([ 'name' => 'First' ]);
        $second = Visitor::create([ 'name' => 'Second' ]);

        Assert::notEqual($first->id, $second->id);
    }

    public function testCombinableWithTreeNode()
    {
        Assert::true(class_exists(TreeUuidNode::class));
    }
}

(new UuidTest())->run();
