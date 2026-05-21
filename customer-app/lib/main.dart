import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_stripe/flutter_stripe.dart';

import 'app.dart';
import 'core/config/stripe_config.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  // Initialise Stripe with the publishable key. The same key is also
  // returned by /payments/create_intent.php and re-applied at checkout
  // time so that the live server config wins on a key mismatch.
  if (isStripeConfigured) {
    try {
      Stripe.publishableKey = kStripePublishableKey;
      Stripe.merchantIdentifier = 'merchant.com.aqua.aquawash';
      await Stripe.instance
          .applySettings()
          .timeout(const Duration(seconds: 8));
    } catch (e, st) {
      if (kDebugMode) {
        debugPrint('Stripe applySettings failed (app still starts): $e\n$st');
      }
    }
  }

  runApp(const ProviderScope(child: AquaWashApp()));
}
