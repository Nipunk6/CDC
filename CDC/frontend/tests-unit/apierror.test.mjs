// Upgrade 1.3: failed API answers become one Error shape. Run: npm run test:unit
import { test } from "node:test";
import assert from "node:assert/strict";
import { apiError, ERROR_MESSAGES } from "../lib/apierror.js";

test("the backend's own message wins", () => {
  const error = apiError(403, { message: "Only a super admin can do this." }, "Request failed.");
  assert.equal(error.message, "Only a super admin can do this.");
  assert.equal(error.status, 403);
});

test("without a message, the status decides; unknown statuses use the action's fallback", () => {
  for (const status of [401, 403, 404, 419, 422, 429, 500]) {
    assert.equal(apiError(status, {}, "Upload failed.").message, ERROR_MESSAGES[status]);
  }
  assert.equal(apiError(418, {}, "Upload failed.").message, "Upload failed.");
  assert.deepEqual(apiError(422, { errors: { roll_no: ["x"] } }, "x").payload, { errors: { roll_no: ["x"] } });
});
