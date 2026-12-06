import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

String formatDigitsWithCommas(String digits) {
  final clean = digits.replaceAll(RegExp(r'[^0-9]'), '');
  if (clean.isEmpty) return '';
  final normalized =
      clean.length > 1 ? clean.replaceFirst(RegExp(r'^0+(?=\d)'), '') : clean;
  return normalized.replaceAllMapped(
    RegExp(r'\B(?=(\d{3})+(?!\d))'),
    (_) => ',',
  );
}

String formatIntWithCommas(int value) {
  if (value < 0) return '-${formatDigitsWithCommas(value.abs().toString())}';
  if (value == 0) return '0';
  return formatDigitsWithCommas(value.toString());
}

class ThousandsSeparatorInputFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final digits = newValue.text.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.isEmpty) {
      return const TextEditingValue(
        text: '',
        selection: TextSelection.collapsed(offset: 0),
      );
    }

    final formatted = formatDigitsWithCommas(digits);
    final selectionEnd = newValue.selection.end.clamp(0, newValue.text.length);
    final digitsRight = newValue.text
        .substring(selectionEnd)
        .replaceAll(RegExp(r'[^0-9]'), '')
        .length;

    int offset = formatted.length;
    if (digitsRight > 0) {
      int seen = 0;
      for (int i = formatted.length - 1; i >= 0; i--) {
        if (formatted.codeUnitAt(i) >= 48 && formatted.codeUnitAt(i) <= 57) {
          seen++;
          if (seen == digitsRight) {
            offset = i;
            break;
          }
        }
      }
    }

    return TextEditingValue(
      text: formatted,
      selection: TextSelection.collapsed(offset: offset),
    );
  }
}

class SubmitResultScreen extends StatefulWidget {
  const SubmitResultScreen({super.key, required this.controller});

  final AppController controller;

  @override
  State<SubmitResultScreen> createState() => _SubmitResultScreenState();
}

class _SubmitResultScreenState extends State<SubmitResultScreen> {
  String _electionType = 'governorship';
  final _accreditedCtrl = TextEditingController(text: '0');
  final _apcCtrl = TextEditingController(text: '0');
  final _pdpCtrl = TextEditingController(text: '0');
  final _adcCtrl = TextEditingController(text: '0');
  final _ndcCtrl = TextEditingController(text: '0');
  final _nnppCtrl = TextEditingController(text: '0');
  final _apmCtrl = TextEditingController(text: '0');
  final _accordCtrl = TextEditingController(text: '0');

  @override
  void dispose() {
    _accreditedCtrl.dispose();
    _apcCtrl.dispose();
    _pdpCtrl.dispose();
    _adcCtrl.dispose();
    _ndcCtrl.dispose();
    _nnppCtrl.dispose();
    _apmCtrl.dispose();
    _accordCtrl.dispose();
    super.dispose();
  }

  int _intVal(TextEditingController c) =>
      int.tryParse(c.text.replaceAll(',', '').trim()) ?? 0;

  int get _totalValid =>
      _intVal(_apcCtrl) +
      _intVal(_pdpCtrl) +
      _intVal(_adcCtrl) +
      _intVal(_ndcCtrl) +
      _intVal(_nnppCtrl) +
      _intVal(_apmCtrl) +
      _intVal(_accordCtrl);

  bool get _overVoting {
    final acc = _intVal(_accreditedCtrl);
    return acc > 0 && _totalValid > acc;
  }

  Future<void> _submit() async {
    await widget.controller.submitResultSheet(
      electionType: _electionType,
      accreditedVotersObserved: _intVal(_accreditedCtrl),
      apcVotes: _intVal(_apcCtrl),
      pdpVotes: _intVal(_pdpCtrl),
      adcVotes: _intVal(_adcCtrl),
      ndcVotes: _intVal(_ndcCtrl),
      nnppVotes: _intVal(_nnppCtrl),
      apmVotes: _intVal(_apmCtrl),
      accordVotes: _intVal(_accordCtrl),
    );

    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          backgroundColor: EmoraPalette.primaryGreen,
          content: Text(
            widget.controller.statusMessage ?? 'Result Sheet recorded.',
          ),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final assignment = widget.controller.assignment;
    final submissions = widget.controller.resultSubmissions;

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            color: const Color(0xFFECF8FD),
            borderRadius: BorderRadius.circular(10),
            border: Border.all(color: EmoraPalette.skyBlueDeep),
          ),
          child: Text(
            'INTERNAL FORM EC8A LOGGING (NON-OFFICIAL): Party agent figures never alter or certify INEC official results. Conflicting peer submissions automatically flag for Control Room human review.',
            style: EmoraTypography.editorial(
              fontSize: 11.5,
              fontWeight: FontWeight.w600,
              color: const Color(0xFF0C6382),
            ),
          ),
        ),
        const SizedBox(height: 12),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  'Unit: ${assignment?.pollingUnitName ?? 'Assigned Polling Unit'}',
                  style: EmoraTypography.display(
                    fontWeight: FontWeight.w700,
                    fontSize: 15,
                    color: EmoraPalette.deepForest,
                  ),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _electionType,
                  decoration: const InputDecoration(
                    labelText: 'Election Type',
                    border: OutlineInputBorder(),
                  ),
                  items: const [
                    DropdownMenuItem(value: 'governorship', child: Text('Governorship')),
                    DropdownMenuItem(value: 'presidential', child: Text('Presidential')),
                    DropdownMenuItem(value: 'senatorial', child: Text('Senatorial')),
                    DropdownMenuItem(value: 'house_of_reps', child: Text('House of Representatives')),
                    DropdownMenuItem(value: 'state_assembly', child: Text('State House of Assembly')),
                  ],
                  onChanged: (v) => setState(() => _electionType = v ?? 'governorship'),
                ),
                const SizedBox(height: 12),
                _numField(
                  key: const Key('result_accredited_field'),
                  controller: _accreditedCtrl,
                  label: 'Accredited Voters (BVAS Observed)',
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: _numField(
                        key: const Key('result_apc_field'),
                        controller: _apcCtrl,
                        label: 'APC Votes',
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: _numField(
                        key: const Key('result_pdp_field'),
                        controller: _pdpCtrl,
                        label: 'PDP Votes',
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: _numField(
                        key: const Key('result_adc_field'),
                        controller: _adcCtrl,
                        label: 'ADC Votes',
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: _numField(
                        key: const Key('result_ndc_field'),
                        controller: _ndcCtrl,
                        label: 'NDC Votes',
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: _numField(
                        key: const Key('result_nnpp_field'),
                        controller: _nnppCtrl,
                        label: 'NNPP Votes',
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: _numField(
                        key: const Key('result_apm_field'),
                        controller: _apmCtrl,
                        label: 'APM Votes',
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                _numField(
                  key: const Key('result_accord_field'),
                  controller: _accordCtrl,
                  label: 'ACCORD Votes',
                ),
                const SizedBox(height: 12),
                Container(
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: _overVoting
                        ? const Color(0xFFFEF2F2)
                        : const Color(0xFFECF9F0),
                    borderRadius: BorderRadius.circular(8),
                    border: Border.all(
                      color: _overVoting
                          ? EmoraPalette.criticalCrimson
                          : EmoraPalette.primaryGreen,
                    ),
                  ),
                  child: Text(
                    _overVoting
                        ? 'WARNING: Total Valid Votes (${formatIntWithCommas(_totalValid)}) exceeds Accredited Voters (${formatIntWithCommas(_intVal(_accreditedCtrl))}).'
                        : 'Calculated Total Valid Votes Observed: ${formatIntWithCommas(_totalValid)}',
                    style: EmoraTypography.data(
                      fontWeight: FontWeight.w800,
                      fontSize: 12.5,
                      color: _overVoting
                          ? EmoraPalette.criticalCrimson
                          : EmoraPalette.deepForest,
                    ),
                  ),
                ),
                const SizedBox(height: 14),
                ElevatedButton.icon(
                  key: const Key('submit_result_button'),
                  onPressed: widget.controller.isBusy ? null : _submit,
                  icon: const Icon(Icons.fact_check),
                  label: const Text(
                    'SUBMIT NON-OFFICIAL RESULT SHEET',
                    style: TextStyle(fontWeight: FontWeight.w800),
                  ),
                ),
              ],
            ),
          ),
        ),
        if (submissions.isNotEmpty) ...[
          const SizedBox(height: 12),
          Text(
            'My Submitted Result Sheets',
            style: EmoraTypography.display(fontWeight: FontWeight.w700, fontSize: 16),
          ),
          const SizedBox(height: 6),
          ...submissions.map((s) => Card(
                child: ListTile(
                  leading: Icon(
                    s.discrepancyFlag ? Icons.report_problem : Icons.check_circle,
                    color: s.discrepancyFlag
                        ? EmoraPalette.criticalCrimson
                        : EmoraPalette.primaryGreen,
                  ),
                  title: Text(
                    '${s.electionType.toUpperCase()} • Valid: ${formatIntWithCommas(s.totalValidVotes)} (APC ${formatIntWithCommas(s.apcVotes)})',
                    style: EmoraTypography.data(fontWeight: FontWeight.w700, fontSize: 13),
                  ),
                  subtitle: Text(
                    s.discrepancyFlag
                        ? (s.discrepancyNotes ?? 'Discrepancy flagged for human review')
                        : 'Accredited: ${formatIntWithCommas(s.accreditedVotersObserved)} • Status: ${s.syncState.name.toUpperCase()}',
                    style: EmoraTypography.editorial(fontSize: 11.5),
                  ),
                ),
              )),
        ],
      ],
    );
  }

  Widget _numField({
    required Key key,
    required TextEditingController controller,
    required String label,
  }) {
    return TextField(
      key: key,
      controller: controller,
      keyboardType: TextInputType.number,
      inputFormatters: [ThousandsSeparatorInputFormatter()],
      style: EmoraTypography.data(fontSize: 14.5, fontWeight: FontWeight.w700),
      onChanged: (_) => setState(() {}),
      decoration: InputDecoration(
        labelText: label,
        border: const OutlineInputBorder(),
        isDense: true,
      ),
    );
  }
}
