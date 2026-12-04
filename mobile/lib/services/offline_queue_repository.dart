import 'dart:convert';
import 'dart:io';

import 'package:path_provider/path_provider.dart';

import '../models/field_models.dart';
import 'encryption_service.dart';
import 'secure_key_store.dart';

class OfflineQueueRepository {
  OfflineQueueRepository({
    required this.keyStore,
    EncryptionService? encryption,
    this.useDiskPersistence = true,
  }) : _encryption = encryption ?? EncryptionService();

  static const _masterKeyName = 'emora_aes256_key';
  static const _vaultKeyName = 'emora_encrypted_vault_payload';

  final SecureKeyStore keyStore;
  final EncryptionService _encryption;
  final bool useDiskPersistence;

  final List<LocalObservation> _observations = [];
  final List<LocalIncident> _incidents = [];
  final List<PendingEvidenceUpload> _evidenceQueue = [];
  ObserverSession? _session;

  String? lastCiphertextSnapshot;

  List<LocalObservation> get observations => List.unmodifiable(_observations);
  List<LocalIncident> get incidents => List.unmodifiable(_incidents);
  List<PendingEvidenceUpload> get evidenceQueue =>
      List.unmodifiable(_evidenceQueue);
  ObserverSession? get session => _session;

  Future<String> _getOrCreateKey() async {
    final existing = await keyStore.read(_masterKeyName);
    if (existing != null && existing.isNotEmpty) {
      return existing;
    }
    final created = EncryptionService.generateBase64Key();
    await keyStore.write(_masterKeyName, created);
    return created;
  }

  Future<void> saveSession(ObserverSession session) async {
    _session = session;
    await _persist();
  }

  Future<bool> enqueueObservation(LocalObservation observation) async {
    final exists =
        _observations.any((o) => o.clientUuid == observation.clientUuid);
    if (exists) {
      return false; // Duplicate submission prevented by clientUuid
    }
    _observations.insert(0, observation);
    await _persist();
    return true;
  }

  Future<bool> enqueueIncident(LocalIncident incident) async {
    final exists = _incidents.any((i) => i.clientUuid == incident.clientUuid);
    if (exists) {
      return false;
    }
    _incidents.insert(0, incident);
    await _persist();
    return true;
  }

  Future<void> updateObservation(LocalObservation updated) async {
    final idx =
        _observations.indexWhere((o) => o.clientUuid == updated.clientUuid);
    if (idx != -1) {
      _observations[idx] = updated;
      await _persist();
    }
  }

  Future<void> updateIncident(LocalIncident updated) async {
    final idx = _incidents.indexWhere((i) => i.clientUuid == updated.clientUuid);
    if (idx != -1) {
      _incidents[idx] = updated;
      await _persist();
    }
  }

  Future<void> enqueueEvidence(PendingEvidenceUpload item) async {
    if (_evidenceQueue.any((e) => e.clientUuid == item.clientUuid)) {
      return;
    }
    _evidenceQueue.insert(0, item);
  }

  void updateEvidence(PendingEvidenceUpload updated) {
    final idx =
        _evidenceQueue.indexWhere((e) => e.clientUuid == updated.clientUuid);
    if (idx != -1) {
      _evidenceQueue[idx] = updated;
    }
  }

  Future<void> load() async {
    String? ciphertext;
    if (useDiskPersistence) {
      try {
        final dir = await getApplicationDocumentsDirectory();
        final file = File('${dir.path}/emora_vault.enc');
        if (await file.exists()) {
          ciphertext = await file.readAsString();
        }
      } catch (_) {
        ciphertext = await keyStore.read(_vaultKeyName);
      }
    } else {
      ciphertext = await keyStore.read(_vaultKeyName);
    }

    if (ciphertext == null || ciphertext.isEmpty) {
      return;
    }

    final key = await keyStore.read(_masterKeyName);
    if (key == null) {
      return;
    }

    lastCiphertextSnapshot = ciphertext;
    final jsonStr = _encryption.decryptString(ciphertext, key);
    final decoded = jsonDecode(jsonStr) as Map<String, dynamic>;

    _observations
      ..clear()
      ..addAll(((decoded['observations'] ?? []) as List<dynamic>)
          .map((e) => LocalObservation.fromJson(e as Map<String, dynamic>)));

    _incidents
      ..clear()
      ..addAll(((decoded['incidents'] ?? []) as List<dynamic>)
          .map((e) => LocalIncident.fromJson(e as Map<String, dynamic>)));

    if (decoded['session'] != null) {
      _session =
          ObserverSession.fromJson(decoded['session'] as Map<String, dynamic>);
    }
  }

  Future<void> clearAll() async {
    _observations.clear();
    _incidents.clear();
    _evidenceQueue.clear();
    _session = null;
    lastCiphertextSnapshot = null;

    if (useDiskPersistence) {
      try {
        final dir = await getApplicationDocumentsDirectory();
        final file = File('${dir.path}/emora_vault.enc');
        if (await file.exists()) {
          await file.delete();
        }
      } catch (_) {}
    }

    await keyStore.deleteAll();
  }

  Future<void> _persist() async {
    final key = await _getOrCreateKey();
    final plaintext = jsonEncode({
      'session': _session?.toJson(),
      'observations': _observations.map((e) => e.toJson()).toList(),
      'incidents': _incidents.map((e) => e.toJson()).toList(),
    });
    final encrypted = _encryption.encryptString(plaintext, key);
    lastCiphertextSnapshot = encrypted;

    if (useDiskPersistence) {
      try {
        final dir = await getApplicationDocumentsDirectory();
        final file = File('${dir.path}/emora_vault.enc');
        await file.writeAsString(encrypted, flush: true);
        return;
      } catch (_) {
        // Fallback to secure key store if platform path provider is unavailable.
      }
    }
    await keyStore.write(_vaultKeyName, encrypted);
  }
}
