"use client";

import { usePathname } from "next/navigation";

import ErrorState, { useHomeLink } from "@/components/shared/errorstate";
import { isTurnedOff } from "@/lib/usemenu";

// Upgrade 3.9: a page whose menu item a super admin turned off shows this instead (the API refuses it too). The page
// waits for the menu's first answer, so a turned-off page never starts loading its own data.
export default function MenuGate({ menu, children }) {
  const pathname = usePathname();
  const home = useHomeLink();

  if (!menu.loaded) return null;
  if (!isTurnedOff(menu.disabled, pathname)) return children;

  return (
    <ErrorState
      compact
      code="403"
      title="This page is turned off"
      message="The CDC has turned this page off for now. Everything else in the portal still works."
      actions={[home]}
    />
  );
}
