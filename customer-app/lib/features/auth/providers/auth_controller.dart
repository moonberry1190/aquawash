import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/account_block_notice.dart';
import '../../../core/storage/auth_storage.dart';
import '../data/auth_repository.dart';
import '../models/auth_models.dart';

enum AuthStatus { unknown, signedOut, signedIn }

class AuthState {
  const AuthState({required this.status, this.user});

  final AuthStatus status;
  final AuthUser? user;

  const AuthState.unknown() : this(status: AuthStatus.unknown);
  const AuthState.signedOut() : this(status: AuthStatus.signedOut);
  const AuthState.signedIn(AuthUser user)
      : this(status: AuthStatus.signedIn, user: user);
}

class AuthController extends Notifier<AuthState> {
  @override
  AuthState build() {
    // When any API call lands on account_disabled / account_locked, the Dio
    // interceptor clears the token and pushes a message onto the notice
    // provider. We react here by flipping to signed-out so the router
    // redirects to /login; the login screen is responsible for showing
    // the banner itself.
    ref.listen<String?>(accountBlockNoticeProvider, (prev, next) {
      if (next != null && next.isNotEmpty &&
          state.status != AuthStatus.signedOut) {
        state = const AuthState.signedOut();
      }
    });

    Future.microtask(_bootstrap);
    return const AuthState.unknown();
  }

  Future<void> _bootstrap() async {
    final storage = ref.read(authStorageProvider);
    try {
      final token = await storage.readToken();
      if (token == null || token.isEmpty) {
        state = const AuthState.signedOut();
        return;
      }
      // Same timeout as [ApiClient] so splash cannot sit behind a hung call.
      final user = await ref
          .read(authRepositoryProvider)
          .me()
          .timeout(
            const Duration(seconds: 35),
            onTimeout: () => throw TimeoutException('me()'),
          );
      state = AuthState.signedIn(user);
    } on Object {
      try {
        await storage.clear();
      } catch (_) {
        // ignore
      }
      state = const AuthState.signedOut();
    }
  }

  Future<void> register({
    required String fullName,
    required String email,
    required String password,
    String? phone,
  }) async {
    final session = await ref.read(authRepositoryProvider).register(
          fullName: fullName,
          email: email,
          password: password,
          phone: phone,
        );
    await ref.read(authStorageProvider).saveToken(session.token);
    state = AuthState.signedIn(session.user);
  }

  Future<void> login({
    required String identifier,
    required String password,
  }) async {
    final session = await ref.read(authRepositoryProvider).login(
          identifier: identifier,
          password: password,
        );
    await ref.read(authStorageProvider).saveToken(session.token);
    state = AuthState.signedIn(session.user);
  }

  /// Keeps [AuthUser.loyaltyPoints] in sync with the home API after washes complete.
  void syncLoyaltyFromHome(int points) {
    final u = state.user;
    if (u == null || u.loyaltyPoints == points) return;
    state = AuthState.signedIn(u.copyWith(loyaltyPoints: points));
  }

  /// Local profile update until a dedicated backend profile endpoint is added.
  void updateLocalProfile({required String fullName, String? phone}) {
    final u = state.user;
    if (u == null) return;
    state = AuthState.signedIn(
      u.copyWith(
        fullName: fullName.trim(),
        phone: (phone ?? '').trim().isEmpty ? null : phone!.trim(),
      ),
    );
  }

  Future<void> logout() async {
    try {
      await ref.read(authRepositoryProvider).logout();
    } catch (_) {
      // Local sign-out should always succeed even if the network call fails.
    }
    await ref.read(authStorageProvider).clear();
    state = const AuthState.signedOut();
  }
}

final authControllerProvider =
    NotifierProvider<AuthController, AuthState>(AuthController.new);
