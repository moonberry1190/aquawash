import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../models/slot.dart';

class BookingRepository {
  BookingRepository(this._api);

  final ApiClient _api;

  Future<SlotsDay> listSlots(String dateYmd) async {
    try {
      final res = await _api.get<Map<String, dynamic>>(
        '/customer/slots/list.php',
        query: {'date': dateYmd},
      );
      return SlotsDay.fromJson(res.data!);
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  Future<CreatedBooking> create({
    required String slotId,
    required String packageId,
    required String vehicleId,
  }) async {
    try {
      final res = await _api.post<Map<String, dynamic>>(
        '/customer/bookings/create.php',
        data: {
          'slot_id': slotId,
          'package_id': packageId,
          'vehicle_id': vehicleId,
        },
      );
      return CreatedBooking.fromJson(
        res.data!['booking'] as Map<String, dynamic>,
      );
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  Future<void> cancel(String bookingId) async {
    try {
      await _api.post('/customer/bookings/cancel.php', data: {'id': bookingId});
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }
}

final bookingRepositoryProvider = Provider<BookingRepository>((ref) {
  return BookingRepository(ref.watch(apiClientProvider));
});

/// Slot list for a given YYYY-MM-DD. Refresh with
/// `ref.invalidate(slotsForDateProvider(date))`.
final slotsForDateProvider =
    FutureProvider.autoDispose.family<SlotsDay, String>((ref, date) {
  return ref.read(bookingRepositoryProvider).listSlots(date);
});
