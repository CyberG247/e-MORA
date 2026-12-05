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

class EmoraTypography {
  static const String uiFamily = 'Inter';
  static const String dataFamily = 'Roboto';
  static const String editorialFamily = 'Lora';
  static const String displayFamily = 'Playfair Display';

  static TextStyle display({
    double? fontSize,
    FontWeight fontWeight = FontWeight.w700,
    Color? color,
    double? height,
  }) {
    return TextStyle(
      fontFamily: displayFamily,
      fontSize: fontSize,
      fontWeight: fontWeight,
      color: color,
      height: height,
      letterSpacing: -0.2,
    );
  }

  static TextStyle editorial({
    double? fontSize,
    FontWeight fontWeight = FontWeight.w500,
    FontStyle fontStyle = FontStyle.normal,
    Color? color,
    double? height,
  }) {
    return TextStyle(
      fontFamily: editorialFamily,
      fontSize: fontSize,
      fontWeight: fontWeight,
      fontStyle: fontStyle,
      color: color,
      height: height,
    );
  }

  static TextStyle ui({
    double? fontSize,
    FontWeight fontWeight = FontWeight.w600,
    Color? color,
    double? height,
  }) {
    return TextStyle(
      fontFamily: uiFamily,
      fontSize: fontSize,
      fontWeight: fontWeight,
      color: color,
      height: height,
    );
  }

  static TextStyle data({
    double? fontSize,
    FontWeight fontWeight = FontWeight.w700,
    Color? color,
    double? height,
  }) {
    return TextStyle(
      fontFamily: dataFamily,
      fontSize: fontSize,
      fontWeight: fontWeight,
      color: color,
      height: height,
      fontFeatures: const [FontFeature.tabularFigures()],
    );
  }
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

    final textTheme = TextTheme(
      displayLarge: EmoraTypography.display(fontSize: 34, fontWeight: FontWeight.w800, color: EmoraPalette.darkCommand),
      displayMedium: EmoraTypography.display(fontSize: 28, fontWeight: FontWeight.w800, color: EmoraPalette.darkCommand),
      displaySmall: EmoraTypography.display(fontSize: 24, fontWeight: FontWeight.w700, color: EmoraPalette.darkCommand),
      headlineLarge: EmoraTypography.display(fontSize: 22, fontWeight: FontWeight.w700, color: EmoraPalette.darkCommand),
      headlineMedium: EmoraTypography.display(fontSize: 20, fontWeight: FontWeight.w700, color: EmoraPalette.darkCommand),
      headlineSmall: EmoraTypography.display(fontSize: 18, fontWeight: FontWeight.w700, color: EmoraPalette.darkCommand),
      titleLarge: EmoraTypography.display(fontSize: 17, fontWeight: FontWeight.w700, color: EmoraPalette.darkCommand),
      titleMedium: EmoraTypography.editorial(fontSize: 15, fontWeight: FontWeight.w600, color: EmoraPalette.darkCommand),
      titleSmall: EmoraTypography.ui(fontSize: 13.5, fontWeight: FontWeight.w700, color: EmoraPalette.darkCommand),
      bodyLarge: EmoraTypography.editorial(fontSize: 14.5, fontWeight: FontWeight.w400, color: EmoraPalette.darkCommand),
      bodyMedium: EmoraTypography.ui(fontSize: 13.5, fontWeight: FontWeight.w400, color: EmoraPalette.darkCommand),
      bodySmall: EmoraTypography.data(fontSize: 12, fontWeight: FontWeight.w500, color: const Color(0xFF475569)),
      labelLarge: EmoraTypography.ui(fontSize: 13.5, fontWeight: FontWeight.w700, color: EmoraPalette.darkCommand),
      labelMedium: EmoraTypography.ui(fontSize: 12, fontWeight: FontWeight.w600, color: EmoraPalette.darkCommand),
      labelSmall: EmoraTypography.data(fontSize: 11, fontWeight: FontWeight.w600, color: const Color(0xFF475569)),
    );

    return ThemeData(
      useMaterial3: true,
      fontFamily: EmoraTypography.uiFamily,
      fontFamilyFallback: const [
        EmoraTypography.dataFamily,
        EmoraTypography.editorialFamily,
        EmoraTypography.displayFamily,
      ],
      textTheme: textTheme,
      colorScheme: scheme,
      scaffoldBackgroundColor: EmoraPalette.warmNeutral,
      appBarTheme: AppBarTheme(
        backgroundColor: EmoraPalette.primaryGreen,
        foregroundColor: EmoraPalette.crispWhite,
        elevation: 0,
        titleTextStyle: EmoraTypography.display(
          fontSize: 18,
          fontWeight: FontWeight.w700,
          color: EmoraPalette.crispWhite,
        ),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: EmoraPalette.primaryGreen,
          foregroundColor: EmoraPalette.crispWhite,
          minimumSize: const Size(double.infinity, 48),
          textStyle: EmoraTypography.ui(fontSize: 13.5, fontWeight: FontWeight.w700),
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
          child: Text(
            'E-Mora • Internal Party Observation — Non-Official Data (Not Affiliated with INEC)',
            textAlign: TextAlign.center,
            style: EmoraTypography.editorial(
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
