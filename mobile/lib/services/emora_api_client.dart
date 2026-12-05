import 'dart:convert';

import 'package:http/http.dart' as http;

import '../models/field_models.dart';

class ApiException implements Exception {
  ApiException(this.statusCode, this.message);

  final int statusCode;
  final String message;

  @override
  String toString() => 'ApiException($statusCode): $message';
}

class EmoraApiClient {
  EmoraApiClient({
    required this.baseUrl,
    http.Client? httpClient,
  }) : _client = httpClient ?? http.Client();

  static const Duration _timeout = Duration(seconds: 15);

  String baseUrl;
  final http.Client _client;

  void updateBaseUrl(String url) {
    final cleaned = url.trim().replaceAll(RegExp(r'/+$'), '');
    if (cleaned.isNotEmpty) {
      baseUrl = cleaned;
    }
  }

  Uri _uri(String path) => Uri.parse('$baseUrl$path');

  Map<String, String> _headers([String? token]) => {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        if (token != null) 'Authorization': 'Bearer $token',
      };

  Future<Map<String, dynamic>> checkHealth() async {
    final res = await _client
        .get(_uri('/api/v1/health'), headers: _headers())
        .timeout(_timeout);
    if (res.statusCode != 200) {
      throw ApiException(res.statusCode, _extractMessage(res.body));
    }
    return (jsonDecode(res.body) as Map<String, dynamic>)['data']
        as Map<String, dynamic>;
  }

  Future<ObserverSession> login({
    required String email,
    required String password,
    String? mfaCode,
    String deviceIdentifier = 'android-field-device',
  }) async {
    final res = await _client
        .post(
          _uri('/api/v1/auth/login'),
          headers: _headers(),
          body: jsonEncode({
            'email': email,
            'password': password,
            if (mfaCode != null && mfaCode.isNotEmpty) 'mfa_code': mfaCode,
            'device_identifier': deviceIdentifier,
            'device_name': 'E-Mora Android Field App',
            'platform': 'android',
          }),
        )
        .timeout(_timeout);

    if (res.statusCode != 200) {
      throw ApiException(res.statusCode, _extractMessage(res.body));
    }

    final body = jsonDecode(res.body) as Map<String, dynamic>;
    final data = body['data'] as Map<String, dynamic>;
    final user = data['user'] as Map<String, dynamic>;

    return ObserverSession(
      token: data['token'] as String,
      userPublicId: user['public_id'] as String,
      name: user['name'] as String,
      email: user['email'] as String,
      expiresAt: DateTime.now().add(const Duration(hours: 12)),
      assignedStateId: user['assigned_state_id'] as int?,
      assignedLgaId: user['assigned_lga_id'] as int?,
      assignedWardId: user['assigned_ward_id'] as int?,
    );
  }

  Future<void> logout(String token) async {
    await _client
        .post(_uri('/api/v1/auth/logout'), headers: _headers(token))
        .timeout(_timeout);
  }

  Future<ObserverAssignment?> fetchMyAssignment(String token) async {
    final res = await _client
        .get(_uri('/api/v1/observers/my-assignment'), headers: _headers(token))
        .timeout(_timeout);
    if (res.statusCode != 200) {
      throw ApiException(res.statusCode, _extractMessage(res.body));
    }
    final data = (jsonDecode(res.body) as Map<String, dynamic>)['data'];
    if (data == null) return null;
    return ObserverAssignment.fromJson(data as Map<String, dynamic>);
  }

  Future<Map<String, dynamic>> syncBatch({
    required String token,
    required String entityType,
    required List<Map<String, dynamic>> items,
  }) async {
    final res = await _client
        .post(
          _uri('/api/v1/sync/batch'),
          headers: _headers(token),
          body: jsonEncode({
            'entity_type': entityType,
            'items': items,
          }),
        )
        .timeout(_timeout);

    if (res.statusCode != 200) {
      throw ApiException(res.statusCode, _extractMessage(res.body));
    }
    return (jsonDecode(res.body) as Map<String, dynamic>)['data']
        as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> uploadEvidence({
    required String token,
    required PendingEvidenceUpload evidence,
  }) async {
    final req = http.MultipartRequest('POST', _uri('/api/v1/evidence'));
    req.headers['Authorization'] = 'Bearer $token';
    req.headers['Accept'] = 'application/json';
    req.fields['client_uuid'] = evidence.clientUuid;
    req.fields['description'] = evidence.description;
    req.fields['captured_at'] = evidence.capturedAt.toUtc().toIso8601String();
    req.files.add(http.MultipartFile.fromBytes(
      'file',
      evidence.bytes,
      filename: evidence.filename,
    ));

    final streamed = await _client.send(req).timeout(_timeout);
    final res = await http.Response.fromStream(streamed).timeout(_timeout);
    if (res.statusCode != 201 && res.statusCode != 200) {
      throw ApiException(res.statusCode, _extractMessage(res.body));
    }
    return (jsonDecode(res.body) as Map<String, dynamic>)['data']
        as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> triggerEmergencyAlert({
    required String token,
    required String clientUuid,
    required String emergencyType,
    String? description,
    required bool locationConsentGranted,
    double? latitude,
    double? longitude,
  }) async {
    final res = await _client
        .post(
          _uri('/api/v1/emergency-alerts'),
          headers: _headers(token),
          body: jsonEncode({
            'client_uuid': clientUuid,
            'emergency_type': emergencyType,
            if (description != null && description.isNotEmpty)
              'description': description,
            'location_consent_granted': locationConsentGranted,
            if (locationConsentGranted && latitude != null)
              'latitude': latitude,
            if (locationConsentGranted && longitude != null)
              'longitude': longitude,
            'original_reported_at': DateTime.now().toUtc().toIso8601String(),
          }),
        )
        .timeout(_timeout);

    if (res.statusCode != 201 && res.statusCode != 200) {
      throw ApiException(res.statusCode, _extractMessage(res.body));
    }

    return (jsonDecode(res.body) as Map<String, dynamic>)['data']
        as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> fetchForumMessages(
    String token, {
    String? topic,
    int? afterId,
  }) async {
    final query = <String, String>{};
    if (topic != null && topic.isNotEmpty) query['topic'] = topic;
    if (afterId != null && afterId > 0) query['after_id'] = '$afterId';
    final uri = _uri('/api/v1/forum/messages')
        .replace(queryParameters: query.isEmpty ? null : query);
    final res = await _client.get(uri, headers: _headers(token)).timeout(_timeout);
    if (res.statusCode != 200) {
      throw ApiException(res.statusCode, _extractMessage(res.body));
    }
    return (jsonDecode(res.body) as Map<String, dynamic>)['data']
        as Map<String, dynamic>;
  }

  Future<ForumMessage> postForumMessage({
    required String token,
    required String body,
    String topic = 'general',
    int? replyToMessageId,
  }) async {
    final res = await _client
        .post(
          _uri('/api/v1/forum/messages'),
          headers: _headers(token),
          body: jsonEncode({
            'body': body,
            'topic': topic,
            'reply_to_message_id': ?replyToMessageId,
          }),
        )
        .timeout(_timeout);
    if (res.statusCode != 201 && res.statusCode != 200) {
      throw ApiException(res.statusCode, _extractMessage(res.body));
    }
    final data = (jsonDecode(res.body) as Map<String, dynamic>)['data']
        as Map<String, dynamic>;
    return ForumMessage.fromJson(data);
  }

  Future<Map<String, dynamic>> submitResultDocument({
    required String token,
    required LocalResultSubmission submission,
  }) async {
    final res = await _client
        .post(
          _uri('/api/v1/result-documents'),
          headers: _headers(token),
          body: jsonEncode(submission.toApiPayload()),
        )
        .timeout(_timeout);
    if (res.statusCode != 201 && res.statusCode != 200) {
      throw ApiException(res.statusCode, _extractMessage(res.body));
    }
    return (jsonDecode(res.body) as Map<String, dynamic>)['data']
        as Map<String, dynamic>;
  }

  Future<List<Map<String, dynamic>>> fetchMyEmergencyAlerts(String token) async {
    final res = await _client
        .get(_uri('/api/v1/emergency-alerts?mine=1'), headers: _headers(token))
        .timeout(_timeout);
    if (res.statusCode != 200) return [];
    final list = ((jsonDecode(res.body) as Map<String, dynamic>)['data'] ?? [])
        as List<dynamic>;
    return list.cast<Map<String, dynamic>>();
  }

  Future<List<AppNotification>> fetchAnnouncements(String token) async {
    final res = await _client
        .get(_uri('/api/v1/announcements'), headers: _headers(token))
        .timeout(_timeout);
    if (res.statusCode != 200) {
      return [];
    }
    final list = ((jsonDecode(res.body) as Map<String, dynamic>)['data'] ?? [])
        as List<dynamic>;
    return list.map((e) {
      final m = e as Map<String, dynamic>;
      return AppNotification(
        id: '${m['id']}',
        title: (m['title'] ?? 'Operational Notice') as String,
        body: (m['body'] ?? '') as String,
        severity: (m['severity'] ?? 'info') as String,
        receivedAt:
            DateTime.tryParse((m['published_at'] ?? '') as String) ??
                DateTime.now(),
      );
    }).toList();
  }

  String _extractMessage(String body) {
    try {
      final parsed = jsonDecode(body) as Map<String, dynamic>;
      return (parsed['message'] ?? 'Request failed') as String;
    } catch (_) {
      return 'Request failed';
    }
  }
}
