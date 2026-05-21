# Aqua Car Wash — Admin (PHP) — handoff summary

Use this when continuing in a new chat. **Workspace:** `C:\xampp\htdocs\final\` (serve via XAMPP from `htdocs`, not a duplicate Desktop copy).

## Stack

- **Admin UI:** PHP under `admin-web/php/` (session auth, PostgreSQL via PDO).
- **DB:** PostgreSQL. Schema reference: `DB/working schema db.txt`. Admin users need `users.is_admin = true` and `user_auth_accounts` with `provider = 'local'`.
- **Config:** `admin-web/php/includes/config.php` (defaults) + **`config.local.php`** (real credentials; copy from `config.local.php.example`). **`session_cookie_secure`** should be `false` for `http://localhost`.

## Auth

- **Login:** `login_page.php` (not `login.php`). Session cookie: `AW_ADMIN_SESSID`.
- **Entry:** `index.php` → login or `dashboard.php` if signed in.
- **Logout:** `logout.php`.
- **Passwords (temporary):** `admin_login()` in `includes/auth.php` compares **plain text** in `user_auth_accounts.password_hash` (column name is legacy). **Replace with `password_verify()` + bcrypt before production.**
- **Tools:** `admin-web/php/tools/check_admin_login.php`, `set_local_admin_password.php` (dev only).

## Main routes (relative to `admin-web/php/`)

| Area        | URL                      | Notes |
|------------|---------------------------|--------|
| Dashboard  | `dashboard.php`           | Renders static dashboard from `aqua_admin_dashboard_static/.../index.html` via shared layout + `views/dashboard_grid.php`. |
| Packages   | `packages/index.php`      | Full CRUD on `service_packages`. Features stored in `description` using `\n---FEATURES---\n` after tagline. |
| Bookings   | `bookings/index.php`      | List/search/filter; **no create** (customers book in app). Edit status/price/package/slot/vehicle; delete. |
| Slots      | `slots/index.php`         | Full CRUD on `service_slots`; filter by `?date=YYYY-MM-DD`. |

## Shared layout & paths

- **`includes/admin_layout.php` / `admin_layout_end.php`:** Sidebar + topbar; optional **`$adminExtraCss`**, **`$adminScriptSrcs`** arrays.
- **`includes/admin_paths.php`:** `admin_php_href_prefix()`, `admin_static_base_url()` — correct `../` depth from `php/` vs `php/bookings/` etc.
- **`includes/admin_flash.php`:** One-shot flash after redirect.
- **`require_admin()`** redirects to `login_page.php` using `admin_php_href_prefix()` so subfolders work.

## Static design sources (reference / partial reuse)

- Dashboard: `admin-web/aqua_admin_dashboard_static/aqua_admin_dashboard/`
- Packages UI inspiration: `admin-web/aqua_admin_packages_page/aqua_admin_packages/`
- Bookings: `admin-web/aqua_admin_bookings_page/aqua_admin_bookings/`
- Slots: `admin-web/aqua_admin_slots_page/aqua_admin_slots/`

## Key PHP files added/centralized

- `includes/packages_repo.php`, `bookings_repo.php`, `slots_repo.php`
- `views/dashboard_grid.php`
- `assets/packages_module.css`, `packages.js`
- `assets/bookings_module.css`, `bookings.js`
- `assets/slots_module.css`, `slots.js`

## Database tables (admin touches)

- **`service_packages`:** name, description, base_price, estimated_duration_min  
- **`bookings`:** user_id, vehicle_id, package_id, service_slot_id, booking_status, final_price  
- **`service_slots`:** slot_date, start_time, end_time, max_capacity, booked_count, slot_template_id (optional)  
- **`slot_templates`:** optional dropdown for slots  
- **`users` / `vehicles`:** bookings joins; vehicle must belong to user when editing booking vehicle.

## Pitfalls (from earlier debugging)

- Use the **same** `htdocs` tree Apache loads; **`config.local.php`** must match.
- Enable **`pdo_pgsql`** / **`pgsql`** in `php.ini` if you see “could not find driver”.
- PNG assets for dashboard/charts may be under `aqua_admin_dashboard_static/.../assets/` — add files if images break.

## Phase I (customer app — agreed scope)

**Phase I** = Flutter **user** experience: **splash**, **registration**, **sign in**, **sign out**, **home** (and any navigation implied by those screens). **Not** admin PHP work — that track is largely in place below.

- **Product spec:** `admin-web/Extra docs/app requirements.txt` (User module first; REST APIs + shared PostgreSQL; no OTP/phone login for now).
- **Design inputs:** User will provide **screen mockup images**; next agent should implement UI against those and wire **localhost REST APIs** to existing DB tables (`users`, `user_auth_accounts`, etc.).
- **Admin stays separate:** PHP admin under `admin-web/php/`; mobile uses APIs.

## Suggested next steps

### Customer / API (Phase I)
1. Add **`api/`** (or chosen) REST project: register, login, logout/session or token, minimal user/home payloads; CORS for emulator/device → localhost.
2. **Flutter** app: splash → auth → home; match uploaded screens when available.
3. Align auth with **`user_auth_accounts`** (`local` provider for customer accounts).

### Admin / polish (optional parallel)
1. Restore **bcrypt** for admin passwords and migrate stored hashes.
2. **Bookings:** optional admin-created booking flow; wire **`booked_count`** updates if not handled by triggers/app.
3. **Users / Settings** nav items are still `#`.
4. Harden **`tools/`** or remove on production; protect with HTTP auth if kept.
5. Align **booking KPIs** with product rules (e.g. by slot date vs `created_at`).

## Quick URLs (adjust host/port)

- `http://localhost:8080/final/admin-web/php/login_page.php`
- `http://localhost:8080/final/admin-web/php/packages/index.php`

---

## Short “done so far” checklist (for new agent)

- [x] PHP admin: login UI, `index.php` entry, session paths for subfolders  
- [x] Dashboard from static template + shared layout + nav  
- [x] **Packages** full CRUD + `packages_repo` + module CSS/JS  
- [x] **Bookings** admin list/edit/delete (no customer “create” in admin)  
- [x] **Slots** full CRUD + date filter + `slots_repo`  
- [x] Handoff doc (this file) — **paste or @-mention in new chat**  
- [ ] **Phase I:** Flutter splash / register / sign in / sign out / home + REST APIs (awaiting screen images from user)

*Last updated for end-of-session handoff — point the next agent at this file + `app requirements.txt`.*
