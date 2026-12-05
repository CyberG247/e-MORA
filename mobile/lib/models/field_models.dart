class ObserverSession {
  const ObserverSession({
    required this.token,
    required this.userPublicId,
    required this.name,
    required this.email,
    required this.expiresAt,
    this.assignedStateId,
    this.assignedLgaId,
    this.assignedWardId,
    this.observerCode,
  });

  final String token;
  final String userPublicId;
  final String name;
  final String email;
  final DateTime expiresAt;
  final int? assignedStateId;
  final int? assignedLgaId;
  final int? assignedWardId;
  final String? observerCode;

  bool get isExpired => DateTime.now().isAfter(expiresAt);

  Map<String, dynamic> toJson() => {
        'token': token,
        'user_public_id': userPublicId,
        'name': name,
        'email': email,
        'expires_at': expiresAt.toIso8601String(),
        'assigned_state_id': assignedStateId,
        'assigned_lga_id': assignedLgaId,
        'assigned_ward_id': assignedWardId,
        'observer_code': observerCode,
      };

  factory ObserverSession.fromJson(Map<String, dynamic> json) => ObserverSession(
        token: json['token'] as String,
        userPublicId: json['user_public_id'] as String,
        name: json['name'] as String,
        email: json['email'] as String,
        expiresAt: DateTime.parse(json['expires_at'] as String),
        assignedStateId: json['assigned_state_id'] as int?,
        assignedLgaId: json['assigned_lga_id'] as int?,
        assignedWardId: json['assigned_ward_id'] as int?,
        observerCode: json['observer_code'] as String?,
      );
}

class ObserverAssignment {
  const ObserverAssignment({
    required this.observerCode,
    required this.stateName,
    required this.lgaName,
    required this.wardName,
    required this.pollingUnitName,
    this.pollingUnitId,
    required this.trainingStatus,
    required this.operationalStatus,
    this.coordinatorName,
    this.coordinatorPhone,
  });

  final String observerCode;
  final String stateName;
  final String lgaName;
  final String wardName;
  final String pollingUnitName;
  final int? pollingUnitId;
  final String trainingStatus;
  final String operationalStatus;
  final String? coordinatorName;
  final String? coordinatorPhone;

  factory ObserverAssignment.fromJson(Map<String, dynamic> json) =>
      ObserverAssignment(
        observerCode: (json['observer_code'] ?? 'EMR-PENDING') as String,
        stateName:
            ((json['state'] as Map<String, dynamic>?)?['name'] ?? 'Jigawa State')
                as String,
        lgaName:
            ((json['lga'] as Map<String, dynamic>?)?['name'] ?? 'Assigned LGA')
                as String,
        wardName: ((json['ward'] as Map<String, dynamic>?)?['name'] ??
            'Assigned Ward') as String,
        pollingUnitName:
            ((json['polling_unit'] as Map<String, dynamic>?)?['name'] ??
                'Assigned Station') as String,
        pollingUnitId:
            (json['polling_unit'] as Map<String, dynamic>?)?['id'] as int?,
        trainingStatus: (json['training_status'] ?? 'completed') as String,
        operationalStatus: (json['operational_status'] ?? 'active') as String,
        coordinatorName:
            (json['coordinator'] as Map<String, dynamic>?)?['name'] as String?,
        coordinatorPhone:
            (json['coordinator'] as Map<String, dynamic>?)?['phone'] as String?,
      );
}

enum SyncState { queued, syncing, synced, failed }

class LocalObservation {
  const LocalObservation({
    required this.clientUuid,
    required this.category,
    required this.urgency,
    required this.description,
    required this.originalCapturedAt,
    required this.assignedLocationLabel,
    this.locationConsentGranted = false,
    this.latitude,
    this.longitude,
    this.syncState = SyncState.queued,
    this.retryCount = 0,
    this.lastError,
    this.serverPublicId,
  });

  final String clientUuid;
  final String category;
  final String urgency;
  final String description;
  final DateTime originalCapturedAt;
  final String assignedLocationLabel;
  final bool locationConsentGranted;
  final double? latitude;
  final double? longitude;
  final SyncState syncState;
  final int retryCount;
  final String? lastError;
  final String? serverPublicId;

  LocalObservation withSyncUpdate({
    required SyncState syncState,
    int? retryCount,
    String? lastError,
    String? serverPublicId,
  }) {
    // Original description and originalCapturedAt are strictly immutable.
    return LocalObservation(
      clientUuid: clientUuid,
      category: category,
      urgency: urgency,
      description: description,
      originalCapturedAt: originalCapturedAt,
      assignedLocationLabel: assignedLocationLabel,
      locationConsentGranted: locationConsentGranted,
      latitude: latitude,
      longitude: longitude,
      syncState: syncState,
      retryCount: retryCount ?? this.retryCount,
      lastError: lastError,
      serverPublicId: serverPublicId ?? this.serverPublicId,
    );
  }

  Map<String, dynamic> toApiPayload() => {
        'client_uuid': clientUuid,
        'category': category,
        'urgency': urgency,
        'description': description,
        'original_captured_at': originalCapturedAt.toUtc().toIso8601String(),
        'location_consent_granted': locationConsentGranted,
        if (locationConsentGranted && latitude != null) 'latitude': latitude,
        if (locationConsentGranted && longitude != null) 'longitude': longitude,
      };

  Map<String, dynamic> toJson() => {
        'client_uuid': clientUuid,
        'category': category,
        'urgency': urgency,
        'description': description,
        'original_captured_at': originalCapturedAt.toIso8601String(),
        'assigned_location_label': assignedLocationLabel,
        'location_consent_granted': locationConsentGranted,
        'latitude': latitude,
        'longitude': longitude,
        'sync_state': syncState.name,
        'retry_count': retryCount,
        'last_error': lastError,
        'server_public_id': serverPublicId,
      };

  factory LocalObservation.fromJson(Map<String, dynamic> json) =>
      LocalObservation(
        clientUuid: json['client_uuid'] as String,
        category: json['category'] as String,
        urgency: json['urgency'] as String,
        description: json['description'] as String,
        originalCapturedAt:
            DateTime.parse(json['original_captured_at'] as String),
        assignedLocationLabel: json['assigned_location_label'] as String,
        locationConsentGranted:
            (json['location_consent_granted'] ?? false) as bool,
        latitude: (json['latitude'] as num?)?.toDouble(),
        longitude: (json['longitude'] as num?)?.toDouble(),
        syncState: SyncState.values.byName(
          (json['sync_state'] ?? 'queued') as String,
        ),
        retryCount: (json['retry_count'] ?? 0) as int,
        lastError: json['last_error'] as String?,
        serverPublicId: json['server_public_id'] as String?,
      );
}

class LocalIncident {
  const LocalIncident({
    required this.clientUuid,
    required this.incidentCategoryId,
    required this.categoryLabel,
    required this.title,
    required this.description,
    required this.severity,
    required this.originalReportedAt,
    required this.assignedLocationLabel,
    this.peopleAffectedAggregate = 0,
    this.immediateSafetyConcern = false,
    this.requestedResponse,
    this.locationConsentGranted = false,
    this.latitude,
    this.longitude,
    this.syncState = SyncState.queued,
    this.retryCount = 0,
    this.lastError,
    this.referenceCode,
  });

  final String clientUuid;
  final int incidentCategoryId;
  final String categoryLabel;
  final String title;
  final String description;
  final String severity;
  final DateTime originalReportedAt;
  final String assignedLocationLabel;
  final int peopleAffectedAggregate;
  final bool immediateSafetyConcern;
  final String? requestedResponse;
  final bool locationConsentGranted;
  final double? latitude;
  final double? longitude;
  final SyncState syncState;
  final int retryCount;
  final String? lastError;
  final String? referenceCode;

  LocalIncident withSyncUpdate({
    required SyncState syncState,
    int? retryCount,
    String? lastError,
    String? referenceCode,
  }) {
    return LocalIncident(
      clientUuid: clientUuid,
      incidentCategoryId: incidentCategoryId,
      categoryLabel: categoryLabel,
      title: title,
      description: description,
      severity: severity,
      originalReportedAt: originalReportedAt,
      assignedLocationLabel: assignedLocationLabel,
      peopleAffectedAggregate: peopleAffectedAggregate,
      immediateSafetyConcern: immediateSafetyConcern,
      requestedResponse: requestedResponse,
      locationConsentGranted: locationConsentGranted,
      latitude: latitude,
      longitude: longitude,
      syncState: syncState,
      retryCount: retryCount ?? this.retryCount,
      lastError: lastError,
      referenceCode: referenceCode ?? this.referenceCode,
    );
  }

  Map<String, dynamic> toApiPayload() => {
        'client_uuid': clientUuid,
        'incident_category_id': incidentCategoryId,
        'title': title,
        'description': description,
        'severity': severity,
        'people_affected_aggregate': peopleAffectedAggregate,
        'immediate_safety_concern': immediateSafetyConcern,
        'requested_response': requestedResponse,
        'original_reported_at': originalReportedAt.toUtc().toIso8601String(),
        'location_consent_granted': locationConsentGranted,
        if (locationConsentGranted && latitude != null) 'latitude': latitude,
        if (locationConsentGranted && longitude != null) 'longitude': longitude,
      };

  Map<String, dynamic> toJson() => {
        'client_uuid': clientUuid,
        'incident_category_id': incidentCategoryId,
        'category_label': categoryLabel,
        'title': title,
        'description': description,
        'severity': severity,
        'original_reported_at': originalReportedAt.toIso8601String(),
        'assigned_location_label': assignedLocationLabel,
        'people_affected_aggregate': peopleAffectedAggregate,
        'immediate_safety_concern': immediateSafetyConcern,
        'requested_response': requestedResponse,
        'location_consent_granted': locationConsentGranted,
        'latitude': latitude,
        'longitude': longitude,
        'sync_state': syncState.name,
        'retry_count': retryCount,
        'last_error': lastError,
        'reference_code': referenceCode,
      };

  factory LocalIncident.fromJson(Map<String, dynamic> json) => LocalIncident(
        clientUuid: json['client_uuid'] as String,
        incidentCategoryId: json['incident_category_id'] as int,
        categoryLabel: json['category_label'] as String,
        title: json['title'] as String,
        description: json['description'] as String,
        severity: json['severity'] as String,
        originalReportedAt:
            DateTime.parse(json['original_reported_at'] as String),
        assignedLocationLabel: json['assigned_location_label'] as String,
        peopleAffectedAggregate:
            (json['people_affected_aggregate'] ?? 0) as int,
        immediateSafetyConcern:
            (json['immediate_safety_concern'] ?? false) as bool,
        requestedResponse: json['requested_response'] as String?,
        locationConsentGranted:
            (json['location_consent_granted'] ?? false) as bool,
        latitude: (json['latitude'] as num?)?.toDouble(),
        longitude: (json['longitude'] as num?)?.toDouble(),
        syncState: SyncState.values.byName(
          (json['sync_state'] ?? 'queued') as String,
        ),
        retryCount: (json['retry_count'] ?? 0) as int,
        lastError: json['last_error'] as String?,
        referenceCode: json['reference_code'] as String?,
      );
}

class PendingEvidenceUpload {
  const PendingEvidenceUpload({
    required this.clientUuid,
    required this.filename,
    required this.mimeType,
    required this.sha256Hash,
    required this.sizeBytes,
    required this.description,
    required this.capturedAt,
    required this.bytes,
    this.syncState = SyncState.queued,
    this.progress = 0.0,
    this.lastError,
  });

  final String clientUuid;
  final String filename;
  final String mimeType;
  final String sha256Hash;
  final int sizeBytes;
  final String description;
  final DateTime capturedAt;
  final List<int> bytes;
  final SyncState syncState;
  final double progress;
  final String? lastError;

  PendingEvidenceUpload withProgress({
    required SyncState syncState,
    required double progress,
    String? lastError,
  }) =>
      PendingEvidenceUpload(
        clientUuid: clientUuid,
        filename: filename,
        mimeType: mimeType,
        sha256Hash: sha256Hash,
        sizeBytes: sizeBytes,
        description: description,
        capturedAt: capturedAt,
        bytes: bytes,
        syncState: syncState,
        progress: progress,
        lastError: lastError,
      );
}

class AppNotification {
  const AppNotification({
    required this.id,
    required this.title,
    required this.body,
    required this.severity,
    required this.receivedAt,
    this.isRead = false,
  });

  final String id;
  final String title;
  final String body;
  final String severity;
  final DateTime receivedAt;
  final bool isRead;
}

class ForumMessage {
  const ForumMessage({
    required this.id,
    required this.publicId,
    required this.topic,
    required this.topicLabel,
    required this.body,
    required this.isPinned,
    required this.isMine,
    this.authorId = 0,
    required this.authorName,
    required this.authorRole,
    this.authorObserverCode,
    required this.authorLga,
    this.replyToAuthor,
    this.replyToExcerpt,
    required this.createdAt,
    required this.timeLabel,
    this.dateLabel = 'Today',
  });

  final int id;
  final String publicId;
  final String topic;
  final String topicLabel;
  final String body;
  final bool isPinned;
  final bool isMine;
  final int authorId;
  final String authorName;
  final String authorRole;
  final String? authorObserverCode;
  final String authorLga;
  final String? replyToAuthor;
  final String? replyToExcerpt;
  final DateTime createdAt;
  final String timeLabel;
  final String dateLabel;

  factory ForumMessage.fromJson(Map<String, dynamic> json) {
    final reply = json['reply_to'] as Map<String, dynamic>?;
    return ForumMessage(
      id: (json['id'] ?? 0) as int,
      publicId: (json['public_id'] ?? '') as String,
      topic: (json['topic'] ?? 'general') as String,
      topicLabel: (json['topic_label'] ?? 'General Q&A') as String,
      body: (json['body'] ?? '') as String,
      isPinned: (json['is_pinned'] ?? false) as bool,
      isMine: (json['is_mine'] ?? false) as bool,
      authorId: (json['author_id'] ?? 0) as int,
      authorName: (json['author_name'] ?? 'E-Mora Agent') as String,
      authorRole: (json['author_role'] ?? 'Field Observer') as String,
      authorObserverCode: json['author_observer_code'] as String?,
      authorLga: (json['author_lga'] ?? 'Jigawa Sector') as String,
      replyToAuthor: reply?['author_name'] as String?,
      replyToExcerpt: reply?['excerpt'] as String?,
      createdAt:
          DateTime.tryParse((json['created_at'] ?? '') as String) ?? DateTime.now(),
      timeLabel: (json['time_label'] ?? '') as String,
      dateLabel: (json['date_label'] ?? 'Today') as String,
    );
  }
}

class PollingChecklistItem {
  const PollingChecklistItem({
    required this.key,
    required this.scheduledTime,
    required this.title,
    required this.description,
    this.completed = false,
    this.completedAt,
  });

  final String key;
  final String scheduledTime;
  final String title;
  final String description;
  final bool completed;
  final DateTime? completedAt;

  PollingChecklistItem copyWith({bool? completed, DateTime? completedAt}) =>
      PollingChecklistItem(
        key: key,
        scheduledTime: scheduledTime,
        title: title,
        description: description,
        completed: completed ?? this.completed,
        completedAt: completedAt ?? this.completedAt,
      );
}

class LocalResultSubmission {
  const LocalResultSubmission({
    required this.clientUuid,
    required this.pollingUnitId,
    required this.electionType,
    required this.accreditedVotersObserved,
    required this.apcVotes,
    required this.pdpVotes,
    required this.adcVotes,
    required this.ndcVotes,
    required this.nnppVotes,
    required this.apmVotes,
    required this.accordVotes,
    required this.submittedAt,
    this.syncState = SyncState.queued,
    this.discrepancyFlag = false,
    this.discrepancyNotes,
  });

  final String clientUuid;
  final int pollingUnitId;
  final String electionType;
  final int accreditedVotersObserved;
  final int apcVotes;
  final int pdpVotes;
  final int adcVotes;
  final int ndcVotes;
  final int nnppVotes;
  final int apmVotes;
  final int accordVotes;
  final DateTime submittedAt;
  final SyncState syncState;
  final bool discrepancyFlag;
  final String? discrepancyNotes;

  int get totalValidVotes =>
      apcVotes +
      pdpVotes +
      adcVotes +
      ndcVotes +
      nnppVotes +
      apmVotes +
      accordVotes;

  bool get hasOverVotingWarning =>
      accreditedVotersObserved > 0 && totalValidVotes > accreditedVotersObserved;

  Map<String, dynamic> toApiPayload() => {
        'polling_unit_id': pollingUnitId,
        'election_type': electionType,
        'accredited_voters_observed': accreditedVotersObserved,
        'total_valid_votes_observed': totalValidVotes,
        'party_tallies': {
          'APC': apcVotes,
          'PDP': pdpVotes,
          'ADC': adcVotes,
          'NDC': ndcVotes,
          'NNPP': nnppVotes,
          'APM': apmVotes,
          'ACCORD': accordVotes,
        },
      };

  LocalResultSubmission copyWith({
    SyncState? syncState,
    bool? discrepancyFlag,
    String? discrepancyNotes,
  }) =>
      LocalResultSubmission(
        clientUuid: clientUuid,
        pollingUnitId: pollingUnitId,
        electionType: electionType,
        accreditedVotersObserved: accreditedVotersObserved,
        apcVotes: apcVotes,
        pdpVotes: pdpVotes,
        adcVotes: adcVotes,
        ndcVotes: ndcVotes,
        nnppVotes: nnppVotes,
        apmVotes: apmVotes,
        accordVotes: accordVotes,
        submittedAt: submittedAt,
        syncState: syncState ?? this.syncState,
        discrepancyFlag: discrepancyFlag ?? this.discrepancyFlag,
        discrepancyNotes: discrepancyNotes ?? this.discrepancyNotes,
      );

  Map<String, dynamic> toJson() => {
        'client_uuid': clientUuid,
        'polling_unit_id': pollingUnitId,
        'election_type': electionType,
        'accredited_voters_observed': accreditedVotersObserved,
        'apc_votes': apcVotes,
        'pdp_votes': pdpVotes,
        'adc_votes': adcVotes,
        'ndc_votes': ndcVotes,
        'nnpp_votes': nnppVotes,
        'apm_votes': apmVotes,
        'accord_votes': accordVotes,
        'submitted_at': submittedAt.toIso8601String(),
        'sync_state': syncState.name,
        'discrepancy_flag': discrepancyFlag,
        'discrepancy_notes': discrepancyNotes,
      };

  factory LocalResultSubmission.fromJson(Map<String, dynamic> json) =>
      LocalResultSubmission(
        clientUuid: json['client_uuid'] as String,
        pollingUnitId: (json['polling_unit_id'] ?? 10) as int,
        electionType: (json['election_type'] ?? 'governorship') as String,
        accreditedVotersObserved:
            (json['accredited_voters_observed'] ?? 0) as int,
        apcVotes: (json['apc_votes'] ?? 0) as int,
        pdpVotes: (json['pdp_votes'] ?? 0) as int,
        adcVotes: (json['adc_votes'] ?? 0) as int,
        ndcVotes: (json['ndc_votes'] ?? 0) as int,
        nnppVotes: (json['nnpp_votes'] ?? 0) as int,
        apmVotes: (json['apm_votes'] ?? 0) as int,
        accordVotes: (json['accord_votes'] ?? 0) as int,
        submittedAt: DateTime.parse(json['submitted_at'] as String),
        syncState: SyncState.values.byName(
          (json['sync_state'] ?? 'queued') as String,
        ),
        discrepancyFlag: (json['discrepancy_flag'] ?? false) as bool,
        discrepancyNotes: json['discrepancy_notes'] as String?,
      );
}
