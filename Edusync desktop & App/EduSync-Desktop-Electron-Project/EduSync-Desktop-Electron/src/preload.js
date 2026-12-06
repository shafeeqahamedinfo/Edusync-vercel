const { contextBridge } = require("electron");
contextBridge.exposeInMainWorld("eduSyncDesktop", {
  appName: "EduSync",
  platform: process.platform
});
