import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/auth/providers/auth_controller.dart';
import '../../features/auth/screens/forgot_password_screen.dart';
import '../../features/auth/screens/login_screen.dart';
import '../../features/auth/screens/register_screen.dart';
import '../../features/home/home_screen.dart';
import '../../features/booking/screens/book_slot_screen.dart';
import '../../features/bookings/models/booking.dart';
import '../../features/bookings/screens/booking_details_screen.dart';
import '../../features/bookings/screens/history_screen.dart';
import '../../features/onboarding/onboarding_screen.dart';
import '../../features/packages/screens/package_details_screen.dart';
import '../../features/packages/screens/packages_screen.dart';
import '../../features/payment/screens/checkout_screen.dart';
import '../../features/profile/screens/edit_profile_screen.dart';
import '../../features/profile/screens/help_support_screen.dart';
import '../../features/profile/screens/loyalty_rewards_screen.dart';
import '../../features/profile/screens/notifications_screen.dart';
import '../../features/splash/splash_screen.dart';
import '../../features/vehicles/screens/vehicle_form_screen.dart';
import '../../features/vehicles/screens/vehicles_screen.dart';
import '../storage/onboarding_storage.dart';

final routerProvider = Provider<GoRouter>((ref) {
  final notifier = _AuthRouteRefresh(ref);
  ref.onDispose(notifier.dispose);

  return GoRouter(
    initialLocation: '/splash',
    refreshListenable: notifier,
    redirect: (context, state) {
      final auth = ref.read(authControllerProvider);
      final seen = ref.read(onboardingSeenProvider);
      final loc = state.matchedLocation;

      // While either bootstrap is still resolving, stay on splash.
      if (auth.status == AuthStatus.unknown || seen == null) {
        return loc == '/splash' ? null : '/splash';
      }

      final signedIn = auth.status == AuthStatus.signedIn;

      if (signedIn) {
        if (loc == '/splash' ||
            loc == '/onboarding' ||
            loc == '/login' ||
            loc == '/register' ||
            loc == '/forgot-password') {
          return '/home';
        }
        return null;
      }

      // Not signed in: route through onboarding on first launch.
      if (!seen) {
        return loc == '/onboarding' ? null : '/onboarding';
      }
      if (loc == '/splash' || loc == '/home' || loc == '/onboarding') {
        return '/login';
      }
      return null;
    },
    routes: [
      GoRoute(path: '/splash', builder: (_, _) => const SplashScreen()),
      GoRoute(
          path: '/onboarding', builder: (_, _) => const OnboardingScreen()),
      GoRoute(path: '/login', builder: (_, _) => const LoginScreen()),
      GoRoute(path: '/register', builder: (_, _) => const RegisterScreen()),
      GoRoute(
          path: '/forgot-password',
          builder: (_, _) => const ForgotPasswordScreen()),
      GoRoute(path: '/home', builder: (_, _) => const HomeScreen()),
      GoRoute(
        path: '/profile/edit',
        builder: (_, _) => const EditProfileScreen(),
      ),
      GoRoute(
        path: '/profile/loyalty',
        builder: (_, _) => const LoyaltyRewardsScreen(),
      ),
      GoRoute(
        path: '/profile/notifications',
        builder: (_, _) => const NotificationsScreen(),
      ),
      GoRoute(
        path: '/profile/help',
        builder: (_, _) => const HelpSupportScreen(),
      ),
      GoRoute(
        path: '/vehicles',
        builder: (_, _) => const VehiclesScreen(),
      ),
      GoRoute(
        path: '/vehicles/new',
        builder: (_, _) => const VehicleFormScreen(),
      ),
      GoRoute(
        path: '/vehicles/:id/edit',
        builder: (_, state) => VehicleFormScreen(
          vehicleId: state.pathParameters['id'],
        ),
      ),
      GoRoute(
        path: '/packages',
        builder: (_, _) => const PackagesScreen(),
      ),
      GoRoute(
        path: '/packages/:id',
        builder: (_, state) => PackageDetailsScreen(
          packageId: state.pathParameters['id'] ?? '',
        ),
      ),
      GoRoute(
        path: '/book',
        builder: (_, state) => BookSlotScreen(
          packageId: state.uri.queryParameters['packageId'] ?? '',
        ),
      ),
      GoRoute(
        path: '/history',
        builder: (_, _) => const HistoryScreen(),
      ),
      GoRoute(
        path: '/bookings/:id',
        builder: (_, state) => BookingDetailsScreen(
          bookingId: state.pathParameters['id'] ?? '',
          seed: state.extra is Booking ? state.extra as Booking : null,
        ),
      ),
      GoRoute(
        path: '/checkout',
        builder: (_, state) => CheckoutScreen(
          bookingId: state.uri.queryParameters['bookingId'] ?? '',
        ),
      ),
    ],
  );
});

class _AuthRouteRefresh extends ChangeNotifier {
  _AuthRouteRefresh(this._ref) {
    _authSub = _ref.listen<AuthState>(
      authControllerProvider,
      (_, _) => notifyListeners(),
    );
    _onboardSub = _ref.listen<bool?>(
      onboardingSeenProvider,
      (_, _) => notifyListeners(),
    );
  }

  final Ref _ref;
  late final ProviderSubscription<AuthState> _authSub;
  late final ProviderSubscription<bool?> _onboardSub;

  @override
  void dispose() {
    _authSub.close();
    _onboardSub.close();
    super.dispose();
  }
}
