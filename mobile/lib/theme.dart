import 'package:material_ui/material_ui.dart';

// THE CALAJUAN LOOK, the same tokens as the website (public/css/app.css):
// pineapple crown greens, fruit golds, and a warm off-white page.
// Contrast notes from the website apply here too: leaf-500 and leaf-300 are never
// used for text on white, and the active chip uses leaf-300 with dark ink.
class Palette {
  static const leaf900 = Color(0xFF2C4A2A); // header, dark backgrounds
  static const leaf700 = Color(0xFF3F633B); // primary buttons, headings, links
  static const leaf500 = Color(0xFF6C8C40); // borders, icons (not text)
  static const leaf300 = Color(0xFF97B530); // accents, active chips (with ink text)
  static const leaf050 = Color(0xFFEEF2DF); // pale tint: success, step icons

  static const fruit100 = Color(0xFFF1E09A);
  static const fruit300 = Color(0xFFE9CB68);
  static const fruit500 = Color(0xFFEA9E30); // the logo
  static const fruit700 = Color(0xFFE8841A); // deep orange accents

  static const skin = Color(0xFFAC671E); // star icons
  static const skinText = Color(0xFF7A4510); // warning text on white

  static const page = Color(0xFFFBF8EF);
  static const surface = Color(0xFFFFFFFF);
  static const surfaceAlt = Color(0xFFF7F3E6);
  static const ink = Color(0xFF1F2A1C);
  static const muted = Color(0xFF56664A);
  static const line = Color(0xFFE6DFC8);
  static const lineStrong = Color(0xFFC9C0A3);

  static const danger = Color(0xFFB3261E);
  static const danger050 = Color(0xFFFBEAEA);

  // Experience pills: [background, text], all 6:1 or better
  static const interest = <String, (Color, Color)>{
    'green': (Color(0xFFE3F0D6), Color(0xFF2F5A1F)),
    'orange': (Color(0xFFFDE4CC), Color(0xFF8A3C06)),
    'red': (Color(0xFFFBDCD8), Color(0xFF8F1D17)),
    'blue': (Color(0xFFDCEBF7), Color(0xFF1D4E7A)),
    'teal': (Color(0xFFD5EFEC), Color(0xFF155E57)),
    'brown': (Color(0xFFF0E2CF), Color(0xFF6B3D12)),
    'purple': (Color(0xFFEBE1F5), Color(0xFF5B2D82)),
    'pink': (Color(0xFFFADBE7), Color(0xFF8A1F4C)),
    'gold': (Color(0xFFF8ECC0), Color(0xFF6E5200)),
    'gray': (Color(0xFFEBE8E0), Color(0xFF3F4538)),
  };
}

// Spacing scale (4 / 8 / 12 / 16 / 24 / 32)
class Space {
  static const s1 = 4.0;
  static const s2 = 8.0;
  static const s3 = 12.0;
  static const s4 = 16.0;
  static const s5 = 24.0;
  static const s6 = 32.0;
}

const displayFont = 'YoungSerif';
const bodyFont = 'Figtree';

ThemeData buildTheme() {
  final scheme = ColorScheme.fromSeed(
    seedColor: Palette.leaf700,
    primary: Palette.leaf700,
    onPrimary: Colors.white,
    secondary: Palette.fruit500,
    surface: Palette.surface,
    onSurface: Palette.ink,
    error: Palette.danger,
  );

  const display = TextStyle(fontFamily: displayFont, color: Palette.leaf900, fontWeight: FontWeight.w400);

  final text =
      const TextTheme(
            displaySmall: TextStyle(fontSize: 32, height: 1.15),
            headlineMedium: TextStyle(fontSize: 26, height: 1.2),
            headlineSmall: TextStyle(fontSize: 22, height: 1.25),
            titleLarge: TextStyle(fontSize: 19, height: 1.3),
            titleMedium: TextStyle(fontSize: 16, fontWeight: FontWeight.w600, height: 1.35),
            titleSmall: TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
            bodyLarge: TextStyle(fontSize: 16, height: 1.5),
            bodyMedium: TextStyle(fontSize: 15, height: 1.5),
            bodySmall: TextStyle(fontSize: 13, height: 1.45, color: Palette.muted),
            labelLarge: TextStyle(fontSize: 15, fontWeight: FontWeight.w600),
            labelMedium: TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
            labelSmall: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, letterSpacing: 0.4),
          )
          .apply(fontFamily: bodyFont, bodyColor: Palette.ink, displayColor: Palette.ink)
          .copyWith(
            // Headings use the serif, like the website's h1/h2
            displaySmall: display.copyWith(fontSize: 32, height: 1.15),
            headlineMedium: display.copyWith(fontSize: 26, height: 1.2),
            headlineSmall: display.copyWith(fontSize: 22, height: 1.25),
            titleLarge: display.copyWith(fontSize: 19, height: 1.3),
          );

  final pill = RoundedRectangleBorder(borderRadius: BorderRadius.circular(999));
  const buttonPadding = EdgeInsets.symmetric(horizontal: Space.s5, vertical: 0);

  return ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    scaffoldBackgroundColor: Palette.page,
    fontFamily: bodyFont,
    textTheme: text,
    appBarTheme: AppBarTheme(
      backgroundColor: Palette.page,
      foregroundColor: Palette.ink,
      surfaceTintColor: Colors.transparent,
      elevation: 0,
      scrolledUnderElevation: 0.5,
      centerTitle: false,
      titleTextStyle: text.titleLarge,
    ),
    cardTheme: CardThemeData(
      color: Palette.surface,
      elevation: 0,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: const BorderSide(color: Palette.line),
      ),
    ),
    dividerTheme: const DividerThemeData(color: Palette.line, space: 1, thickness: 1),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: Palette.leaf700,
        foregroundColor: Colors.white,
        disabledBackgroundColor: Palette.leaf700.withValues(alpha: 0.45),
        disabledForegroundColor: Colors.white,
        minimumSize: const Size(64, 48),
        padding: buttonPadding,
        shape: pill,
        textStyle: text.labelLarge,
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: Palette.leaf700,
        side: const BorderSide(color: Palette.leaf500, width: 1.5),
        minimumSize: const Size(64, 48),
        padding: buttonPadding,
        shape: pill,
        textStyle: text.labelLarge,
      ),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(
        foregroundColor: Palette.leaf700,
        minimumSize: const Size(48, 44),
        shape: pill,
        textStyle: text.labelLarge,
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: Palette.surface,
      contentPadding: const EdgeInsets.symmetric(horizontal: Space.s4, vertical: 14),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(10),
        borderSide: const BorderSide(color: Palette.lineStrong),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(10),
        borderSide: const BorderSide(color: Palette.lineStrong),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(10),
        borderSide: const BorderSide(color: Palette.leaf700, width: 2),
      ),
      errorBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(10),
        borderSide: const BorderSide(color: Palette.danger),
      ),
      labelStyle: const TextStyle(color: Palette.muted),
      floatingLabelStyle: const TextStyle(color: Palette.leaf700, fontWeight: FontWeight.w600),
      helperStyle: const TextStyle(color: Palette.muted),
      errorMaxLines: 3,
      helperMaxLines: 3,
    ),
    chipTheme: ChipThemeData(
      backgroundColor: Palette.surface,
      selectedColor: Palette.leaf300,
      checkmarkColor: Palette.ink,
      side: const BorderSide(color: Palette.line, width: 1.5),
      shape: pill,
      labelStyle: const TextStyle(fontFamily: bodyFont, fontWeight: FontWeight.w600, fontSize: 14, color: Palette.ink),
      padding: const EdgeInsets.symmetric(horizontal: Space.s2, vertical: Space.s2),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: Palette.surface,
      indicatorColor: Palette.leaf050,
      surfaceTintColor: Colors.transparent,
      elevation: 0,
      height: 68,
      labelTextStyle: WidgetStateProperty.resolveWith(
        (states) => TextStyle(
          fontFamily: bodyFont,
          fontSize: 12,
          fontWeight: states.contains(WidgetState.selected) ? FontWeight.w700 : FontWeight.w500,
          color: states.contains(WidgetState.selected) ? Palette.leaf900 : Palette.muted,
        ),
      ),
      iconTheme: WidgetStateProperty.resolveWith(
        (states) => IconThemeData(color: states.contains(WidgetState.selected) ? Palette.leaf700 : Palette.muted),
      ),
    ),
    snackBarTheme: SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      backgroundColor: Palette.leaf900,
      contentTextStyle: const TextStyle(fontFamily: bodyFont, color: Colors.white, fontSize: 15),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
    ),
    bottomSheetTheme: const BottomSheetThemeData(backgroundColor: Palette.page, surfaceTintColor: Colors.transparent, showDragHandle: true),
    dialogTheme: DialogThemeData(
      backgroundColor: Palette.surface,
      surfaceTintColor: Colors.transparent,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
    ),
    progressIndicatorTheme: const ProgressIndicatorThemeData(color: Palette.leaf700),
    floatingActionButtonTheme: const FloatingActionButtonThemeData(
      backgroundColor: Palette.leaf700,
      foregroundColor: Colors.white,
      extendedTextStyle: TextStyle(fontFamily: bodyFont, fontWeight: FontWeight.w600, fontSize: 15),
    ),
    timePickerTheme: TimePickerThemeData(
      backgroundColor: Palette.surface,
      dialBackgroundColor: Palette.surfaceAlt,
      dialHandColor: Palette.leaf700,
      hourMinuteColor: WidgetStateColor.resolveWith((s) => s.contains(WidgetState.selected) ? Palette.leaf050 : Palette.surfaceAlt),
      hourMinuteTextColor: WidgetStateColor.resolveWith((s) => s.contains(WidgetState.selected) ? Palette.leaf900 : Palette.ink),
      dayPeriodColor: WidgetStateColor.resolveWith((s) => s.contains(WidgetState.selected) ? Palette.fruit100 : Palette.surface),
      dayPeriodTextColor: WidgetStateColor.resolveWith((s) => s.contains(WidgetState.selected) ? Palette.ink : Palette.muted),
      dayPeriodBorderSide: const BorderSide(color: Palette.line),
      helpTextStyle: const TextStyle(
        fontFamily: bodyFont,
        fontWeight: FontWeight.w700,
        fontSize: 12,
        letterSpacing: 0.8,
        color: Palette.muted,
      ),
    ),
    segmentedButtonTheme: SegmentedButtonThemeData(
      style: ButtonStyle(
        backgroundColor: WidgetStateProperty.resolveWith(
          // The website's active chip: leaf-300 with dark ink
          (s) => s.contains(WidgetState.selected) ? Palette.leaf300 : Palette.surface,
        ),
        foregroundColor: WidgetStateProperty.resolveWith((s) => s.contains(WidgetState.selected) ? Palette.ink : Palette.muted),
        side: WidgetStateProperty.resolveWith(
          (s) => BorderSide(color: s.contains(WidgetState.selected) ? Palette.leaf500 : Palette.line, width: 1.5),
        ),
        textStyle: const WidgetStatePropertyAll(TextStyle(fontFamily: bodyFont, fontWeight: FontWeight.w600)),
        minimumSize: const WidgetStatePropertyAll(Size(48, 44)),
      ),
    ),
  );
}
