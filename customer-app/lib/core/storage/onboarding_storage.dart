import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';

class OnboardingStorage {
  OnboardingStorage(this._prefs);

  static const _kSeen = 'onboarding_seen_v1';
  final SharedPreferences _prefs;

  bool get seen => _prefs.getBool(_kSeen) ?? false;

  Future<void> markSeen() => _prefs.setBool(_kSeen, true);
}

/// Resolved asynchronously at app start.
final onboardingStorageProvider =
    FutureProvider<OnboardingStorage>((ref) async {
  final prefs = await SharedPreferences.getInstance();
  return OnboardingStorage(prefs);
});

/// Synchronous "have we seen onboarding?" flag for the router.
/// Defaults to `null` until prefs load, then to `false` if unset.
class OnboardingSeenController extends Notifier<bool?> {
  @override
  bool? build() {
    Future.microtask(_load);
    return null;
  }

  Future<void> _load() async {
    try {
      final storage = await ref.read(onboardingStorageProvider.future);
      state = storage.seen;
    } catch (e, st) {
      // Never leave [state] on null or the route guard keeps /splash forever.
      debugPrint('onboarding load failed: $e\n$st');
      state = false;
    }
  }

  Future<void> markSeen() async {
    final storage = await ref.read(onboardingStorageProvider.future);
    await storage.markSeen();
    state = true;
  }
}

final onboardingSeenProvider =
    NotifierProvider<OnboardingSeenController, bool?>(
  OnboardingSeenController.new,
);
