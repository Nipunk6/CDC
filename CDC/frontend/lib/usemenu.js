"use client";

import { useEffect, useState } from "react";

import { MENU_ICONS } from "@/lib/menuicons";

// Upgrade 3.9: the signed-in person's menu (GET /api/menu). The backend decides what each role sees and which pages
// a super admin turned off; this only draws it. `reloadKey` refetches (the admin shell passes the path, so a change
// in Settings > Menus shows on the next page); `enabled: false` skips the call on pages nobody is signed in to.

const EMPTY = { sections: [], disabled: [], loaded: false };

/**
 * @param {(path: string) => Promise<any>} api the portal's API helper
 * @param {{ reloadKey?: string, enabled?: boolean }} [options]
 */
export function useMenu(api, { reloadKey = "", enabled = true } = {}) {
  const [menu, setMenu] = useState(EMPTY);

  useEffect(() => {
    if (!enabled) return undefined;
    let cancelled = false;
    api("/menu")
      .then((response) => {
        if (cancelled) return;
        setMenu({
          sections: (response.sections ?? []).map((section) => ({
            heading: section.heading,
            items: section.items.map((item) => ({ ...item, icon: MENU_ICONS[item.icon] ?? MENU_ICONS.dashboard })),
          })),
          disabled: response.disabled ?? [],
          loaded: true,
        });
      })
      .catch(() => !cancelled && setMenu((current) => ({ ...current, loaded: true })));
    return () => {
      cancelled = true;
    };
  }, [api, reloadKey, enabled]);

  return menu;
}

/** True when the page at `pathname` belongs to a menu item that is turned off. */
export const isTurnedOff = (disabled, pathname) => disabled.some((href) => pathname === href || pathname.startsWith(`${href}/`));
