"use client";

import { Box, FormControlLabel, Switch, Typography } from "@mui/material";

// The "Email students" switch (owner request 2026-12-11) on every admin action that mails students. On by default.
// Off: the action still happens and students still get the in-app notification; only the email is skipped.
// Send its value as `send_email` (backend: App\Support\EmailChoice).
export default function EmailStudentsSwitch({ checked, onChange, disabled = false, label = "Email students", sx }) {
  return (
    <Box sx={sx}>
      <FormControlLabel
        control={<Switch checked={checked} onChange={(e) => onChange(e.target.checked)} disabled={disabled} />}
        label={label}
      />
      <Typography variant="caption" color="text.secondary" display="block" sx={{ ml: 6, mt: -0.5 }}>
        {checked
          ? "An email is sent along with the in-app notification."
          : "No email will be sent. Students still see the in-app notification."}
      </Typography>
    </Box>
  );
}
