import 'dart:convert';

import 'package:emora_field/models/field_models.dart';
import 'package:emora_field/services/emora_api_client.dart';
import 'package:emora_field/services/offline_queue_repository.dart';
import 'package:emora_field/services/secure_key_store.dart';
import 'package:emora_field/services/sync_engine.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

void main() {
  test('sync engine handles offline failure retry count and recovers cleanly on reconnect', () async {
    final repo = OfflineQueueRepository(
      keyStore: InMemoryKeyStore(),
      useDiskPersistence: false,
    );

    final obs = LocalObservation(
      clientUuid: '22222222-2222-4222-8222-222222222222',
      category: 'queue_status',
      urgency: 'low',
      description: 'Queue moving smoothly at Dutse Central sample PU.',
      originalCapturedAt: DateTime.utc(2026, 12, 4, 10, 0),
      assignedLocationLabel: 'Dutse / Dutse Central',
    );
    await repo.enqueueObservation(obs);

    // 1. Offline failure increments retryCount without altering original timestamp/description
    final offlineClient = EmoraApiClient(
      baseUrl: 'https://emora.example.ng',
      httpClient: MockClient((_) async => http.Response('Network down', 503)),
    );
    final offlineEngine = SyncEngine(repository: repo, apiClient: offlineClient);
    final failSummary = await offlineEngine.synchronize('test-token');

    expect(failSummary.failures, 1);
    expect(repo.observations.first.syncState, SyncState.failed);
    expect(repo.observations.first.retryCount, 1);
    expect(repo.observations.first.description, obs.description);

    // 2. Reconnect succeeds and marks synced
    final onlineClient = EmoraApiClient(
      baseUrl: 'https://emora.example.ng',
      httpClient: MockClient((req) async {
        expect(req.url.path, '/api/v1/sync/batch');
        return http.Response(
          jsonEncode({
            'data': {
              'results': [
                {
                  'client_uuid': obs.clientUuid,
                  'public_id': 'srv-obs-1',
                  'status': 'accepted',
                }
              ]
            }
          }),
          200,
        );
      }),
    );
    final onlineEngine = SyncEngine(repository: repo, apiClient: onlineClient);
    final okSummary = await onlineEngine.synchronize('test-token');

    expect(okSummary.observationsSynced, 1);
    expect(okSummary.failures, 0);
    expect(repo.observations.first.syncState, SyncState.synced);
    expect(repo.observations.first.serverPublicId, 'srv-obs-1');
  });
}
