class AuthUser {
  AuthUser({
    required this.id,
    required this.email,
    required this.fullName,
    this.phone,
    this.loyaltyPoints = 0,
  });

  final String id;
  final String email;
  final String fullName;
  final String? phone;
  final int loyaltyPoints;

  factory AuthUser.fromJson(Map<String, dynamic> json) => AuthUser(
        id: json['id'].toString(),
        email: (json['email'] ?? '') as String,
        fullName: (json['full_name'] ?? json['name'] ?? '') as String,
        phone: json['phone'] as String?,
        loyaltyPoints:
            (json['loyalty_points'] as num?)?.toInt() ?? 0,
      );

  AuthUser copyWith({
    String? fullName,
    String? phone,
    int? loyaltyPoints,
  }) =>
      AuthUser(
        id: id,
        email: email,
        fullName: fullName ?? this.fullName,
        phone: phone ?? this.phone,
        loyaltyPoints: loyaltyPoints ?? this.loyaltyPoints,
      );
}

class AuthSession {
  AuthSession({required this.user, required this.token});

  final AuthUser user;
  final String token;

  factory AuthSession.fromJson(Map<String, dynamic> json) => AuthSession(
        token: json['token'] as String,
        user: AuthUser.fromJson(json['user'] as Map<String, dynamic>),
      );
}
