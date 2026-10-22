<?php

namespace Varhall\Dbino\Attributes;

use Varhall\Dbino\Model;

/**
 * Binds a repository registered in DI to the model it handles,
 * so the model does not need to override Model::repository().
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class Handle
{
    /**
     * @param class-string<Model> $model
     */
    public function __construct(public readonly string $model) {}
}
