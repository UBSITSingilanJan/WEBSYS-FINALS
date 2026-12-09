-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 10, 2026 at 12:26 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `financialaidsystem-new`
--

-- --------------------------------------------------------

--
-- Table structure for table `announcement`
--

CREATE TABLE `announcement` (
  `announcement_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `body` text NOT NULL,
  `category` enum('Announcement','Advisory','Reminder','Program Update') NOT NULL DEFAULT 'Announcement',
  `is_public` tinyint(1) NOT NULL DEFAULT 1,
  `posted_by` int(11) DEFAULT NULL,
  `starts_at` date DEFAULT NULL,
  `ends_at` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `application`
--

CREATE TABLE `application` (
  `applicant_id` int(11) NOT NULL,
  `resident_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `application_date` datetime NOT NULL DEFAULT current_timestamp(),
  `status` enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  `aid_type` varchar(150) NOT NULL,
  `firstname` varchar(50) NOT NULL,
  `middlename` varchar(50) DEFAULT NULL,
  `lastname` varchar(50) NOT NULL,
  `suffix` varchar(10) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `contact` varchar(20) DEFAULT NULL,
  `gender` enum('Male','Female','Other') DEFAULT NULL,
  `civilstatus` enum('Single','Married','Widowed','Annulled') DEFAULT NULL,
  `education` enum('Elementary','High School','Senior High School','College','Graduate','Vocational') DEFAULT NULL,
  `soloparent` enum('Yes','No') DEFAULT NULL,
  `children` tinyint(3) UNSIGNED DEFAULT NULL,
  `member` enum('Yes','No') DEFAULT NULL,
  `program` varchar(100) DEFAULT NULL,
  `dependent` enum('Yes','No') DEFAULT NULL,
  `relationship` varchar(50) DEFAULT NULL,
  `housenumber` varchar(20) DEFAULT NULL,
  `street` varchar(60) DEFAULT NULL,
  `barangay` varchar(50) DEFAULT NULL,
  `city` varchar(50) DEFAULT NULL,
  `province` varchar(50) DEFAULT NULL,
  `zipcode` char(4) DEFAULT NULL,
  `birthplace` varchar(60) DEFAULT NULL,
  `occupation` varchar(60) DEFAULT NULL,
  `school` varchar(100) DEFAULT NULL,
  `yearlevel` varchar(30) DEFAULT NULL,
  `course` varchar(100) DEFAULT NULL,
  `benefits` varchar(100) DEFAULT NULL,
  `enrolled` varchar(20) DEFAULT NULL,
  `attained` varchar(30) DEFAULT NULL,
  `senior` varchar(150) DEFAULT NULL,
  `issues` text DEFAULT NULL,
  `documents` text DEFAULT NULL,
  `reference_no` varchar(30) DEFAULT NULL,
  `approved_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `eligibility_checklist` text DEFAULT NULL,
  `document_verification` enum('Pending','Verified','Incomplete','Invalid') NOT NULL DEFAULT 'Pending',
  `assessment_remarks` text DEFAULT NULL,
  `assessed_by` int(11) DEFAULT NULL,
  `assessed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `application_document`
--

CREATE TABLE `application_document` (
  `document_id` int(11) NOT NULL,
  `applicant_id` int(11) NOT NULL,
  `requirement_label` varchar(150) NOT NULL DEFAULT 'Supporting Document',
  `original_name` varchar(255) NOT NULL,
  `mime_type` enum('image/jpeg','image/png','image/webp','application/pdf') NOT NULL,
  `file_data` mediumblob NOT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `assistance_program`
--

CREATE TABLE `assistance_program` (
  `program_id` int(11) NOT NULL,
  `program_name` varchar(150) NOT NULL,
  `program_description` text DEFAULT NULL,
  `description` text NOT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `assistance_release`
--

CREATE TABLE `assistance_release` (
  `release_id` int(11) NOT NULL,
  `applicant_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `release_date` date NOT NULL,
  `remarks` varchar(255) DEFAULT NULL,
  `verification_status` enum('Pending','Verified') NOT NULL DEFAULT 'Pending',
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `acknowledgment_no` varchar(40) DEFAULT NULL,
  `acknowledged_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `barangay_complaint`
--

CREATE TABLE `barangay_complaint` (
  `complaint_id` int(11) NOT NULL,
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
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `certificate_request`
--

CREATE TABLE `certificate_request` (
  `request_id` int(11) NOT NULL,
  `resident_id` int(11) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `certificate_type` enum('Barangay Certificate','Barangay Clearance') NOT NULL,
  `purpose` varchar(255) NOT NULL,
  `is_tenant` tinyint(1) NOT NULL DEFAULT 0,
  `id_address` varchar(255) DEFAULT NULL,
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
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `certificate_request_document`
--

CREATE TABLE `certificate_request_document` (
  `document_id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `document_type` enum('Valid ID','Landlord Acknowledgment Letter') NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `file_data` longblob NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `complaint_report`
--

CREATE TABLE `complaint_report` (
  `complaint_id` int(11) NOT NULL,
  `resident_id` int(11) NOT NULL,
  `category` varchar(80) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `location` varchar(255) DEFAULT NULL,
  `media_path` varchar(255) DEFAULT NULL,
  `media_mime` varchar(100) DEFAULT NULL,
  `media_original_name` varchar(255) DEFAULT NULL,
  `status` enum('Pending','Valid','Invalid') NOT NULL DEFAULT 'Pending',
  `worker_remarks` text DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `distribution_history`
--

CREATE TABLE `distribution_history` (
  `history_id` int(11) NOT NULL,
  `applicant_id` int(11) NOT NULL,
  `release_id` int(11) DEFAULT NULL,
  `action` enum('Schedule Created','Schedule Updated','Release Recorded','Release Updated','Release Verified','Acknowledgment Recorded') NOT NULL,
  `details` text DEFAULT NULL,
  `performed_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `distribution_schedule`
--

CREATE TABLE `distribution_schedule` (
  `schedule_id` int(11) NOT NULL,
  `applicant_id` int(11) NOT NULL,
  `scheduled_date` date NOT NULL,
  `scheduled_time` time DEFAULT NULL,
  `location` varchar(180) DEFAULT NULL,
  `status` enum('Scheduled','Completed','Cancelled') NOT NULL DEFAULT 'Scheduled',
  `notes` varchar(500) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `household_member`
--

CREATE TABLE `household_member` (
  `household_member_id` int(11) NOT NULL,
  `household_id` int(11) NOT NULL,
  `resident_id` int(11) DEFAULT NULL,
  `member_name` varchar(150) NOT NULL,
  `relationship_to_head` varchar(80) DEFAULT NULL,
  `age` tinyint(3) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `household_record`
--

CREATE TABLE `household_record` (
  `household_id` int(11) NOT NULL,
  `household_code` varchar(30) NOT NULL,
  `household_head` varchar(150) NOT NULL,
  `address` varchar(300) NOT NULL,
  `barangay` varchar(100) NOT NULL,
  `tenure_status` enum('Owner','Tenant') DEFAULT NULL,
  `landlord_name` varchar(150) DEFAULT NULL,
  `landlord_contact` varchar(20) DEFAULT NULL,
  `household_size` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `emergency_contact_name` varchar(150) DEFAULT NULL,
  `emergency_contact_number` varchar(20) DEFAULT NULL,
  `monthly_household_income` decimal(12,2) DEFAULT NULL,
  `vulnerability_notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notification`
--

CREATE TABLE `notification` (
  `notification_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `body` varchar(500) DEFAULT NULL,
  `link` varchar(255) DEFAULT NULL,
  `category` varchar(40) NOT NULL DEFAULT 'General',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `program_budget`
--

CREATE TABLE `program_budget` (
  `budget_id` int(11) NOT NULL,
  `program_id` int(11) NOT NULL,
  `allocated_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `fiscal_year` smallint(5) NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `resident_information`
--

CREATE TABLE `resident_information` (
  `resident_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `firstname` varchar(50) NOT NULL,
  `middlename` varchar(50) DEFAULT NULL,
  `lastname` varchar(50) NOT NULL,
  `suffix` varchar(10) DEFAULT NULL,
  `nickname` varchar(50) DEFAULT NULL,
  `birthdate` date DEFAULT NULL,
  `residency_type` enum('Permanent Resident','Temporary Resident') DEFAULT NULL,
  `move_in_date` date DEFAULT NULL,
  `age` tinyint(3) UNSIGNED DEFAULT NULL,
  `gender` enum('Male','Female','Other') DEFAULT NULL,
  `civilstatus` enum('Single','Married','Widowed','Annulled') DEFAULT NULL,
  `contact` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `housenumber` varchar(20) DEFAULT NULL,
  `street` varchar(60) DEFAULT NULL,
  `barangay` varchar(50) DEFAULT NULL,
  `city` varchar(50) DEFAULT NULL,
  `province` varchar(50) DEFAULT NULL,
  `zipcode` char(4) DEFAULT NULL,
  `address` varchar(300) DEFAULT NULL,
  `birthplace` varchar(60) DEFAULT NULL,
  `occupation` varchar(60) DEFAULT NULL,
  `monthly_income` decimal(10,2) DEFAULT NULL,
  `education` enum('Elementary','High School','Senior High School','College','Graduate','Vocational') DEFAULT NULL,
  `course` varchar(100) DEFAULT NULL,
  `talents` text DEFAULT NULL,
  `marketable_skills` text DEFAULT NULL,
  `health_condition` text DEFAULT NULL,
  `transport_mode` enum('Public transportation','Personal vehicle','Company service','Walking','Other') DEFAULT NULL,
  `transport_details` varchar(100) DEFAULT NULL,
  `soloparent` enum('Yes','No') DEFAULT NULL,
  `children` tinyint(3) UNSIGNED DEFAULT NULL,
  `member` enum('Yes','No') DEFAULT NULL,
  `program` varchar(100) DEFAULT NULL,
  `dependent` enum('Yes','No') DEFAULT NULL,
  `relationship` varchar(50) DEFAULT NULL,
  `benefits` varchar(100) DEFAULT NULL,
  `school` varchar(100) DEFAULT NULL,
  `yearlevel` varchar(30) DEFAULT NULL,
  `enrolled` varchar(20) DEFAULT NULL,
  `attained` varchar(30) DEFAULT NULL,
  `senior` varchar(150) DEFAULT NULL,
  `issues` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user`
--

CREATE TABLE `user` (
  `user_id` int(11) NOT NULL,
  `firstname` varchar(50) NOT NULL,
  `lastname` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `contact` varchar(20) DEFAULT NULL,
  `address` varchar(100) DEFAULT NULL,
  `position` enum('Barangay Captain','Kagawad','Secretary') DEFAULT NULL,
  `role` enum('resident','worker','admin') NOT NULL DEFAULT 'resident',
  `account_status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `user`
--

INSERT INTO `user` (`user_id`, `firstname`, `lastname`, `email`, `password`, `contact`, `address`, `position`, `role`, `account_status`, `must_change_password`) VALUES
(1, 'Admin', 'Account', 'admin@gmail.com', '$2y$12$fc9drSj7AdkdnBB3A4hr7eM0WofWvKqPs9Hvtvi773EM3KWK9e8RC', NULL, NULL, NULL, 'admin', 'Active', 0);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `announcement`
--
ALTER TABLE `announcement`
  ADD PRIMARY KEY (`announcement_id`),
  ADD KEY `idx_announcement_created` (`created_at`),
  ADD KEY `fk_announcement_user` (`posted_by`);

--
-- Indexes for table `application`
--
ALTER TABLE `application`
  ADD PRIMARY KEY (`applicant_id`),
  ADD UNIQUE KEY `uq_application_reference_no` (`reference_no`),
  ADD KEY `application_user_id` (`user_id`),
  ADD KEY `application_resident_id` (`resident_id`),
  ADD KEY `idx_application_status` (`status`),
  ADD KEY `idx_application_email` (`email`),
  ADD KEY `idx_application_name` (`lastname`,`firstname`);

--
-- Indexes for table `application_document`
--
ALTER TABLE `application_document`
  ADD PRIMARY KEY (`document_id`),
  ADD KEY `application_document_applicant_id` (`applicant_id`);

--
-- Indexes for table `assistance_program`
--
ALTER TABLE `assistance_program`
  ADD PRIMARY KEY (`program_id`),
  ADD UNIQUE KEY `unique_program_name` (`program_name`),
  ADD KEY `idx_program_created_by` (`created_by`);

--
-- Indexes for table `assistance_release`
--
ALTER TABLE `assistance_release`
  ADD PRIMARY KEY (`release_id`),
  ADD KEY `idx_applicant_id` (`applicant_id`),
  ADD KEY `idx_release_date` (`release_date`);

--
-- Indexes for table `barangay_complaint`
--
ALTER TABLE `barangay_complaint`
  ADD PRIMARY KEY (`complaint_id`),
  ADD UNIQUE KEY `uq_barangay_complaint_reference` (`reference_no`),
  ADD UNIQUE KEY `uq_barangay_complaint_case_no` (`case_no`),
  ADD KEY `idx_barangay_complaint_resident` (`resident_id`,`created_at`),
  ADD KEY `idx_barangay_complaint_status` (`status`,`created_at`),
  ADD KEY `fk_barangay_complaint_verifier` (`verified_by`);

--
-- Indexes for table `certificate_request`
--
ALTER TABLE `certificate_request`
  ADD PRIMARY KEY (`request_id`),
  ADD KEY `idx_certificate_request_resident_status` (`resident_id`,`status`),
  ADD KEY `idx_certificate_request_status_created` (`status`,`created_at`),
  ADD KEY `fk_certificate_request_created_by` (`created_by`);

--
-- Indexes for table `certificate_request_document`
--
ALTER TABLE `certificate_request_document`
  ADD PRIMARY KEY (`document_id`),
  ADD UNIQUE KEY `uq_certificate_request_document_type` (`request_id`,`document_type`);

--
-- Indexes for table `complaint_report`
--
ALTER TABLE `complaint_report`
  ADD PRIMARY KEY (`complaint_id`),
  ADD KEY `idx_complaint_report_resident_created` (`resident_id`,`created_at`),
  ADD KEY `idx_complaint_report_category_status` (`category`,`status`),
  ADD KEY `idx_complaint_report_status_created` (`status`,`created_at`),
  ADD KEY `fk_complaint_report_reviewer` (`reviewed_by`);

--
-- Indexes for table `distribution_history`
--
ALTER TABLE `distribution_history`
  ADD PRIMARY KEY (`history_id`),
  ADD KEY `idx_distribution_history_applicant` (`applicant_id`,`created_at`),
  ADD KEY `idx_distribution_history_release` (`release_id`),
  ADD KEY `idx_distribution_history_actor` (`performed_by`);

--
-- Indexes for table `distribution_schedule`
--
ALTER TABLE `distribution_schedule`
  ADD PRIMARY KEY (`schedule_id`),
  ADD UNIQUE KEY `uq_distribution_applicant` (`applicant_id`);

--
-- Indexes for table `household_member`
--
ALTER TABLE `household_member`
  ADD PRIMARY KEY (`household_member_id`),
  ADD KEY `idx_household_member_household` (`household_id`),
  ADD KEY `idx_household_member_resident` (`resident_id`);

--
-- Indexes for table `household_record`
--
ALTER TABLE `household_record`
  ADD PRIMARY KEY (`household_id`),
  ADD UNIQUE KEY `uq_household_code` (`household_code`);

--
-- Indexes for table `notification`
--
ALTER TABLE `notification`
  ADD PRIMARY KEY (`notification_id`),
  ADD KEY `idx_notification_user_read` (`user_id`,`is_read`,`created_at`);

--
-- Indexes for table `program_budget`
--
ALTER TABLE `program_budget`
  ADD PRIMARY KEY (`budget_id`),
  ADD UNIQUE KEY `uq_program_budget_program` (`program_id`);

--
-- Indexes for table `resident_information`
--
ALTER TABLE `resident_information`
  ADD PRIMARY KEY (`resident_id`),
  ADD UNIQUE KEY `resident_information_user_id` (`user_id`),
  ADD KEY `idx_resident_name` (`lastname`,`firstname`);

--
-- Indexes for table `user`
--
ALTER TABLE `user`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `unique_email` (`email`),
  ADD KEY `idx_user_role` (`role`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `announcement`
--
ALTER TABLE `announcement`
  MODIFY `announcement_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `application`
--
ALTER TABLE `application`
  MODIFY `applicant_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `application_document`
--
ALTER TABLE `application_document`
  MODIFY `document_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `assistance_program`
--
ALTER TABLE `assistance_program`
  MODIFY `program_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `assistance_release`
--
ALTER TABLE `assistance_release`
  MODIFY `release_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `barangay_complaint`
--
ALTER TABLE `barangay_complaint`
  MODIFY `complaint_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `certificate_request`
--
ALTER TABLE `certificate_request`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `certificate_request_document`
--
ALTER TABLE `certificate_request_document`
  MODIFY `document_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `complaint_report`
--
ALTER TABLE `complaint_report`
  MODIFY `complaint_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `distribution_history`
--
ALTER TABLE `distribution_history`
  MODIFY `history_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `distribution_schedule`
--
ALTER TABLE `distribution_schedule`
  MODIFY `schedule_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `household_member`
--
ALTER TABLE `household_member`
  MODIFY `household_member_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `household_record`
--
ALTER TABLE `household_record`
  MODIFY `household_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `notification`
--
ALTER TABLE `notification`
  MODIFY `notification_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `program_budget`
--
ALTER TABLE `program_budget`
  MODIFY `budget_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `resident_information`
--
ALTER TABLE `resident_information`
  MODIFY `resident_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `user`
--
ALTER TABLE `user`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `announcement`
--
ALTER TABLE `announcement`
  ADD CONSTRAINT `fk_announcement_user` FOREIGN KEY (`posted_by`) REFERENCES `user` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `application`
--
ALTER TABLE `application`
  ADD CONSTRAINT `application_resident_fk` FOREIGN KEY (`resident_id`) REFERENCES `resident_information` (`resident_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `application_user_fk` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `application_document`
--
ALTER TABLE `application_document`
  ADD CONSTRAINT `application_document_applicant_fk` FOREIGN KEY (`applicant_id`) REFERENCES `application` (`applicant_id`) ON DELETE CASCADE;

--
-- Constraints for table `assistance_program`
--
ALTER TABLE `assistance_program`
  ADD CONSTRAINT `assistance_program_user_fk` FOREIGN KEY (`created_by`) REFERENCES `user` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `assistance_release`
--
ALTER TABLE `assistance_release`
  ADD CONSTRAINT `assistance_release_application_fk` FOREIGN KEY (`applicant_id`) REFERENCES `application` (`applicant_id`);

--
-- Constraints for table `barangay_complaint`
--
ALTER TABLE `barangay_complaint`
  ADD CONSTRAINT `fk_barangay_complaint_resident` FOREIGN KEY (`resident_id`) REFERENCES `resident_information` (`resident_id`),
  ADD CONSTRAINT `fk_barangay_complaint_verifier` FOREIGN KEY (`verified_by`) REFERENCES `user` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `certificate_request`
--
ALTER TABLE `certificate_request`
  ADD CONSTRAINT `fk_certificate_request_created_by` FOREIGN KEY (`created_by`) REFERENCES `user` (`user_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_certificate_request_resident` FOREIGN KEY (`resident_id`) REFERENCES `resident_information` (`resident_id`);

--
-- Constraints for table `certificate_request_document`
--
ALTER TABLE `certificate_request_document`
  ADD CONSTRAINT `fk_certificate_request_document_request` FOREIGN KEY (`request_id`) REFERENCES `certificate_request` (`request_id`) ON DELETE CASCADE;

--
-- Constraints for table `complaint_report`
--
ALTER TABLE `complaint_report`
  ADD CONSTRAINT `fk_complaint_report_resident` FOREIGN KEY (`resident_id`) REFERENCES `resident_information` (`resident_id`),
  ADD CONSTRAINT `fk_complaint_report_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `user` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `distribution_schedule`
--
ALTER TABLE `distribution_schedule`
  ADD CONSTRAINT `fk_distribution_application` FOREIGN KEY (`applicant_id`) REFERENCES `application` (`applicant_id`) ON DELETE CASCADE;

--
-- Constraints for table `household_member`
--
ALTER TABLE `household_member`
  ADD CONSTRAINT `fk_household_member_household` FOREIGN KEY (`household_id`) REFERENCES `household_record` (`household_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_household_member_resident` FOREIGN KEY (`resident_id`) REFERENCES `resident_information` (`resident_id`) ON DELETE SET NULL;

--
-- Constraints for table `notification`
--
ALTER TABLE `notification`
  ADD CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `program_budget`
--
ALTER TABLE `program_budget`
  ADD CONSTRAINT `fk_program_budget_program` FOREIGN KEY (`program_id`) REFERENCES `assistance_program` (`program_id`) ON DELETE CASCADE;

--
-- Constraints for table `resident_information`
--
ALTER TABLE `resident_information`
  ADD CONSTRAINT `resident_information_user_fk` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
