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
