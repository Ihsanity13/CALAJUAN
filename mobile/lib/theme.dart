import 'package:material_ui/material_ui.dart';

// THE CALAJUAN LOOK, the same tokens as the website (public/css/app.css):
// pineapple crown greens, fruit golds, and a warm off-white page.
// Contrast notes from the website apply here too: leaf-500 and leaf-300 are never
// used for text on white, and the active chip uses leaf-300 with dark ink.
//
// DARK MODE: every color has a day and a night value, like the website's
// [data-theme="dark"] tokens. [dark] is switched by ThemeController, which then
// rebuilds every screen, so these are getters (read fresh on each build), not consts.
// Greens used as TEXT turn light at night; the fills that carry white text
// ([primary], [strongFill]) stay dark.
class Palette {
  static bool dark = false;
  static Color _c(int day, int night) => Color(dark ? night : day);

  static Color get leaf900 => _c(0xFF2C4A2A, 0xFFD4E4B6); // headings, strong green text
  static Color get leaf700 => _c(0xFF3F633B, 0xFFA9CC7A); // links, icons, outlines
  static Color get leaf500 => _c(0xFF6C8C40, 0xFF7D9C4C); // borders, icons (not text)
  static Color get leaf300 => _c(0xFF97B530, 0xFFA3C23A); // active chips (with onBright text)
  static Color get leaf050 => _c(0xFFEEF2DF, 0xFF232F1E); // pale tint: success, step icons

  static Color get fruit100 => _c(0xFFF1E09A, 0xFF3A3115);
  static Color get fruit300 => _c(0xFFE9CB68, 0xFFE9CB68);
  static Color get fruit500 => _c(0xFFEA9E30, 0xFFEA9E30); // the logo
  static Color get fruit700 => _c(0xFFE8841A, 0xFFE8841A); // deep orange accents

  static Color get skin => _c(0xFFAC671E, 0xFFE0A55A); // star icons
  static Color get skinText => _c(0xFF7A4510, 0xFFF0CF8A); // warning text

  static Color get page => _c(0xFFFBF8EF, 0xFF121710);
  static Color get surface => _c(0xFFFFFFFF, 0xFF1A2117);
  static Color get surfaceAlt => _c(0xFFF7F3E6, 0xFF20291C);
  static Color get ink => _c(0xFF1F2A1C, 0xFFE7ECDD);
  static Color get muted => _c(0xFF56664A, 0xFFA9B59B);
  static Color get line => _c(0xFFE6DFC8, 0xFF2E3A29);
  static Color get lineStrong => _c(0xFFC9C0A3, 0xFF4B5A42);

  static Color get danger => _c(0xFFB3261E, 0xFFF08A80);
  static Color get danger050 => _c(0xFFFBEAEA, 0xFF3A1D1A);
  static Color get warn050 => _c(0xFFFBF0DC, 0xFF362D14); // pending, warnings
  static Color get rainText => _c(0xFF1D4E7A, 0xFF9CC8EF);

  // Fills with white text on them: dark green in both modes
  static Color get primary => _c(0xFF3F633B, 0xFF4B7A43); // buttons (white text 5:1+)
  static Color get strongFill => _c(0xFF2C4A2A, 0xFF2A4527); // the "waiting" tile, snackbars
  static Color get dangerFill => _c(0xFFB3261E, 0xFFB3261E);
  // Dark text on bright fills (leaf-300 chips, gold, white labels over photos), both modes
  static const onBright = Color(0xFF1F2A1C);

  // Experience pills: [background, text], all 6:1 or better in both modes
  static Map<String, (Color, Color)> get interest => dark ? _interestNight : _interestDay;

  static const _interestDay = <String, (Color, Color)>{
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

  static const _interestNight = <String, (Color, Color)>{
    'green': (Color(0xFF24361C), Color(0xFFB8DC98)),
    'orange': (Color(0xFF3D2714), Color(0xFFF7B27A)),
    'red': (Color(0xFF3D1D1B), Color(0xFFF5A39B)),
    'blue': (Color(0xFF172B3D), Color(0xFF9CC8EF)),
    'teal': (Color(0xFF133230), Color(0xFF8FD8CF)),
    'brown': (Color(0xFF33261A), Color(0xFFE0B98C)),
    'purple': (Color(0xFF2C2238), Color(0xFFCDB2EC)),
    'pink': (Color(0xFF3A1D2A), Color(0xFFF2A7C6)),
    'gold': (Color(0xFF352D12), Color(0xFFE8CF74)),
    'gray': (Color(0xFF2A2B26), Color(0xFFCFD2C6)),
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
    seedColor: Palette.primary,
    brightness: Palette.dark ? Brightness.dark : Brightness.light,
    primary: Palette.dark ? Palette.leaf700 : Palette.primary,
    onPrimary: Palette.dark ? Palette.onBright : Colors.white,
    secondary: Palette.fruit500,
    surface: Palette.surface,
    onSurface: Palette.ink,
    error: Palette.danger,
  );

  final display = TextStyle(fontFamily: displayFont, color: Palette.leaf900, fontWeight: FontWeight.w400);

  final text =
      TextTheme(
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
    brightness: Palette.dark ? Brightness.dark : Brightness.light,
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
        side: BorderSide(color: Palette.line),
      ),
    ),
    dividerTheme: DividerThemeData(color: Palette.line, space: 1, thickness: 1),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: Palette.primary,
        foregroundColor: Colors.white,
        disabledBackgroundColor: Palette.primary.withValues(alpha: 0.45),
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
        side: BorderSide(color: Palette.leaf500, width: 1.5),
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
        borderSide: BorderSide(color: Palette.lineStrong),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(10),
        borderSide: BorderSide(color: Palette.lineStrong),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(10),
        borderSide: BorderSide(color: Palette.leaf700, width: 2),
      ),
      errorBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(10),
        borderSide: BorderSide(color: Palette.danger),
      ),
      labelStyle: TextStyle(color: Palette.muted),
      floatingLabelStyle: TextStyle(color: Palette.leaf700, fontWeight: FontWeight.w600),
      helperStyle: TextStyle(color: Palette.muted),
      errorMaxLines: 3,
      helperMaxLines: 3,
    ),
    chipTheme: ChipThemeData(
      backgroundColor: Palette.surface,
      selectedColor: Palette.leaf300,
      checkmarkColor: Palette.onBright,
      side: BorderSide(color: Palette.line, width: 1.5),
      shape: pill,
      // Dark ink on the bright selected chip, in both modes. (Chips resolve the
      // label's color by state, not a whole state-dependent text style.)
      labelStyle: TextStyle(
        fontFamily: bodyFont,
        fontWeight: FontWeight.w600,
        fontSize: 14,
        color: WidgetStateColor.resolveWith((s) => s.contains(WidgetState.selected) ? Palette.onBright : Palette.ink),
      ),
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
      backgroundColor: Palette.strongFill,
      contentTextStyle: const TextStyle(fontFamily: bodyFont, color: Colors.white, fontSize: 15),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
    ),
    bottomSheetTheme: BottomSheetThemeData(backgroundColor: Palette.page, surfaceTintColor: Colors.transparent, showDragHandle: true),
    dialogTheme: DialogThemeData(
      backgroundColor: Palette.surface,
      surfaceTintColor: Colors.transparent,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
    ),
    progressIndicatorTheme: ProgressIndicatorThemeData(color: Palette.leaf700),
    floatingActionButtonTheme: FloatingActionButtonThemeData(
      backgroundColor: Palette.primary,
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
      dayPeriodTextColor: WidgetStateColor.resolveWith((s) => s.contains(WidgetState.selected) ? Palette.skinText : Palette.muted),
      dayPeriodBorderSide: BorderSide(color: Palette.line),
      helpTextStyle: TextStyle(fontFamily: bodyFont, fontWeight: FontWeight.w700, fontSize: 12, letterSpacing: 0.8, color: Palette.muted),
    ),
    segmentedButtonTheme: SegmentedButtonThemeData(
      style: ButtonStyle(
        backgroundColor: WidgetStateProperty.resolveWith(
          // The website's active chip: leaf-300 with dark ink
          (s) => s.contains(WidgetState.selected) ? Palette.leaf300 : Palette.surface,
        ),
        foregroundColor: WidgetStateProperty.resolveWith((s) => s.contains(WidgetState.selected) ? Palette.onBright : Palette.muted),
        side: WidgetStateProperty.resolveWith(
          (s) => BorderSide(color: s.contains(WidgetState.selected) ? Palette.leaf500 : Palette.line, width: 1.5),
        ),
        textStyle: const WidgetStatePropertyAll(TextStyle(fontFamily: bodyFont, fontWeight: FontWeight.w600)),
        minimumSize: const WidgetStatePropertyAll(Size(48, 44)),
      ),
    ),
  );
}
