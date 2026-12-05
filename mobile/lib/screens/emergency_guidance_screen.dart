import 'package:flutter/material.dart';

import '../theme/emora_theme.dart';

class EmergencyGuidanceScreen extends StatelessWidget {
  const EmergencyGuidanceScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Field Safety & Legal Conduct Protocol (Offline)',
                  style: EmoraTypography.display(
                    fontSize: 18,
                    fontWeight: FontWeight.w700,
                    color: EmoraPalette.deepForest,
                  ),
                ),
                const SizedBox(height: 10),
                Text(
                  '1. Personal safety comes first: relocate to a safe public area if tension escalates.',
                  style: EmoraTypography.editorial(fontSize: 13.5, height: 1.45),
                ),
                const SizedBox(height: 6),
                Text(
                  '2. Never confront, obstruct, or interfere with INEC officials or security personnel.',
                  style: EmoraTypography.editorial(fontSize: 13.5, height: 1.45),
                ),
                const SizedBox(height: 6),
                Text(
                  '3. Never ask voters for their ballot choices or collect citizens\' private data.',
                  style: EmoraTypography.editorial(fontSize: 13.5, height: 1.45),
                ),
                const SizedBox(height: 6),
                Text(
                  '4. Tap EMERGENCY SOS on Dashboard (or Report Incident -> Immediate Safety Concern) to sound the Control Room priority alarm immediately.',
                  style: EmoraTypography.editorial(fontSize: 13.5, height: 1.45),
                ),
                const SizedBox(height: 6),
                Text(
                  '5. If cellular data drops, continue capturing reports offline; E-Mora syncs automatically on reconnect.',
                  style: EmoraTypography.editorial(fontSize: 13.5, height: 1.45),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
