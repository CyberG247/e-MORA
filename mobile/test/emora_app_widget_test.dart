import 'dart:convert';

import 'package:emora_field/main.dart';
import 'package:emora_field/models/field_models.dart';
import 'package:emora_field/screens/upload_evidence_screen.dart';
import 'package:emora_field/services/emora_api_client.dart';
import 'package:emora_field/services/evidence_file_picker.dart';
import 'package:emora_field/services/offline_queue_repository.dart';
import 'package:emora_field/services/secure_key_store.dart';
import 'package:emora_field/state/app_controller.dart';
import 'package:emora_field/theme/emora_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

void main() {
  testWidgets('E-Mora field observer app login, offline observation capture, and navigation across screens', (tester) async {
    final mockHttp = MockClient((req) async {
      if (req.url.path == '/api/v1/auth/login') {
        return http.Response(
          jsonEncode({
            'data': {
              'token': 'sanctum-token-123',
              'user': {
                'public_id': 'user-uuid-1',
                'name': 'Ibrahim Field Observer',
                'email': 'observer.dutse@emora.local',
                'assigned_state_id': 1,
                'assigned_lga_id': 6,
                'assigned_ward_id': 11,
              }
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/observers/my-assignment') {
        return http.Response(
          jsonEncode({
            'data': {
              'observer_code': 'EMR-JG-0001',
              'training_status': 'completed',
              'operational_status': 'active',
              'state': {'name': 'Jigawa State'},
              'lga': {'name': 'Dutse'},
              'ward': {'name': 'Dutse Central'},
              'polling_unit': {'name': 'Dutse Central Sample Observation Point 1'},
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/health') {
        return http.Response(
          jsonEncode({
            'data': {
              'status': 'healthy',
              'geography': {'lgas': 27, 'wards': 287, 'polling_units': 4509},
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/sync/batch' && req.method == 'POST') {
        final decoded = jsonDecode(req.body) as Map<String, dynamic>;
        final items = (decoded['items'] as List<dynamic>? ?? []);
        return http.Response(
          jsonEncode({
            'data': {
              'results': items
                  .map((it) => {
                        'client_uuid': (it as Map<String, dynamic>)['client_uuid'],
                        'public_id': 'sync-mock-1',
                      })
                  .toList(),
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/announcements') {
        if (req.url.path == '/api/v1/health') {
        return http.Response(
          jsonEncode({
            'data': {
              'status': 'healthy',
              'geography': {'lgas': 27, 'wards': 287, 'polling_units': 4509},
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/sync/batch' && req.method == 'POST') {
        final decoded = jsonDecode(req.body) as Map<String, dynamic>;
        final items = (decoded['items'] as List<dynamic>? ?? []);
        return http.Response(
          jsonEncode({
            'data': {
              'results': items
                  .map((it) => {
                        'client_uuid': (it as Map<String, dynamic>)['client_uuid'],
                        'public_id': 'sync-mock-1',
                      })
                  .toList(),
            }
          }),
          200,
        );
      }
      return http.Response(jsonEncode({'data': []}), 200);
      }
      if (req.url.path == '/api/v1/emergency-alerts' && req.method == 'POST') {
        return http.Response(
          jsonEncode({
            'data': {
              'alert': {
                'public_id': 'sos-uuid-1',
                'emergency_type': 'ballot_box_snatching',
                'status': 'active',
              },
              'incident': {
                'reference_code': 'EMR-INC-2026-00001',
                'severity': 'critical',
              }
            }
          }),
          201,
        );
      }
      return http.Response(jsonEncode({'data': {}}), 200);
    });

    final repo = OfflineQueueRepository(
      keyStore: InMemoryKeyStore(),
      useDiskPersistence: false,
    );
    final api = EmoraApiClient(baseUrl: 'https://emora.example.ng', httpClient: mockHttp);
    final controller = AppController(
      repository: repo,
      apiClient: api,
      offlineModeDefault: true,
    );

    await tester.pumpWidget(EmoraFieldApp(controller: controller));

    // Verify login screen & non-official banner
    expect(find.text('E-Mora Field'), findsOneWidget);
    expect(find.textContaining('Non-Official Data'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('login_password_field')), 'Emora@2026!Secure');
    await tester.tap(find.byKey(const Key('login_submit_button')));
    await tester.pumpAndSettle();

    // Dashboard rendered
    expect(find.textContaining('Ibrahim Field Observer'), findsOneWidget);

    // Navigate to Submit Observation and save offline
    await tester.ensureVisible(find.byKey(const Key('tile_submit_observation')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('tile_submit_observation')));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('observation_description_field')),
      'Polling unit materials arrived cleanly at 08:10 WAT.',
    );
    await tester.ensureVisible(find.byKey(const Key('observation_submit_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('observation_submit_button')));
    await tester.pumpAndSettle();

    // Redirected to My Reports showing queued offline item
    expect(find.textContaining('Polling unit materials arrived cleanly'), findsOneWidget);
    expect(find.text('QUEUED'), findsOneWidget);

    // Check Notifications and Profile/Secure Logout
    await tester.tap(find.byKey(const Key('nav_notifications_icon')));
    await tester.pumpAndSettle();
    expect(find.textContaining('Control Room Alerts'), findsOneWidget);

    await tester.tap(find.byKey(const Key('nav_profile_icon')));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byKey(const Key('secure_logout_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('secure_logout_button')));
    await tester.pumpAndSettle();

    // Back at Login screen and queue wiped
    expect(find.byKey(const Key('login_submit_button')), findsOneWidget);
    expect(repo.observations, isEmpty);
  });

  testWidgets('E-Mora polling agent can trigger Emergency SOS online and queue offline fallback', (tester) async {
    String? sentEmergencyType;

    final mockHttp = MockClient((req) async {
      if (req.url.path == '/api/v1/auth/login') {
        return http.Response(
          jsonEncode({
            'data': {
              'token': 'sanctum-token-sos',
              'user': {
                'public_id': 'user-uuid-sos',
                'name': 'Ibrahim Field Observer',
                'email': 'observer.dutse@emora.local',
                'assigned_state_id': 1,
                'assigned_lga_id': 6,
                'assigned_ward_id': 11,
              }
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/emergency-alerts' && req.method == 'POST') {
        final decoded = jsonDecode(req.body) as Map<String, dynamic>;
        sentEmergencyType = decoded['emergency_type'] as String?;
        return http.Response(
          jsonEncode({
            'data': {
              'alert': {'public_id': 'sos-1', 'status': 'active'},
              'incident': {'reference_code': 'EMR-INC-2026-00099'},
            }
          }),
          201,
        );
      }
      if (req.url.path == '/api/v1/emergency-alerts' && req.method == 'GET') {
        if (req.url.path == '/api/v1/health') {
        return http.Response(
          jsonEncode({
            'data': {
              'status': 'healthy',
              'geography': {'lgas': 27, 'wards': 287, 'polling_units': 4509},
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/sync/batch' && req.method == 'POST') {
        final decoded = jsonDecode(req.body) as Map<String, dynamic>;
        final items = (decoded['items'] as List<dynamic>? ?? []);
        return http.Response(
          jsonEncode({
            'data': {
              'results': items
                  .map((it) => {
                        'client_uuid': (it as Map<String, dynamic>)['client_uuid'],
                        'public_id': 'sync-mock-1',
                      })
                  .toList(),
            }
          }),
          200,
        );
      }
      return http.Response(jsonEncode({'data': []}), 200);
      }
      if (req.url.path == '/api/v1/forum/messages' && req.method == 'GET') {
        return http.Response(
          jsonEncode({
            'data': {
              'can_post': true,
              'messages': [
                {
                  'id': 1,
                  'public_id': 'msg-uuid-1',
                  'topic': 'accreditation',
                  'topic_label': 'Accreditation / BVAS',
                  'body': 'BVAS functioning normally in Hadejia PU-01.',
                  'is_pinned': true,
                  'is_mine': false,
                  'author_name': 'Aisha Hadejia Agent',
                  'author_role': 'Field Observer',
                  'author_observer_code': 'EMR-JG-0002',
                  'author_lga': 'Hadejia',
                  'reply_to': null,
                  'created_at': '2026-12-04T09:00:00Z',
                  'time_label': '09:00',
                }
              ],
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/forum/messages' && req.method == 'POST') {
        final decoded = jsonDecode(req.body) as Map<String, dynamic>;
        return http.Response(
          jsonEncode({
            'data': {
              'id': 2,
              'public_id': 'msg-uuid-2',
              'topic': decoded['topic'] ?? 'general',
              'topic_label': 'General Q&A',
              'body': decoded['body'],
              'is_pinned': false,
              'is_mine': true,
              'author_name': 'Ibrahim Field Observer',
              'author_role': 'Field Observer',
              'author_observer_code': 'EMR-JG-0001',
              'author_lga': 'Dutse',
              'reply_to': null,
              'created_at': '2026-12-04T09:02:00Z',
              'time_label': '09:02',
            }
          }),
          201,
        );
      }
      if (req.url.path == '/api/v1/health') {
        return http.Response(
          jsonEncode({
            'data': {
              'status': 'healthy',
              'geography': {'lgas': 27, 'wards': 287, 'polling_units': 4509},
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/sync/batch' && req.method == 'POST') {
        final decoded = jsonDecode(req.body) as Map<String, dynamic>;
        final items = (decoded['items'] as List<dynamic>? ?? []);
        return http.Response(
          jsonEncode({
            'data': {
              'results': items
                  .map((it) => {
                        'client_uuid': (it as Map<String, dynamic>)['client_uuid'],
                        'public_id': 'sync-mock-1',
                      })
                  .toList(),
            }
          }),
          200,
        );
      }
      return http.Response(jsonEncode({'data': []}), 200);
    });

    final repo = OfflineQueueRepository(
      keyStore: InMemoryKeyStore(),
      useDiskPersistence: false,
    );
    final api = EmoraApiClient(baseUrl: 'https://emora.example.ng', httpClient: mockHttp);
    final controller = AppController(
      repository: repo,
      apiClient: api,
      offlineModeDefault: false,
    );

    await tester.pumpWidget(EmoraFieldApp(controller: controller));
    // Verify pre-login server connection tester works cleanly
    await tester.ensureVisible(find.byKey(const Key('login_test_connection_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('login_test_connection_button')));
    await tester.pumpAndSettle();
    expect(find.textContaining('Connected to E-Mora Server (27 LGAs, 287 Wards, 4509 PUs)'), findsOneWidget);

    await tester.ensureVisible(find.byKey(const Key('login_password_field')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('login_password_field')), 'Emora@2026!Secure');
    await tester.tap(find.byKey(const Key('login_submit_button')));
    await tester.pumpAndSettle();

    // Trigger online SOS from Dashboard SOS button
    await tester.tap(find.byKey(const Key('dashboard_emergency_sos_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('sos_type_ballot_box_snatching')));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byKey(const Key('emergency_sos_description_field')));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('emergency_sos_description_field')),
      'Armed thugs attempting ballot box snatching at Dutse PU.',
    );
    await tester.ensureVisible(find.byKey(const Key('emergency_sos_submit_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('emergency_sos_submit_button')));
    await tester.pumpAndSettle();

    expect(sentEmergencyType, 'ballot_box_snatching');
    expect(controller.statusMessage, contains('EMERGENCY SOS SENT'));

    // Offline fallback saves encrypted critical incident
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    controller.toggleConnectivity(false);
    await tester.tap(find.byKey(const Key('dashboard_emergency_sos_button')));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byKey(const Key('emergency_sos_submit_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('emergency_sos_submit_button')));
    await tester.pumpAndSettle();

    expect(repo.incidents.length, 1);
    expect(repo.incidents.first.severity, 'critical');
    expect(repo.incidents.first.immediateSafetyConcern, isTrue);

    // Navigate back to Dashboard via BottomNav and open Agents Group Forum via Floating Button
    await tester.tap(find.text('Home'));
    await tester.pumpAndSettle();
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('fab_agents_forum')), findsOneWidget);
    await tester.tap(find.byKey(const Key('fab_agents_forum')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('fab_agents_forum')), findsNothing);

    expect(find.textContaining('BVAS functioning normally in Hadejia PU-01.'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('forum_message_field')), 'Confirmed calm queues in Dutse as well.');
    await tester.tap(find.byKey(const Key('forum_send_button')));
    await tester.pumpAndSettle();

    expect(find.textContaining('Confirmed calm queues in Dutse as well.'), findsOneWidget);
  });

  testWidgets('Election-day checklist and non-official Form EC8A result sheet flow', (tester) async {
    Map<String, dynamic>? postedResultPayload;

    final mockHttp = MockClient((req) async {
      if (req.url.path == '/api/v1/auth/login') {
        return http.Response(
          jsonEncode({
            'data': {
              'token': 'sanctum-token-results',
              'user': {
                'public_id': 'user-uuid-res',
                'name': 'Ibrahim Field Observer',
                'email': 'observer.dutse@emora.local',
                'assigned_state_id': 1,
                'assigned_lga_id': 6,
                'assigned_ward_id': 11,
              }
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/observers/my-assignment') {
        return http.Response(
          jsonEncode({
            'data': {
              'observer_code': 'EMR-JG-0001',
              'state': {'id': 1, 'name': 'Jigawa'},
              'lga': {'id': 6, 'name': 'Dutse'},
              'ward': {'id': 11, 'name': 'Kachi'},
              'polling_unit': {'id': 10, 'name': 'Kachi Primary School PU-01'},
              'coordinator': {'name': 'Zonal Supervisor Dutse', 'phone': '+2348000000001'},
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/health') {
        return http.Response(
          jsonEncode({
            'data': {
              'status': 'healthy',
              'geography': {'lgas': 27, 'wards': 287, 'polling_units': 4509},
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/sync/batch' && req.method == 'POST') {
        final decoded = jsonDecode(req.body) as Map<String, dynamic>;
        final items = (decoded['items'] as List<dynamic>? ?? []);
        return http.Response(
          jsonEncode({
            'data': {
              'results': items
                  .map((it) => {
                        'client_uuid': (it as Map<String, dynamic>)['client_uuid'],
                        'public_id': 'sync-mock-1',
                      })
                  .toList(),
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/result-documents' && req.method == 'POST') {
        postedResultPayload = jsonDecode(req.body) as Map<String, dynamic>;
        return http.Response(
          jsonEncode({
            'data': {
              'id': 99,
              'discrepancy_flag': 0,
              'verification_status': 'pending_review',
            }
          }),
          201,
        );
      }
      if (req.url.path == '/api/v1/health') {
        return http.Response(
          jsonEncode({
            'data': {
              'status': 'healthy',
              'geography': {'lgas': 27, 'wards': 287, 'polling_units': 4509},
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/sync/batch' && req.method == 'POST') {
        final decoded = jsonDecode(req.body) as Map<String, dynamic>;
        final items = (decoded['items'] as List<dynamic>? ?? []);
        return http.Response(
          jsonEncode({
            'data': {
              'results': items
                  .map((it) => {
                        'client_uuid': (it as Map<String, dynamic>)['client_uuid'],
                        'public_id': 'sync-mock-1',
                      })
                  .toList(),
            }
          }),
          200,
        );
      }
      return http.Response(jsonEncode({'data': []}), 200);
    });

    final repo = OfflineQueueRepository(
      keyStore: InMemoryKeyStore(),
      useDiskPersistence: false,
    );
    final api = EmoraApiClient(baseUrl: 'https://emora.example.ng', httpClient: mockHttp);
    final controller = AppController(
      repository: repo,
      apiClient: api,
      offlineModeDefault: false,
    );

    await tester.pumpWidget(EmoraFieldApp(controller: controller));
    // Verify pre-login server connection tester works cleanly
    await tester.ensureVisible(find.byKey(const Key('login_test_connection_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('login_test_connection_button')));
    await tester.pumpAndSettle();
    expect(find.textContaining('Connected to E-Mora Server (27 LGAs, 287 Wards, 4509 PUs)'), findsOneWidget);

    await tester.ensureVisible(find.byKey(const Key('login_password_field')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('login_password_field')), 'Emora@2026!Secure');
    await tester.tap(find.byKey(const Key('login_submit_button')));
    await tester.pumpAndSettle();

    // Open Election-Day Checklist and mark first milestone complete
    await tester.ensureVisible(find.byKey(const Key('tile_polling_checklist')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('tile_polling_checklist')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('checklist_item_arrival_setup')));
    await tester.pumpAndSettle();
    expect(controller.completedChecklistCount, 1);

    // Return Home and open Non-Official EC8A Result Sheet
    await tester.tap(find.text('Home'));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byKey(const Key('tile_submit_result')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('tile_submit_result')));
    await tester.pumpAndSettle();

    // Verify over-voting warning appears when totals exceed accredited voters
    await tester.enterText(find.byKey(const Key('result_accredited_field')), '80');
    await tester.enterText(find.byKey(const Key('result_apc_field')), '70');
    await tester.enterText(find.byKey(const Key('result_pdp_field')), '20');
    await tester.pumpAndSettle();
    expect(find.textContaining('WARNING: Total Valid Votes (90) exceeds Accredited Voters (80).'), findsOneWidget);

    // Correct accredited voters to 100, verify warning clears, and submit online
    await tester.enterText(find.byKey(const Key('result_accredited_field')), '100');
    await tester.pumpAndSettle();
    expect(find.textContaining('WARNING: Total Valid Votes'), findsNothing);

    await tester.ensureVisible(find.byKey(const Key('submit_result_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('submit_result_button')));
    await tester.pumpAndSettle();

    expect(postedResultPayload, isNotNull);
    expect(postedResultPayload!['polling_unit_id'], 10);
    expect(postedResultPayload!['accredited_voters_observed'], 100);
    expect(postedResultPayload!['total_valid_votes_observed'], 90);
    expect(controller.resultSubmissions.length, 1);
    expect(controller.resultSubmissions.first.syncState, SyncState.synced);

    // Offline EC8A submission queues locally and syncs upon reconnect
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    controller.toggleConnectivity(false);
    await tester.tap(find.byKey(const Key('submit_result_button')));
    await tester.pumpAndSettle();
    expect(controller.resultSubmissions.length, 2);
    expect(controller.resultSubmissions.first.syncState, SyncState.queued);
    expect(controller.pendingQueueCount, 1);

    controller.toggleConnectivity(true);
    final summary = await controller.syncNow();
    expect(summary?.resultsSynced, 1);
    expect(controller.resultSubmissions.first.syncState, SyncState.synced);
    expect(controller.pendingQueueCount, 0);
  });

  test('E-Mora theme and typography use Inter, Roboto, Lora, and Playfair Display', () {
    final theme = EmoraTheme.light();
    expect(EmoraTypography.uiFamily, 'Inter');
    expect(EmoraTypography.dataFamily, 'Roboto');
    expect(EmoraTypography.editorialFamily, 'Lora');
    expect(EmoraTypography.displayFamily, 'Playfair Display');

    expect(theme.textTheme.headlineLarge?.fontFamily, 'Playfair Display');
    expect(theme.textTheme.titleLarge?.fontFamily, 'Playfair Display');
    expect(theme.textTheme.bodyLarge?.fontFamily, 'Lora');
    expect(theme.textTheme.titleMedium?.fontFamily, 'Lora');
    expect(theme.textTheme.bodyMedium?.fontFamily, 'Inter');
    expect(theme.textTheme.labelLarge?.fontFamily, 'Inter');
    expect(theme.textTheme.bodySmall?.fontFamily, 'Roboto');
    expect(theme.textTheme.labelSmall?.fontFamily, 'Roboto');

    expect(theme.appBarTheme.titleTextStyle?.fontFamily, 'Playfair Display');
    expect(theme.textTheme.bodyMedium?.fontFamily, isNot('Canva Sans'));
  });

  testWidgets('LoginScreen applies edited API Base URL before signing in', (tester) async {
    Uri? capturedLoginUri;
    final mockHttp = MockClient((req) async {
      if (req.url.path == '/api/v1/auth/login') {
        capturedLoginUri = req.url;
        return http.Response(
          jsonEncode({
            'data': {
              'token': 'sanctum-token-url-sync',
              'user': {
                'public_id': 'user-uuid-url-sync',
                'name': 'Ibrahim Field Observer',
                'email': 'observer.dutse@emora.local',
                'assigned_state_id': 1,
                'assigned_lga_id': 6,
                'assigned_ward_id': 11,
              }
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/observers/my-assignment') {
        return http.Response(
          jsonEncode({
            'data': {
              'observer_code': 'EMR-JG-0001',
              'training_status': 'completed',
              'operational_status': 'active',
              'state': {'name': 'Jigawa State'},
              'lga': {'name': 'Dutse'},
              'ward': {'name': 'Dutse Central'},
              'polling_unit': {'name': 'Dutse Central Sample Observation Point 1'},
            }
          }),
          200,
        );
      }
      return http.Response(jsonEncode({'data': []}), 200);
    });

    final repo = OfflineQueueRepository(
      keyStore: InMemoryKeyStore(),
      useDiskPersistence: false,
    );
    final api = EmoraApiClient(baseUrl: 'http://10.0.2.2:8088', httpClient: mockHttp);
    final controller = AppController(
      repository: repo,
      apiClient: api,
      offlineModeDefault: true,
    );

    await tester.pumpWidget(EmoraFieldApp(controller: controller));

    await tester.ensureVisible(find.byKey(const Key('login_server_url_field')));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('login_server_url_field')),
      'http://127.0.0.1:8088',
    );
    await tester.enterText(
      find.byKey(const Key('login_password_field')),
      'Emora@2026!Secure',
    );
    await tester.ensureVisible(find.byKey(const Key('login_submit_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('login_submit_button')));
    await tester.pumpAndSettle();

    expect(controller.serverBaseUrl, 'http://127.0.0.1:8088');
    expect(capturedLoginUri?.host, '127.0.0.1');
    expect(capturedLoginUri?.port, 8088);
    expect(controller.isAuthenticated, isTrue);
  });

  testWidgets('SubmitResultScreen live-formats hundreds/millions with commas and submits raw integers', (tester) async {
    Map<String, dynamic>? postedPayload;
    final mockHttp = MockClient((req) async {
      if (req.url.path == '/api/v1/auth/login') {
        return http.Response(
          jsonEncode({
            'data': {
              'token': 'sanctum-token-commas',
              'user': {
                'public_id': 'user-uuid-commas',
                'name': 'Ibrahim Field Observer',
                'email': 'observer.dutse@emora.local',
                'assigned_state_id': 1,
                'assigned_lga_id': 6,
                'assigned_ward_id': 11,
                'assigned_polling_unit_id': 10,
              }
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/result-documents' && req.method == 'POST') {
        postedPayload = jsonDecode(req.body) as Map<String, dynamic>;
        return http.Response(
          jsonEncode({
            'data': {
              'public_id': 'res-comma-1',
              'discrepancy_flag': false,
              'discrepancy_notes': null,
            }
          }),
          201,
        );
      }
      return http.Response(jsonEncode({'data': []}), 200);
    });

    final repo = OfflineQueueRepository(
      keyStore: InMemoryKeyStore(),
      useDiskPersistence: false,
    );
    final api = EmoraApiClient(baseUrl: 'http://127.0.0.1:8088', httpClient: mockHttp);
    final controller = AppController(repository: repo, apiClient: api);
    await controller.login(email: 'observer.dutse@emora.local', password: 'Emora@2026!Secure');

    await tester.pumpWidget(EmoraFieldApp(controller: controller));
    await tester.pumpAndSettle();

    await tester.ensureVisible(find.byKey(const Key('tile_submit_result')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('tile_submit_result')));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('result_accredited_field')), '670879000000');
    await tester.enterText(find.byKey(const Key('result_apc_field')), '9898777646');
    await tester.pumpAndSettle();

    expect(find.text('670,879,000,000'), findsOneWidget);
    expect(find.text('9,898,777,646'), findsOneWidget);
    expect(find.text('Calculated Total Valid Votes Observed: 9,898,777,646'), findsOneWidget);

    await tester.ensureVisible(find.byKey(const Key('submit_result_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('submit_result_button')));
    await tester.pumpAndSettle();

    expect(postedPayload, isNotNull);
    expect(postedPayload!['accredited_voters_observed'], 670879000000);
    expect(postedPayload!['total_valid_votes_observed'], 9898777646);
    expect((postedPayload!['party_tallies'] as Map)['APC'], 9898777646);

    await tester.drag(find.byType(ListView), const Offset(0, -450));
    await tester.pumpAndSettle();
    expect(find.textContaining('Valid: 9,898,777,646 (APC 9,898,777,646)'), findsOneWidget);
    expect(find.textContaining('Accredited: 670,879,000,000'), findsOneWidget);
  });

  testWidgets('SubmitObservationScreen validates short descriptions and syncs valid observations cleanly', (tester) async {
    final mockHttp = MockClient((req) async {
      if (req.url.path == '/api/v1/auth/login') {
        return http.Response(
          jsonEncode({
            'data': {
              'token': 'sanctum-token-obs',
              'user': {
                'public_id': 'user-uuid-obs',
                'name': 'Ibrahim Field Observer',
                'email': 'observer.dutse@emora.local',
                'assigned_state_id': 1,
                'assigned_lga_id': 6,
                'assigned_ward_id': 11,
                'assigned_polling_unit_id': 10,
              }
            }
          }),
          200,
        );
      }
      if (req.url.path == '/api/v1/sync/batch' && req.method == 'POST') {
        final decoded = jsonDecode(req.body) as Map<String, dynamic>;
        final items = (decoded['items'] as List<dynamic>? ?? []);
        return http.Response(
          jsonEncode({
            'data': {
              'items_accepted': items.length,
              'items_deduplicated': 0,
              'items_rejected': 0,
              'results': items
                  .map((it) => {
                        'client_uuid': (it as Map<String, dynamic>)['client_uuid'],
                        'public_id': 'obs-synced-uuid-1',
                        'status': 'synced',
                      })
                  .toList(),
            }
          }),
          200,
        );
      }
      return http.Response(jsonEncode({'data': []}), 200);
    });

    final repo = OfflineQueueRepository(
      keyStore: InMemoryKeyStore(),
      useDiskPersistence: false,
    );
    final api = EmoraApiClient(baseUrl: 'http://127.0.0.1:8088', httpClient: mockHttp);
    final controller = AppController(repository: repo, apiClient: api);
    await controller.login(email: 'observer.dutse@emora.local', password: 'Emora@2026!Secure');

    await tester.pumpWidget(EmoraFieldApp(controller: controller));
    await tester.pumpAndSettle();

    await tester.ensureVisible(find.byKey(const Key('tile_submit_observation')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('tile_submit_observation')));
    await tester.pumpAndSettle();

    // Tapping submit with empty/too-short description surfaces validation error
    await tester.enterText(find.byKey(const Key('observation_description_field')), 'hi');
    await tester.ensureVisible(find.byKey(const Key('observation_submit_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('observation_submit_button')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('observation_validation_error')), findsOneWidget);
    expect(
      find.text('Please enter an observation description (at least 3 characters).'),
      findsAtLeastNWidgets(1),
    );
    expect(controller.observations.length, 0);

    // Let validation SnackBar clear before re-submitting valid observation
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();

    // Valid description syncs online and shows SYNCED in My Reports
    await tester.enterText(
      find.byKey(const Key('observation_description_field')),
      'Accreditation started smoothly at 08:30 WAT.',
    );
    await tester.ensureVisible(find.byKey(const Key('observation_submit_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('observation_submit_button')));
    await tester.pumpAndSettle();

    expect(controller.observations.length, 1);
    expect(controller.observations.first.syncState, SyncState.synced);
    expect(controller.pendingQueueCount, 0);
    expect(find.textContaining('Accreditation started smoothly at 08:30 WAT.'), findsOneWidget);
    expect(find.text('SYNCED'), findsOneWidget);
  });

  testWidgets('UploadEvidenceScreen picks a file, selects description from dropdown, and syncs via multipart API', (tester) async {
    String? uploadedDescription;
    String? uploadedFilename;

    final mockHttp = MockClient.streaming((req, bodyStream) async {
      final bodyBytes = await bodyStream.toBytes();
      final bodyStr = String.fromCharCodes(bodyBytes);
      if (req.url.path == '/api/v1/auth/login') {
        return http.StreamedResponse(
          Stream.value(utf8.encode(jsonEncode({
            'data': {
              'token': 'sanctum-token-ev',
              'user': {
                'public_id': 'user-uuid-ev',
                'name': 'Ibrahim Field Observer',
                'email': 'observer.dutse@emora.local',
                'assigned_state_id': 1,
                'assigned_lga_id': 6,
                'assigned_ward_id': 11,
                'assigned_polling_unit_id': 10,
              }
            }
          }))),
          200,
        );
      }
      if (req.url.path == '/api/v1/evidence' && req.method == 'POST') {
        if (bodyStr.contains('BVAS Device / Voter Accreditation Log')) {
          uploadedDescription = 'BVAS Device / Voter Accreditation Log';
        }
        if (bodyStr.contains('sample_ec8a.jpg')) {
          uploadedFilename = 'sample_ec8a.jpg';
        }
        return http.StreamedResponse(
          Stream.value(utf8.encode(jsonEncode({
            'data': {
              'public_id': 'ev-uuid-1',
              'sha256_hash': 'abc123',
            }
          }))),
          201,
        );
      }
      return http.StreamedResponse(Stream.value(utf8.encode(jsonEncode({'data': []}))), 200);
    });

    final repo = OfflineQueueRepository(
      keyStore: InMemoryKeyStore(),
      useDiskPersistence: false,
    );
    final api = EmoraApiClient(baseUrl: 'http://127.0.0.1:8088', httpClient: mockHttp);
    final controller = AppController(repository: repo, apiClient: api);
    await controller.login(email: 'observer.dutse@emora.local', password: 'Emora@2026!Secure');

    await tester.pumpWidget(MaterialApp(
      theme: EmoraTheme.light(),
      home: Scaffold(
        body: UploadEvidenceScreen(
          controller: controller,
          filePickerOverride: () async => const PickedEvidenceFile(
            filename: 'sample_ec8a.jpg',
            mimeType: 'image/jpeg',
            bytes: [0xFF, 0xD8, 0xFF, 0xE0, 0x00, 0x10, 0x4A, 0x46, 0x49, 0x46, 0x00, 0x01, 0xFF, 0xD9],
          ),
        ),
      ),
    ));
    await tester.pumpAndSettle();

    // Validation triggers if submit is pressed without selecting a file
    await tester.ensureVisible(find.byKey(const Key('queue_evidence_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('queue_evidence_button')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('evidence_validation_error')), findsOneWidget);
    expect(controller.evidenceQueue.length, 0);

    // Wait out validation SnackBar and pick file
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.byKey(const Key('pick_evidence_file_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('pick_evidence_file_button')));
    await tester.pumpAndSettle();

    expect(find.text('sample_ec8a.jpg'), findsOneWidget);
    expect(find.textContaining('SHA-256: '), findsOneWidget);

    // Select Evidence Description from dropdown
    await tester.ensureVisible(find.byKey(const Key('evidence_description_dropdown')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('evidence_description_dropdown')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('BVAS Device / Voter Accreditation Log').last);
    await tester.pumpAndSettle();

    // Upload & verify
    await tester.ensureVisible(find.byKey(const Key('queue_evidence_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('queue_evidence_button')));
    await tester.pumpAndSettle();

    expect(controller.evidenceQueue.length, 1);
    expect(controller.evidenceQueue.first.syncState, SyncState.synced);
    expect(controller.evidenceQueue.first.description, 'BVAS Device / Voter Accreditation Log');
    expect(uploadedDescription, 'BVAS Device / Voter Accreditation Log');
    expect(uploadedFilename, 'sample_ec8a.jpg');

    await tester.drag(find.byType(ListView), const Offset(0, -450));
    await tester.pumpAndSettle();
    expect(find.text('SYNCED'), findsOneWidget);
  });
}
