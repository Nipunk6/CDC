// JNF / INF end-to-end flows (cleanup Step 3 baseline): a company fills, saves and submits a form; an admin sends it back
// for edits, the company resubmits, the admin accepts; a second form is rejected. Runs against a local stack (Next on
// :3000, Laravel on :8000 with MAIL_MAILER=log) with throwaway accounts passed through the environment, e.g.
//   E2E_COMPANY_EMAIL=... E2E_COMPANY_PASSWORD=... E2E_ADMIN_EMAIL=... E2E_ADMIN_PASSWORD=... \
//   npx playwright test tests/e2e/company-forms.spec.js --project=chromium
// Every form it creates is deleted again at the end. Never point it at real accounts.
import { expect, test } from "@playwright/test";

const company = { email: process.env.E2E_COMPANY_EMAIL, password: process.env.E2E_COMPANY_PASSWORD };
const admin = { email: process.env.E2E_ADMIN_EMAIL, password: process.env.E2E_ADMIN_PASSWORD };
const API = process.env.E2E_API_URL ?? "http://127.0.0.1:8000/api";

test.use({
  viewport: { width: 1400, height: 1000 },
  actionTimeout: 15000,
  // A locally installed Chromium, when the bundled one does not match this Playwright version.
  ...(process.env.E2E_CHROME ? { launchOptions: { executablePath: process.env.E2E_CHROME } } : {}),
});

async function signIn(page, type, who) {
  await page.goto(`/auth/login/${type}`);
  await page.getByLabel("Email Address").fill(who.email);
  await page.getByLabel("Password", { exact: true }).fill(who.password);
  await page.getByRole("button", { name: "Sign In" }).click();
  await page.waitForURL((url) => !url.pathname.startsWith("/auth"), { timeout: 30000 });
}

/** The signed-in user's API token, read from the NextAuth session. */
async function tokenOf(page) {
  return (await (await page.request.get("/api/auth/session")).json()).accessToken;
}

const headers = (token) => ({ Authorization: `Bearer ${token}`, Accept: "application/json" });

const KINDS = [
  { kind: "jnf", upper: "JNF", plural: "jnfs", titleLabel: "Job Title / Profile Name", titleKey: "job_title", afterSave: () => "/company" },
  { kind: "inf", upper: "INF", plural: "infs", titleLabel: "Internship Title / Profile Name", titleKey: "internship_title", afterSave: (id) => `/company/inf/${id}` },
];

for (const k of KINDS) {
  test.describe.serial(`${k.upper} flow`, () => {
    test.skip(!company.email || !company.password || !admin.email || !admin.password, "E2E_COMPANY_* / E2E_ADMIN_* not set");
    test.setTimeout(120000);

    const title = `E2E ${k.upper} ${Date.now()}`;
    let formId = null;
    let rejectId = null;
    let companyToken = null;

    test.afterAll(async ({ request }) => {
      for (const id of [formId, rejectId].filter(Boolean)) {
        await request.delete(`${API}/company/${k.plural}/${id}`, { headers: headers(companyToken) });
      }
    });

    test("company fills, saves a draft and submits", async ({ page, request }) => {
      await signIn(page, "recruiter", company);
      companyToken = await tokenOf(page);

      await page.goto(`/company/${k.kind}/new`);
      await page.getByRole("combobox", { name: /Passout Batch/ }).click();
      await page.getByRole("option", { name: "Batch of 2027" }).click();
      await page.getByRole("button", { name: "Confirm & Continue" }).click();
      const draftLabel = page.getByText(/Draft #\d+/);
      await expect(draftLabel).toBeVisible();
      formId = Number((await draftLabel.textContent()).match(/Draft #(\d+)/)[1]);

      const next = page.getByRole("button", { name: "Next", exact: true });
      await next.click();
      await page.getByRole("textbox", { name: k.titleLabel }).fill(title);
      await page.locator(".ql-editor").first().fill("E2E description text.");

      // Save Draft stores what was typed so far.
      await page.getByRole("button", { name: "Save Draft" }).click();
      await expect
        .poll(async () => (await (await request.get(`${API}/company/${k.plural}/${formId}`, { headers: headers(companyToken) })).json())[k.kind].form_data?.[k.kind === "jnf" ? "jobTitle" : "internshipTitle"])
        .toBe(title);

      await next.click();
      await page.getByRole("row", { name: /^Computer Science & Engineering/ }).first().getByRole("checkbox").check();
      await next.click();
      const payRow = page.getByRole("row", { name: /^B\.Tech \/ Double Major/ });
      await (k.kind === "jnf" ? payRow.getByRole("spinbutton").first() : payRow.getByRole("spinbutton", { name: "Base Stipend" })).fill(
        k.kind === "jnf" ? "1200000" : "50000",
      );
      await next.click();
      await page.getByRole("checkbox", { name: /HR Interview/ }).check();
      await next.click();

      // Every guideline must be opened before the declarations can be ticked.
      const unread = page.getByText("⚠ Action Required (Click to read)");
      await unread.first().waitFor();
      while (await unread.count()) {
        const popup = page.waitForEvent("popup", { timeout: 3000 }).catch(() => null);
        await unread.first().click();
        await (await popup)?.close();
        const viewer = page.getByRole("dialog");
        if (await viewer.isVisible().catch(() => false)) {
          await page.keyboard.press("Escape");
          await expect(viewer).toBeHidden();
        }
      }
      const declarations = page.getByRole("checkbox");
      await expect(declarations).toHaveCount(6);
      for (const box of await declarations.all()) await box.check();
      await next.click();

      await page.getByRole("textbox", { name: "Full Name of Signatory" }).fill("E2E Signatory");
      await page.getByRole("textbox", { name: "Designation" }).last().fill("E2E Recruiter");
      await page.getByRole("button", { name: `Submit ${k.upper}` }).click();
      // JNF goes back to the dashboard, INF to the form's own page (a real difference, kept).
      await page.waitForURL((url) => url.pathname === k.afterSave(formId));

      const saved = (await (await request.get(`${API}/company/${k.plural}/${formId}`, { headers: headers(companyToken) })).json())[k.kind];
      expect(saved.status).toBe("submitted");
      expect(saved[k.titleKey]).toBe(title);
      expect(saved[k.kind === "jnf" ? "ctc_min" : "stipend"]).toBe(k.kind === "jnf" ? 1200000 : 50000);
    });

    test("admin sends it back for edits", async ({ page }) => {
      test.skip(!formId, "no form from the first step");
      await signIn(page, "admin", admin);
      await page.goto(`/admin/${k.plural}`);
      await expect(page.getByRole("heading", { name: `${k.upper} Review Queue` })).toBeVisible();
      await expect(page.getByRole("row", { name: new RegExp(title) })).toBeVisible();
      await page.goto(`/admin/${k.plural}/${formId}`);
      await expect(page.getByRole("heading", { name: title })).toBeVisible();
      await page.getByRole("textbox", { name: "Admin Remarks" }).fill("E2E: please add the job location.");
      page.once("dialog", (d) => d.accept());
      await page.getByRole("button", { name: "Grant Edit Access" }).click();
      await expect(page.getByText(`${k.upper} marked as under review.`)).toBeVisible();
      await expect(page.getByRole("button", { name: "Grant Edit Access" })).toBeDisabled();
    });

    test("company sees the remarks, edits and resubmits", async ({ page, request }) => {
      test.skip(!formId, "no form from the first step");
      await signIn(page, "recruiter", company);
      await page.goto(`/company/${k.kind}/${formId}`);
      await expect(page.getByText("E2E: please add the job location.").first()).toBeVisible();
      await page.getByRole("link", { name: `Edit ${k.upper}` }).click();
      await page.getByRole("button", { name: "I Understand" }).click();
      await page.getByRole("tab", { name: "Preview & Submit" }).click();
      await page.getByRole("button", { name: `Submit ${k.upper}` }).click();
      await page.waitForURL((url) => url.pathname === k.afterSave(formId));
      const token = await tokenOf(page);
      const saved = (await (await request.get(`${API}/company/${k.plural}/${formId}`, { headers: headers(token) })).json())[k.kind];
      expect(saved.status).toBe("submitted");
    });

    test("admin accepts it", async ({ page }) => {
      test.skip(!formId, "no form from the first step");
      await signIn(page, "admin", admin);
      await page.goto(`/admin/${k.plural}/${formId}`);
      page.once("dialog", (d) => d.accept());
      await page.getByRole("button", { name: `Accept ${k.upper}` }).click();
      await expect(page.getByText(`${k.upper} marked as accepted.`)).toBeVisible();
      await expect(page.getByRole("button", { name: `Accept ${k.upper}` })).toBeDisabled();
    });

    test("admin rejects another submitted form", async ({ page, browser, request }) => {
      // The company signs in on its own context, so the admin signs in on a fresh page.
      const companyContext = await browser.newContext({ baseURL: test.info().project.use.baseURL });
      const companyPage = await companyContext.newPage();
      await signIn(companyPage, "recruiter", company);
      companyToken = await tokenOf(companyPage);
      await companyContext.close();
      const body = {
        [k.titleKey]: `${title} reject`,
        [k.kind === "jnf" ? "job_description" : "internship_description"]: "<p>E2E</p>",
        status: "submitted",
        form_data: JSON.stringify({ graduatingBatch: "2027" }),
      };
      const res = await request.post(`${API}/company/${k.plural}`, { headers: headers(companyToken), data: body });
      expect(res.status()).toBe(201);
      rejectId = (await res.json())[k.kind].id;

      await signIn(page, "admin", admin);
      await page.goto(`/admin/${k.plural}/${rejectId}`);
      await page.getByRole("button", { name: `Reject ${k.upper}` }).click();
      await expect(page.getByText("Admin remarks are required for review or rejection.")).toBeVisible();
      await page.getByRole("textbox", { name: "Admin Remarks" }).fill("E2E: not a fit this year.");
      page.once("dialog", (d) => d.accept());
      await page.getByRole("button", { name: `Reject ${k.upper}` }).click();
      await expect(page.getByText(`${k.upper} marked as rejected.`)).toBeVisible();
    });
  });
}
