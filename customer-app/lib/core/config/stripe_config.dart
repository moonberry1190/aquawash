/// Stripe sandbox configuration for the customer app.
///
/// `kStripePublishableKey` is the test-mode publishable key from
/// https://dashboard.stripe.com/test/apikeys (it starts with "pk_test_").
/// It is safe to ship inside the app -- the secret key (`sk_test_...`) lives
/// only on the server in `admin-web/api/config/stripe.php`.
///
/// IMPORTANT: paste the SAME publishable key in both files so the
/// PaymentSheet on the device hits the same Stripe project as the
/// PaymentIntent the server creates.
const String kStripePublishableKey = 'pk_test_51TPzaRFGB0D64nmvyHNLDttVeZi6IIEdNxrMa4UawEGb0t0ASAfCwiIrb38AEdGqqhsRGDpwjnVBkVAGCZX8pRi900QiTzyx0X';

/// Country code Stripe associates with the merchant. Required by some
/// PaymentSheet integrations (Apple Pay etc.) but harmless on Android.
const String kStripeMerchantCountryCode = 'US';

/// Display name shown inside Stripe's PaymentSheet header.
const String kStripeMerchantName = 'Aqua Wash';

/// True when the publishable key looks like a real Stripe test key
/// (starts with the standard `pk_test_` prefix and is long enough).
/// Used by the checkout screen to decide whether to call Stripe at all.
bool get isStripeConfigured =>
    kStripePublishableKey.startsWith('pk_test_') &&
    kStripePublishableKey.length >= 50 &&
    !kStripePublishableKey.contains('REPLACE_ME');
