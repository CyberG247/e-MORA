import 'package:flutter/material.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class NotificationsScreen extends StatelessWidget {
  const NotificationsScreen({super.key, required this.controller});

  final AppController controller;

  @override
  Widget build(BuildContext context) {
    final items = controller.notifications;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        const Text(
          'Control Room Alerts & Announcements',
          style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold),
        ),
        const SizedBox(height: 4),
        const Text(
          'Lock-screen notifications omit sensitive incident descriptions and coordinates.',
          style: TextStyle(fontSize: 12, color: Colors.black54),
        ),
        const SizedBox(height: 12),
        ...items.map((n) => Card(
              child: ListTile(
                leading: Icon(
                  Icons.notifications_active,
                  color: n.severity == 'urgent'
                      ? EmoraPalette.criticalCrimson
                      : EmoraPalette.primaryGreen,
                ),
                title: Text(n.title,
                    style: const TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Text(n.body),
              ),
            )),
      ],
    );
  }
}
