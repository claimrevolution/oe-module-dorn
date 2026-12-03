CREATE TABLE IF NOT EXISTS `mod_dorn_routes`(
  `lab_guid` varchar(100)
  ,`route_guid` varchar(100)
  ,`ppid` bigint(20) default NULL
  ,`uid` bigint(20) default NULL
  ,`lab_name` varchar(100) default NULL
  ,`lab_account_number` varchar(100) default NULL
  ,`text_line_break_character` varchar(100) default NULL
  ,PRIMARY KEY (`lab_guid`, `route_guid`)
);

-- DORN environments (2.0.0). Added with ALTER rather than in the CREATE above so this file also
-- brings an existing table up to date. Installs that never re-run this file get the same changes
-- from DornSchema::ensure() the first time a module page loads.
-- dorn_environment: the DORN environment ('test' or 'production') the route was created in.
-- Routes from before it are DORN test routes, the only DORN environment offered until now.
#IfMissingColumn mod_dorn_routes dorn_environment
ALTER TABLE `mod_dorn_routes` ADD COLUMN `dorn_environment` VARCHAR(20) DEFAULT NULL;
UPDATE `mod_dorn_routes` SET `dorn_environment` = 'test' WHERE `dorn_environment` IS NULL;
#EndIf

-- retired_at: set when "Retire DORN ... setup" retires the route after the key moved environment.
#IfMissingColumn mod_dorn_routes retired_at
ALTER TABLE `mod_dorn_routes` ADD COLUMN `retired_at` DATETIME DEFAULT NULL;
#EndIf

-- The module's own settings, e.g. the DORN environment this OpenEMR's setup was made in.
CREATE TABLE IF NOT EXISTS `mod_dorn_settings` (
  `setting_key` VARCHAR(64) NOT NULL PRIMARY KEY,
  `setting_value` TEXT DEFAULT NULL,
  `updated_at` DATETIME DEFAULT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `mod_dorn_compendium` (
  `compendium_id` BIGINT(20) NOT NULL AUTO_INCREMENT,
  `lab_guid` VARCHAR(100) NULL,
  `version` VARCHAR(50) NULL,
  `lab_type` VARCHAR(30) NULL,
  PRIMARY KEY (`compendium_id`));

  CREATE TABLE IF NOT EXISTS `mod_dorn_orderable_items` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `compendium_id` BIGINT(20) NULL,
  `code` VARCHAR(50) NULL,
  `loinc` VARCHAR(10) NULL,
  `name` VARCHAR(255) NULL,
  `unique_name` VARCHAR(305) NULL,
  `testing_frequency` VARCHAR(255) NULL,
  `is_active` BIT NULL,
  `specimen_limit` INT NULL,
  `specimen_type_notes` VARCHAR(500) NULL,
  `orderable_item_type` VARCHAR(45) NULL,
  PRIMARY KEY (`id`));

-- The module's ZITADEL service-user key (encrypted) and its cached access token, in one singleton row.
CREATE TABLE IF NOT EXISTS `mod_dorn_auth` (
  `id` TINYINT(1) PRIMARY KEY DEFAULT 1,
  `zitadel_key` TEXT DEFAULT NULL,
  `zitadel_key_id` VARCHAR(64) NOT NULL DEFAULT '',
  `zitadel_user_id` VARCHAR(64) NOT NULL DEFAULT '',
  `zitadel_key_expires` VARCHAR(40) NOT NULL DEFAULT '',
  `access_token` TEXT DEFAULT NULL,
  `access_token_expires_at` DATETIME DEFAULT NULL,
  `updated_at` DATETIME DEFAULT NULL
) ENGINE=InnoDB;

-- DORN webhook (2.0.0). Pushes from the Labs API wait here until they are handled. A result has one row for good
-- (dedupe_key "result:<guid>"), so it is imported once however it arrives. Same definition as DornSchema::CREATE_INBOX.
CREATE TABLE IF NOT EXISTS `mod_dorn_inbox` (
  `id` BIGINT(20) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `type` VARCHAR(20) NOT NULL,
  `guid` VARCHAR(36) NOT NULL,
  `order_number` VARCHAR(50) DEFAULT NULL,
  `dedupe_key` VARCHAR(64) DEFAULT NULL,
  `source` VARCHAR(10) NOT NULL DEFAULT 'push',
  `state` VARCHAR(20) NOT NULL DEFAULT 'pending',
  `attempts` INT NOT NULL DEFAULT 0,
  `next_attempt_at` DATETIME DEFAULT NULL,
  `claim_token` VARCHAR(32) DEFAULT NULL,
  `claimed_until` DATETIME DEFAULT NULL,
  `last_error` TEXT DEFAULT NULL,
  `received_at` DATETIME NOT NULL,
  `handled_at` DATETIME DEFAULT NULL,
  UNIQUE KEY `uq_mod_dorn_inbox_dedupe` (`dedupe_key`),
  KEY `ix_mod_dorn_inbox_due` (`state`, `next_attempt_at`)
) ENGINE=InnoDB;

-- The push token ids (jti) seen in the last 10 minutes, so a captured push can't be replayed.
CREATE TABLE IF NOT EXISTS `mod_dorn_webhook_jti` (
  `jti` VARCHAR(64) NOT NULL PRIMARY KEY,
  `seen_at` DATETIME NOT NULL,
  KEY `ix_mod_dorn_webhook_jti_seen` (`seen_at`)
) ENGINE=InnoDB;

-- The background service (2.0.0): every 5 minutes it finishes notifications and, with automatic import on, imports ready
-- results. Added off; enabling the module turns it on (ModuleManagerListener). Installs that never re-run this file get it,
-- on, from DornSchema::ensure() the first time a module page loads.
#IfNotRow background_services name DORN_Results
INSERT INTO `background_services` (`name`, `title`, `active`, `running`, `next_run`, `execute_interval`, `function`, `require_once`, `sort_order`) VALUES
('DORN_Results', 'DORN lab results and notifications', 0, 0, NOW(), 5, 'oe_module_dorn_background_service', '/interface/modules/custom_modules/oe-module-dorn/background_service.php', 100);
#EndIf
