-- Cloudflare D1 (SQLite) Schema & Seed Data for Advance Gatepass Management System

CREATE TABLE IF NOT EXISTS `gatepass` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `entry_time` TEXT DEFAULT NULL,
  `exit_time` TEXT DEFAULT NULL,
  `gate` INTEGER NOT NULL,
  `purpose_of_visit` TEXT NOT NULL,
  `invited_by` INTEGER DEFAULT NULL,
  `staff` INTEGER DEFAULT NULL,
  `individual` INTEGER DEFAULT NULL,
  `group` INTEGER DEFAULT NULL,
  `vehicle` INTEGER DEFAULT NULL,
  `luggage` INTEGER DEFAULT NULL,
  `date` TEXT DEFAULT NULL,
  `status` TEXT DEFAULT NULL,
  `reason` TEXT
);

CREATE INDEX IF NOT EXISTS `idx_gatepass_gate` ON `gatepass` (`gate`);
CREATE INDEX IF NOT EXISTS `idx_gatepass_invited_by` ON `gatepass` (`invited_by`);
CREATE INDEX IF NOT EXISTS `idx_gatepass_staff` ON `gatepass` (`staff`);
CREATE INDEX IF NOT EXISTS `idx_gatepass_individual` ON `gatepass` (`individual`);
CREATE INDEX IF NOT EXISTS `idx_gatepass_group` ON `gatepass` (`group`);
CREATE INDEX IF NOT EXISTS `idx_gatepass_vehicle` ON `gatepass` (`vehicle`);
CREATE INDEX IF NOT EXISTS `idx_gatepass_luggage` ON `gatepass` (`luggage`);

INSERT OR IGNORE INTO `gatepass` (`id`, `entry_time`, `exit_time`, `gate`, `purpose_of_visit`, `invited_by`, `staff`, `individual`, `group`, `vehicle`, `luggage`, `date`, `status`, `reason`) VALUES
(1, '12:20:00', '01:00:00', 1, 'Go see HR', NULL, NULL, 1, NULL, NULL, NULL, '2018-04-16', 'Approved', NULL);

CREATE TABLE IF NOT EXISTS `gates` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `name` TEXT NOT NULL
);

INSERT OR IGNORE INTO `gates` (`id`, `name`) VALUES
(1, 'Main Gate');

CREATE TABLE IF NOT EXISTS `individuals` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `full_name` TEXT NOT NULL,
  `national_id` TEXT NOT NULL,
  `phone_number` TEXT NOT NULL,
  `gender` TEXT NOT NULL
);

INSERT OR IGNORE INTO `individuals` (`id`, `full_name`, `national_id`, `phone_number`, `gender`) VALUES
(1, 'Ali Jahuzi', '3366515172', '078726576171', 'Male');

CREATE TABLE IF NOT EXISTS `kikundi` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `group_name` TEXT NOT NULL,
  `members` TEXT
);

CREATE TABLE IF NOT EXISTS `luggage` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `type` TEXT NOT NULL,
  `name` TEXT NOT NULL,
  `owner` TEXT DEFAULT NULL
);

INSERT OR IGNORE INTO `luggage` (`id`, `type`, `name`, `owner`) VALUES
(1, 'Luggage In', 'Cement,Tiles,2 spades,Wheelbarrow', '336789000');

CREATE TABLE IF NOT EXISTS `membership_grouppermissions` (
  `permissionID` INTEGER PRIMARY KEY AUTOINCREMENT,
  `groupID` INTEGER DEFAULT NULL,
  `tableName` TEXT DEFAULT NULL,
  `allowInsert` INTEGER DEFAULT NULL,
  `allowView` INTEGER NOT NULL DEFAULT 0,
  `allowEdit` INTEGER NOT NULL DEFAULT 0,
  `allowDelete` INTEGER NOT NULL DEFAULT 0
);

INSERT OR IGNORE INTO `membership_grouppermissions` (`permissionID`, `groupID`, `tableName`, `allowInsert`, `allowView`, `allowEdit`, `allowDelete`) VALUES
(1, 2, 'gatepass', 1, 3, 3, 3),
(2, 2, 'gates', 1, 3, 3, 3),
(3, 2, 'individuals', 1, 3, 3, 3),
(4, 2, 'kikundi', 1, 3, 3, 3),
(5, 2, 'luggage', 1, 3, 3, 3),
(6, 2, 'staff', 1, 3, 3, 3),
(7, 2, 'vehicles', 1, 3, 3, 3);

CREATE TABLE IF NOT EXISTS `membership_groups` (
  `groupID` INTEGER PRIMARY KEY AUTOINCREMENT,
  `name` TEXT DEFAULT NULL,
  `description` TEXT,
  `allowSignup` INTEGER DEFAULT NULL,
  `needsApproval` INTEGER DEFAULT NULL
);

INSERT OR IGNORE INTO `membership_groups` (`groupID`, `name`, `description`, `allowSignup`, `needsApproval`) VALUES
(1, 'anonymous', 'Anonymous group created automatically on 2018-04-16', 0, 0),
(2, 'Admins', 'Admin group created automatically on 2018-04-16', 0, 1);

CREATE TABLE IF NOT EXISTS `membership_userpermissions` (
  `permissionID` INTEGER PRIMARY KEY AUTOINCREMENT,
  `memberID` TEXT NOT NULL,
  `tableName` TEXT DEFAULT NULL,
  `allowInsert` INTEGER DEFAULT NULL,
  `allowView` INTEGER NOT NULL DEFAULT 0,
  `allowEdit` INTEGER NOT NULL DEFAULT 0,
  `allowDelete` INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS `membership_userrecords` (
  `recID` INTEGER PRIMARY KEY AUTOINCREMENT,
  `tableName` TEXT DEFAULT NULL,
  `pkValue` TEXT DEFAULT NULL,
  `memberID` TEXT DEFAULT NULL,
  `dateAdded` INTEGER DEFAULT NULL,
  `dateUpdated` INTEGER DEFAULT NULL,
  `groupID` INTEGER DEFAULT NULL,
  UNIQUE(`tableName`, `pkValue`)
);

CREATE INDEX IF NOT EXISTS `idx_membership_userrecords_pkValue` ON `membership_userrecords` (`pkValue`);
CREATE INDEX IF NOT EXISTS `idx_membership_userrecords_tableName` ON `membership_userrecords` (`tableName`);
CREATE INDEX IF NOT EXISTS `idx_membership_userrecords_memberID` ON `membership_userrecords` (`memberID`);
CREATE INDEX IF NOT EXISTS `idx_membership_userrecords_groupID` ON `membership_userrecords` (`groupID`);

INSERT OR IGNORE INTO `membership_userrecords` (`recID`, `tableName`, `pkValue`, `memberID`, `dateAdded`, `dateUpdated`, `groupID`) VALUES
(1, 'gates', '1', 'admin', 1523870789, 1523870789, 2),
(2, 'individuals', '1', 'admin', 1523870822, 1523870822, 2),
(3, 'gatepass', '1', 'admin', 1523870838, 1523870838, 2),
(4, 'luggage', '1', 'admin', 1523873726, 1523873726, 2);

CREATE TABLE IF NOT EXISTS `membership_users` (
  `memberID` TEXT PRIMARY KEY NOT NULL,
  `passMD5` TEXT DEFAULT NULL,
  `email` TEXT DEFAULT NULL,
  `signupDate` TEXT DEFAULT NULL,
  `groupID` INTEGER DEFAULT NULL,
  `isBanned` INTEGER DEFAULT NULL,
  `isApproved` INTEGER DEFAULT NULL,
  `custom1` TEXT,
  `custom2` TEXT,
  `custom3` TEXT,
  `custom4` TEXT,
  `comments` TEXT,
  `pass_reset_key` TEXT DEFAULT NULL,
  `pass_reset_expiry` INTEGER DEFAULT NULL
);

CREATE INDEX IF NOT EXISTS `idx_membership_users_groupID` ON `membership_users` (`groupID`);

INSERT OR IGNORE INTO `membership_users` (`memberID`, `passMD5`, `email`, `signupDate`, `groupID`, `isBanned`, `isApproved`, `custom1`, `custom2`, `custom3`, `custom4`, `comments`, `pass_reset_key`, `pass_reset_expiry`) VALUES
('admin', 'f598379226ffa8ea80b0597111fac18a', 'admin@admin.com', '2018-04-16', 2, 0, 1, NULL, NULL, NULL, NULL, 'Admin member created automatically on 2018-04-16
Record updated automatically on 2020-07-13', NULL, NULL),
('admins', '2aefc34200a294a3cc7db81b43a81873', 'test@gmail.com', '2020-07-13', 2, 0, 1, 'test', 'test', 'test', 'test', 'test', NULL, NULL),
('guest', NULL, NULL, '2018-04-16', 1, 0, 1, NULL, NULL, NULL, NULL, 'Anonymous member created automatically on 2018-04-16', NULL, NULL);

CREATE TABLE IF NOT EXISTS `staff` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `full_name` TEXT NOT NULL,
  `national_id` TEXT NOT NULL,
  `department` TEXT DEFAULT NULL,
  `phone_number` TEXT NOT NULL,
  `gender` TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS `vehicles` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `reg_number` TEXT NOT NULL
);
