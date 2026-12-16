"use client";

import { useEffect, useState } from "react";

// Programme → branches as the backend decides it (App\Support\ProgrammeCatalogue: built-ins plus active custom rows).
export default function useCatalogue(api) {
  const [catalogue, setCatalogue] = useState({});

  useEffect(() => {
    let cancelled = false;
    api("/programme-branches")
      .then((response) => {
        if (!cancelled) setCatalogue(response.catalogue ?? {});
      })
      .catch(() => {
        // the programme lists stay empty until the next page load
      });
    return () => {
      cancelled = true;
    };
  }, [api]);

  return catalogue;
}

// "B.Tech (4 Year) / ..." → "B.Tech" for compact table cells.
export const shortProgramme = (programme) => String(programme ?? "").split(/[(/]/)[0].trim() || programme;
