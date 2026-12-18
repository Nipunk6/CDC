// Step 2: what the app does while it runs in the background — tray icon with the unread count, Windows notifications
// for new portal notices, and "Start with Windows". It reads the same data the website's bell icon shows.
const { app, Menu, Notification, Tray, nativeImage, net } = require("electron");

// The backend API (the website's NEXT_PUBLIC_API_URL), from package.json "portal"; PORTAL_API_URL overrides it.
const API_URL = (process.env.PORTAL_API_URL || require("./package.json").portal.apiUrl).replace(/\/$/, "");
const POLL_MS = 60 * 1000;
const MAX_POPUPS = 3; // more new notices than this at once get one summary pop-up

function startBackground({ win, portalUrl, isPortal, showWindow, icon }) {
  const tray = new Tray(nativeImage.createFromPath(icon).resize({ width: 16, height: 16 }));
  let unread = 0;
  let seen = null; // ids already known; null until the first check, so old notices never pop up

  const openPage = (link) => {
    const target = link ? new URL(link, portalUrl).toString() : null;
    if (target && isPortal(target)) win.loadURL(target);
    showWindow(win);
  };

  // Started from `npm start` the login item must point at this folder; an installed app points at itself.
  const loginItem = (openAtLogin) => ({ openAtLogin, path: process.execPath, args: [...(app.isPackaged ? [] : [app.getAppPath()]), "--hidden"] });

  const refreshTray = () => {
    tray.setToolTip(unread > 0 ? `CDC Placement Portal — ${unread} unread` : "CDC Placement Portal");
    tray.setContextMenu(
      Menu.buildFromTemplate([
        { label: unread > 0 ? `Open portal (${unread} unread)` : "Open portal", click: () => showWindow(win) },
        { type: "separator" },
        {
          label: "Start with Windows",
          type: "checkbox",
          checked: app.getLoginItemSettings(loginItem(true)).openAtLogin,
          click: (item) => app.setLoginItemSettings(loginItem(item.checked)),
        },
        { type: "separator" },
        { label: "Quit", click: () => app.quit() },
      ])
    );
    win.setOverlayIcon(unread > 0 ? nativeImage.createFromPath(icon).resize({ width: 16, height: 16 }) : null, unread > 0 ? `${unread} unread` : "");
  };

  const popup = (title, body, link) => {
    const n = new Notification({ title, body, icon });
    n.on("click", () => openPage(link));
    n.show();
  };

  async function check() {
    try {
      // The signed-in user's API token, from the website's own session (the app's cookies).
      const session = await win.webContents.session.fetch(new URL("/api/auth/session", portalUrl).toString()).then((r) => r.json());
      if (!session?.accessToken) {
        unread = 0;
        seen = null; // signed out: start fresh at the next sign-in
        return;
      }
      const res = await net.fetch(`${API_URL}/auth/notifications`, { headers: { Accept: "application/json", Authorization: `Bearer ${session.accessToken}` } });
      if (!res.ok) return;
      const data = await res.json();
      unread = Number(data.unread_count) || 0;

      const list = Array.isArray(data.notifications) ? data.notifications : [];
      const fresh = seen ? list.filter((n) => !seen.has(n.id) && !n.read_at) : [];
      seen = new Set(list.map((n) => n.id));
      console.log(`[desktop] notifications: ${unread} unread, ${fresh.length} new`);
      if (fresh.length > MAX_POPUPS) {
        popup("CDC Placement Portal", `You have ${fresh.length} new notifications.`, null);
      } else {
        for (const n of fresh) popup(n.title || "CDC Placement Portal", n.message || "", n.link);
      }
    } catch {
      // Offline or the portal is down: keep the last count and try again at the next check.
    } finally {
      refreshTray();
    }
  }

  tray.on("click", () => showWindow(win));
  refreshTray();
  check();
  setInterval(check, POLL_MS);
  // Signing in or out changes what there is to show: check soon after any page load.
  win.webContents.on("did-finish-load", () => setTimeout(check, 2000));
}

module.exports = { startBackground };
