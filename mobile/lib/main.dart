import 'package:flutter/material.dart';

import 'screens/agents_forum_screen.dart';
import 'screens/dashboard_screen.dart';
import 'screens/emergency_guidance_screen.dart';
import 'screens/emergency_sos_screen.dart';
import 'screens/login_screen.dart';
import 'screens/my_assignment_screen.dart';
import 'screens/my_reports_screen.dart';
import 'screens/notifications_screen.dart';
import 'screens/profile_settings_screen.dart';
import 'screens/report_incident_screen.dart';
import 'screens/submit_observation_screen.dart';
import 'screens/upload_evidence_screen.dart';
import 'services/emora_api_client.dart';
import 'services/offline_queue_repository.dart';
import 'services/secure_key_store.dart';
import 'state/app_controller.dart';
import 'theme/emora_theme.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  final repo = OfflineQueueRepository(keyStore: FlutterSecureKeyStore());
  final api = EmoraApiClient(baseUrl: 'https://emora.example.ng');
  final controller = AppController(repository: repo, apiClient: api);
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
          title: 'E-Mora Field',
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
    'my_assignment': 'My Assignment',
    'submit_observation': 'Submit Observation',
    'report_incident': 'Report Incident',
    'upload_evidence': 'Upload Evidence',
    'my_reports': 'My Reports',
    'notifications': 'Notifications',
    'agents_forum': 'Agents Group Forum',
    'emergency_guidance': 'Emergency Guidance',
    'profile_settings': 'Profile & Settings',
  };

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text('E-Mora • ${_menuItems[_currentRoute] ?? 'Field'}'),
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
            const DrawerHeader(
              decoration: BoxDecoration(color: EmoraPalette.primaryGreen),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  Text('E-Mora Field',
                      style: TextStyle(
                          color: EmoraPalette.crispWhite,
                          fontSize: 22,
                          fontWeight: FontWeight.bold)),
                  Text('Non-Official Internal Observation',
                      style: TextStyle(color: Color(0xFFD1FAE5), fontSize: 12)),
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
      bottomNavigationBar: BottomNavigationBar(
        currentIndex: switch (_currentRoute) {
          'dashboard' => 0,
          'submit_observation' => 1,
          'report_incident' => 2,
          'my_reports' => 3,
          _ => 0,
        },
        selectedItemColor: EmoraPalette.primaryGreen,
        unselectedItemColor: Colors.black54,
        type: BottomNavigationBarType.fixed,
        onTap: (idx) {
          setState(() {
            _currentRoute = switch (idx) {
              0 => 'dashboard',
              1 => 'submit_observation',
              2 => 'report_incident',
              3 => 'my_reports',
              _ => 'dashboard',
            };
          });
        },
        items: const [
          BottomNavigationBarItem(
              icon: Icon(Icons.dashboard), label: 'Home'),
          BottomNavigationBarItem(
              icon: Icon(Icons.visibility), label: 'Observe'),
          BottomNavigationBarItem(
              icon: Icon(Icons.warning), label: 'Incident'),
          BottomNavigationBarItem(
              icon: Icon(Icons.list_alt), label: 'Reports'),
        ],
      ),
    );
  }

  Widget _buildScreen() {
    return switch (_currentRoute) {
      'my_assignment' => MyAssignmentScreen(controller: widget.controller),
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
