import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Transient "your account was blocked" message.
///
/// Populated by:
///   - the Dio error interceptor in [apiClientProvider] when any protected
///     endpoint answers 403 with `error_code=account_disabled|account_locked`,
///   - directly by the login screen when the login POST itself comes back
///     with the same codes.
///
/// The login screen watches this provider and, on any non-null value, shows
/// a banner / SnackBar once, then calls [AccountBlockNotice.consume] so the
/// message doesn't redisplay on hot reload or subsequent screen mounts.
class AccountBlockNotice extends Notifier<String?> {
  @override
  String? build() => null;

  void set(String message) {
    if (message.isEmpty) return;
    state = message;
  }

  /// Mark the current message as displayed.
  void consume() {
    state = null;
  }
}

final accountBlockNoticeProvider =
    NotifierProvider<AccountBlockNotice, String?>(AccountBlockNotice.new);
