# CDC upgrades — decisions (branch `cdc-upgrades`)

Decisions made while doing the owner's upgrade list (16-12-2026), where the owner said "you decide" or where the plan left a
choice open. Each entry: what was decided, where it applies, and why. Newest at the bottom.

## Order and scope

**U-D1. TS→JS (Phase 6) landed first.** The 8 verified commits of the local `ts-to-js` branch were cherry-picked onto
`cdc-upgrades` before Phase 1 (owner's choice, 16-12-2026). Why: phases 1–5 then edit only `.js/.jsx`, with no
second conversion and no merge conflicts.

**U-D2. Archive delete scope = one whole placement session (owner's choice).** Only a ZIP made for a placement cycle can
unlock delete, and only after that ZIP was downloaded. Date-range ZIPs are download-only.

## Phase 1 — Security and structure

**U-D3. Super-admin-only routes are guarded by the existing `staff` middleware, not by a new middleware.** The admin
route group already runs `staff` (`EnsureStaffPermission`) with the `App\Support\StaffPermissions::RULES` table. A rule
whose permission is `SUPER`, or a route with no rule at all, is refused with 403 "Only a super admin can do this."
(fails closed). New super rules: `GET login-logs/export`, `* settings/mis-api`. `manage-admins*` and `roles*` already had
them. Removed the 6 manual `is_super_admin` caller checks in `AdminManagementController` (index, store,
resendInvitation, update, destroy) and `AdminLoginLogController::export`. Why: one place decides who may call what,
and a second middleware would only repeat the same rule.

**U-D4. MIS API settings moved to their own route `PATCH /api/admin/settings/mis-api`.** Before, `PATCH /settings`
checked inside the controller whether the body touched `mis.api.*` keys. Now each route writes only its own keys:
`/settings` never writes `mis.api.*`, and `/settings/mis-api` writes only those keys plus the secret, behind the SUPER
rule. Frontend: `components/admin/phase3settings.jsx` (MIS tab) calls the new route. Why: authorization is decided by
the route, not by the request body.

**U-D5. Checks on the *target* user stay in the controllers.** Examples: "only admin users can be edited here" and
"cannot delete a super admin". They are data rules about the record being changed, not about who is calling.

**U-D6. Route guard test.** `tests/Feature/Security/RouteGuardTest.php` fails when any `api/*` route is neither on the
public list nor guarded by `auth:sanctum` + `active` + the role middleware of its prefix (plus `staff` for admin). One
exception: `api/admin/ping`, a session check that returns no data. The existing `AuthorizationMatrixTest` still checks
real behaviour for every route × actor.

**U-D7. Rules moved from the frontend to the backend (upgrade 1.2).** The screens now only display:
- Offer categories per cycle type, what a selection under each category means (admin and student wording), and
  block-scope labels: new `GET /api/meta` (any signed-in role), built from `JobPosting::OFFER_CATEGORIES`, `Offer::LABELS`
  and the new `BlockingPolicy::consequence()` / `BlockingPolicy::SCOPE_LABELS`. Frontend hook `lib/usemeta.js`
  (fetched once per tab). Deleted `lib/offerpolicy.js`. Callers: `components/admin/floatdialog.jsx`,
  `components/admin/posting/overviewtab.jsx`, `app/admin/postings/[id]/results/page.jsx`.
- Student apply panel: the posting card carries `offer_consequence` (`PostingPresenter::card`).
- Company applicant list sorted by CGPA on the server (`GET /company/postings/{id}/applicants?sort=cgpa&dir=…`, same
  `ApplicantOrder` as the downloads). Deleted `lib/applicantorder.js` and its unit test (the backend test
  `CompanyStageExportTest` now covers the list as well).
- Progress grid overall status (`offered / not_selected / on_hold / in_process`) computed in
  `AdminPipelineController::show` (`overall_status` per application); the page's copy and its outside-pool fallback
  are gone.
- Programme catalogue: `GET /api/programme-branches` now also returns `catalogue` (`ProgrammeCatalogue::all()`), and
  `lib/usecatalogue.js` shows only that instead of merging the frontend built-in list.

Kept on the frontend on purpose: input checks in the JNF/INF eligibility grid (`eligibilitygrid.jsx`) and the backlog
label in `formpreview.jsx`. They only help the person typing or format text; the backend validates every field again.
A ppo_offered selection now reads "does not block" (the backend matrix has no block for it; the old frontend copy said
"internships blocked").

## Phase 2 — Central services

**U-D8. The mail service keeps its name `MailDispatchService`.** The brief suggested `MailService`; the project
rules and every caller already name `MailDispatchService`, so a rename would only churn code. It is now the only
sender: `send(to, Mailable, subject, template, context)` with `cc`, `bcc`, `attachments`, `source` in `context`, plus
`sendBulk`. Every direct `Mail::` call (password reset, alumni outreach, company registration and recruiter email
check, JNF/INF requests and submissions, form review) goes through it, and `PortalNotificationService::sendLoggedEmail`
is gone. `MailServiceTest` fails if any file in `app/` other than the service calls `Mail::`.

**U-D9. Account and form mails are sent at once (`immediate`), others are queued.** Password resets, registration
mails and form confirmations are things a person waits for, so they skip the queue and the daily quota reservation,
as they did before. A failed send is still logged as `failed` and `send()` returns false (the recruiter email check
then answers 503 and lets the person try again).

**U-D10. The mail log's "Sent by" (`source`) defaults to the calling method.** Callers that matter pass a readable key
(`auth.password_reset`, `company.jnf.submitted`, …). Anything that does not is logged as `ClassName::method`, so no
email is ever logged without a source. New columns on `email_logs`: `cc`, `bcc` (JSON) and `source` (indexed).

**U-D11. Mail Log and Upload Log screens copy the Login Log screen** (filters in one row, a collapsible filter button
on phones, 50 rows a page). They are super-admin only through `StaffPermissions` SUPER rules (`mail-logs*`,
`uploads*`), so the route middleware blocks everyone else; the screens show the usual "only a super admin" page.

**U-D12. One upload function: `FileUploadService::store($file, $type, $for, $folder, $purpose)`.** Every upload type
is listed once in `config/cdc.php` `uploads.types` with its folder, disk, allowed extensions and size limit. The
file's real content is checked against the extensions (`UploadType`, now also knowing xlsx, xls, csv, doc, docx,
webp). Files are saved as `uuid.ext` (resumes keep their `{slot}_uuid.pdf` name); the person's file name is only kept
as text. `UploadServiceTest` fails if any file in `app/` other than the service calls `storeAs`/`store('…')`. The old
helpers `uploadFormFile`, `uploadPolicyFile` and `uploadResume` were removed.

**U-D13. Every original is kept privately; public files stay public.** Each upload also stores a copy of the original
in `storage/app/private/upload-originals/YYYY/MM` (the `local` disk, never served) and a `file_uploads` row: who,
when, type, what it was for, size, and the record it belongs to. Company logos, company form files and policy
documents keep their working copy on the `public` disk as before, because the portal links to them openly.
Spreadsheet imports (students, academics, results, attendance, CTCs, enrolment, categories, SCPT, company previews)
keep only the original; they are read, never served. A test checks no original reaches the public disk.

**U-D14. Files uploaded before this change are not added to the Upload Log.** Their uploader and purpose were never
recorded, so a back-fill would invent data. The log starts with this release.

**U-D15. Each Upload Log download is written to the Audit Log** (`upload_log.download`), because the originals hold
student data. The download serves the kept original, so it still works after the working copy is replaced or deleted.

## Phase 3 — Shared constants and menus

**U-D16. Where shared values live.** Backend: settings that may differ per deployment go in `config/cdc.php`
(error messages, upload types); fixed lists go in the constants class `App\Support\Cdc`; the timezone stays in the
existing `App\Support\Ist::TZ`; links into the portal are built by `App\Support\FrontendUrl::base()`. Frontend: one
file, `lib/constants.js`. Values the backend owns and the screens only show (offer categories, consequences, block
scopes) come from `GET /api/meta` (Phase 1), not from a copy. `SharedConstantsTest` fails when a copy creeps back in,
and when the frontend upload limits stop matching the server's.

**U-D17. What moved, and where it is used.**

| Value | Home | Used in |
|---|---|---|
| Timezone `Asia/Kolkata` (was written out 24 times) | `Ist::TZ` | AdminAnalytics, AdminAuditLog, AdminCycleTracker, AdminFormReview, AdminLoginLog, AdminMailLog, AdminPosting, AdminStudent, AdminSurvey, AdminUploadLog, Calendar, CalendarEntry and StudentApplication controllers; SendEventAnnouncements and SendPostingFloatedMails jobs; CalendarReminder, Export, JobProfileNotice, JobProfileStudentNotifier, MailQuota, Report and Spoc services; ExportFieldCatalogue |
| Portal address for links in mails (`rtrim(config('app.frontend_url'))`, 20 copies) | `FrontendUrl::base()` | AdminNotice, AdminPostingActivity, AdminStageMessage, AdminSurvey, CompanyAuth, CompanyInf, CompanyJnf and StudentApplication controllers; SendPostingFloatedMails; User; AppServiceProvider; StaffAccess, StakeholderNotifier and StudentAccount services |
| Upload types, extensions and size limits (were `'mimes:…'`, `'max:5120'`, `UPLOAD_RULES`, `Resume::MAX_KB`, `Branding::LOGO_MAX_KB`, `SurveyAnswerService::FILE_*`) | `config/cdc.php` `uploads.types`, read by `FileUploadService::rules()` / `maxKb()` | every upload and import: StudentProfile, StudentResume, AdminNotice, AdminStageMessage, AdminPostingActivity, AdminSettings, CompanyProfile, CompanyAuth, CompanyFileUpload, PolicyDocument, AdminAttendance, AdminOffer, AdminPipeline, AdminPlacementCycle, AdminScpt, AdminStudent, AdminStudentCategory and CompanyPipeline controllers; SurveyAnswerService; FileUploadService |
| Form types `jnf, inf` | `Cdc::FORM_TYPES` | AdminFormBuilder, AdminPosting |
| Placement types `fulltime, internship` | `Cdc::CYCLE_TYPES` | AdminCompanyHistory, AdminPlacementCycle, StudentPosting |
| `open, closed` | `Cdc::OPEN_CLOSED` | AdminPlacementCycle, StudentPosting |
| Account statuses `active, suspended` | `Cdc::ACCOUNT_STATUSES` | AdminPlacementCycle, AdminStudent, StudentDirectoryFilters |
| Review statuses `pending, approved, rejected` and decisions `approved, rejected` | `Cdc::REVIEW_STATUSES`, `Cdc::REVIEW_DECISIONS` | AdminBranchChange, AdminProposal, AdminResume |
| JNF/INF statuses | `Cdc::FORM_STATUSES`, `Cdc::FORM_SETTABLE_STATUSES` | AdminFormReview |
| Policy document types `pdf, link` | `Cdc::POLICY_DOCUMENT_TYPES` | PolicyDocument |
| API address (18 copies, some `localhost`, some `127.0.0.1`) | `API_BASE`, `API_ORIGIN` | `auth.js`; `lib/` adminapi, adminupload, branding, companyapi, companydownload, companyupload, csp, studentapi; mentorshell; setpasswordform; pages alumni, auth/login, auth/forgot-password, auth/reset-password, company/register, admin/policy-documents, admin/placement-cycles/[id]; api/proxy-pdf |
| Timezone `Asia/Kolkata` (4 copies) | `IST` | `lib/format.js` (re-exports it), `lib/greeting.js`, monthcalendar, eventcard, admin/placement-cycles |
| Role names (2 copies) | `ROLE_LABELS` | admin login-logs, uploads, menus pages |
| Upload accept lists and size limits (5 MB, 2 MB, 1 MB in 18 files) | `UPLOADS` (mirrors `uploads.types`) | student profile and resumes; admin settings, policy-documents, scpt, student-categories, placement-cycles/[id]; company profile and register; noticecomposer, stageemaildialog, offerdialogs, attendanceuploaddialog, bulkshortlistdialog, documentstab, spreadsheetimportdialog, proposaluploaddialog, surveyform |

**U-D18. Left where they are on purpose.** Role names in route middleware (`role:admin`) follow Laravel's way and each
route group names its role once. Page sizes (`PER_PAGE` 20/25/50) differ per screen by design and stay on their
controllers. Model lists that already had one home (`Offer::TYPES`, `Survey::TYPES`, `SurveyQuestion::TYPES`,
`CalendarEntry::COLORS`, `JobPosting::OFFER_CATEGORIES`) stay there. The mail sender is already one setting
(`MAIL_FROM_ADDRESS`). Text on the public home page (institute links, brochure) appears on that page only.
`INSTITUTE_URL` and `CDC_EMAIL` are in `lib/constants.js` for new code.

**U-D19. Menus live in the `menu_items` table.** One row per menu item per role: section, label, page, icon key,
staff permission, `locked`, `enabled` and `api`. The table was filled from `config/menus.php` (the menus as they were),
which now only holds the first-install list; the old `lib/nav/*.js` files are gone. `GET /api/menu` returns the
signed-in person's items that are on (and, for staff, that their access allows); every portal draws only that.

**U-D20. Turning an item off closes the page and only the API that page alone uses.** Each item lists the API path
prefixes it owns (`api`). The `menu` middleware on the admin, student and company route groups refuses those with
403 "… has been turned off by the CDC.", and the portal shows a "This page is turned off" screen on that page. An API
that two pages share (students, job profiles, placements, companies, notices, resumes, proposals, the profile, the
calendar feed, notifications) is never listed, so those items only leave the menu and their page screen. This was the
owner's review point: `MenuTest` turns every item off one at a time and checks that its own API is refused, every
other API of that role stays open, and the shared endpoints still answer. It also checks the frontend code: an item's
API may only be called from that page.

**U-D21. Who it applies to.** Only super admins change menus (Settings > Menus, audited as `menu.enable` /
`menu.disable`). Super admins are never blocked, so they can always undo a change. Dashboards (every role), the
mentor Home and the super-admin pages (Mail Log, Upload Log, Menus, Users & Roles) are `locked`: always on.
