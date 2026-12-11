"use client";

import { Button, Dialog, DialogActions, DialogContent, DialogContentText, DialogTitle } from "@mui/material";

/**
 * MUI confirmation dialog for the engagement pages (replaces window.confirm, L27). Controlled: render it with
 * `open`, and close it from `onCancel` / after `onConfirm` finishes.
 */
// `children` (optional) is shown under the message, e.g. the "Email students" switch.
export default function ConfirmDialog({ open, title, message, confirmLabel = "Confirm", cancelLabel = "Cancel", color = "primary", busy = false, onConfirm, onCancel, children }) {
  return (
    <Dialog open={open} onClose={() => !busy && onCancel()} maxWidth="xs" fullWidth>
      <DialogTitle>{title}</DialogTitle>
      {(message || children) && (
        <DialogContent>
          {message && <DialogContentText sx={{ wordBreak: "break-word" }}>{message}</DialogContentText>}
          {children}
        </DialogContent>
      )}
      <DialogActions>
        <Button onClick={onCancel} disabled={busy}>
          {cancelLabel}
        </Button>
        <Button variant="contained" color={color} onClick={onConfirm} disabled={busy} autoFocus>
          {confirmLabel}
        </Button>
      </DialogActions>
    </Dialog>
  );
}
