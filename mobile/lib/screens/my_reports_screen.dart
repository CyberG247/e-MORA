import 'package:flutter/material.dart';

import '../models/field_models.dart';
import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class MyReportsScreen extends StatelessWidget {
  const MyReportsScreen({super.key, required this.controller});

  final AppController controller;

  @override
  Widget build(BuildContext context) {
    final obs = controller.observations;
    final incs = controller.incidents;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Row(
          children: [
            const Expanded(
              child: Text(
                'My Submitted & Queued Reports (Read-Only Originals)',
                style: TextStyle(fontSize: 15, fontWeight: FontWeight.bold),
              ),
            ),
            TextButton.icon(
              onPressed: controller.syncNow,
              icon: const Icon(Icons.refresh),
              label: const Text('Retry Sync'),
            ),
          ],
        ),
        const SizedBox(height: 8),
        if (obs.isEmpty && incs.isEmpty)
          const Card(
            child: Padding(
              padding: EdgeInsets.all(20),
              child: Text('No local observations or incidents yet.'),
            ),
          ),
        ...obs.map((o) => Card(
              child: ListTile(
                leading: const Icon(Icons.visibility,
                    color: EmoraPalette.primaryGreen),
                title: Text('${o.category} (${o.urgency.toUpperCase()})'),
                subtitle: Text(
                  '${o.description}\nCaptured: ${o.originalCapturedAt.toIso8601String()}',
                ),
                isThreeLine: true,
                trailing: _syncBadge(o.syncState),
              ),
            )),
        ...incs.map((i) => Card(
              child: ListTile(
                leading: const Icon(Icons.warning,
                    color: EmoraPalette.criticalCrimson),
                title: Text(i.title),
                subtitle: Text(
                  '${i.description}\nReported: ${i.originalReportedAt.toIso8601String()}',
                ),
                isThreeLine: true,
                trailing: _syncBadge(i.syncState),
              ),
            )),
      ],
    );
  }

  Widget _syncBadge(SyncState state) {
    final color = switch (state) {
      SyncState.synced => EmoraPalette.primaryGreen,
      SyncState.failed => EmoraPalette.criticalCrimson,
      _ => EmoraPalette.advisoryGold,
    };

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: color.withAlpha(25),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        state.name.toUpperCase(),
        style: TextStyle(
            color: color, fontSize: 10, fontWeight: FontWeight.bold),
      ),
    );
  }
}
