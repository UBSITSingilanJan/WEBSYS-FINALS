-- Apply after the base schema has created resident_information and user.
CREATE TABLE IF NOT EXISTS `certificate_request` (
  `request_id` int(11) NOT NULL AUTO_INCREMENT,
  `resident_id` int(11) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `certificate_type` enum('Barangay Certificate','Barangay Clearance') NOT NULL,
  `purpose` varchar(255) NOT NULL,
  `is_tenant` tinyint(1) NOT NULL DEFAULT 0,
  `id_verified` tinyint(1) NOT NULL DEFAULT 0,
  `address_verified` tinyint(1) NOT NULL DEFAULT 0,
  `landlord_acknowledgment_received` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('Pending','Approved','Rejected','Released') NOT NULL DEFAULT 'Pending',
  `worker_remarks` text DEFAULT NULL,
  `interview_at` datetime DEFAULT NULL,
  `interview_remarks` text DEFAULT NULL,
  `release_at` datetime DEFAULT NULL,
  `release_remarks` text DEFAULT NULL,
  `issued_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`request_id`),
  KEY `idx_certificate_request_resident_status` (`resident_id`, `status`),
  KEY `idx_certificate_request_status_created` (`status`, `created_at`),
  CONSTRAINT `fk_certificate_request_resident` FOREIGN KEY (`resident_id`) REFERENCES `resident_information` (`resident_id`),
  CONSTRAINT `fk_certificate_request_created_by` FOREIGN KEY (`created_by`) REFERENCES `user` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- Uploaded supporting documents for resident-side certificate / clearance requests.
-- Run these ALTER statements once if certificate_request already exists.
ALTER TABLE `certificate_request`
  ADD COLUMN `resident_document_path` varchar(255) DEFAULT NULL AFTER `is_tenant`,
  ADD COLUMN `landlord_document_path` varchar(255) DEFAULT NULL AFTER `resident_document_path`;
