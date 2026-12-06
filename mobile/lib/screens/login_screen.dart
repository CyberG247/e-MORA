import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, required this.controller});

  final AppController controller;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _emailCtrl = TextEditingController(text: 'observer.dutse@emora.local');
  final _passwordCtrl = TextEditingController();
  final _mfaCtrl = TextEditingController();
  late final TextEditingController _serverUrlCtrl;
  String? _connectionStatus;
  bool _connectionOk = false;

  @override
  void initState() {
    super.initState();
    _serverUrlCtrl = TextEditingController(text: widget.controller.serverBaseUrl);
  }

  @override
  void dispose() {
    _emailCtrl.dispose();
    _passwordCtrl.dispose();
    _mfaCtrl.dispose();
    _serverUrlCtrl.dispose();
    super.dispose();
  }

  Future<void> _testConnection() async {
    await widget.controller.updateServerBaseUrl(_serverUrlCtrl.text);
    final res = await widget.controller.testServerConnection();
    if (!mounted) return;
    setState(() {
      _connectionStatus = res;
      _connectionOk = res.startsWith('Connected');
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: Column(
          children: [
            const NonOfficialBanner(),
            Expanded(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(20),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    const SizedBox(height: 16),
                    Container(
                      padding: const EdgeInsets.all(18),
                      decoration: BoxDecoration(
                        gradient: const LinearGradient(
                          colors: [
                            EmoraPalette.primaryGreen,
                            EmoraPalette.deepForest,
                            EmoraPalette.skyBlueDeep,
                          ],
                        ),
                        borderRadius: BorderRadius.circular(16),
                      ),
                      child: Row(
                        children: [
                          ClipRRect(
                            borderRadius: BorderRadius.circular(10),
                            child: Image.asset(
                              'assets/images/apc_logo.png',
                              width: 52,
                              height: 48,
                              fit: BoxFit.cover,
                            ),
                          ),
                          const SizedBox(width: 14),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  'E-Mora Field',
                                  style: EmoraTypography.display(
                                    color: EmoraPalette.crispWhite,
                                    fontSize: 23,
                                    fontWeight: FontWeight.w800,
                                  ),
                                ),
                                const SizedBox(height: 2),
                                Text(
                                  'Jigawa State APC Polling Agent Console',
                                  style: EmoraTypography.editorial(
                                    color: const Color(0xFFECF9F0),
                                    fontSize: 12,
                                    fontWeight: FontWeight.w600,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 16),
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Row(
                              children: [
                                const Icon(Icons.verified_user,
                                    color: EmoraPalette.primaryGreen, size: 18),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: Text(
                                    'Device Security: Encrypted Offline Vault Ready (AES-256)',
                                    style: EmoraTypography.editorial(
                                      fontSize: 12,
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 16),
                            TextField(
                              key: const Key('login_email_field'),
                              controller: _emailCtrl,
                              decoration: const InputDecoration(
                                labelText: 'Observer Email',
                                border: OutlineInputBorder(),
                              ),
                            ),
                            const SizedBox(height: 12),
                            TextField(
                              key: const Key('login_password_field'),
                              controller: _passwordCtrl,
                              obscureText: true,
                              decoration: const InputDecoration(
                                labelText: 'Password',
                                border: OutlineInputBorder(),
                              ),
                            ),
                            const SizedBox(height: 12),
                            TextField(
                              key: const Key('login_mfa_field'),
                              controller: _mfaCtrl,
                              decoration: const InputDecoration(
                                labelText: 'MFA Code (if enabled)',
                                border: OutlineInputBorder(),
                              ),
                            ),
                            const SizedBox(height: 16),
                            if (widget.controller.statusMessage != null)
                              Padding(
                                padding: const EdgeInsets.only(bottom: 12),
                                child: Text(
                                  widget.controller.statusMessage!,
                                  style: const TextStyle(
                                    color: EmoraPalette.criticalCrimson,
                                    fontSize: 12,
                                  ),
                                ),
                              ),
                            ElevatedButton(
                              key: const Key('login_submit_button'),
                              onPressed: widget.controller.isBusy
                                  ? null
                                  : () async {
                                      await widget.controller.updateServerBaseUrl(
                                        _serverUrlCtrl.text,
                                        notifyStatus: false,
                                      );
                                      if (!mounted) return;
                                      _serverUrlCtrl.text = widget.controller.serverBaseUrl;
                                      await widget.controller.login(
                                        email: _emailCtrl.text.trim(),
                                        password: _passwordCtrl.text,
                                        mfaCode: _mfaCtrl.text.trim(),
                                      );
                                    },
                              child: widget.controller.isBusy
                                  ? const CircularProgressIndicator(
                                      color: EmoraPalette.crispWhite)
                                  : const Text('Sign In to Field Console'),
                            ),
                          ],
                        ),
                      ),
                    ),
                    const SizedBox(height: 12),
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            const Text(
                              'Control Room Server Endpoint',
                              style: TextStyle(
                                fontWeight: FontWeight.w800,
                                fontSize: 13,
                                color: EmoraPalette.deepForest,
                              ),
                            ),
                            const SizedBox(height: 8),
                            TextField(
                              key: const Key('login_server_url_field'),
                              controller: _serverUrlCtrl,
                              decoration: const InputDecoration(
                                labelText: 'API Base URL',
                                border: OutlineInputBorder(),
                                isDense: true,
                              ),
                            ),
                            const SizedBox(height: 8),
                            Wrap(
                              spacing: 8,
                              runSpacing: 6,
                              children: [
                                if (kIsWeb &&
                                    (Uri.base.scheme == 'http' ||
                                        Uri.base.scheme == 'https') &&
                                    Uri.base.host != 'localhost' &&
                                    Uri.base.host != '127.0.0.1')
                                  ActionChip(
                                    label: const Text('Current Site'),
                                    onPressed: () async {
                                      final originUrl = Uri.base.origin;
                                      _serverUrlCtrl.text = originUrl;
                                      await widget.controller
                                          .updateServerBaseUrl(originUrl);
                                    },
                                  ),
                                ActionChip(
                                  label: const Text('Emulator 10.0.2.2'),
                                  onPressed: () async {
                                    const targetUrl = kIsWeb
                                        ? 'http://127.0.0.1:8088'
                                        : 'http://10.0.2.2:8088';
                                    _serverUrlCtrl.text = targetUrl;
                                    await widget.controller.updateServerBaseUrl(targetUrl);
                                  },
                                ),
                                ActionChip(
                                  label: const Text('Local 127.0.0.1'),
                                  onPressed: () async {
                                    const targetUrl = 'http://127.0.0.1:8088';
                                    _serverUrlCtrl.text = targetUrl;
                                    await widget.controller.updateServerBaseUrl(targetUrl);
                                  },
                                ),
                              ],
                            ),
                            const SizedBox(height: 8),
                            OutlinedButton.icon(
                              key: const Key('login_test_connection_button'),
                              onPressed: _testConnection,
                              icon: const Icon(Icons.wifi_tethering),
                              label: const Text('Test Server Connection'),
                            ),
                            if (_connectionStatus != null) ...[
                              const SizedBox(height: 8),
                              Text(
                                _connectionStatus!,
                                style: TextStyle(
                                  fontSize: 12,
                                  fontWeight: FontWeight.w700,
                                  color: _connectionOk
                                      ? EmoraPalette.deepForest
                                      : EmoraPalette.criticalCrimson,
                                ),
                              ),
                            ],
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
