"use client";

import { useCallback } from "react";
import { signOut, useSession } from "next-auth/react";

import { useMenu } from "@/lib/usemenu";
import { initials } from "@/lib/initials";
import { useBranding } from "@/lib/branding";
import AppShell from "@/components/shared/appshell";
import ShellFooter from "@/components/shared/shellfooter";
import { API_BASE } from "@/lib/constants";

// The mentor portal's shell (PU.3). Mentor pages and their API helper arrive with the mentor milestone (P8).
export default function MentorShell({ children }) {
  const { data: session } = useSession();
  const branding = useBranding();
  const name = session?.user?.name ?? "Mentor";
  const token = session?.accessToken;
  // The mentor portal has no API helper yet (P8); this one call carries the session's token itself.
  const api = useCallback(
    (path) =>
      fetch(`${API_BASE}${path}`, { headers: { Accept: "application/json", Authorization: `Bearer ${token ?? ""}` } }).then((r) =>
        r.ok ? r.json() : Promise.reject(new Error(`HTTP ${r.status}`))
      ),
    [token]
  );
  const menu = useMenu(api, { enabled: Boolean(token) });

  const handleSignOut = async () => {
    try {
      // Revoke the API token as the other portals do; the session is cleared either way.
      await fetch(`${API_BASE}/auth/logout`, {
        method: "POST",
        headers: { Accept: "application/json", Authorization: `Bearer ${session?.accessToken ?? ""}` },
      });
    } catch {
      // ignore
    }
    await signOut({ callbackUrl: "/auth/login/mentor" });
  };

  return (
    <AppShell
      portal="mentor"
      navSections={menu.sections}
      brand={{ title: "CDC Mentor", subtitle: branding?.display_name ?? "IIT (ISM) Dhanbad", homeHref: "/mentor", branding }}
      user={{ name, detail: session?.user?.email ?? "", initials: initials(name, "M") }}
      onSignOut={handleSignOut}
      footer={<ShellFooter />}
    >
      {children}
    </AppShell>
  );
}
