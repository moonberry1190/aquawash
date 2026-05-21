import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../models/package.dart';

class PackagesRepository {
  PackagesRepository(this._api);

  final ApiClient _api;

  Future<List<Package>> list() async {
    try {
      final res = await _api.get<Map<String, dynamic>>(
        '/customer/packages/list.php',
      );
      final raw = (res.data?['packages'] as List?) ?? const [];
      return raw
          .whereType<Map<String, dynamic>>()
          .map(Package.fromJson)
          .toList();
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }
}

final packagesRepositoryProvider = Provider<PackagesRepository>((ref) {
  return PackagesRepository(ref.watch(apiClientProvider));
});

/// Refresh with `ref.invalidate(packagesProvider)` after any mutation.
final packagesProvider = FutureProvider.autoDispose<List<Package>>((ref) {
  return ref.read(packagesRepositoryProvider).list();
});

/// Looks up a single package from the cached list. Returns null if not found
/// (e.g. when the list has not loaded yet or the id is stale).
final packageByIdProvider =
    Provider.autoDispose.family<AsyncValue<Package?>, String>((ref, id) {
  final async = ref.watch(packagesProvider);
  return async.whenData((list) {
    for (final p in list) {
      if (p.id == id) return p;
    }
    return null;
  });
});
