<?php
declare(strict_types=1);

namespace LoginGuard\Controller\Component;

use Cake\Controller\Component;
use Cake\Http\ServerRequest;
use Cake\ORM\Locator\LocatorAwareTrait;
use LoginGuard\LoginGuardPlugin;
use LoginGuard\Service\IpBlocker;
use LoginGuard\Util\IpRange;
use Throwable;

/**
 * Records login page visits and sign-in steps, and blocks IPs that fail too often. Load it in the login
 * controller: `$this->loadComponent('LoginGuard.LoginGuard')`.
 *
 * A problem here never breaks a login: it is reported with error_log() (the app's own log may use the
 * same database). Never pass a password or code to these methods.
 */
class LoginGuardComponent extends Component
{
    use LocatorAwareTrait;

    public const SUCCESS = 'success';
    public const FAILED = 'failed';
    public const BLOCKED = 'blocked';

    /** Which sign-in code was submitted: emailed, from the authenticator app, or while setting the app up. */
    public const CODE_EMAIL = 'code_email';
    public const CODE_APP = 'code_app';
    public const CODE_SETUP = 'code_setup';
    /** The pending login was lost, so the kind of code is not known. */
    public const CODE_UNKNOWN = 'code';

    /**
     * The login page was opened.
     *
     * @return void
     */
    public function pageView(): void
    {
        if (LoginGuardPlugin::config('log.page_views')) {
            $this->write('page_view', 'viewed', null, null);
        }
    }

    /**
     * The login form was submitted.
     *
     * @param string $result self::SUCCESS, self::FAILED, or self::BLOCKED when refused before the password was checked
     * @param mixed $username As typed
     * @param string|null $reason Short reason code
     * @return void
     */
    public function password(string $result, mixed $username, ?string $reason = null): void
    {
        $this->write('password', $result, $username, $reason);
    }

    /**
     * A sign-in code was submitted during login.
     *
     * @param string $type self::CODE_*
     * @param string $result self::SUCCESS, self::FAILED, or self::BLOCKED when refused before the code was checked
     * @param mixed $username Username of the pending login, null when unknown
     * @param string|null $reason Short reason code
     * @return void
     */
    public function code(string $type, string $result, mixed $username, ?string $reason = null): void
    {
        $this->write($type, $result, $username, $reason);
    }

    /**
     * The user is fully signed in.
     *
     * @param mixed $username Username
     * @param string|null $reason Short reason code when it wasn't a normal login
     * @return void
     */
    public function login(mixed $username, ?string $reason = null): void
    {
        $this->write('login', self::SUCCESS, $username, $reason);
    }

    /**
     * The client IP, as logged and blocked.
     *
     * @param \Cake\Http\ServerRequest $request Request
     * @return string
     */
    public static function clientIp(ServerRequest $request): string
    {
        $resolver = LoginGuardPlugin::config('ip_resolver');
        $ip = (string)(is_callable($resolver) ? $resolver($request) : $request->clientIp());

        return IpRange::normalize($ip) ?? mb_substr(mb_scrub($ip), 0, 45);
    }

    /**
     * @param string $action LoginLogsTable::ACTIONS key
     * @param string $result LoginLogsTable::RESULTS key
     * @param mixed $username Username
     * @param string|null $reason Reason code
     * @return void
     */
    private function write(string $action, string $result, mixed $username, ?string $reason): void
    {
        if (!LoginGuardPlugin::config('log.enabled')) {
            return;
        }
        try {
            $request = $this->getController()->getRequest();
            $ip = self::clientIp($request);
            $table = $this->fetchTable('LoginGuard.LoginLogs');
            $table->saveOrFail($table->newEntity([
                'app' => (string)LoginGuardPlugin::config('app'),
                'action' => $action,
                'result' => $result,
                'reason' => $reason,
                'user_table' => (string)LoginGuardPlugin::config('user_table'),
                'username' => $this->clean($username, 190),
                'ip' => $ip,
                'user_agent' => $this->clean($request->getHeaderLine('User-Agent'), 255),
            ], ['validate' => false]));
        } catch (Throwable $e) {
            error_log('LoginGuard: could not write login_logs: ' . $e->getMessage());

            return;
        }
        if ($result === self::FAILED || $reason === 'rate_limited') {
            (new IpBlocker())->evaluate($ip);
        }
    }

    /**
     * Visitor input made safe to store: valid UTF-8, cut to the column length.
     *
     * @param mixed $value Value
     * @param int $length Column length
     * @return string|null Null when empty or not a string
     */
    private function clean(mixed $value, int $length): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(mb_scrub(trim($value), 'UTF-8'), 0, $length, 'UTF-8');
    }
}
