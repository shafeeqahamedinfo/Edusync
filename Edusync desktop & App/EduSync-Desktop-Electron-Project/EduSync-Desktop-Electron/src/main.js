const { app, BrowserWindow, shell, session, dialog, ipcMain } = require("electron");

const START_URL = "http://192.168.137.202/edu";
const ALLOWED_ORIGIN = "http://192.168.137.202";
let win;

function isEduSyncUrl(raw) {
  try { return new URL(raw).origin === ALLOWED_ORIGIN; }
  catch { return false; }
}

function isTrustedFullscreenRequest(event) {
  return !!(
    win &&
    event.sender === win.webContents &&
    event.senderFrame === event.sender.mainFrame &&
    isEduSyncUrl(event.senderFrame.url)
  );
}

function createWindow() {
  win = new BrowserWindow({
    width: 1366, height: 900, minWidth: 900, minHeight: 650,
    show: false, autoHideMenuBar: true, title: "EduSync",
    backgroundColor: "#f4f6f9",
    webPreferences: {
      preload: require("path").join(__dirname, "preload.js"),
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: true,
      webSecurity: true
    }
  });

  const notifyFullscreenChange = () => {
    if (win && !win.isDestroyed()) {
      win.webContents.send("edusync:fullscreen-changed", win.isFullScreen());
    }
  };
  win.on("enter-full-screen", notifyFullscreenChange);
  win.on("leave-full-screen", notifyFullscreenChange);
  win.once("ready-to-show", () => win.show());

  win.webContents.setWindowOpenHandler(({ url }) => {
    if (isEduSyncUrl(url)) return { action: "allow" };
    shell.openExternal(url);
    return { action: "deny" };
  });

  win.webContents.on("will-navigate", (event, url) => {
    if (!isEduSyncUrl(url)) {
      event.preventDefault();
      shell.openExternal(url);
    }
  });

  win.webContents.on("did-fail-load", (_e, code, description, url, mainFrame) => {
    if (mainFrame && isEduSyncUrl(url) && win && !win.isDestroyed()) {
      dialog.showMessageBox(win, {
        type: "warning",
        title: "EduSync connection problem",
        message: "Unable to connect to the EduSync server.",
        detail: `Check your Wi-Fi/VPN, server status and firewall.\n\n${url}\n${description} (${code})`,
        buttons: ["Retry", "Close"]
      }).then(({ response }) => {
        if (response === 0 && win && !win.isDestroyed()) win.loadURL(START_URL);
      });
    }
  });

  win.loadURL(START_URL);
  win.on("closed", () => { win = null; });
}

app.whenReady().then(() => {
  ipcMain.on("edusync:fullscreen-state", (event) => {
    event.returnValue = isTrustedFullscreenRequest(event) && win.isFullScreen();
  });
  ipcMain.handle("edusync:set-fullscreen", (event, enabled) => {
    if (!isTrustedFullscreenRequest(event) || !win || win.isDestroyed()) return false;
    win.setFullScreen(Boolean(enabled));
    return true;
  });

  session.defaultSession.setPermissionRequestHandler((webContents, permission, callback, details) => {
    const origin = details.requestingUrl || webContents.getURL();
    callback(permission === "geolocation" && isEduSyncUrl(origin));
  });
  createWindow();
  app.on("activate", () => {
    if (BrowserWindow.getAllWindows().length === 0) createWindow();
  });
});

app.on("window-all-closed", () => {
  if (process.platform !== "darwin") app.quit();
});
