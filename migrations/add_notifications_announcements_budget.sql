-- Round 2 updates. Run once on an existing database (after add_barangay_complaints.sql).
-- Adds notifications, announcements, household tenure (owner / tenant) and the
-- address shown on the valid ID for certificate requests.

CREATE TABLE IF NOT EXISTS `notification` (
  `notification_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `body` varchar(500) DEFAULT NULL,
  `link` varchar(255) DEFAULT NULL,
  `category` varchar(40) NOT NULL DEFAULT 'General',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`notification_id`),
  KEY `idx_notification_user_read` (`user_id`, `is_read`, `created_at`),
  CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `announcement` (
  `announcement_id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(150) NOT NULL,
  `body` text NOT NULL,
  `category` enum('Announcement','Advisory','Reminder','Program Update') NOT NULL DEFAULT 'Announcement',
  `is_public` tinyint(1) NOT NULL DEFAULT 1,
  `posted_by` int(11) DEFAULT NULL,
  `starts_at` date DEFAULT NULL,
  `ends_at` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`announcement_id`),
  KEY `idx_announcement_created` (`created_at`),
  CONSTRAINT `fk_announcement_user` FOREIGN KEY (`posted_by`) REFERENCES `user` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `household_record`
  ADD COLUMN IF NOT EXISTS `tenure_status` enum('Owner','Tenant') DEFAULT NULL AFTER `barangay`,
  ADD COLUMN IF NOT EXISTS `landlord_name` varchar(150) DEFAULT NULL AFTER `tenure_status`,
  ADD COLUMN IF NOT EXISTS `landlord_contact` varchar(20) DEFAULT NULL AFTER `landlord_name`;

ALTER TABLE `certificate_request`
  ADD COLUMN IF NOT EXISTS `id_address` varchar(255) DEFAULT NULL AFTER `is_tenant`;
