<?php

namespace Varhall\Dbino\Traits;


use Varhall\Dbino\Events\InsertArgs;
use Varhall\Dbino\Model;

trait Uuid
{
    protected function initializeUuid(): void
    {
        $this->on('creating', function(InsertArgs $args) {
            $this->fillUuidColumns($args->instance);
        });
    }

    private function fillUuidColumns(Model $model): void
    {
        foreach ($this->uuidColumns() as $column) {
            if (empty($model->$column)) {
                $model->$column = $this->guid();
            }
        }
    }

    private function uuidColumns(): array
    {
        return array_keys(array_filter($this->casts, function($cast) {
            return $cast === 'uuid';
        }));
    }

    private function guid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
