FIELDPULSE CRM  (Core PHP + MySQL)
==================================

WHAT'S INCLUDED
- Role-based login (Seller and Admin). There is NO public sign-up.
- Only an administrator can create new users (Admin > Create a User, with a role choice).
- New lead flow: 1) fill in the details form, press Next, 2) take your selfie, 3) take the store or road photo, then save.
- GPS is captured automatically. Online reverse-geocoded addresses are cached on the same device; when offline, the app can reuse the nearest cached address within 1.5 km (it cannot guarantee a new full street address for an uncached area).
- "Already visited" notice: a lead is a duplicate ONLY when the business name is the same AND the place is the same
  (same address text, or GPS within 100 m). Same mobile number or same person name alone is NOT a duplicate, because
  different firms can share a SIM. When it matches, the app shows who saved it, how many follow-ups and when the last one was.
- Message center: WhatsApp-style and email-style composer with 17 ready-made message packets (search, categories,
  live preview). EMAIL IS SENT DIRECTLY BY THE SERVER (SMTP, see config/mail.php). WhatsApp opens wa.me. Every send is logged.
- Activity log for every user: messages sent (who, when, text), calls, status changes, new leads, logins and logouts,
  in date and time order, as an animated timeline. Users see their own log. Admins can open any user's log.
  Excel log (.xlsx): users download their own, admins download any user's log or all users together.
- Business Radar: each lead stores a business category; from a GPS lead, sellers can search nearby OpenStreetMap businesses of the same category, identify likely CRM duplicates, and create a new lead from a discovered prospect. Live discovery requires internet and depends on OpenStreetMap coverage.
- Activity Log KPI counts query the complete email/WhatsApp/call history; the visual timeline remains limited to the latest 600 entries.
- Follow-up reminders are suppressed for the rest of the day after a seller contacts that lead/contact by message, WhatsApp, email, call or follow-up action; same contact/mobile duplicates are also suppressed.
- Offline Smart Mode: the New Lead form can queue lead details, GPS, notes and both photos in IndexedDB when the network is unavailable; queued leads sync automatically when the connection returns and the app is open. A stable offline reference prevents duplicate creation on retries.
- Follow-up reminder popup: repeats at 2-hour intervals until the seller closes it or opens a reminder action; then it stays dismissed for that day and can appear again the next day. The popup is compact and mobile-responsive.
- Plain, instant LOG IN and LOG OUT (no animations).
- Admin dashboard with totals, area breakdown, team audit trail and account list.
- Everything in the interface is in English.

INSTALL (XAMPP)
1. Extract FieldPulse_CRM.zip inside C:\xampp\htdocs\
2. Start Apache and MySQL in XAMPP.
3. Open phpMyAdmin (http://localhost/phpmyadmin) and import database.sql.
4. Check config/database.php. Default XAMPP credentials are root with a blank password.
5. Open http://localhost/FieldPulse_CRM/ . With an empty database the login page asks you to create the first
   administrator account. After that, new accounts can only be created by an admin.
6. Existing installations are upgraded automatically when the app connects (new email column, 'email' activity type,
   user_events table). Back up your database before deploying.

OFFLINE SMART MODE NOTES
- Open the app once while online so the browser can cache the app shell and local GPS-to-address cache. Offline address autofill only works for locations previously reverse-geocoded on that same device. Offline storage uses IndexedDB in the same browser/device.
- Offline lead records remain on that device until the seller opens the app with internet access and the records sync successfully. Do not clear browser site data before syncing.
- Keep the seller signed in; if the session expires, sign in again and reopen the dashboard to continue syncing.
- Offline mode supports new lead capture, the lead's notes, GPS values and the required selfie + store/road photos. Message sending and other server-only actions still need internet.

CAMERA / GPS NOTES
- Camera and GPS need HTTPS (or http://localhost). Plain http://192.168.x.x is blocked by most phone browsers.
- Allow Camera and Location permissions in the browser.
- Address lookup uses OpenStreetMap Nominatim with BigDataCloud as a fallback. Follow their usage policies in production.

EMAIL SETUP (required once)
- Open config/mail.php and fill in SMTP host, port, username and password. For Gmail use an App Password
  (Google Account > Security > 2-Step Verification > App passwords) with smtp.gmail.com, port 587, tls.
- Press "Send Email Now": the server sends it. If sending fails, the user sees "Email NOT sent" and nothing is logged as sent.

MESSAGING NOTES
- WhatsApp cannot be sent silently without the paid WhatsApp Business API, so it still opens WhatsApp with the message ready.
- 10-digit mobile numbers are sent to WhatsApp with country code 91 added. Change wa_number() in includes/leads.php.
- Edit the message packets in includes/templates.php. Placeholders: {person}, {business}, {sender}.

LOGS
- logs/ is protected by .htaccess (Apache). If you use another web server, block web access to logs/ in its config.
- The Excel log is built from the database (full history), so it is always complete. A plain text copy is also kept in logs/.
- Excel export needs PHP's zip extension (enabled by default in XAMPP).

SECURITY / PRODUCTION
- Use HTTPS, strong passwords and regular database and uploads backups. Use a dedicated MySQL user, not root.
- The first-run screen creates an administrator only while the users table is empty. Create your admin right after import.
- Consider adding rate limiting for login attempts and a password-change page.
