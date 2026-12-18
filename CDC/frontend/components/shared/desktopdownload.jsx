"use client";

import { useSyncExternalStore } from "react";
import { Button } from "@mui/material";
import DesktopWindowsIcon from "@mui/icons-material/DesktopWindows";
import { DESKTOP_APP_URL } from "@/lib/constants";

// "Download Windows app" link. Hidden inside the Windows app itself (its browser engine reports "Electron").
export default function DesktopDownload({ sx }) {
  // The server can't tell, so it renders nothing; the browser then decides.
  const inApp = useSyncExternalStore(() => () => {}, () => navigator.userAgent.includes("Electron"), () => true);
  if (inApp || !DESKTOP_APP_URL) return null;
  return (
    <Button href={DESKTOP_APP_URL} startIcon={<DesktopWindowsIcon />} size="small" sx={{ textTransform: "none", ...sx }}>
      Download the Windows app
    </Button>
  );
}
