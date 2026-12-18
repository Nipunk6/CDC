# CDC Placement Portal — Windows app

An Electron window on the hosted portal. The website and API are unchanged; this app only shows them.

```powershell
cd CDC/desktop
npm install
npm start                                            # opens http://localhost:3000 (local dev site)
$env:PORTAL_URL = "https://placement.example.ac.in/"; $env:PORTAL_API_URL = "https://api.placement.example.ac.in/api"; npm start   # hosted portal
```

What it does (step 1):
- Opens the portal, at the last page used, and remembers the window size and position.
- Only the portal opens inside the app; other links open in the normal browser.
- Downloads ask where to save, then show the file in its folder.
- No connection: a "Can't reach the portal" page that retries every 10 seconds.
- Only one copy runs; opening it again brings the window forward.

Step 2:
- Tray icon: click to open; right-click for Open portal, Start with Windows, Quit. The tooltip shows the unread count.
- Closing the window keeps the app in the tray; "Quit" ends it.
- Every minute it checks the signed-in user's portal notifications (the bell icon's list) and shows a Windows
  pop-up for each new one; clicking it opens that page. Notices from before the app started never pop up.
- "Start with Windows" starts the app hidden in the tray at login.

Steps 3–4:
- `npm run dist` builds the installer locally: `dist/CDC-Portal-Setup.exe`.
- Release: set the repository variables PORTAL_URL and PORTAL_API_URL (hosted addresses), raise "version" in
  package.json, commit, push a tag `desktop-v<version>`. `.github/workflows/desktop-release.yml` publishes the
  installer as a GitHub release; installed copies update from it on their next start.
- After the first release, set NEXT_PUBLIC_DESKTOP_APP_URL on the website to
  `https://github.com/Nipunk6/CDC/releases/latest/download/CDC-Portal-Setup.exe`: the home page and login pages
  then show "Download the Windows app" (never inside the app itself). Unset, no link is shown.
