import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../models/payment_intent_response.dart';

class PaymentRepository {
  PaymentRepository(this._api);

  final ApiClient _api;

  /// Ask the server to create (or reuse) a Stripe PaymentIntent for the
  /// given booking and return its client_secret + display info.
  Future<PaymentIntentResponse> createIntent(String bookingId) async {
    try {
      final res = await _api.post<Map<String, dynamic>>(
        '/customer/payments/create_intent.php',
        data: {'booking_id': bookingId},
      );
      return PaymentIntentResponse.fromJson(res.data!);
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  /// Confirm payment on the server. The server re-checks Stripe directly
  /// (never trusting the client) and, on success, flips the booking to
  /// `paid`, stamps the transaction row and creates the invoice row.
  Future<ConfirmPaymentResponse> confirm({
    required String bookingId,
    required String paymentIntentId,
  }) async {
    try {
      final res = await _api.post<Map<String, dynamic>>(
        '/customer/payments/confirm.php',
        data: {
          'booking_id': bookingId,
          'payment_intent_id': paymentIntentId,
        },
      );
      return ConfirmPaymentResponse.fromJson(res.data!);
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }
}

final paymentRepositoryProvider = Provider<PaymentRepository>((ref) {
  return PaymentRepository(ref.watch(apiClientProvider));
});
