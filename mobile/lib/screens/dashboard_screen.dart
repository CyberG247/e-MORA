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
        Container(
          decoration: BoxDecoration(
            gradient: const LinearGradient(
              colors: [
                EmoraPalette.primaryGreen,
                EmoraPalette.deepForest,
                EmoraPalette.skyBlueDeep,
              ],
            ),
            borderRadius: BorderRadius.circular(16),
            boxShadow: const [
              BoxShadow(
                color: Color(0x1A111827),
                blurRadius: 10,
                offset: Offset(0, 4),
              ),
            ],
          ),
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(10),
                    child: Image.asset(
                      'assets/images/apc_logo.png',
                      width: 44,
                      height: 40,
                      fit: BoxFit.cover,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Welcome, ${controller.session?.name ?? 'Field Observer'}',
                          style: EmoraTypography.display(
                            color: EmoraPalette.crispWhite,
                            fontSize: 18,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          assignment != null
                              ? '${assignment.observerCode} • ${assignment.lgaName} / ${assignment.wardName}'
                              : 'Assigned Jigawa Sector Active',
                          style: EmoraTypography.editorial(
                            color: const Color(0xFFECF9F0),
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 6,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  Chip(
                    visualDensity: VisualDensity.compact,
                    label: Text(
                      controller.isOnline ? 'Online' : 'Offline Mode',
                      style: EmoraTypography.ui(fontSize: 11.5, fontWeight: FontWeight.w700),
                    ),
                  ),
                  Chip(
                    visualDensity: VisualDensity.compact,
                    label: Text(
                      'Queued: ${controller.pendingQueueCount}',
                      style: EmoraTypography.data(fontSize: 11.5, fontWeight: FontWeight.w700),
                    ),
                  ),
                  Chip(
                    visualDensity: VisualDensity.compact,
                    label: Text(
                      'Checklist: ${controller.completedChecklistCount}/${controller.checklistItems.length}',
                      style: EmoraTypography.data(fontSize: 11.5, fontWeight: FontWeight.w700),
                    ),
                  ),
                  TextButton.icon(
                    key: const Key('sync_now_button'),
                    onPressed: controller.isBusy ? null : controller.syncNow,
                    icon: const Icon(Icons.sync, color: EmoraPalette.crispWhite, size: 18),
                    label: const Text(
                      'Sync Now',
                      style: TextStyle(color: EmoraPalette.crispWhite, fontWeight: FontWeight.w700),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
        if (controller.statusMessage != null)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Text(
              controller.statusMessage!,
              style: const TextStyle(
                color: EmoraPalette.deepForest,
                fontWeight: FontWeight.w700,
              ),
            ),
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
              key: const Key('tile_polling_checklist'),
              icon: Icons.fact_check,
              title: 'Election-Day Checklist',
              color: EmoraPalette.primaryGreen,
              onTap: () => onNavigate('polling_checklist'),
            ),
            _ActionTile(
              key: const Key('tile_submit_result'),
              icon: Icons.ballot,
              title: 'Submit Result Sheet',
              color: EmoraPalette.skyBlueDeep,
              onTap: () => onNavigate('submit_result'),
            ),
            _ActionTile(
              key: const Key('tile_agents_forum'),
              icon: Icons.forum,
              title: 'Agents Group Forum',
              color: EmoraPalette.deepForest,
              onTap: () => onNavigate('agents_forum'),
            ),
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
              color: EmoraPalette.skyBlueDeep,
              onTap: () => onNavigate('my_assignment'),
            ),
            _ActionTile(
              key: const Key('tile_emergency_guidance'),
              icon: Icons.health_and_safety,
              title: 'Emergency Guidance',
              color: EmoraPalette.advisoryGold,
              onTap: () => onNavigate('emergency_guidance'),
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
        borderRadius: BorderRadius.circular(14),
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(icon, size: 30, color: color),
              const SizedBox(height: 8),
              Text(
                title,
                textAlign: TextAlign.center,
                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
