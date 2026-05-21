/// Response from POST /customer/payments/create_intent.php.
class PaymentIntentResponse {
  PaymentIntentResponse({
    required this.clientSecret,
    required this.paymentIntentId,
    required this.publishableKey,
    required this.amount,
    required this.amountMinor,
    required this.currency,
    required this.merchantCountry,
    required this.merchantName,
    required this.bookingId,
    required this.packageName,
    required this.slotDate,
    required this.startTime,
    required this.endTime,
  });

  factory PaymentIntentResponse.fromJson(Map<String, dynamic> json) {
    final booking = (json['booking'] as Map?)?.cast<String, dynamic>() ?? const {};
    return PaymentIntentResponse(
      clientSecret: json['client_secret'] as String,
      paymentIntentId: json['payment_intent_id'] as String,
      publishableKey: json['publishable_key'] as String,
      amount: (json['amount'] as num).toDouble(),
      amountMinor: (json['amount_minor'] as num).toInt(),
      currency: (json['currency'] as String?) ?? 'PKR',
      merchantCountry: (json['merchant_country'] as String?) ?? 'PK',
      merchantName: (json['merchant_name'] as String?) ?? 'Aqua Wash',
      bookingId: booking['id']?.toString() ?? '',
      packageName: booking['package_name']?.toString(),
      slotDate: booking['slot_date']?.toString(),
      startTime: booking['start_time']?.toString(),
      endTime: booking['end_time']?.toString(),
    );
  }

  final String clientSecret;
  final String paymentIntentId;
  final String publishableKey;
  final double amount;
  final int amountMinor;
  final String currency;
  final String merchantCountry;
  final String merchantName;

  final String bookingId;
  final String? packageName;
  final String? slotDate;
  final String? startTime;
  final String? endTime;

  /// Amount Stripe will charge, formatted to match [currency] from the server.
  /// Use this on checkout instead of hard-coded "Rs." when the account charges USD.
  String get chargedDisplayLabel {
    final c = currency.toUpperCase();
    if (c == 'USD') {
      return '\$${(amountMinor / 100).toStringAsFixed(2)}';
    }
    if (c == 'PKR') {
      return 'Rs. ${(amountMinor / 100).toStringAsFixed(0)}';
    }
    return '$c ${(amountMinor / 100).toStringAsFixed(2)}';
  }
}

/// Response from POST /customer/payments/confirm.php.
class ConfirmPaymentResponse {
  ConfirmPaymentResponse({
    required this.bookingStatus,
    required this.invoiceId,
    required this.invoiceNo,
    required this.grandTotal,
  });

  factory ConfirmPaymentResponse.fromJson(Map<String, dynamic> json) {
    final booking = (json['booking'] as Map?)?.cast<String, dynamic>() ?? const {};
    final invoice = (json['invoice'] as Map?)?.cast<String, dynamic>() ?? const {};
    return ConfirmPaymentResponse(
      bookingStatus: booking['booking_status']?.toString() ?? 'paid',
      invoiceId: invoice['id']?.toString(),
      invoiceNo: invoice['invoice_no']?.toString(),
      grandTotal: invoice['grand_total'] is num
          ? (invoice['grand_total'] as num).toDouble()
          : null,
    );
  }

  final String bookingStatus;
  final String? invoiceId;
  final String? invoiceNo;
  final double? grandTotal;
}
