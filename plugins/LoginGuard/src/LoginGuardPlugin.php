<?php
declare(strict_types=1);

namespace LoginGuard;

use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Utility\Hash;

/**
 * Login log (`login_logs`) and temporary / permanent IP blocking (`blocked_ips`).
 * See README.md for installation. Configured by the app's `LoginGuard` block.
 */
class LoginGuardPlugin extends BasePlugin
{
    public const VERSION = '1.1.0';

    /**
     * Used for every key the app's `LoginGuard` block leaves out.
     */
    public const DEFAULTS = [
        // Name of this app in login_logs.app / blocked_ips.app. Failures are counted per app.
        'app' => 'app',
        // Table the usernames belong to.
        'user_table' => 'users',
        // callable(ServerRequest): string. Null: $request->clientIp().
        'ip_resolver' => null,
        'log' => [
            'enabled' => true,
            'datasource' => 'log_ds',
            'page_views' => true,
        ],
        'block' => [
            // Refuse blocked IPs in this app.
            'enforce' => false,
            // Block IPs automatically after too many failures in this app.
            'auto' => false,
            'datasource' => 'default',
            // Failures are counted over this window; reaching either limit blocks the IP.
            'window_minutes' => 15,
            'max_usernames' => 5,
            'max_failures' => 20,
            'temporary_minutes' => 60,
            // After this many temporary blocks within the window, the next block is permanent.
            'permanent_after' => 3,
            'permanent_window_hours' => 24,
            // IPs or CIDR ranges that are never blocked automatically.
            'allowlist' => [],
            'skip_private_ips' => true,
        ],
    ];

    protected ?string $name = 'LoginGuard';

    protected bool $bootstrapEnabled = false;

    protected bool $routesEnabled = false;

    protected bool $middlewareEnabled = false;

    protected bool $consoleEnabled = false;

    /**
     * A setting from the app's `LoginGuard` block, or its default.
     *
     * @param string $path Dot path, e.g. `block.window_minutes`
     * @return mixed
     */
    public static function config(string $path): mixed
    {
        return Configure::read('LoginGuard.' . $path) ?? Hash::get(self::DEFAULTS, $path);
    }
}
