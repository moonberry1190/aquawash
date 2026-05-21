package com.aqua.aquawash

import io.flutter.embedding.android.FlutterFragmentActivity

// flutter_stripe (PaymentSheet) requires FragmentActivity, not plain FlutterActivity.
// https://github.com/flutter-stripe/flutter_stripe#android
class MainActivity : FlutterFragmentActivity()
