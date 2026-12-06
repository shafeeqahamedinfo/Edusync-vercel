# EduSync Desktop – Electron

Wraps the existing EduSync PHP website in a Windows/Linux desktop window.
Live classrooms use native desktop fullscreen, including when the server is reached over HTTP.

Website: `http://10.61.92.80/edu`

## Requirements
- Node.js 20 LTS or newer
- npm
- Network access to the EduSync PHP server

## Install and run
```bash
npm install
npm start
```

## Windows installer
Run on Windows:
```bash
npm run dist:win
```
Installer output: `release/EduSync Setup 1.0.0.exe`

## Linux installers
Run on Linux:
```bash
npm run dist:linux
```
Outputs include an AppImage and Debian `.deb` package in `release/`.

Build each platform on its own OS for the most reliable result. Windows installer builds should be run on Windows; Linux builds on Linux. This project configures x64 targets.

## Change the server URL
Edit `START_URL` and `ALLOWED_ORIGIN` in `src/main.js`.

## Troubleshooting
The IP `10.61.92.80` is private. The computer must be on a Wi-Fi/LAN or VPN that can reach the PHP server. Test `http://10.61.92.80/edu` in the computer browser first. The PHP server must be running and its firewall must allow connections.

## Security
The supplied URL uses unencrypted HTTP. Login credentials and session data are not encrypted in transit. Deploy HTTPS with a valid certificate before real student use or distribution outside a trusted test network.

This is a desktop wrapper, not a rewrite of the website. The PHP/MySQL backend remains on the server. The computer needs network access whenever EduSync is used. Geolocation permission is allowed only for the configured EduSync origin. Camera, microphone, notifications and native QR scanning may need additional implementation depending on the website.


## Custom EduSync logo

The supplied EduSync logo is installed as:
- `assets/icon.ico` for the Windows installer and app icon
- `assets/icon.png` for Linux application packaging

The installer and desktop application use this logo when rebuilt.
