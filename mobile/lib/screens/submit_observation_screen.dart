import 'package:flutter/material.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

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
  bool _isSubmitting = false;
  String? _validationError;
  final _descCtrl = TextEditingController();

  @override
  void dispose() {
    _descCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final text = _descCtrl.text.trim();
    if (text.length < 3) {
      const msg = 'Please enter an observation description (at least 3 characters).';
      setState(() => _validationError = msg);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            backgroundColor: EmoraPalette.criticalCrimson,
            content: Text(msg),
          ),
        );
      }
      return;
    }

    setState(() {
      _validationError = null;
      _isSubmitting = true;
    });

    try {
      await widget.controller.submitObservation(
        category: _category,
        urgency: _urgency,
        description: text,
        locationConsentGranted: _gpsConsent,
        latitude: _gpsConsent ? 11.7562 : null,
        longitude: _gpsConsent ? 9.3389 : null,
      );
      _descCtrl.clear();
      if (!mounted) return;

      final okOnline = widget.controller.isOnline && widget.controller.pendingQueueCount == 0;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: okOnline ? EmoraPalette.primaryGreen : EmoraPalette.advisoryGold,
          content: Text(widget.controller.statusMessage ?? 'Observation saved.'),
        ),
      );
      widget.onSubmitted();
    } finally {
      if (mounted) {
        setState(() => _isSubmitting = false);
      }
    }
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
                Text(
                  'Submit Field Observation',
                  style: EmoraTypography.display(
                    fontSize: 19,
                    fontWeight: FontWeight.w700,
                    color: EmoraPalette.darkCommand,
                  ),
                ),
                const SizedBox(height: 6),
                Text(
                  'Assigned Location: ${widget.controller.assignment?.lgaName ?? 'Dutse'} / ${widget.controller.assignment?.wardName ?? 'Dutse Central'}',
                  style: EmoraTypography.editorial(
                    fontSize: 12,
                    color: Colors.black54,
                  ),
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
                  onChanged: (_) {
                    if (_validationError != null && _descCtrl.text.trim().length >= 3) {
                      setState(() => _validationError = null);
                    }
                  },
                  decoration: const InputDecoration(
                    labelText: 'Observation Description (Immutable on Submit)',
                    border: OutlineInputBorder(),
                  ),
                ),
                if (_validationError != null) ...[
                  const SizedBox(height: 8),
                  Text(
                    _validationError!,
                    key: const Key('observation_validation_error'),
                    style: EmoraTypography.ui(
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      color: EmoraPalette.criticalCrimson,
                    ),
                  ),
                ],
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
                  onPressed: _isSubmitting ? null : _submit,
                  child: _isSubmitting
                      ? const SizedBox(
                          width: 20,
                          height: 20,
                          child: CircularProgressIndicator(
                            strokeWidth: 2.2,
                            color: EmoraPalette.crispWhite,
                          ),
                        )
                      : const Text('Save & Sync Observation'),
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
