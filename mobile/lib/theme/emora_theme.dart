import 'package:flutter/material.dart';

class EmoraPalette {
  static const Color primaryGreen = Color(0xFF008751);
  static const Color deepForest = Color(0xFF005A36);
  static const Color crispWhite = Color(0xFFFFFFFF);
  static const Color warmNeutral = Color(0xFFF6F9F7);
  static const Color darkCommand = Color(0xFF0B1510);
  static const Color advisoryGold = Color(0xFFB4821E);
  static const Color criticalCrimson = Color(0xFFDC2626);
}

class EmoraTheme {
  static ThemeData light() {
    final scheme = ColorScheme.fromSeed(
      seedColor: EmoraPalette.primaryGreen,
      primary: EmoraPalette.primaryGreen,
      secondary: EmoraPalette.deepForest,
      surface: EmoraPalette.crispWhite,
      error: EmoraPalette.criticalCrimson,
      brightness: Brightness.light,
    );

    return ThemeData(
      useMaterial3: true,
      colorScheme: scheme,
      scaffoldBackgroundColor: EmoraPalette.warmNeutral,
      appBarTheme: const AppBarTheme(
        backgroundColor: EmoraPalette.primaryGreen,
        foregroundColor: EmoraPalette.crispWhite,
        elevation: 0,
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: EmoraPalette.primaryGreen,
          foregroundColor: EmoraPalette.crispWhite,
          minimumSize: const Size(double.infinity, 48),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
        ),
      ),
      cardTheme: CardThemeData(
        color: EmoraPalette.crispWhite,
        elevation: 1,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(12),
          side: const BorderSide(color: Color(0xFFDCE7E0)),
        ),
      ),
    );
  }
}

class NonOfficialBanner extends StatelessWidget {
  const NonOfficialBanner({super.key});

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      color: EmoraPalette.deepForest,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
      child: const Text(
        'E-Mora • Internal Party Observation — Non-Official Data (Not Affiliated with INEC)',
        textAlign: TextAlign.center,
        style: TextStyle(
          color: EmoraPalette.crispWhite,
          fontSize: 11,
          fontWeight: FontWeight.w600,
        ),
      ),
    );
  }
}
