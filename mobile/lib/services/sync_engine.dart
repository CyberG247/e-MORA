import '../models/field_models.dart';
import 'emora_api_client.dart';
import 'offline_queue_repository.dart';

class SyncSummary {
  const SyncSummary({
    required this.observationsSynced,
    required this.incidentsSynced,
    required this.evidenceUploaded,
    required this.failures,
    this.resultsSynced = 0,
  });

  final int observationsSynced;
  final int incidentsSynced;
  final int evidenceUploaded;
  final int failures;
  final int resultsSynced;
}

class SyncEngine {
  SyncEngine({
    required OfflineQueueRepository repository,
    required EmoraApiClient apiClient,
  })  : _repo = repository,
        _api = apiClient;

  final OfflineQueueRepository _repo;
  final EmoraApiClient _api;

  Future<SyncSummary> synchronize(String token) async {
    var obsSynced = 0;
    var incSynced = 0;
    var evUploaded = 0;
    var failures = 0;

    final pendingObs = _repo.observations
        .where((o) => o.syncState != SyncState.synced)
        .toList();
    if (pendingObs.isNotEmpty) {
      try {
        final data = await _api.syncBatch(
          token: token,
          entityType: 'observations',
          items: pendingObs.map((e) => e.toApiPayload()).toList(),
        );
        final results = (data['results'] ?? []) as List<dynamic>;
        for (final r in results) {
          final map = r as Map<String, dynamic>;
          final uuid = map['client_uuid'] as String;
          final existing =
              pendingObs.where((o) => o.clientUuid == uuid).firstOrNull;
          if (existing != null) {
            await _repo.updateObservation(existing.withSyncUpdate(
              syncState: SyncState.synced,
              serverPublicId: map['public_id'] as String?,
              lastError: null,
            ));
            obsSynced++;
          }
        }
      } catch (e) {
        failures++;
        for (final obs in pendingObs) {
          await _repo.updateObservation(obs.withSyncUpdate(
            syncState: SyncState.failed,
            retryCount: obs.retryCount + 1,
            lastError: e.toString(),
          ));
        }
      }
    }

    final pendingInc =
        _repo.incidents.where((i) => i.syncState != SyncState.synced).toList();
    if (pendingInc.isNotEmpty) {
      try {
        final data = await _api.syncBatch(
          token: token,
          entityType: 'incidents',
          items: pendingInc.map((e) => e.toApiPayload()).toList(),
        );
        final results = (data['results'] ?? []) as List<dynamic>;
        for (final r in results) {
          final map = r as Map<String, dynamic>;
          final uuid = map['client_uuid'] as String;
          final existing =
              pendingInc.where((i) => i.clientUuid == uuid).firstOrNull;
          if (existing != null) {
            await _repo.updateIncident(existing.withSyncUpdate(
              syncState: SyncState.synced,
              referenceCode: map['reference_code'] as String?,
              lastError: null,
            ));
            incSynced++;
          }
        }
      } catch (e) {
        failures++;
        for (final inc in pendingInc) {
          await _repo.updateIncident(inc.withSyncUpdate(
            syncState: SyncState.failed,
            retryCount: inc.retryCount + 1,
            lastError: e.toString(),
          ));
        }
      }
    }

    final pendingEv = _repo.evidenceQueue
        .where((e) => e.syncState != SyncState.synced)
        .toList();
    for (final ev in pendingEv) {
      try {
        _repo.updateEvidence(
            ev.withProgress(syncState: SyncState.syncing, progress: 0.5));
        await _api.uploadEvidence(token: token, evidence: ev);
        _repo.updateEvidence(
            ev.withProgress(syncState: SyncState.synced, progress: 1.0));
        evUploaded++;
      } catch (e) {
        failures++;
        _repo.updateEvidence(ev.withProgress(
          syncState: SyncState.failed,
          progress: 0.0,
          lastError: e.toString(),
        ));
      }
    }

    var resultsSynced = 0;
    final pendingResults = _repo.resultSubmissions
        .where((r) => r.syncState != SyncState.synced)
        .toList();
    for (final sub in pendingResults) {
      try {
        final serverRow = await _api.submitResultDocument(
          token: token,
          submission: sub,
        );
        final discrepancy = (serverRow['discrepancy_flag'] ?? 0) == 1 ||
            serverRow['discrepancy_flag'] == true;
        await _repo.updateResultSubmission(sub.copyWith(
          syncState: SyncState.synced,
          discrepancyFlag: discrepancy,
          discrepancyNotes: serverRow['discrepancy_notes'] as String?,
        ));
        resultsSynced++;
      } catch (e) {
        failures++;
        await _repo.updateResultSubmission(sub.copyWith(
          syncState: SyncState.failed,
          discrepancyNotes: e.toString(),
        ));
      }
    }

    return SyncSummary(
      observationsSynced: obsSynced,
      incidentsSynced: incSynced,
      evidenceUploaded: evUploaded,
      failures: failures,
      resultsSynced: resultsSynced,
    );
  }
}
