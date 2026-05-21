class ApiException implements Exception {
  ApiException(
    this.message, {
    this.statusCode,
    this.fieldErrors,
    this.errorCode,
    this.disabledUntil,
  });

  final String message;
  final int? statusCode;
  final Map<String, String>? fieldErrors;

  /// Stable machine-readable code from the backend (e.g. `account_disabled`,
  /// `account_locked`). Used to branch the UI without parsing [message].
  final String? errorCode;

  /// When [errorCode] == `account_locked`, the ISO timestamp until which the
  /// account is locked. Can be used to render a "try again in ..." message.
  final DateTime? disabledUntil;

  bool get isAccountDisabled => errorCode == 'account_disabled';
  bool get isAccountLocked   => errorCode == 'account_locked';
  bool get isAccountBlocked  => isAccountDisabled || isAccountLocked;

  @override
  String toString() => 'ApiException($statusCode / $errorCode): $message';
}
