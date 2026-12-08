# EduSync – Vercel Container (FrankenPHP + Cloud MySQL + Vercel Blob) Deployment Guide

## 1. Architecture Overview
- **Runtime:** [Dockerfile](Dockerfile) + [Caddyfile](Caddyfile) using **FrankenPHP (`dunglas/frankenphp:1-php8.2-alpine`)** with `"framework": "container"` in [vercel.json](vercel.json).
- **Path Compatibility:** [Caddyfile](Caddyfile) strips `/edu` prefixes so all existing `/edu/...` links, CSS/JS assets, redirects, and API calls work at the Vercel root without breaking local XAMPP (`http://localhost/edu/`).
- **Security:** [Caddyfile](Caddyfile) blocks direct HTTP access (`403`) to `/config/*`, `/middleware/*`, `/services/*`, `/includes/*`, `/database/*`, `/scripts/*`, `/tests/*`, `/cron/*`, `/storage/*`, `/docker/*`, dotfiles, and `.sql`/`.log` files, and routes `/uploads/*` through the authenticated gateway [api/storage/serve.php](api/storage/serve.php).
- **Sessions:** [services/DbSessionHandler.php](services/DbSessionHandler.php) stores PHP sessions in MySQL (`php_sessions`) when `SESSION_DRIVER=database` (auto-enabled in production) so logins persist across container restarts and scaling.
- **Persistent Uploads:** [services/StorageService.php](services/StorageService.php) uploads study materials, assignments, submissions, classroom resources, presentations, and mentor photos to **Vercel Blob** when `BLOB_READ_WRITE_TOKEN` is set, and falls back to local disk on XAMPP.

---

## 2. Cloud MySQL Setup & Migration
> **Important:** Free shared hosting databases like InfinityFree (`sql308.infinityfree.com`) block external connections and **cannot** be reached from Vercel. Use a cloud MySQL provider with external access (such as **TiDB Cloud Serverless**, **Aiven**, **Railway**, or **AWS RDS**).

1. Create a MySQL database (e.g. `edusync_db`) on your cloud MySQL provider.
2. Export your local XAMPP database or import the schema + migrations in order:
   ```bash
   mysql -h <DB_HOST> -P <DB_PORT> -u <DB_USER> -p <DB_NAME> < database/schema.sql
   mysql -h <DB_HOST> -P <DB_PORT> -u <DB_USER> -p <DB_NAME> < database/seed.sql
   mysql -h <DB_HOST> -P <DB_PORT> -u <DB_USER> -p <DB_NAME> < database/migrate_vercel_production.sql
   ```
   Then run the feature migration scripts against your cloud DB (or import a complete dump from your local `edusync_db`):
   - `database/migrate_attendance_schema.php`
   - `database/migrate_timetable_schema.php`
   - `database/migrate_interactive_classroom.php`
   - `database/migrate_live_classroom_gps_attendance.php`
   - `database/migrate_live_classroom_monitoring.php`
   - `database/migrate_staff_entry_reentry.php`
   - `database/migrate_notifications_system.php`
   - `database/migrate_period_attendance.php`
   - `database/migrate_academic_intelligence.php`
   - `database/migrate_mentor_system.php`
   - `database/migrate_mentor_meeting_photos.php`
   - `database/migrate_classroom_booking_system.php`

---

## 3. GitHub & Vercel Deployment Steps
1. Push your code to GitHub:
   ```bash
   git add .
   git commit -m "Prepare EduSync Vercel deployment"
   git push origin main
   ```
2. In **Vercel Dashboard → Add New → Project**, import `shafeeqahamedinfo/Edusync`.
3. Vercel will detect [vercel.json](vercel.json) (`"framework": "container"`) and build [Dockerfile](Dockerfile).
4. In **Vercel → Storage → Create Database → Blob**, create a Blob store and connect it to the project (this sets `BLOB_READ_WRITE_TOKEN`).
5. In **Vercel → Project Settings → Environment Variables**, add:
   - `APP_ENV` = `production`
   - `APP_TIMEZONE` = `Asia/Kolkata`
   - `DB_HOST` = `<your-cloud-mysql-host>`
   - `DB_PORT` = `<your-cloud-mysql-port>`
   - `DB_NAME` = `edusync_db`
   - `DB_USER` = `<your-db-user>`
   - `DB_PASSWORD` = `<your-db-password>`
   - `DB_SSL_CA` = `system` *(if your cloud MySQL requires TLS, e.g., TiDB Cloud or Aiven)*
   - `DB_SSL_VERIFY` = `true`
   - `SESSION_DRIVER` = `database`
6. Click **Deploy** (or **Redeploy** after setting variables).

---

## 4. Post-Deployment Testing Checklist
- **Auth & Sessions:** Login, registration, logout, role isolation, and session persistence across page refreshes.
- **Student:** Dashboard, dynamic QR attendance, GPS attendance, PIN verification, study materials, question papers, live classroom, mentor/mentee portal.
- **Staff:** Dashboard, attendance creation & verification, live classroom & presentations, study material uploads, assignment grading, designated classroom booking approval, mentor meeting completion & photo upload.
- **HOD:** Department dashboard, student/staff management, attendance monitoring, classroom authority configuration, academic reports.
- **Admin:** User/role management, system settings, monitoring, audit logs.

---

## 5. Troubleshooting
- **`getaddrinfo ... failed`:** The `DB_HOST` is internal-only (e.g. `sql308.infinityfree.com`) or misspelled. Switch to an externally reachable cloud MySQL host.
- **`SSL connection error`:** Set `DB_SSL_CA=system` and `DB_SSL_VERIFY=true` in Vercel Environment Variables.
- **Login drops immediately:** Verify `SESSION_DRIVER=database` and that `php_sessions` table exists in MySQL.
- **Uploaded file returns 404 after redeploy:** Ensure `BLOB_READ_WRITE_TOKEN` is set in Vercel Environment Variables so `StorageService` writes to Vercel Blob instead of container disk.
