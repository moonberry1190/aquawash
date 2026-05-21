import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../../bookings/data/bookings_repository.dart';
import '../../bookings/models/booking.dart';
import '../../home/data/home_repository.dart';

/// Result of a successful "create refund request" call.
class RefundCreateResult {
  const RefundCreateResult({required this.refund, required this.message});
  final RefundRequest refund;

  /// User-facing copy from the server (the canonical
  /// "50% amount will be refunded within 24 hours..." line).
  final String message;
}

class RefundRepository {
  RefundRepository(this._api);

  final ApiClient _api;

  Future<RefundCreateResult> create({
    required String bookingId,
    String? reason,
  }) async {
    try {
      final res = await _api.post<Map<String, dynamic>>(
        '/customer/refunds/create.php',
        data: {
          'booking_id': bookingId,
          if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
        },
      );
      final body = res.data ?? const <String, dynamic>{};
      final refundJson = (body['refund_request'] as Map?)?.cast<String, dynamic>()
          ?? const <String, dynamic>{};
      return RefundCreateResult(
        refund: RefundRequest.fromJson(refundJson),
        message: (body['message']
                ?? '50% amount will be refunded within 24 hours. Our team will contact you for the refund process.')
            .toString(),
      );
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  Future<List<RefundRequest>> list() async {
    try {
      final res = await _api.get<Map<String, dynamic>>('/customer/refunds/list.php');
      final raw = (res.data?['refund_requests'] as List?) ?? const [];
      return raw
          .whereType<Map<String, dynamic>>()
          .map(RefundRequest.fromJson)
          .toList();
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }
}

final refundRepositoryProvider = Provider<RefundRepository>(
  (ref) => RefundRepository(ref.watch(apiClientProvider)),
);

final refundsListProvider =
    FutureProvider.autoDispose<List<RefundRequest>>((ref) {
  return ref.read(refundRepositoryProvider).list();
});

/// Submit a refund request and invalidate all the lists it could affect.
Future<RefundCreateResult> requestRefund(
  WidgetRef ref, {
  required String bookingId,
  String? reason,
}) async {
  final result = await ref
      .read(refundRepositoryProvider)
      .create(bookingId: bookingId, reason: reason);
  ref.invalidate(bookingsProvider(BookingScope.upcoming));
  ref.invalidate(bookingsProvider(BookingScope.past));
  ref.invalidate(bookingsProvider(BookingScope.all));
  ref.invalidate(homeProvider);
  ref.invalidate(refundsListProvider);
  return result;
}
