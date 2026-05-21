class Slot {
  const Slot({
    required this.id,
    required this.startTime,
    required this.endTime,
    required this.maxCapacity,
    required this.bookedCount,
    required this.available,
    required this.isFull,
    required this.isExpired,
  });

  final String id;
  final String startTime; // HH:MM
  final String endTime;   // HH:MM
  final int maxCapacity;
  final int bookedCount;
  final int available;
  final bool isFull;
  final bool isExpired;

  bool get isBookable => !isFull && !isExpired;

  factory Slot.fromJson(Map<String, dynamic> json) => Slot(
        id: json['id'].toString(),
        startTime: (json['start_time'] ?? '').toString(),
        endTime: (json['end_time'] ?? '').toString(),
        maxCapacity: _asInt(json['max_capacity']),
        bookedCount: _asInt(json['booked_count']),
        available: _asInt(json['available']),
        isFull: json['is_full'] == true,
        isExpired: json['is_expired'] == true,
      );

  static int _asInt(Object? v) {
    if (v is int) return v;
    if (v is num) return v.toInt();
    return int.tryParse('$v') ?? 0;
  }
}

class SlotsDay {
  const SlotsDay({
    required this.date,
    required this.slots,
    required this.userBookingsThisDay,
    required this.dailyCap,
  });

  final String date; // YYYY-MM-DD
  final List<Slot> slots;
  final int userBookingsThisDay;
  final int dailyCap;

  bool get userHasRoom => userBookingsThisDay < dailyCap;

  factory SlotsDay.fromJson(Map<String, dynamic> json) => SlotsDay(
        date: (json['date'] ?? '').toString(),
        slots: ((json['slots'] as List?) ?? const [])
            .whereType<Map<String, dynamic>>()
            .map(Slot.fromJson)
            .toList(),
        userBookingsThisDay: Slot._asInt(json['user_bookings_this_day']),
        dailyCap: Slot._asInt(json['daily_cap']),
      );
}

class CreatedBooking {
  const CreatedBooking({
    required this.id,
    required this.bookingStatus,
    required this.slotDate,
    required this.startTime,
    required this.endTime,
    this.finalPrice,
  });

  final String id;
  final String bookingStatus;
  final String slotDate;
  final String startTime;
  final String endTime;
  final double? finalPrice;

  factory CreatedBooking.fromJson(Map<String, dynamic> json) => CreatedBooking(
        id: json['id'].toString(),
        bookingStatus: (json['booking_status'] ?? 'pending').toString(),
        slotDate: (json['slot_date'] ?? '').toString(),
        startTime: (json['start_time'] ?? '').toString(),
        endTime: (json['end_time'] ?? '').toString(),
        finalPrice: json['final_price'] == null
            ? null
            : (json['final_price'] is num
                ? (json['final_price'] as num).toDouble()
                : double.tryParse('${json['final_price']}')),
      );
}
