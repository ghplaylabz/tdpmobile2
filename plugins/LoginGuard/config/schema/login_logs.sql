-- Login page visits and sign-in attempts (LoginGuard plugin). Run on the LOG database (log_ds).
-- Or: bin/cake migrations migrate --plugin LoginGuard --connection log_ds
-- After running: bin/cake schema_cache clear
--
-- action: page_view, password, code_email, code_app, code_setup, code (type unknown), login
-- result: viewed, success, failed, blocked (refused before the password or code was checked)

CREATE TABLE IF NOT EXISTS `login_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `app` varchar(30) NOT NULL,
  `action` varchar(20) NOT NULL,
  `result` varchar(20) NOT NULL,
  `reason` varchar(50) DEFAULT NULL,
  `user_table` varchar(50) NOT NULL,
  `username` varchar(190) DEFAULT NULL,
  `ip` varchar(45) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `created_idx` (`created`),
  KEY `username_created_idx` (`username`, `created`),
  KEY `ip_created_idx` (`ip`, `created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
