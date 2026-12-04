import 'dart:convert';

import 'package:emora_field/models/field_models.dart';
import 'package:emora_field/services/encryption_service.dart';
import 'package:emora_field/services/offline_queue_repository.dart';
import 'package:emora_field/services/secure_key_store.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('offline queue encrypts payload with AES-256, prevents duplicates, and wipes on clearAll', () async {
    final keyStore = InMemoryKeyStore();
    final repo = OfflineQueueRepository(
      keyStore: keyStore,
      useDiskPersistence: false,
    );

    final capturedAt = DateTime.utc(2026, 12, 4, 9, 30);
    final obs = LocalObservation(
      clientUuid: '11111111-1111-4111-8111-111111111111',
      category: 'opening_time',
      urgency: 'medium',
      description: 'Sensitive observation text must not appear in ciphertext',
      originalCapturedAt: capturedAt,
      assignedLocationLabel: 'Dutse / Dutse Central',
    );

    expect(await repo.enqueueObservation(obs), isTrue);
    // Duplicate clientUuid must be rejected
    expect(await repo.enqueueObservation(obs), isFalse);
    expect(repo.observations.length, 1);

    // Ciphertext must not leak plaintext
    expect(repo.lastCiphertextSnapshot, isNotNull);
    expect(repo.lastCiphertextSnapshot!.contains('Sensitive observation'), isFalse);

    // Reload into fresh repository instance using same KeyStore
    final reloaded = OfflineQueueRepository(
      keyStore: keyStore,
      useDiskPersistence: false,
    );
    await reloaded.load();
    expect(reloaded.observations.length, 1);
    expect(reloaded.observations.first.description, obs.description);
    expect(reloaded.observations.first.originalCapturedAt, capturedAt);

    // SHA-256 pre-hash verification
    final hash = EncryptionService.computeSha256(utf8.encode('emora-evidence'));
    expect(hash.length, 64);

    // Secure wipe clears memory and key store
    await reloaded.clearAll();
    expect(reloaded.observations, isEmpty);
    expect(await keyStore.read('emora_aes256_key'), isNull);
  });
}
