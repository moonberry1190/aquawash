import '../../refunds/models/refund_request.dart';
import 'wash_progress.dart';

export '../../refunds/models/refund_request.dart' show RefundRequest;
export 'wash_progress.dart' show WashProgress, WashStage, WashStageX, washStageOrder;

class BookingPackageRef {
  const BookingPackageRef({required this.id, required this.name});

  final String id;
  final String name;

  factory BookingPackageRef.fromJson(Map<String, dynamic> json) =>
      BookingPackageRef(
        id: json['id'].toString(),
        name: (json['name'] ?? '').toString(),
      );
}

class BookingVehicleRef {
  const BookingVehicleRef({
    required this.id,
    required this.plateNumber,
    this.make,
    this.model,
    this.color,
    this.makeModel,
  });

  final String id;
  final String plateNumber;
  final String? make;
  final String? model;
  final String? color;
  final String? makeModel;

  factory BookingVehicleRef.fromJson(Map<String, dynamic> json) =>
      BookingVehicleRef(
        id: json['id'].toString(),
        plateNumber: (json['plate_number'] ?? '').toString(),
        make: json['make'] as String?,
        model: json['model'] as String?,
        color: json['color'] as String?,
        makeModel: json['make_model'] as String?,
      );
}

class BookingInvoiceRef {
  const BookingInvoiceRef({
    required this.id,
    required this.invoiceNo,
    required this.paymentStatus,
    required this.hasPdf,
  });

  final String id;
  final String invoiceNo;
  final String paymentStatus;
  final bool hasPdf;

  factory BookingInvoiceRef.fromJson(Map<String, dynamic> json) =>
      BookingInvoiceRef(
        id: json['id'].toString(),
        invoiceNo: (json['invoice_no'] ?? '').toString(),
        paymentStatus: (json['payment_status'] ?? 'unpaid').toString(),
        hasPdf: json['has_pdf'] == true,
      );
}

class Booking {
  const Booking({
    required this.id,
    required this.bookingStatus,
    required this.slotDate,
    required this.startTime,
    required this.endTime,
    this.finalPrice,
    this.paymentStatus,
    this.package,
    this.vehicle,
    this.invoice,
    this.washProgress,
    this.refundRequest,
    this.canRequestRefund = false,
    this.refundAmount,
  });

  final String id;

  /// pending | paid | unpaid | cancelled | refunded
  final String bookingStatus;

  /// YYYY-MM-DD
  final String slotDate;
  final String startTime;
  final String endTime;
  final double? finalPrice;
  final String? paymentStatus;
  final BookingPackageRef? package;
  final BookingVehicleRef? vehicle;
  final BookingInvoiceRef? invoice;

  /// Server-side snapshot of the auto wash stage, only present for paid
  /// bookings. The client may also recompute it on the fly via
  /// [WashProgress.compute] using [slotStart] / [slotEnd].
  final WashProgress? washProgress;

  /// Most recent refund request for this booking, or null when the
  /// customer has never requested one.
  final RefundRequest? refundRequest;

  /// Server-decided flag: the customer is allowed to submit (or re-submit
  /// after a rejection) a refund request right now.
  final bool canRequestRefund;

  /// 50% of [finalPrice], pre-computed by the server so the client and
  /// admin always agree on the same number.
  final double? refundAmount;

  bool get hasPendingRefund =>
      refundRequest != null && refundRequest!.isPending;
  bool get isRefunded => bookingStatus == 'refunded';

  DateTime? get slotDateTime => DateTime.tryParse(slotDate);

  /// Combined slot start [DateTime].
  DateTime? get slotStart => _combine(slotDate, startTime);

  /// Combined slot end [DateTime].
  DateTime? get slotEnd => _combine(slotDate, endTime);

  static DateTime? _combine(String ymd, String hhmm) {
    final d = DateTime.tryParse(ymd);
    if (d == null) return null;
    final parts = hhmm.split(':');
    if (parts.length < 2) return null;
    final h = int.tryParse(parts[0]);
    final m = int.tryParse(parts[1]);
    if (h == null || m == null) return null;
    return DateTime(d.year, d.month, d.day, h, m);
  }

  /// True iff the booking can be cancelled from the client. Server is the
  /// final arbiter; this just hides the button when we know it will fail.
  /// Paid bookings must use the refund flow instead.
  bool get canCancel {
    if (bookingStatus == 'cancelled' ||
        bookingStatus == 'paid' ||
        bookingStatus == 'refunded') {
      return false;
    }
    final d = slotDateTime;
    if (d == null) return false;
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    final slot = DateTime(d.year, d.month, d.day);
    return slot.isAfter(today);
  }

  /// True iff this booking has a downloadable invoice (i.e. it was paid).
  bool get hasInvoice =>
      invoice != null && invoice!.paymentStatus != 'unpaid';

  /// True iff the booking is awaiting payment (the customer can hit "Pay
  /// now" on the history row).
  bool get isPayable =>
      bookingStatus == 'pending' || bookingStatus == 'unpaid';

  factory Booking.fromJson(Map<String, dynamic> json) {
    final ymd  = (json['slot_date']  ?? '').toString();
    final st   = (json['start_time'] ?? '').toString();
    final et   = (json['end_time']   ?? '').toString();
    final ss   = _combine(ymd, st);
    final se   = _combine(ymd, et);
    return Booking(
      id: json['id'].toString(),
      bookingStatus: (json['booking_status'] ?? 'pending').toString(),
      slotDate: ymd,
      startTime: st,
      endTime: et,
      finalPrice: _asDouble(json['final_price']),
      paymentStatus: json['payment_status'] as String?,
      package: json['package'] is Map<String, dynamic>
          ? BookingPackageRef.fromJson(
              json['package'] as Map<String, dynamic>)
          : null,
      vehicle: json['vehicle'] is Map<String, dynamic>
          ? BookingVehicleRef.fromJson(
              json['vehicle'] as Map<String, dynamic>)
          : null,
      invoice: json['invoice'] is Map<String, dynamic>
          ? BookingInvoiceRef.fromJson(
              json['invoice'] as Map<String, dynamic>)
          : null,
      washProgress: WashProgress.fromJson(
        json['wash_progress'] is Map<String, dynamic>
            ? json['wash_progress'] as Map<String, dynamic>
            : null,
        slotStart: ss,
        slotEnd: se,
      ),
      refundRequest: json['refund_request'] is Map<String, dynamic>
          ? RefundRequest.fromJson(
              json['refund_request'] as Map<String, dynamic>)
          : null,
      canRequestRefund: json['can_request_refund'] == true,
      refundAmount: _asDouble(json['refund_amount']),
    );
  }

  static double? _asDouble(Object? v) {
    if (v == null) return null;
    if (v is num) return v.toDouble();
    return double.tryParse(v.toString());
  }
}

enum BookingScope { upcoming, past, all }

extension BookingScopeX on BookingScope {
  String get wire => switch (this) {
        BookingScope.upcoming => 'upcoming',
        BookingScope.past => 'past',
        BookingScope.all => 'all',
      };

  String get label => switch (this) {
        BookingScope.upcoming => 'Upcoming',
        BookingScope.past => 'Past',
        BookingScope.all => 'All',
      };
}
