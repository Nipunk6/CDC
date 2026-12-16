"use client";

import { useEffect } from "react";
import ErrorState, { useHomeLink } from "@/components/shared/errorstate";

// Route error boundary: a page crashed while showing. Upgrade 1.3: same look as the 404 and 403 screens.
export default function GlobalRouteError({ error, reset }) {
  const home = useHomeLink();

  useEffect(() => {
    console.error("Route error boundary caught an error:", error);
  }, [error]);

  return (
    <ErrorState
      code="500"
      title="This page could not be shown"
      message="Something went wrong while loading it. Try again; if it keeps happening, tell the CDC office what you were doing."
      actions={[{ label: "Try again", onClick: reset }, home]}
    />
  );
}
