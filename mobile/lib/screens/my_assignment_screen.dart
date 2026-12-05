import 'package:flutter/material.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class MyAssignmentScreen extends StatelessWidget {
  const MyAssignmentScreen({super.key, required this.controller});

  final AppController controller;

  @override
  Widget build(BuildContext context) {
    final a = controller.assignment;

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
                  'My Operational Assignment',
                  style: TextStyle(
                    fontSize: 18,
                    fontWeight: FontWeight.bold,
                    color: EmoraPalette.deepForest,
                  ),
                ),
                const Divider(height: 24),
                _row('Observer Code', a?.observerCode ?? 'EMR-JG-0001'),
                _row('State', a?.stateName ?? 'Jigawa State'),
                _row('LGA', a?.lgaName ?? 'Dutse'),
                _row('Ward', a?.wardName ?? 'Dutse Central'),
                _row('Polling Unit', a?.pollingUnitName ?? 'Assigned Point'),
                _row('Polling Unit ID',
                    a?.pollingUnitId != null ? '#${a!.pollingUnitId}' : 'Assigned'),
                _row('Training Status', a?.trainingStatus ?? 'completed'),
                _row('Operational Status', a?.operationalStatus ?? 'active'),
                _row('Coordinator', a?.coordinatorName ?? 'LGA Coordinator'),
                _row('Coordinator Phone',
                    a?.coordinatorPhone ?? 'Control Room Desk'),
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        const Card(
          child: Padding(
            padding: EdgeInsets.all(14),
            child: Text(
              'Access Boundary: Your account is strictly scoped to your assigned LGA/Ward. '
              'Never interfere with INEC officials or collect voter ballot choices.',
              style: TextStyle(fontSize: 12, color: EmoraPalette.darkCommand),
            ),
          ),
        ),
      ],
    );
  }

  Widget _row(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: const TextStyle(color: Colors.black54)),
          Flexible(
            child: Text(value,
                textAlign: TextAlign.right,
                style: const TextStyle(fontWeight: FontWeight.w600)),
          ),
        ],
      ),
    );
  }
}
