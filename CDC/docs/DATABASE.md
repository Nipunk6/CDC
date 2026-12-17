# CDC placement portal: database overview

This document was built from:
- the live schema of the dev database `iitism_placement` (MySQL);
- the 86 migrations in `backend/database/migrations`;
- the 51 models in `backend/app/Models`;
- the 322 API routes, and the frontend files that call them.

It was written on 17 Dec 2026, against `main` at `435a8cf`.

**One database.** The portal uses one MySQL database, called `iitism_placement` locally; the name comes from `DB_DATABASE` in `backend/.env`. It has 63 tables:
- 51 tables are app tables with an Eloquent model;
- 4 are join or token tables without a model;
- 8 are Laravel's own tables (cache, queue, sessions, migrations).

The frontend (Next.js) never touches the database. It calls the Laravel API (`/api/...`), and Laravel reads and writes MySQL. So "which component uses a table" below means:

> frontend screen → API route → controller or service → model → table

> Another database on the dev machine, `cdc_db`, belongs to a separate CDC public-website project (pages, team members, site settings). Nothing in this repo uses it.

---

## 1. The big picture

The core path of a placement season:

```
users ──1:1── student_profiles ──< cycle_enrollments >── placement_cycles
  │                 │                                         │
  │                 ├──< resumes                              ├──< job_postings ──(postable)── jnfs / infs ──> companies
  │                 │                                         │        │                                       │
  │                 └──< applications >───────────────────────┼────────┤                                       │
  │                         │                                 │        ├──< posting_rounds ──< application_round_results
  │                         ├──< application_round_results ───┘        ├──< posting_questions
  │                         └──1 offers ──< placement_blocks           ├──< posting_documents, job_posting_spocs, shortlist_proposals
  │
  └── company users (users.company_id → companies), admins (users.role = admin, staff_role_id → staff_roles)
```

1. **A season** is a `placement_cycle`, for example "2026-27 Full-time". Students are put into it through `cycle_enrollments`.
2. **A company** (`companies`) fills a **JNF** (job notification form, `jnfs`) or an **INF** (internship notification form, `infs`). The CDC reviews it, and every status change is kept in `form_status_histories`.
3. **An accepted form is floated** as a `job_posting`. The posting points back at its form with a *polymorphic* link: `postable_type` holds `App\Models\Jnf` or `App\Models\Inf`, and `postable_id` holds the form's id. The posting also carries its stages (`posting_rounds`), extra questions (`posting_questions`), files (`posting_documents`) and student coordinators (`job_posting_spocs`).
4. **A student applies.** The application is stored in `applications`, with the chosen resume from `resumes` and the answers to the questions.
5. **Each stage result** goes into `application_round_results`. **The final selection** creates an `offer`, and the placement policy can then create a `placement_block` (for example "placed: no more full-time drives").
6. Around this core sit:
   - communication: `notices`, `notifications`, `email_logs`, `events`, `surveys`;
   - access: `users`, `staff_roles`, permissions, `menu_items`;
   - logs: `audit_logs`, `login_logs`, `file_uploads`, `archive_exports`.

**Delete rules.** These are the foreign keys' `ON DELETE` rules:
- **Child rows of a season or a posting are deleted with it** (CASCADE). Deleting a `placement_cycle` removes its postings, applications, results, offers, blocks, enrollments and SPOCs.
- **Links to the acting user are cleared, not deleted** (SET NULL). This covers `decided_by`, `created_by`, `floated_by` and similar. History survives when an admin account is removed.
- **A resume used in an application cannot be deleted** (`applications.resume_id`, RESTRICT).

---

## 2. Every table

Notation used in this section:
- **Links** gives the foreign keys.
- **Backend** names the main controllers and services that read or write the table. Controller names drop the `Controller` suffix.
- **Screens** names the frontend pages under `frontend/app/` that show or change the data.

### 2.1 People and accounts

| Table | What it stores | Links | Backend | Screens |
|---|---|---|---|---|
| `users` | Every login, whatever the role: student, company recruiter, admin/staff, mentor. Holds name, email, bcrypt `password`, `role`, `is_super_admin`, staff role and departments, `company_id` for recruiters, `is_active`, and invite and activation dates. | `company_id → companies`, `staff_role_id → staff_roles` | `AuthController` (login, `/auth/user`), `CompanyAuthController` (recruiter sign-up), `AdminManagement`/`AdminAccess` (admins), `StudentAccountService` (student import and invite), `StaffAccessService` | `auth/login/[type]`, `auth/forgot-password`, `auth/reset-password`, `company/register`, `admin/manage-admins`, `admin/users` |
| `student_profiles` | One row per student: roll no, name, institute and personal email, phone, programme, branch, `graduating_batch`, `current_cgpa`, backlogs, gender, date of birth, 10th/12th marks and boards, category, PwD, home state, semester, course dates, lateral entry, photo, LinkedIn/GitHub. | `user_id → users` (1:1) | `StudentProfile` (`/student/profile`), `AdminStudent` (directory, edit, import), `StudentAcademicSyncService` (academic upload), `EligibilityService` (who may apply), `ExportService` | `student/profile`, `student` (dashboard), `admin/students`, `admin/students/[id]` |
| `student_field_verifications` | Per student and per field (for example CGPA or 12th marks): whether the CDC verified the value the student entered, with a remark. | `student_profile_id`, `reviewed_by → users` | `StudentVerificationService`, `AdminStudentRecord` | `admin/students/[id]` (Verification tab) |
| `student_notes` | Private admin notes on a student. | `student_profile_id`, `author_id → users` | `AdminStudentRecord` | `admin/students/[id]` (Notes) |
| `branch_change_requests` | A student's request to change branch or programme, and the admin's decision. | `student_profile_id`, `decided_by → users` | `StudentBranchChange` (create), `AdminBranchChange` (approve or reject, with a row lock) | `student/profile`, `admin/branch-changes` |
| `student_categories` / `student_category_student` | Admin-made student groups, for example "PwD drive" or "Women in Tech", and which students are in each group. The second table is a pivot (join table). | pivot: `student_category_id`, `student_profile_id`, `assigned_by` | `AdminStudentCategory`, `EligibilityService` (a posting can be limited to categories) | `admin/student-categories`, the student page chips |
| `staff_roles` / `staff_role_permissions` | Staff roles such as "Company Admin", and each role's level per permission (`none`/`read`/`write`). | `staff_role_id → staff_roles` | `StaffAccessService`, `AdminAccess`; middleware `EnsureStaffPermission` reads them on every admin request | `admin/manage-admins` (roles tab) |
| `user_permission_overrides` | Per-user changes on top of the role, for example "this admin may write `job_profiles`". | `user_id`, `set_by → users` | `StaffAccessService`, `AdminAccess` | `admin/manage-admins` (user access panel) |
| `personal_access_tokens` | **Login tokens** from Laravel Sanctum. NextAuth keeps the token in its encrypted cookie and sends it as `Authorization: Bearer` on every API call. `last_used_at` is updated on every request. | `tokenable_id → users` (polymorphic, no FK) | Sanctum guard (`auth:sanctum`), `AuthController` login/logout | every signed-in page |
| `password_reset_tokens` | Hashed reset tokens for "forgot password". | by email | `AuthController` (`Password` broker) | `auth/forgot-password`, `auth/reset-password` |
| `student_invite_tokens` | Hashed invite tokens. A student activates an account by setting a password through the invite link (`config/auth.php:106`, the `students` broker). | by email | `StudentAccountService`, `AdminStudentInvitation`, `SendStudentInvitation` job | `admin/students/invitations`, `auth/reset-password` |
| `recruiter_email_verifications` | Email verification for company self-registration: the hash of the verify token, the hash of the status token, expiry and verified time. | by email | `CompanyAuthController` | `company/register` |
| `login_logs` | Every login attempt: identifier, role, IP and where the IP came from, user agent, success or failure reason. | `user_id → users` | `LoginLogService` (written at login), `AdminLoginLog` (list and export); command `login-logs:purge` runs daily at 02:30 IST | `admin/login-logs` |

### 2.2 Companies and their forms

| Table | What it stores | Links | Backend | Screens |
|---|---|---|---|---|
| `companies` | Company master: name, sector, industry, logo, website, address, HR and contact persons, size, turnover, establishment date, LinkedIn, description. | – | `CompanyProfile` (company edits own), `AdminCompany`, `CompanyAuth` (created at sign-up), `CompanyHistoryService` | `company/profile`, `admin/companies`, `admin/companies/[id]`, `admin/company-history` |
| `company_contact_changes` | History of each change to the HR/contact fields (before and after JSON, and who made it). | `company_id`, `changed_by → users` | `CompanyHistoryService` | `admin/companies/[id]` (history panel) |
| `jnfs` | **Job notification forms.** Searchable columns (job title, location, CTC min/max, vacancies, deadline, status `draft`/`submitted`/`under_review`/`accepted`/`rejected`, admin remarks, edit-access request) plus the **whole form in `form_data` JSON**: salary per programme, eligibility grid, selection process, contacts, declarations. | `company_id`, `placement_cycle_id` | `CompanyJnf`/`CompanyForm` (company draft, submit, edit request), `AdminFormReview` (return, accept, reject, edit), `AdminFormBuilder` | `company/jnf/new`, `company/jnf/[id]`, `company/jnf/[id]/edit`, `company/submissions`, `admin/jnfs`, `admin/jnfs/[id]` |
| `infs` | **Internship notification forms.** Same shape as `jnfs`, with internship title, stipend and duration in weeks. | `company_id`, `placement_cycle_id` | `CompanyInf`/`CompanyForm`, `AdminFormReview` | `company/inf/...`, `admin/infs`, `admin/infs/[id]` |
| `form_status_histories` | Each JNF/INF status change (old, new, remarks, who). `form_type` + `form_id` point at the form (polymorphic). | `changed_by → users` | `CompanyForm`, `AdminFormReview`, `AdminFormBuilder` | timeline on the form pages |
| `policy_documents` | Links to CDC policy PDFs shown to companies on the JNF and/or INF. | – | `PolicyDocument` | `admin/policy-documents`, the company form wizard |

### 2.3 Seasons, drives and the selection pipeline

| Table | What it stores | Links | Backend | Screens |
|---|---|---|---|---|
| `placement_cycles` | A season: name, type (full-time or internship), dates, status (open/closed), draft flag, whether companies may still submit forms and until when, allowed programmes. | `created_by → users` | `AdminPlacementCycle`, `ArchiveService` (purge), `ReportService`, `CycleTrackerService` | `admin/placement-cycles`, `admin/placement-cycles/[id]` |
| `cycle_enrollments` | Which student is in which season, and whether active. **Only enrolled, active students can see or apply to that season's drives.** | `placement_cycle_id`, `student_profile_id`, `enrolled_by` | `AdminPlacementCycle` (enrol in bulk), `EligibilityService`, `BlockingPolicy`, `StudentDirectoryFilters` | `admin/placement-cycles/[id]`, `admin/students` |
| `job_postings` | **A floated drive** (the screens call it a "job profile"). It holds the link to its JNF or INF (`postable_type`/`postable_id`), the season, the application deadline, the visit date, an optional scheduled open time, the status (`open`/`in_process`/`completed`/`cancelled`) and the offer type. A drive whose `scheduled_open_at` lies in the future is hidden from students until then. It also keeps *snapshots* taken when the drive was floated: eligibility, announcement text and HR contact, so later form edits do not change a live drive. | `placement_cycle_id`, `floated_by → users` | `AdminPosting` (float, edit, close, stages), `StudentPosting` (job board), `CompanyPipeline` (company view), `PostingEligibilityService`, `PostingPresenter`; command `placement:open-scheduled` (every minute) releases scheduled drives | `admin/postings`, `admin/postings/[id]`, `student/postings`, `student/postings/[id]`, `company/postings`, `company/postings/[id]` |
| `posting_rounds` | The stages of a drive: name, type (test, interview…), order, date and venue, status, `is_final`. | `job_posting_id` | `AdminPosting` (create, reorder), `PipelineService`, `AttendanceService`, `ReconcileService`, `CalendarController` | `admin/postings/[id]` (pipeline), `admin/postings/[id]/rounds/[roundId]`, the student calendar |
| `posting_questions` | Extra questions on the apply form (text, single choice, multiple choice; required or not). | `job_posting_id` | `AdminPosting`, `StudentApplication` (checks the answers) | the float dialog, `student/postings/[id]` (apply panel) |
| `posting_documents` | Files attached to a drive, such as a JD PDF or a test schedule. | `job_posting_id`, `uploaded_by` | `AdminPostingActivity` | `admin/postings/[id]` (documents tab) |
| `job_posting_spocs` | Which student coordinators (SPOCs) handle a drive. | `job_posting_id`, `scpt_member_id`, `assigned_by` | `AdminScpt`, `SpocService`, `StudentSpoc` | `admin/postings/[id]` (SPOC tab), `student/spoc` |
| `scpt_members` | The student placement team pool for each season. A SPOC must come from this pool. | `placement_cycle_id`, `student_profile_id`, `added_by` | `AdminScpt`, `SpocService` | `admin/scpt` |
| `applications` | A student's application to a drive: chosen resume, status (`applied` or `withdrawn`; how far the student got is in `application_round_results`), answers JSON, flags, applied and withdrawn times. **Unique per (posting, student).** | `job_posting_id`, `student_profile_id`, `resume_id` (RESTRICT) | `StudentApplication` (apply, withdraw, list), `AdminPipeline`, `CompanyPipeline`, `PipelineService`, `ExportService` | `student/postings/[id]`, `student/applications`, `admin/postings/[id]`, `company/postings/[id]` |
| `application_round_results` | One row per application per stage (unique), with attendance (`yes`/`no`), result (`pending`/`selected`/`rejected`/`waitlisted`), whether published, what was published, when, by whom, remark. Students see only *published* results. | `application_id`, `posting_round_id`, `decided_by` | `PipelineService` (save, publish), `AdminResult`, `AttendanceService`, `ReconcileService`, `CompanyPipeline` | `admin/postings/[id]/results`, `admin/postings/[id]/rounds/[roundId]`, `company/postings/[id]`, `student/applications` |
| `shortlist_proposals` | A company's proposed shortlist or result sheet for a stage (uploaded roll list + parsed payload). The admin approves or rejects it. | `job_posting_id`, `posting_round_id`, `proposed_by`, `decided_by` | `CompanyPipeline` + `CompanyProposalUploadService` (upload), `AdminProposal` (decide, with a row lock) | `company/postings/[id]`, `admin/proposals` |
| `offers` | Final offers: student, company, drive, season, offer type, CTC per year or monthly stipend, currency, who announced it and when. | `application_id`, `student_profile_id`, `company_id`, `job_posting_id`, `placement_cycle_id` | `AdminResult` (final publish creates offers), `AdminOffer`/`OfferEditService` (edit, CTC upload), `ReportService`, `CycleTrackerService` | `admin/postings/[id]/results`, `admin/students/[id]`, `admin/reports`, `student` (offer card) |
| `placement_blocks` | Rules that stop a student applying: scope (`all` or `internships_only`), reason (`offer`, `debarred` or `manual`), the offer that caused it, active flag, and who blocked or unblocked. | `student_profile_id`, `placement_cycle_id`, `offer_id`, `blocked_by`, `unblocked_by` | `BlockingPolicy` (applies the one-offer policy), `AdminBlock`, `AdminResult`, `EligibilityService` (excludes blocked students) | `admin/students/[id]` (blocks panel) |
| `resumes` | Up to N resume slots per student: label, file path, status (`pending`/`approved`/`rejected`), admin remark, `archived_at` for replaced files. | `student_profile_id`, `reviewed_by` | `StudentResume` (upload, with a lock on the student row), `AdminResume` (approve or reject), `StudentApplication` | `student/resumes`, `admin/resumes`, `admin/students/[id]` |
| `export_templates` | Saved Excel column sets for exports. | `created_by` | `AdminExportTemplate`, `TemplateExports` | `admin/excel-templates` |
| `programme_branches` | The programme → branch catalogue (B.Tech CSE, M.Tech …), including custom ones added by admins. | `created_by` | `AdminProgrammeBranch`, `EligibilityCatalogue` (`/programme-branches`), `ProgrammeCatalogue` | `admin/programme-branches`, the eligibility grids in the forms |

### 2.4 Communication

| Table | What it stores | Links | Backend | Screens |
|---|---|---|---|---|
| `notices` | Notice-board posts: title, rich-text body, optional attachment, linked drive, source, published and emailed times. | `job_posting_id`, `created_by` | `AdminNotice`, `JobProfileNoticeService` (auto notice when a drive is floated), `StudentNotice` | `admin/notices`, `student/notices` |
| `notice_audiences` | Who a notice is for: everyone, a season, branches, batches, categories… (`audience_type` + `audience_filter` JSON). | `notice_id` | `AdminNotice`, `AudienceService` (turns audiences into a student query) | the notice composer |
| `notice_reads` | Which student has read which notice. | `notice_id`, `student_profile_id` | `StudentNotice` | `student/notices` (unread dots) |
| `notifications` | In-app notifications (the bell). One row per user per event: title, message, type, category, linked drive, link, `read_at`. | `user_id`, `job_posting_id` | `PortalNotificationService`, `JobProfileStudentNotifier` (writes), `NotificationController` (`/auth/notifications`: latest 100 + unread count) | the bell badge in every shell, `student/notifications`, `company/notifications`, `admin/notifications` |
| `email_logs` | **The Mail Log**: one row per recipient per mail, with To/Cc/Bcc, subject, template, kind, `source` (what sent it), status (`queued`/`sent`/`failed`), error and times. | `user_id`, `job_posting_id` | `MailDispatchService` (the only sender), `BroadcastService`, `AdminMailLog`, `AdminPostingActivity` (communications tab) | `admin/mail-logs`, `admin/postings/[id]` (communication tab) |
| `mail_daily_usage` | Recipients sent per day, so the daily mail cap (`mail_daily_recipient_cap`) is respected. Mail over the cap is scheduled for the next day. | – | `MailQuotaService` | shown in settings and the mail log |
| `events` (model `CampusEvent`) | Campus events: pre-placement talks, workshops… with type, company, time, venue or link, audience and published time. | `company_id`, `created_by` | `AdminEvent`, `EventFeed`, `SendEventAnnouncements` job, `CalendarController` | `admin/events`, `student/events`, the calendars |
| `calendar_entries` | A user's own calendar items (title, time, note, colour, reminder, done). | `user_id` | `CalendarEntry`, `CalendarReminderService` (command `calendar:send-reminders`, every minute) | `student/calendar`, `admin/calendar` (month calendar) |
| `calendar_overrides` | A user's changes to system calendar items, such as hiding a deadline, marking it done, or setting a reminder (`item_key` names the item). | `user_id` | `CalendarOverride`, `CalendarReminderService` | same calendars |
| `surveys` / `survey_questions` / `survey_audiences` / `survey_responses` | Surveys and feedback forms: definition, questions, who may answer, and each student's answers (JSON; `single_key` enforces one answer each when needed). | `survey_id`, `student_profile_id`, `job_posting_id` | `AdminSurvey`, `StudentSurvey`, `SurveyAnswerService` | `admin/surveys`, `admin/surveys/[id]`, `admin/surveys/[id]/report`, `student/surveys`, `student/surveys/[id]` |
| `alumni_outreach_submissions` | Public alumni form: contact details, organisation, and whether willing to mentor or refer. | – | `AlumniOutreach` | `alumni` (public), `admin/alumni-outreach` |

### 2.5 Settings, menus, logs and archive

| Table | What it stores | Links | Backend | Screens |
|---|---|---|---|---|
| `portal_settings` | Key/value settings: mail cap, login-log retention, branding, MIS API, feature switches… | – | `SettingsService` (cached), `AdminSettings`, `BrandingController` | `admin/settings` |
| `menu_items` | Every sidebar item per role (label, link, icon, needed permission, the API prefixes it owns, order, `enabled`). Turning one off hides it and blocks its API (middleware `menu`). | – | `MenuService`, `MenuController` (`/api/menu`), middleware `EnsureMenuEnabled` | every portal sidebar, `admin/menus` |
| `audit_logs` | Every important admin action: who (also name and email copied in), action, subject, before and after JSON, IP. | `user_id → users` | `AuditService` (written from ~all admin actions), `AdminAuditLog`, `AdminPostingActivity` | `admin/audit-logs`, `admin/postings/[id]` (activity tab) |
| `file_uploads` | **The Upload Log**: every uploaded file or imported sheet (type, purpose, original name, MIME type, size, where the original and the stored copy are, which record it belongs to). | `user_id`, `uploadable` (polymorphic) | `FileUploadService` (the only way to save an upload), `AdminUploadLog` | `admin/uploads` |
| `archive_exports` | Archive ZIPs built by a super admin: scope (season and/or dates), file, size, SHA-256, contents, when downloaded, when the season was purged, and the DB backup taken before purge. | `user_id`, `placement_cycle_id` | `AdminArchive`, `ArchiveService` | `admin/archive` |

### 2.6 Laravel's own tables

| Table | What it stores | Used by |
|---|---|---|
| `cache` / `cache_locks` | The cache store (`CACHE_STORE=database`), including **rate-limit counters** for every API request, plus cached settings and menus. | `throttle` middleware, `SettingsService`, `MenuService` |
| `jobs` / `job_batches` / `failed_jobs` | The queue (`QUEUE_CONNECTION=database`): pending jobs (mail batches, float mails, event announcements), batches, and jobs that failed. | `php artisan queue:work`, `MailDispatchService`, `SendPostingFloatedMails`, `SendRoundResultMails`, `SendEventAnnouncements`, `SendStudentInvitation` |
| `sessions` | Web sessions (`SESSION_DRIVER=database`). The API itself uses bearer tokens; sessions only matter for the few web routes. | Laravel session middleware |
| `migrations` | Which migrations have run. | `php artisan migrate` |

---

## 3. How the code talks to the database

Almost every query goes through **Eloquent**, Laravel's ORM. Code such as `Application::where('job_posting_id', $id)->get()` is turned into prepared SQL with `?` placeholders, so user input is never pasted into SQL. That is the main defence against SQL injection, and it is used everywhere.

There are hundreds of these ordinary reads and writes, one or more per API route. Section 2 lists which code touches which table. The rest of this section lists the queries that are **not** plain Eloquent, or that matter most for correctness and speed, with the reason for each.

### 3.1 Raw SQL fragments: every one in `app/`

| Where | SQL | Why |
|---|---|---|
| `Support/Like.php:37` | `` `column` like ? escape ? `` | Every search box (students, companies, logs) goes through `Like::any()`. It escapes `%` and `_` in the user's text so they are matched literally, and binds the value. |
| `Services/PipelineService.php:84-85` | `whereIn(LOWER(TRIM(institute_email)), …)` / `LOWER(TRIM(personal_email))` | When a result sheet lists students by email instead of roll no, it matches emails without caring about case or stray spaces. |
| `Services/EligibilityService.php:205-219` | `WHERE NOT EXISTS (SELECT 1 FROM placement_blocks WHERE student_profile_id = student_profiles.id AND placement_cycle_id = ? AND active = 1 AND (scope = 'all' OR reason = 'debarred' [OR scope = 'internships_only']))` | Removes blocked (already placed or debarred) students from a drive's eligible list in one query, instead of checking each student in PHP. |
| `Services/EligibilityService.php:242`, `Services/AudienceService.php:44,179,186`, `Models/CampusEvent.php:74` | `whereRaw('1 = 0')` | Returns "nobody" on purpose when a drive or audience has no valid rule. The query stays a query (it can still be counted or paged) but matches no rows. |
| `Services/AudienceService.php:87` | `whereRaw($sql, $bindings)` on the audience filter | Builds the "these branches" part of a notice or survey audience. The SQL text is built in code; the values are bound. |
| `Http/Controllers/AdminNoticeController.php:51` | `ORDER BY published_at IS NULL DESC` | Shows drafts (not yet published) at the top of the admin notice list. |
| `Http/Controllers/AdminDashboardController.php:30,34` | `SELECT status, COUNT(*) AS aggregate … GROUP BY status` | JNF and INF counts per status for the admin dashboard tiles, in one query each. |
| `Http/Controllers/AdminResumeController.php:68` | `SELECT status, COUNT(*) … GROUP BY status` | Resume counts per status (pending, approved, rejected) for the review queue tabs. |
| `Http/Controllers/CompanyPipelineController.php:413` | `SELECT attendance, count(*) AS total … GROUP BY attendance` | Attendance totals per stage for the company's drive view. |
| `Services/CompanyHistoryService.php:112` | `SELECT company_id, count(*) … FROM offers GROUP BY company_id` | Offers per company for the company-history page. |
| `Services/ReportService.php:168` | `SELECT job_posting_id, count(*) … FROM offers WHERE placement_cycle_id = ? GROUP BY job_posting_id` | Offers per drive in the season report. |
| `Services/ExportService.php:258` | `SELECT student_profile_id, count(*) … GROUP BY student_profile_id` | Number of applications or offers per student in Excel exports. |
| `Http/Controllers/AdminSurveyController.php:428` | `WHERE NOT EXISTS (SELECT 1 FROM survey_responses …)` | Finds students who have **not** answered a survey, for reminders. |
| `Http/Controllers/AdminPlacementCycleController.php:516` | `DB::table($table)->where('placement_cycle_id', ?)->count()` | Counts the rows a season owns in each table before it may be deleted or archived. The table name comes from a fixed list in code. |
| `Services/MailQuotaService.php:46,63,70,76,83` | `INSERT IGNORE INTO mail_daily_usage …`; `SELECT recipients … FOR UPDATE`; `UPDATE … SET recipients = recipients + ?`; `SUM(recipients) WHERE usage_date > ?` | Counts recipients per day against the daily mail cap. The row lock stops two senders from both using the last free slots. Mail over the cap gets the next day's date. |
| `Services/EligibilityService.php:300` | `DB::table('placement_blocks')…` | Reads one student's active blocks once and keeps them in memory for the request. |
| `Services/StudentVerificationService.php:173` | `DB::table('resumes')->whereIn('student_profile_id', …)->whereIn('status', ['pending','rejected'])` | Flags students who still have resumes waiting for review in the verification view. |

### 3.2 Transactions and row locks: where they are and why

A **transaction** (`DB::transaction`) makes a group of writes all-or-nothing. A **row lock** (`lockForUpdate()`, which becomes `SELECT … FOR UPDATE`) makes a second request touching the same row wait. It is used where two people could change the same thing at the same moment.

| Where | What it protects |
|---|---|
| `StudentApplicationController.php:93-124` | **Apply.** Locks the student's existing application for that drive (if any), then inserts. Together with the unique key on (posting, student), a student can never apply twice. *Known issue:* when no application exists yet, two at once can deadlock and one gets a 500. Fix: retry the transaction or catch the deadlock. |
| `StudentResumeController.php:57-58` | Resume upload. Locks the student row so two uploads cannot both take the last free slot. |
| `StudentBranchChangeController.php:45-46` | A student cannot open two branch-change requests at once. |
| `StudentSurveyController.php:87-88` | A survey that allows one answer per student gets only one. |
| `AdminBranchChangeController.php:71-72`, `AdminResumeController.php:113-114`, `AdminProposalController.php:112-113` | Two admins cannot decide the same request, resume or company proposal at the same time. The second one sees it is already decided. |
| `AdminResultController.php:210-217` | **Final result publish.** Locks all selected students, then creates offers and placement blocks and publishes results in one go, so a half-published result can never exist. |
| `PipelineService.php:151-158, 307-330, 389-390` | Saving stage results, publishing a stage (with "reject everyone not shortlisted"), and undoing one result. Each result row is locked while it is changed. |
| `AttendanceService.php:116-129`, `ReconcileService.php:89-101` | Attendance upload and reconcile write many result rows; they are all saved or none. |
| `PostingEligibilityService.php:189-203` | Changing a live drive's eligibility. Locks the drive and its form so the snapshot and the form never disagree. |
| `OfferEditService.php:72-73, 122-123` | Editing or withdrawing an offer, together with its placement block. |
| `MailQuotaService.php:39-83` | The daily mail counter (above). |
| `AdminPostingController.php:206, 313, 646, 679, 719, 753` | Float a drive (posting + stages + questions + notice), edit it, add, change, delete or reorder stages. |
| `AdminNoticeController.php:72, 89`, `AdminSurveyController.php:151, 245` | A notice or survey and its audiences are saved together. |
| `AdminFormReviewController.php:1191` | An admin edit of an accepted form and its live drive are saved together. |
| `CompanyAuthController.php:107` | Recruiter sign-up creates the company and the user together. |
| `StudentAccountService.php:588` | Creating a student account and its profile together. |
| `StaffAccessService.php:174, 191, 207, 241` | Role permission changes, assigning a role, per-user overrides, and transferring a role between admins. |
| `ArchiveService.php:171` | **Season purge.** Runs only after a fresh `mysqldump` backup. Deletes the season (the cascades remove its drives, applications, results, offers and blocks) and its stored files in one transaction. |
| `AdminScptController.php:173, 263`, `AdminStudentController.php:280`, `AdminBlockController.php:103`, `JobProfileNoticeService.php:68` | Removing a SPOC (and their assignments), assigning SPOCs, a student edit with its side tables, clearing blocks, and the automatic drive notice. |

### 3.3 The busiest read queries

These run most often when students are active, which is when the load peaks.

| Endpoint | Code | What it queries |
|---|---|---|
| `GET /api/student/postings` (job board) | `StudentPostingController.php:35-90`, `PostingPresenter`, `EligibilityService` | The student's applications (with offers), then every non-cancelled drive in the student's seasons, with the form's company (name, logo, sector) and the season. For each drive it then checks eligibility, whether stages exist, and category rules. Paging happens in PHP. |
| `GET /api/student/postings/{id}` | same | One drive with its form, stages, questions, documents and SPOCs; the student's application and published results; and the eligibility check. |
| `GET /api/auth/notifications` (bell badge) | `NotificationController.php:15-27` | `SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100` and `SELECT COUNT(*) … WHERE user_id = ? AND read_at IS NULL`. The frontend calls it on every page change. |
| `GET /api/student/notices` | `StudentNoticeController`, `AudienceService` | Published notices whose audience matches the student, plus the student's `notice_reads`. |
| `GET /api/student/dashboard` | `StudentDashboardController.php` | Open drives with eligibility, the next stages and events, offers and nudges. |
| `POST /api/student/postings/{id}/apply` | `StudentApplicationController.php` | Eligibility check, blocks, resume status and answers; then the locked insert (3.2); then the mail-quota reservation for the receipt. |
| `POST /api/auth/login` | `AuthController`, `LoginLogService` | `users` by email, or `student_profiles` by roll no; bcrypt check; insert into `personal_access_tokens` and `login_logs`. |
| `GET /api/menu` | `MenuController`, `MenuService` | The role's enabled `menu_items` (cached), filtered by staff permission. |

**On every signed-in API request**, before the controller runs, Laravel also does this:
1. Sanctum reads the token row: `SELECT … FROM personal_access_tokens WHERE id = ?`.
2. Sanctum reads the user it belongs to.
3. Sanctum writes `UPDATE personal_access_tokens SET last_used_at = ?`.
4. The rate limiter reads and increments the counter in `cache` (`throttle:api`, `SELECT … FOR UPDATE` + `UPDATE`).
5. For admins, the staff middleware reads `staff_role_permissions` and `user_permission_overrides`, and the menu middleware reads `menu_items` (cached).

### 3.4 Scheduled commands (cron, `routes/console.php`)

| Command | When | SQL work |
|---|---|---|
| `placement:open-scheduled` | every minute | Finds open drives whose `scheduled_open_at <= now()`. It clears that field with a guarded `UPDATE … WHERE scheduled_open_at IS NOT NULL`, so two runs cannot release the same drive twice. The drive becomes visible, `audit_logs` gets a row, and the float mails are queued. |
| `calendar:send-reminders` | every minute | Finds `calendar_entries` and `calendar_overrides` whose reminder time has passed and `reminded_at IS NULL`, sends the reminder, and sets `reminded_at`. |
| `login-logs:purge` | daily at 02:30 IST | Deletes `login_logs` older than the retention setting. |
| `placement:extend-offer-blocks` | run by hand | Re-applies the blocking policy to existing offers (creates missing `placement_blocks`). |

These need `php artisan schedule:run` in cron every minute, and the mail jobs need `php artisan queue:work` running.

---

## 4. Indexes worth knowing

Besides the primary keys and the 89 foreign keys:
- **Unique keys that protect data:**
  - `applications(job_posting_id, student_profile_id)`: one application per drive;
  - `offers.application_id`: one offer per application;
  - `application_round_results(application_id, posting_round_id)`: one result per stage;
  - `job_postings(postable_type, postable_id)`: one drive per JNF/INF;
  - `cycle_enrollments(placement_cycle_id, student_profile_id)`;
  - `resumes(student_profile_id, slot)`;
  - `scpt_members(placement_cycle_id, student_profile_id)` and `job_posting_spocs(job_posting_id, scpt_member_id)`;
  - `notice_reads(notice_id, student_profile_id)`;
  - `survey_responses.single_key`: one answer when the survey allows only one;
  - `student_profiles.roll_no`, `.institute_email` and `.user_id`;
  - `users.email`;
  - `companies.hr_email`;
  - `menu_items(role, key)`;
  - `portal_settings.key`;
  - `mail_daily_usage.usage_date`;
  - `personal_access_tokens.token`.
- **Speed indexes added in `2026_12_16_000061_add_phase5_indexes.php`:**
  - `applications(job_posting_id, status)`;
  - `job_postings.visit_date` and `floated_at`;
  - `audit_logs.action`;
  - `email_logs.status`;
  - `audience_type` on the notice and survey audience tables;
  - `companies.name`.
- **A missing index on a hot query:** `notifications` has `(user_id, read_at)`, which serves the unread count, but no `(user_id, created_at)`. So the bell's "latest 100" query sorts all of the user's rows on every call.
