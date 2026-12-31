<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Login page visits and sign-in attempts. Lives in the LOG database, so run it there, once per database:
 *
 *     bin/cake migrations migrate --plugin LoginGuard --connection log_ds
 *
 * Same table as config/schema/login_logs.sql; skipped when that file was already run.
 */
class CreateLoginLogs extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        if ($this->hasTable('login_logs')) {
            return;
        }
        $this->table('login_logs', ['id' => false, 'primary_key' => ['id'], 'collation' => 'utf8mb4_unicode_ci'])
            ->addColumn('id', 'biginteger', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('app', 'string', ['limit' => 30, 'null' => false])
            ->addColumn('action', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('result', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('reason', 'string', ['limit' => 50, 'null' => true, 'default' => null])
            ->addColumn('user_table', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('username', 'string', ['limit' => 190, 'null' => true, 'default' => null])
            ->addColumn('ip', 'string', ['limit' => 45, 'null' => false])
            ->addColumn('user_agent', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addIndex(['created'], ['name' => 'created_idx'])
            ->addIndex(['username', 'created'], ['name' => 'username_created_idx'])
            ->addIndex(['ip', 'created'], ['name' => 'ip_created_idx'])
            ->create();
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->table('login_logs')->drop()->save();
    }
}
