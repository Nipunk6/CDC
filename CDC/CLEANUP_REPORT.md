# Cleanup report (branch `cleanup`, from `cdc-upgrades`)

Step 1 only: what can go, found and checked. **Nothing has been deleted yet.**
Date: 2026-12-16. Database backup taken first: `~/Desktop/CDC-db-backups/iitism_placement_before_cleanup_2026-12-16.sql`.

## How it was checked

- Frontend import graph: `npx knip` (unused files and exports), `npx depcheck` (packages), ESLint with
  `no-unused-vars` switched on for one run (unused variables and imports).
- Backend: `php artisan route:list` (330 routes) compared with every public controller method; a script that
  checks every class in `app/` for any reference in app, routes, config, database, bootstrap, resources and tests;
  every Blade view name searched; every `use` import and private method checked inside its file; identical method
  bodies across files found by hashing.
- Every "unused" item below was also searched by name across the whole repository, including tests, config, docs
  and string references. Only old documents mention the unused files.
- `composer-unused` was not run: it must be installed into the project. The 12 Composer packages were checked by
  hand instead (see d).

## Summary by risk

| Group | What | Size |
|---|---|---|
| **Safe** | 4 unused frontend files, 1 empty backend middleware, 1 placeholder test, 7 unused PHP imports, 29 unused JS variables and helpers, 1 unused API helper, 9 unused images, 2 commented-out lines, a committed error log, a broken duplicate root `package.json` | about 1,100 lines, 14 files, about 1.2 MB of images |
| **Medium** | Merge copies into one shared version: status icons (5 copies), JNF/INF detail cards (2), `dash` (1), 4 identical backend method pairs, landing-page literals to constants, mail status colours, `export` on names used only inside their file | about 150 lines less |
| **Needs owner decision** | JNF and INF near-copies (about 3,000 lines), date formats that would change on screen, a different status-colour map, the Laravel Blade/Vite starter, root documents and PDFs, `CDC/ml/`, `_xfer/`, stale CLAUDE.md notes | none deleted |

---

## Safe (no behaviour can change)

### a. Unused files

| File | Lines | Why it is unused |
|---|---|---|
| `frontend/components/auth/authtopnav.jsx` | 98 | Nothing imports it (knip + grep; PROJECT_CONTEXT.md already called it dead). |
| `frontend/components/forms/jnfform.jsx` | 378 | Old JNF form. Every page uses `jnfformpro.jsx`. |
| `frontend/components/forms/infform.jsx` | 371 | Old INF form. Every page uses `infformpro.jsx`. |
| `frontend/app/admin/manage-admins/addadminmodal.jsx` | 99 | `/admin/manage-admins` now redirects to `/admin/users`; nothing imports the modal. |
| `backend/app/Http/Middleware/EnsureProfileComplete.php` | 20 | Empty stub (`return $next($request)`), never registered or used. The real check is in `EnsureStaffPermission`. |
| `backend/tests/Unit/ExampleTest.php` | 16 | Laravel placeholder: `assertTrue(true)`. |
| `frontend/public/{file,globe,next,vercel,window}.svg` | — | create-next-app sample icons; no page, style or email refers to them. |
| `frontend/public/images/centenary-horizontal.png` | — | Not referenced anywhere (the badge version is used). |
| `frontend/public/images/backup_original/` (3 PNGs) | — | Old copies of images; no path points to this folder. |
| `log_filtered.txt` (repo root) | — | A Windows Laravel error log committed in the first commit (UTF-16). |
| `package.json` + `package-lock.json` (repo root) | — | Copies of `CDC/package.json`, but their scripts run `npm --prefix frontend`, which does not exist at the root, so every script fails. CI uses `CDC/frontend`. |

### b. Dead code inside files

- **`companyFileUpload()`** in `frontend/lib/companyapi.js` (about 25 lines): used only by the two dead forms above.
  The backend route `/company/uploads` stays.
- **7 unused PHP imports**: `AdminMailLogController` (`Builder`), `AdminManagementController` (`Hash`),
  `CalendarController` (`StudentProfile`), `CompanyAuthController` (`Throwable`), `CompanyInfController` (`User`),
  `CompanyJnfController` (`User`), `Jobs/SendPostingFloatedMails` (`StudentProfile`).
- **29 unused JS variables** (all plain calculations, so removing them cannot change anything):
  - `app/admin/jnfs/[id]` and `app/admin/infs/[id]`: `symbol`, `selectedBranches`, `enabledSalaries` or
    `enabledStipends`, `editableSalaries`, `enabledRounds`.
  - `app/company/jnf/[id]` and `app/company/inf/[id]`: the same, plus `companyProfile`, and the unused local
    `SectionCard` and `DataRow` components.
  - After `symbol` goes, the local `getCurrencySymbol` copy in these 4 pages is unused too.
  - `app/company/page.jsx`: `menuAnchor` state.
  - `app/company/register/page.jsx`: `confirmMismatch`.
  - `app/page.jsx`: `theme` (`useTheme()` with no use).
  - `components/admin/floatdialog.jsx`: `cycle`.
  - `components/forms/shared/formpreview.jsx:632`: `formatCurrency`.
- **Commented-out code**: `backend/app/Models/User.php:5` (`// use ...MustVerifyEmail`) and `frontend/app/page.jsx:342`
  (`{/* <br /> */}`).
- **Debug lines**: none. There is no `dd()`, `dump()`, `var_dump()` or `console.log`. The 13 `console.error` calls are
  real error logging inside `catch` blocks, so they stay.
- **Feature flags**: none found that are always on or always off.
- **Controllers**: every public method is reached by a route or called by another class.
- **Views**: all 24 Blade views are used.

### d. Packages

- Frontend: depcheck flags `tailwindcss` and `@tailwindcss/postcss`, but they **are used** (`postcss.config.mjs`,
  `app/globals.css`). No frontend package can be removed.
- Backend Composer `require`: `laravel/framework`, `sanctum`, `phpspreadsheet` and `tinker` (`php artisan tinker`)
  are all used.
- `require-dev`: `faker`, `pint`, `mockery`, `collision` and `phpunit` are used. `laravel/pail` and `laravel/sail`
  go to "Needs owner decision".

### e. Leftover junk

- No `.orig`, `.bak`, `.rej`, `.patch` or temp files are in git.
- `.DS_Store` files and `backend/.phpunit.result.cache` exist only locally, are git-ignored, and are left alone.
- `.env.example`: every key is read, by our config or by Laravel itself (`BCRYPT_ROUNDS`, `BROADCAST_CONNECTION`,
  `PHP_CLI_SERVER_WORKERS`). `VITE_APP_NAME` goes with the Vite decision below.

---

## Medium (merge copies into one; same behaviour, more files touched)

### c. Duplicates, with one shared version for each

| # | Copies | Shared version |
|---|---|---|
| M1 | `getStatusIcon` in `app/admin/page.jsx`, `admin/jnfs/page.jsx`, `admin/infs/page.jsx` (small icons) and `admin/jnfs/[id]`, `admin/infs/[id]` (normal icons): same mapping | `statusIcon(status, fontSize)` in a new `lib/statusicon.jsx`. `app/company/page.jsx` has a different mapping (draft icon, submitted = pending), so it stays. |
| M2 | `SectionCard`, `DataRow`, `getHistoryDisplayEmail` in `admin/jnfs/[id]` and `admin/infs/[id]`: same except the header colour (blue or purple) | `components/admin/formdetailparts.jsx` with a `color` prop. |
| M3 | `dash()` in `admin/placement-cycles/[id]/page.jsx`, same as `lib/format.js` `dash` | Import it from `lib/format.js`. |
| M4 | `buildEligibilitySummary()`: 51 identical lines in `CompanyJnfController` and `CompanyInfController` | One static method in `app/Support` (e.g. `EligibilitySummary::build`), called by both. |
| M5 | `AdminResumeController::file()` and `StudentResumeController::stream()`: identical 10 lines | One method on the `Resume` model that returns the streamed file; both controllers call it. |
| M6 | `CompanyHistoryService::contactSnapshot()` and `SpocService::hrDetails()`: identical 10 lines | Keep one; the other calls it. |
| M7 | `StudentApplicationController::student()` and `StudentPostingController::student()`: identical 7 lines | One helper (e.g. on `User`), both call it. |
| M8 | `app/page.jsx` writes `https://www.iitism.ac.in/` twice and `cdc@iitism.ac.in` once, while `lib/constants.js` has `INSTITUTE_URL` and `CDC_EMAIL` that nothing uses | Use the constants on the landing page (same text and links). |
| M9 | `components/admin/posting/communicationtab.jsx` has its own `STATUS_COLORS` (sent/queued/failed) | Add these three to `lib/statuscolors.js`, with the same colours; nothing else asks for them today. |
| M10 | 14 names exported but used only inside their own file (knip): `LEVEL_RANK`, `ARRAY_KEYS`, `VALUE_KEYS`, `clientIpFromHeaders`, `ROUND_TYPES`, `FILE_MAX_BYTES`, `AUDIENCE_LABELS`, the appshell sizes and `findActive`, `ANNOUNCE_AUDIENCES`, `defaultTitle`, `announcementFrom`, `currencies`; plus unused re-exports in `components/forms/shared/index.js` | Drop the `export` word or the re-export line. |

---

## Needs owner decision (nothing deleted)

1. **JNF and INF are near-copies on both sides**, about 3,000 duplicated lines in total:

   | File pair | Lines | Same |
   |---|---|---|
   | `jnfformpro.jsx` / `infformpro.jsx` | 1152 / 1146 | 89% |
   | `admin/jnfs/page.jsx` / `admin/infs/page.jsx` | 336 / 338 | 85% |
   | `admin/jnfs/[id]` / `admin/infs/[id]` | 1028 / 953 | 81% |
   | `company/jnf/[id]` / `company/inf/[id]` | 308 / 296 | 82% |
   | `CompanyJnfController` / `CompanyInfController` | 670 / 663 | 79% |

   One component with a `kind` ("jnf" or "inf") would remove most of this. These are the company's main forms
   and admin review screens, though, so it is a refactor, not a cleanup. Recommended: a separate task with its own
   end-to-end tests.
2. **Dates shown in the device's own format.** The old JNF/INF pages, the two notification pages and the alumni page
   use plain `toLocaleDateString()` / `toLocaleString()`. The two placement pages have a `formatDate` copy without
   the IST time zone.
   - Switching them to `lib/format.js` (`formatDate`, `formatDateTime`) would change what users see, for example
     `16/12/2026` → `16 Dec 2026`, and adds the time zone.
   - Recommended: yes. It matches the rest of the portal and fixes wrong days on non-IST devices. It is still a
     visible change.
3. **A second status-colour map in `components/admin/companyformspreview.jsx`.** It differs from `lib/statuscolors.js`:
   there `submitted` is info and `under_review` is warning, the reverse of the shared map. Its labels are upper case.
   Merging would change chip colours on that panel.
4. **Laravel's Blade/Vite starter in the backend.** This covers:
   - `backend/package.json` (vite, tailwindcss, axios, concurrently, laravel-vite-plugin), `vite.config.js`,
     `resources/js/*`, `resources/css/app.css`;
   - the default `welcome.blade.php` page on `GET /` and `tests/Feature/ExampleTest.php`, which checks it;
   - `VITE_APP_NAME` in `.env.example`;
   - the `composer dev` script, which also uses `laravel/pail`;
   - `laravel/sail` (there are no Docker files).

   The backend is API-only, so all of this can go, but `GET /` would then return something else (a 404 or a short
   JSON message).
5. **Repo-root documents.**
   - `SUPERSET_PARITY_*_PROMPT.md` (3), `PHASE2_IMPLEMENTATION_SPEC.md`, `PROJECT_CONTEXT.md` (written before
     TS→JS and still names `.tsx` files), `CDC_PORTAL_CONTEXT.md`, `SETUP_GUIDE.md` next to `SETUP_NEW_LAPTOP.md`,
     `superset_video_analysis/`, two `.docx` files.
   - The PDFs: `IIT_ISM_CDC_Policy.pdf` and `AIPC_Guidelines_2023.pdf` are byte-for-byte copies of the files in
     `frontend/public/` (the public copies are served and stay). `IIT (ISM) CDC Policy.pdf` is a different, older
     version.
   - They are your reference papers, so you decide.
6. **`CDC/ml/models/`**: two orphaned Ollama model manifests (qwen2.5). Nothing uses them. The Phase 2 spec said not
   to touch `CDC/ml/`.
7. **`_xfer/`** (`cdc.tgz`, `vendor.tgz`): local and git-ignored, not in the repository. Delete it yourself if it is
   an old transfer.
8. **Stale notes in `CDC/backend/CLAUDE.md` and `CDC/frontend/CLAUDE.md`.** They still say "Phase 2 in progress" and
   "Phase 3 in progress". CLAUDE.md is on the never-touch list, so they are left as they are.
9. **`env-templates/backend.env` has drifted from `backend/.env.example`.** It has no AWS or `MEMCACHED_HOST` lines,
   but it has `PHP_CLI_SERVER_WORKERS`. It was added on purpose (P3-D2), so it is left alone.
10. **Not cleanup, noticed in passing**:
    - 3 old lint warnings: a missing `useEffect` dependency in `company/register`, and `<img>` on the landing page.
    - `pdfjs-dist` is imported directly but only installed as part of `react-pdf`.

## Plan for Step 2 (after your go-ahead)

One commit per area, with the full test set after each one (backend suite, lint, build, unit tests, and a crawl of
every page as student, admin, super admin, staff and company):

1. Remove the unused frontend files and `companyFileUpload`.
2. Remove unused JS variables and commented-out code.
3. Remove unused backend middleware, imports and the placeholder test.
4. Remove unused public images.
5. Remove the root error log and the broken root `package.json`.
6. Medium M1–M3 and M8–M10 (frontend merges).
7. Medium M4–M7 (backend merges).

"Needs owner decision" items wait for your answer.
