# EduSync Android WebView

Android Studio project that wraps the existing EduSync PHP website in a native Android shell.

- Application ID: `com.edusync.app`
- Language: Kotlin
- Minimum Android: API 24 (Android 7.0)
- Start URL: `http://192.168.137.202/edu/`

## Open and build

1. Install Android Studio (current stable) and Android SDK Platform 35.
2. Extract this ZIP.
3. In Android Studio choose **Open**, then select the `EduSync-Android-WebView` folder.
4. Allow Gradle sync to finish. Use JDK 17 if Android Studio asks.
5. Start the PHP/web server hosting EduSync.
6. Connect the Android phone and server computer to the same Wi-Fi/LAN.
7. On the phone, open a browser and test `http://192.168.137.202/edu/`.
8. Run the app from Android Studio, or choose **Build > Build Bundle(s) / APK(s) > Build APK(s)**.
9. The debug APK is normally at `app/build/outputs/apk/debug/app-debug.apk`.

## Create a signed release APK

1. In Android Studio choose **Build > Generate Signed Bundle / APK**.
2. Select **APK**, then Next.
3. Create or select a keystore. Keep the keystore and passwords private and backed up.
4. Select the `release` build variant and finish.
5. Find the output under `app/release/` or the output path shown by Android Studio.

## Important network notes

- `192.168.137.202` is a private LAN address. The phone must be on a network that can reach that address, and the web server must be running.
- This project enables cleartext HTTP because the supplied URL uses HTTP. HTTP is not encrypted. Use HTTPS with a valid certificate before using real student credentials or deploying outside a trusted test network.
- If the server IP changes, update `START_URL` and `ALLOWED_HOST` in `MainActivity.kt`.
- The server/firewall must allow inbound connections to the web server port.
- WebView cannot connect to a private server over mobile data unless the phone has a route/VPN to that network.

## Included support

- JavaScript and DOM storage for typical PHP web apps
- Back-button navigation
- HTML file input / multi-file selection
- Web geolocation permission for the EduSync host
- External links open in the browser

## Notes / limitations

- This is a WebView wrapper, not a fully rewritten native UI. Existing website pages must be mobile responsive.
- Camera capture through HTML file inputs depends on the website's `<input type="file" accept="image/*" capture>` implementation and Android's document/camera apps.
- WebRTC camera/microphone access (`getUserMedia`) is not granted by this starter project. Add explicit runtime camera/microphone permission handling if your site uses browser-based live video/audio.
- Push notifications, native QR scanning, and background location are not implemented by this starter.
- GPS permission alone does not prove a student is physically in a classroom. Validate coordinates, radius, session, and attendance rules on the PHP server.
