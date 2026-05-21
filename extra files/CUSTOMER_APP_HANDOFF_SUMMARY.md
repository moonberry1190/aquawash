# Aqua Wash Customer App — Handoff

Read this first if you're picking up the customer Flutter app for the next session. Workspace: `C:\xampp\htdocs\final\`.

---

## Phase II status (latest session — April 2026)

### Shipped this session

1. **Google Sign-In removed** — the app uses **email/phone + password** only (`register` / `login`). The former `google_sign_in` dependency, Flutter config, and `admin-web/api/auth/google.php` endpoint were deleted.

2. **Home screen → real data** (single upcoming booking)
   - `admin-web/api/customer/home.php` returns `{ user, upcoming_booking }` (earliest non-cancelled/non-completed booking for today or tomorrow).
   - `lib/features/home/` now has `models/home_models.dart`, `data/home_repository.dart` (with `homeProvider` autoDispose), and `tabs/home_tab.dart` rewritten to show loading skeleton / error / empty / real booking card with pull-to-refresh.
   - ⚠ Will be reshaped in Phase 5 to return a **list** of upcoming bookings.

3. **Vehicles CRUD — Phase 1 complete ✅**
   - Backend: `admin-web/api/customer/vehicles/{list,create,update,delete}.php` + shared `_form.php` helper (validates plate / make / category / color, enforces global plate uniqueness, blocks delete if an active booking is tied to the vehicle). Uses existing `public.vehicles` table — no migration.
   - Flutter: `lib/features/vehicles/` with `models/vehicle.dart`, `data/vehicles_repository.dart` (+ `vehiclesProvider`), `screens/vehicles_screen.dart` (list + FAB + popup menu), `screens/vehicle_form_screen.dart` (add/edit, 4 short fields only: Registration No / Make / Category dropdown / Color — Car · Bike · Van · SUV · Bus · Truck · Other).
   - Routes `/vehicles`, `/vehicles/new`, `/vehicles/:id/edit` added to `app_router.dart`. Profile tab's **My vehicles** tile now opens the list.

### The approved 5-phase plan

Saved at `C:\Users\admin\.cursor\plans\customer_app_expansion_146169f4.plan.md`. Status:

- [x] **Phase 1 — Vehicles CRUD** (done)
- [ ] **Phase 2 — Packages (read-only)** — `GET /customer/packages/list.php`, Flutter packages feature, routes `/packages` + `/packages/:id` with "Book this" CTA.
- [ ] **Phase 3 — Booking History** — `GET /customer/bookings/list.php?scope=upcoming|past|all`, HistoryScreen with 3 filter chips + BookingDetailsScreen, routes `/history` + `/bookings/:id`, Cancel button on next-day rows.
- [ ] **Phase 4 — Book Slot** — `GET /customer/slots/list.php?date=`, `POST /customer/bookings/create.php` (atomic: enforces 2-per-day cap + slot capacity), `POST /customer/bookings/cancel.php`. Multi-step `BookSlotScreen` at `/book?packageId=...`.
- [ ] **Phase 5 — Home rework** — change `/customer/home.php` to return `upcoming_bookings` list (today + tomorrow), rework `HomeData` + `HomeTab` into a list of cards with a live clock-derived progress label and Cancel on next-day rows. Wire the three tiles (View Packages / Book Slot / Booking History) to `/packages` · `/book` · `/history`.

### Open decisions (defaults stand unless you say otherwise)

- Booking cancellation window: **anytime before the slot's start time on a future date** (i.e. next-day rows show Cancel; same-day rows don't).
- Per-user daily booking cap: **2 per calendar date**, enforced server-side in `bookings/create.php`.
- Progress label is **client-side derived** from `slot.start_time` + current time (e.g. "Starts in 2h 15m", "In progress", "Wrapping up"), while the admin app still owns the real `bookings.status` transitions.

### Pick up here

Next message to the agent: **"continue Phase 2"** (or point it at the plan file above).

---

## Phase I reference (auth, done previously)

## What is done (auth flow end-to-end)

The full auth slice works on the Android emulator against XAMPP/PostgreSQL on the host:

- [x] **Splash → Onboarding → Login** flow on every app launch.
- [x] **Sign Up** (email + optional phone, no country code, no Apple option) → inserts into `public.users` + `public.user_auth_accounts` + `public.user_api_tokens`, returns bearer token, app lands on Home.
- [x] **Login** by email or phone → bearer token issued, lands on Home.
- [x] **Forgot Password** → email-link reset via web page on Apache (dev mode: link is logged + returned in API response, no SMTP).
- [x] **Logout** clears stored token.
- [x] Token persistence + auto re-login on relaunch via `AuthController._bootstrap()` and `AuthStorage`.

## Tech / runtime

- **Customer app:** Flutter (`customer-app/`), Riverpod + go_router + Dio.
- **Backend API:** PHP under `admin-web/api/` (single bootstrap, JSON, bearer-token auth in `Authorization: Bearer <token>`).
- **DB:** PostgreSQL — same schema admin uses. See `DB/working schema db.txt`.
- **Web reset page:** plain PHP at `admin-web/reset_password.php`.
- **XAMPP Apache is on port 8080.** IIS owns 80, that is fine — we just don't use it.

## API base URL (already correct)

`customer-app/lib/core/api/api_client.dart` → `resolveApiBaseUrl()`:

- Android emulator → `http://10.0.2.2:8080/final/admin-web/api`
- Desktop / iOS sim → `http://localhost:8080/final/admin-web/api`

If a real device on Wi-Fi is needed later, add a branch returning `http://<host-LAN-IP>:8080/final/admin-web/api` and open the firewall.

## Folders / files of interest

### Flutter (`customer-app/lib/`)

| Path | Purpose |
|------|---------|
| `main.dart`, `app.dart` | Entry + `MaterialApp.router`. |
| `core/router/app_router.dart` | go_router config, splash gating, signed-in/out redirect rules. Routes: `/splash`, `/onboarding`, `/login`, `/register`, `/forgot-password`, `/home`. |
| `core/api/api_client.dart` | Dio instance, base URL, bearer interceptor, dev `LogInterceptor`. |
| `core/api/api_exception.dart` | `ApiException` + `mapDioError`. |
| `core/storage/auth_storage.dart` | Persists bearer token. |
| `core/storage/onboarding_storage.dart` | **In-memory only** seen flag — onboarding shows on every app run by design (per requirement). |
| `features/splash/splash_screen.dart` | Visual only; navigation handled by router. |
| `features/onboarding/onboarding_screen.dart` | 3 slides → `markSeen()` + `go('/login')`. |
| `features/auth/screens/login_screen.dart` | Email-or-phone identifier, **Forgot Password?** pushes `/forgot-password`. |
| `features/auth/screens/register_screen.dart` | No country code, no Apple option, plain phone field. |
| `features/auth/screens/forgot_password_screen.dart` | Email field; on success shows generic success and (dev only) the reset link with a Copy button. |
| `features/auth/data/auth_repository.dart` | `register`, `login`, `me`, `logout`, `forgotPassword`. |
| `features/auth/providers/auth_controller.dart` | `AuthState{unknown,signedOut,signedIn}`, bootstrap on app start. |
| `features/home/home_screen.dart` | Placeholder Home, ready for real content. |

### PHP API (`admin-web/api/`)

| File | Purpose |
|------|---------|
| `_bootstrap.php` | JSON + CORS headers, `api_send/api_error/api_require_method/api_json_body/api_str/api_hash_token/api_new_token/api_bearer_token/api_current_user/api_require_user`. |
| `index.php`, `.htaccess` | API root. |
| `auth/register.php` | Validates, bcrypt hash, inserts user + auth account + api token. |
| `auth/login.php` | Email or phone identifier, bcrypt verify, issues api token. |
| `auth/me.php` | Current user from bearer token. |
| `auth/logout.php` | Revokes current bearer token. |
| `auth/forgot_password.php` | Issues a 32-byte token, stores `sha256(token)` in `password_reset_tokens`, logs link to `error.log`, returns generic 200 with `_debug_link` for dev. |

### Web reset page

- `admin-web/reset_password.php` — standalone Apache page (loads `php/includes/database.php`). Validates token (existence, not used, not expired) and on POST: bcrypt-hashes new password, marks `password_reset_tokens.used_at`, **revokes all** active rows in `user_api_tokens` for that user (forces re-login on every device).

## Database — what is in place

Already applied on this machine:

- Base schema (`DB/working schema db.txt`).
- `DB/migration_add_is_admin.sql`.
- `DB/migration_add_user_api_tokens.sql` — required for any mobile auth.
- `password_reset_tokens` table — created by user via the schema sketch shown during this session:
  ```sql
  CREATE TABLE public.password_reset_tokens (
      id          uuid        DEFAULT gen_random_uuid() NOT NULL,
      user_id     uuid                                  NOT NULL,
      code_hash   varchar(128)                          NOT NULL,
      expires_at  timestamp                             NOT NULL,
      used_at     timestamp                             NULL,
      created_at  timestamp   DEFAULT CURRENT_TIMESTAMP NOT NULL,
      CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (id),
      CONSTRAINT password_reset_tokens_user_fkey FOREIGN KEY (user_id)
          REFERENCES public.users(id) ON DELETE CASCADE
  );
  CREATE INDEX password_reset_tokens_user_idx ON public.password_reset_tokens(user_id);
  ```
  *(There is no migration file for it yet — if you need one, write `DB/migration_add_password_reset_tokens.sql` from the snippet above so a fresh machine can run it.)*

> **Rule for next agent:** any DB-impacting change must be called out as a separate **"DB change required"** section with the SQL, the run command, and a verify query. Do not bury DB changes inside other instructions.

## How the user wants to work (sticky preferences)

- Be specific. Do only what is asked. No extra files, no extra commentary.
- Onboarding shows on **every** app run, not just first launch.
- Phone field is **single, no dial-code dropdown** (all users local).
- **No Apple sign-in** option anywhere.
- XAMPP Apache is on **port 8080**.
- Email is faked in dev (link returned + logged). Do not invent an SMTP integration without confirming.

## Quick smoke test (5 min)

1. Start XAMPP Apache. Confirm `http://localhost:8080/final/admin-web/api/auth/register.php` shows JSON `{"message":"Method not allowed."}` (means Apache + bootstrap are working).
2. `cd customer-app && flutter run` (Android emulator).
3. App → splash → onboarding → register a new user → lands on Home. Verify in DB:
   ```sql
   SELECT id, email, full_name, phone, created_at
   FROM public.users ORDER BY created_at DESC LIMIT 1;
   ```
4. Logout → login → reach Home.
5. Login screen → Forgot Password? → enter email → copy the dev link → open in host browser (replace `10.0.2.2` with `localhost`) → set new password → log back in.

## What is next (suggested priority)

1. **Home screen real content** — currently a placeholder. Spec lives in `admin-web/Extra docs/app requirements.txt`.
2. **Vehicles** CRUD (per-user) — table `public.vehicles` already exists.
3. **Browse packages + slots** read-only — endpoints under `api/` (none yet); reuse admin-side `packages_repo.php` / `slots_repo.php` shapes.
4. **Booking flow** — write endpoint that increments `service_slots.booked_count` and inserts into `bookings`. Match constraints already defined in admin's `bookings_repo.php`.
5. **Profile / change password (signed-in)** — small endpoint + screen.
6. **Production hardening for password reset:** swap dev mode for real SMTP (PHPMailer), remove `_debug_link` from JSON, hide the dev-link box in the Flutter screen behind `kDebugMode`.

## Known caveats

- The `_debug_link` field on `forgot_password.php` and the yellow dev-link box in `forgot_password_screen.dart` are **intentionally** left for local testing. Strip both before shipping.
- `Server` header from Apache exposes versions; fine for dev, harden for prod.
- `OnboardingStorage.markSeen()` still writes to SharedPreferences but the value is **ignored on next launch** (controller resets to `false`). If you ever want first-run-only behavior again, change `_load()` in `core/storage/onboarding_storage.dart` to read `storage.seen` instead of returning `false`.
- Phone numbers are stored as raw digits the user typed (no `+countrycode` prefix). Login by phone will only match exactly what was stored.

---

*End of customer-app Phase I auth handoff. Pair this file with `ADMIN_HANDOFF_SUMMARY.md` for the admin side and `admin-web/Extra docs/app requirements.txt` for product scope.*
