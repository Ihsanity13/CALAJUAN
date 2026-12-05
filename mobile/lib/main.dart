import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import 'screens/admin/admin_shell.dart';
import 'screens/auth/login_screen.dart';
import 'screens/owner/owner_shell.dart';
import 'screens/visitor/visitor_shell.dart';
import 'state/app_state.dart';
import 'state/theme_controller.dart';
import 'theme.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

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

class CalajuanApp extends StatelessWidget {
  const CalajuanApp({super.key});

  @override
  Widget build(BuildContext context) {
    context.watch<ThemeController>(); // a new theme when light/dark changes
    return MaterialApp(
      title: 'Calajuan',
      debugShowCheckedModeBanner: false,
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
