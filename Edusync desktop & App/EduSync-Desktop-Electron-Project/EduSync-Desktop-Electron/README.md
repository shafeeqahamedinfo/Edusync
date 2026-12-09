# EduSync Desktop – Electron

Wraps the existing EduSync PHP website in a Windows/Linux desktop window.
Live classrooms use native desktop fullscreen, including when the server is reached over HTTP.

Website: `http://192.168.137.202/edu`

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
The desktop app connects to the laptop hosting EduSync at `http://192.168.137.202/edu`. Keep the laptop and client device on the same network, start Apache in XAMPP, and test that address from the client device. If the laptop's Wi-Fi IP changes, update `START_URL` and `ALLOWED_ORIGIN` in `src/main.js` and rebuild. The laptop firewall must allow inbound HTTP (port 80).

## Security
The supplied URL uses unencrypted HTTP. Login credentials and session data are not encrypted in transit. Deploy HTTPS with a valid certificate before real student use or distribution outside a trusted test network.

This is a desktop wrapper, not a rewrite of the website. The PHP/MySQL backend remains on the server. The computer needs network access whenever EduSync is used. Geolocation permission is allowed only for the configured EduSync origin. Camera, microphone, notifications and native QR scanning may need additional implementation depending on the website.


## Custom EduSync logo

The supplied EduSync logo is installed as:
- `assets/icon.ico` for the Windows installer and app icon
- `assets/icon.png` for Linux application packaging

The installer and desktop application use this logo when rebuilt.
