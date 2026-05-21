import '../../auth/models/auth_models.dart';
import '../../bookings/models/wash_progress.dart';

export '../../bookings/models/wash_progress.dart'
    show WashProgress, WashStage, WashStageX, washStageOrder;

class HomeData {
  const HomeData({required this.user, this.upcomingBookings = const []});

  final AuthUser user;
  final List<UpcomingBooking> upcomingBookings;

  factory HomeData.fromJson(Map<String, dynamic> json) {
    final list = (json['upcoming_bookings'] as List?) ?? const [];
    return HomeData(
      user: AuthUser.fromJson(json['user'] as Map<String, dynamic>),
      upcomingBookings: list
          .whereType<Map<String, dynamic>>()
          .map(UpcomingBooking.fromJson)
          .toList(),
    );
  }
}

class UpcomingBooking {
  const UpcomingBooking({
    required this.id,
    required this.slotDate,
    required this.startTime,
    required this.endTime,
    required this.bookingStatus,
    this.paymentStatus,
    this.finalPrice,
    this.packageName,
    this.vehiclePlate,
    this.vehicleMakeModel,
    this.washProgress,
  });

  final String id;

  /// `YYYY-MM-DD` in the server's local date.
  final DateTime slotDate;

  /// `HH:MM` 24h.
  final String startTime;
  final String endTime;

  /// One of: pending | confirmed  (cancelled/completed are filtered out server-side).
  final String bookingStatus;

  /// null | 'unpaid' | 'paid'.
  final String? paymentStatus;

  final double? finalPrice;
  final String? packageName;
  final String? vehiclePlate;
  final String? vehicleMakeModel;

  /// Server-side snapshot of the auto wash stage. Only present for paid
  /// bookings — pending/unpaid/cancelled/refunded send `null`.
  final WashProgress? washProgress;

  /// True when this row is for a future day (i.e. tomorrow). Same-day
  /// bookings are not cancellable per the plan defaults; the server's
  /// cancel.php endpoint is the final arbiter.
  bool get isCancellable {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final d = DateTime(slotDate.year, slotDate.month, slotDate.day);
    return d.isAfter(today);
  }

  /// Start [DateTime] combining [slotDate] and [startTime].
  DateTime get startAt => _combine(slotDate, startTime);

  /// End [DateTime] combining [slotDate] and [endTime].
  DateTime get endAt => _combine(slotDate, endTime);

  static DateTime _combine(DateTime date, String hhmm) {
    final parts = hhmm.split(':');
    final h = int.tryParse(parts.isNotEmpty ? parts[0] : '') ?? 0;
    final m = int.tryParse(parts.length > 1 ? parts[1] : '') ?? 0;
    return DateTime(date.year, date.month, date.day, h, m);
  }

  factory UpcomingBooking.fromJson(Map<String, dynamic> json) {
    final pkg = json['package'];
    final veh = json['vehicle'];
    String? makeModel;
    if (veh is Map<String, dynamic>) {
      final provided = (veh['make_model'] ?? '').toString().trim();
      if (provided.isNotEmpty) {
        makeModel = provided;
      } else {
        final parts = <String>[
          if ((veh['make'] ?? '').toString().trim().isNotEmpty)
            veh['make'].toString().trim(),
          if ((veh['model'] ?? '').toString().trim().isNotEmpty)
            veh['model'].toString().trim(),
        ];
        if (parts.isNotEmpty) makeModel = parts.join(' ');
      }
    }
    final ymd = DateTime.parse(json['slot_date'].toString());
    final st  = (json['start_time'] ?? '').toString();
    final et  = (json['end_time']   ?? '').toString();
    final bookingStatus = (json['booking_status'] ?? 'pending').toString();
    return UpcomingBooking(
      id: json['id'].toString(),
      slotDate: ymd,
      startTime: st,
      endTime: et,
      bookingStatus: bookingStatus,
      paymentStatus: json['payment_status'] as String?,
      finalPrice: (json['final_price'] as num?)?.toDouble(),
      packageName: pkg is Map<String, dynamic>
          ? pkg['name'] as String?
          : null,
      vehiclePlate: veh is Map<String, dynamic>
          ? veh['plate_number'] as String?
          : null,
      vehicleMakeModel: makeModel,
      washProgress: WashProgress.fromJson(
        json['wash_progress'] is Map<String, dynamic>
            ? json['wash_progress'] as Map<String, dynamic>
            : null,
        slotStart: _combine(ymd, st),
        slotEnd: _combine(ymd, et),
      ),
    );
  }
}
