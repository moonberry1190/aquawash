# Cursor agent playbook: move this project to a new Windows PC (WAMP)

Use this document when the user opens the repo on **another laptop** with **WAMP** (or XAMPP-style Apache + PHP). The user uses the **same Cursor account**; your job is to **apply all machine-specific fixes** without asking them to hand-edit PHP/ini files unless a password or path is unknown.

**Also read (same repo root):** `CURSOR_AGENT_HANDOFF.txt` (URLs, stack), `LOCAL_DEV_SETTINGS.txt` (ports, API paths), `HANDOFF.md` (recent changes).

---

## 1. Confirm paths and URLs (do this first)

1. **Web root:** WAMP is usually `C:\wamp64\www\`. The project folder name under www (e.g. `final`) becomes the first URL segment after `localhost`.
2. **Apache port:** Often `80` on WAMP; this project was developed with Apache on **8080** when port 80 was taken (e.g. IIS). Detect from the user or from `httpd.conf` / WAMP “Apache → httpd.conf”.
3. **Canonical admin URL pattern:**

   `http://localhost:<PORT>/<PROJECT_FOLDER>/admin-web/php/dashboard.php`

4. **API base:**

   `http://localhost:<PORT>/<PROJECT_FOLDER>/admin-web/api/`

If **port** or **folder** differ from `8080` and `final`, update:

- `customer-app/lib/core/api/api_client.dart` → `resolveApiBaseUrl()` (Android emulator: use `10.0.2.2`, not `localhost`).
- `LOCAL_DEV_SETTINGS.txt` (reference lines only).
- Any hard-coded examples in `CURSOR_AGENT_HANDOFF.txt` if you edit it for consistency.

---

## 2. Software the user must have installed (verify or prompt)

| Component | Why |
|-----------|-----|
| **WAMP** (Apache + PHP) | Serves `admin-web` PHP + `admin-web/api` |
| **PostgreSQL** | **Not** MySQL; the app uses PDO **pgsql** |
| **Composer** (PHP) | `admin-web/vendor` if missing |
| **Flutter SDK** (optional) | `customer-app/` |
| **Python 3** + venv (optional) | `ml/loyalty_ml/pipeline.py` and admin “Run AI scoring” |

---

## 3. PHP configuration (WAMP)

1. Open **php.ini** (WAMP tray → PHP → php.ini).
2. Ensure these extensions are enabled (uncomment `;extension=...` if needed):

   - `pdo_pgsql`
   - `pgsql`

3. **Restart Apache** after saving.

4. Quick check: create no file; instead suggest the user hit the API root in a browser or run:

   `php -m` in a terminal and confirm `pdo_pgsql` appears (use WAMP’s PHP path if `php` is not on PATH).

---

## 4. Database

1. **Create** a PostgreSQL database (name should match what you put in `config.local.php`, e.g. `aquawash` or the user’s existing name from `config.php` defaults).
2. **Restore data** using one of:
   - `pg_restore` / `psql` from a dump the user provides, or  
   - Run SQL migrations from `DB/` in dependency order (newer migrations may assume tables from older ones—read file headers or `DB/working schema db.txt` if present).
3. If admin login fails, verify **users** / admin seed exists and credentials match what the user expects.

---

## 5. Required local config files (often missing after copy)

These are **not** always in git; **create or copy** them on the new PC.

### 5.1 Admin PHP — `admin-web/php/includes/config.local.php`

If missing, create it returning an array that **overrides** `config.php` (see how `config.php` merges with `array_replace_recursive`). Minimum:

```php
<?php
declare(strict_types=1);

return [
    'db' => [
        'host' => 'localhost',
        'port' => 5432,
        'name' => 'YOUR_DB_NAME',
        'user' => 'postgres',
        'password' => 'YOUR_PASSWORD',
    ],
];
```

Use the **same** database name, user, and password for the Python ML `.env` (below) to avoid “success but empty” AI rows.

### 5.2 ML pipeline — `ml/loyalty_ml/.env`

Copy from `ml/loyalty_ml/.env.example` if `.env` is missing. Set at least:

- `PGHOST`, `PGPORT`, `PGDATABASE`, `PGUSER`, `PGPASSWORD` aligned with PHP’s `config.local.php`.

Do **not** change `get_engine()` / connection pattern in code unless the user asks; only env values.

### 5.3 Optional: Stripe, company JSON

- `admin-web/api/config/stripe.php` — test keys if checkout is used.
- `admin-web/api/config/company.local.json` — optional branding from admin settings.

---

## 6. Composer and vendor

From repo root:

```bat
cd admin-web
composer install
```

If `composer.json` is missing dependencies the code imports, run `composer update` only when necessary and prefer `install` for reproducibility.

---

## 7. Flutter customer app (if used)

```bat
cd customer-app
flutter pub get
flutter run
```

After any change to `resolveApiBaseUrl()`, do a **full restart** (not only hot reload).

---

## 8. Slot demand ML (optional)

1. `cd ml\loyalty_ml`
2. `python -m venv .venv` then activate; `pip install -r requirements.txt`
3. Ensure `.env` matches PostgreSQL (section 5.2).
4. Run `python pipeline.py` once; confirm `public.ai_recommendations` receives rows.

Admin button **Run AI scoring** uses `config.php` → `loyalty_ml.pipeline_script` and `python_executable`; on a new PC, `python` vs `py` vs full path may need adjusting in `config.local.php` under `loyalty_ml`.

---

## 9. Smoke tests (agent should verify after setup)

1. **API:** `GET http://localhost:<PORT>/<folder>/admin-web/api/` → expect JSON including `"status":"ok"` (or equivalent health payload used in this repo).
2. **Admin:** open `.../admin-web/php/login_page.php`, sign in.
3. **Emulator:** from Android emulator, API host must be `10.0.2.2` with same port and path.
4. **Firewall:** if testing from a phone on LAN, allow inbound TCP on the Apache port.

---

## 10. What to tell the user if something fails

| Symptom | Likely fix |
|---------|------------|
| Blank page / PDO exception | Enable `pdo_pgsql`, restart Apache; check `config.local.php` |
| `fe_sendauth` / password | PostgreSQL password in `config.local.php` and `ml/loyalty_ml/.env` |
| Flutter cannot connect | Wrong port/path; use `10.0.2.2` on emulator; full app restart |
| ML run succeeds but admin table empty | `PGDATABASE` in Python `.env` ≠ PHP database name |
| 404 on `/final/...` | Folder name or Apache `DocumentRoot` / alias mismatch |

---

## 11. Instruction to the user (one line they can paste in Cursor)

> **New PC (WAMP):** `@CURSOR_AGENT_NEW_PC_WAMP.md` — follow the playbook, detect my Apache port and project folder under `www`, create/fix `config.local.php` and `ml/loyalty_ml/.env`, enable `pdo_pgsql`, run Composer, align Flutter `api_client.dart`, and run smoke tests.

---

*This file is for Cursor agents; keep it updated when the canonical port, folder name, or required extensions change.*
