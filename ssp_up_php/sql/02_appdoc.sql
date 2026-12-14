/* MariaDB: the tables the web page reads and writes (AppDoc, one row per record) and AppMeta.Version.
   Same as Sql/02_appdoc.sql for SQL Server. Safe to run again: never deletes data. */
CREATE TABLE IF NOT EXISTS `AppMeta` (
  `Id` INT NOT NULL,
  `Version` BIGINT NOT NULL,
  PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `AppDoc` (
  `Col` VARCHAR(40) NOT NULL,
  `DocId` VARCHAR(200) NOT NULL,
  `Json` JSON NOT NULL,
  `UpdatedAt` DATETIME NOT NULL DEFAULT (UTC_TIMESTAMP()),
  PRIMARY KEY (`Col`,`DocId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `AppMeta` (`Id`, `Version`) VALUES (1, 0);
