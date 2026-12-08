# EduSync Production Deployment Guide (GitHub + Vercel Docker + Railway MySQL)

## 1. Railway MySQL Setup
1. Create or open your **MySQL** service in Railway.
2. Open **Variables / Connect -> Public Network** and copy the **Public TCP Proxy** credentials (`MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, `MYSQLPASSWORD`).
   - Do **not** use `mysql.railway.internal` from Vercel (Vercel runs outside Railway's private network).
3. Import your EduSync schema & data into Railway MySQL, then run `database/migrate_production_vercel.sql` once so `app_sessions` and `app_uploaded_files` exist.

## 2. Vercel Environment Variables
In **Vercel Dashboard -> EduSync -> Settings -> Environment Variables** (enable for **Production** and **Preview**):

| Variable | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_TIMEZONE` | `Asia/Kolkata` |
| `SESSION_DRIVER` | `db` |
| `STORAGE_DRIVER` | `db` |
| `DB_HOST` | `<Railway Public TCP Proxy Host>` |
| `DB_PORT` | `<Railway Public TCP Proxy Port>` |
| `DB_NAME` | `<Railway Database Name>` |
| `DB_USER` | `<Railway Username>` |
| `DB_PASSWORD` | `<Railway Password>` |
| `DB_CHARSET` | `utf8mb4` |
| `DB_SSL_MODE` | `REQUIRED` |

## 3. Deploy on Vercel
1. Push this repository to GitHub (`main` branch).
2. In Vercel, click **Add New -> Project** and import `shafeeqahamedinfo/Edusync`.
3. Select **Container** framework preset (uses `Dockerfile` + `Caddyfile` with FrankenPHP & PHP 8.4).
4. Set **Root Directory** to `./`.
5. Add the Environment Variables above and click **Deploy**.
