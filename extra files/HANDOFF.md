# Aqua Wash — work summary & handoff

This document summarizes changes and context from recent development so the next person (or you later) can pick up quickly. For **URLs, ports, and where to change them**, see `LOCAL_DEV_SETTINGS.txt` in this folder.

---

## What was done

### Stripe (test mode)

- **Publishable key** lives in `customer-app/lib/core/config/stripe_config.dart` (`kStripePublishableKey`). **Secret key** and matching publishable key live in `admin-web/api/config/stripe.php` only on the server.
- **`isStripeConfigured`** was fixed: it no longer compared the real `pk_test_` string to itself (which always made checkout think Stripe was “not configured”). It now checks a sensible pattern (`pk_test_`, min length, no `PLACEHOLDER` / `REPLACE_ME` text).
- **Checkout UI** no longer hard-codes `Rs.` for the charged amount. `PaymentIntentResponse.chargedDisplayLabel` formats the amount using **`amountMinor` + `currency`** from the API so labels match what Stripe actually charges (e.g. USD on server) while the rest of the app can still show PKR for reference.
- The **info box** on checkout notes when the charge is in USD and other screens may still show PKR.
- `main.dart` wraps **`Stripe.instance.applySettings()`** in `try`/`catch` and an **8s timeout** so a bad or slow native Stripe init does not block the app from starting.

### Mobile API (Dio) — base URL, timeouts, errors

- **`resolveApiBaseUrl()`** in `customer-app/lib/core/api/api_client.dart` is set to your working setup:
  - **Android emulator:** `http://10.0.2.2:8080/final/admin-web/api`
  - **Same machine (web/desktop/iOS sim):** `http://localhost:8080/final/admin-web/api`
- **Dio** uses longer timeouts for local dev + `create_intent` (PHP + DB + Stripe): connect/send **30s**, receive **45s**, and **`sendTimeout`** is set.
- **`mapDioError`** gives a clearer message for connection/receive timeouts (points to XAMPP and checking the base URL).

### App startup / splash

The router keeps users on `/splash` until **auth** is not `unknown` and **onboarding** is not `null`.

- **`OnboardingSeenController`**: it now **reads `storage.seen`** from `SharedPreferences` (previously it always set `false` after load, ignoring completed onboarding). **`_load`** uses **try/catch** so a failed prefs read cannot leave `seen == null` forever (which would **stick the app on splash**).
- **`AuthController` `_bootstrap`**: `me()` is wrapped in **`Future.timeout`** so session validation does not wait indefinitely; errors clear storage and go to **signed out**.

### Reference file

- **`LOCAL_DEV_SETTINGS.txt`**: one place for port **8080**, path **`/final`**, browser vs emulator URLs, which Dart file to edit, Stripe file paths, and “if you change port, restart the app”.

---

## Key files (quick map)

| Area | Path |
|------|------|
| API base URL & Dio timeouts | `customer-app/lib/core/api/api_client.dart` |
| Stripe publishable + “configured?” check | `customer-app/lib/core/config/stripe_config.dart` |
| Stripe init on cold start | `customer-app/lib/main.dart` |
| Onboarding + prefs | `customer-app/lib/core/storage/onboarding_storage.dart` |
| Auth bootstrap / `me()` | `customer-app/lib/features/auth/providers/auth_controller.dart` |
| router / splash gating | `customer-app/lib/core/router/app_router.dart` |
| Checkout + labels | `customer-app/lib/features/payment/screens/checkout_screen.dart` |
| Intent model (charged line) | `customer-app/lib/features/payment/models/payment_intent_response.dart` |
| Server Stripe + currency | `admin-web/api/config/stripe.php` |
| Create PaymentIntent | `admin-web/api/customer/payments/create_intent.php` |

---

## How to verify locally

1. XAMPP Apache on **8080**; in browser: `http://localhost:8080/final/admin-web/api/` → JSON with `"status":"ok"`.
2. **Full restart** Flutter after changing `const` or API URL (`flutter run`, not only hot reload).
3. **Emulator** must use **`10.0.2.2`**, not `127.0.0.1`, to reach the host PC.
4. Checkout: booking in a payable state → `POST` create intent → PaymentSheet. Test card: `4242`… from Stripe docs.

---

## Business / product notes (Stripe)

- **PKR in UI vs USD in Stripe:** server was configured for **USD** + **US** merchant for reliable test; checkout copy explains that. For production, either use real **PKR** when your Stripe account supports it, or add **real FX** if you show PKR but charge in another currency. Do not treat the numeric `final_price` as both PKR and USD in production without an explicit policy.

- **Security:** if test **secret** keys were ever pasted into chat, **roll** the secret in the [Stripe Dashboard](https://dashboard.stripe.com/test/apikeys) and update `admin-web/api/config/stripe.php` only. Do not commit live keys; keep `stripe.php` out of public repos if it holds secrets.

---

## Optional follow-ups

- Point `resolveApiBaseUrl()` at a **staged/production** host when you stop using only local XAMPP (e.g. `--dart-define` or flavors).
- Align **invoice** / **package** screens if you need strict PKR + USD policy company-wide.
- If splash still feels slow, profile **`/auth/me.php`** and secure storage on first read.

---

*Generated for handoff; adjust dates and owners as your team requires.*
