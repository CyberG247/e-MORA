import 'package:flutter/material.dart';

import '../theme/emora_theme.dart';

class EmergencyGuidanceScreen extends StatelessWidget {
  const EmergencyGuidanceScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(16),
      children: const [
        Card(
          child: Padding(
            padding: EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Field Safety & Legal Conduct Protocol (Offline)',
                  style: TextStyle(
                    fontSize: 17,
                    fontWeight: FontWeight.bold,
                    color: EmoraPalette.deepForest,
                  ),
                ),
                SizedBox(height: 10),
                Text('1. Personal safety comes first: relocate to a safe public area if tension escalates.'),
                SizedBox(height: 6),
                Text('2. Never confront, obstruct, or interfere with INEC officials or security personnel.'),
                SizedBox(height: 6),
                Text('3. Never ask voters for their ballot choices or collect citizens\' private data.'),
                SizedBox(height: 6),
                Text('4. Tap EMERGENCY SOS on Dashboard (or Report Incident -> Immediate Safety Concern) to sound the Control Room priority alarm immediately.'),
                SizedBox(height: 6),
                Text('5. If cellular data drops, continue capturing reports offline; E-Mora syncs automatically on reconnect.'),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
