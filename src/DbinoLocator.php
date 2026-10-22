<?php

namespace Varhall\Dbino;

use Nette\InvalidStateException;

/**
 * Static access point for code that cannot receive Dbino via DI (Model::all(), Model::find(), ...).
 * New code should inject Dbino or a Repository instead.
 */
final class DbinoLocator
{
    private static ?Dbino $dbino = null;

    public static function set(Dbino $dbino): void
    {
        self::$dbino = $dbino;
    }

    public static function get(): Dbino
    {
        return self::$dbino ?? throw new InvalidStateException(
            'Dbino is not initialized. Register ' . DI\DbinoExtension::class . ' in your configuration.'
        );
    }
}
