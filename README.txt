FIELDPULSE CRM - CORE PHP + MYSQL
================================

FEATURES
- Seller and Admin login (role-based).
- Admin dashboard shows system totals only. Existing admins can create additional admin accounts.
- Seller captures business photo using the phone camera (back camera preferred).
- GPS latitude/longitude is fetched after photo capture.
- Reverse geocoding uses OpenStreetMap Nominatim to fill a readable address.
- Business name, contact person, mobile, address, photo, GPS, follow-up date and notes are saved in MySQL.
- Follow-up queue sorts overdue/nearest dates first.
- WhatsApp follow-up link opens a pre-filled message.
- Duplicate mobile detection warns about the earlier lead; the new record is still saved and linked to the earlier lead.
- Each seller sees only their own leads. Admin sees system-wide totals, not individual lead records.

INSTALL (XAMPP)
1. Extract FieldPulse_CRM.zip inside C:\xampp\htdocs\
2. Start Apache and MySQL in XAMPP.
3. Open phpMyAdmin: http://localhost/phpmyadmin
4. Import database.sql.
5. Check config/database.php. Default XAMPP credentials are root with blank password.
6. Open http://localhost/FieldPulse_CRM/ (it redirects to login.php).
7. Open http://localhost/FieldPulse_CRM/ (index.php now redirects to login/dashboard).\n   You can also open http://localhost/FieldPulse_CRM/login.php
   Username: admin
   Password: Admin@123
8. Immediately create another admin/change password through MySQL or add password-change feature before production. Delete setup.php after initial setup.
9. New field users can create their own seller ID from the Create your own user ID link on the login page. Only an admin can create another admin.

IMPORTANT CAMERA / GPS NOTES
- Camera and browser geolocation generally require HTTPS or localhost. Test locally at http://localhost/FieldPulse_CRM.
- On a real phone over LAN/public hosting, use HTTPS. Plain http://192.168.x.x may block camera/GPS.
- Allow Camera and Location permissions in the browser.
- Reverse geocoding requires internet access. If it fails, seller can type the address manually; GPS coordinates are still saved if permission succeeds.
- Photo files are stored in uploads/leads/ and their relative path is stored in MySQL.
- The app uses OpenStreetMap Nominatim reverse geocoding. Follow its usage policy for production/high volume. For a large deployment, use a suitable geocoding provider/service.
- WhatsApp opens wa.me; seller must press Send in WhatsApp. The app does not send messages automatically.

SECURITY / PRODUCTION
- Change default admin credentials.
- Use HTTPS, strong passwords, regular database and uploads backups.
- Configure upload limits and web server permissions appropriately.
- Add CSRF protection, audit logs, rate limits and a dedicated database user before production use.
- This is a starter project; test thoroughly before using with real customer data.

GPS REQUIRED / CRM LOCK FEATURE (ADDED)
--------------------------------------
- On every CRM page, the GPS guard requests a fresh browser location.
- Until a location fix is received, a full-screen Location Required lock covers the CRM.
- If location permission is denied, GPS is switched off, or the location becomes unavailable, the lock is shown again.
- When the user returns to the page, location is checked again before CRM access is restored.
- The browser must be given Location permission. On hosted sites, HTTPS is required. localhost is also allowed for local testing.
- This is a browser-side access lock, not a tamper-proof security boundary. A user can bypass client-side checks with developer tools or a modified browser; enforce critical permissions on the server for production.

ANDROID APK / BACKGROUND LIMITATION
-----------------------------------
This ZIP contains the Core PHP website, not an Android Studio project. The GPS guard works while the website/WebView is running and re-checks when the user returns to it. A normal PHP website or WebView JavaScript cannot keep tracking GPS after the app is fully closed or guarantee the app is stopped while it is closed.

For the APK to detect GPS changes while in the background, the Android Studio project must also be updated with native Android location handling (foreground service, visible persistent notification, runtime location permissions, and Android-version-specific background permission where appropriate). Android may restrict or stop background work, and the user must be informed and grant the required permissions. Upload the Android Studio project ZIP to add and test that native part. Do not claim background tracking is active from this PHP ZIP alone.
