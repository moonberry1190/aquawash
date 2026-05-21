import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../models/vehicle.dart';

class VehiclesRepository {
  VehiclesRepository(this._api);

  final ApiClient _api;

  Future<List<Vehicle>> list() async {
    try {
      final res = await _api.get<Map<String, dynamic>>(
        '/customer/vehicles/list.php',
      );
      final raw = (res.data?['vehicles'] as List?) ?? const [];
      return raw
          .whereType<Map<String, dynamic>>()
          .map(Vehicle.fromJson)
          .toList();
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  Future<Vehicle> create({
    required String plateNumber,
    required String make,
    required String category,
    required String color,
  }) async {
    try {
      final res = await _api.post<Map<String, dynamic>>(
        '/customer/vehicles/create.php',
        data: {
          'plate_number': plateNumber,
          'make': make,
          'vehicle_type': category,
          'color': color,
        },
      );
      return Vehicle.fromJson(res.data!['vehicle'] as Map<String, dynamic>);
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  Future<Vehicle> update({
    required String id,
    required String plateNumber,
    required String make,
    required String category,
    required String color,
  }) async {
    try {
      final res = await _api.post<Map<String, dynamic>>(
        '/customer/vehicles/update.php',
        data: {
          'id': id,
          'plate_number': plateNumber,
          'make': make,
          'vehicle_type': category,
          'color': color,
        },
      );
      return Vehicle.fromJson(res.data!['vehicle'] as Map<String, dynamic>);
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  Future<void> delete(String id) async {
    try {
      await _api.post(
        '/customer/vehicles/delete.php',
        data: {'id': id},
      );
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }
}

final vehiclesRepositoryProvider = Provider<VehiclesRepository>((ref) {
  return VehiclesRepository(ref.watch(apiClientProvider));
});

/// Refresh with `ref.invalidate(vehiclesProvider)` after any mutation.
final vehiclesProvider = FutureProvider.autoDispose<List<Vehicle>>((ref) {
  return ref.read(vehiclesRepositoryProvider).list();
});
