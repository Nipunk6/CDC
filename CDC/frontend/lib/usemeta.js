"use client";

import { useEffect, useState } from "react";

// Display rules from GET /api/meta (offer categories, what a selection means, block-scope labels). The backend owns
// these rules (App\Services\BlockingPolicy, JobPosting::OFFER_CATEGORIES); screens only show them. Fetched once per tab.
const EMPTY = { offer_categories: {}, offer_consequences: {}, block_scope_labels: {} };
let cached = null;

export default function useMeta(api) {
  const [meta, setMeta] = useState(() => cached ?? EMPTY);

  useEffect(() => {
    if (cached) return;
    let cancelled = false;
    api("/meta")
      .then((response) => {
        cached = response;
        if (!cancelled) setMeta(response);
      })
      .catch(() => {
        // the fields that use it stay empty until the next page load
      });
    return () => {
      cancelled = true;
    };
  }, [api]);

  return meta;
}

/** Offer categories a cycle of this type offers (an internship cycle offers only "Internship"). */
export const offerCategoriesFor = (meta, cycleType) => meta.offer_categories[cycleType === "internship" ? "internship" : "fulltime"] ?? [];
