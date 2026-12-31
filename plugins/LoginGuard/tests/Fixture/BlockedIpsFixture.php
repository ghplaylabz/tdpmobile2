<?php
declare(strict_types=1);

namespace LoginGuard\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * Empty blocked_ips table (schema from the app's test schema dumps); the tests create the rows.
 */
class BlockedIpsFixture extends TestFixture
{
    public string $connection = 'test';

    public string $table = 'blocked_ips';
}
