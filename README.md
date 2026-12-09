# WEBSYS-FINALS

## Resident management and applications

`financialaidsystem-new.sql` is the database schema used by this project. For a fresh installation, import it. For an existing installation, back up the database and apply the required migrations, including `migrations/add_complaint_reports.sql`, once each. Existing resident records need their verified move-in date entered through **Manage Residents**. Resident self-registration and worker-created resident records capture the date they moved into the barangay. Workers enter program document requirements one per line; residents can view active programs and upload one file for each listed requirement. Residents become eligible to apply for financial aid after six months; online and worker-created applications are blocked before that date.

Residents can submit complaints with optional photo or video evidence from **Report a Complaint**. Workers review and mark each report valid or invalid under **Complaints & Reports**. Complaint evidence is limited to 35 MB and is served only to the submitting resident and barangay workers.

## Project structure

- `admin/`, `resident/`, and `worker/` contain role-specific pages.
- `application/` contains the resident application page and shared application-form styles.
- `classes/` contains database-backed application, resident, program, and user logic.
- `migrations/` contains one-time schema updates for existing databases.
- `uploads/applications/` contains legacy application-document files referenced by older database records. Current online application uploads are stored as BLOBs in the `application_document` database table. Do not remove the legacy files unless their database references have been migrated or intentionally discarded.
## Barangay complaints (KP Form No. 7)

Residents file formal complaints against a person from **File a Complaint**. The form follows KP Form No. 7 (complainant/s, respondent/s, "For", the complaint statement and relief/s) and requires a valid ID or proof of residency (JPEG, PNG, WebP or PDF, up to 10 MB). Workers open **Complaints (KP Form 7)**, compare the uploaded ID with the resident record, tick the residency checklist and either **Accept & File** (a Barangay Case No. `BC-YYYY-0001` and the received date are assigned) or **Reject** with a reason. Filed cases can later be marked Settled, Dismissed or Referred. `kp_form7.php` prints the filled-in form. ID files are stored in `uploads/complaint_ids/` and are served only to the complainant and workers.

For an existing database, back up and run `migrations/add_barangay_complaints.sql`, then `migrations/add_notifications_announcements_budget.sql`, then `migrations/add_resident_tenure.sql` once each. Edit `BarangayComplaint::LUPON_CHAIRMAN_NAME` in `classes/barangay_complaint.php` to print the Punong Barangay's name on forms and reports.

The older resident issue reports (noise, sanitation, roads…) are now labelled **Report an Issue** / **Community Reports**.

## Printing reports

Workers use **Print Reports** to print a Barangay Summary Report for any date range (applications, releases, KP complaints, community reports, certificate requests) with a letterhead and signature lines.
