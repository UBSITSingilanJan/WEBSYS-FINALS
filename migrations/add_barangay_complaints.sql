-- Barangay complaints filed with KP Form No. 7 (Office of the Lupong Tagapamayapa).
-- Run once on an existing database (after add_complaint_reports.sql).
-- The complainant uploads a valid ID or proof of residency, and a barangay
-- worker verifies that the complainant currently lives in the barangay
-- before the complaint is received, filed and given a Barangay Case No.

CREATE TABLE IF NOT EXISTS `barangay_complaint` (
  `complaint_id` int(11) NOT NULL AUTO_INCREMENT,
  `reference_no` varchar(30) NOT NULL,
  `case_no` varchar(30) DEFAULT NULL,
  `resident_id` int(11) NOT NULL,
  `complainants` text NOT NULL,
  `respondents` text NOT NULL,
  `respondent_address` varchar(255) DEFAULT NULL,
  `complaint_for` varchar(255) NOT NULL,
  `complaint_body` text NOT NULL,
  `reliefs` text NOT NULL,
  `id_type` varchar(80) NOT NULL,
  `id_file_path` varchar(255) NOT NULL,
  `id_file_mime` varchar(100) NOT NULL,
  `id_file_original_name` varchar(255) NOT NULL,
  `status` enum('Pending','Filed','Rejected','Settled','Dismissed','Referred') NOT NULL DEFAULT 'Pending',
  `residency_status` enum('Pending','Verified','Not Verified') NOT NULL DEFAULT 'Pending',
  `verification_checklist` text DEFAULT NULL,
  `verification_remarks` text DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `case_remarks` text DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`complaint_id`),
  UNIQUE KEY `uq_barangay_complaint_reference` (`reference_no`),
  UNIQUE KEY `uq_barangay_complaint_case_no` (`case_no`),
  KEY `idx_barangay_complaint_resident` (`resident_id`, `created_at`),
  KEY `idx_barangay_complaint_status` (`status`, `created_at`),
  CONSTRAINT `fk_barangay_complaint_resident` FOREIGN KEY (`resident_id`) REFERENCES `resident_information` (`resident_id`),
  CONSTRAINT `fk_barangay_complaint_verifier` FOREIGN KEY (`verified_by`) REFERENCES `user` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
