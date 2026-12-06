import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

import 'screens/agents_forum_screen.dart';
import 'screens/dashboard_screen.dart';
import 'screens/emergency_guidance_screen.dart';
import 'screens/emergency_sos_screen.dart';
import 'screens/login_screen.dart';
import 'screens/my_assignment_screen.dart';
import 'screens/my_reports_screen.dart';
import 'screens/notifications_screen.dart';
import 'screens/polling_checklist_screen.dart';
import 'screens/profile_settings_screen.dart';
import 'screens/report_incident_screen.dart';
import 'screens/submit_observation_screen.dart';
import 'screens/submit_result_screen.dart';
import 'screens/upload_evidence_screen.dart';
import 'services/emora_api_client.dart';
import 'services/offline_queue_repository.dart';
import 'services/secure_key_store.dart';
import 'state/app_controller.dart';
import 'theme/emora_theme.dart';

String resolveDefaultApiUrl() {
  const definedUrl = String.fromEnvironment('EMORA_API_URL');
  if (definedUrl.isNotEmpty) return definedUrl;
  if (kIsWeb) {
    final scheme = Uri.base.scheme;
    final host = Uri.base.host;
    if ((scheme == 'http' || scheme == 'https') &&
        ((host != 'localhost' && host != '127.0.0.1') || Uri.base.port == 8088)) {
      return Uri.base.origin;
    }
    return 'http://127.0.0.1:8088';
  }
  return 'http://10.0.2.2:8088';
}

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final apiUrl = resolveDefaultApiUrl();
  final repo = OfflineQueueRepository(keyStore: FlutterSecureKeyStore());
  await repo.load();
  final api = EmoraApiClient(baseUrl: apiUrl);
  final controller = AppController(
    repository: repo,
    apiClient: api,
    enableLivePolling: true,
  );
  await controller.hydrateFromVault();
  runApp(EmoraFieldApp(controller: controller));
}

class EmoraFieldApp extends StatelessWidget {
  const EmoraFieldApp({super.key, required this.controller});

  final AppController controller;

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: controller,
      builder: (context, _) {
        return MaterialApp(
          title: 'E-Mora APC Field',
          debugShowCheckedModeBanner: false,
          theme: EmoraTheme.light(),
          home: controller.isAuthenticated
              ? _FieldShell(controller: controller)
              : LoginScreen(controller: controller),
        );
      },
    );
  }
}

class _FieldShell extends StatefulWidget {
  const _FieldShell({required this.controller});

  final AppController controller;

  @override
  State<_FieldShell> createState() => _FieldShellState();
}

class _FieldShellState extends State<_FieldShell> {
  String _currentRoute = 'dashboard';

  static const _menuItems = <String, String>{
    'dashboard': 'Dashboard',
    'emergency_sos': 'Emergency SOS',
    'agents_forum': 'Agents Group Forum',
    'polling_checklist': 'Election-Day Checklist',
    'submit_result': 'Submit Result Sheet',
    'my_assignment': 'My Assignment',
    'submit_observation': 'Submit Observation',
    'report_incident': 'Report Incident',
    'upload_evidence': 'Upload Evidence',
    'my_reports': 'My Reports',
    'notifications': 'Notifications',
    'emergency_guidance': 'Emergency Guidance',
    'profile_settings': 'Profile & Settings',
  };

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Row(
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(6),
              child: Image.asset(
                'assets/images/apc_logo.png',
                width: 30,
                height: 27,
                fit: BoxFit.cover,
              ),
            ),
            const SizedBox(width: 10),
            Flexible(
              child: Text(
                'E-Mora • ${_menuItems[_currentRoute] ?? 'Field'}',
                overflow: TextOverflow.ellipsis,
              ),
            ),
          ],
        ),
        actions: [
          IconButton(
            key: const Key('nav_notifications_icon'),
            icon: const Icon(Icons.notifications),
            onPressed: () => setState(() => _currentRoute = 'notifications'),
          ),
          IconButton(
            key: const Key('nav_profile_icon'),
            icon: const Icon(Icons.settings),
            onPressed: () => setState(() => _currentRoute = 'profile_settings'),
          ),
        ],
      ),
      drawer: Drawer(
        child: ListView(
          children: [
            DrawerHeader(
              decoration: const BoxDecoration(
                gradient: LinearGradient(
                  colors: [
                    EmoraPalette.primaryGreen,
                    EmoraPalette.deepForest,
                    EmoraPalette.skyBlueDeep,
                  ],
                ),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(8),
                    child: Image.asset(
                      'assets/images/apc_logo.png',
                      width: 44,
                      height: 40,
                      fit: BoxFit.cover,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    'E-Mora APC Field',
                    style: EmoraTypography.display(
                      color: EmoraPalette.crispWhite,
                      fontSize: 20,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  Text(
                    'Jigawa State • Non-Official Observation',
                    style: EmoraTypography.editorial(
                      color: const Color(0xFFECF9F0),
                      fontSize: 12,
                    ),
                  ),
                ],
              ),
            ),
            ..._menuItems.entries.map((entry) => ListTile(
                  selected: _currentRoute == entry.key,
                  title: Text(entry.value),
                  onTap: () {
                    setState(() => _currentRoute = entry.key);
                    Navigator.of(context).pop();
                  },
                )),
          ],
        ),
      ),
      body: Column(
        children: [
          const NonOfficialBanner(),
          Expanded(child: _buildScreen()),
        ],
      ),
      floatingActionButton: _currentRoute == 'agents_forum'
          ? null
          : FloatingActionButton.extended(
              key: const Key('fab_agents_forum'),
              backgroundColor: EmoraPalette.primaryGreen,
              foregroundColor: EmoraPalette.crispWhite,
              icon: const Icon(Icons.forum_rounded),
              label: const Text(
                'Agents Forum',
                style: TextStyle(fontWeight: FontWeight.w800),
              ),
              onPressed: () => setState(() => _currentRoute = 'agents_forum'),
            ),
      bottomNavigationBar: BottomNavigationBar(
        currentIndex: switch (_currentRoute) {
          'dashboard' => 0,
          'emergency_sos' => 1,
          'agents_forum' => 2,
          'submit_result' => 3,
          'my_reports' => 4,
          _ => 0,
        },
        selectedItemColor: EmoraPalette.primaryGreen,
        unselectedItemColor: Colors.black54,
        type: BottomNavigationBarType.fixed,
        onTap: (idx) {
          setState(() {
            _currentRoute = switch (idx) {
              0 => 'dashboard',
              1 => 'emergency_sos',
              2 => 'agents_forum',
              3 => 'submit_result',
              4 => 'my_reports',
              _ => 'dashboard',
            };
          });
        },
        items: const [
          BottomNavigationBarItem(icon: Icon(Icons.dashboard), label: 'Home'),
          BottomNavigationBarItem(icon: Icon(Icons.sos), label: 'SOS'),
          BottomNavigationBarItem(icon: Icon(Icons.forum), label: 'Forum'),
          BottomNavigationBarItem(icon: Icon(Icons.ballot), label: 'Results'),
          BottomNavigationBarItem(icon: Icon(Icons.list_alt), label: 'Reports'),
        ],
      ),
    );
  }

  Widget _buildScreen() {
    return switch (_currentRoute) {
      'my_assignment' => MyAssignmentScreen(controller: widget.controller),
      'polling_checklist' =>
        PollingChecklistScreen(controller: widget.controller),
      'submit_result' => SubmitResultScreen(controller: widget.controller),
      'emergency_sos' => EmergencySosScreen(
          controller: widget.controller,
          onCompleted: () => setState(() => _currentRoute = 'dashboard'),
        ),
      'submit_observation' => SubmitObservationScreen(
          controller: widget.controller,
          onSubmitted: () => setState(() => _currentRoute = 'my_reports'),
        ),
      'report_incident' => ReportIncidentScreen(
          controller: widget.controller,
          onSubmitted: () => setState(() => _currentRoute = 'my_reports'),
        ),
      'upload_evidence' => UploadEvidenceScreen(controller: widget.controller),
      'my_reports' => MyReportsScreen(controller: widget.controller),
      'notifications' => NotificationsScreen(controller: widget.controller),
      'agents_forum' => AgentsForumScreen(controller: widget.controller),
      'emergency_guidance' => const EmergencyGuidanceScreen(),
      'profile_settings' =>
        ProfileSettingsScreen(controller: widget.controller),
      _ => DashboardScreen(
          controller: widget.controller,
          onNavigate: (r) => setState(() => _currentRoute = r),
        ),
    };
  }
}
