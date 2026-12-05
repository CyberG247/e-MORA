import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class EmergencySosScreen extends StatefulWidget {
  const EmergencySosScreen({
    super.key,
    required this.controller,
    required this.onCompleted,
  });

  final AppController controller;
  final VoidCallback onCompleted;

  @override
  State<EmergencySosScreen> createState() => _EmergencySosScreenState();
}

class _EmergencySosScreenState extends State<EmergencySosScreen> {
  static const Map<String, String> _types = {
    'thugs_intimidation': 'Thugs / Armed Intimidation',
    'ballot_box_snatching': 'Ballot Box Snatching / Stealing',
    'election_violence': 'Election Violence / Physical Assault',
    'polling_unit_disruption': 'Polling Unit Disruption / Destruction',
    'agent_safety_threat': 'Polling Agent Immediate Safety Threat',
    'other_emergency': 'Other Critical Election Emergency',
  };

  String _selectedType = 'thugs_intimidation';
  final _descCtrl = TextEditingController();
  bool _gpsConsent = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      widget.controller.loadMyEmergencyAlerts();
    });
  }

  @override
  void dispose() {
    _descCtrl.dispose();
    super.dispose();
  }

  Future<void> _sendSos() async {
    HapticFeedback.heavyImpact();
    await widget.controller.triggerEmergencySos(
      emergencyType: _selectedType,
      emergencyLabel: _types[_selectedType]!,
      description: _descCtrl.text,
      locationConsentGranted: _gpsConsent,
      latitude: _gpsConsent ? 11.7562 : null,
      longitude: _gpsConsent ? 9.3389 : null,
    );
    await widget.controller.loadMyEmergencyAlerts();

    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: EmoraPalette.criticalCrimson,
          content: Text(
            widget.controller.statusMessage ??
                'Emergency SOS submitted to Control Room.',
          ),
        ),
      );
      widget.onCompleted();
    }
  }

  @override
  Widget build(BuildContext context) {
    final assignment = widget.controller.assignment;

    return SingleChildScrollView(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
        Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            color: const Color(0xFFFEF2F2),
            borderRadius: BorderRadius.circular(10),
            border: Border.all(color: EmoraPalette.criticalCrimson, width: 1.5),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'LIFE SAFETY NOTICE',
                style: EmoraTypography.display(
                  color: EmoraPalette.criticalCrimson,
                  fontWeight: FontWeight.w800,
                  fontSize: 14,
                ),
              ),
              const SizedBox(height: 4),
              Text(
                'Relocate to safety first and dial Nigeria Emergency 112 / Police if threatened. Triggering this SOS sounds a live priority alarm in the E-Mora Control Room.',
                style: EmoraTypography.editorial(
                  fontSize: 12,
                  color: const Color(0xFF7F1D1D),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 14),
        if (assignment != null)
          Text(
            'Assigned Unit: ${assignment.lgaName} / ${assignment.wardName} / ${assignment.pollingUnitName}',
            style: const TextStyle(
              fontWeight: FontWeight.w700,
              fontSize: 12,
              color: EmoraPalette.deepForest,
            ),
          ),
        const SizedBox(height: 12),
        Text(
          'Select Emergency Type',
          style: EmoraTypography.display(fontWeight: FontWeight.w700, fontSize: 16),
        ),
        const SizedBox(height: 8),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: _types.entries.map((entry) {
            final selected = _selectedType == entry.key;
            return ChoiceChip(
              key: Key('sos_type_${entry.key}'),
              label: Text(entry.value),
              selected: selected,
              selectedColor: EmoraPalette.criticalCrimson,
              labelStyle: TextStyle(
                color: selected ? EmoraPalette.crispWhite : EmoraPalette.darkCommand,
                fontWeight: FontWeight.w700,
                fontSize: 12,
              ),
              onSelected: (_) => setState(() => _selectedType = entry.key),
            );
          }).toList(),
        ),
        const SizedBox(height: 14),
        TextField(
          key: const Key('emergency_sos_description_field'),
          controller: _descCtrl,
          maxLines: 3,
          decoration: const InputDecoration(
            labelText: 'Quick Incident Details (Optional)',
            hintText: 'e.g., Armed thugs attempting ballot box snatching.',
            border: OutlineInputBorder(),
          ),
        ),
        const SizedBox(height: 8),
        SwitchListTile(
          value: _gpsConsent,
          title: const Text('Attach Device GPS Coordinates (With Consent)'),
          subtitle: const Text(
            'Only authorised Control Room responders see exact SOS coordinates.',
          ),
          onChanged: (v) => setState(() => _gpsConsent = v),
        ),
        const SizedBox(height: 14),
        SizedBox(
          height: 52,
          child: ElevatedButton.icon(
            key: const Key('emergency_sos_submit_button'),
            style: ElevatedButton.styleFrom(
              backgroundColor: EmoraPalette.criticalCrimson,
              foregroundColor: EmoraPalette.crispWhite,
            ),
            onPressed: widget.controller.isBusy ? null : _sendSos,
            icon: const Icon(Icons.notifications_active),
            label: const Text(
              'TRIGGER EMERGENCY SOS ALARM',
              style: TextStyle(fontWeight: FontWeight.w900),
            ),
          ),
        ),
        const SizedBox(height: 16),
        if (widget.controller.myEmergencyAlerts.isNotEmpty)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'My Recent SOS Alerts',
                    style: TextStyle(
                      fontWeight: FontWeight.w800,
                      fontSize: 14,
                      color: EmoraPalette.deepForest,
                    ),
                  ),
                  const SizedBox(height: 8),
                  ...widget.controller.myEmergencyAlerts.take(5).map((a) {
                    final active = a['status'] == 'active';
                    return Padding(
                      padding: const EdgeInsets.symmetric(vertical: 5),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '${a['reference_code'] ?? 'SOS'} • ${a['type_label'] ?? a['emergency_type'] ?? 'Emergency'}',
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w700,
                                    fontSize: 12.5,
                                  ),
                                ),
                                Text(
                                  '${a['lga_name'] ?? 'Jigawa'} / ${a['ward_name'] ?? ''}',
                                  style: const TextStyle(
                                    fontSize: 11,
                                    color: Colors.black54,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 8,
                              vertical: 3,
                            ),
                            decoration: BoxDecoration(
                              color: active
                                  ? const Color(0xFFFEF2F2)
                                  : const Color(0xFFECF9F0),
                              borderRadius: BorderRadius.circular(10),
                            ),
                            child: Text(
                              active ? 'ACTIVE' : 'ACKNOWLEDGED',
                              style: TextStyle(
                                fontSize: 10,
                                fontWeight: FontWeight.w800,
                                color: active
                                    ? EmoraPalette.criticalCrimson
                                    : EmoraPalette.deepForest,
                              ),
                            ),
                          ),
                        ],
                      ),
                    );
                  }),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
