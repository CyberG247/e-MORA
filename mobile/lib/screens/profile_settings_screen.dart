import 'package:flutter/material.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class ProfileSettingsScreen extends StatelessWidget {
  const ProfileSettingsScreen({super.key, required this.controller});

  final AppController controller;

  @override
  Widget build(BuildContext context) {
    final session = controller.session;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Observer Profile & Security Settings',
                    style:
                        TextStyle(fontSize: 17, fontWeight: FontWeight.bold)),
                const Divider(height: 20),
                Text('Name: ${session?.name ?? 'Unknown'}'),
                Text('Email: ${session?.email ?? 'Unknown'}'),
                Text(
                    'Session Expires: ${session?.expiresAt.toLocal().toString() ?? 'N/A'}'),
                const SizedBox(height: 12),
                SwitchListTile(
                  key: const Key('connectivity_toggle'),
                  contentPadding: EdgeInsets.zero,
                  value: controller.isOnline,
                  onChanged: controller.toggleConnectivity,
                  title: const Text('Network Connectivity Enabled'),
                  subtitle: const Text(
                      'Disable to test offline encrypted capture mode.'),
                ),
                const SizedBox(height: 12),
                ElevatedButton.icon(
                  key: const Key('secure_logout_button'),
                  style: ElevatedButton.styleFrom(
                      backgroundColor: EmoraPalette.criticalCrimson),
                  onPressed: controller.secureLogout,
                  icon: const Icon(Icons.logout),
                  label: const Text('Secure Logout & Wipe Local Cache'),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
