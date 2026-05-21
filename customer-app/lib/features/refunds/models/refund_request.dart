import 'package:flutter/foundation.dart';

/// A customer-facing refund request snapshot.
///
/// We keep the model intentionally small: the customer needs to know the
/// status, the 50% amount, and any admin note left on a decision.
@immutable
class RefundRequest {
  const RefundRequest({
    required this.id,
    required this.bookingId,
    required this.status,
    required this.refundAmount,
    required this.refundPercent,
    this.reason,
    this.adminNote,
    this.requestedAt,
    this.decidedAt,
    this.finalPrice,
    this.slotDate,
    this.startTime,
    this.endTime,
    this.packageName,
  });

  /// pending | approved | rejected
  final String status;

  final String id;
  final String bookingId;
  final String? reason;
  final String? adminNote;
  final DateTime? requestedAt;
  final DateTime? decidedAt;

  /// 50% of the booking's final price.
  final double refundAmount;
  final int refundPercent;

  final double? finalPrice;
  final String? slotDate;
  final String? startTime;
  final String? endTime;
  final String? packageName;

  bool get isPending  => status == 'pending';
  bool get isApproved => status == 'approved';
  bool get isRejected => status == 'rejected';

  factory RefundRequest.fromJson(Map<String, dynamic> json) {
    DateTime? parse(Object? v) =>
        v is String && v.isNotEmpty ? DateTime.tryParse(v) : null;

    return RefundRequest(
      id:            json['id'].toString(),
      bookingId:     (json['booking_id'] ?? '').toString(),
      status:        (json['status'] ?? 'pending').toString(),
      reason:        json['reason']     as String?,
      adminNote:     json['admin_note'] as String?,
      requestedAt:   parse(json['requested_at']),
      decidedAt:     parse(json['decided_at']),
      refundAmount:  ((json['refund_amount'] as num?) ?? 0).toDouble(),
      refundPercent: ((json['refund_percent'] as num?) ?? 50).toInt(),
      finalPrice:    (json['final_price'] as num?)?.toDouble(),
      slotDate:      json['slot_date'] as String?,
      startTime:     json['start_time'] as String?,
      endTime:       json['end_time'] as String?,
      packageName:   json['package_name'] as String?,
    );
  }
}
