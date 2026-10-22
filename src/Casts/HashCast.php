<?php

namespace Varhall\Dbino\Casts;

use Nette\Security\Passwords;
use Varhall\Dbino\Model;

class HashCast extends AttributeCast
{
    /** @var Passwords */
    protected $passwords;

    public function __construct(Passwords $passwords)
    {
        $this->passwords = $passwords;
    }

    public function set(Model $model, $property, $value)
    {
        // keep values that are already hashed, e.g. copied by duplicate() or from toArray()
        if ($value === null || password_get_info($value)['algo'] !== null) {
            return $value;
        }

        return $this->passwords->hash($value);
    }
}