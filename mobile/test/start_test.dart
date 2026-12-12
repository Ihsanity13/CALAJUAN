import 'dart:io';

import 'package:calajuan/api/api_client.dart';
import 'package:calajuan/main.dart';
import 'package:calajuan/screens/auth/login_screen.dart';
import 'package:calajuan/state/app_state.dart';
import 'package:calajuan/state/theme_controller.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:provider/provider.dart';

// Opening the app while logged in.
void main() {
  setUp(() => FlutterSecureStorage.setMockInitialValues({'calajuan_token': 'abc'}));

  Future<AppState> open(WidgetTester tester, Future<http.Response> Function(http.Request) server) async {
    final state = AppState(api: ApiClient(client: MockClient(server), baseUrl: 'https://example.test'));
    await tester.pumpWidget(
      MultiProvider(
        providers: [
          ChangeNotifierProvider.value(value: state),
          ChangeNotifierProvider(create: (_) => ThemeController()),
        ],
        child: const CalajuanApp(),
      ),
    );
    state.start();
    for (var i = 0; i < 6; i++) {
      await tester.pump(const Duration(seconds: 1));
    }
    return state;
  }

  testWidgets('offline: keeps the login and offers to try again', (tester) async {
    final state = await open(tester, (_) async => throw const SocketException('offline'));

    expect(find.text('Try again'), findsOneWidget);
    expect(find.byType(LoginScreen), findsNothing);
    expect(state.api.token, 'abc');
  });

  testWidgets('a login the server ended: the log-in screen', (tester) async {
    final state = await open(tester, (_) async => http.Response('{"message": "Unauthenticated."}', 401));

    expect(find.byType(LoginScreen), findsOneWidget);
    expect(state.api.token, isNull);
  });
}
