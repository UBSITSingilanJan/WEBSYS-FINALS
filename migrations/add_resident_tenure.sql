-- Round 3 update. Run once on an existing database (after add_notifications_announcements_budget.sql).
-- Records whether a resident owns the home or is a tenant, with the landlord and
-- the uploaded landlord document (acknowledgment letter or lease contract).

ALTER TABLE `resident_information`
  ADD COLUMN IF NOT EXISTS `tenure_status` enum('Owner','Tenant') DEFAULT NULL AFTER `move_in_date`,
  ADD COLUMN IF NOT EXISTS `landlord_name` varchar(150) DEFAULT NULL AFTER `tenure_status`,
  ADD COLUMN IF NOT EXISTS `landlord_contact` varchar(20) DEFAULT NULL AFTER `landlord_name`,
  ADD COLUMN IF NOT EXISTS `landlord_doc_path` varchar(255) DEFAULT NULL AFTER `landlord_contact`,
  ADD COLUMN IF NOT EXISTS `landlord_doc_mime` varchar(100) DEFAULT NULL AFTER `landlord_doc_path`,
  ADD COLUMN IF NOT EXISTS `landlord_doc_name` varchar(255) DEFAULT NULL AFTER `landlord_doc_mime`;
