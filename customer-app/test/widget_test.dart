import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:aquawash/app.dart';

void main() {
  testWidgets('App boots and shows the splash branding', (tester) async {
    await tester.pumpWidget(const ProviderScope(child: AquaWashApp()));
    await tester.pump();

    expect(find.text('Aqua Wash'), findsWidgets);
  });
}
