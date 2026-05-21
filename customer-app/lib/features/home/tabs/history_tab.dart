import 'package:flutter/material.dart';

import '../../bookings/widgets/bookings_history_view.dart';

class HistoryTab extends StatelessWidget {
  const HistoryTab({super.key});

  @override
  Widget build(BuildContext context) =>
      const BookingsHistoryView(showHeader: true);
}
