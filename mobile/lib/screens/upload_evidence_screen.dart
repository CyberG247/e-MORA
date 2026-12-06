import 'dart:typed_data';

import 'package:flutter/material.dart';

import '../models/field_models.dart';
import '../services/encryption_service.dart';
import '../services/evidence_file_picker.dart';
import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class UploadEvidenceScreen extends StatefulWidget {
  const UploadEvidenceScreen({
    super.key,
    required this.controller,
    this.filePickerOverride,
  });

  final AppController controller;
  final Future<PickedEvidenceFile?> Function()? filePickerOverride;

  static const List<String> descriptionOptions = [
    'Form EC8A — Polling Unit Result Sheet Photo',
    'BVAS Device / Voter Accreditation Log',
    'Ballot Box & Polling Booth Setup Photo',
    'Voter Queue & Crowd Flow Evidence',
    'Election Materials Arrival & Verification',
    'Incident / Disruption Evidence (Photo or Video)',
    'Security Presence & Perimeter Documentation',
    'Signed Party Agent Copy / Official Notice (PDF)',
    'Other Supporting Field Evidence',
  ];

  @override
  State<UploadEvidenceScreen> createState() => _UploadEvidenceScreenState();
}

class _UploadEvidenceScreenState extends State<UploadEvidenceScreen> {
  PickedEvidenceFile? _pickedFile;
  String? _previewSha256;
  String _selectedDescription = UploadEvidenceScreen.descriptionOptions.first;
  final _customNoteCtrl = TextEditingController();
  bool _isPicking = false;
  bool _isUploading = false;
  String? _validationError;

  @override
  void dispose() {
    _customNoteCtrl.dispose();
    super.dispose();
  }

  String _formatSize(int bytes) {
    if (bytes >= 1024 * 1024) {
      return '${(bytes / (1024 * 1024)).toStringAsFixed(1)} MB';
    }
    if (bytes >= 1024) {
      return '${(bytes / 1024).toStringAsFixed(1)} KB';
    }
    return '$bytes B';
  }

  String _formatBadge(String mimeType) {
    if (mimeType == 'image/png') return 'PNG';
    if (mimeType == 'application/pdf') return 'PDF';
    if (mimeType == 'video/mp4') return 'MP4';
    return 'JPEG';
  }

  Future<void> _pickFile() async {
    if (_isPicking || _isUploading) return;
    setState(() => _isPicking = true);
    try {
      final picker = widget.filePickerOverride ?? pickEvidenceFile;
      final picked = await picker();
      if (!mounted) return;
      if (picked != null) {
        final hash = EncryptionService.computeSha256(picked.bytes);
        setState(() {
          _pickedFile = picked;
          _previewSha256 = hash;
          _validationError = null;
        });
      }
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: EmoraPalette.criticalCrimson,
          content: Text('Unable to read selected file: $e'),
        ),
      );
    } finally {
      if (mounted) {
        setState(() => _isPicking = false);
      }
    }
  }

  Future<void> _submitUpload() async {
    final file = _pickedFile;
    if (file == null) {
      const msg = 'Please select a JPEG, PNG, PDF, or MP4 file before uploading.';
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

    final customNote = _customNoteCtrl.text.trim();
    final description =
        _selectedDescription == 'Other Supporting Field Evidence' && customNote.isNotEmpty
            ? 'Other Supporting Field Evidence — $customNote'
            : _selectedDescription;

    setState(() {
      _validationError = null;
      _isUploading = true;
    });

    try {
      await widget.controller.queueEvidence(
        filename: file.filename,
        mimeType: file.mimeType,
        bytes: file.bytes,
        description: description,
      );
      if (!mounted) return;

      final latest = widget.controller.evidenceQueue.isNotEmpty
          ? widget.controller.evidenceQueue.first
          : null;
      final syncFailed = latest?.syncState == SyncState.failed;
      final syncDone = latest?.syncState == SyncState.synced;

      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: syncFailed
              ? EmoraPalette.criticalCrimson
              : (syncDone ? EmoraPalette.primaryGreen : EmoraPalette.advisoryGold),
          content: Text(
            syncFailed
                ? (latest?.lastError ?? 'Evidence queued; upload retry needed.')
                : (widget.controller.statusMessage ??
                    'Evidence hashed and queued for chain-of-custody upload.'),
          ),
        ),
      );

      setState(() {
        _pickedFile = null;
        _previewSha256 = null;
        _customNoteCtrl.clear();
      });
    } finally {
      if (mounted) {
        setState(() => _isUploading = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final queue = widget.controller.evidenceQueue;
    final picked = _pickedFile;
    final isImage = picked != null &&
        (picked.mimeType == 'image/jpeg' || picked.mimeType == 'image/png');

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Container(
          padding: const EdgeInsets.all(16),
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
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(
                      color: Colors.white.withValues(alpha: 0.16),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: const Icon(
                      Icons.verified_user,
                      color: EmoraPalette.crispWhite,
                      size: 22,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Upload Supporting Evidence',
                          style: EmoraTypography.display(
                            fontSize: 19,
                            fontWeight: FontWeight.w800,
                            color: EmoraPalette.crispWhite,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          'SHA-256 bit-integrity seal created at capture; non-official custody log.',
                          style: EmoraTypography.editorial(
                            fontSize: 12,
                            color: const Color(0xFFECF9F0),
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Wrap(
                spacing: 6,
                runSpacing: 6,
                children: ['JPEG', 'PNG', 'PDF', 'MP4'].map((fmt) {
                  return Container(
                    padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
                    decoration: BoxDecoration(
                      color: Colors.white.withValues(alpha: 0.18),
                      borderRadius: BorderRadius.circular(999),
                    ),
                    child: Text(
                      fmt,
                      style: EmoraTypography.ui(
                        fontSize: 10.5,
                        fontWeight: FontWeight.w700,
                        color: EmoraPalette.crispWhite,
                      ),
                    ),
                  );
                }).toList(),
              ),
            ],
          ),
        ),
        const SizedBox(height: 14),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  '1. Select File from Device',
                  style: EmoraTypography.ui(
                    fontSize: 13,
                    fontWeight: FontWeight.w800,
                    color: EmoraPalette.deepForest,
                  ),
                ),
                const SizedBox(height: 8),
                if (picked == null)
                  InkWell(
                    key: const Key('pick_evidence_file_button'),
                    onTap: _isPicking || _isUploading ? null : _pickFile,
                    borderRadius: BorderRadius.circular(14),
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 22),
                      decoration: BoxDecoration(
                        color: const Color(0xFFF8FAFC),
                        borderRadius: BorderRadius.circular(14),
                        border: Border.all(
                          color: _validationError != null
                              ? EmoraPalette.criticalCrimson
                              : const Color(0xFF94A3B8),
                          width: 1.5,
                        ),
                      ),
                      child: Column(
                        children: [
                          Container(
                            width: 48,
                            height: 48,
                            decoration: BoxDecoration(
                              color: const Color(0xFFECF9F0),
                              borderRadius: BorderRadius.circular(12),
                            ),
                            child: const Icon(
                              Icons.cloud_upload_outlined,
                              color: EmoraPalette.primaryGreen,
                              size: 26,
                            ),
                          ),
                          const SizedBox(height: 10),
                          Text(
                            _isPicking ? 'Opening file picker...' : 'Select Evidence File',
                            style: EmoraTypography.display(
                              fontSize: 16,
                              fontWeight: FontWeight.w700,
                              color: EmoraPalette.darkCommand,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            'Tap to choose a photo, video, or signed PDF (JPEG, PNG, PDF, MP4)',
                            textAlign: TextAlign.center,
                            style: EmoraTypography.editorial(
                              fontSize: 12,
                              color: const Color(0xFF526071),
                            ),
                          ),
                          const SizedBox(height: 12),
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                            decoration: BoxDecoration(
                              color: EmoraPalette.primaryGreen,
                              borderRadius: BorderRadius.circular(999),
                            ),
                            child: Text(
                              'Browse Files',
                              style: EmoraTypography.ui(
                                fontSize: 12.5,
                                fontWeight: FontWeight.w700,
                                color: EmoraPalette.crispWhite,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  )
                else
                  Container(
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: const Color(0xFFECF9F0),
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(color: EmoraPalette.primaryGreen, width: 1.4),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            ClipRRect(
                              borderRadius: BorderRadius.circular(10),
                              child: isImage
                                  ? Image.memory(
                                      Uint8List.fromList(picked.bytes),
                                      width: 54,
                                      height: 54,
                                      fit: BoxFit.cover,
                                      errorBuilder: (_, _, _) => _fileIconBadge(_formatBadge(picked.mimeType)),
                                    )
                                  : _fileIconBadge(_formatBadge(picked.mimeType)),
                            ),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    picked.filename,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: EmoraTypography.ui(
                                      fontSize: 13.5,
                                      fontWeight: FontWeight.w800,
                                      color: EmoraPalette.darkCommand,
                                    ),
                                  ),
                                  const SizedBox(height: 2),
                                  Text(
                                    '${_formatBadge(picked.mimeType)} • ${_formatSize(picked.bytes.length)}',
                                    style: EmoraTypography.data(
                                      fontSize: 11.5,
                                      fontWeight: FontWeight.w600,
                                      color: EmoraPalette.deepForest,
                                    ),
                                  ),
                                  if (_previewSha256 != null)
                                    Text(
                                      'SHA-256: ${_previewSha256!.substring(0, 16)}...',
                                      style: EmoraTypography.data(
                                        fontSize: 11,
                                        color: const Color(0xFF475569),
                                      ),
                                    ),
                                ],
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 10),
                        Row(
                          children: [
                            Expanded(
                              child: OutlinedButton.icon(
                                key: const Key('pick_evidence_file_button'),
                                onPressed: _isPicking || _isUploading ? null : _pickFile,
                                icon: const Icon(Icons.swap_horiz, size: 17),
                                label: const Text('Change File'),
                              ),
                            ),
                            const SizedBox(width: 8),
                            TextButton.icon(
                              onPressed: _isUploading
                                  ? null
                                  : () => setState(() {
                                        _pickedFile = null;
                                        _previewSha256 = null;
                                      }),
                              icon: const Icon(
                                Icons.close,
                                size: 17,
                                color: EmoraPalette.criticalCrimson,
                              ),
                              label: Text(
                                'Remove',
                                style: EmoraTypography.ui(
                                  fontSize: 12.5,
                                  fontWeight: FontWeight.w700,
                                  color: EmoraPalette.criticalCrimson,
                                ),
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                if (_validationError != null) ...[
                  const SizedBox(height: 8),
                  Text(
                    _validationError!,
                    key: const Key('evidence_validation_error'),
                    style: EmoraTypography.ui(
                      fontSize: 12,
                      fontWeight: FontWeight.w700,
                      color: EmoraPalette.criticalCrimson,
                    ),
                  ),
                ],
                const SizedBox(height: 16),
                Text(
                  '2. Select Evidence Description',
                  style: EmoraTypography.ui(
                    fontSize: 13,
                    fontWeight: FontWeight.w800,
                    color: EmoraPalette.deepForest,
                  ),
                ),
                const SizedBox(height: 8),
                DropdownButtonFormField<String>(
                  key: const Key('evidence_description_dropdown'),
                  initialValue: _selectedDescription,
                  isExpanded: true,
                  decoration: const InputDecoration(
                    labelText: 'Evidence Description',
                    border: OutlineInputBorder(),
                  ),
                  items: UploadEvidenceScreen.descriptionOptions
                      .map((opt) => DropdownMenuItem<String>(
                            value: opt,
                            child: Text(
                              opt,
                              overflow: TextOverflow.ellipsis,
                              style: EmoraTypography.editorial(fontSize: 13),
                            ),
                          ))
                      .toList(),
                  onChanged: _isUploading
                      ? null
                      : (v) {
                          if (v != null) {
                            setState(() => _selectedDescription = v);
                          }
                        },
                ),
                if (_selectedDescription == 'Other Supporting Field Evidence') ...[
                  const SizedBox(height: 12),
                  TextField(
                    key: const Key('evidence_custom_note_field'),
                    controller: _customNoteCtrl,
                    decoration: const InputDecoration(
                      labelText: 'Custom Evidence Note (Optional)',
                      border: OutlineInputBorder(),
                    ),
                  ),
                ],
                const SizedBox(height: 16),
                ElevatedButton.icon(
                  key: const Key('queue_evidence_button'),
                  onPressed: _isUploading ? null : _submitUpload,
                  icon: _isUploading
                      ? const SizedBox(
                          width: 18,
                          height: 18,
                          child: CircularProgressIndicator(
                            strokeWidth: 2.2,
                            color: EmoraPalette.crispWhite,
                          ),
                        )
                      : const Icon(Icons.fingerprint),
                  label: Text(
                    _isUploading
                        ? 'Uploading & Sealing Evidence...'
                        : 'Upload & Verify Evidence (SHA-256)',
                  ),
                ),
              ],
            ),
          ),
        ),
        if (queue.isNotEmpty) ...[
          const SizedBox(height: 14),
          Text(
            'Evidence Custody Queue (${queue.length})',
            style: EmoraTypography.display(
              fontSize: 16,
              fontWeight: FontWeight.w700,
              color: EmoraPalette.darkCommand,
            ),
          ),
          const SizedBox(height: 6),
          ...queue.map((e) {
            final statusColor = switch (e.syncState) {
              SyncState.synced => EmoraPalette.primaryGreen,
              SyncState.failed => EmoraPalette.criticalCrimson,
              _ => EmoraPalette.advisoryGold,
            };
            return Card(
              child: ListTile(
                leading: const Icon(Icons.attach_file, color: EmoraPalette.primaryGreen),
                title: Text(
                  e.description,
                  style: EmoraTypography.editorial(
                    fontSize: 13,
                    fontWeight: FontWeight.w600,
                    color: EmoraPalette.darkCommand,
                  ),
                ),
                subtitle: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const SizedBox(height: 2),
                    Text(
                      '${e.filename} (${_formatSize(e.sizeBytes)}) • SHA-256: ${e.sha256Hash.substring(0, 16)}...',
                      style: EmoraTypography.data(
                        fontSize: 11,
                        color: const Color(0xFF475569),
                      ),
                    ),
                    if (e.lastError != null && e.lastError!.isNotEmpty) ...[
                      const SizedBox(height: 2),
                      Text(
                        e.lastError!,
                        style: EmoraTypography.ui(
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          color: EmoraPalette.criticalCrimson,
                        ),
                      ),
                    ],
                    const SizedBox(height: 5),
                    LinearProgressIndicator(value: e.progress),
                  ],
                ),
                trailing: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                  decoration: BoxDecoration(
                    color: statusColor.withAlpha(25),
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: Text(
                    e.syncState.name.toUpperCase(),
                    style: EmoraTypography.ui(
                      fontSize: 10,
                      fontWeight: FontWeight.w800,
                      color: statusColor,
                    ),
                  ),
                ),
              ),
            );
          }),
        ],
      ],
    );
  }

  Widget _fileIconBadge(String format) {
    return Container(
      width: 54,
      height: 54,
      decoration: BoxDecoration(
        color: EmoraPalette.primaryGreen,
        borderRadius: BorderRadius.circular(10),
      ),
      alignment: Alignment.center,
      child: Text(
        format,
        style: EmoraTypography.ui(
          fontSize: 12,
          fontWeight: FontWeight.w800,
          color: EmoraPalette.crispWhite,
        ),
      ),
    );
  }
}
