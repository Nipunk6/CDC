"use client";

import { useEffect, useState } from "react";
import { usePathname } from "next/navigation";
import { signOut, useSession } from "next-auth/react";
import { adminApi } from "@/lib/adminapi";
import { useMenu } from "@/lib/usemenu";
import { initials } from "@/lib/initials";
import { useBranding } from "@/lib/branding";
import AppShell from "@/components/shared/appshell";
import ShellFooter from "@/components/shared/shellfooter";
import StudentSearch from "@/components/admin/studentsearch";
import AccessGate from "@/components/admin/access/accessgate";
import MenuGate from "@/components/shared/menugate";
import { AccessProvider, useAccess } from "@/lib/access";

const handleSignOut = async () => {
  try {
    await adminApi("/auth/logout", { method: "POST" }); // revoke the Sanctum token server-side
  } catch {
    // ignore - the client session is cleared regardless
  }
  await signOut({ callbackUrl: "/auth/login/admin" });
};

// PU.3: a thin wrapper. Layout and navigation are the shared AppShell; the menu comes from GET /api/menu (upgrade 3.9).
// Staff roles: AccessProvider loads the person's access; the sidebar shows only what they can open and AccessGate
// guards every page (profile completion first, then the page's permission).
export default function AdminShell({
  children,
}) {
  return (
    <AccessProvider>
      <AdminShellInner>{children}</AdminShellInner>
    </AccessProvider>
  );
}

function AdminShellInner({
  children,
}) {
  const pathname = usePathname();
  const { data: session } = useSession();
  const [unreadNotifications, setUnreadNotifications] = useState(0);
  const branding = useBranding();
  const { can } = useAccess();
  const menu = useMenu(adminApi, { reloadKey: pathname });

  useEffect(() => {
    const run = async () => {
      try {
        const response = await adminApi(`/auth/notifications?ts=${Date.now()}`);
        setUnreadNotifications(response.unread_count ?? 0);
      } catch {
        // Keep navigation resilient even if notification fetch fails.
        setUnreadNotifications(0);
      }
    };

    const handleNotificationsUpdated = (event) => {
      const customEvent = event;
      if (typeof customEvent.detail === "number") {
        setUnreadNotifications(customEvent.detail);
        return;
      }

      void run();
    };

    window.addEventListener("admin-notifications-updated", handleNotificationsUpdated);

    void run();

    return () => {
      window.removeEventListener("admin-notifications-updated", handleNotificationsUpdated);
    };
  }, [pathname]);

  const name = session?.user?.name ?? "Admin";

  return (
    <AppShell
      portal="admin"
      navSections={menu.sections}
      brand={{ title: "CDC Admin", subtitle: branding?.display_name ?? "IIT (ISM) Dhanbad", homeHref: "/admin", branding }}
      user={{ name, detail: session?.user?.email ?? "", initials: initials(name, "A"), profileHref: "/admin/settings?tab=account" }}
      onSignOut={handleSignOut}
      notificationsCount={unreadNotifications}
      notificationsHref="/admin/notifications"
      utilities={can("students", "read") ? <StudentSearch /> : null}
      footer={<ShellFooter />}
    >
      <AccessGate>
        <MenuGate menu={menu}>{children}</MenuGate>
      </AccessGate>
    </AppShell>
  );
}
