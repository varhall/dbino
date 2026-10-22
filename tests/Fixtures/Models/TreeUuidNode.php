<?php

namespace Varhall\Dbino\Tests\Models;

use Varhall\Dbino\Model;
use Varhall\Dbino\Traits\TreeNode;
use Varhall\Dbino\Traits\Uuid;

class TreeUuidNode extends Model
{
    use TreeNode;
    use Uuid;

    protected $casts = [
        'id' => 'uuid',
    ];

    protected function table()
    {
        return 'tree_uuid_nodes';
    }
}
