"use client";

import { usePathname } from "next/navigation";
import { signOut, useSession } from "next-auth/react";
import { Box, Container } from "@mui/material";
import { companyApi } from "@/lib/companyapi";
import { useMenu } from "@/lib/usemenu";
import MenuGate from "@/components/shared/menugate";
import { initials } from "@/lib/initials";
import { useBranding } from "@/lib/branding";
import AppShell from "@/components/shared/appshell";
import ShellFooter from "@/components/shared/shellfooter";

const handleSignOut = async () => {
  try {
    await companyApi("/auth/logout", { method: "POST" }); // revoke the Sanctum token server-side
  } catch {
    // ignore - the client session is cleared regardless
  }
  await signOut({ callbackUrl: "/auth/login/recruiter" });
};

// PU.3: a thin wrapper. Layout and navigation are the shared AppShell; the menu comes from GET /api/menu (upgrade 3.9).
export default function CompanyShell({
  children,
}) {
  const pathname = usePathname();
  const { data: session } = useSession();
  const branding = useBranding();
  const menu = useMenu(companyApi, { enabled: pathname !== "/company/register" });

  // Registration is a public page: no sidebar, because nobody is signed in yet.
  if (pathname === "/company/register") {
    return (
      <Box sx={{ minHeight: "100vh", display: "flex", flexDirection: "column", bgcolor: "background.default" }}>
        <Container maxWidth="xl" sx={{ py: 4, flex: 1 }}>
          {children}
        </Container>
        <Container maxWidth="xl" component="footer" sx={{ py: 2 }}>
          <ShellFooter />
        </Container>
      </Box>
    );
  }

  const name = session?.user?.name ?? "Recruiter";

  return (
    <AppShell
      portal="company"
      navSections={menu.sections}
      brand={{ title: "CDC Recruiter", subtitle: branding?.display_name ?? "IIT (ISM) Dhanbad", homeHref: "/company", branding }}
      user={{ name, detail: session?.user?.email ?? "", initials: initials(name, "R"), profileHref: "/company/profile" }}
      onSignOut={handleSignOut}
      notificationsHref="/company/notifications"
      footer={<ShellFooter />}
    >
      <MenuGate menu={menu}>{children}</MenuGate>
    </AppShell>
  );
}
