# Financial Aid System – Completed Topic No. 3 Modules

## Installation

1. Back up your existing `financialaidsystem-new` database.
2. Import `financialaidsystem-new.sql` if this is a fresh installation.
3. If you already have the database, do not re-import the full dump. Run `migrations/complete_financial_aid_modules.sql` once in phpMyAdmin.
4. Confirm `dbconn.php` matches your local MySQL username, password, and database name.
5. Open the project through XAMPP/Apache.

## Added modules

- Resident registration support: separate household registry with household head, address, barangay, household size, emergency contact, income, vulnerability notes, and member list.
- Program management remains configurable; each program can have a budget allocation and fiscal year.
- Online applications receive a human-readable reference number (`FA-YYYY-000001`).
- Application assessment: eligibility checklist, document verification status, assessment remarks, assessor, and assessment timestamp.
- Beneficiary management: approved beneficiary list with assistance received and release history links.
- Assistance distribution: schedule approved applications; record release verification; generate acknowledgment numbers for verified releases.
- Budget monitoring: allocated, approved, released, remaining budget, and utilization by program.
- Reports: applicant status counts, beneficiary counts, program summaries, monthly releases, CSV export, and print view.

## Workflow

1. Worker creates/maintains an assistance program and its requirements.
2. Worker sets a budget for the program in Budget Monitoring.
3. Resident applies and receives an application reference number.
4. Worker opens Manage Applications → Assess / Verify, completes the eligibility checklist, verifies documents, and writes remarks.
5. Worker updates application status to Approved or Rejected.
6. Approved applications can be scheduled under Distributions. Record the financial release in Manage Applications.
7. Under Distributions, verify the release and create the acknowledgment record.
8. Review Beneficiaries, Budget Monitoring, and Reports.

## Notes

- Budget figures are calculated from actual `assistance_release` records. Approved amounts are not treated as released funds.
- The household registry is a separate household record module; it does not automatically merge or overwrite existing resident profiles.
- Run the migration before using the new pages because the new pages rely on the added database columns and tables.
