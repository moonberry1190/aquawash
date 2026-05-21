import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../models/auth_models.dart';

class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  Future<AuthSession> register({
    required String fullName,
    required String email,
    required String password,
    String? phone,
  }) async {
    try {
      final res = await _api.post<Map<String, dynamic>>(
        '/auth/register.php',
        data: {
          'full_name': fullName,
          'email': email,
          'password': password,
          if (phone != null && phone.isNotEmpty) 'phone': phone,
        },
      );
      return AuthSession.fromJson(res.data!);
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  /// [identifier] is either an email address or a phone number.
  Future<AuthSession> login({
    required String identifier,
    required String password,
  }) async {
    try {
      final res = await _api.post<Map<String, dynamic>>(
        '/auth/login.php',
        data: {'identifier': identifier, 'password': password},
      );
      return AuthSession.fromJson(res.data!);
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  /// Returns the dev `_debug_link` if the server included one (local dev mode),
  /// otherwise `null`. The user-facing UX should not depend on this.
  Future<String?> forgotPassword({required String email}) async {
    try {
      final res = await _api.post<Map<String, dynamic>>(
        '/auth/forgot_password.php',
        data: {'email': email},
      );
      final link = res.data?['_debug_link'];
      return link is String ? link : null;
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  Future<AuthUser> me() async {
    try {
      final res = await _api.get<Map<String, dynamic>>('/auth/me.php');
      return AuthUser.fromJson(res.data!['user'] as Map<String, dynamic>);
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  Future<void> logout() async {
    try {
      await _api.post('/auth/logout.php');
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }
}

final authRepositoryProvider = Provider<AuthRepository>((ref) {
  return AuthRepository(ref.watch(apiClientProvider));
});
