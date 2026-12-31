<?php
declare(strict_types=1);

namespace LoginGuard\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * Empty login_logs table (schema from the app's test schema dumps); the tests create the rows.
 */
class LoginLogsFixture extends TestFixture
{
    public string $connection = 'test_log_ds';

    public string $table = 'login_logs';
}
