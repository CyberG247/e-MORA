import 'dart:convert';

import 'package:flutter/material.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class UploadEvidenceScreen extends StatefulWidget {
  const UploadEvidenceScreen({super.key, required this.controller});

  final AppController controller;

  @override
  State<UploadEvidenceScreen> createState() => _UploadEvidenceScreenState();
}

class _UploadEvidenceScreenState extends State<UploadEvidenceScreen> {
  final _filenameCtrl = TextEditingController(text: 'field_photo.jpg');
  final _descCtrl = TextEditingController();

  @override
  void dispose() {
    _filenameCtrl.dispose();
    _descCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final queue = widget.controller.evidenceQueue;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text('Upload Supporting Evidence',
                    style:
                        TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                const SizedBox(height: 6),
                const Text(
                  'Supported formats: JPEG, PNG, PDF, MP4. SHA-256 proves file bit-integrity since capture; it does not establish factual truth.',
                  style: TextStyle(fontSize: 12, color: Colors.black54),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _filenameCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Evidence Filename',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _descCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Evidence Description',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 12),
                ElevatedButton.icon(
                  key: const Key('queue_evidence_button'),
                  onPressed: () async {
                    final noteBytes = utf8.encode(
                        'E-Mora evidence payload ${_filenameCtrl.text} ${DateTime.now().toIso8601String()}');
                    final sampleBytes = <int>[
                      0xFF, 0xD8, 0xFF, 0xE0, 0x00, 0x10, 0x4A, 0x46, 0x49, 0x46, 0x00, 0x01,
                      ...noteBytes,
                      0xFF, 0xD9,
                    ];
                    await widget.controller.queueEvidence(
                      filename: _filenameCtrl.text.trim(),
                      mimeType: 'image/jpeg',
                      bytes: sampleBytes,
                      description: _descCtrl.text.trim().isEmpty
                          ? 'Field observation attachment'
                          : _descCtrl.text.trim(),
                    );
                  },
                  icon: const Icon(Icons.fingerprint),
                  label: const Text('Compute SHA-256 & Queue Upload'),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 12),
        ...queue.map((e) => Card(
              child: ListTile(
                leading: const Icon(Icons.attach_file,
                    color: EmoraPalette.primaryGreen),
                title: Text(e.filename),
                subtitle: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('SHA-256: ${e.sha256Hash.substring(0, 16)}...'),
                    const SizedBox(height: 4),
                    LinearProgressIndicator(value: e.progress),
                  ],
                ),
                trailing: Text(e.syncState.name.toUpperCase(),
                    style: const TextStyle(
                        fontSize: 11, fontWeight: FontWeight.bold)),
              ),
            )),
      ],
    );
  }
}
