import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../../booking/data/booking_repository.dart';
import '../../home/data/home_repository.dart';
import '../models/booking.dart';

class BookingsRepository {
  BookingsRepository(this._api);

  final ApiClient _api;

  Future<List<Booking>> list(BookingScope scope) async {
    try {
      final res = await _api.get<Map<String, dynamic>>(
        '/customer/bookings/list.php',
        query: {'scope': scope.wire},
      );
      final raw = (res.data?['bookings'] as List?) ?? const [];
      return raw
          .whereType<Map<String, dynamic>>()
          .map(Booking.fromJson)
          .toList();
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }
}

final bookingsRepositoryProvider = Provider<BookingsRepository>((ref) {
  return BookingsRepository(ref.watch(apiClientProvider));
});

/// Refresh with `ref.invalidate(bookingsProvider(scope))`.
final bookingsProvider = FutureProvider.autoDispose
    .family<List<Booking>, BookingScope>((ref, scope) {
  return ref.read(bookingsRepositoryProvider).list(scope);
});

/// Cancel and invalidate all three scoped lists + the home screen.
Future<void> cancelBooking(WidgetRef ref, String bookingId) async {
  await ref.read(bookingRepositoryProvider).cancel(bookingId);
  ref.invalidate(bookingsProvider(BookingScope.upcoming));
  ref.invalidate(bookingsProvider(BookingScope.past));
  ref.invalidate(bookingsProvider(BookingScope.all));
  ref.invalidate(homeProvider);
}
