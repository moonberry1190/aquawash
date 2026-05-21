import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../models/home_models.dart';

class HomeRepository {
  HomeRepository(this._api);

  final ApiClient _api;

  Future<HomeData> fetch() async {
    try {
      final res = await _api.get<Map<String, dynamic>>('/customer/home.php');
      return HomeData.fromJson(res.data!);
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }
}

final homeRepositoryProvider = Provider<HomeRepository>((ref) {
  return HomeRepository(ref.watch(apiClientProvider));
});

/// Refresh with `ref.invalidate(homeProvider)` from anywhere (e.g. pull-to-refresh).
final homeProvider = FutureProvider.autoDispose<HomeData>((ref) {
  return ref.read(homeRepositoryProvider).fetch();
});
