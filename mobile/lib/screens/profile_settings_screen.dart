import 'package:flutter/material.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class ProfileSettingsScreen extends StatefulWidget {
  const ProfileSettingsScreen({super.key, required this.controller});

  final AppController controller;

  @override
  State<ProfileSettingsScreen> createState() => _ProfileSettingsScreenState();
}

class _ProfileSettingsScreenState extends State<ProfileSettingsScreen> {
  late final TextEditingController _urlCtrl;

  @override
  void initState() {
    super.initState();
    _urlCtrl = TextEditingController(text: widget.controller.serverBaseUrl);
  }

  @override
  void dispose() {
    _urlCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final session = widget.controller.session;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Observer Profile & Security Settings',
                  style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
                ),
                const Divider(height: 20),
                Text('Name: ${session?.name ?? 'Unknown'}'),
                Text('Email: ${session?.email ?? 'Unknown'}'),
                Text(
                  'Session Expires: ${session?.expiresAt.toLocal().toString() ?? 'N/A'}',
                ),
                const SizedBox(height: 14),
                TextField(
                  key: const Key('server_url_field'),
                  controller: _urlCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Node.js Control Room Server URL',
                    border: OutlineInputBorder(),
                    isDense: true,
                  ),
                ),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  children: [
                    ActionChip(
                      label: const Text('Emulator (10.0.2.2:8088)'),
                      onPressed: () {
                        _urlCtrl.text = 'http://10.0.2.2:8088';
                        widget.controller.updateServerBaseUrl(_urlCtrl.text);
                      },
                    ),
                    ActionChip(
                      label: const Text('Localhost (127.0.0.1:8088)'),
                      onPressed: () {
                        _urlCtrl.text = 'http://127.0.0.1:8088';
                        widget.controller.updateServerBaseUrl(_urlCtrl.text);
                      },
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                SwitchListTile(
                  key: const Key('connectivity_toggle'),
                  contentPadding: EdgeInsets.zero,
                  value: widget.controller.isOnline,
                  onChanged: widget.controller.toggleConnectivity,
                  title: const Text('Network Connectivity Enabled'),
                  subtitle: const Text(
                    'Disable to test offline encrypted capture mode.',
                  ),
                ),
                const SizedBox(height: 12),
                ElevatedButton.icon(
                  key: const Key('secure_logout_button'),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: EmoraPalette.criticalCrimson,
                  ),
                  onPressed: widget.controller.secureLogout,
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
