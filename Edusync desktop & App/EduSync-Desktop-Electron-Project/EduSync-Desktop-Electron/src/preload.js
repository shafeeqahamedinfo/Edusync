const { contextBridge, ipcRenderer } = require("electron");

let fullscreenActive = ipcRenderer.sendSync("edusync:fullscreen-state");
ipcRenderer.on("edusync:fullscreen-changed", (_event, active) => {
  fullscreenActive = Boolean(active);
});

contextBridge.exposeInMainWorld("eduSyncDesktop", {
  appName: "EduSync",
  platform: process.platform,
  fullscreen: {
    isActive: () => fullscreenActive,
    setActive: (active) => ipcRenderer.invoke("edusync:set-fullscreen", Boolean(active)),
    onChange: (callback) => {
      const listener = (_event, active) => callback(Boolean(active));
      ipcRenderer.on("edusync:fullscreen-changed", listener);
      return () => ipcRenderer.removeListener("edusync:fullscreen-changed", listener);
    }
  }
});
