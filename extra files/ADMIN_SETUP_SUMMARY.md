# AquaWash admin — setup summary (for reopening workspace)

## Project shape

- **Admin UI:** PHP under `admin-web/php/` (login, dashboard, logout).
- **Customer app:** Flutter — planned later; separate from this PHP session auth.
- **Database:** PostgreSQL; canonical schema reference: `DB/working schema db.txt`. Admin login needs **`users.is_admin`** — apply `DB/migration_add_is_admin.sql` if missing.

## Workspace pitfall (two folders)

- **XAMPP** usually serves **`C:\xampp\htdocs\final\`**, not the Desktop copy.
- **`config.local.php` must be edited in the copy Apache actually loads**, or you get wrong DB credentials / “password failed” while Desktop looks “correct”.
- Prefer one canonical folder or sync after every change.

## Config files

| File | Role |
|------|------|
| `admin-web/php/includes/config.php` | Defaults only; no secrets. |
| `admin-web/php/includes/config.local.php` | Real DB password & overrides; merged over `config.php`. Copy from `config.local.php.example`. |

Do not put production secrets in `config.php`.

## Login URL

- Page is **`login_page.php`** (not `login.php`).
- Example: `http://localhost:8080/admin-web/php/login_page.php` when document root is the project folder that contains `admin-web`.

## How admin login works

- **Session:** cookie name `AW_ADMIN_SESSID` (see config); `require_admin()` on protected pages.
- **Query:** `users` + `user_auth_accounts` with `provider = 'local'`, email match, `is_active`, **`is_admin IS TRUE`**, `password_verify()` on **`user_auth_accounts.password_hash`**.
- **Passwords are not on `users`:** store bcrypt hash on **`user_auth_accounts`** (`user_id`, `provider`, `password_hash`). `provider_user_id` often equals the same email as `users.email` for uniqueness.

## Issues hit so far (reference)

1. **PDO “could not find driver”** — Enable **`extension=pgsql`** and **`extension=pdo_pgsql`** in PHP `php.ini`, confirm DLLs in `ext/`, restart Apache.
2. **“password authentication failed for user postgres”** — Wrong `db.user`/`db.password` for the file PHP loads, or editing Desktop instead of `htdocs` copy.
3. **Login always fails with correct DB** — Trailing space in form password (e.g. `password ` vs `password`).

## Next steps when you reopen

1. Open the **same project folder** you deploy from (or sync to `htdocs`).
2. Verify **`config.local.php`** next to `config.php` in that tree.
3. Open **`login_page.php`** via HTTP (not `file://`).
4. Ensure admin rows exist in **`users`** + **`user_auth_accounts`** (`local`, valid `password_hash`).
