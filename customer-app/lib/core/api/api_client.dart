import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../storage/auth_storage.dart';
import 'account_block_notice.dart';
import 'api_exception.dart';

/// Base URL for the local PHP API.
///
/// On the Android emulator the host PC is reached at `10.0.2.2` (not
/// `localhost`). **Port must match Apache** (this project uses XAMPP on 8080).
String resolveApiBaseUrl() {
  if (defaultTargetPlatform == TargetPlatform.android) {
    return 'http://10.0.2.2:8080/final/admin-web/api';
  }
  return 'http://localhost:8080/final/admin-web/api';
}

class ApiClient {
  ApiClient(this._dio);

  final Dio _dio;

  Dio get raw => _dio;

  Future<Response<T>> get<T>(String path, {Map<String, dynamic>? query}) =>
      _dio.get<T>(path, queryParameters: query);

  Future<Response<T>> post<T>(String path, {Object? data}) =>
      _dio.post<T>(path, data: data);
}

ApiException mapDioError(DioException e) {
  final response = e.response;
  if (response != null) {
    final data = response.data;
    String message = 'Request failed (${response.statusCode}).';
    Map<String, String>? fieldErrors;
    String? errorCode;
    DateTime? disabledUntil;
    if (data is Map) {
      if (data['message'] is String) message = data['message'] as String;
      if (data['errors'] is Map) {
        fieldErrors = (data['errors'] as Map).map(
          (k, v) => MapEntry(k.toString(), v.toString()),
        );
      }
      if (data['error_code'] is String) {
        errorCode = data['error_code'] as String;
      }
      final until = data['disabled_until'];
      if (until is String && until.isNotEmpty) {
        // Server emits a Postgres-style "YYYY-MM-DD HH:MM:SS[.fff]" local
        // timestamp. DateTime.tryParse accepts both that and ISO-8601.
        disabledUntil = DateTime.tryParse(until.replaceFirst(' ', 'T'));
      }
    }
    return ApiException(
      message,
      statusCode: response.statusCode,
      fieldErrors: fieldErrors,
      errorCode: errorCode,
      disabledUntil: disabledUntil,
    );
  }
  if (e.type == DioExceptionType.receiveTimeout ||
      e.type == DioExceptionType.connectionTimeout) {
    return ApiException(
      'Server did not respond in time (${resolveApiBaseUrl()}). '
      'Confirm Apache/XAMPP is running and the port in api_client.dart matches '
      'your setup; payment calls Stripe and may need a cold request.',
    );
  }
  return ApiException(
    e.message ?? 'Network error. Check your connection.',
  );
}

final apiClientProvider = Provider<ApiClient>((ref) {
  final storage = ref.watch(authStorageProvider);

  final dio = Dio(
    BaseOptions(
      baseUrl: resolveApiBaseUrl(),
      // Checkout hits PHP + DB + Stripe; first request can be slow on XAMPP.
      connectTimeout: const Duration(seconds: 30),
      sendTimeout: const Duration(seconds: 30),
      receiveTimeout: const Duration(seconds: 45),
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
      },
    ),
  );

  dio.interceptors.add(
    InterceptorsWrapper(
      onRequest: (options, handler) async {
        final token = await storage.readToken();
        if (token != null && token.isNotEmpty) {
          options.headers['Authorization'] = 'Bearer $token';
        }
        handler.next(options);
      },
      onError: (error, handler) {
        // Server sent 403 + error_code=account_disabled|account_locked.
        // Treat this as a forced sign-out: wipe the token, push the reason
        // onto [accountBlockNoticeProvider] so the login screen can show a
        // banner, and let the original error bubble up unchanged.
        final res = error.response;
        if (res != null && res.statusCode == 403) {
          final data = res.data;
          if (data is Map) {
            final code = data['error_code'];
            if (code == 'account_disabled' || code == 'account_locked') {
              final msg = (data['message'] is String)
                  ? data['message'] as String
                  : (code == 'account_disabled'
                      ? 'Your account has been disabled.'
                      : 'Your account is temporarily locked.');
              // Drop the saved token immediately so no further request leaks
              // a dead token. The auth controller is listening to this
              // notice and will transition to signed-out when we set it.
              storage.clear();
              ref.read(accountBlockNoticeProvider.notifier).set(msg);
            }
          }
        }
        handler.next(error);
      },
    ),
  );

  if (kDebugMode) {
    dio.interceptors.add(LogInterceptor(
      requestBody: true,
      responseBody: true,
      logPrint: (obj) => debugPrint(obj.toString()),
    ));
  }

  return ApiClient(dio);
});
