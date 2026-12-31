-- Blocked IPs (LoginGuard plugin). Run on the MAIN database. tdpadmin owns the table: prefer its migration.
-- After running: bin/cake schema_cache clear
--
-- One row per block; ended blocks stay as history. In force = released_at IS NULL AND
-- (expires_at IS NULL OR expires_at > now).
-- ip: an exact IPv4/IPv6 address, or a CIDR range (added by an admin). type: temporary, permanent.
-- source: auto, manual. released_by: admins.id.

CREATE TABLE IF NOT EXISTS `blocked_ips` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ip` varchar(64) NOT NULL,
  `type` varchar(10) NOT NULL,
  `source` varchar(10) NOT NULL,
  `app` varchar(30) DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `released_at` datetime DEFAULT NULL,
  `released_by` binary(16) DEFAULT NULL,
  `release_note` varchar(255) DEFAULT NULL,
  `created` datetime NOT NULL,
  `modified` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ip_created_idx` (`ip`, `created`),
  KEY `active_idx` (`released_at`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
