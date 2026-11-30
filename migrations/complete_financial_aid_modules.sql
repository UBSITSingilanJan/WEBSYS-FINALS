ALTER TABLE application
  ADD COLUMN IF NOT EXISTS reference_no VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS eligibility_checklist TEXT NULL,
  ADD COLUMN IF NOT EXISTS document_verification ENUM('Pending','Verified','Incomplete','Invalid') NOT NULL DEFAULT 'Pending',
  ADD COLUMN IF NOT EXISTS assessment_remarks TEXT NULL,
  ADD COLUMN IF NOT EXISTS assessed_by INT NULL,
  ADD COLUMN IF NOT EXISTS assessed_at DATETIME NULL;

UPDATE application SET reference_no = CONCAT('FA-', YEAR(application_date), '-', LPAD(applicant_id, 6, '0')) WHERE reference_no IS NULL OR reference_no = '';
ALTER TABLE application ADD UNIQUE KEY IF NOT EXISTS uq_application_reference_no (reference_no);

CREATE TABLE IF NOT EXISTS program_budget (
  budget_id INT AUTO_INCREMENT PRIMARY KEY,
  program_id INT NOT NULL UNIQUE,
  allocated_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  fiscal_year SMALLINT NOT NULL,
  updated_by INT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_program_budget_program FOREIGN KEY (program_id) REFERENCES assistance_program(program_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS distribution_schedule (
  schedule_id INT AUTO_INCREMENT PRIMARY KEY,
  applicant_id INT NOT NULL,
  scheduled_date DATE NOT NULL,
  scheduled_time TIME NULL,
  location VARCHAR(180) NULL,
  status ENUM('Scheduled','Completed','Cancelled') NOT NULL DEFAULT 'Scheduled',
  notes VARCHAR(500) NULL,
  created_by INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_distribution_applicant (applicant_id),
  CONSTRAINT fk_distribution_application FOREIGN KEY (applicant_id) REFERENCES application(applicant_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE assistance_release
  ADD COLUMN IF NOT EXISTS verification_status ENUM('Pending','Verified') NOT NULL DEFAULT 'Pending',
  ADD COLUMN IF NOT EXISTS verified_by INT NULL,
  ADD COLUMN IF NOT EXISTS verified_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS acknowledgment_no VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS acknowledged_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS household_record (
  household_id INT AUTO_INCREMENT PRIMARY KEY,
  household_code VARCHAR(30) NOT NULL UNIQUE,
  household_head VARCHAR(150) NOT NULL,
  address VARCHAR(300) NOT NULL,
  barangay VARCHAR(100) NOT NULL,
  household_size INT UNSIGNED NOT NULL DEFAULT 1,
  emergency_contact_name VARCHAR(150) NULL,
  emergency_contact_number VARCHAR(20) NULL,
  monthly_household_income DECIMAL(12,2) NULL,
  vulnerability_notes TEXT NULL,
  created_by INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS household_member (
  household_member_id INT AUTO_INCREMENT PRIMARY KEY,
  household_id INT NOT NULL,
  resident_id INT NULL,
  member_name VARCHAR(150) NOT NULL,
  relationship_to_head VARCHAR(80) NULL,
  age TINYINT UNSIGNED NULL,
  CONSTRAINT fk_household_member_household FOREIGN KEY (household_id) REFERENCES household_record(household_id) ON DELETE CASCADE,
  CONSTRAINT fk_household_member_resident FOREIGN KEY (resident_id) REFERENCES resident_information(resident_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
