// Upgrade 1.3: one way to turn a failed API answer into an Error. The backend's message wins (it is already a clear
// sentence, see config/cdc.php error_messages); these only cover answers without one (proxy pages, a server that
// is down or restarting). The Error carries `status` and `payload` so a screen can react to the kind of failure.
export const ERROR_MESSAGES = {
  401: "Your session has ended. Sign in again to continue.",
  403: "You do not have permission to do this.",
  404: "Not found. It may have been removed, or the address is wrong.",
  419: "Your session has expired. Sign in again to continue.",
  422: "Some of the details are not valid. Check the highlighted fields.",
  429: "Too many requests. Wait a minute and try again.",
  500: "Something went wrong on our side. Try again; if it keeps happening, tell the CDC office.",
  502: "The portal server is not answering. Try again in a few minutes.",
  503: "The portal is being updated. Try again in a few minutes.",
};

/**
 * @param {number} status
 * @param {{ message?: string }} payload the parsed JSON body ({} when there was none)
 * @param {string} fallback what the action was, e.g. "Upload failed."
 */
export function apiError(status, payload, fallback) {
  const error = new Error(payload?.message || ERROR_MESSAGES[status] || fallback);
  error.status = status;
  error.payload = payload;
  return error;
}
