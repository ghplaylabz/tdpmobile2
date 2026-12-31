<?php
$domain = 'localhost';
return [
    'EmailTransport' => [
        'default' => [
            'url' => '',
        ],
    ],
    'Email' => [
        'default' => [
            'transport' => 'default',
            'from' => '',
        ],
    ],
    'Datasources' => [
        'default' => [
            'url' => '',
        ],
        'log_ds' => [
            'url' => '',
        ],
        'log_ds_ro' => [
            'url' => '',
        ],
    ],
    'Api' => [
        'url' => 'http://api.' . $domain,
        'secret' => '',
        'timeout' => 120,
    ],
    'ENVI' => 'DEV',
    'Default' => [
        'admin_email' => '',
        'from_email' => ['' => ''],
        'company_contact_no' => '',
        'contact_us_email' => '',
        'exception_emails' => [],
        'aws_prefix' => '',
    ],
    'TDP' => [
        'image_base' => '',
        'webroot' => '',
        'app_root' => '',
    ],
    'Features' => [
        'allotment' => true,
    ],
    'AWS' => [
        'credentials' => [
            'key'    => '',
            'secret' => '',
        ],
        'region' => '',
        'version' => '',
        'scheme' => '',
        'Bucket' => '',
        'prefix' => '',
    ],
    'AWSPublic' => [
        'credentials' => [
            'key'    => '',
            'secret' => '',
        ],
        'region' => '',
        'version' => '',
        'scheme' => '',
        'Bucket' => '',
        'public_host' => '',
    ],
    'Translation' => [
        'languages' => [
            'zh_CN' => '中文',
        ]
    ],
    // Logout timing (merged over config/app.php, which has timeout 360 / cookie_lifetime 14400).
    // 'timeout': minutes of inactivity before logout (server side, reset on every request).
    // 'session.cookie_lifetime': seconds the browser keeps the cookie, counted from login and NOT extended by
    // activity, so it is a hard limit per login; 0 = until the browser closes (then only 'timeout' applies).
    // 'Session' => [
    //     'timeout' => 120,
    //     'ini' => ['session.cookie_lifetime' => 0],
    // ],
    // Sign-in limits (rows in the shared `logins` table; tdpadmin's AgentLogin block mirrors the first two).
    'Login' => [
        // Password attempts per IP + email within max_minutes.
        'max_minutes' => 3,
        'max_count_per_max_minutes' => 5,
        // Password attempts per email from any IP.
        // 'account_max_count' => 20,
        // 'account_max_minutes' => 30,
        // Wrong codes (app / emailed / set-up) per account (any login, session or IP) that DISABLE the agent
        // user (status inactive, logged out, no password reset). They count until a complete sign-in (a correct
        // password alone doesn't reset them), or only within code_failure_minutes when that is set. The count is
        // cleared when the user is disabled; a master re-enables the user from Agent Users, or the back office.
        // 'code_max_failures' => 5,
        // 'code_failure_minutes' => null,
        // Wrong codes in one password login before "log in again" (default: code_max_failures).
        // 'code_max_per_login' => 5,
        // From this wrong code on, the error also warns how many more will disable the account.
        // 'code_warn_from' => 3,
        // Who is emailed when a user is disabled this way, besides Default.admin_email (always) and the agent's
        // master accounts (when the user isn't a master).
        // 'deactivation_notify_emails' => ['security@example.com'],
        // Sign-in code emails per account.
        // 'otp_mail_max' => 5,
        // 'otp_mail_minutes' => 15,
    ],
    // Login log and IP blocking (plugins/LoginGuard; defaults in LoginGuardPlugin::DEFAULTS).
    'LoginGuard' => [
        'block' => [
            // Block IPs automatically. Before turning this on, check that tdpadmin > Login Logs shows real
            // visitor IPs (not a proxy), and add your office and server IPs to the allowlist.
            'auto' => false,
            // Added to the Cloudflare ranges from app.php. IPs or CIDR ranges.
            'allowlist' => [],
            // An IP is blocked after failures on this many usernames, or this many failures, within the window.
            // 'window_minutes' => 15,
            // 'max_usernames' => 5,
            // 'max_failures' => 20,
            // 'temporary_minutes' => 60,
            // The block after this many temporary ones within the window is permanent (until released in tdpadmin).
            // 'permanent_after' => 3,
            // 'permanent_window_hours' => 24,
        ],
    ],
    'PdfGenerator' => [
        'url' => '',
        'api_key' => '',
    ],
    'Vouchers' => [
        'display_in_browser' => [
            'agent_ids' => [],
        ],
        'merged_expiration' => 60,
    ],
    // Set TWO_FACTOR_KEY in the environment (or encryptionKey here) before anyone sets up an authenticator.
    'TwoFactor' => [
        // 'encryptionKey' => '',
        // 'issuer' => 'TDP Agent',
    ],
    // Cloudflare Turnstile for "Try another way" on the authenticator code page (or the
    // TURNSTILE_SITE_KEY / TURNSTILE_SECRET_KEY env). Local testing: site 1x00000000000000000000AA,
    // secret 1x0000000000000000000000000000000AA always pass (2x... always fail).
    'Turnstile' => [
        // 'siteKey' => '',
        // 'secretKey' => '',
    ],
    'Mailer' => [
        'api_url' => '',
        'secret' => '',
    ],
    'CreditLogs' => [
        'days_to_show' => 50,
    ],
    'AgentTopups' => [
        'months_to_show' => 6,
    ],
];
