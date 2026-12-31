# LoginGuard

CakePHP 5 plugin (PHP 8.2+, CakePHP 5.3+) that:

- logs login page visits and sign-in attempts to `login_logs` (log database);
- blocks IPs that fail to sign in too often: temporarily first, permanently if it keeps happening.

The master copy lives in **tdpadmin**. Change it there, raise `LoginGuardPlugin::VERSION`, then copy the
whole `plugins/LoginGuard` folder to the other projects. Keep app-specific code out of the plugin.

## Install

1. Copy this folder to `plugins/LoginGuard`. In the app's `composer.json` add to `autoload.psr-4`
   `"LoginGuard\\": "plugins/LoginGuard/src/"`, and to `autoload-dev.psr-4`
   `"LoginGuard\\Test\\": "plugins/LoginGuard/tests/"`. Run `composer dump-autoload`.
2. Load it: `'LoginGuard' => []` in `config/plugins.php`, or `$this->addPlugin('LoginGuard')`.
3. Add a `LoginGuard` config block. Every key and default is in `LoginGuardPlugin::DEFAULTS`; set at least
   `app`, `user_table`, `ip_resolver` (when behind a proxy) and `block.enforce`.
4. Create the tables, once per database (apps that share the databases share the tables):
   - `login_logs`, log database: `bin/cake migrations migrate --plugin LoginGuard --connection log_ds`
   - `blocked_ips`, main database: tdpadmin's own migration (`bin/cake migrations migrate` there)

   Without migrations, run the files in `config/schema/` instead. Then `bin/cake schema_cache clear`.
5. In the login controller:

```php
$this->loadComponent('LoginGuard.LoginGuard');

$this->LoginGuard->pageView();                                                      // GET login page
$this->LoginGuard->password(LoginGuardComponent::FAILED, $email, 'wrong_password'); // form submitted
$this->LoginGuard->code(LoginGuardComponent::CODE_EMAIL, LoginGuardComponent::SUCCESS, $email); // or CODE_APP, CODE_SETUP
$this->LoginGuard->login($email);                                                   // fully signed in

$ip = LoginGuardComponent::clientIp($this->request);
if ((new IpBlocker())->blockType($ip) !== null) { /* refuse */ }                    // temporary or permanent
```

Use the reason `rate_limited` for attempts your own rate limit refuses: those count towards a block.
Log attempts from a blocked IP with the reason `blocked_ip`: those don't.

## Blocking rules

Failures are counted per IP and per app over `window_minutes`. Reaching `max_usernames` different usernames
or `max_failures` in total blocks the IP for `temporary_minutes`. After `permanent_after` temporary blocks
within `permanent_window_hours`, the next one is permanent. When an admin releases a block the count starts
again. Allowlisted and private addresses are never blocked automatically.

**Before setting `block.auto` to true**, check that `login_logs.ip` holds real visitor addresses, not your
proxy or load balancer. Otherwise one attacker gets everyone blocked.

Blocks are cached for 60 seconds, so a block or release made elsewhere can take that long to apply.
