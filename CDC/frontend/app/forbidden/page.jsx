"use client";

import { signOut } from "next-auth/react";
import ErrorState, { useHomeLink } from "@/components/shared/errorstate";

// Upgrade 1.3: where proxy.js sends someone who opens another portal's page (for example a student opening /admin).
export default function Forbidden() {
  const home = useHomeLink();

  return (
    <ErrorState
      code="403"
      title="You do not have access to this page"
      message="This page belongs to another portal. Go back to your own dashboard, or sign out and sign in with the account that has access."
      actions={[home, { label: "Sign out", onClick: () => void signOut({ callbackUrl: "/auth/login" }) }]}
    />
  );
}
