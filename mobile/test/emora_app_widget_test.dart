import 'dart:convert';

import 'package:emora_field/main.dart';
import 'package:emora_field/services/emora_api_client.dart';
import 'package:emora_field/services/offline_queue_repository.dart';
import 'package:emora_field/services/secure_key_store.dart';
import 'package:emora_field/state/app_controller.dart';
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
      if (req.url.path == '/api/v1/announcements') {
        return http.Response(jsonEncode({'data': []}), 200);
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
}
