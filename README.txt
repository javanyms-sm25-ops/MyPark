README
======

MyPark - Smart Parking Management System

AMCS2194 Mini Project submission. Windows / localhost installation guide. Documentation revision
1.0, checked on 10 December 2026.

MyPark manages drivers, vehicles, parking sessions/passes, wallet payments, compounds, employee
operations and support. This guide covers installation on another computer.

1. Project information
======================

Item                     Project information
----------------------   ---------------------------------------------------------------------------
Project / course         MyPark - Smart Parking Management System; AMCS2194 Mini Project.

Technologies             PHP, HTML, CSS, JavaScript, MariaDB and XAMPP/phpMyAdmin.

Application release      Not specified. Documentation revision: 1.0.

Developer / student ID   Derrell Soong Kuang Xu - 25SMD07407

Developer / student ID   Ivan Fauzi Ramadhani Lee Ai Wan - 25SMD05017

Developer / student ID   Javan Yii Ming Sheng - 25SMD08982

Repository               https://github.com/javanyms-sm25-ops/MyPark

Live website             No live URL was supplied. Use the localhost installation below.

2. System requirements
======================

Software / component     Requirement
----------------------   ---------------------------------------------------------------------------
Operating system         Windows 10 or 11 for the installation procedure below.

XAMPP / Apache           A PHP-capable XAMPP installation. This computer's Apache is 2.4.65 (Win64).

PHP runtime              PHP 8.1 or later is required by the source syntax. Apache PHP and CLI PHP
                         were both verified as 8.5.12; use that tested runtime where practical.

Database                 MariaDB is required for the supplied SQL dialect. Installed MariaDB binary:
                         10.11.16. Do not assume the SQL is directly portable to Oracle MySQL.

Database interface       XAMPP phpMyAdmin, or the MariaDB command-line client.

Web browser              A current Chrome, Edge or Firefox with JavaScript enabled; desktop and
                         mobile layouts are implemented.

Internet access          Required for reCAPTCHA login and configured external services; also used by
                         fonts, QR rendering and camera OCR downloads.

Download XAMPP from https://www.apachefriends.org/. The exact XAMPP installer release was not
identified; select a package/runtime meeting the requirements above.

2.1 PHP extensions and local dependencies
-----------------------------------------

Extension / component         Purpose
---------------------------   ----------------------------------------------------------------------
PDO and pdo_mysql             Connection to the application's MariaDB database.

cURL and OpenSSL              reCAPTCHA, Google sign-in, PayPal Sandbox and SMTP. cURL must support
                              SMTP/SMTPS and a trusted CA certificate bundle.

Fileinfo and file uploads     Validate uploaded profile, OKU and operational evidence images. Allow
                              at least 2 MB uploads and a larger POST body limit.

mbstring and zlib             Bundled attendance PDF and Excel export libraries.

pdo_sqlite (legacy only)      Read older SQLite archives during migration, if such archives are
                              present.

Sessions and writable paths   PHP session.save_path and upload temporary directory must be writable.
                              Keep session storage outside the web root. Custom parking-layout image
                              storage must also be writable when used.

The listed extensions were present in the inspected Apache PHP configuration at
C:\xampp\php\php.ini. Restart Apache after changing php.ini. Terminal PHP and Apache can use
different settings: check Apache through XAMPP Dashboard > PHPInfo rather than relying on php -v
alone.

No Composer or npm installation step is required by the current package. Report dependencies are
bundled under includes/report-libraries/ (tFPDF 1.34 and SimpleXLSXGen 1.5.17). Keep their licence
files.

3. Files included in the submission
===================================

    mypark/                         Recommended extracted folder name
      index.php                     Public home
      router.php                    PHP development-server router
      README.txt                    Installation guide (plain text)
      README.docx                   Editable installation guide
      README.pdf                    Printable installation guide
      pages/
        login.php / register.php     Authentication entry points
        account/                    Profile, security and OKU verification
        parking/                    Finder, booking, sessions and passes
        payments/                   Wallet, checkout, receipts, compounds
        support/                    FAQ, feedback and e-tickets
      admin/  superadmin/  staff/    Role-based portals
      api/                          Authenticated data endpoints
      assets/
        css/  js/                   Styles and browser interactions
        images/brand/               Existing MyPark logos and favicon
        images/help/  images/ui/     Help imagery and loading animation
        images/parkingmaps/          Parking location images
      config/                       Database settings and local integrations
        smtp.local.php / recaptcha.local.php / maps.local.php
        google-oauth.local.php / paypal.local.php
      includes/                     Shared PHP services and report libraries
      sql/database.sql              Schema, catalogue and fictional demo data
      sql/migrations/               Feature-specific upgrade SQL
      scripts/                      Migration and maintenance commands
      storage/                      Runtime/legacy storage; keep private
      tests/                        Supplied PHP checks and SQL fixtures

The source folder on the development machine is named Carparking (Mini project). For a portable
installation, copy its contents into the new mypark folder. Preserve all source directories; do not
submit real local secrets, user uploads or private database backups.

4. Installation and configuration
=================================

4.1 Install the application and database
----------------------------------------

Step 1 - Start XAMPP

Install XAMPP at C:\xampp, adjusting paths if needed. In XAMPP Control Panel, start Apache and MySQL
(the service label used for MariaDB). Check the service logs for startup failures.

Step 2 - Copy the full project

Extract the full project into C:\xampp\htdocs\mypark, with index.php beside pages/, includes/ and
sql/. Copy the actual project, not the development machine's htdocs/mypark forwarding files, which
depend on its original source path.

    C:\xampp\htdocs\mypark\index.php
    C:\xampp\htdocs\mypark\sql\database.sql

Step 3 - Import a fresh database

Open http://localhost/phpmyadmin/. From the server-level Import tab, select sql/database.sql from
this project and click Import/Go. The script creates and selects mypark_sabah using
utf8mb4_unicode_ci. Wait for completion, then select mypark_sabah and confirm its tables are
visible. No additional seed command is needed for a fresh installation. The import account needs
permission to create the database/tables, triggers and stored procedures; the default local XAMPP
root account normally has these permissions.

A fresh default import includes the parking catalogue, dedicated account/booking/wallet tables,
attendance and messaging tables, and fictional shared demonstration records. The current catalogue
contains 102 supplied locations; existing databases may contain additional custom locations.

    SELECT COUNT(*) FROM mypark_sabah.parking_locations
    WHERE workspace_id = 'shared' AND deleted_at IS NULL;

Step 4 - Check the database connection

config/database.php reads the PHP environment and config/database-name.php selects the database. The
documented local defaults below are development defaults, not a production account. Do not copy
another person's private configuration.

PHP environment variable          Local default / use
-------------------------------   ------------------------------------------------------------------
MYPARK_DB_HOST / MYPARK_DB_PORT   127.0.0.1 / 3306

MYPARK_DB_NAME                    mypark_sabah

MYPARK_DB_USER                    root (default local XAMPP account only)

MYPARK_DB_PASSWORD                Empty only if your local database account has no password.

If your account/port differs, supply these variables to Apache's PHP environment and restart Apache.
For example, SetEnv MYPARK_DB_PORT 3307 in Apache configuration sets the PHP port. A variable set
only in a terminal does not configure the running Apache process.

Step 5 - Open the correct URL

    http://localhost/mypark/
    http://localhost/mypark/pages/login.php

Keep Apache and MariaDB running. Do not double-click PHP files or use a file:// address. Configure
reCAPTCHA before testing password login, and SMTP before testing registration or password recovery
(Section 4.2).

4.2 Required authentication services
------------------------------------

The repository includes config/smtp.local.php, config/recaptcha.local.php, config/maps.local.php,
config/google-oauth.local.php and config/paypal.local.php with their current values. The blocks
below show these settings. On another computer, review the files and adjust hostnames and callback
URLs for that installation.

Step 6 - Configure reCAPTCHA v3 for password login

Create reCAPTCHA v3 site/secret keys in Google's reCAPTCHA Admin Console. Register the hostname used
in the browser (for the recommended setup, localhost). Save config/recaptcha.local.php with the keys
from the same registration. This integration is required for ordinary email/password login,
including seeded demo accounts.

    <?php
    return [
        'site_key' => '6LcHZSIuAAAAAPRbga3GMxed1g6yrwtANlpWaDcj',
        'secret_key' => '6LcHZSIuAAAAAEvXtSSRHVTPhxkq9JiiRxdYF0kg',
        'allowed_hostnames' => ['localhost'],
        'min_score' => 0.5,
    ];

Allow the Google reCAPTCHA script and server verification request through your network. If you use
127.0.0.1 or a different hostname, make both the provider registration and allowed_hostnames
consistent with that address. Do not bypass verification to make a demo login work.

Step 7 - Configure SMTP for account emails

Registration sends a one-time email verification link; recovery sends a six-digit code. Save
config/smtp.local.php using a sender mailbox authorised for SMTP. The following example uses Gmail
STARTTLS and an app password, not the mailbox's ordinary password. Gmail app passwords require
2-Step Verification and an account that permits app passwords.

    <?php
    return [
        'host' => 'smtp.gmail.com',
        'port' => 587,
        'email' => 'ssj504886@gmail.com',
        'app_password' => 'aufs rxmy rpgn synh',
        'app_url' => 'http://localhost/mypark',
    ];

For a different provider, use its supported host, port and credentials. PHP cURL must support SMTP
and TLS certificate validation. For another URL/port, change app_url to the complete site base,
including the project subfolder. Loopback installations can omit app_url and let MyPark derive it.

Step 8 - Check the authentication flow

- Open Register and enter a fictional name, an accessible test email, and a password meeting all
  four displayed rules. Confirm the password and request the verification link.

- Open the link within 10 minutes, preferably in the browser where registration started, and follow
  the confirmation screen. MyPark may ask for the chosen password on another browser.

- Sign in after confirmation. Test Forgot password with the same test mailbox, and confirm that
  invalid or expired codes/links are rejected.

Provider instructions: https://developers.google.com/recaptcha/docs/v3 and
https://support.google.com/accounts/answer/185833. No email was sent as part of preparing this
guide.

4.3 Optional Maps, Google sign-in and PayPal Sandbox
----------------------------------------------------

Step 9 - Google Maps and location tools

In a Google Cloud project, enable billing and Maps JavaScript API. Create a browser API key,
restrict it to the actual site URL (for example http://localhost/mypark/*) and the APIs used, then
save config/maps.local.php. Use your JavaScript map ID, or the application's DEMO_MAP_ID fallback
for development.

    <?php
    return [
        'api_key' => 'AIzaSyBGqQPWq8uaAen87z6k4zkQPjOd_ed00VQ',
        'map_id' => 'a3fe54e02ab50b041d7e00ad',
    ];

For Add parking location search, also enable Places API (New). Enable Geocoding API for address
lookup from a dropped pin. Confirm all required APIs are allowed on the key. Location lists still
work without a map key; reference coordinates are approximate until corrected and saved.

Step 10 - Google customer sign-in

Create a Google OAuth web client and configure its consent screen/test users. Add the exact redirect
URI below to that client, then save config/google-oauth.local.php. This is an optional customer
sign-in method, not an Admin or Staff sign-in method.

    <?php
    return [
        'client_id' => '498461631612-adrj2sdujani5tdr30a9e0ndda7j2go8.apps.googleusercontent.com',
        'client_secret' => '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',
        'redirect_uri' => 'http://localhost/mypark/pages/login.php',
    ];

The redirect must match scheme, hostname, port and path exactly. The built-in localhost:8000
development-server redirect is http://localhost:8000/pages/login.php. Environment overrides are
MYPARK_GOOGLE_CLIENT_ID, MYPARK_GOOGLE_CLIENT_SECRET and MYPARK_GOOGLE_REDIRECT_URI. Google sign-in
accepts verified Gmail/Google Workspace customer identities.

Step 11 - PayPal Sandbox wallet top-ups

In PayPal Developer Dashboard, choose a Sandbox app and use its client ID and secret as a matching
pair. Save config/paypal.local.php. Use Sandbox buyer/seller accounts suitable for MYR testing; do
not enter live credentials.

    <?php
    return [
        'client_id' =>
            'BAAjGqKhQqdDJZqGlZ9ZtNmUhyoMgOLNtpWDLeYmfVmfznLHT5DTMm5LzsvQReXSOlAAhdzWzej-okxBLs',
        'client_secret' =>
            'EObryrwjvrmlhaOtE-rWpMKTfLoNFVRLv4-cWVRXFCwE_dj3qhnV9BO6N3eAsz65GdmnpSgbpbMktTSC',
    ];

PHP needs cURL and outbound HTTPS. The application verifies Sandbox capture before adding test
wallet credit; it is not a live payment deployment. A separate simulated card top-up is available
only on localhost. Missing PayPal setup does not prevent unrelated pages from loading.

Provider setup references: https://developers.google.com/maps/documentation/javascript/get-api-key,
https://developers.google.com/identity/protocols/oauth2/web-server and
https://developer.paypal.com/sandbox-testing/overview.

4.4 Other integrations and implementation limits
------------------------------------------------

Feature                  Actual implementation / setup
----------------------   ---------------------------------------------------------------------------
Parking assistant        Local PHP/JavaScript assistant with FAQ answers, cost estimates and MyPark
                         availability endpoints. Botpress is not connected; do not create a Botpress
                         key expecting the current code to use it.

Parking reminders        In-app notifications while MyPark is open. Visible pages poll approximately
                         every 15 seconds; ending reminders are generated when five minutes or less
                         remain. No SMS, closed-tab alarm or OS push service is implemented.

Arrival alerts           Enable in Find parking, allow browser location on HTTPS/localhost, and keep
                         the tab visible. Position watching stops when hidden; detection uses
                         accuracy/radius checks and an arrival confirmation interval.

Camera plate scanner     Staff scanner downloads Tesseract.js/core/English OCR data from jsDelivr.
                         Requires Internet, camera permission and HTTPS/localhost. Manual plate
                         entry is always available.

QR and fonts             Ticket/QR flows load QRCode.js from cdnjs; interface fonts load Google
                         Fonts. Compound barcode fallback includes a local ZXing bundle.

PWA / offline support    No web app manifest, service-worker registration, offline cache or
                         application install prompt was found. Responsive layouts are implemented;
                         dedicated installable/offline PWA support is not.

Optional MyKad details   Saving MyKad details needs a stable private MYPARK_IDENTITY_KEY of at least
                         32 characters, or config/identity.local.php returning that string. Do not
                         put real identity numbers in demonstrations. Keep the key private and
                         backed up.

Support footer address   MYPARK_SUPPORT_EMAIL optionally changes the displayed support email. Member
                         support submissions do not provide a connected live-agent chat service.

4.5 Alternative server and upgrades
-----------------------------------

As an alternative to Apache, open PowerShell in the project root, keep MariaDB running and start
PHP's development server with the supplied router. This is a local development option, not a
production server.

    & 'C:\xampp\php\php.exe' -S localhost:8000 router.php
    # Open http://localhost:8000/

For an existing installation: first export a private database backup in phpMyAdmin, then run the
migration below from the project root before reimporting the current sql/database.sql. Do not reset
an existing database merely to follow the fresh-install instructions.

    & 'C:\xampp\php\php.exe' scripts/migrate-records.php

The migration preserves IDs and moves older records into dedicated tables; conflicts stop it.
Feature-only messaging upgrades are available in sql/migrations/team-messages.sql followed by
team-message-recipients.sql. A fresh current import already includes these tables.
scripts/seed-presentation.php is restricted to the isolated presentation database and is not part of
normal installation.

5. Login and system testing
===========================

Use separate browsers or browser profiles for different roles so they share the same
installation/database without replacing each other's PHP sign-in session. In the current interface,
Driver is labelled Member, Admin is Operations Admin, and Superadmin is Management.

Role                       Disposable seed email   Seed password
------------------------   ---------------------   -------------
Driver / Member            user@park.com           user123

Staff                      staff@park.com          staff123

Admin / Operations Admin   admin@park.com          admin123

Superadmin / Management    superadmin@park.com     super123

These are explicitly supplied fictional local fixtures. Their passwords were checked offline against
the corresponding SQL seed hashes. They were not used to log in to the current database. The import
seeds accounts only when the shared account workspace is empty; existing accounts/passwords may
differ. Do not publish/reuse these passwords for real accounts.

5.1 Driver demonstration
------------------------

- Sign in as Member. Open Profile, confirm account details, and add a fictional vehicle under My
  vehicles. Select it and verify its default/current selection; do not reuse a real person's plate.

- Open Find parking. Search/filter locations and inspect availability. At a numbered-bay location,
  choose an available bay; otherwise use the offered parking type. Select 30 minutes or a whole
  number from 1 to 24 hours.

- Review parking details and the quoted fee. Set a wallet PIN when prompted. Use available test
  wallet balance or the localhost simulated card top-up; confirm the reviewed session. Open
  Receipts/Parking sessions and Ticket, and check the remaining-time display.

- At a numbered-bay location, test Schedule for later using a start within the next 30 days. Confirm
  the reviewed reservation. A driver can cancel before a scheduled start and within the first three
  minutes after start; immediate sessions use the three-minute cancellation window.

- With two browsers on the same server/database, start or cancel a fictional session and check the
  updated bay counts in the other browser. Separate computers' localhost databases do not share
  availability.

5.2 Pass and OKU coverage checks
--------------------------------

For a parking pass, choose a saved vehicle, review the price/coverage and confirm with test wallet
credit and PIN. Start a session with that plate at a participating location/bay type, entirely
within the pass validity period. The review should show RM 0.00 and pass coverage. The pass does not
reserve a bay, and renewals are manual. A session extending past expiry keeps the quoted fee and
shows an expiry warning.

For OKU verification, submit only fictional JPG/PNG/WebP proof up to 2 MB. Management, or an Admin
explicitly granted reviewer access, can approve/reject it. Test a rejected resubmission and an
approved eligible OKU booking. Staff cannot review proof. The decision retains its review record and
removes the stored proof photo.

5.3 Assigned modules and role demonstrations
--------------------------------------------

Assigned module              Suggested demonstration and expected result
--------------------------   -----------------------------------------------------------------------
Driver Management            Register/verify a test Member, sign in, edit their own profile and test
                             password recovery. In Management, verify role restrictions and account
                             access controls without restricting a teammate's real account.

Staff and Admin Management   Management opens Accounts & access and creates a fictional Staff/Admin
                             account. Assign Admin location access and a Staff shift. Staff opens
                             Attendance for check-in/out and review requests; Admin/Management
                             reviews permitted records and leave. Camera/GPS require explicit
                             browser permission.

Compound Management          Staff opens Compounds and records a fictional plate/violation with
                             required evidence. Member finds the compound by number/plate, reviews
                             it and pays with test wallet credit. Staff then checks its payment
                             record. Staff cannot manually mark it paid; Admin/Management cannot use
                             a customer wallet to pay it.

Vehicle Management           Member adds, edits and selects saved vehicles, changes the default and
                             removes an unused vehicle. Plates allow up to 20
                             letters/digits/spaces/hyphens. An active-session vehicle's plate cannot
                             be edited or removed; its nickname can still be edited.

Parking Fee Management       Inspect the booking review for Zone A/Zone B rates, daily cap,
                             applicable holiday treatment and eligible pass/OKU coverage. Baseline
                             rates are RM1/hour with RM8 daily cap for Zone A, RM1.50/hour with RM12
                             cap for Zone B; saved management rules can override these. Test
                             receipts and Print/Save PDF.

Parking Support              Member opens support/FAQ, submits fictional feedback or a star review,
                             and uses the local parking assistant. Admin/Management opens More >
                             Reviews & support to inspect submitted messages/reviews and FAQ
                             management. This inbox does not implement a live-agent reply service.

5.4 Additional operational and access checks
--------------------------------------------

- Staff Vehicle Lookup: enter a full fictional plate or use Scan plate, select the actual location
  and check the parking result. A valid pass still requires a started session for the employee
  lookup to recognise it.

- Internal Messages: Staff/Admin/Management compose to permitted people/role groups, reply,
  resolve/reopen and check seen indicators. Driver accounts cannot access internal conversations.

- Attendance reports: use fictional shift records, compare report preview with PDF/Excel export, and
  check authorised location scope. Live parking/Smart Patrol access depends on the Staff member's
  current scheduled workplace and applicable leave/holiday rules.

- Log out and revisit protected URLs; expect login/access controls. Test invalid email/password,
  mismatched confirmation and unauthorised role access without changing the validation code.

Promotions and Parking refunds management pages are retired in the current source; they are not
demonstration steps. This project is for simulated payments and private parking records, not real
payment processing or official enforcement.

6. Common problems and solutions
================================

Problem                           Solution
-------------------------------   ------------------------------------------------------------------
Apache will not start             Inspect XAMPP Apache logs and port 80/443 conflicts. If you
                                  intentionally use 8080, use http://localhost:8080/mypark/ and
                                  update integration URLs/restrictions to match.

MariaDB will not start            Inspect the XAMPP MySQL log and port 3306 conflicts. Do not delete
                                  database files to force startup; preserve a backup and resolve the
                                  service/port issue.

404 or PHP file downloads         Check C:\xampp\htdocs\mypark\index.php and the exact browser path.
                                  Use Apache or the supplied PHP router; do not open files directly.
                                  Check the PHP Apache module if PHP is served as text.

Database connection failed        Start MariaDB; check host, port, mypark_sabah and the PHP
                                  environment credentials. Restart Apache after changing its
                                  environment. CLI settings may differ from Apache.

Missing table / SQL import        Import current sql/database.sql completely using MariaDB. For
error                             upgrades, back up and migrate records before reimporting. Oracle
                                  MySQL does not support every MariaDB statement in this file.

PHP error / blank page            Inspect Apache/PHP error logs and the PHP version actually loaded
                                  by Apache. Enable required extensions and use PHP 8.1+. Reveal
                                  detailed errors only in local development.

Demo login fails                  Complete reCAPTCHA v3 configuration and check
                                  connectivity/hostname/score. Confirm the selected shared database
                                  contains the fixture account. Importing over existing accounts
                                  does not reset their passwords.

Verification/reset email          Check config/smtp.local.php, sender authorisation/app password,
missing                           SMTP port, cURL SMTP support, CA certificates and spam folder.
                                  Confirm app_url. Links/codes expire; request a new one when
                                  necessary.

Google sign-in redirect error     Use the same scheme/hostname/port/path in the OAuth client and
                                  configured redirect_uri. Add the test user if the provider's app
                                  is in testing. This flow is for verified customer identities.

Map is blank / Places             Check billing, the relevant enabled APIs, browser key restrictions
unavailable                       and map ID. Add Places API (New)/Geocoding API if using those
                                  tools. Use the location list while resolving map setup.

PayPal top-up fails               Use the matching Sandbox client ID/secret and Sandbox test
                                  accounts, allow cURL/HTTPS, and confirm currency support. Do not
                                  switch to live credentials. Local simulated card checkout is a
                                  separate test method.

Camera / location / OCR fails     Use HTTPS or localhost, allow the requested browser permission and
                                  check device availability. OCR also needs its CDN downloads.
                                  Manual plate input remains usable.

Pass bought but parking is        Check the bound plate, participating location/zone, active dates
charged                           and entire session end time. Start a parking session; ownership of
                                  a pass alone does not create one.

No reminder after closing the     Expected: reminders are in-app, and arrival watching pauses while
tab                               the tab is hidden. PWA/offline/background push and SMS are not
                                  implemented.

Different browser records: check the server, database and workspace. Preserve the original session
when investigating legacy imports; do not reset shared records.

7. Closing the application
==========================

- Log out of each role and close the MyPark browser tabs. Logging out preserves stored accounts,
  vehicles, bookings, payments and other records.

- If using PHP's development server, press Ctrl+C in its terminal. If using Apache, stop Apache in
  XAMPP when it is no longer needed.

- Stop XAMPP MySQL/MariaDB after application requests have finished. To restart, start the required
  services and open the same site URL.

8. Student submission checklist
===============================

- Include complete PHP source and assets, sql/database.sql, required SQL/migration scripts, and
  bundled report libraries with their licences.

- Include README.docx, README.pdf and README.txt, plus the five actual integration configuration
  files listed in Section 4.

- Exclude unrelated .env/signing-key files, repository metadata, real user uploads, private database
  exports, legacy personal-data archives and other machine-specific local files.

- Use fictional sample data and disposable demonstration accounts. Record any changes to fixture
  access instructions without exposing real account passwords.

- Confirm the supplied developer names/student IDs and repository address, then declare the
  application release version and any live URL. A release version and live URL were not supplied for
  this guide.

- Perform a fresh installation on another computer using only the submission package. Record that
  machine's Apache PHP version, database version, test date and the role-based results. This
  cross-machine test remains to be completed by the project team.

8.1 Verification record for this guide
--------------------------------------

Check                       Result / boundary
-------------------------   ------------------------------------------------------------------------
Source and schema review    Reviewed current PHP routes, database/configuration loaders, SQL, role
                            permissions, booking/pass logic and integration hooks.

Apache PHP runtime          Read-only XAMPP PHPInfo check: PHP 8.5.12, Apache 2 Handler,
                            C:\xampp\php\php.ini. Apache 2.4.65 independently checked.

Database and dependencies   Installed MariaDB binary 10.11.16; enabled PHP extensions and cURL
                            SMTP/SMTPS support checked. Running DB version and a fresh SQL import
                            were not tested.

Fixture accounts            Four roles' documented demo passwords verified offline against SQL seed
                            hashes; current database sign-in was not performed.

Operational limits          No application source/database was changed for this guide. No account
                            was created, email sent, provider payment performed or real proof
                            uploaded. External provider end-to-end tests remain for the team.

8.2 Notes for the lecturer and team
-----------------------------------

This guide supersedes the earlier development notes' outdated claims about scheduled parking,
vehicle formats and supported test top-ups. The repository URL was supplied by the team; public
accessibility was not verified.

GitHub Pages cannot run this PHP/MariaDB application. A live deployment needs an appropriate PHP
host, private database, HTTPS and independently configured service credentials. Botpress integration
and dedicated PWA installation/offline support are not present in the current submission.
