import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/api_exception.dart';

/// Server response from /customer/invoices/download_url.php.
class InvoiceDownloadLink {
  const InvoiceDownloadLink({
    required this.url,
    required this.expiresAt,
    required this.invoiceNo,
  });

  final String url;
  final DateTime? expiresAt;
  final String invoiceNo;

  factory InvoiceDownloadLink.fromJson(Map<String, dynamic> json) =>
      InvoiceDownloadLink(
        url: json['url'].toString(),
        expiresAt: json['expires_at'] is String
            ? DateTime.tryParse(json['expires_at'] as String)
            : null,
        invoiceNo: (json['invoice_no'] ?? '').toString(),
      );
}

class InvoiceRepository {
  InvoiceRepository(this._api);

  final ApiClient _api;

  /// Ask the server for a short-lived signed download URL we can hand to
  /// the system browser (it doesn't have our bearer token).
  Future<InvoiceDownloadLink> getDownloadLink(String invoiceId) async {
    try {
      final res = await _api.post<Map<String, dynamic>>(
        '/customer/invoices/download_url.php',
        data: {'invoice_id': invoiceId},
      );
      return InvoiceDownloadLink.fromJson(res.data!);
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  /// Convenience: fetch the signed URL and immediately open it in the
  /// system browser. The browser will download the PDF (or display it
  /// inline depending on the user's settings).
  Future<void> openInvoice(String invoiceId) async {
    final link = await getDownloadLink(invoiceId);
    final uri = Uri.parse(link.url);
    final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (!ok) {
      throw ApiException('Could not open the invoice in your browser.');
    }
  }
}

final invoiceRepositoryProvider = Provider<InvoiceRepository>((ref) {
  return InvoiceRepository(ref.watch(apiClientProvider));
});
