// Windows app for the CDC Placement Portal (step 1): one window on the hosted portal. The website and API are unchanged;
// this only shows them. Set PORTAL_URL to the hosted address; it defaults to the local dev site.
const { app, BrowserWindow, shell } = require("electron");
const { startBackground } = require("./background");
const fs = require("node:fs");
const path = require("node:path");

// The address is set in package.json "portal" before building the installer; PORTAL_URL overrides it for testing.
// Local dev uses "localhost": the sign-in library builds its links on localhost, so 127.0.0.1 would count as another site.
const PORTAL_URL = process.env.PORTAL_URL || require("./package.json").portal.url;
const PORTAL_ORIGIN = new URL(PORTAL_URL).origin;
const OFFLINE_PAGE = path.join(__dirname, "offline.html");
const stateFile = () => path.join(app.getPath("userData"), "window-state.json");

const isPortal = (url) => {
  try {
    return new URL(url).origin === PORTAL_ORIGIN;
  } catch {
    return false;
  }
};

function readState() {
  try {
    return JSON.parse(fs.readFileSync(stateFile(), "utf8"));
  } catch {
    return {};
  }
}

function createWindow() {
  const state = readState();
  const win = new BrowserWindow({
    width: state.width || 1280,
    height: state.height || 800,
    x: state.x,
    y: state.y,
    minWidth: 900,
    minHeight: 600,
    title: "CDC Placement Portal",
    icon: path.join(__dirname, "icon.png"),
    autoHideMenuBar: true,
    show: !process.argv.includes("--hidden"),
    webPreferences: { contextIsolation: true, nodeIntegration: false, sandbox: true },
  });
  if (state.maximized && !process.argv.includes("--hidden")) win.maximize();

  // Remember size, position and the last portal page. Closing the window only hides it to the tray (notifications keep
  // coming); "Quit" in the tray menu really ends the app.
  win.on("close", (event) => {
    const current = win.webContents.getURL();
    const saved = { ...win.getNormalBounds(), maximized: win.isMaximized(), lastUrl: isPortal(current) ? current : state.lastUrl };
    fs.writeFileSync(stateFile(), JSON.stringify(saved));
    if (!app.isQuitting) {
      event.preventDefault();
      win.hide();
    }
  });

  // Only the portal opens inside the app; every other link goes to the normal browser.
  win.webContents.setWindowOpenHandler(({ url }) => {
    if (isPortal(url)) return { action: "allow" };
    if (url.startsWith("https://") || url.startsWith("http://") || url.startsWith("mailto:")) shell.openExternal(url);
    return { action: "deny" };
  });
  win.webContents.on("will-navigate", (event, url) => {
    if (isPortal(url) || url.startsWith("file://")) return;
    event.preventDefault();
    if (url.startsWith("https://") || url.startsWith("http://")) shell.openExternal(url);
  });

  // No connection or the server is down: a friendly page that retries, instead of a browser error.
  win.webContents.on("did-fail-load", (_event, code, description, url, isMainFrame) => {
    if (!isMainFrame || code === -3 || !isPortal(url)) return; // -3 = navigation aborted (e.g. a redirect), not an error
    console.log(`[desktop] could not load ${url}: ${description}`);
    win.loadFile(OFFLINE_PAGE, { query: { url } });
  });
  win.webContents.on("did-finish-load", () => console.log(`[desktop] loaded ${win.webContents.getURL()}`));

  // Downloads (Excel, PDF): Electron asks where to save; when done, the file is shown in its folder.
  win.webContents.session.on("will-download", (_event, item) => {
    item.once("done", (_e, result) => {
      if (result === "completed") shell.showItemInFolder(item.getSavePath());
    });
  });

  win.loadURL(isPortal(state.lastUrl) ? state.lastUrl : PORTAL_URL);
  return win;
}

function showWindow(win) {
  if (win.isMinimized()) win.restore();
  win.show();
  win.focus();
}

// One copy of the app: opening it again brings the existing window forward.
if (!app.requestSingleInstanceLock()) {
  app.quit();
} else {
  app.on("second-instance", () => {
    const [win] = BrowserWindow.getAllWindows();
    if (win) showWindow(win);
  });
  app.on("before-quit", () => {
    app.isQuitting = true;
  });
  app.whenReady().then(() => {
    app.setAppUserModelId("in.ac.iitism.cdc.portal"); // Windows needs it to show notifications under the app's name
    const win = createWindow();
    startBackground({ win, portalUrl: PORTAL_URL, isPortal, showWindow, icon: path.join(__dirname, "icon.png") });
    // Installed copies update themselves from the GitHub release; `npm start` copies never do.
    if (app.isPackaged) require("electron-updater").autoUpdater.checkForUpdatesAndNotify().catch(() => {});
  });
}
