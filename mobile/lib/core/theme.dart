import 'package:flutter/material.dart';

/// Domlur.com brand, taken straight from the logo:
/// amber accent on charcoal, white ground.
class Brand {
  const Brand._();

  static const amber = Color(0xFFF5A623);
  static const amberDark = Color(0xFFE0940F);
  static const amberSoft = Color(0xFFFFF4E0);

  static const charcoal = Color(0xFF2B303A);
  static const charcoalSoft = Color(0xFF454B57);

  static const ink = Color(0xFF1A1D23);
  static const muted = Color(0xFF6B7280);
  static const hairline = Color(0xFFE6E8EC);
  static const canvas = Color(0xFFF7F8FA);
  static const surface = Colors.white;

  static const success = Color(0xFF17936B);
  static const danger = Color(0xFFD64545);

  /// Chip colour per listing type, so the feed is scannable at a glance.
  static Color typeColor(String type) => switch (type) {
        'flat' => const Color(0xFF2F6FED),
        'flatmate' => amberDark,
        'room' => const Color(0xFF7B5AD6),
        'pg' => const Color(0xFF1F9D76),
        _ => charcoalSoft,
      };
}

ThemeData buildTheme() {
  final scheme = ColorScheme.fromSeed(
    seedColor: Brand.amber,
    primary: Brand.amber,
    onPrimary: Brand.charcoal,
    secondary: Brand.charcoal,
    onSecondary: Colors.white,
    surface: Brand.surface,
    onSurface: Brand.ink,
    error: Brand.danger,
  );

  return ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    scaffoldBackgroundColor: Brand.canvas,
    fontFamily: 'Roboto',

    appBarTheme: const AppBarTheme(
      backgroundColor: Brand.surface,
      foregroundColor: Brand.ink,
      elevation: 0,
      scrolledUnderElevation: 0.5,
      centerTitle: false,
      titleTextStyle: TextStyle(
        color: Brand.ink,
        fontSize: 18,
        fontWeight: FontWeight.w700,
      ),
    ),

    cardTheme: CardThemeData(
      color: Brand.surface,
      elevation: 0,
      margin: EdgeInsets.zero,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: const BorderSide(color: Brand.hairline),
      ),
    ),

    elevatedButtonTheme: ElevatedButtonThemeData(
      style: ElevatedButton.styleFrom(
        backgroundColor: Brand.amber,
        foregroundColor: Brand.charcoal,
        elevation: 0,
        minimumSize: const Size(0, 48),
        textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    ),

    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: Brand.charcoal,
        minimumSize: const Size(0, 48),
        side: const BorderSide(color: Brand.hairline),
        textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    ),

    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(foregroundColor: Brand.charcoal),
    ),

    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: Brand.surface,
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: Brand.hairline),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: Brand.hairline),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: Brand.amber, width: 1.6),
      ),
      hintStyle: const TextStyle(color: Brand.muted, fontSize: 15),
    ),

    chipTheme: ChipThemeData(
      backgroundColor: Brand.canvas,
      side: const BorderSide(color: Brand.hairline),
      labelStyle: const TextStyle(
        fontSize: 12,
        fontWeight: FontWeight.w600,
        color: Brand.charcoalSoft,
      ),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
    ),

    bottomNavigationBarTheme: const BottomNavigationBarThemeData(
      backgroundColor: Brand.surface,
      selectedItemColor: Brand.charcoal,
      unselectedItemColor: Brand.muted,
      type: BottomNavigationBarType.fixed,
      selectedLabelStyle: TextStyle(fontSize: 11, fontWeight: FontWeight.w700),
      unselectedLabelStyle: TextStyle(fontSize: 11),
      elevation: 8,
    ),

    dividerTheme: const DividerThemeData(color: Brand.hairline, thickness: 1, space: 1),

    snackBarTheme: SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      backgroundColor: Brand.charcoal,
      contentTextStyle: const TextStyle(color: Colors.white, fontSize: 14),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
    ),

    textTheme: const TextTheme(
      headlineSmall: TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: Brand.ink),
      titleLarge: TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: Brand.ink),
      titleMedium: TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: Brand.ink),
      bodyMedium: TextStyle(fontSize: 14, color: Brand.ink, height: 1.45),
      bodySmall: TextStyle(fontSize: 12.5, color: Brand.muted),
      labelSmall: TextStyle(fontSize: 11.5, color: Brand.muted, fontWeight: FontWeight.w600),
    ),
  );
}
