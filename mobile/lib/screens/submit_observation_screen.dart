import 'package:flutter/material.dart';

import '../state/app_controller.dart';

class SubmitObservationScreen extends StatefulWidget {
  const SubmitObservationScreen({
    super.key,
    required this.controller,
    required this.onSubmitted,
  });

  final AppController controller;
  final VoidCallback onSubmitted;

  @override
  State<SubmitObservationScreen> createState() =>
      _SubmitObservationScreenState();
}

class _SubmitObservationScreenState extends State<SubmitObservationScreen> {
  String _category = 'process_observation';
  String _urgency = 'low';
  bool _gpsConsent = false;
  final _descCtrl = TextEditingController();

  @override
  void dispose() {
    _descCtrl.dispose();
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
                const Text('Submit Field Observation',
                    style:
                        TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                const SizedBox(height: 6),
                Text(
                  'Assigned Location: ${widget.controller.assignment?.lgaName ?? 'Dutse'} / ${widget.controller.assignment?.wardName ?? 'Dutse Central'}',
                  style: const TextStyle(fontSize: 12, color: Colors.black54),
                ),
                const SizedBox(height: 14),
                DropdownButtonFormField<String>(
                  initialValue: _category,
                  decoration: const InputDecoration(
                    labelText: 'Observation Category',
                    border: OutlineInputBorder(),
                  ),
                  items: const [
                    DropdownMenuItem(
                        value: 'process_observation',
                        child: Text('Process Observation')),
                    DropdownMenuItem(
                        value: 'opening_time', child: Text('Opening Time')),
                    DropdownMenuItem(
                        value: 'queue_status', child: Text('Queue & Crowd')),
                    DropdownMenuItem(
                        value: 'materials_arrival',
                        child: Text('Materials Arrival')),
                  ],
                  onChanged: (v) => setState(() => _category = v ?? _category),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _urgency,
                  decoration: const InputDecoration(
                    labelText: 'Urgency Level',
                    border: OutlineInputBorder(),
                  ),
                  items: const [
                    DropdownMenuItem(value: 'low', child: Text('Low')),
                    DropdownMenuItem(value: 'medium', child: Text('Medium')),
                    DropdownMenuItem(value: 'high', child: Text('High')),
                    DropdownMenuItem(
                        value: 'critical', child: Text('Critical')),
                  ],
                  onChanged: (v) => setState(() => _urgency = v ?? _urgency),
                ),
                const SizedBox(height: 12),
                TextField(
                  key: const Key('observation_description_field'),
                  controller: _descCtrl,
                  maxLines: 4,
                  decoration: const InputDecoration(
                    labelText: 'Observation Description (Immutable on Submit)',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 12),
                SwitchListTile(
                  value: _gpsConsent,
                  onChanged: (v) => setState(() => _gpsConsent = v),
                  title: const Text('Attach Optional GPS Coordinates'),
                  subtitle: const Text(
                      'Location is captured only with your explicit operational consent.'),
                ),
                const SizedBox(height: 12),
                ElevatedButton(
                  key: const Key('observation_submit_button'),
                  onPressed: () async {
                    if (_descCtrl.text.trim().length < 10) return;
                    await widget.controller.submitObservation(
                      category: _category,
                      urgency: _urgency,
                      description: _descCtrl.text.trim(),
                      locationConsentGranted: _gpsConsent,
                      latitude: _gpsConsent ? 11.7562 : null,
                      longitude: _gpsConsent ? 9.3389 : null,
                    );
                    widget.onSubmitted();
                  },
                  child: const Text('Save & Sync Observation'),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
