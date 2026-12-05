import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:material_ui/material_ui.dart';

import '../theme.dart';

// LIGHT OR DARK. Follows the phone's setting until the user flips the pineapple
// switch; then their choice is kept on this phone (like the website keeps it per browser).
class ThemeController extends ChangeNotifier with WidgetsBindingObserver {
  ThemeController({FlutterSecureStorage? storage}) : _storage = storage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _storage;
  static const _key = 'calajuan_theme';

  String? _choice; // 'light', 'dark', or null = follow the phone

  bool get dark => Palette.dark;

  // Before the first frame, so the app never opens in the wrong colors
  Future<void> load() async {
    try {
      _choice = await _storage.read(key: _key);
    } catch (_) {
      _choice = null;
    }
    WidgetsBinding.instance.addObserver(this);
    _apply(force: true);
  }

  Future<void> setDark(bool value) async {
    _choice = value ? 'dark' : 'light';
    _apply();
    try {
      await _storage.write(key: _key, value: _choice);
    } catch (_) {
      // Not saved: it still applies until the app closes
    }
  }

  @override
  void didChangePlatformBrightness() {
    if (_choice == null) _apply();
  }

  void _apply({bool force = false}) {
    final device = WidgetsBinding.instance.platformDispatcher.platformBrightness == Brightness.dark;
    final next = _choice == null ? device : _choice == 'dark';
    if (next == Palette.dark && !force) return;
    Palette.dark = next;

    SystemChrome.setSystemUIOverlayStyle(
      SystemUiOverlayStyle(
        statusBarColor: Colors.transparent,
        statusBarIconBrightness: next ? Brightness.light : Brightness.dark,
        statusBarBrightness: next ? Brightness.dark : Brightness.light, // iOS
      ),
    );

    notifyListeners(); // the app rebuilds its theme
    _rebuildEverything();
  }

  // The colors are read while building, so every screen (also the ones under the
  // current one) builds again with the new ones.
  static void _rebuildEverything() {
    final root = WidgetsBinding.instance.rootElement;
    if (root == null) return;
    void mark(Element element) {
      element.markNeedsBuild();
      element.visitChildren(mark);
    }

    root.visitChildren(mark);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }
}
