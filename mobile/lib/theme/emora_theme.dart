import 'package:flutter/material.dart';

class EmoraPalette {
  static const Color primaryGreen = Color(0xFF3BA656);
  static const Color deepForest = Color(0xFF267D3E);
  static const Color skyBlue = Color(0xFF5DC4E7);
  static const Color skyBlueDeep = Color(0xFF1E9FD0);
  static const Color crispWhite = Color(0xFFFFFFFF);
  static const Color warmNeutral = Color(0xFFF5F8FB);
  static const Color darkCommand = Color(0xFF111827);
  static const Color advisoryGold = Color(0xFF885623);
  static const Color criticalCrimson = Color(0xFFE62B34);
}

class EmoraTheme {
  static ThemeData light() {
    final scheme = ColorScheme.fromSeed(
      seedColor: EmoraPalette.primaryGreen,
      primary: EmoraPalette.primaryGreen,
      secondary: EmoraPalette.skyBlueDeep,
      surface: EmoraPalette.crispWhite,
      error: EmoraPalette.criticalCrimson,
      brightness: Brightness.light,
    );

    return ThemeData(
      useMaterial3: true,
      fontFamily: 'Canva Sans',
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
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        ),
      ),
      cardTheme: CardThemeData(
        color: EmoraPalette.crispWhite,
        elevation: 1,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: const BorderSide(color: Color(0xFFE2E8F0)),
        ),
      ),
    );
  }
}

class NonOfficialBanner extends StatelessWidget {
  const NonOfficialBanner({super.key});

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        const Row(
          children: [
            Expanded(child: ColoredBox(color: EmoraPalette.primaryGreen, child: SizedBox(height: 4))),
            Expanded(child: ColoredBox(color: EmoraPalette.crispWhite, child: SizedBox(height: 4))),
            Expanded(child: ColoredBox(color: EmoraPalette.skyBlue, child: SizedBox(height: 4))),
          ],
        ),
        Container(
          width: double.infinity,
          color: EmoraPalette.criticalCrimson,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
          child: const Text(
            'E-Mora • Internal Party Observation — Non-Official Data (Not Affiliated with INEC)',
            textAlign: TextAlign.center,
            style: TextStyle(
              color: EmoraPalette.crispWhite,
              fontSize: 11,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
      ],
    );
  }
}
