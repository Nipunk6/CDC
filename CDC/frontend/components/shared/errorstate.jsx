"use client";

import { Box, Button, Stack, Typography } from "@mui/material";
import { useSession } from "next-auth/react";

// Upgrade 1.3: the one look for every error screen (404, 403, crashes). The status code is the single bold element,
// set large in the institute maroon; everything else stays quiet so the next step is obvious.

const DASHBOARD = { admin: "/admin", company: "/company", student: "/student", mentor: "/mentor" };

/** Where "home" is for whoever is looking: their own dashboard when signed in, the portal's front page otherwise. */
export function useHomeLink() {
  const { data } = useSession();
  const href = DASHBOARD[data?.user?.role];
  return href ? { href, label: "Go to your dashboard" } : { href: "/", label: "Go to the home page" };
}

/**
 * @param {{ code: string, title: string, message: string,
 *   actions: { label: string, href?: string, onClick?: () => void }[], compact?: boolean }} props first action is
 *   the main one; `compact` fits inside a portal page instead of filling the screen
 */
export default function ErrorState({ code, title, message, actions, compact = false }) {
  return (
    <Box
      component={compact ? "section" : "main"}
      sx={{ minHeight: compact ? "60vh" : "100vh", display: "flex", alignItems: "center", justifyContent: "center", px: 3, py: 6, bgcolor: "background.default" }}
    >
      <Stack spacing={2.5} sx={{ width: "100%", maxWidth: 560, pl: { xs: 2.5, sm: 4 }, borderLeft: 4, borderColor: "primary.main" }}>
        <Typography
          component="p"
          aria-hidden="true"
          sx={{
            fontSize: { xs: 96, sm: 140 },
            fontWeight: 800,
            lineHeight: 0.9,
            letterSpacing: "-0.04em",
            color: "primary.main",
            fontVariantNumeric: "tabular-nums",
          }}
        >
          {code}
        </Typography>
        <Typography component="h1" variant="h4" sx={{ fontWeight: 700, color: "text.primary" }}>
          {title}
        </Typography>
        <Typography color="text.secondary" sx={{ maxWidth: "60ch", lineHeight: 1.6 }}>
          {message}
        </Typography>
        <Stack direction={{ xs: "column", sm: "row" }} spacing={1.5} sx={{ pt: 1 }}>
          {actions.map((action, index) => (
            <Button
              key={action.label}
              variant={index === 0 ? "contained" : "outlined"}
              href={action.href}
              onClick={action.onClick}
              sx={{ textTransform: "none", fontWeight: 600 }}
            >
              {action.label}
            </Button>
          ))}
        </Stack>
        <Typography variant="caption" color="text.secondary" sx={{ pt: 2 }}>
          Career Development Centre, IIT (ISM) Dhanbad
        </Typography>
      </Stack>
    </Box>
  );
}
