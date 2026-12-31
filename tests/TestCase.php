<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** actingAs() = a new sign-in: forget the last person's password mark, as a real login does. */
    public function be($user, $guard = null)
    {
        $this->app['session']->forget('password_hash_staff');

        return parent::be($user, $guard);
    }

    /**
     * Refuse to run (and so refuse to let RefreshDatabase wipe anything) unless the
     * tests are on the throwaway in-memory SQLite database from phpunit.xml.
     * A cached config (bootstrap/cache/config.php from `config:cache` / `optimize`)
     * makes Laravel ignore phpunit.xml and point the tests at the real database.
     */
    protected function setUpTraits()
    {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Tests stopped: they would run on the '{$connection}' database ({$database}), not in-memory SQLite. "
                . 'Run `php artisan config:clear` (a cached config ignores phpunit.xml) and try again.'
            );
        }

        return parent::setUpTraits();
    }
}
