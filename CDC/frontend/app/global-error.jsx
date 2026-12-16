"use client";

import { ThemeProvider } from "@mui/material/styles";
import CssBaseline from "@mui/material/CssBaseline";
import ErrorState from "@/components/shared/errorstate";
import theme from "@/lib/theme";

// Upgrade 1.3: shown when the root layout itself fails, so it brings its own <html>, theme and no session.
export default function GlobalError({ reset }) {
  return (
    <html lang="en">
      <body>
        <ThemeProvider theme={theme}>
          <CssBaseline />
          <ErrorState
            code="500"
            title="The portal could not start"
            message="Something went wrong while loading the portal. Try again in a moment; if it keeps happening, tell the CDC office."
            actions={[{ label: "Try again", onClick: reset }, { label: "Go to the home page", href: "/" }]}
          />
        </ThemeProvider>
      </body>
    </html>
  );
}
