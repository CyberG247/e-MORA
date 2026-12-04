import 'package:flutter/material.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class ReportIncidentScreen extends StatefulWidget {
  const ReportIncidentScreen({
    super.key,
    required this.controller,
    required this.onSubmitted,
  });

  final AppController controller;
  final VoidCallback onSubmitted;

  @override
  State<ReportIncidentScreen> createState() => _ReportIncidentScreenState();
}

class _ReportIncidentScreenState extends State<ReportIncidentScreen> {
  int _categoryId = 5;
  String _categoryLabel = 'Communications Outage';
  String _severity = 'medium';
  bool _safetyConcern = false;
  bool _gpsConsent = false;

  final _titleCtrl = TextEditingController();
  final _descCtrl = TextEditingController();
  final _affectedCtrl = TextEditingController(text: '0');
  final _responseCtrl = TextEditingController();

  @override
  void dispose() {
    _titleCtrl.dispose();
    _descCtrl.dispose();
    _affectedCtrl.dispose();
    _responseCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text('Report Operational Incident',
                    style: TextStyle(
                        fontSize: 18,
                        fontWeight: FontWeight.bold,
                        color: EmoraPalette.criticalCrimson)),
                const SizedBox(height: 12),
                DropdownButtonFormField<int>(
                  initialValue: _categoryId,
                  decoration: const InputDecoration(
                    labelText: 'Incident Category',
                    border: OutlineInputBorder(),
                  ),
                  items: const [
                    DropdownMenuItem(
                        value: 1, child: Text('Public Safety Concern')),
                    DropdownMenuItem(
                        value: 2, child: Text('Infrastructure Problem')),
                    DropdownMenuItem(
                        value: 3, child: Text('Accessibility Concern')),
                    DropdownMenuItem(
                        value: 5, child: Text('Communications Outage')),
                    DropdownMenuItem(
                        value: 6, child: Text('Equipment Failure')),
                    DropdownMenuItem(
                        value: 7,
                        child: Text('Suspected Procedural Irregularity')),
                  ],
                  onChanged: (v) {
                    setState(() {
                      _categoryId = v ?? 5;
                      _categoryLabel = 'Category #$_categoryId';
                    });
                  },
                ),
                const SizedBox(height: 12),
                TextField(
                  key: const Key('incident_title_field'),
                  controller: _titleCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Incident Title',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 12),
                TextField(
                  key: const Key('incident_description_field'),
                  controller: _descCtrl,
                  maxLines: 3,
                  decoration: const InputDecoration(
                    labelText: 'Factual Description (Non-Official Allegation)',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _severity,
                  decoration: const InputDecoration(
                    labelText: 'Severity',
                    border: OutlineInputBorder(),
                  ),
                  items: const [
                    DropdownMenuItem(value: 'low', child: Text('Low')),
                    DropdownMenuItem(value: 'medium', child: Text('Medium')),
                    DropdownMenuItem(value: 'high', child: Text('High')),
                    DropdownMenuItem(
                        value: 'critical', child: Text('Critical')),
                  ],
                  onChanged: (v) => setState(() => _severity = v ?? _severity),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _affectedCtrl,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(
                    labelText: 'People Affected (Non-Identifying Aggregate)',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _responseCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Requested Response',
                    border: OutlineInputBorder(),
                  ),
                ),
                SwitchListTile(
                  value: _safetyConcern,
                  onChanged: (v) => setState(() => _safetyConcern = v),
                  title: const Text('Immediate Safety Concern'),
                ),
                SwitchListTile(
                  value: _gpsConsent,
                  onChanged: (v) => setState(() => _gpsConsent = v),
                  title: const Text('Consent to Attach GPS Location'),
                ),
                const SizedBox(height: 10),
                ElevatedButton(
                  key: const Key('incident_submit_button'),
                  style: ElevatedButton.styleFrom(
                      backgroundColor: EmoraPalette.criticalCrimson),
                  onPressed: () async {
                    if (_titleCtrl.text.trim().length < 5 ||
                        _descCtrl.text.trim().length < 10) {
                      return;
                    }
                    await widget.controller.submitIncident(
                      categoryId: _categoryId,
                      categoryLabel: _categoryLabel,
                      title: _titleCtrl.text.trim(),
                      description: _descCtrl.text.trim(),
                      severity: _severity,
                      peopleAffected:
                          int.tryParse(_affectedCtrl.text.trim()) ?? 0,
                      immediateSafetyConcern: _safetyConcern,
                      requestedResponse: _responseCtrl.text.trim(),
                      locationConsentGranted: _gpsConsent,
                      latitude: _gpsConsent ? 11.7562 : null,
                      longitude: _gpsConsent ? 9.3389 : null,
                    );
                    widget.onSubmitted();
                  },
                  child: const Text('Submit Incident Report'),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
