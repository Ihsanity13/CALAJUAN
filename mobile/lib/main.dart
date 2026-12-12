import 'package:flutter/foundation.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import 'screens/admin/admin_shell.dart';
import 'screens/auth/login_screen.dart';
import 'screens/owner/owner_shell.dart';
import 'screens/visitor/visitor_shell.dart';
import 'state/app_state.dart';
import 'state/theme_controller.dart';
import 'theme.dart';
import 'widgets/common.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  _catchEverythingElse();

  // Light or dark is known before the first frame (no flash of the wrong colors)
  final look = ThemeController();
  await look.load();

  runApp(
    MultiProvider(
      providers: [
        ChangeNotifierProvider(create: (_) => AppState()..start()),
        ChangeNotifierProvider.value(value: look),
      ],
      child: const CalajuanApp(),
    ),
  );
}

// THE LAST SAFETY NET, for errors no screen handled. A part of a screen that can't be drawn
// shows a short note instead of a grey box; an action that failed says so at the bottom.
final _messenger = GlobalKey<ScaffoldMessengerState>();

void _catchEverythingElse() {
  if (kReleaseMode) ErrorWidget.builder = (_) => const BrokenPart();

  PlatformDispatcher.instance.onError = (error, stack) {
    debugPrint('Unhandled error: $error\n$stack');
    _messenger.currentState
      ?..hideCurrentSnackBar()
      ..showSnackBar(const SnackBar(content: Text('Something went wrong. Try that again.')));
    return true; // handled: the app stays open
  };
}

class CalajuanApp extends StatelessWidget {
  const CalajuanApp({super.key});

  @override
  Widget build(BuildContext context) {
    context.watch<ThemeController>(); // a new theme when light/dark changes
    return MaterialApp(
      title: 'Calajuan',
      debugShowCheckedModeBanner: false,
      scaffoldMessengerKey: _messenger,
      theme: buildTheme(),
      // Switch at once: the colors outside the theme change at once too
      themeAnimationDuration: Duration.zero,
      home: const RootGate(),
    );
  }
}

// WHICH APP TO SHOW: the login screen, or the visitor / business owner / admin tabs.
// Logging in or out swaps this whole screen (the user's role decides).
class RootGate extends StatelessWidget {
  const RootGate({super.key});

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();

    if (state.starting) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }

    if (state.startError case final error? when state.user == null) {
      return Scaffold(
        body: SafeArea(
          child: Center(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                ErrorView(message: error.message, onRetry: state.start, scrollable: false),
                TextButton(onPressed: state.logout, child: const Text('Log out')),
              ],
            ),
          ),
        ),
      );
    }

    final user = state.user;
    // A key per user: logging in as someone else starts the tabs fresh
    return switch (user) {
      null => const LoginScreen(),
      _ when user.isAdmin => AdminShell(key: ValueKey('admin-${user.id}')),
      _ when user.isOwner => OwnerShell(key: ValueKey('owner-${user.id}')),
      _ => VisitorShell(key: ValueKey('visitor-${user.id}')),
    };
  }
}
