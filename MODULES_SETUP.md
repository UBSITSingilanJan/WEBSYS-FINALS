# Financial Aid System – Completed Topic No. 3 Modules

## Installation

1. Back up your existing `financialaidsystem-new` database.
2. Import `financialaidsystem-new.sql` if this is a fresh installation. It includes the certificate-request and complaint-report schemas and distribution-history setup/backfill.
3. If you already have the database, do not re-import the full dump over it. Back up first and apply `migrations/add_complaint_reports.sql` along with any other schema changes needed by that installation.
4. Confirm `dbconn.php` matches your local MySQL username, password, and database name.
5. Open the project through XAMPP/Apache.

## Added modules

- Resident registration support: separate household registry with household head, address, barangay, household size, emergency contact, income, vulnerability notes, and member list.
- Program management remains configurable for program details and requirements.
- Online applications receive a human-readable reference number (`FA-YYYY-000001`).
- Application assessment: eligibility checklist, document verification status, assessment remarks, assessor, and assessment timestamp.
- Beneficiary management: approved beneficiary list with assistance received and release history links.
- Assistance distribution: schedule approved applications; record release verification; generate acknowledgment numbers for verified releases.
- Reports: applicant status counts, beneficiary counts, program summaries, monthly releases, CSV export, and print view.
- Complaint reporting: residents can submit categorized complaints with optional image/video evidence; workers can review reports as valid or invalid and see totals by category and review status.

## Workflow

1. Worker creates/maintains an assistance program and its requirements.
2. Resident applies and receives an application reference number.
3. Worker opens Manage Applications → Assess / Verify, completes the eligibility checklist, verifies documents, and writes remarks.
4. Worker updates application status to Approved or Rejected.
5. Approved applications can be scheduled under Distributions. Record the financial release in Manage Applications.
6. Under Distributions, verify the release and create the acknowledgment record.
7. Review Beneficiaries and Reports.

## Notes

- The Budget Monitoring page has been removed. Existing budget records and the database table are retained.
- The household registry is a separate household record module; it does not automatically merge or overwrite existing resident profiles.
- The combined certificate and distribution schemas are included in `financialaidsystem-new.sql`.
