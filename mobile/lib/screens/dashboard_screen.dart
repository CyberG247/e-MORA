import 'package:flutter/material.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class DashboardScreen extends StatelessWidget {
  const DashboardScreen({
    super.key,
    required this.controller,
    required this.onNavigate,
  });

  final AppController controller;
  final void Function(String routeKey) onNavigate;

  @override
  Widget build(BuildContext context) {
    final assignment = controller.assignment;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          color: EmoraPalette.primaryGreen,
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Welcome, ${controller.session?.name ?? 'Field Observer'}',
                  style: const TextStyle(
                    color: EmoraPalette.crispWhite,
                    fontSize: 18,
                    fontWeight: FontWeight.bold,
                  ),
                ),
                const SizedBox(height: 6),
                Text(
                  assignment != null
                      ? '${assignment.observerCode} • ${assignment.lgaName} / ${assignment.wardName}'
                      : 'Assigned Sector Active',
                  style: const TextStyle(color: Color(0xFFD1FAE5), fontSize: 13),
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Chip(
                      label: Text(
                        controller.isOnline ? 'Online' : 'Offline Mode',
                        style: const TextStyle(fontSize: 12),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Chip(
                      label: Text(
                        'Queued: ${controller.pendingQueueCount}',
                        style: const TextStyle(fontSize: 12),
                      ),
                    ),
                    const Spacer(),
                    TextButton.icon(
                      key: const Key('sync_now_button'),
                      onPressed: controller.isBusy ? null : controller.syncNow,
                      icon: const Icon(Icons.sync, color: EmoraPalette.crispWhite),
                      label: const Text('Sync Now',
                          style: TextStyle(color: EmoraPalette.crispWhite)),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
        if (controller.statusMessage != null)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Text(controller.statusMessage!,
                style: const TextStyle(
                    color: EmoraPalette.deepForest, fontWeight: FontWeight.w600)),
          ),
        const SizedBox(height: 12),
        SizedBox(
          width: double.infinity,
          height: 52,
          child: ElevatedButton.icon(
            key: const Key('dashboard_emergency_sos_button'),
            style: ElevatedButton.styleFrom(
              backgroundColor: EmoraPalette.criticalCrimson,
              foregroundColor: EmoraPalette.crispWhite,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(12),
              ),
            ),
            onPressed: () => onNavigate('emergency_sos'),
            icon: const Icon(Icons.sos),
            label: const Text(
              'EMERGENCY SOS — Thugs / Ballot Theft / Violence',
              style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13),
            ),
          ),
        ),
        const SizedBox(height: 12),
        GridView.count(
          crossAxisCount: 2,
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          mainAxisSpacing: 10,
          crossAxisSpacing: 10,
          childAspectRatio: 1.35,
          children: [
            _ActionTile(
              key: const Key('tile_submit_observation'),
              icon: Icons.visibility,
              title: 'Submit Observation',
              onTap: () => onNavigate('submit_observation'),
            ),
            _ActionTile(
              key: const Key('tile_report_incident'),
              icon: Icons.warning_amber_rounded,
              title: 'Report Incident',
              color: EmoraPalette.criticalCrimson,
              onTap: () => onNavigate('report_incident'),
            ),
            _ActionTile(
              key: const Key('tile_upload_evidence'),
              icon: Icons.upload_file,
              title: 'Upload Evidence',
              onTap: () => onNavigate('upload_evidence'),
            ),
            _ActionTile(
              key: const Key('tile_my_reports'),
              icon: Icons.list_alt,
              title: 'My Reports',
              onTap: () => onNavigate('my_reports'),
            ),
            _ActionTile(
              key: const Key('tile_my_assignment'),
              icon: Icons.assignment_ind,
              title: 'My Assignment',
              onTap: () => onNavigate('my_assignment'),
            ),
            _ActionTile(
              key: const Key('tile_emergency_guidance'),
              icon: Icons.health_and_safety,
              title: 'Emergency Guidance',
              color: EmoraPalette.advisoryGold,
              onTap: () => onNavigate('emergency_guidance'),
            ),
            _ActionTile(
              key: const Key('tile_agents_forum'),
              icon: Icons.forum,
              title: 'Agents Group Forum',
              color: EmoraPalette.deepForest,
              onTap: () => onNavigate('agents_forum'),
            ),
          ],
        ),
      ],
    );
  }
}

class _ActionTile extends StatelessWidget {
  const _ActionTile({
    super.key,
    required this.icon,
    required this.title,
    required this.onTap,
    this.color = EmoraPalette.primaryGreen,
  });

  final IconData icon;
  final String title;
  final VoidCallback onTap;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(icon, size: 32, color: color),
              const SizedBox(height: 8),
              Text(
                title,
                textAlign: TextAlign.center,
                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
