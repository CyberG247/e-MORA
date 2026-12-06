import 'package:flutter/foundation.dart';
import 'package:uuid/uuid.dart';

import '../models/field_models.dart';
import '../services/emora_api_client.dart';
import '../services/encryption_service.dart';
import '../services/offline_queue_repository.dart';
import '../services/sync_engine.dart';

class AppController extends ChangeNotifier {
  AppController({
    required OfflineQueueRepository repository,
    required EmoraApiClient apiClient,
    bool offlineModeDefault = false,
    this.enableLivePolling = false,
  })  : _repo = repository,
        _api = apiClient,
        _sync = SyncEngine(repository: repository, apiClient: apiClient),
        isOnline = !offlineModeDefault;

  final OfflineQueueRepository _repo;
  final EmoraApiClient _api;
  final SyncEngine _sync;
  final Uuid _uuid = const Uuid();
  final bool enableLivePolling;

  bool isOnline;
  bool isBusy = false;
  String? statusMessage;
  ObserverAssignment? assignment;
  List<ForumMessage> forumMessages = [];
  bool forumCanPost = true;
  List<Map<String, dynamic>> myEmergencyAlerts = [];
  List<PollingChecklistItem> checklistItems = _defaultChecklist();

  static List<PollingChecklistItem> _defaultChecklist() => const [
        PollingChecklistItem(
          key: 'arrival_setup',
          scheduledTime: '07:30 WAT',
          title: 'Agent Check-In & Perimeter Verification',
          description: 'Confirm safe observation position outside INEC restricted table.',
        ),
        PollingChecklistItem(
          key: 'materials_arrival',
          scheduledTime: '08:00 WAT',
          title: 'Materials & BVAS Arrival Check',
          description: 'Verify INEC personnel, BVAS devices, and ballot boxes arrived calmly.',
        ),
        PollingChecklistItem(
          key: 'voting_commenced',
          scheduledTime: '08:30 WAT',
          title: 'Accreditation & Voting Commenced',
          description: 'Record official start time of accreditation and voter queue order.',
        ),
        PollingChecklistItem(
          key: 'midday_check',
          scheduledTime: '12:00 WAT',
          title: 'Midday Queue & Security Update',
          description: 'Confirm calm process, accessibility support, and BVAS uptime.',
        ),
        PollingChecklistItem(
          key: 'voting_closed',
          scheduledTime: '14:30 WAT',
          title: 'Close of Poll & Queue Cutoff',
          description: 'Confirm orderly voting close with last eligible voters attended.',
        ),
        PollingChecklistItem(
          key: 'counting_done',
          scheduledTime: '16:00 WAT',
          title: 'Counting Completed & Form EC8A Ready',
          description: 'Observe public sorting/counting and submit non-official EC8A log.',
        ),
      ];

  static bool get _isRemoteWebHost =>
      kIsWeb &&
      (Uri.base.scheme == 'http' || Uri.base.scheme == 'https') &&
      Uri.base.host != 'localhost' &&
      Uri.base.host != '127.0.0.1';

  static bool _isLoopbackUrl(String url) =>
      url.contains('10.0.2.2') ||
      url.contains('127.0.0.1') ||
      url.contains('localhost');

  String get serverBaseUrl => _api.baseUrl;
  Future<void> updateServerBaseUrl(String url, {bool notifyStatus = true}) async {
    var resolved = url.trim();
    if (_isRemoteWebHost && _isLoopbackUrl(resolved)) {
      resolved = Uri.base.origin;
    } else if (kIsWeb && resolved.contains('10.0.2.2')) {
      resolved = resolved.replaceAll('10.0.2.2', '127.0.0.1');
    }
    _api.updateBaseUrl(resolved);
    await _repo.saveServerUrl(_api.baseUrl);
    if (notifyStatus) {
      statusMessage = 'Server URL updated to ${_api.baseUrl}';
      notifyListeners();
    }
  }

  Future<String> testServerConnection() async {
    try {
      final data = await _api.checkHealth();
      final geo = data['geography'] as Map<String, dynamic>?;
      final lgas = geo?['lgas'] ?? 27;
      final wards = geo?['wards'] ?? 287;
      final pus = geo?['polling_units'] ?? 4509;
      return 'Connected to E-Mora Server ($lgas LGAs, $wards Wards, $pus PUs)';
    } catch (e) {
      return 'Connection failed (${_api.baseUrl}): $e';
    }
  }

  Future<void> hydrateFromVault() async {
    final savedUrl = _repo.savedServerUrl;
    if (savedUrl != null && savedUrl.isNotEmpty) {
      if (_isRemoteWebHost && _isLoopbackUrl(savedUrl)) {
        _api.updateBaseUrl(Uri.base.origin);
        await _repo.saveServerUrl(_api.baseUrl);
      } else if (kIsWeb && savedUrl.contains('10.0.2.2')) {
        await _repo.saveServerUrl(_api.baseUrl);
      } else {
        _api.updateBaseUrl(savedUrl);
      }
    }
    final doneKeys = _repo.completedChecklistKeys;
    if (doneKeys.isNotEmpty) {
      checklistItems = checklistItems
          .map((item) => doneKeys.contains(item.key)
              ? item.copyWith(completed: true)
              : item)
          .toList();
    }
    if (isAuthenticated && isOnline) {
      try {
        assignment = await _api.fetchMyAssignment(session!.token);
        final remoteNotices = await _api.fetchAnnouncements(session!.token);
        if (remoteNotices.isNotEmpty) {
          notifications = remoteNotices;
        }
        await loadMyEmergencyAlerts();
      } catch (_) {}
    }
    notifyListeners();
  }

  Future<void> loadMyEmergencyAlerts() async {
    if (!isAuthenticated || !isOnline) return;
    try {
      myEmergencyAlerts = await _api.fetchMyEmergencyAlerts(session!.token);
      notifyListeners();
    } catch (_) {}
  }

  int get completedChecklistCount =>
      checklistItems.where((c) => c.completed).length;
  List<AppNotification> notifications = [
    AppNotification(
      id: 'welcome-1',
      title: 'E-Mora Field Briefing',
      body: 'All field observations remain internal and non-official. Never interfere with INEC officials.',
      severity: 'info',
      receivedAt: nullFallbackDate,
    ),
  ];

  static final DateTime nullFallbackDate = DateTime(2026, 12, 4, 8, 0);

  ObserverSession? get session => _repo.session;
  bool get isAuthenticated => session != null && !session!.isExpired;
  List<LocalObservation> get observations => _repo.observations;
  List<LocalIncident> get incidents => _repo.incidents;
  List<PendingEvidenceUpload> get evidenceQueue => _repo.evidenceQueue;
  List<LocalResultSubmission> get resultSubmissions => _repo.resultSubmissions;

  int get pendingQueueCount =>
      observations.where((o) => o.syncState != SyncState.synced).length +
      incidents.where((i) => i.syncState != SyncState.synced).length +
      evidenceQueue.where((e) => e.syncState != SyncState.synced).length +
      resultSubmissions.where((r) => r.syncState != SyncState.synced).length;

  Future<bool> login({
    required String email,
    required String password,
    String? mfaCode,
  }) async {
    if (_isRemoteWebHost && _isLoopbackUrl(_api.baseUrl)) {
      _api.updateBaseUrl(Uri.base.origin);
      await _repo.saveServerUrl(_api.baseUrl);
    } else if (kIsWeb && _api.baseUrl.contains('10.0.2.2')) {
      _api.updateBaseUrl(_api.baseUrl.replaceAll('10.0.2.2', '127.0.0.1'));
      await _repo.saveServerUrl(_api.baseUrl);
    }
    isBusy = true;
    statusMessage = null;
    notifyListeners();

    try {
      final session = await _api.login(
        email: email,
        password: password,
        mfaCode: mfaCode,
      );
      await _repo.saveSession(session);
      try {
        assignment = await _api.fetchMyAssignment(session.token);
        final remoteNotices = await _api.fetchAnnouncements(session.token);
        if (remoteNotices.isNotEmpty) {
          notifications = remoteNotices;
        }
      } catch (_) {
        assignment ??= const ObserverAssignment(
          observerCode: 'EMR-JG-0001',
          stateName: 'Jigawa State',
          lgaName: 'Dutse',
          wardName: 'Dutse Central',
          pollingUnitName: 'Dutse Central Sample Observation Point 1',
          trainingStatus: 'completed',
          operationalStatus: 'active',
        );
      }
      isBusy = false;
      notifyListeners();
      return true;
    } catch (e) {
      statusMessage = e.toString();
      isBusy = false;
      notifyListeners();
      return false;
    }
  }

  Future<void> submitObservation({
    required String category,
    required String urgency,
    required String description,
    required bool locationConsentGranted,
    double? latitude,
    double? longitude,
  }) async {
    final item = LocalObservation(
      clientUuid: _uuid.v4(),
      category: category,
      urgency: urgency,
      description: description,
      originalCapturedAt: DateTime.now().toUtc(),
      assignedLocationLabel: assignment != null
          ? '${assignment!.lgaName} / ${assignment!.wardName}'
          : 'Assigned Location',
      locationConsentGranted: locationConsentGranted,
      latitude: locationConsentGranted ? latitude : null,
      longitude: locationConsentGranted ? longitude : null,
    );

    await _repo.enqueueObservation(item);
    statusMessage = 'Observation encrypted and saved locally.';
    notifyListeners();

    if (isOnline && isAuthenticated) {
      await syncNow();
    }
  }

  Future<void> submitIncident({
    required int categoryId,
    required String categoryLabel,
    required String title,
    required String description,
    required String severity,
    required int peopleAffected,
    required bool immediateSafetyConcern,
    String? requestedResponse,
    required bool locationConsentGranted,
    double? latitude,
    double? longitude,
  }) async {
    final item = LocalIncident(
      clientUuid: _uuid.v4(),
      incidentCategoryId: categoryId,
      categoryLabel: categoryLabel,
      title: title,
      description: description,
      severity: severity,
      originalReportedAt: DateTime.now().toUtc(),
      assignedLocationLabel: assignment != null
          ? '${assignment!.lgaName} / ${assignment!.wardName}'
          : 'Assigned Location',
      peopleAffectedAggregate: peopleAffected,
      immediateSafetyConcern: immediateSafetyConcern,
      requestedResponse: requestedResponse,
      locationConsentGranted: locationConsentGranted,
      latitude: locationConsentGranted ? latitude : null,
      longitude: locationConsentGranted ? longitude : null,
    );

    await _repo.enqueueIncident(item);
    statusMessage = 'Incident encrypted and queued for control room.';
    notifyListeners();

    if (isOnline && isAuthenticated) {
      await syncNow();
    }
  }

  Future<Map<String, dynamic>?> triggerEmergencySos({
    required String emergencyType,
    required String emergencyLabel,
    String? description,
    required bool locationConsentGranted,
    double? latitude,
    double? longitude,
  }) async {
    final clientUuid = _uuid.v4();
    final safeDesc = (description != null && description.trim().isNotEmpty)
        ? description.trim()
        : 'URGENT SOS: Polling agent reported $emergencyLabel.';

    if (isOnline && isAuthenticated) {
      isBusy = true;
      notifyListeners();
      try {
        final data = await _api.triggerEmergencyAlert(
          token: session!.token,
          clientUuid: clientUuid,
          emergencyType: emergencyType,
          description: safeDesc,
          locationConsentGranted: locationConsentGranted,
          latitude: latitude,
          longitude: longitude,
        );
        statusMessage =
            'EMERGENCY SOS SENT! Control Room priority alarm triggered.';
        isBusy = false;
        notifyListeners();
        return data;
      } catch (_) {
        isBusy = false;
      }
    }

    final fallbackItem = LocalIncident(
      clientUuid: clientUuid,
      incidentCategoryId: 1,
      categoryLabel: 'Emergency SOS',
      title: '[EMERGENCY SOS] $emergencyLabel',
      description: safeDesc,
      severity: 'critical',
      originalReportedAt: DateTime.now().toUtc(),
      assignedLocationLabel: assignment != null
          ? '${assignment!.lgaName} / ${assignment!.wardName}'
          : 'Assigned Location',
      peopleAffectedAggregate: 0,
      immediateSafetyConcern: true,
      requestedResponse:
          'Immediate Control Room priority escalation and observer safety check.',
      locationConsentGranted: locationConsentGranted,
      latitude: locationConsentGranted ? latitude : null,
      longitude: locationConsentGranted ? longitude : null,
    );

    await _repo.enqueueIncident(fallbackItem);
    statusMessage =
        'Offline: Emergency SOS encrypted locally and queued for priority sync.';
    notifyListeners();
    return null;
  }

  Future<void> queueEvidence({
    required String filename,
    required String mimeType,
    required List<int> bytes,
    required String description,
  }) async {
    final item = PendingEvidenceUpload(
      clientUuid: _uuid.v4(),
      filename: filename,
      mimeType: mimeType,
      sha256Hash: EncryptionService.computeSha256(bytes),
      sizeBytes: bytes.length,
      description: description,
      capturedAt: DateTime.now().toUtc(),
      bytes: bytes,
    );
    await _repo.enqueueEvidence(item);
    statusMessage = 'Evidence hashed (SHA-256) and queued for upload.';
    notifyListeners();

    if (isOnline && isAuthenticated) {
      await syncNow();
    }
  }

  Future<SyncSummary?> syncNow() async {
    if (!isAuthenticated) return null;
    isBusy = true;
    notifyListeners();

    final summary = await _sync.synchronize(session!.token);
    statusMessage =
        'Synced ${summary.observationsSynced} obs, ${summary.incidentsSynced} incidents, ${summary.evidenceUploaded} files, ${summary.resultsSynced} EC8A (${summary.failures} failed).';
    isBusy = false;
    notifyListeners();
    return summary;
  }

  void toggleConnectivity(bool online) {
    isOnline = online;
    notifyListeners();
  }

  Future<void> toggleChecklistItem(String key) async {
    final idx = checklistItems.indexWhere((c) => c.key == key);
    if (idx == -1) return;
    final current = checklistItems[idx];
    final nextState = !current.completed;
    final updated = List<PollingChecklistItem>.from(checklistItems);
    updated[idx] = current.copyWith(
      completed: nextState,
      completedAt: nextState ? DateTime.now().toUtc() : null,
    );
    checklistItems = updated;
    await _repo.saveCompletedChecklistKeys(
      checklistItems.where((c) => c.completed).map((c) => c.key).toSet(),
    );
    notifyListeners();

    if (nextState) {
      await submitObservation(
        category: 'checklist_milestone',
        urgency: 'low',
        description:
            '[Checklist ${current.scheduledTime}] ${current.title}: ${current.description}',
        locationConsentGranted: false,
      );
    }
  }

  Future<bool> submitResultSheet({
    required String electionType,
    required int accreditedVotersObserved,
    required int apcVotes,
    required int pdpVotes,
    required int adcVotes,
    required int ndcVotes,
    required int nnppVotes,
    required int apmVotes,
    required int accordVotes,
  }) async {
    final puId = assignment?.pollingUnitId ?? 10;
    var item = LocalResultSubmission(
      clientUuid: _uuid.v4(),
      pollingUnitId: puId,
      electionType: electionType,
      accreditedVotersObserved: accreditedVotersObserved,
      apcVotes: apcVotes,
      pdpVotes: pdpVotes,
      adcVotes: adcVotes,
      ndcVotes: ndcVotes,
      nnppVotes: nnppVotes,
      apmVotes: apmVotes,
      accordVotes: accordVotes,
      submittedAt: DateTime.now().toUtc(),
      syncState: SyncState.queued,
    );
    await _repo.enqueueResultSubmission(item);

    if (isOnline && isAuthenticated) {
      isBusy = true;
      notifyListeners();
      try {
        final serverRow = await _api.submitResultDocument(
          token: session!.token,
          submission: item,
        );
        final discrepancy = (serverRow['discrepancy_flag'] ?? 0) == 1 ||
            serverRow['discrepancy_flag'] == true;
        item = item.copyWith(
          syncState: SyncState.synced,
          discrepancyFlag: discrepancy,
          discrepancyNotes: serverRow['discrepancy_notes'] as String?,
        );
        await _repo.updateResultSubmission(item);
        statusMessage = discrepancy
            ? 'Result Sheet synced — Discrepancy flagged for human Control Room review.'
            : 'Internal Non-Official Result Sheet (Form EC8A) synced cleanly.';
        isBusy = false;
        notifyListeners();
        return true;
      } catch (_) {
        isBusy = false;
      }
    }

    statusMessage = 'Offline: Result Sheet queued locally for Control Room review.';
    notifyListeners();
    return false;
  }

  Future<void> loadForumMessages({String? topic}) async {
    if (!isAuthenticated) return;
    try {
      final data = await _api.fetchForumMessages(session!.token, topic: topic);
      forumCanPost = (data['can_post'] ?? true) as bool;
      final list = (data['messages'] ?? []) as List<dynamic>;
      forumMessages = list
          .map((item) => ForumMessage.fromJson(item as Map<String, dynamic>))
          .toList();
      notifyListeners();
    } catch (e) {
      statusMessage = 'Unable to load group forum: $e';
      notifyListeners();
    }
  }

  Future<bool> sendForumMessage({
    required String body,
    String topic = 'general',
    int? replyToMessageId,
  }) async {
    if (!isAuthenticated || body.trim().isEmpty) return false;
    try {
      final msg = await _api.postForumMessage(
        token: session!.token,
        body: body.trim(),
        topic: topic,
        replyToMessageId: replyToMessageId,
      );
      forumMessages = [...forumMessages, msg];
      statusMessage = 'Message sent to Jigawa Polling Agents Forum.';
      notifyListeners();
      return true;
    } catch (e) {
      statusMessage = e.toString();
      notifyListeners();
      return false;
    }
  }

  Future<void> secureLogout() async {
    final token = session?.token;
    if (token != null && isOnline) {
      try {
        await _api.logout(token);
      } catch (_) {}
    }
    await _repo.clearAll();
    assignment = null;
    myEmergencyAlerts = [];
    checklistItems = _defaultChecklist();
    statusMessage = 'Session terminated and local encrypted cache wiped.';
    notifyListeners();
  }
}
