// Upgrade 3.8: values the frontend uses in more than one place. Change one here and every page follows.
// Values the backend owns (offer categories, consequences, block scopes) come from GET /api/meta (lib/usemeta.js).

/** The Laravel API, without a trailing slash (NEXT_PUBLIC_API_URL, else the local dev server). */
export const API_BASE = (process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api").replace(/\/$/, "");
/** The API server's address without /api (NextAuth calls /api/... on it itself). */
export const API_ORIGIN = API_BASE.replace(/\/api$/, "");

/** The CDC works in India Standard Time. */
export const IST = "Asia/Kolkata";

export const ROLE_LABELS = { student: "Student", company: "Recruiter", admin: "Admin", mentor: "Mentor" };

export const INSTITUTE_URL = "https://www.iitism.ac.in/";
// The Windows installer download; set it once the first desktop release is published, e.g.
// https://github.com/Nipunk6/CDC/releases/latest/download/CDC-Portal-Setup.exe. Unset: no download link is shown.
export const DESKTOP_APP_URL = process.env.NEXT_PUBLIC_DESKTOP_APP_URL || "";
export const CDC_EMAIL = "cdc@iitism.ac.in";

const MB = 1024 * 1024;
const upload = (extensions, maxMb) => ({
  extensions,
  accept: extensions.map((extension) => `.${extension}`).join(","),
  maxMb,
  maxBytes: maxMb * MB,
});

// Upload types and limits. They mirror the backend's config/cdc.php `uploads.types`, which is what the server
// enforces; the backend test UploadLimitsTest fails when the two lists differ.
export const UPLOADS = {
  student_photo: upload(["jpg", "jpeg", "png"], 1),
  resume: upload(["pdf"], 2),
  notice_attachment: upload(["pdf"], 5),
  stage_email_attachment: upload(["pdf", "jpg", "jpeg", "png"], 5),
  posting_document: upload(["pdf"], 5),
  survey_answer: upload(["pdf", "jpg", "jpeg", "png"], 5),
  proposal_upload: upload(["csv", "txt", "xlsx", "xls"], 5),
  account_logo: upload(["png", "jpg", "jpeg", "webp"], 1),
  company_logo: upload(["jpg", "jpeg", "png", "webp"], 2),
  company_form_file: upload(["pdf", "doc", "docx", "png", "jpg", "jpeg"], 5),
  policy_document: upload(["pdf"], 5),
  spreadsheet_import: upload(["csv", "txt", "xlsx", "xls"], 5),
};
