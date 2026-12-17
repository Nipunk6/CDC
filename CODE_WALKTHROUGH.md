# CODE_WALKTHROUGH — CDC placement portal, IIT (ISM) Dhanbad

A reading guide to every code file, in the order that makes the request path clear. Read-only map: nothing here changes code.
Snapshot: `main` at `b2810b6` (17-12-2026).

**Marks.** ★ means a core file: read these first if you are short on time. ⚠ means it looks unused or duplicate; that is only a note, and nothing was fixed. Every ⚠ was checked with grep.

## 1. Architecture in 10 lines

1. Two apps in `CDC/`: `backend/` is a Laravel 12 JSON API, `frontend/` is a Next 16 App Router site. Both are plain JS/PHP; there is no TypeScript.
2. Four roles: **student**, **company** (recruiter), **admin** (CDC staff, with super admins and per-staff permissions), and **mentor** (placeholder).
3. Login: NextAuth (`frontend/auth.js`) posts to `POST /api/auth/login` and receives a Sanctum token. The token lives inside the NextAuth JWT cookie.
4. The browser calls Laravel directly with `Authorization: Bearer <token>`, through `lib/adminapi.js`, `studentapi.js` or `companyapi.js`. There is no BFF layer, except `api/proxy-pdf`.
5. `frontend/proxy.js` guards pages by role. Laravel guards every API route with the middleware `auth:sanctum → active → role:x → staff (admin only) → menu`.
6. Business rules live in services: `EligibilityService` (who may apply), `PipelineService` (stage results), `BlockingPolicy` (offers and blocks), `MailDispatchService` (every email) and `AuditService` (every admin write).
7. The main data path is: company JNF/INF (`jnfs`/`infs.form_data` JSON) → admin accepts → admin **floats** it into a `job_posting` (with `posting_rounds`) → students apply (`applications`) → round results (`application_round_results`, visible only once `published_at` is set) → `offers` + `placement_blocks`.
8. Mail and bell notices go through queued jobs (`app/Jobs`). Mail is logged in `email_logs`, under a daily cap. Dev uses `MAIL_MAILER=log`, so no real mail is sent.
9. Menus come from the `menu_items` table (seeded from `config/menus.php`). Turning an item off hides the page and also blocks its API.
10. Storage is MySQL in dev and prod; tests use sqlite `:memory:`. Uploads go through `FileUploadService`, into the private and public disks, with a `file_uploads` row each.

## 2. Request path

```
Browser ──> Next page (app/<role>/…/page.jsx, "use client")
              │  proxy.js: no session → /auth/login/* ; wrong role → /forbidden
              │  app/<role>/layout.jsx → <Role>Shell → GET /api/menu (lib/usemenu.js)
              ▼
            lib/<role>api.js  ── fetch(API_BASE + path, Bearer session.accessToken)
              ▼
Laravel     public/index.php → bootstrap/app.php
              │  global: TrustSignedClientIp, SecurityHeaders, throttle
              │  route group: auth:sanctum → active → role:x → staff → menu
              ▼
            Controller → Service (Eligibility / Pipeline / Blocking / MailDispatch / Audit)
              ▼
            Eloquent Model → MySQL          (mail/notices: Job → MailDispatchService → email_logs)
              ▼
JSON {…} or {message} (errors rendered in bootstrap/app.php)
              ▼
lib/<role>api.js: 401/419 → sign out / session-expired event ; ok → setState → re-render
```

## 3. Read-first path (only the ★ files, in order)

1. `frontend/auth.js`, `frontend/proxy.js`, `frontend/lib/adminapi.js` (and `studentapi.js`)
2. `backend/bootstrap/app.php`, `backend/routes/api.php`, the 4 ★ middleware, `app/Support/StaffPermissions.php`
3. Migrations `2026_09_21_162407` and `2026_09_27_000007 … 000016`; then the models `User`, `StudentProfile`, `PlacementCycle`, `JobPosting`, `Application` and `ApplicationRoundResult`
4. `EligibilityService`, `PipelineService`, `BlockingPolicy`, `MailDispatchService`, `AuditService`, `PostingPresenter`
5. `AuthController`, `AdminPostingController`, `StudentPostingController`, `StudentApplicationController`, `AdminPipelineController`, `AdminResultController`
6. Frontend: `floatdialog.jsx`, `student/postings/[id]/page.jsx` + `applypanel.jsx`, `admin/postings/[id]/rounds/[roundId]/page.jsx`, `admin/postings/[id]/results/page.jsx`
7. Then the 4 traced flows in §5.

## 4. Files, in reading order

### 4.1 Repo root and tooling

There is no README in the repo. `PROJECT_CONTEXT.md` lives in `docs/archive/` and describes the app as it was on 2026-09-27, before Phase 2; it is history now. The live decision log is `CDC/DECISIONS.md`. No Docker files exist.

| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 1 | ★ .github/workflows/ci.yml | CI with 3 jobs: backend tests on MySQL + composer audit; frontend lint, unit, build + npm audit; secret scan on added lines | Gate on every push/PR | backend/phpunit.xml, frontend/package.json |
| 2 | .gitignore · CDC/.gitignore | Ignores env files, vendor, node_modules, uploads, videos | Keeps secrets and media out of git | git |
| 3 | .claude/launch.json | Dev server configs: frontend on :3000, backend on :8000 with `MAIL_MAILER=log` | Local preview | npm, artisan serve |
| 4 | CDC/package.json | Monorepo scripts (`frontend:dev`, `backend:test`…) | Run either app from `CDC/` | frontend/, backend/ |
| 5 | env-templates/backend.env · frontend.env.local | Env templates per app | Setup reference | backend/.env.example |
| 6 | CDC/DECISIONS.md | Decisions U-D1 … U-D30 (upgrades, menus, archive, indexes, removals) | Why the code is the way it is | whole app |
| 7 | CDC/PHASE2_*.md · PHASE3_*.md · QA_REPORT.md · SECURITY_REPORT.md · SUPERSET_PARITY_PROGRESS.md · CLEANUP_REPORT.md | Phase logs and reports | History of the build | — |
| 8 | CDC/docs/DATABASE.md | Every table, link, screen and raw SQL | DB map | migrations, models |
| 9 | CDC/docs/ui/DESIGN_BRIEF.md | UI design brief | Look and feel decisions | frontend/lib/theme.js |
| 10 | CDC/qa/api.sh · phase1_regression.sh · seed_scale.php · tools/ui_screenshots.cjs | QA helpers: curl wrapper, regression script, scale fixture, screenshot crawler | Manual QA runs | backend API |
| 11 | CDC/qa/*.md · parity_verify/*.md · evidence/* | QA reports and saved evidence | Proof of past QA | tests/Feature/QA |
| 12 | CDC/security/route_inventory.php · secret_scan.py · poc/* · evidence/* · *.md | Security review scripts, proofs of concept, results | Past security audit | backend routes |
| 13 | ⚠ CDC/ml/models/manifests/… (2 files) | Ollama model manifest for qwen2.5 | ⚠ not used by any code | none |
| 14 | docs/archive/* | Old specs, context docs, Superset video notes, policy PDF | History only | — |

### 4.2 Backend (Laravel) — entry, config, routes, middleware, database, models, support

### backend/public
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 15 | ★ public/index.php | Front controller: autoload, boot app, handle request | Single HTTP entry point for every API call | vendor/autoload.php, bootstrap/app.php |
| 16 | public/.htaccess | Apache rewrite to index.php; forwards Authorization header | Bearer token reaches Laravel under Apache | index.php |
| 17 | public/robots.txt | Allows all crawlers | Laravel default | none |
| 18 | ⚠ public/favicon.ico | Empty file (0 bytes) | ⚠ Laravel stub; API has no UI | none |


### backend (root files)
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 19 | ★ composer.json | PHP deps: Laravel 12, Sanctum 4, PhpSpreadsheet; setup/dev/test scripts | Defines the backend stack; `composer dev` = serve + queue | vendor/, artisan, phpunit.xml |
| 20 | artisan | Laravel CLI entry point | migrate, serve, queue, schedule, custom commands | bootstrap/app.php, routes/console.php |
| 21 | phpunit.xml | Test config: sqlite `:memory:`, sync queue, array mail/cache | Fast tests, no MySQL, no real mail | tests/Feature/* |
| 22 | .env.example | Env template: DB, `MAIL_MAILER=log`, FRONTEND_URL, INTERNAL_PROXY_SECRET, ADMIN_* | Copied to `.env` on setup; no secrets | config/*, AdminUserSeeder, FixF001EnvExampleTest |
| 23 | .editorconfig / .gitattributes / .gitignore | Whitespace rules; LF endings; ignore .env, vendor, caches | Clean diffs; keep secrets out of git | none |
| 24 | CLAUDE.md | Rules: MySQL only, audit admin actions, reuse core services | Points to phase docs, DECISIONS.md | /CDC/DECISIONS.md, PHASE3_*.md |

### backend/bootstrap
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 25 | ★ bootstrap/app.php | Wires routes, global middleware, aliases `role`/`staff`/`active`/`menu`, JSON error rendering | Every request passes here; errors become `{message}` JSON | routes/*, app/Http/Middleware/*, config/cdc.php |
| 26 | bootstrap/providers.php | Registers AppServiceProvider | Laravel 12 provider list | app/Providers/AppServiceProvider.php |
| 27 | bootstrap/cache/.gitignore | Keeps cache dir, ignores contents | Laravel writes compiled config here | none |

### backend/config
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 28 | config/app.php | App name/env/debug, `frontend_url`, `trusted_hosts`, timezone UTC | Frontend links and Host check | bootstrap/app.php, FrontendUrl, Ist |
| 29 | config/auth.php | Guards; `users` + `invites` (7-day) password brokers | Reset links and student invite tokens | AuthController, StudentAccountService |
| 30 | config/cache.php | Cache stores, default `database` | Rate limits and MailCooldown use cache | MailCooldown, AppServiceProvider |
| 31 | ★ config/cdc.php | Portal values: error messages, upload types/limits, archive dirs | One place for shared portal constants | bootstrap/app.php, FileUploadService, ArchiveService, UploadType |
| 32 | config/cors.php | CORS for `api/*` from frontend origins; exposes Content-Disposition | Next.js can call API and read file names | FRONTEND_URL(S) env |
| 33 | config/database.php | DB connections (MySQL via .env), redis | DB setup | .env, migrations |
| 34 | config/filesystems.php | `local` (private) and `public` disks | Resumes/photos private, logos public | FileUploadService |
| 35 | config/logging.php | Log channels | Laravel logging | storage/logs |
| 36 | config/mail.php | Mailers (default `log`), from address, `bulk_batch_size` | No real mail in dev; bulk batch size | MailDispatchService, Jobs |
| 37 | ★ config/menus.php | Default menu items per role with their API prefixes | Seeds `menu_items`; turning a menu off blocks its API | menu_items migration, MenuService, EnsureMenuEnabled |
| 38 | config/programmes.php | Built-in programme → branches list | Server-side branch validation | ProgrammeCatalogue |
| 39 | config/queue.php | Queue connections, default `database` | Mail jobs run on a worker | app/Jobs/*, jobs table |
| 40 | config/sanctum.php | Sanctum guard; token expiry 7 days | API bearer-token auth | User (HasApiTokens) |
| 41 | config/services.php | `internal_proxy` secret, recruiter email DNS check | Signed client IP; recruiter email check | TrustSignedClientIp, CompanyAuthController |
| 42 | config/session.php | Session driver `database` | Laravel web session (API uses tokens) | sessions table |
| 43 | config/students.php | Institute email domains, demo domains, import max rows | Validates student emails and imports | StudentAccountService |

### backend/routes
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 44 | ★ routes/api.php | All 321 API routes in groups (below) | Single map from URL to controller | all controllers, middleware aliases |
| 45 | └ public, `throttle:signed-files` | `/branding`, `/branding/logo` | Logo/name before sign-in | BrandingController |
| 46 | └ `/auth/login`, `throttle:login-ip` | Login with own 600/min IP bucket | Campus NAT shares IPs | AuthController |
| 47 | └ `throttle:api` + prefix `auth` | Forgot/reset password, company register, recruiter email verify; then `auth:sanctum`+`active`: logout, user, notifications | Auth flows + bell | AuthController, CompanyAuthController, NotificationController |
| 48 | └ public `/alumni-outreach` | Alumni form submit | Public form | AlumniOutreachController |
| 49 | └ `auth:sanctum`+`active`, any role | `calendar/entries`, `calendar/overrides`, `/programme-branches`, `/meta`, `/menu` | Shared calendar, catalogue, menu | CalendarEntry/CalendarOverride/EligibilityCatalogue/Menu controllers |
| 50 | └ ⚠ `/admin/ping`, `/company/ping` | Return "access granted" JSON | ⚠ no frontend refs; only RouteGuardTest/ApiRateLimitTest use them | inline closures |
| 51 | └ ★ prefix `admin`: `auth:sanctum, active, role:admin, staff, menu` | ~231 routes: postings, forms, pipeline, students, cycles, engagement, access, settings, archive | Whole admin portal; `staff` checks per-route permission | Admin*Controller, StaffPermissions |
| 52 | └ prefix `company`: `auth:sanctum, active, role:company, menu` | ~36 routes: profile, JNF/INF, files, dashboard, pipeline/proposals | Recruiter portal | Company*Controller |
| 53 | └ prefix `student`: `auth:sanctum, active, role:student, menu` | ~26 routes: profile, resumes, postings, applications, notices, surveys, dashboard, SPOC | Student portal | Student*Controller, EventFeed, Calendar |
| 54 | └ `signed` + `throttle:signed-files` | `/resumes/signed/{resume}`, `/company-exports/{jobPosting}` | Temporary signed download links | AdminResumeController, CompanyPipelineController |
| 55 | └ mentor | No `role:mentor` group; mentor gets `/menu` and shared routes only | Mentor API not built yet | config/menus.php |
| 56 | routes/console.php | Commands: `placement:extend-offer-blocks`, `placement:open-scheduled` (every min), `login-logs:purge` (02:30 IST), `calendar:send-reminders` (every min); ⚠ boilerplate `inspire` | Scheduler: scheduled openings, log retention, reminders | BlockingPolicy, SendPostingFloatedMails, JobProfileNoticeService, CalendarReminderService |
| 57 | routes/web.php | `GET /` returns `{name, status: ok}` | API-only backend; health ping | none |

### backend/app/Http (middleware, requests), Providers, Rules
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 58 | app/Http/Middleware/TrustSignedClientIp.php | Global, first: trusts frontend-forwarded IP only with a valid HMAC | Real client IP for throttles, logs, audits | config/services.internal_proxy, lib/signedclientip.js |
| 59 | app/Http/Middleware/SecurityHeaders.php | Global: nosniff, X-Frame DENY, no-referrer, no-store on auth | Baseline HTTP security headers | bootstrap/app.php |
| 60 | ★ app/Http/Middleware/EnsureUserIsActive.php | `active`: 403 when `is_active` false | Suspended accounts lose access at once | User |
| 61 | ★ app/Http/Middleware/RoleMiddleware.php | `role:x`: 401 no user, 403 wrong role | Splits admin/company/student areas | User.role |
| 62 | ★ app/Http/Middleware/EnsureStaffPermission.php | `staff`: super admin passes; else profile done + permission level + department limit | Per-route staff access | StaffPermissions::ruleFor, StaffAccessService |
| 63 | app/Http/Middleware/EnsureMenuEnabled.php | `menu`: 403 if the page's menu item is off | Menu off also blocks its API | MenuService |
| 64 | app/Http/Requests/StoreJnfRequest.php | JNF save validation; 404 on another company's form | Validation + tenant isolation | CompanyJnfController, AdminFormBuilderController |
| 65 | app/Http/Requests/StoreInfRequest.php | Same for INF | Validation + tenant isolation | CompanyInfController, AdminFormBuilderController |
| 66 | app/Providers/AppServiceProvider.php | Scoped StaffAccessService, reset-password URL, rate limiters `api`/`login-ip`/`signed-files` | Limits and reset links used everywhere | routes/api.php throttles, FrontendUrl |
| 67 | app/Rules/SafePassword.php | Rejects common passwords and ones with personal info | Password strength | AuthController, CompanyAuthController, resources/security/common-passwords.txt |

### backend/database/migrations (49 files, one create per table or group)
Each table's create migration holds its final columns, indexes and seed rows (DECISIONS.md U-D31). Foreign keys to a table created later are added in that later table's migration.

| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 68 | 0001_01_01_000000 … 000002 | Laravel base: users (role, super admin, staff access, invitation, directory fields), password_reset_tokens, sessions, cache, jobs, failed_jobs | Auth, cache, queue | User, config/queue.php |
| 69 | 2026_03_30_000012 … 000013 | companies (+ FK `users.company_id`); personal_access_tokens | Recruiters, Sanctum tokens | Company, User |
| 70 | 2026_03_30_000021 … 000025 | jnfs, infs (with `form_data` JSON), form_status_histories, notifications, email_logs | Forms, status trail, bell, mail log | Jnf, Inf, PortalNotification, EmailLog |
| 71 | 2026_04_17_000001 · 000004 | programme_branches; recruiter_email_verifications | Custom branches; verify recruiter email | ProgrammeBranch, RecruiterEmailVerification |
| 72 | 2026_04_19_000001 · 2026_06_18_000000 | alumni_outreach_submissions; policy_documents | Public alumni form; policy PDFs | AlumniOutreachSubmission, PolicyDocument |
| 73 | ★ 2026_09_21_162407 | student_profiles (+ academic extras) | Core student record (roll, programme, CGPA) | StudentProfile |
| 74 | 2026_09_27_000002 … 000005 | portal_settings (+ seeded Phase 3 defaults); audit_logs; placement_cycles; cycle_enrollments | Settings, audit, seasons, enrolment | PortalSetting, AuditLog, PlacementCycle, CycleEnrollment |
| 75 | ★ 2026_09_27_000007 … 000016 | resumes, job_postings (+ FKs for email_logs/notifications), posting_questions, posting_rounds, applications, application_round_results, shortlist_proposals, offers, placement_blocks, events | Core placement pipeline schema | Resume, JobPosting, PostingRound, Application, Offer, PlacementBlock |
| 76 | 2026_10_01_000019 · 2026_10_06_000021 · 000023 | student_invite_tokens; export_templates; student_notes | Invite tokens; Excel templates; admin notes | config/auth.php `invites`, ExportTemplate, StudentNote |
| 77 | 2026_10_06_000025 … 000028 | notices, notice_audiences, notice_reads; surveys, questions, audiences, responses | Notice board; surveys | Notice*, Survey* |
| 78 | 2026_10_06_000031 · 000035 | posting_documents; student_categories + pivot | Job PDFs; category eligibility | PostingDocument, StudentCategory |
| 79 | 2026_10_09_000038 · 2026_10_10_000042 | mail_daily_usage; login_logs | Daily mail cap; login log | MailQuotaService, LoginLog |
| 80 | 2026_10_16_000044 … 000045 | student_field_verifications; staff_roles (+ Full Access row, FK `users.staff_role_id`), staff_role_permissions, user_permission_overrides | Field verification; staff RBAC | StudentVerificationService, StaffAccessService |
| 81 | 2026_10_19_000049 … 000054 | calendar_entries, calendar_overrides; scpt_members, job_posting_spocs | Calendar; SPOCs | CalendarEntry, ScptMember |
| 82 | 2026_10_20_000055 | company_contact_changes | Company history | CompanyHistoryService |
| 83 | 2026_12_16_000058 … 000060 | file_uploads; menu_items (seeded from config/menus.php); archive_exports | Upload log, menus, archives | FileUpload, MenuItem, ArchiveExport |

### backend/app/Models
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 84 | ★ app/Models/User.php | Account for every role; Sanctum tokens, staff role, overrides | Login identity of every request | Company, StudentProfile, StaffRole |
| 85 | ★ app/Models/StudentProfile.php | Student academic record; `SELF_EDITABLE`, `ACADEMIC_EXTRAS` | Centre of eligibility, applications, offers | User, Application, Resume, Offer, PlacementBlock |
| 86 | ★ app/Models/PlacementCycle.php | Placement season; draft hidden from students | Groups postings and enrolments | CycleEnrollment, JobPosting |
| 87 | app/Models/CycleEnrollment.php | Student enrolled in a cycle | Who sees/applies in a cycle | PlacementCycle, StudentProfile |
| 88 | ★ app/Models/JobPosting.php | Floated JNF/INF in a cycle; snapshot, rounds, deadline, `acceptsApplications()` | Every drive is one row | PlacementCycle, Jnf/Inf (morph), PostingRound, Application |
| 89 | app/Models/PostingRound.php | Selection stage of a posting | Shortlist/results per round | JobPosting, ApplicationRoundResult |
| 90 | app/Models/PostingQuestion.php | Extra apply question per posting | Custom questions | JobPosting |
| 91 | app/Models/PostingDocument.php | PDF attached to a posting; private stream | Job descriptions for students | JobPosting |
| 92 | ★ app/Models/Application.php | Student's application to a posting | Pipeline unit of work | JobPosting, StudentProfile, Resume, ApplicationRoundResult, Offer |
| 93 | ★ app/Models/ApplicationRoundResult.php | Per-round decision; published vs draft | Students see only published outcomes | Application, PostingRound |
| 94 | app/Models/ShortlistProposal.php | Company-proposed shortlist awaiting admin | Company → CDC shortlist flow | JobPosting, PostingRound |
| 95 | app/Models/Offer.php | Offer to a student; `TYPES`/`LABELS` | Drives blocking and placed status | Application, StudentProfile, PlacementBlock |
| 96 | app/Models/PlacementBlock.php | Student blocked (offer/manual) | One-offer rules | BlockingPolicy, Offer |
| 97 | app/Models/Resume.php | Resume slot (max 8), review status | Attached to applications | StudentProfile, Application |
| 98 | app/Models/Company.php | Recruiter company; `logo_url` | Owner of forms and users | User, Jnf, Inf |
| 99 | app/Models/CompanyContactChange.php | Before/after of contact edits | Company history | CompanyHistoryService |
| 100 | app/Models/Jnf.php / Inf.php | Job / Internship Notification Form | Company job request, floated into postings | Company, FormStatusHistory, JobPosting |
| 101 | app/Models/FormStatusHistory.php | JNF/INF status trail | Review audit trail | Jnf, Inf |
| 102 | app/Models/RecruiterEmailVerification.php | Recruiter email token | Pre-register email check | CompanyAuthController |
| 103 | app/Models/AlumniOutreachSubmission.php | Public alumni entry | Alumni form | AlumniOutreachController |
| 104 | app/Models/AuditLog.php | Audit entry, actor + morph subject | Every admin change logged | AuditService |
| 105 | app/Models/LoginLog.php | Login attempt; hashed unknown identifiers | Security log, purged nightly | LoginLogService |
| 106 | app/Models/EmailLog.php | Sent/queued mail record | Mail log and quotas | MailDispatchService |
| 107 | app/Models/PortalNotification.php | Bell notification (`notifications` table) | In-portal alerts | NotificationController, PortalNotificationService |
| 108 | app/Models/PortalSetting.php | Key/value setting | Runtime settings | SettingsService |
| 109 | app/Models/MenuItem.php | Menu entry per role, on/off | Menu toggle | MenuService |
| 110 | app/Models/Notice.php / NoticeAudience.php / NoticeRead.php | Notice, its audiences, read receipts | Student notice board | AdminNotice/StudentNotice controllers |
| 111 | app/Models/Survey.php / SurveyQuestion.php / SurveyAudience.php / SurveyResponse.php | Survey, questions, audiences, answers | Feedback, PPO consent | Survey controllers, SurveyAnswerService |
| 112 | app/Models/CampusEvent.php | Announce-only event (`events` table) | PPTs, workshops | AdminEventController, EventFeedController |
| 113 | app/Models/CalendarEntry.php / CalendarOverride.php | User's own entry; user's edit to an auto item | Personal calendar | Calendar*Controller, CalendarReminderService |
| 114 | app/Models/ExportTemplate.php | Named Excel column layout | Custom exports | ExportFieldCatalogue, ExportService |
| 115 | app/Models/FileUpload.php | Upload Log entry (morph) | Track every upload | FileUploadService |
| 116 | app/Models/ArchiveExport.php | Archive ZIP record | Unlocks deleting a cycle's data | ArchiveService |
| 117 | app/Models/PolicyDocument.php | Policy document | Policy PDFs | PolicyDocumentController |
| 118 | app/Models/ProgrammeBranch.php | Admin-added custom branch | Extends catalogue | ProgrammeCatalogue |
| 119 | app/Models/StaffRole.php / StaffRolePermission.php / UserPermissionOverride.php | Staff role, its levels, per-person overrides | Staff RBAC | StaffAccessService, StaffPermissions |
| 120 | app/Models/StudentCategory.php | CDC category (e.g. minor) | Category eligibility | EligibilityService |
| 121 | app/Models/StudentFieldVerification.php | Admin verification of a field | Verified profile data | StudentVerificationService |
| 122 | app/Models/StudentNote.php | Admin-only note on a student | Internal notes | AdminStudentRecordController |
| 123 | app/Models/ScptMember.php / JobPostingSpoc.php | Cycle coordinator; coordinator assigned as SPOC to a posting | SPOC pool and contacts | AdminScptController, StudentSpocController |

### backend/app/Support
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 124 | ★ app/Support/StaffPermissions.php | Permission catalogue + route → permission/level `RULES` | Drives the `staff` middleware | EnsureStaffPermission, StaffAccessService |
| 125 | ★ app/Support/Cdc.php | Shared enum lists: form types, cycle types, statuses | One source for validation values | 11 controllers/services |
| 126 | ★ app/Support/PostingPresenter.php | Whitelisted student-facing posting arrays; `trail()`, `application()` | Hides recruiter contacts; publish-only results | Student* controllers |
| 127 | app/Support/ProgrammeCatalogue.php | Merges config/programmes with custom branches | Valid programme/branch lists | ProgrammeBranch |
| 128 | app/Support/Ist.php | Parse as IST, store UTC | Consistent timezone | 26 controllers/services |
| 129 | app/Support/FrontendUrl.php | Base URL of the Next.js portal | Links in mails | config/app.php |
| 130 | app/Support/EmailChoice.php | Reads `send_email` switch | Optional student emails | Admin controllers |
| 131 | app/Support/Like.php | Escaped literal LIKE search | Safe search | StudentDirectoryFilters |
| 132 | app/Support/CsvSafe.php | Neutralises formula-start cells | CSV formula injection | AdminFormReviewController, ExportService |
| 133 | app/Support/MailCooldown.php | One mail per address per window | Public-endpoint mail abuse | CompanyAuthController, AlumniOutreachController |
| 134 | app/Support/UploadType.php | Extension must match real MIME | Blocks renamed bad files | FileUploadService |
| 135 | app/Support/Branding.php | Institute name + raster logo | Public branding, email layout | BrandingController |
| 136 | app/Support/ApplicantOrder.php | Sorts company applicant list by CGPA | Screen matches downloads | CompanyPipelineController |
| 137 | app/Support/ExportFieldCatalogue.php | All template fields with audience rules | Safe company exports | ExportService |
| 138 | app/Support/StudentDirectoryFilters.php | Shared admin student filters | List and download agree | AdminStudent/AdminPlacementCycle controllers |

### 4.3 Backend — services (business rules)

### backend/app/Services
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 139 | app/Services/ArchiveService.php | Builds a ZIP of Excel sheets for a placement; purges placement data behind safeguards | Lets CDC archive placement data before deleting it | AdminArchiveController; ExportService, ReportService, DatabaseBackupService, ArchiveExport |
| 140 | app/Services/AttendanceService.php | Parses and applies Present/Absent attendance per stage | Stage attendance from Excel or pasted roll numbers | AdminAttendanceController, AdminPipelineController; PipelineService, SpreadsheetImportService |
| 141 | app/Services/AudienceService.php | Builds the student query for audience groups (branches, batch, stage…) | Targets notices, surveys, stage mails, announcements | AdminNotice/Survey/StageMessage controllers, JobProfileAnnouncementService; EligibilityService |
| 142 | ★ app/Services/AuditService.php | Writes audit_logs rows (actor, IP, before/after) | Audit trail for every admin write | ~35 admin controllers, SettingsService, PostingEligibilityService, SendPostingFloatedMails; AuditLog |
| 143 | ★ app/Services/BlockingPolicy.php | Offer type decides blocks, offer refusals, placed-elsewhere flags | Central one-offer / blocking rule | AdminResult/Offer/Block controllers, PipelineService, OfferEditService, PostingPresenter |
| 144 | app/Services/BroadcastService.php | Sends one BroadcastMail to an audience in BCC batches | Shared bulk mail for notices, stage mails, surveys | AdminNotice/Survey/StageMessage controllers; MailDispatchService, DeleteBroadcastAttachment |
| 145 | app/Services/CalendarReminderService.php | Sends due calendar reminders as in-app notifications | Runs each minute from `calendar:send-reminders` | routes/console.php; PortalNotificationService, CalendarEntry, CalendarOverride |
| 146 | app/Services/CompanyHistoryService.php | Company visits per academic year, contacts, contact-change log | Company History page and contact snapshots | AdminCompanyHistory/AdminCompany/AdminPosting/CompanyProfile/StudentSpoc controllers, SpocService |
| 147 | app/Services/CompanyProposalUploadService.php | Reads a company's decision sheet or roll list into proposals | Company bulk shortlist proposals | CompanyPipelineController; PipelineService, SpreadsheetImportService |
| 148 | app/Services/CycleTrackerService.php | Derives the stage each job profile reached in a cycle | Read-only placement tracker | AdminCycleTrackerController; JobPosting, PostingRound |
| 149 | app/Services/DatabaseBackupService.php | Full mysqldump before a purge | Safety net before data deletion | ArchiveService only (+ tests) |
| 150 | ★ app/Services/EligibilityService.php | The one implementation of rule B2: `check()` and `eligibleStudentsQuery()` | Every eligibility decision goes through here | StudentApplication/StudentPosting/AdminPosting controllers, SendPostingFloatedMails, BlockingPolicy, ~10 services |
| 151 | ★ app/Services/ExportService.php | Builds every Excel workbook (applicants, offers, students, shortlists, templates) | Single place for downloads | ~13 admin/company controllers, TemplateExports, ArchiveService; CsvSafe |
| 152 | ★ app/Services/FileUploadService.php | Saves uploads safely (type rules, uuid name, original kept, file_uploads row) | Single entry point for every upload | ~20 controllers, SurveyAnswerService; FileUpload, UploadType, config/cdc.php |
| 153 | app/Services/JobProfileAnnouncementService.php | Stores and resolves notice/email audiences when a job opens | Admin picks who hears about a new job | AdminPostingController, SendPostingFloatedMails, JobProfileNoticeService; AudienceService |
| 154 | app/Services/JobProfileNoticeService.php | Publishes and syncs the automatic "open for applications" notice | Notice card per job on student Notices page | AdminPosting/StudentNotice controllers, console; SettingsService |
| 155 | app/Services/JobProfileStudentNotifier.php | In-app notices: new job, deadline change, reopen, close, cancel, reschedule | Student notification centre | AdminPostingController, PostingEligibilityService, console; EligibilityService, PortalNotificationService |
| 156 | app/Services/LoginLogService.php | Records each login attempt (IP source, hashed identifier) | Login log for audit | AuthController, StudentProfileController; LoginLog |
| 157 | app/Services/LoginThrottleService.php | Per-account and per-IP exponential login backoff | Stops brute force without lock-out | AuthController, AppServiceProvider; Cache |
| 158 | ★ app/Services/MailDispatchService.php | Only path to send mail: queued/sync, bulk BCC, email_logs, daily cap | Every portal email goes through here | ~15 controllers, all Jobs, ~8 services; MailQuotaService, SettingsService, EmailLog |
| 159 | app/Services/MailQuotaService.php | Enforces the daily recipient cap; defers to next IST day | Stays inside mail-provider limits | MailDispatchService, AdminSettingsController; SettingsService |
| 160 | ★ app/Services/MenuService.php | Per-role menus and API paths blocked by turned-off menus | Drives sidebar and EnsureMenuEnabled guard | MenuController, EnsureMenuEnabled; StaffAccessService, MenuItem |
| 161 | app/Services/OfferEditService.php | Edits and revokes an offer and re-runs its blocks | Offer corrections without broken blocks | AdminOfferController; BlockingPolicy, MailDispatchService, PortalNotificationService |
| 162 | ★ app/Services/PipelineService.php | Stage results: drafts, publish, waitlist, result mails | Core of shortlist and results flow | AdminPipeline/Result/Shortlist/Proposal/Reconcile, CompanyPipeline; SendRoundResultMails, BlockingPolicy |
| 163 | ★ app/Services/PortalNotificationService.php | Creates in-app notifications for one user or a student query | Shared bell-notification writer | ~15 controllers, ~10 services, Jobs; PortalNotification |
| 164 | app/Services/PostingEligibilityService.php | Changes a floated drive's eligibility (preview, apply, notify newly eligible) | Only write path for eligibility_snapshot after float | AdminPosting/AdminFormReview controllers, SendPostingFloatedMails; EligibilityService, AuditService |
| 165 | app/Services/ReconcileService.php | Finds a stage's now-ineligible students; rejects the ones admin picks | Explicit override of "applicants keep apps" | AdminReconcileController; EligibilityService, PipelineService |
| 166 | app/Services/ReportService.php | Builds placement report rows (placed %, offers…) | Placement "Important Links" reports | AdminReportController, ArchiveService |
| 167 | app/Services/SettingsService.php | Reads/writes portal_settings (encrypted secrets, audited) | Admin-tunable runtime config | AdminSettingsController, MailDispatch/MailQuota/JobProfileNotice services, Branding, console |
| 168 | app/Services/SpocService.php | SPOC rules: shown details, assign/remove/HR-change mails | One place for SCPT SPOC logic | AdminCompany/AdminScpt/CompanyProfile/CompanyPipeline/StudentPosting controllers; SpocAssignmentMail |
| 169 | app/Services/SpreadsheetImportService.php | Reads uploaded Excel/CSV into plain rows | Shared PhpSpreadsheet reader | ~8 controllers, AttendanceService, CompanyProposalUploadService |
| 170 | ★ app/Services/StaffAccessService.php | Staff permission levels, role overrides, invites, departments | RBAC for every non-super admin | EnsureStaffPermission, User, AdminAccess/AdminManagement controllers, MenuService |
| 171 | app/Services/StakeholderNotifier.php | In-app + email notices to a posting's company users or permitted admins | Company/admin notifications (E9, E10) | AdminPipeline/AdminProposal/CompanyPipeline controllers; StaffAccessService, PortalNoticeMail |
| 172 | app/Services/StudentAcademicSyncService.php | Single write path for CGPA and backlogs | Eligibility reads academics from one source | AdminStudentController; AuditService, StudentAccountService |
| 173 | app/Services/StudentAccountService.php | Creates students (form, bulk import, seeder), validates, sends invites | All student-account creation | AdminStudent/AdminStudentInvitation controllers, SendStudentInvitation |
| 174 | app/Services/StudentRecordService.php | One student's applications, stages, placements, eligibility | Admin student page and its 2 reports | AdminStudent/AdminStudentRecord controllers, ExportService; EligibilityService |
| 175 | app/Services/StudentVerificationService.php | Per-field profile verification (verify/reject, remarks) | Admin verifies student-edited fields | AdminStudent/StudentProfile/AdminStudentRecord controllers; AuditService |
| 176 | app/Services/SurveyAnswerService.php | Validates and stores survey answers, incl. files | Server-side survey rules | AdminSurvey/StudentSurvey controllers; Survey, SurveyResponse, UploadType |
| 177 | app/Services/TemplateExports.php | Rows for custom Excel template downloads | Admin-defined export columns | AdminStudent/PlacementCycle/Posting/Shortlist controllers; ExportService |
| 178 | app/Services/UploadMatchService.php | Pre-save check of an uploaded list against the stage pool | Catches unknown, duplicate, mismatched rows | AdminPipeline/AdminAttendance/CompanyPipeline controllers; PipelineService |


### 4.4 Backend — controllers by role

### backend/app/Http/Controllers — auth and public
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 179 | app/Http/Controllers/Controller.php | Empty base class | Laravel convention | all controllers |
| 180 | ★ app/Http/Controllers/AuthController.php | `POST /auth/login`, logout, forgot/reset password; `GET /auth/user` | Sanctum token login for every role | User, LoginLogService, LoginThrottleService, SafePassword; frontend auth.js |
| 181 | app/Http/Controllers/CompanyAuthController.php | `POST /auth/company/register`; recruiter email verification link/verify/status | Recruiter self-signup with verified email | Company, User, RecruiterEmailVerificationMail, FileUploadService; company/register |
| 182 | app/Http/Controllers/AlumniOutreachController.php | Public `POST /alumni-outreach`; admin `GET /admin/alumni-outreach` | Alumni form in, staff list out | AlumniOutreachSubmission, MailCooldown; app/alumni, admin/alumni-outreach |
| 183 | app/Http/Controllers/BrandingController.php | Public `GET /branding`, `/branding/logo` | Logo and name before sign-in | Branding; lib/branding.js |
| 184 | app/Http/Controllers/EligibilityCatalogueController.php | `GET /meta`, `/programme-branches` (any role) | Shared dropdowns: programmes, offer tiers, block rules | ProgrammeCatalogue, BlockingPolicy; lib/usemeta, usecatalogue |
| 185 | ★ app/Http/Controllers/MenuController.php | `GET /menu` (any role); admin `GET/PATCH /admin/menus` | Each role's sidebar; super admin toggles items | MenuService, AuditService; lib/usemenu.js, admin/menus |

### backend/app/Http/Controllers — student (`role:student`)
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 186 | app/Http/Controllers/StudentDashboardController.php | `GET /student/dashboard` | Home: counts, upcoming rounds, events, offers | EligibilityService, PostingPresenter; app/student |
| 187 | app/Http/Controllers/StudentProfileController.php | `GET/PATCH /student/profile`; `GET/POST /profile/photo` | Student edits profile; changes go to verification | StudentVerificationService, FileUploadService; student/profile |
| 188 | app/Http/Controllers/StudentResumeController.php | `/student/resumes` list/upload/update/delete/file | Resumes picked when applying | Resume, FileUploadService; student/resumes, applypanel |
| 189 | ★ app/Http/Controllers/StudentPostingController.php | `GET /student/postings` (+ `progress` counts), `/postings/{id}`, `/documents/{doc}` | Job board with own eligibility; progress line | EligibilityService, SpocService, PostingPresenter; student/postings |
| 190 | ★ app/Http/Controllers/StudentApplicationController.php | `POST /student/postings/{id}/apply`; `GET /applications`; PATCH; withdraw | Checks eligibility, saves application, confirms | EligibilityService, MailDispatchService, ApplicationSubmittedMail; applypanel, student/applications |
| 191 | app/Http/Controllers/StudentNoticeController.php | `GET /student/notices`; read; attachment | Student notice inbox | Notice, NoticeRead; student/notices |
| 192 | app/Http/Controllers/StudentSurveyController.php | `GET /student/surveys`, `{survey}`; responses; files | Student fills surveys | SurveyAnswerService; student/surveys |
| 193 | app/Http/Controllers/StudentSpocController.php | `GET /student/spoc` | SCPT students see drives they are SPOC for | JobPostingSpoc, CompanyHistoryService; student/spoc |
| 194 | app/Http/Controllers/EventFeedController.php | `GET /student/events`, `/company/events` | Read-only event feed per audience | CampusEvent; student/events, company/postings |
| 195 | app/Http/Controllers/CalendarController.php | `GET /student/calendar`, `/admin/calendar` | Month view of events, deadlines, rounds | EligibilityService; calendar pages |

### backend/app/Http/Controllers — company (`role:company`)
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 196 | app/Http/Controllers/CompanyDashboardController.php | `GET /company/dashboard` | Recruiter home: JNF/INF counts | Jnf, Inf; app/company |
| 197 | app/Http/Controllers/CompanyProfileController.php | `GET/PUT /company/profile`; `POST /profile/logo` | Company edits details and logo | FileUploadService, CompanyHistoryService; company/profile |
| 198 | ★ app/Http/Controllers/CompanyFormController.php | Abstract: index/show/store/update/destroy/autosave/duplicate/request-edit-access | One code path for JNF and INF | FormStatusHistory, FormSubmittedMail, EditAccessRequestedMail |
| 199 | ★ app/Http/Controllers/CompanyJnfController.php | `/company/jnfs` resource + autosave, duplicate, request-edit-access | JNF; thin subclass | CompanyFormController, StoreJnfRequest; company/jnf/* |
| 200 | ★ app/Http/Controllers/CompanyInfController.php | `/company/infs` resource + same actions | INF; thin subclass | CompanyFormController, StoreInfRequest; company/inf/* |
| 201 | ⚠ app/Http/Controllers/CompanyFileUploadController.php | `POST /company/uploads` | Stores a company form attachment | ⚠ no frontend caller found (grep `/uploads` in company code: none); only Security/UploadTest |
| 202 | app/Http/Controllers/CompanyPipelineController.php | `/company/postings`, applicants, exports, proposals, decision-sheet; signed `/company-exports` | Recruiter sees applicants, proposes shortlists | PipelineService, CompanyProposalUploadService, ApplicantOrder; company/postings |
| 203 | app/Http/Controllers/PolicyDocumentController.php | Company `GET /company/policy-documents`; admin CRUD | Policy PDFs the company accepts in the wizard | FileUploadService, AuditService; declarationchecklist, admin/policy-documents |

### backend/app/Http/Controllers — admin: students
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 204 | ★ app/Http/Controllers/AdminStudentController.php | `/admin/students` list, store, show, update, export, import, academics, suspend, photo, pending-requests | Student directory and bulk onboarding | StudentAccountService, StudentAcademicSyncService, StudentProfileUpdatedMail; admin/students |
| 205 | app/Http/Controllers/AdminStudentInvitationController.php | `/students/invitations`; resend; revoke | Set-password invitations | StudentAccountService; admin/students/invitations |
| 206 | app/Http/Controllers/AdminStudentRecordController.php | Notes, placement/eligibility reports, field verification | Per-student notes, reports, verification | StudentRecordService, StudentVerificationService; components/admin/student/* |
| 207 | app/Http/Controllers/AdminResumeController.php | `GET /admin/resumes`, file; PATCH; signed `/resumes/signed/{id}` | Resume review; signed links for companies | ResumeReviewedMail, MailDispatchService; admin/resumes |
| 208 | app/Http/Controllers/AdminStudentCategoryController.php | `/admin/student-categories` CRUD, members | Custom groups for eligibility | StudentCategory, EligibilityService; admin/student-categories |
| 209 | app/Http/Controllers/AdminPlacementCycleController.php | `/admin/placement-cycles` CRUD, close, publish, enroll, export | Placement season + enrolment | PlacementCycle, CycleEnrollment; admin/placement-cycles |
| 210 | app/Http/Controllers/AdminScptController.php | `/admin/scpt` CRUD, search; posting SPOCs | Coordinator team and SPOC assignment | SpocService; admin/scpt, posting/spoctab |

### backend/app/Http/Controllers — admin: companies and forms
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 211 | app/Http/Controllers/AdminCompanyController.php | `GET /admin/companies`, `{id}`; PUT | Company directory and edits | CompanyHistoryService, SpocService; admin/companies |
| 212 | app/Http/Controllers/AdminCompanyHistoryController.php | `/admin/company-history`, export; `/companies/{id}/history` | Past hiring per company | CompanyHistoryService, ExportService |
| 213 | ★ app/Http/Controllers/AdminFormReviewController.php | `/admin/jnfs` + `/admin/infs`: queue, show, csv, status, remarks, notes, form-data (~1780 lines) | Accept/reject company forms; gate to floating | FormStatusChangedMail, FormEditedByAdminMail, PostingEligibilityService; formreview.jsx |
| 214 | ★ app/Http/Controllers/AdminFormBuilderController.php | `/admin/form-builder` companies, accepted-forms, duplicate, JNF/INF store/autosave | CDC fills a form for a company (mirrors CompanyFormController endpoints on purpose) | StoreJnfRequest, StoreInfRequest; admin/postings/new, acceptedformsgrid |
| 215 | app/Http/Controllers/AdminDashboardController.php | `GET /admin/dashboard` | Admin home: pending forms | Jnf, Inf; app/admin |

### backend/app/Http/Controllers — admin: postings, pipeline, results
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 216 | ★ app/Http/Controllers/AdminPostingController.php | `/admin/postings` CRUD, float, open-now, announce, close/reopen/cancel, eligibility, rounds | Floats a drive from an accepted form | SendPostingFloatedMails, EligibilityService, PostingEligibilityService; floatdialog, postings/[id] |
| 217 | app/Http/Controllers/AdminPostingActivityController.php | Posting documents, activity, communications, send-applicant-list | Docs, audit trail, mail history | PortalNoticeMail, MailDispatchService; posting/* tabs |
| 218 | ★ app/Http/Controllers/AdminPipelineController.php | `GET /postings/{id}/pipeline`; round results, attendance, publish, addendum, remove-from-process | Record and publish round results | PipelineService, AttendanceService, StakeholderNotifier; rounds/[roundId] |
| 219 | app/Http/Controllers/AdminShortlistController.php | `GET …/rounds/{r}/shortlist`, export | Who is in a round | PipelineService, ExportService |
| 220 | app/Http/Controllers/AdminAttendanceController.php | Attendance template + upload | Bulk Present/Absent | AttendanceService; attendanceuploaddialog |
| 221 | app/Http/Controllers/AdminReconcileController.php | `…/rounds/{r}/reconcile`, export | Reject now-ineligible stage members | ReconcileService; reconciledialog |
| 222 | app/Http/Controllers/AdminProposalController.php | `GET /admin/proposals`, file; PATCH | Company proposals → draft results | PipelineService, StakeholderNotifier; admin/proposals |
| 223 | ★ app/Http/Controllers/AdminResultController.php | `GET …/results/prepare`; `POST …/results/publish` | Final selections → offers, blocks, offer mails | BlockingPolicy, PipelineService, OfferMail; postings/[id]/results |
| 224 | app/Http/Controllers/AdminCycleTrackerController.php | `GET /placement-cycles/{id}/tracker`, export | Every company's stage in a cycle | CycleTrackerService; cycletracker.jsx |

### backend/app/Http/Controllers — admin: offers and blocks
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 225 | app/Http/Controllers/AdminOfferController.php | CTC upload; offer preview; PATCH; revoke | Fix offers after results | OfferEditService; offerdialogs.jsx |
| 226 | app/Http/Controllers/AdminBlockController.php | `GET/POST /admin/blocks`; DELETE | Manual placement blocks | BlockingPolicy; studentblockspanel.jsx |

### backend/app/Http/Controllers — admin: engagement
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 227 | app/Http/Controllers/AdminNoticeController.php | `/admin/notices` CRUD, publish, attachment; audience preview | Notices to a chosen audience | AudienceService, BroadcastService; noticecomposer |
| 228 | app/Http/Controllers/AdminSurveyController.php | `/admin/surveys` CRUD, publish, clone, report, export | Build surveys, read answers | SurveyAnswerService, BroadcastService; admin/surveys |
| 229 | app/Http/Controllers/AdminEventController.php | `/admin/events` CRUD; publish | Campus events; mails via a job | SendEventAnnouncements; admin/events |
| 230 | app/Http/Controllers/AdminStageMessageController.php | Stage audience; `POST …/rounds/{r}/email` | Mail everyone in one stage | AudienceService, BroadcastService; stageemaildialog |

### backend/app/Http/Controllers — admin: settings, access, logs, archive
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 231 | app/Http/Controllers/AdminSettingsController.php | `GET/PATCH /admin/settings`; mis-api; logo | Portal settings, mail quota, branding | SettingsService, MailQuotaService; admin/settings |
| 232 | app/Http/Controllers/AdminAccessController.php | `/me/access`, `/me/profile`, `/roles`, user access, departments | Staff roles behind `staff` middleware | StaffAccessService, StaffPermissions; lib/access.jsx |
| 233 | app/Http/Controllers/AdminManagementController.php | `/admin/manage-admins` CRUD; resend invite | Staff accounts | StaffAccessService; usersdirectory |
| 234 | app/Http/Controllers/AdminProgrammeBranchController.php | `/admin/programme-branches` CRUD, status | Programme/branch catalogue | ProgrammeBranch; branchmanager |
| 235 | app/Http/Controllers/AdminExportTemplateController.php | `/admin/export-templates` CRUD, fields, duplicate | Custom Excel columns | ExportFieldCatalogue; excel-templates |
| 236 | app/Http/Controllers/AdminReportController.php | `GET /admin/reports`; cycle reports | Placement Excel reports | ReportService; admin/reports |
| 237 | app/Http/Controllers/AdminAnalyticsController.php | `GET /admin/dashboard/overview`, `/cycle/{id}` | Placement statistics | Application, Offer; admin/analytics |
| 238 | app/Http/Controllers/AdminAuditLogController.php | `GET /admin/audit-logs` | Who changed what | AuditLog; admin/audit-logs |
| 239 | app/Http/Controllers/AdminLoginLogController.php | `GET /admin/login-logs`, export | Sign-in history | LoginLog; admin/login-logs |
| 240 | app/Http/Controllers/AdminMailLogController.php | `GET /admin/mail-logs` (super admin) | Mail delivery log | EmailLog; admin/mail-logs |
| 241 | app/Http/Controllers/AdminUploadLogController.php | `GET /admin/uploads`, download (super admin) | Every uploaded original | FileUpload; admin/uploads |
| 242 | app/Http/Controllers/AdminArchiveController.php | `/admin/archives`; download; purge | ZIP a closed cycle, then purge | ArchiveService; admin/archive |

### backend/app/Http/Controllers — shared (any signed-in role)
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 243 | app/Http/Controllers/NotificationController.php | `GET /auth/notifications`; read-all; `{id}/read` | Bell for every role | PortalNotification; all shells |
| 244 | app/Http/Controllers/CalendarEntryController.php | `/calendar/entries` CRUD | Own calendar entries | CalendarEntry; monthcalendar.jsx |
| 245 | app/Http/Controllers/CalendarOverrideController.php | `/calendar/overrides` GET/PUT/DELETE | Own edits to automatic calendar items | CalendarOverride; monthcalendar.jsx |

No route uses `role:mentor`. The mentor portal calls only `/menu`, `/auth/*` and `/branding`. SPOC/SCPT is not a role: those students use student routes.

### 4.5 Backend — jobs, mail, views, seeders, factories

### backend/app/Jobs
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 246 | app/Jobs/DeleteBroadcastAttachment.php | Deletes a broadcast attachment after its batches sent | No orphan files; never deletes a file still in use | BroadcastService; EmailLog |
| 247 | app/Jobs/SendEventAnnouncements.php | E6 event mail in BCC batches + in-app notices | Keeps event mail off the HTTP request | AdminEventController; MailDispatchService, PortalNotificationService |
| 248 | ★ app/Jobs/SendPostingFloatedMails.php | E2 "new job" mail to the chosen audience, once per student | Float a job, then notify students | AdminPostingController, PostingEligibilityService, console; EligibilityService, MailDispatchService |
| 249 | app/Jobs/SendRoundResultMails.php | E4 result/regret mails for exactly the rows stamped | Result mails without double-sending | PipelineService; MailDispatchService |
| 250 | app/Jobs/SendStudentInvitation.php | Sends one E1 invite (queued) | Keeps bcrypt reset tokens out of bulk import requests | StudentAccountService |

### backend/app/Mail
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 251 | app/Mail/AlumniOutreachConfirmationMail.php | Confirms an alumni outreach submission | Receipt to alumni | AlumniOutreachController |
| 252 | app/Mail/ApplicationSubmittedMail.php | E3 application confirmation | Student receipt after applying | StudentApplicationController |
| 253 | app/Mail/BroadcastMail.php | Admin-written BCC broadcast, optional attachment | Notices, stage mails, surveys, job opening mail | BroadcastService, SendPostingFloatedMails |
| 254 | app/Mail/CompanyFormSubmissionConfirmationMail.php | Confirms a JNF/INF submission to company contacts | Company receipt | CompanyFormController |
| 255 | app/Mail/EditAccessRequestedMail.php | Tells admins a company asked to edit a form | Edit-access workflow | CompanyFormController |
| 256 | app/Mail/EventAnnouncedMail.php | E6 event announced (BCC) | Event notice email | SendEventAnnouncements |
| 257 | app/Mail/FormEditedByAdminMail.php | Tells company which form fields an admin changed | Transparency on admin edits | AdminFormReviewController |
| 258 | app/Mail/FormStatusChangedMail.php | Form accepted/rejected mail to company | Form review outcome | AdminFormReviewController |
| 259 | app/Mail/FormSubmittedMail.php | Tells admins a company submitted a form | Admin review trigger | CompanyFormController |
| 260 | app/Mail/NewCompanyRegistrationMail.php | New company registration alert | Admin knows about new recruiters | CompanyAuthController |
| 261 | app/Mail/OfferMail.php | E5 offer / final result mail | Student told about an offer | AdminResultController |
| 262 | app/Mail/PasswordResetLinkMail.php | Password reset link | Reset flow, all roles | User::sendPasswordResetNotification |
| 263 | app/Mail/PortalNoticeMail.php | Generic notice on portal layout (E9/E10) | Reusable plain notice mail | StakeholderNotifier, OfferEditService, CompanyAuth/AdminPostingActivity controllers |
| 264 | app/Mail/PostingFloatedMail.php | E2 default "new eligible job" mail (BCC) | Job float notification | SendPostingFloatedMails |
| 265 | app/Mail/RecruiterEmailVerificationMail.php | Recruiter email verification link | Verifies company sign-ups | CompanyAuthController |
| 266 | app/Mail/ResumeReviewedMail.php | E7 resume approved/rejected | Resume review outcome | AdminResumeController |
| 267 | app/Mail/RoundResultMail.php | E4 stage result: selected/waitlisted/regret (BCC) | Results reach students | PipelineService, SendRoundResultMails |
| 268 | app/Mail/SpocAssignmentMail.php | SPOC assigned/removed/HR-updated | Keeps SPOCs informed | SpocService |
| 269 | app/Mail/StaffInvitationMail.php | Staff invite with role + set-password link | Onboards CDC staff | StaffAccessService |
| 270 | app/Mail/StudentInvitationMail.php | E1 student invite / set password | Onboards students | StudentAccountService via SendStudentInvitation |
| 271 | app/Mail/StudentProfileUpdatedMail.php | E8 admin changed the student's profile | Student told about admin edits | AdminStudentController |

### backend/resources
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 272 | resources/views/emails/layouts/portal.blade.php | Shared HTML email layout | Same branding on 12 mails | extended by 12 email views |
| 273 | resources/views/emails/partials/button.blade.php | Email button partial | Reused link button | included by 12 email views |
| 274 | resources/views/emails/{application-submitted, broadcast, event-announced, offer, portal-notice, posting-floated, resume-reviewed, round-result, spoc-assignment, staff-invitation, student-invitation, student-profile-updated}.blade.php (12) | Mail bodies on the portal layout | Templates for E1–E9 student/staff mails | matching app/Mail classes |
| 275 | resources/views/emails/{alumni-outreach-confirmation, company-form-submission-confirmation, edit-access-requested, form-edited-by-admin, form-status-changed, form-submitted, new-company-registration, password-reset-link, recruiter-email-verification-link}.blade.php (9) | Standalone mail bodies (company, forms, auth) | Templates for company/auth mails | matching app/Mail classes |
| 276 | resources/views/recruiter-verification-result.blade.php | Page shown after recruiter clicks verify link | Browser result of email verification | CompanyAuthController |
| 277 | resources/security/README.md | Source of the password list | Provenance, how to replace | common-passwords.txt |
| 278 | resources/security/common-passwords.txt | 10k common passwords | Rejects weak passwords | app/Rules/SafePassword.php |

### backend/database/seeders
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 279 | database/seeders/DatabaseSeeder.php | Runs Admin, PolicyDocument, PortalSetting seeders | `db:seed` entry point | AdminUserSeeder, PolicyDocumentSeeder, PortalSettingSeeder |
| 280 | database/seeders/AdminUserSeeder.php | Upserts the super admin | First login after install | User |
| 281 | ⚠ database/seeders/CompanySeeder.php | Demo companies and recruiters | Optional demo data | ⚠ commented out in DatabaseSeeder; only SeederSecretsTest |
| 282 | ⚠ database/seeders/FormSeeder.php | Demo JNF/INF forms, history, notifications | Optional demo data | ⚠ commented out; no active caller |
| 283 | database/seeders/Phase2DemoSeeder.php | Big demo set: cycles, 120 students, drives, offers | Local demo (`--class`) | Phase2DemoSeederTest; EligibilityService, BlockingPolicy |
| 284 | database/seeders/PolicyDocumentSeeder.php | Upserts default policy documents | Policy pages on fresh install | PolicyDocument |
| 285 | database/seeders/PortalSettingSeeder.php | Creates default portal setting row | Baseline settings | PortalSetting |
| 286 | ⚠ database/seeders/StaffRolesDemoSeeder.php | Demo staff roles, staff users, students | Local RBAC demo (manual run) | ⚠ not in DatabaseSeeder; StaffAccessTest |

### backend/database/factories
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 287 | database/factories/UserFactory.php | Fake users (withoutStaffRole, unverified) | Test fixtures | User; ~106 test files |
| 288 | database/factories/StudentProfileFactory.php | Fake student profiles | Test fixtures | StudentProfile; ~75 test files |

### 4.6 Backend — tests

### backend/tests (root)
Only one suite exists: `tests/Feature` (no `tests/Unit`). Tests run on sqlite `:memory:` (phpunit.xml). Normal gate: `php artisan test --exclude-group=qa-open`.

| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 289 | tests/TestCase.php | Empty base class every test extends | Laravel convention | Illuminate TestCase |

### backend/tests/Feature — auth, access, misc
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 290 | ⚠ tests/Feature/ExampleTest.php | `GET /` returns `{name: CDC API, status: ok}` | ⚠ trivial smoke check | routes/web.php |
| 291 | tests/Feature/AdminAccessControlTest.php | Company blocked from admin routes and back | Basic role separation | role middleware |
| 292 | tests/Feature/AuthEdgeCasesTest.php | Bad login, foreign notification read, forgot-password mail | Auth edge cases | AuthController, NotificationController |
| 293 | tests/Feature/Phase2FoundationsTest.php | No admin register route; suspended users refused; company status lock | Phase 2 security base | AuthController, active middleware |
| 294 | tests/Feature/Phase2DemoSeederTest.php | Demo seeder builds every screen, sends no mail | Demo data stays valid | Phase2DemoSeeder |
| 295 | tests/Feature/NotificationApiTest.php | List notifications, mark read, read-all | In-app bell works | NotificationController |
| 296 | tests/Feature/StaffAccessTest.php | Every admin route has a permission rule; roles limit staff | Staff permission model | StaffAccessService, StaffPermissions |
| 297 | tests/Feature/CalendarEntryTest.php | Personal calendar entries, overrides, reminders | Calendar ownership | CalendarEntryController, CalendarReminderService |
| 298 | tests/Feature/EventsCalendarTest.php | Branch-scoped event mail; calendar visibility | Events reach right audience | AdminEventController, CalendarController, EventFeedController |
| 299 | tests/Feature/EmailStudentsSwitchTest.php | `send_email=false` still notifies in-app, skips mail, audits | Admin "Email students" switch | AdminEventController, AdminStudentController |
| 300 | tests/Feature/MailDailyCapTest.php | Daily cap counts BCC; overflow defers to next IST day | Mail quota never drops mail | MailDispatchService, MailQuotaService |
| 301 | tests/Feature/SurveyTest.php | Survey build/publish, audience, answers, files, report | Surveys end to end | AdminSurveyController, SurveyAnswerService |
| 302 | tests/Feature/NoticeTest.php | Notice draft/publish, audiences, BCC mail, PDF, stage emails | Notices and stage emails | AdminNoticeController, StudentNoticeController |

### backend/tests/Feature — company side and forms
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 303 | tests/Feature/CompanyFormFlowTest.php | JNF/INF submit mails, edit access, duplicate, legacy data | Shared company form controller | CompanyFormController |
| 304 | tests/Feature/CompanyRegistrationNotificationTest.php | Registration notifies admins | Admins hear of new recruiters | CompanyAuthController |
| 305 | tests/Feature/AdminQueueFilterTest.php | JNF/INF review queues filter by status | Admin review queue | AdminFormReviewController |
| 306 | tests/Feature/AdminFormReviewWorkflowTest.php | Admin changes form status with audit + notices | Accept/reject workflow | AdminFormReviewController |
| 307 | ★ tests/Feature/AdminCreateJobTest.php | Admin "Add New Job": company, autosave, submit, float | Admin-made JNF/INF path | AdminFormBuilderController |
| 308 | tests/Feature/EligibilityFormFieldsTest.php | Backlog caps, 10th/12th cutoffs kept in form_data | Eligibility keys survive the form | CompanyJnfController, ExportService |
| 309 | tests/Feature/CompanyBulkProposalTest.php | Decision sheet / roll list become proposals | Company bulk shortlist | CompanyPipelineController |
| 310 | tests/Feature/CompanyStageExportTest.php | Company downloads stage lists, offers; tenant scoped | Company downloads | CompanyPipelineController, ExportService |
| 311 | tests/Feature/CompanyHistoryTest.php | Visit history per year, HR contact log, export | Company history report | CompanyHistoryService |

### backend/tests/Feature — cycles, postings, eligibility
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 312 | tests/Feature/AdminPlacementCycleTest.php | Cycle create/update, audit, counts, rules | Cycles are the base unit | AdminPlacementCycleController |
| 313 | tests/Feature/CycleTrackerTest.php | Tracker stage per job profile; audited export | Tracker tab | CycleTrackerService |
| 314 | ★ tests/Feature/EligibilityServiceTest.php | Each eligibility reason: enrolment, suspension, branch, CGPA, backlogs | Core eligibility rules | EligibilityService |
| 315 | ★ tests/Feature/PostingFlowTest.php | Float copies rounds, mails eligible; student board + progress line; apply/withdraw | Main float and apply flow | AdminPosting/StudentPosting/StudentApplication controllers |
| 316 | ★ tests/Feature/PostingEligibilityEditTest.php | Edit eligibility after float; preview; notify newly eligible | Post-float rule changes | PostingEligibilityService |
| 317 | tests/Feature/PostingReopenTest.php | Reopen closed/deadline-passed job profile | Reopen applications | AdminPostingController |
| 318 | tests/Feature/JobProfileManagementTest.php | Schedule, venue, docs, activity log, applicant list | Job profile admin tools | AdminPostingController, AdminPostingActivityController |
| 319 | tests/Feature/JobProfileAnnouncementTest.php | Opening a job sends notice + mail to chosen audience | Float announcement targeting | JobProfileAnnouncementService |
| 320 | tests/Feature/JobProfileNoticeTest.php | One notice per opened job for every student | Notices page shows drives | JobProfileNoticeService |
| 321 | tests/Feature/StudentNotificationCenterTest.php | New-job bell once; changes reach right students | Notification centre | JobProfileStudentNotifier |
| 322 | tests/Feature/StudentCategoryTest.php | Category CRUD; allowed-categories eligibility | Category eligibility | AdminStudentCategoryController, EligibilityService |
| 323 | tests/Feature/ScptSpocTest.php | SCPT registry; SPOC mails; contact visibility | Student coordinators | AdminScptController, SpocService |

### backend/tests/Feature — pipeline, results, offers
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 324 | ★ tests/Feature/PipelineTest.php | Company proposal, admin publish, unknowns, waitlist, status | Rounds pipeline | AdminPipelineController, PipelineService |
| 325 | tests/Feature/StageShortlistTest.php | Stage shortlist workspace, identifiers, download | Shortlist tool | AdminShortlistController |
| 326 | tests/Feature/StageDecisionChangeMailTest.php | Republish mails only changed decisions | No duplicate result mails | PipelineService |
| 327 | tests/Feature/AttendanceUploadTest.php | Attendance sheet, preview, upload, corrections | Stage attendance | AttendanceService |
| 328 | tests/Feature/UploadMatchTest.php | Roll lists report unknowns, duplicates, mismatches | Preview before saving | UploadMatchService |
| 329 | ★ tests/Feature/ResultsAndBlocksTest.php | Publish results → offers, blocks, mails; unblock; debar | Final results + blocking | AdminResultController, BlockingPolicy |
| 330 | tests/Feature/OfferEditTest.php | Edit/revoke offers; blocks follow; CTC upload | Offer corrections | OfferEditService |
| 331 | tests/Feature/ReconcileIneligibleTest.php | Reject ineligible pool members; audited | Clean pools after rule change | ReconcileService |
| 332 | tests/Feature/StudentBlockedApplicationTest.php | Blocked student sees other apps as Rejected | Student status display | StudentApplicationController, BlockingPolicy |

### backend/tests/Feature — students, resumes, exports, reports
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 333 | tests/Feature/AdminStudentTest.php | Create/import students, invite, roll login, photo, edit audit | Student account management | AdminStudentController, StudentAccountService |
| 334 | tests/Feature/StudentInvitationTest.php | Invitation Sent/Accepted/Revoked; bulk resend | Invitation lifecycle | AdminStudentInvitationController |
| 335 | tests/Feature/StudentDirectoryTest.php | List filters, Excel download, pending requests, suspend | Student directory | AdminStudentController, TemplateExports |
| 336 | tests/Feature/StudentPageTest.php | Admin student page: placements, notes, reports | Single-student view | StudentRecordService |
| 337 | tests/Feature/StudentVerificationTest.php | Per-field verification, badge, reject remark | Profile verification | StudentVerificationService |
| 338 | tests/Feature/ResumeTest.php | Resume slots, PDF-only, approve/reject, signed URL | Resume rules | StudentResumeController, AdminResumeController |
| 339 | tests/Feature/StudentResumeReplaceTest.php | Replace only with no in-progress application | Applications keep their resume | StudentResumeController |
| 340 | tests/Feature/ExportTest.php | Posting exports, signed links, cycle export | Core Excel exports | ExportService |
| 341 | tests/Feature/ExportTemplateTest.php | Template CRUD; template downloads; company field limits | Custom export layouts | AdminExportTemplateController, TemplateExports |
| 342 | tests/Feature/ReportsTest.php | Each placement report has right rows | Reports page | ReportService |
| 343 | tests/Feature/AdminHubTest.php | Logo/branding, institute name, users directory | Admin hub settings | AdminSettingsController, BrandingController |
| 344 | tests/Feature/VerifyFixLeadTest.php | Company form cannot carry allowedStudentCategories | Regression M2/L13 | CompanyJnfController |
| 345 | tests/Feature/VerifyFixOffersShortlistTest.php | Lifted blocks stay lifted; duplicate IDs | Regression L7–L12 | AdminOfferController, AdminShortlistController |
| 346 | tests/Feature/VerifyFixS7Test.php | Survey questions by id; notices paged in SQL | Regression S7 | AdminSurveyController, StudentNoticeController |
| 347 | tests/Feature/VerifyFixStudentListsTest.php | Filtered enrolled download; LIKE escaping | Regression M5/L18/L28 | AdminStudentController, Like |

### backend/tests/Feature/Phase3
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 348 | tests/Feature/Phase3/LoginLogTest.php | Every login logged with real IP; forged IP flagged | Login audit trail | LoginLogService, AdminLoginLogController |
| 349 | tests/Feature/Phase3/MentorRoleTest.php | Mentor logs in by email; only role-neutral routes | Mentor role | AuthController, role middleware |
| 350 | tests/Feature/Phase3/Phase3SettingsTest.php | Settings defaults, validation, audit; MIS secret write-only | Settings store | SettingsService |

### backend/tests/Feature/Upgrades
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 351 | tests/Feature/Upgrades/ArchiveTest.php | Placement ZIP; delete needs download, typed name, backup | Safe data purge | ArchiveService |
| 352 | tests/Feature/Upgrades/DisplayRulesTest.php | `/api/meta` and programme-branches serve shared rules | Frontend shows backend rules | EligibilityCatalogueController |
| 353 | tests/Feature/Upgrades/ErrorResponsesTest.php | All errors JSON `{message}`; no leaks | Uniform API errors | bootstrap/app.php |
| 354 | tests/Feature/Upgrades/IndexesTest.php | Phase 5 indexes exist; migration reverses | Performance indexes | index migration |
| 355 | tests/Feature/Upgrades/MailServiceTest.php | All mail via one service, logged; mail-log screen | Central mail | MailDispatchService |
| 356 | tests/Feature/Upgrades/MenuTest.php | Menus from DB; turning item off blocks its API | Configurable menus (reads frontend source) | MenuService, StaffPermissions |
| 357 | tests/Feature/Upgrades/SharedConstantsTest.php | Frontend upload limits match `config/cdc.php` | One home per constant (reads `frontend/lib/constants.js`) | config/cdc.php |
| 358 | tests/Feature/Upgrades/UploadServiceTest.php | Fixed folders, safe names, originals logged | Central uploads | FileUploadService |

### backend/tests/Feature/Security (group `security`)
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 359 | ★ tests/Feature/Security/RouteGuardTest.php | Every api route public-listed or has sanctum + active + role | Guard is middleware-only | routes/api.php |
| 360 | tests/Feature/Security/AuthenticationTest.php | Login timing, forgot-password parity, one-use verify link | Enumeration and abuse | AuthController, CompanyAuthController |
| 361 | ⚠ tests/Feature/Security/AuthorizationMatrixTest.php | Every route × every actor with real tokens | ⚠ near-copy of QA/PermissionMatrixTest | all controllers, StaffPermissions |
| 362 | tests/Feature/Security/ExistenceOracleTest.php | Foreign and missing forms give the same 404 | No tenant existence leak | CompanyJnf/Inf controllers |
| 363 | tests/Feature/Security/MassAssignmentAndLogicTest.php | Extra privileged fields ignored | Mass-assignment safety | StudentProfile/StudentApplication/CompanyForm controllers |
| 364 | tests/Feature/Security/LoginThrottleTest.php | Signed client IP; 600/min login; per-account backoff | Brute-force defence | LoginThrottleService |
| 365 | tests/Feature/Security/ApiRateLimitTest.php | Users 300/min; guests 60/min per IP | API rate limits | bootstrap/app.php limiters |
| 366 | ⚠ tests/Feature/Security/SessionTokenTest.php | Token expiry, logout revoke, frontend session lifetime | ⚠ has the one `qa-open` test (SEC-013), failing on purpose | AuthController, frontend/lib/sessionlifetime.js |
| 367 | tests/Feature/Security/HeadersTest.php | nosniff, X-Frame-Options, Referrer-Policy, no-store | Browser security headers | SecurityHeaders middleware |
| 368 | tests/Feature/Security/HeaderInjectionTest.php | CRLF in email rejected on public forms | Mail header injection | CompanyAuthController, AlumniOutreachController |
| 369 | tests/Feature/Security/ExportInjectionTest.php | Cells starting `=+-@` get an apostrophe | Formula injection | ExportService |
| 370 | tests/Feature/Security/MailAbuseTest.php | Public verify/alumni send max 1 mail per 10 min | Inbox flood defence | CompanyAuthController |
| 371 | tests/Feature/Security/PolicyDocumentTest.php | Policy link must be https | Unsafe URL defence | PolicyDocumentController |
| 372 | tests/Feature/Security/UploadTest.php | Logo refuses SVG/HTML | Stored-XSS defence | CompanyFileUploadController |
| 373 | tests/Feature/Security/SeederSecretsTest.php | CompanySeeder has no password literal | No hard-coded secrets | CompanySeeder |

### backend/tests/Feature/QA (group `qa`; spec acceptance)
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 374 | ★ tests/Feature/QA/PermissionMatrixTest.php | Every api route × every actor; rate limiters | Full permission matrix | StaffPermissions, all controllers |
| 375 | tests/Feature/QA/S0FoundationTest.php | No admin register, status lock, suspension, settings | Phase 2 base acceptance | AuthController, SettingsService |
| 376 | tests/Feature/QA/S1StudentAccountsTest.php | Student add/import, invite, login, academics | Student accounts | StudentAccountService, StudentAcademicSyncService |
| 377 | tests/Feature/QA/S2ResumesTest.php | PDF/2 MB/MIME, 8 slots, reject remark | Resume acceptance | StudentResume/AdminResume controllers |
| 378 | ★ tests/Feature/QA/S3EligibilityApplyTest.php | Float, cutoff edits, visibility, apply guards | Eligibility + apply | AdminPosting/StudentApplication controllers, EligibilityService |
| 379 | ★ tests/Feature/QA/S4PipelineTest.php | Rounds, proposals, uploads, waitlist, attendance | Pipeline acceptance | PipelineService |
| 380 | ★ tests/Feature/QA/S5ResultsBlockingTest.php | Prepare/publish results, offers, blocking matrix | Results acceptance (scans frontend source) | AdminResultController, BlockingPolicy |
| 381 | tests/Feature/QA/S6NotificationsTest.php | Emails E1–E10 reach exact recipients | Mail recipient correctness | MailDispatchService |
| 382 | tests/Feature/QA/S7EventsTest.php | Event fields, IST times, audiences | Events acceptance | AdminEventController |
| 383 | tests/Feature/QA/S8ExportsTest.php | Signed resume links, workbook contents, company columns | Exports acceptance | ExportService |
| 384 | tests/Feature/QA/S9DashboardsTest.php | Dashboard numbers match independent counts | Dashboard accuracy | AdminDashboard/AdminAnalytics controllers |
| 385 | tests/Feature/QA/S10CompanyTest.php | Company sees only own postings; IDOR sweep | Tenant isolation | CompanyPipelineController |
| 386 | ⚠ tests/Feature/QA/SAAuditCoverageTest.php | Every admin write leaves an audit row | ⚠ writes `../qa/evidence/audit_coverage.md` when run | AuditService |
| 387 | tests/Feature/QA/FixF001EnvExampleTest.php … FixF016LoginThrottleTest.php (10 files: F001, F002, F004, F005, F007, F009, F010, F011, F015, F016) | One regression per QA finding | Lock QA fixes in | EligibilityService, BlockingPolicy, PipelineService, MailDispatchService |
| 388 | tests/Feature/QA/FixD2BranchVisibilityTest.php | Drive hidden from excluded branch unless applied | Owner decision D2 | StudentPostingController, CalendarController |
| 389 | tests/Feature/QA/FixF027F035OfferGuardTest.php | No offer to a student holding one or blocked | Offer guard | AdminResultController |
| 390 | tests/Feature/QA/FixApprovedS4LeftoversTest.php | F-022/026/028/033 leftovers | QA leftovers | AdminResult/AdminBlock/AdminResume controllers |

### backend/tests/Feature/ParityVerify (verifier probes)
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 391 | ⚠ tests/Feature/ParityVerify/S0S8VerifyTest.php | Probes renames, hub, users, reports, categories | ⚠ overlaps AdminHubTest, ReportsTest, StudentCategoryTest | ReportService, SettingsService |
| 392 | ⚠ tests/Feature/ParityVerify/S1S2VerifyTest.php | Probes shortlist workspace, offer edit | ⚠ overlaps StageShortlistTest, OfferEditTest | AdminShortlistController, OfferEditService |
| 393 | ⚠ tests/Feature/ParityVerify/S3S4VerifyTest.php | Probes templates; compares to git HEAD ExportService | ⚠ skips if `git show` fails; uses `eval` | ExportService, TemplateExports |
| 394 | ⚠ tests/Feature/ParityVerify/S5S6VerifyTest.php | Probes invitations (6000-row import), job tools | ⚠ overlaps StudentInvitationTest | StudentAccountService |
| 395 | ⚠ tests/Feature/ParityVerify/S7VerifyTest.php | Probes notices, stage emails, surveys | ⚠ overlaps NoticeTest, SurveyTest | JobProfileNoticeService |
| 396 | ⚠ tests/Feature/ParityVerify/RecheckHighMediumTest.php | Recheck of fixes H1, M1–M5 | ⚠ overlaps VerifyFix* tests | ReconcileService |
| 397 | ⚠ tests/Feature/ParityVerify/RecheckLowTest.php | Recheck of fixes L1–L29 | ⚠ overlaps VerifyFix* tests | OfferEditService, StudentPostingController |

Tests that read frontend source by path: `Upgrades/SharedConstantsTest`, `Upgrades/MenuTest`, `Security/SessionTokenTest`, `QA/S5ResultsBlockingTest`. Remove or rename a frontend file → grep `backend/tests` for it.

### 4.7 Frontend (Next.js) — config, app root, guard, auth, lib, components

### frontend (root files)
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 398 | ★ package.json | Next 16, React 19, next-auth v5 beta, MUI 6, RHF + yup, react-pdf, quill; scripts | Deps; `dev`, `build`, `lint`, `test:unit`, `test:e2e`, `test:perf` | npm, playwright.config.js |
| 399 | ★ next.config.mjs | Security headers + CSP (skipped for PDFs) | Hardening; image hosts; dev origins | lib/csp.js |
| 400 | jsconfig.json | `@/*` path alias | Every `@/lib`, `@/components` import | all files |
| 401 | eslint.config.mjs | eslint-config-next core-web-vitals | `npm run lint` | eslint |
| 402 | postcss.config.mjs | Tailwind v4 PostCSS plugin | `globals.css` imports tailwind | app/globals.css |
| 403 | playwright.config.js | E2E runner on 127.0.0.1:3000; starts `npm run dev` | Smoke, portal, perf tests | tests/ |
| 404 | .gitignore | Ignores node_modules, .next, .env*, build | Keep secrets/build out of git | git |
| 405 | AGENTS.md / CLAUDE.md | Next agent warning (rewritten by `next dev`); project rules | Agent guidance | ../DECISIONS.md |

### frontend/app (root)
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 406 | ★ app/layout.jsx | Root `<html>`, metadata, wraps in ThemeRegistry | Every page renders inside it | themeregistry.jsx, globals.css |
| 407 | ★ app/themeregistry.jsx | Emotion SSR cache, NextAuth SessionProvider, MUI theme | MUI SSR without hydration mismatch; client session | lib/theme.js, next-auth/react |
| 408 | app/globals.css | Tailwind import + base colour vars | Body colours | postcss.config.mjs |
| 409 | app/page.jsx | Public landing page (~1050 lines) | Home `/` for visitors | lib/theme, /auth/login/* |
| 410 | app/error.jsx / global-error.jsx / not-found.jsx | 500 retry, root-layout failure, 404 | Crash and unknown-URL screens | shared/errorstate.jsx |
| 411 | app/forbidden/page.jsx | 403 with home and sign-out | proxy.js sends wrong-role users here | errorstate.jsx |
| 412 | app/alumni/page.jsx | Public alumni outreach form | Alumni register without login | `POST /alumni-outreach` |

### frontend (route guard, auth, API route handlers)
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 413 | ★ proxy.js | Next 16 route guard: no session → login; wrong role → `/forbidden` | Guards `/admin`, `/company`, `/student`, `/mentor`, `/auth` | auth.js `auth()` |
| 414 | ★ auth.js | NextAuth Credentials: posts to Laravel `/api/auth/login`; keeps Sanctum token in the JWT | `session.accessToken` used by every API client | lib/signedclientip, lib/sessionlifetime, lib/constants |
| 415 | ★ app/api/auth/[...nextauth]/route.js | NextAuth GET/POST handlers | `/api/auth/*` signin/session/signout | auth.js |
| 416 | app/api/proxy-pdf/route.js | Session-gated proxy for policy/signed-resume PDFs only | PDFs in iframes under the CSP | auth.js; admin/resumes, studentresumes |

### frontend/lib
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 417 | ★ lib/constants.js | `API_BASE`, `API_ORIGIN`, IST, role labels, upload limits | One source for API URL and shared values | 42 importers incl. auth.js |
| 418 | ★ lib/adminapi.js | `adminApi` JSON fetch with Bearer; `adminDownload` | Every admin API call | getSession, signoutonunauthorized, apierror; 89 importers |
| 419 | ★ lib/studentapi.js | `studentApi`/`studentUpload`/`studentBlobUrl`; suspended/expired events | Every student API call | apierror; studentshell |
| 420 | ★ lib/companyapi.js | `companyApi` Bearer fetch; `companyLogoUpload` | Every recruiter API call | 11 importers |
| 421 | lib/adminupload.js | Admin multipart upload; protected file → object URL | Admin uploads, photos, PDFs | 14 importers |
| 422 | lib/companydownload.js / companyupload.js | Company blob download; company multipart upload | Company Excel in/out | company/postings/[id], proposaluploaddialog |
| 423 | lib/apierror.js | One Error shape with status/payload | Same errors in all clients | all *api libs, tests-unit |
| 424 | lib/signoutonunauthorized.js | On 401, sign out once to the portal login | Dead token ends session | admin/company api libs |
| 425 | lib/signedclientip.js | HMAC-signed client IP headers (server only) | Laravel limits/logs per real user | auth.js, api/proxy-pdf |
| 426 | lib/sessionlifetime.js | 7-day token lifetime + expiry check | Session ends with Sanctum token | auth.js |
| 427 | lib/safecallbackurl.js | Same-site-only post-login redirect | Open-redirect guard | login pages |
| 428 | lib/csp.js | Builds the CSP string | Security header | next.config.mjs |
| 429 | ★ lib/access.jsx | AccessProvider/useAccess; page → permission map; `GET /admin/me/access` | Hides admin UI staff cannot use | adminshell, permissiongrid |
| 430 | ★ lib/usemenu.js | Hook: `GET /menu`; sections + turned-off pages | Sidebar per role | 4 shells, menugate, accessgate |
| 431 | lib/menuicons.js | Menu icon key → MUI icon | Menu items carry icon keys | usemenu, admin/menus |
| 432 | lib/usemeta.js | Hook: `GET /meta` (offer categories, block labels) | Backend-owned display rules | floatdialog, overviewtab, results |
| 433 | lib/usecatalogue.js | Hook: `GET /programme-branches` | Programme/branch dropdowns | 15 importers |
| 434 | ★ lib/format.js | IST dates, money, titleCase, status labels | Same display everywhere | 67 importers |
| 435 | ★ lib/theme.js | MUI theme from tokens; `brand` colours | Look of every page | fonts.js, themeregistry |
| 436 | lib/fonts.js | Self-hosted Inter | No external font host | lib/theme.js |
| 437 | lib/branding.js | Fetch `/branding` once; logo update event | Same name/logo in all shells | 4 shells, admin/settings |
| 438 | lib/backnavigation.js | Tracks visited pages; smart Back | Back goes to previous portal page | appshell, pageheader |
| 439 | lib/academicextras.js | Academic extra fields + labels | Extras on profile | student/profile, admin/students/[id] |
| 440 | lib/greeting.js | Good morning/afternoon (IST) | Admin dashboard greeting | app/admin/page.jsx |
| 441 | lib/initials.js | Two-letter avatar initials | Shell avatars | 4 shells |
| 442 | lib/plaintext.js | HTML → plain text with line breaks | Never render raw HTML | notices, surveys |
| 443 | lib/polyfill.js | Server stub for DOMMatrix | react-pdf SSR crash guard | pdfviewer |
| 444 | lib/recentplacements.js | localStorage "recently visited" placements | Admin convenience | placement-cycles pages |
| 445 | lib/statuscolors.js / statusicon.jsx | Status → colour; status → icon | Same chip look everywhere | 10+ importers |
| 446 | lib/studentfilters.js | Student filters ↔ URL query | Students list + enrolled list | admin/students, studentfilterpanel |

### frontend/components/shared
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 447 | ★ components/shared/appshell.jsx | Sidebar + topbar layout | One shell for 4 roles | brandlogo, backnavigation; role shells |
| 448 | ★ components/shared/menugate.jsx | Blocks pages a super admin turned off | Menu-based page gating | errorstate; role shells |
| 449 | ★ components/shared/pageheader.jsx | Back link, title, actions | Header of every page | 36 importers |
| 450 | components/shared/errorstate.jsx | 404/403/500 screen | One error look | error pages, menugate |
| 451 | components/shared/brandlogo.jsx | Uploaded logo or badge fallback | Shell and settings logo | appshell |
| 452 | components/shared/shellfooter.jsx | Credit line | Footer in shells | 4 shells |
| 453 | components/shared/stattile.jsx | Dashboard number tile | KPI tiles | admin/page |
| 454 | components/shared/eventcard.jsx | Read-only event card | Events for students and companies | student/events, company/postings |
| 455 | components/shared/monthcalendar.jsx | Month calendar in IST with overrides | Calendar for 3 roles | calendar pages |
| 456 | components/shared/matchreport.jsx | Roll-list match report | Preview before saving uploads | bulkshortlist, attendance, proposal dialogs |
| 457 | components/shared/postingpreview.jsx | Read-only JNF/INF preview for students | Student sees company details | student/postings/[id] |
| 458 | components/shared/surveyform.jsx | Survey answer/preview form | Student answers, admin preview | surveys/[id] pages |
| 459 | components/shared/blockingrules.jsx | Static blocking rules text | Shown when publishing results | postings/[id]/results |
| 460 | components/shared/verifiedbadge.jsx | Verified / pending badge | Verification status | profile pages |

### frontend/components/student
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 461 | ★ components/student/studentshell.jsx | Student shell: menu, logout, bell, suspended/expired | Student portal frame | `/auth/logout`, `/auth/notifications`, `/menu` |
| 462 | ★ components/student/postingcard.jsx | Job card; `countdown`, `compensationText` | Job list and dashboard cards | student/postings, student/page |
| 463 | ★ components/student/applypanel.jsx | Apply, change resume/answers, withdraw | Student application action | `POST /student/postings/{id}/apply`, withdraw |
| 464 | components/student/roundtrail.jsx | Eligible → Applied → rounds → Final stepper (published only) | Progress per job | student/page, postings/[id], applications |
| 465 | components/student/jobprofilenotice.jsx | "Open for applications" notice card | Notice detail, no raw HTML | student/notices, notifications |
| 466 | components/student/spoccontacts.jsx | SPOC contacts for a job | Student contact for company | student/postings/[id] |

### frontend/components/company, mentor, auth
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 467 | ★ components/company/companyshell.jsx | Recruiter shell: menu, logout | Company portal frame | `/auth/logout`, `/menu` |
| 468 | ★ components/company/formpages.jsx | JNF/INF New/Edit/Details page bodies | One code path for both kinds | companyformpro, kindpreview; 6 company pages |
| 469 | components/company/proposaluploaddialog.jsx | Upload decision sheet or proposal Excel | Company shortlist by sheet | company pipeline routes; matchreport |
| 470 | components/mentor/mentorshell.jsx | Mentor shell; own inline fetch | Mentor portal frame | `/menu`, `/auth/logout` |
| 471 | components/auth/setpasswordform.jsx | Invitation set-password form | First password for students/staff | `POST /auth/reset-password` |

### frontend/components/admin
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 472 | ★ components/admin/adminshell.jsx | Admin shell + AccessProvider, AccessGate, MenuGate, search | Admin portal frame | access.jsx, studentsearch; app/admin/layout |
| 473 | ★ components/admin/floatdialog.jsx | Float a posting: cycle, window, preview, questions, announce | Admin opens a job to students | `/admin/postings`, `/preview-eligibility` |
| 474 | ★ components/admin/formreview.jsx | JNF/INF review: status, notes, remarks, edit, float | Admin accepts company forms | `/admin/{kind}s/{id}/*`; floatdialog |
| 475 | components/admin/formqueue.jsx | JNF/INF queue with filters, CSV | Review queue | `/admin/{kind}s` |
| 476 | components/admin/acceptedformsgrid.jsx | Accepted forms cards; publish or duplicate | Start a posting from a form | `/admin/form-builder/*`; floatdialog |
| 477 | components/admin/companyformspreview.jsx | Read-only company form preview | Check before posting | formpreview; postings/new |
| 478 | components/admin/editeligibilitydialog.jsx | Edit posting eligibility with preview | Change who can apply | `/admin/postings/{id}/eligibility` |
| 479 | components/admin/questionbuilder.jsx | Edit apply questions; `cleanQuestions` | Custom questions | floatdialog, questionstab |
| 480 | components/admin/offerdialogs.jsx | Edit/revoke offer, upload CTCs | Offer corrections | `/admin/offers/*` |
| 481 | components/admin/proposalslist.jsx | Company proposals: approve/reject | Shortlist intake | `/admin/proposals*` |
| 482 | components/admin/pendingrequestsbanner.jsx | Pending resume-review banner | Nudge to the resume queue | `/admin/students/pending-requests` |
| 483 | components/admin/emailstudentsswitch.jsx | "Email students" toggle | Opt-out on every mailing action | 13 importers |
| 484 | components/admin/templatedownloadbutton.jsx | Default or custom-template Excel download | Custom column exports | 7 importers |
| 485 | components/admin/exceltemplatelibrary.jsx | CRUD Excel column layouts | Custom export templates | `/admin/export-templates*` |
| 486 | components/admin/spreadsheetimportdialog.jsx | Upload xlsx/csv, dry run, run, report | Bulk student import | admin/students |
| 487 | components/admin/studentformdialog.jsx | Create/edit student | Manual student records | `/admin/students*` |
| 488 | components/admin/studentfilterpanel.jsx | Filter drawer | Student list filters | lib/studentfilters |
| 489 | components/admin/studentquickview.jsx | Student summary drawer | Peek from lists | 7 importers |
| 490 | ⚠ components/admin/studentsearch.jsx | Top-bar student search | Jump to a student | adminshell. ⚠ exports its own `initials` (duplicate of lib/initials.js) |
| 491 | components/admin/studentblockspanel.jsx | List/add/lift blocks | Debar and block handling | `/admin/blocks*` |
| 492 | components/admin/studentcategorypicker.jsx | Pick allowed categories | Eligibility by category | floatdialog, editeligibilitydialog |
| 493 | components/admin/allowedprogrammesdialog.jsx | Cycle's allowed programmes/batches | Cycle audience | placement-cycles/[id] |
| 494 | components/admin/cyclepostings.jsx | Postings of one cycle | Cycle Postings tab | placement-cycles/[id] |
| 495 | components/admin/cyclerulescard.jsx | Cycle rules from API | Offer/blocking rules shown | placement-cycles/[id] |
| 496 | components/admin/cycletracker.jsx | Stage per company in a cycle | Tracker tab | `/admin/placement-cycles/{id}/tracker` |
| 497 | components/admin/branchmanager.jsx | Custom branches; built-in on/off | Catalogue admin | `/admin/programme-branches*` |
| 498 | components/admin/companyhistorypanel.jsx | Company history, contacts, change log | Company page tab | `/admin/companies/{id}/*` |
| 499 | components/admin/phase3settings.jsx | Settings tabs: reminders, rules, login log, MIS API | Admin hub sections | `/admin/settings*` |
| 500 | components/admin/usersdirectory.jsx | Staff list, edit, access | Manage staff | `/admin/manage-admins*` |

### frontend/components/admin/access, engagement, student
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 501 | ★ components/admin/access/accessgate.jsx | Blocks pages without permission; forces new-staff profile | Staff page guard | access.jsx, usemenu |
| 502 | components/admin/access/adduserdialog.jsx | Add staff: name, email, role | Invite staff | `/admin/manage-admins` |
| 503 | components/admin/access/permissiongrid.jsx | Permission catalogue as level pickers | Role/user permission editing | access.jsx |
| 504 | components/admin/access/rolestab.jsx | Build roles, assign people | Super-admin role management | `/admin/roles*` |
| 505 | components/admin/access/useraccesspanel.jsx | Role, department limit, turn off, transfer | Per-user access | `/admin/manage-admins/{id}/*` |
| 506 | components/admin/engagement/audiencepicker.jsx | Audience groups + preview count | Target students | `/admin/audiences/preview` |
| 507 | components/admin/engagement/confirmdialog.jsx | Confirm dialog | Safe destructive actions | 6 importers |
| 508 | components/admin/engagement/noticecomposer.jsx | Create/edit/publish notice | Student notices | `/admin/notices*` |
| 509 | components/admin/engagement/stageemaildialog.jsx | Mail a stage's students | Stage communication | `…/rounds/{r}/email` |
| 510 | components/admin/engagement/surveylabels.js | Survey labels | Survey wording | survey pages |
| 511 | components/admin/student/studentcategorychips.jsx | Student's categories | Profile display | students/[id] |
| 512 | components/admin/student/studentnotes.jsx | Admin-only notes | Internal remarks | students/[id] |
| 513 | components/admin/student/studentplacements.jsx | Enrolment, placed, applications per cycle | Placement history | students/[id] |
| 514 | components/admin/student/studentresumes.jsx | Resumes with verify + preview | Resume verification | `/admin/resumes/*`, proxy-pdf |
| 515 | components/admin/student/studentverification.jsx | Accept/reject changed fields | Profile verification | verifiedbadge |

### frontend/components/admin/posting
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 516 | ★ components/admin/posting/overviewtab.jsx | Open/close/reopen/cancel, send applicant list | Main posting controls | `/admin/postings/{id}/*`; processstatuscard |
| 517 | ★ components/admin/posting/pipelinetab.jsx | All-stages grid; overall status per student | Track the process | bulkshortlist, attendance dialogs |
| 518 | ★ components/admin/posting/roundstab.jsx | CRUD/reorder rounds | Define stages | `/admin/postings/{id}/rounds*` |
| 519 | components/admin/posting/applicantstab.jsx | Applicants with flags | Who applied | proxy-pdf, studentquickview |
| 520 | components/admin/posting/eligibletab.jsx | Eligible students, applied or not | Find non-applicants | templatedownloadbutton |
| 521 | components/admin/posting/announcementfields.jsx | Notify channel/audience fields | Float/announce notices | floatdialog, overviewtab |
| 522 | components/admin/posting/bulkshortlistdialog.jsx | Paste/upload roll list, match, save | Bulk stage results | `…/rounds/{r}/results`; matchreport |
| 523 | components/admin/posting/attendanceuploaddialog.jsx | Attendance template/upload/preview | Stage attendance | `…/rounds/{r}/attendance*` |
| 524 | components/admin/posting/reconciledialog.jsx | Fix now-ineligible stage members | Eligibility drift | `…/rounds/{r}/reconcile*` |
| 525 | components/admin/posting/processstatuscard.jsx | Stage progress card | Process overview | overviewtab |
| 526 | components/admin/posting/activitytab.jsx | Timeline from audit log | History | `…/activity` |
| 527 | components/admin/posting/communicationtab.jsx | Posting mail log | Proof of communication | `…/communications` |
| 528 | components/admin/posting/documentstab.jsx | Upload/list JD PDFs | Student-downloadable docs | `…/documents` |
| 529 | components/admin/posting/questionstab.jsx | Edit apply questions after float | Questions | questionbuilder |
| 530 | components/admin/posting/removefromprocess.jsx | End an application | Placed-elsewhere protocol | `…/remove-from-process` |
| 531 | components/admin/posting/spoctab.jsx | Pick SPOCs, mail HR details | SPOC assignment | `…/spocs` |

### frontend/components/forms
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 532 | ★ components/forms/companyformpro.jsx | JNF/INF multi-step wizard (~1400 lines, RHF + yup) | Company form entry | forms/shared; formpages, admin/postings/new |
| 533 | components/forms/shared/index.js | Barrel re-export + `stripHtml` | Single import path | ~15 importers |
| 534 | ★ components/forms/shared/eligibilitygrid.jsx | Programme/branch eligibility grid | Who can apply | companyformpro, editeligibilitydialog, branchmanager |
| 535 | ★ components/forms/shared/formpreview.jsx | JnfPreview/InfPreview read-only | Review/preview forms | kindpreview, formreview, postingpreview |
| 536 | components/forms/shared/kindpreview.jsx | JNF vs INF preview props | Kind-aware preview | formreview, formpages |
| 537 | components/forms/shared/declarationchecklist.jsx | Policy docs to accept + signatory | Declaration step | `{prefix}/policy-documents`; pdfviewer |
| 538 | components/forms/shared/salarygrid.jsx / stipendgrid.jsx | CTC grid; stipend grid per programme | JNF salary, INF stipend | currencyselector |
| 539 | components/forms/shared/currencyselector.jsx | Currency picker + symbol | Salary currency | salary/stipend grids |
| 540 | components/forms/shared/selectionprocessbuilder.jsx | Build selection rounds | Hiring process (becomes posting_rounds) | formreview |
| 541 | components/forms/shared/formsection.jsx | Titled section wrapper | Form layout | companyformpro |
| 542 | components/forms/shared/graduatingbatchdialog.jsx | Pick graduating batch | Batch selection | companyformpro |
| 543 | components/forms/shared/pdfviewer.jsx | react-pdf viewer | Inline policy PDFs | lib/polyfill |
| 544 | components/forms/shared/phoneinputpro.jsx | Country-code phone input | Valid phones | alumni, company register/profile |
| 545 | components/forms/shared/richtexteditor.jsx | Quill editor | Descriptions, notices | many pages |
| 546 | components/forms/shared/sectorautocomplete.jsx | Sector dropdown with Other | Company sector | register, profile, wizard |
| 547 | components/forms/shared/skillstaginput.jsx | Skills chip input | Required skills | companyformpro |

### 4.8 Frontend — pages per role, then tests

### frontend/app/auth
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 548 | ★ app/auth/login/page.jsx | Reads `callbackUrl`, redirects to the right role login | Single `/auth/login` entry used by proxy.js | lib/safecallbackurl |
| 549 | ★ app/auth/login/[type]/page.jsx | Role login form (email or roll no) + inline forgot-password | Sign-in for all four roles | `signIn("credentials")` → auth.js → `POST /auth/login`; `POST /auth/forgot-password` |
| 550 | ⚠ app/auth/forgot-password/page.jsx | Standalone forgot-password form | ⚠ nothing links to it; the login page has the same dialog inline | `POST /auth/forgot-password` |
| 551 | app/auth/reset-password/page.jsx | New password from reset-link token | Landing page of the reset mail | `POST /auth/reset-password` |
| 552 | app/auth/staff/set-password/page.jsx | Staff first password, then admin login | Landing of staff invite mail | setpasswordform |
| 553 | app/auth/student/set-password/page.jsx | Student first password, then roll-no login | Landing of student invite mail | setpasswordform |

### frontend/app/student
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 554 | ★ app/student/layout.jsx | Wraps student pages in StudentShell | Sidebar, menu gate, expiry banners | studentshell |
| 555 | app/student/page.jsx | Dashboard: open postings, recent applications | Home after login | postingcard, roundtrail; `GET /student/dashboard` |
| 556 | ★ app/student/postings/page.jsx | Job board with filters + per-placement progress line | Find drives; see own progress | postingcard; `GET /student/postings` |
| 557 | ★ app/student/postings/[id]/page.jsx | Posting detail, documents, SPOCs, apply/withdraw | Apply flow starts here | applypanel, postingpreview, roundtrail; `GET /student/postings/{id}` |
| 558 | ★ app/student/applications/page.jsx | Applications with round trail and offer chip | Track outcome of each | roundtrail; `GET /student/applications` |
| 559 | app/student/profile/page.jsx | Profile + photo; edits wait for CDC verify | Data used for eligibility | verifiedbadge; `/student/profile` |
| 560 | app/student/resumes/page.jsx | Upload, preview, delete resumes | Resume needed to apply | `/student/resumes*` |
| 561 | app/student/calendar/page.jsx | Deadlines, stages, events, own entries | Personal schedule | monthcalendar; `/student/calendar`, `/calendar/*` |
| 562 | app/student/events/page.jsx | Campus events | Talks and PPTs | eventcard; `/student/events` |
| 563 | app/student/notices/page.jsx | Paged notices, unread dot, attachments | CDC broadcasts | jobprofilenotice; `/student/notices*` |
| 564 | app/student/notifications/page.jsx | Personal notifications, mark read | Shortlist/result alerts | `/auth/notifications*` |
| 565 | app/student/spoc/page.jsx | Drives the student is SPOC for | SCPT coordinator view | `/student/spoc` |
| 566 | app/student/surveys/page.jsx | Surveys to answer | Entry to surveys | `/student/surveys` |
| 567 | app/student/surveys/[id]/page.jsx | Fill/submit survey, file answers | Collect responses | surveyform; `/student/surveys/{id}*` |

### frontend/app/company
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 568 | ★ app/company/layout.jsx | Wraps company pages in CompanyShell | Recruiter frame | companyshell |
| 569 | app/company/page.jsx | Dashboard: JNF/INF counts | Home after login | `/company/dashboard` |
| 570 | app/company/register/page.jsx | Signup wizard with email verification polling | Public recruiter onboarding | `/auth/company/*` |
| 571 | app/company/profile/page.jsx | Edit profile and HR contacts | Company details on forms | `/company/profile` |
| 572 | app/company/submissions/page.jsx | Own JNFs and INFs with status | Track forms | `/company/jnfs`, `/company/infs` |
| 573 | ★ app/company/jnf/new/page.jsx · jnf/[id]/page.jsx · jnf/[id]/edit/page.jsx | New / view / edit a JNF | Job Notification Form | formpages, companyformpro; `/company/jnfs*` |
| 574 | ★ app/company/inf/new/page.jsx · inf/[id]/page.jsx · inf/[id]/edit/page.jsx | New / view / edit an INF | Internship Notification Form | formpages; `/company/infs*` |
| 575 | app/company/postings/page.jsx | Live drives + company events | Recruiter sees floated drives | eventcard; `/company/postings`, `/company/events` |
| 576 | app/company/postings/[id]/page.jsx | Applicants, rounds, proposals, offers export | Company shortlists per round | proposaluploaddialog; `/company/postings/{id}/*` |
| 577 | app/company/calendar/page.jsx | Recruiter calendar | Personal schedule | monthcalendar |
| 578 | app/company/notifications/page.jsx | Notifications, mark read | Form status alerts | `/auth/notifications*` |

### frontend/app/admin — layout, dashboard
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 579 | ★ app/admin/layout.jsx | Wraps admin pages in AdminShell | Sidebar, access gate, search, bell | adminshell |
| 580 | ★ app/admin/page.jsx | Dashboard: tiles, pending forms, pending requests | Admin home | stattile, pendingrequestsbanner; `/admin/dashboard` |
| 581 | app/admin/analytics/page.jsx | Placement analytics overall/per cycle | Placement % and stats | `/admin/dashboard/overview`, `/cycle/{id}` |
| 582 | app/admin/calendar/page.jsx | Admin calendar | Deadlines, stages, events | monthcalendar; `/admin/calendar` |

### frontend/app/admin — students
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 583 | ★ app/admin/students/page.jsx | Student list with URL filters, import, add, suspend | Main student table | studentfilterpanel, spreadsheetimportdialog; `/admin/students` |
| 584 | ★ app/admin/students/[id]/page.jsx | One student: profile, verification, resumes, placements, notes, blocks | View/edit one student | components/admin/student/*; `/admin/students/{id}` |
| 585 | app/admin/students/invitations/page.jsx | Invitation status; bulk resend/revoke | Onboard accounts | `/admin/students/invitations*` |
| 586 | app/admin/student-categories/page.jsx | Category CRUD + members | Category eligibility | `/admin/student-categories*` |
| 587 | app/admin/resumes/page.jsx | Resume verification queue | CDC verifies resumes | `/admin/resumes*` |
| 588 | app/admin/scpt/page.jsx | Coordinators per cycle | SPOC pool | `/admin/scpt*` |

### frontend/app/admin — companies and forms
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 589 | app/admin/companies/page.jsx | Company list | Find a company | `/admin/companies` |
| 590 | app/admin/companies/[id]/page.jsx | Company detail + History tab | One company | companyhistorypanel |
| 591 | app/admin/company-history/page.jsx | Year-wise company history + export | Past recruiters | `/admin/company-history*` |
| 592 | ★ app/admin/jnfs/page.jsx · infs/page.jsx | FormQueue kind=jnf / inf | Review queues | formqueue |
| 593 | ★ app/admin/jnfs/[id]/page.jsx · infs/[id]/page.jsx | FormReview kind=jnf / inf | Review, accept, float | formreview, floatdialog |
| 594 | app/admin/proposals/page.jsx | Company proposals list | Approve into draft results | proposalslist |
| 595 | app/admin/alumni-outreach/page.jsx | Alumni submissions | Leads from public form | `/admin/alumni-outreach` |
| 596 | app/admin/policy-documents/page.jsx | Policy documents CRUD | Policies on company forms | `/admin/policy-documents*` |

### frontend/app/admin — cycles, postings, results
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 597 | app/admin/placement-cycles/page.jsx | List/create/publish/close cycles | Container for postings + enrolment | `/admin/placement-cycles*` |
| 598 | app/admin/placement-cycles/[id]/page.jsx | Cycle tabs: overview, enrolled, job profiles, tracker, blocks | Run one placement | cyclepostings, cycletracker, studentblockspanel |
| 599 | app/admin/postings/page.jsx | Job profiles by cycle | Find a posting | `/admin/postings` |
| 600 | app/admin/postings/new/page.jsx | Add New Job: pick form/company, wizard | Admin-made job | companyformpro, acceptedformsgrid |
| 601 | ★ app/admin/postings/[id]/page.jsx | Posting tabs: overview, applicants, eligible, rounds, pipeline, docs, SPOC | Hub for one job profile | components/admin/posting/* |
| 602 | ★ app/admin/postings/[id]/rounds/[roundId]/page.jsx | One stage: shortlist, results, attendance, reconcile, publish | Per-round outcomes | bulkshortlistdialog, reconciledialog; `…/rounds/{r}/*` |
| 603 | ★ app/admin/postings/[id]/results/page.jsx | Final selections, offers, publish | Final outcome + offers | offerdialogs, blockingrules; `…/results/prepare`, `…/results/publish` |
| 604 | app/admin/reports/page.jsx | Pick cycle + report, download | Placement reports | `/admin/reports` |

Offers and blocks have no own page: offers live on `postings/[id]/results`, blocks on the cycle and student pages.

### frontend/app/admin — engagement
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 605 | app/admin/notices/page.jsx | Compose/publish/delete notices | Student broadcasts | noticecomposer |
| 606 | app/admin/surveys/page.jsx | Survey list: create, clone, archive | Survey entry | `/admin/surveys*` |
| 607 | app/admin/surveys/[id]/page.jsx | Survey builder: questions, audience, publish | Build surveys | surveyform, audiencepicker |
| 608 | app/admin/surveys/[id]/report/page.jsx | Responses, non-responders, export | Survey results | `/admin/surveys/{id}/report` |
| 609 | app/admin/events/page.jsx | Campus events CRUD + publish | Talks and PPTs | `/admin/events*` |
| 610 | app/admin/notifications/page.jsx | Admin notifications | Bell list | `/auth/notifications*` |

### frontend/app/admin — settings, access, logs, archive
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 611 | app/admin/settings/page.jsx | Hub tabs: settings, logo, users, branches, templates, Phase 3 | Portal config in one place | usersdirectory, branchmanager, phase3settings |
| 612 | app/admin/users/page.jsx | Users and Roles tabs (super admin) | Staff accounts and roles | usersdirectory, rolestab |
| 613 | ⚠ app/admin/manage-admins/page.jsx | Redirects to `/admin/users` | ⚠ legacy URL stub; no links | next/navigation |
| 614 | ⚠ app/admin/programme-branches/page.jsx | Redirects to settings branch tab | ⚠ legacy URL stub; no links | next/navigation |
| 615 | app/admin/menus/page.jsx | Turn menu items on/off | Hide pages per portal | `/admin/menus*` |
| 616 | app/admin/excel-templates/page.jsx · [id]/page.jsx | Template list; edit one template | Custom Excel layouts | `/admin/export-templates*` |
| 617 | app/admin/login-logs/page.jsx | Sign-in log + export | Login audit | `/admin/login-logs*` |
| 618 | app/admin/mail-logs/page.jsx | Sent-mail log | Delivery check | `/admin/mail-logs` |
| 619 | app/admin/audit-logs/page.jsx | Admin change log | Accountability | `/admin/audit-logs` |
| 620 | app/admin/uploads/page.jsx | Uploaded files + download | Recover originals | `/admin/uploads*` |
| 621 | app/admin/archive/page.jsx | Create ZIP, download, purge | Year-end export and cleanup | `/admin/archives*` |

### frontend/app/mentor
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 622 | app/mentor/layout.jsx | Wraps mentor pages in MentorShell | Mentor frame | mentorshell |
| 623 | app/mentor/page.jsx | Placeholder with signed-in name | Mentor features not built yet | useSession; no API |

### frontend/tests, tests-unit
| # | path | what it do | why need | talks to |
|---|---|---|---|---|
| 624 | tests/e2e/smoke.spec.js | Home, login, register render; no CSP violations | Fast smoke | `/`, `/auth/login` |
| 625 | tests/e2e/shell-nav.spec.js | Every role's sidebar links open | Shell navigation | role shells, `/api/menu` |
| 626 | tests/e2e/student-portal.spec.js | Student login, browse postings, apps, calendar, profile | Student flow | `/student/*` |
| 627 | tests/e2e/company-forms.spec.js | Company submits JNF; admin sends back/accepts/rejects | Form lifecycle | `/company/jnf/*`, `/admin/jnfs/*` |
| 628 | tests/performance/navigation.perf.spec.js | Navigation timing per route vs baseline | Page-load regressions | `npm run test:perf` |
| 629 | tests-unit/apierror.test.mjs | apiError message/status fallback | Error shape | lib/apierror.js |
| 630 | tests-unit/csp.test.mjs | CSP builder | Header correctness | lib/csp.js |
| 631 | tests-unit/safecallbackurl.test.mjs | Same-origin callback filter | Open-redirect guard | lib/safecallbackurl.js |
| 632 | tests-unit/sessionlifetime.test.mjs | 7-day session expiry | Session ends with token | lib/sessionlifetime.js |

## 5. Four flows, traced file by file

Line numbers are from `main` at `b2810b6`. They drift as code changes; search for the method name if a line moved.

### a. Login (student and admin/staff)

1. `frontend/proxy.js:16-21`: a signed-out visit to `/student/*` or `/admin/*` redirects to `/auth/login/student` or `/auth/login` (with `callbackUrl`).
2. `frontend/app/auth/login/page.jsx:17-25`: `/auth/login` picks `/auth/login/{admin|student|mentor|recruiter}` from `callbackUrl`.
3. `frontend/app/auth/login/[type]/page.jsx:181-186`: the form calls `signIn("credentials", {rollNo|email, password, loginType, redirect:false})`.
4. `frontend/auth.js:59-76`: the Credentials `authorize` (server side) posts to `${API_ORIGIN}/api/auth/login` with the roll no or email, a signed client IP and the user-agent.
5. `backend/routes/api.php:68`: `POST /auth/login` has only `throttle:login-ip` and goes to `AuthController@login`.
6. `AuthController.php:34-41`: validates `email|roll_no` and `password`.
7. `AuthController.php:44-53`: `LoginThrottleService` backs off per account. A throttled login gets 429 and a `LoginLogService::record` row. Tables: cache, `login_logs`.
8. `AuthController.php:55, 227-240`: `resolveLoginUser` maps a roll no to `student_profiles` and then to the user; otherwise it looks up `users` by email. Tables: `users`, `student_profiles`.
9. `AuthController.php:59-70`: a dummy hash keeps the timing the same. A bad password records a failure and answers 422 "Invalid credentials." Table: `login_logs`.
10. `AuthController.php:74-80`: an inactive user gets 403 (suspended).
11. `AuthController.php:82-89`: `$user->createToken('auth-token')` (Sanctum) logs the success and returns `{token, user}`. Tables: `personal_access_tokens`, `login_logs`.
12. `frontend/auth.js:89-112`: if `loginType` does not match `user.role`, it throws `AdminOnly`/`StudentOnly` errors. Otherwise it returns `{role, isSuperAdmin, companyId, rollNo, accessToken}`.
13. `frontend/auth.js:117-146`: the `jwt` callback stores the token and `accessTokenIssuedAt`. The `session` callback exposes `session.accessToken` and `user.role`. Storage: the NextAuth JWT cookie.
14. `login/[type]/page.jsx:204-222`: calls `getSession()`, then `router.replace(safeCallbackUrl(...))` to the role's home.
15. `frontend/proxy.js:24-43`: the role gate on `/admin`, `/company`, `/student`, `/mentor`. A wrong role goes to `/forbidden`. A signed-in user who opens `/auth` goes to their role's home.
16. `app/student/layout.jsx`, `app/admin/layout.jsx`, `components/student/studentshell.jsx:34` and `components/admin/adminshell.jsx:47` load the menu with `useMenu(studentApi|adminApi)`.
17. `lib/usemenu.js:23` and `lib/studentapi.js:20-36` (`adminapi.js` is the same) call `GET /menu` with `Authorization: Bearer ${session.accessToken}`.
18. `api.php:108`: `GET /menu` runs under `auth:sanctum` and `active`. `MenuController@mine` calls `MenuService::forUser`, which returns the enabled items for the role, filtered by staff permission. Table: `menu_items`.
19. Middleware on every later API call:
    - `EnsureUserIsActive` (403 if suspended);
    - `RoleMiddleware` (403 for a wrong role);
    - admin only: `EnsureStaffPermission` (super admins skip it; checks `StaffPermissions::ruleFor` and `StaffAccessService::can`; answers 404 outside the department limit);
    - `EnsureMenuEnabled` (403 "turned off by the CDC").
20. On failure: `studentapi.js:11-18` fires session-expired or suspended events for 401, 419 and 403. `adminapi.js:26` calls `lib/signoutonunauthorized.js`, which signs out to `/auth/login/admin?reason=expired`.

Path: `login/[type]/page.jsx → signIn → auth.js authorize → POST /api/auth/login → AuthController@login → users/student_profiles → createToken (personal_access_tokens) → JWT cookie → proxy.js → RoleShell → usemenu.js → GET /api/menu → MenuService → menu_items`

### b. Admin floats a job posting → students notified

1. `components/admin/acceptedformsgrid.jsx:141` and `components/admin/formreview.jsx:858` show `<FloatDialog>` for an accepted JNF/INF.
2. `components/admin/floatdialog.jsx:76, 89` load any existing posting (`GET /admin/postings/for-form`) and the cycles (`GET /admin/placement-cycles`).
3. `floatdialog.jsx:110`: live preview with `GET /admin/postings/preview-eligibility`. `AdminPostingController@previewEligibility` counts `EligibilityService::eligibleStudentsQuery()` on an unsaved posting.
4. `floatdialog.jsx:157-172`: `POST /admin/postings` with `{form_type, form_id, placement_cycle_id, offer_type, application_deadline, questions, announcement, scheduled_open_at?}`.
5. `api.php:117, 194`: the group `auth:sanctum, active, role:admin, staff, menu` sends it to `AdminPostingController@store`.
6. `AdminPostingController.php:147-164`: validates and normalises the announcement with `JobProfileAnnouncementService::normalise`.
7. `:166-200`: the form must be `accepted` and not yet floated. The cycle must be open, and the offer type must fit the cycle type. Tables: `jnfs` or `infs`, `placement_cycles`.
8. `:206-231`: in one `DB::transaction`, `JobPosting::create` sets status `open`, `eligibility_snapshot` (from `form_data`), `hr_snapshot` and `floated_by/at`. Table: `job_postings`.
9. `:228, 829-857`: `copyRounds` turns the form's selection rounds into `posting_rounds`. The first is `ongoing`, the rest `pending`, and the last has `is_final`.
10. `:229, 866-891`: `syncQuestions` saves the apply-time questions. Table: `posting_questions`.
11. `:232-235`: a unique-key error answers 422 "already opened".
12. `:239-251`: `AuditService::log('posting.float')`. Table: `audit_logs`.
13. `:253-258`: a scheduled opening returns 201 now. `routes/console.php` `placement:open-scheduled` (every minute) opens it later and sends the same notices.
14. `:260, 795-805`: `dispatchFloatMails` runs `SendPostingFloatedMails`, at once or queued, as `MailDispatchService::mode()` says.
15. `app/Jobs/SendPostingFloatedMails.php:48-99`: builds the audience; by default it is the eligible set.
    - `EligibilityService.php:195-245` makes that set: active user, active enrolment, no blocking `placement_blocks`, the gender/category/10th/12th rules, and the programme-branch matrix.
    - It skips students already notified, sends `PostingFloatedMail` or `BroadcastMail`, and calls `MailDispatchService::sendBulk` per chunk.
16. `MailDispatchService.php:108-157`: sends BCC batches within the `MailQuotaService` cap and writes one `email_logs` row per student.
17. `SendPostingFloatedMails.php:100-107`: audits `posting.notify` with the student ids, which stops later runs from mailing them twice.
18. `AdminPostingController.php:261` calls `JobProfileNoticeService.php:34-85`, which publishes or refreshes the job's notice. Tables: `notices`, `notice_audiences`.
19. `:262` calls `JobProfileStudentNotifier.php:32-62`, which sends a bell notice through `PortalNotificationService::notifyStudents` to eligible students who have not applied, once per job. Table: `notifications`.
20. The student sees it: `app/student/postings/page.jsx` calls `GET /student/postings`, and `StudentPostingController@index` builds the list:
    - `visibleQuery`: postings in the student's cycles, not cancelled, already `released()`;
    - `shownTo` hides a job whose branches leave the student out, unless they already applied;
    - each card gets `EligibilityService::check` and `PostingPresenter::card` + `application`;
    - the `progress` line above the list comes from the same request.

Path: `floatdialog.jsx → lib/adminapi.js → POST /api/admin/postings → AdminPostingController@store → job_postings + posting_rounds + posting_questions + audit_logs → SendPostingFloatedMails → EligibilityService + MailDispatchService → email_logs; JobProfileNoticeService → notices; JobProfileStudentNotifier → notifications → student/postings/page.jsx`

### c. Student applies → eligibility check → application saved

1. `app/student/postings/[id]/page.jsx:38`: `GET /student/postings/{id}` through `lib/studentapi.js`, with the Bearer token.
2. `api.php:422, 436`: the group `auth:sanctum, active, role:student, menu` sends it to `StudentPostingController@show`.
3. `StudentPostingController@show` returns the card, `form_data`, rounds, questions, `eligibility` (from `EligibilityService::check`), `application` and `trail`.
4. `components/student/applypanel.jsx:55` loads `GET /student/resumes` for the resume picker. It shows `posting.eligibility.reasons` when the student is not eligible.
5. `applypanel.jsx:70-90, 255`: the Apply button sends `POST /student/postings/{id}/apply` with `{resume_id, answers[{question_id, answer}]}`.
6. `api.php:438` sends it to `StudentApplicationController@apply`; route-model binding loads the `JobPosting`.
7. `StudentApplicationController.php:58-64`: loads the student with `studentProfileOrFail` and validates the input.
8. `:66, 322-329`: `isVisible` requires the posting to be not cancelled, the cycle not draft, the opening not in the future, and the student enrolled; otherwise 404.
9. `:70-72` calls `JobPosting::acceptsApplications`: status `open`, not scheduled, deadline not passed, cycle open. Otherwise it answers 422 with `closedMessage`.
10. `:74-80` calls `EligibilityService::check`, which checks:
    - active enrolment and account;
    - blocking `placement_blocks`;
    - programme/branch matrix;
    - CGPA, backlogs, gender, batch, 10th/12th;
    - student categories.

    A failure answers 422 with `reasons`.
11. `BlockingPolicy` is **not** called on apply. It is used when an offer is created (flow d).
12. `:82-85`: `ownResume` checks the resume belongs to the student. An unverified resume is allowed but flagged.
13. `:87-90, 224-267`: `validatedAnswers` checks the answers against `posting_questions`: text length, MCQ options and required questions.
14. `:93-124`: inside a `DB::transaction`, a `lockForUpdate` on any existing (posting, student) row. A withdrawn application is revived; otherwise `Application::create`. Table: `applications`.
15. `:125-133`: a double submit (unique violation) or an existing application answers 409.
16. `:135, 269-294`: `confirm()` sends an in-app "Application submitted" notice and `ApplicationSubmittedMail` through `MailDispatchService`. Tables: `notifications`, `email_logs`.
17. `:137-142`: answers 201 with `{message, application}`.
18. `applypanel.jsx:80-86` shows the message and calls `onChanged()` to reload the page; on an error it shows the reasons.

Path: `student/postings/[id]/page.jsx → applypanel.jsx → lib/studentapi.js → POST /api/student/postings/{id}/apply → StudentApplicationController@apply → EligibilityService::check → resumes + posting_questions → applications (txn + lock) → notifications + ApplicationSubmittedMail → JSON → reload`

### d. Admin uploads round results → students see outcome

1. `app/admin/postings/[id]/rounds/[roundId]/page.jsx:118`: `GET …/shortlist` (`AdminShortlistController@show`) loads the round's pool and drafts.
2. `rounds/[roundId]/page.jsx:160-163`: saves drafts with `POST /admin/postings/{id}/rounds/{roundId}/results {entries:[{roll_no, result}]}`.
3. `api.php:254`: the admin group sends it to `AdminPipelineController@results`.
4. `AdminPipelineController.php:122-166`:
    - the `blocked()` guard refuses a cancelled posting or one whose applications are still open;
    - parses the roll numbers;
    - checks them against the round's pool with `PipelineService::resolveApplicants` and `pool(round)`.
5. `PipelineService.php:144-240` `writeDrafts`: inside a transaction, a `lockForUpdate` per (application, round), then writes the row with `published_at = NULL`. Table: `application_round_results`.
6. `AdminPipelineController.php:215-235`: audits `round.results_draft` and answers "Nothing is visible to students until you publish."
7. `rounds/[roundId]/page.jsx:192`: `POST …/publish {reject_remaining, send_email}`.
8. `AdminPipelineController.php:277-304`: refuses the final round (that goes through the results page) and enforces the order of rounds.
9. `PipelineService.php:303-361` `publish` runs in one transaction:
    - stamps `published_at = now()` on the drafts;
    - marks this round `completed` and the next `ongoing`;
    - moves the posting from `open` to `in_process`.
10. `AdminPipelineController.php:311-318`: audits `round.publish` and calls `PipelineService::dispatchResultMails`.
11. `Jobs/SendRoundResultMails.php` calls `PipelineService::notifyResults` (`:421-461`). It uses only published rows and sends:
    - an in-app notice per student (shortlisted, on hold, or not shortlisted);
    - `RoundResultMail` in bulk, skipping students who already hold an offer.
12. Final round: `app/admin/postings/[id]/results/page.jsx:86` calls `GET …/results/prepare` (`AdminResultController@prepare`), which shows the pool, active blocks and offer types.
13. `results/page.jsx:130-140`: `POST /admin/postings/{id}/results/publish {selections[{application_id, offer_type, ctc_annual, block, block_scope}], reject_remaining, send_email}`.
14. `AdminResultController.php:131-201`: checks each selection is live, has no offer yet and was selected in the final round. Then it calls `BlockingPolicy::offerRefusal`.
15. `:210-221`: inside a `DB::transaction`, a `lockForUpdate` on `student_profiles`, then `offerRefusal` runs again under the lock.
16. `:224-246`: writes the final result `selected` with `published_at = now()`, then `Offer::create`. Tables: `application_round_results`, `offers`.
17. `:248-263`: if the offer blocks, `BlockingPolicy::targets` → `PlacementBlock::create` and sets `placed_elsewhere_flag` on the student's live applications. Tables: `placement_blocks`, `applications`.
18. `:268-303`: rejects the rest of the pool, publishes the remaining drafts, and marks the final round and the posting `completed`.
19. `:330-380`: `sendOfferMails` sends an in-app "Congratulations" and `OfferMail`; the other students get result mails.
20. The student sees it on `app/student/applications/page.jsx`:
    - it calls `GET /student/applications` (`StudentApplicationController@index`);
    - `PostingPresenter::trail` returns only rows with `published_at` set, shown by `components/student/roundtrail.jsx`;
    - `PostingPresenter::blockedReason` shows "Rejected" when a block covers the job.

Path: `rounds/[roundId]/page.jsx → POST …/rounds/{r}/results → AdminPipelineController@results → PipelineService::writeDrafts (published_at NULL) → POST …/publish → PipelineService::publish (published_at = now) → SendRoundResultMails → notifications + RoundResultMail; final: results/page.jsx → POST …/results/publish → AdminResultController@publish → BlockingPolicy → offers + placement_blocks → OfferMail → student/applications/page.jsx → PostingPresenter::trail → roundtrail.jsx`

## 6. Coverage

- **694 app files covered:** 446 tracked files in `CDC/backend` and 248 in `CDC/frontend`. They appear in 632 numbered rows. Groups share one row: migrations (49 files in 16 rows), 21 mail views, the 10 `QA/FixF*` tests, and paired files such as `Jnf`/`Inf`. The repo-root and tooling files are in §4.1.
- **Skipped:**
  - `vendor/`, `node_modules/`, `.next/`, build output, `storage/`, lock files, as asked.
  - `backend/database/.gitignore`: one-line ignore file.
  - Images, PDFs and fonts.
  - The contents of `qa/evidence`, `security/evidence` and `docs/archive/superset_video_analysis`. These are saved outputs and notes, not code; each set is listed as one row in §4.1.
- **⚠ notes (only notes; nothing was changed):**
  - `CompanyFileUploadController` (`POST /company/uploads`): no frontend caller.
  - `app/auth/forgot-password/page.jsx`: not linked; the login page has the same form inline.
  - `admin/manage-admins` and `admin/programme-branches`: redirect stubs.
  - `/admin/ping` and `/company/ping`: used by tests only.
  - The `inspire` console command.
  - Demo seeders that `DatabaseSeeder` does not run.
  - `studentsearch.jsx`: its own `initials` helper duplicates `lib/initials.js`.
  - Overlapping test sets: `Security/AuthorizationMatrixTest` vs `QA/PermissionMatrixTest`, and the `ParityVerify/*` probes.
  - The unused `CDC/ml` model manifest.
- **How it was built:**
  - Routes come from `php artisan route:list` (321 API routes).
  - "Talks to" comes from grep on imports and callers.
  - The flows in §5 were read from the code with line numbers.
  - Cells were written from docblocks, method lists and callers; not every line of every file was read.
