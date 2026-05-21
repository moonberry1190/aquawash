# Aqua Wash

Car wash booking platform: Flutter customer app, PHP admin portal, REST API, and PostgreSQL.

## Project layout

| Folder | Description |
|--------|-------------|
| `customer-app/` | Flutter mobile app |
| `admin-web/` | PHP admin UI + JSON API |
| `DB/` | Database schema and migrations |
| `images/` | Shared assets |

See `PROJECT_PRESENTATION_MODULE_GUIDE.txt` for a full module-by-module guide.

## Local setup

1. **WAMP** — Serve this folder under `http://localhost/final/`.
2. **PostgreSQL** — Create the database and run scripts in `DB/`.
3. **PHP config** — Copy `admin-web/php/includes/config.local.php` from the example in `config.php` comments (file is gitignored).
4. **Stripe** — Copy `admin-web/api/config/stripe.example.php` to `stripe.php` and add your test keys.
5. **Customer app** — `cd customer-app` then `flutter pub get` / `flutter run`.
6. **Admin AI (optional)** — See `admin-web/ai/` and `start_wamp_and_llm.bat`.

## Requirements

- PHP 8+, Composer (`admin-web/`)
- PostgreSQL
- Flutter SDK (`customer-app/`)
- Stripe test account (payments)
