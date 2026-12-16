"use client";

import ErrorState, { useHomeLink } from "@/components/shared/errorstate";

// Upgrade 1.3: custom 404 for any address the portal does not have (and for notFound() calls).
export default function NotFound() {
  const home = useHomeLink();

  return (
    <ErrorState
      code="404"
      title="This page does not exist"
      message="The address may be mistyped, or the page was moved or removed. Check the link, or start again from your dashboard."
      actions={[home, { label: "Go back", onClick: () => window.history.back() }]}
    />
  );
}
