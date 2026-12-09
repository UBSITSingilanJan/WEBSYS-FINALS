# Update 3: print fix, resident form, owner/tenant

## Database (required)
- Existing database: back up, then run `migrations/add_resident_tenure.sql` once (after `add_notifications_announcements_budget.sql`). It adds home ownership, landlord name and contact, and the landlord document to `resident_information`. It is safe to run twice.
- Fresh install: `financialaidsystem-new.sql` already includes everything.
- Make sure `uploads/resident_docs/` exists and is writable by Apache (its `.htaccess` blocks direct access; files are opened through `resident_document.php`).

## What changed
- **Printing.** The browser no longer prints its own date and page title at the top or the localhost link at the bottom. Every printable page (Print Reports, KP Form 7, resident record and the rest) sets the page margin to 0 and draws its own margin, so Chrome and Edge leave out their header and footer. Print Reports keeps a 12 mm gap at the top and bottom of every page. Fixed a blank extra page when printing a resident record.
- **Manage Residents and registration.** The Education, Health and Family Assistance sections are removed. They now appear only in the financial aid application, where they belong.
- **Owner or tenant.** Every resident now has "Home ownership" (Owner / Tenant). For a tenant the form asks for the date they moved in, the landlord name and contact, and an upload of the landlord acknowledgment letter or lease contract (JPG, PNG, WEBP or PDF, up to 10 MB). A tenant cannot be saved without it. The resident record shows ownership, move-in date, landlord and a link to the document (or a red "Missing" badge). Residents can only open their own document; workers can open any.
- **One Residency type field.** "Residency type" and "Home ownership" are merged into one field: Permanent resident (owner / family-owned home) or Tenant (renting or boarding). Choosing Tenant shows the move-in date and landlord fields. The address fields (house, street, barangay, city, province, ZIP) now sit together, with Residency type after them. Existing records keep working: an old "Temporary Resident" shows as Tenant. No extra migration is needed.
- **Aid application.** Shows the Education, Health and Family sections again, with home ownership and landlord shown read-only from the profile.

---

# Update 2: fixes, notifications, budget monitoring and one consistent UI

## Database (required)
- Existing database: back up, then run `migrations/add_notifications_announcements_budget.sql` once (after `add_barangay_complaints.sql`). It adds the `notification` and `announcement` tables, owner/tenant fields on `household_record`, and `id_address` on `certificate_request`. It is safe to run twice.
- Fresh install: `financialaidsystem-new.sql` already includes everything.

## What changed
- **Consistent UI on every page.** Every worker, resident and admin page now has the same header (title, one-line description, main action on the right), the same tabs, the same field size, and the same button sizes, fonts and colours. Forms end with Cancel then the main button, right-aligned. Red is only used for delete / reject / deactivate.
- **Phone layout.** Tables turn into stacked cards on phones, tabs scroll sideways, forms become one column, and buttons go full width.
- **Notifications.** Bell in the sidebar with an unread count, a Notifications page (All / Unread, mark all as read). Residents are told when an application is approved or rejected, a release is scheduled, verified or recorded, a certificate interview is set or the certificate is released or rejected, and when a complaint or report is reviewed. Workers are told about new applications, certificate requests, KP complaints, community reports, and programs that become low or over budget.
- **Announcements and advisories.** Workers post them (Communication > Announcements). They show on the resident dashboard and, if public, on the sign-in page. Residents can also get a notification.
- **Budget Monitoring.** New page: allocation per program, total released, remaining balance and % used. Balances update automatically after each release. Programs at 20% or less remaining are flagged "Low budget"; the worker dashboard and the release form show the warning.
- **Applications.** The application form no longer asks for education, health and family details (they stay on the profile) and opens inside the resident layout. Workers see uploaded files as captioned image previews (for example "Death certificate").
- **Certificates.** Fixed: online requests with an ID upload failed to save. Residents now type the address shown on their valid ID. The interview step asks only for the interview date; the release date is set when the request is verified and released. Each request opens on its own review page with the ID and landlord letter shown as captioned previews, the profile address next to the ID address, and Schedule Interview / Verify & Release / Reject tabs.
- **Household Registry.** Split into Registered Households (search, Owners / Tenants filter, short table) and Register Household. Owner or Tenant is asked; landlord name and contact appear only for tenants. Each household has its own detail page.
- **Distribution history search.** Search by beneficiary, reference number or details, filter by activity and date range.
- **Beneficiaries.** Search and filters, total received, awaiting release, and a duplicate check (residents approved in more than one program).
- **Reports.** Print Reports now covers all records by default (This month / This year / custom also available), shows current totals at the top that match the dashboards, adds Beneficiary Statistics and Budget Monitoring sections, and says clearly when a section cannot be read because a migration was not imported.
- Fixed: an application failed to save when optional profile fields were empty.

---

# Update: UI/UX polish, report printing, KP Form 7 complaints

## Database (required)
- Existing database: back up, then run `migrations/add_barangay_complaints.sql` once. It adds the `barangay_complaint` table.
- Fresh install: `financialaidsystem-new.sql` already includes the new table.
- Make sure `uploads/complaint_ids/` exists and is writable by Apache (it ships with an `.htaccess` that blocks direct access).

## 1. UI/UX polish (theme unchanged)
- `assets/ui.js` (loaded on every resident, worker and admin page):
  - icons on buttons and sidebar links;
  - colour-coded actions: red for delete / reject / deactivate, green for approve / verify / accept, grey for cancel / clear;
  - confirmation before destructive actions that had none;
  - search results highlight the searched words, and typing in a search box filters the rows instantly with a "x of y shown" count;
  - long tables without a search box get a "Filter this table" box;
  - press "/" to jump to the search box; status messages can be dismissed.
- `theme.css`: new section at the end (icons, colour tones, highlight, sub-page tabs, breadcrumbs, compact tables, detail pages, print rules).
- Crowded pages split into linked sub-pages:
  - Manage Applications: list with status filters (All / Pending / Approved / Rejected), plus "Link to Resident" and "Recent Releases" tabs. Each application opens on its own page (`worker/application_view.php`) with documents, history, status update and release form. The table went from 11 columns to 7.
  - Distributions: Schedules / Release Verification / History tabs instead of one long page.
  - Certificate Requests: Requests (with search and status filters) and Record Walk-in tabs.
  - Manage Residents: the list hides while editing a profile; cleaner 6-column table with compact Edit / History / Deactivate buttons.
  - Worker dashboard: removed the duplicated applicant table; shows recent applications and a "Needs Attention" panel with counts.
  - Admin dashboard: worker table merged into 4 columns with Update / Delete buttons always visible.

## 2. Report printing
- New `worker/print_report.php` (sidebar: Print Reports): Barangay Summary Report for a chosen date range and sections, with letterhead, numbered sections, totals and Prepared by / Noted by signature lines. Fits A4.
- Community Reports "Print dashboard" now opens this report.
- Global print rules hide navigation, buttons and filters and print tables in black and white with borders.

## 3. Complaints (KP Form No. 7)
- Resident: `resident/kp_complaints.php` (sidebar: File a Complaint) – KP Form 7 fields, ID / proof of residency upload, residency certification, and a progress tracker.
- Worker: `worker/kp_complaints.php` (list with To verify / Filed / Closed / Returned tabs and search) and `worker/kp_complaint_view.php` (resident record next to the uploaded ID, 4-item residency checklist, Accept & File or Reject, then Settled / Dismissed / Referred).
- `kp_form7.php`: printable KP Form No. 7 laid out like the paper form (Republic of the Philippines, City of Baguio, Barangay Honeymoon-Holyghost, case no., parties, complaint, relief/s, "Made this" and "Received and filed this" dates, signature lines).
- `complaint_id_file.php`: serves the uploaded ID only to its owner and to workers.
- The previous "Report a Complaint" feature is kept and renamed "Report an Issue" (resident) / "Community Reports" (worker) to keep it separate from formal complaints.
