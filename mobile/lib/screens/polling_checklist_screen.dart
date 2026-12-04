import 'package:flutter/material.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class PollingChecklistScreen extends StatelessWidget {
  const PollingChecklistScreen({super.key, required this.controller});

  final AppController controller;

  @override
  Widget build(BuildContext context) {
    final items = controller.checklistItems;
    final doneCount = controller.completedChecklistCount;
    final progress = items.isEmpty ? 0.0 : doneCount / items.length;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Expanded(
                      child: Text(
                        'Election-Day Polling Unit Checklist',
                        style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: EmoraPalette.darkCommand,
                        ),
                      ),
                    ),
                    Chip(
                      backgroundColor: EmoraPalette.primaryGreen,
                      label: Text(
                        '$doneCount / ${items.length}',
                        style: const TextStyle(
                          color: EmoraPalette.crispWhite,
                          fontWeight: FontWeight.w800,
                          fontSize: 12,
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                const Text(
                  'Checking off each milestone logs an internal timestamped observation for Jigawa Control Room.',
                  style: TextStyle(fontSize: 12, color: Colors.black54),
                ),
                const SizedBox(height: 12),
                ClipRRect(
                  borderRadius: BorderRadius.circular(8),
                  child: LinearProgressIndicator(
                    value: progress,
                    minHeight: 8,
                    backgroundColor: const Color(0xFFE2E8F0),
                    valueColor: const AlwaysStoppedAnimation<Color>(
                      EmoraPalette.primaryGreen,
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 10),
        ...items.map((item) => Card(
              color: item.completed
                  ? const Color(0xFFECF9F0)
                  : EmoraPalette.crispWhite,
              child: CheckboxListTile(
                key: Key('checklist_item_${item.key}'),
                value: item.completed,
                activeColor: EmoraPalette.primaryGreen,
                onChanged: (_) => controller.toggleChecklistItem(item.key),
                title: Row(
                  children: [
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 7,
                        vertical: 2,
                      ),
                      decoration: BoxDecoration(
                        color: item.completed
                            ? EmoraPalette.primaryGreen
                            : EmoraPalette.skyBlue.withValues(alpha: 0.25),
                        borderRadius: BorderRadius.circular(6),
                      ),
                      child: Text(
                        item.scheduledTime,
                        style: TextStyle(
                          fontSize: 10.5,
                          fontWeight: FontWeight.w800,
                          color: item.completed
                              ? EmoraPalette.crispWhite
                              : EmoraPalette.darkCommand,
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        item.title,
                        style: const TextStyle(
                          fontWeight: FontWeight.w700,
                          fontSize: 13.5,
                        ),
                      ),
                    ),
                  ],
                ),
                subtitle: Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    item.description,
                    style: const TextStyle(fontSize: 12, color: Colors.black54),
                  ),
                ),
              ),
            )),
      ],
    );
  }
}
