<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        $this->ensureSafeTestingDatabaseBeforeBoot();
        parent::setUp();
    }

    private function ensureSafeTestingDatabaseBeforeBoot(): void
    {
        if (file_exists(__DIR__ . '/../bootstrap/cache/config.php')) {
            throw new RuntimeException(
                'ABORTED: Config cache is present (bootstrap/cache/config.php). '.
                'Run "php artisan config:clear" before running tests to prevent using non-test database config.'
            );
        }

        $appEnv = strtolower((string) (getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? '')));
        if ($appEnv !== '' && $appEnv !== 'testing') {
            throw new RuntimeException("ABORTED: APP_ENV must be testing, got '{$appEnv}'.");
        }

        $connection = strtolower((string) (getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? '')));
        $database = (string) (getenv('DB_DATABASE') ?: ($_ENV['DB_DATABASE'] ?? ''));

        $isSqliteInMemory = $connection === 'sqlite' && $database === ':memory:';
        $isNamedAsTestDatabase = $database !== ''
            && preg_match('/(^test_|_test$|testing|test)/i', $database) === 1;

        if (!$isSqliteInMemory && !$isNamedAsTestDatabase) {
            throw new RuntimeException(
                "ABORTED: Unsafe test database detected [connection={$connection}, database={$database}]. ".
                "Use sqlite :memory: or a dedicated database containing 'test' in its name."
            );
        }
    }
}
