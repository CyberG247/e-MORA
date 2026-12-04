import 'package:flutter/material.dart';

import '../models/field_models.dart';
import '../state/app_controller.dart';
import '../theme/emora_theme.dart';

class AgentsForumScreen extends StatefulWidget {
  const AgentsForumScreen({super.key, required this.controller});

  final AppController controller;

  @override
  State<AgentsForumScreen> createState() => _AgentsForumScreenState();
}

class _AgentsForumScreenState extends State<AgentsForumScreen> {
  static const Map<String, String> _topics = {
    '': 'All Topics',
    'general': 'General Q&A',
    'logistics': 'Logistics & Materials',
    'accreditation': 'Accreditation / BVAS',
    'safety': 'Safety & Escalation',
    'guidance': 'Control Room Guidance',
  };

  String _filterTopic = '';
  final String _composeTopic = 'general';
  ForumMessage? _replyTo;
  final _msgCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      widget.controller.loadForumMessages();
    });
  }

  @override
  void dispose() {
    _msgCtrl.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    final text = _msgCtrl.text.trim();
    if (text.isEmpty) return;

    final ok = await widget.controller.sendForumMessage(
      body: text,
      topic: _composeTopic,
      replyToMessageId: _replyTo?.id,
    );

    if (ok && mounted) {
      _msgCtrl.clear();
      setState(() => _replyTo = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final messages = widget.controller.forumMessages;

    return Column(
      children: [
        Container(
          width: double.infinity,
          color: const Color(0xFFFFFBEB),
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
          child: Row(
            children: [
              const Expanded(
                child: Text(
                  'Shared Jigawa Agents Group Chat — Non-Official Communication Only.',
                  style: TextStyle(
                    fontSize: 11,
                    fontWeight: FontWeight.w700,
                    color: Color(0xFF78350F),
                  ),
                ),
              ),
              IconButton(
                key: const Key('forum_refresh_button'),
                tooltip: 'Refresh Messages',
                icon: const Icon(Icons.refresh, size: 18, color: EmoraPalette.deepForest),
                onPressed: () => widget.controller.loadForumMessages(
                  topic: _filterTopic.isEmpty ? null : _filterTopic,
                ),
              ),
            ],
          ),
        ),
        SizedBox(
          height: 44,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
            children: _topics.entries.map((e) {
              final selected = _filterTopic == e.key;
              return Padding(
                padding: const EdgeInsets.only(right: 6),
                child: ChoiceChip(
                  label: Text(e.value, style: const TextStyle(fontSize: 11)),
                  selected: selected,
                  selectedColor: EmoraPalette.primaryGreen,
                  labelStyle: TextStyle(
                    color: selected ? EmoraPalette.crispWhite : EmoraPalette.darkCommand,
                    fontWeight: FontWeight.w700,
                  ),
                  onSelected: (_) {
                    setState(() => _filterTopic = e.key);
                    widget.controller.loadForumMessages(
                      topic: e.key.isEmpty ? null : e.key,
                    );
                  },
                ),
              );
            }).toList(),
          ),
        ),
        Expanded(
          child: messages.isEmpty
              ? const Center(
                  child: Text(
                    'No forum messages yet. Ask any operational question!',
                    style: TextStyle(color: Colors.black54, fontSize: 13),
                  ),
                )
              : ListView.builder(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                  itemCount: messages.length,
                  itemBuilder: (context, index) {
                    final m = messages[index];
                    return Card(
                      color: m.isMine
                          ? const Color(0xFFECFDF5)
                          : EmoraPalette.crispWhite,
                      margin: const EdgeInsets.only(bottom: 8),
                      child: Padding(
                        padding: const EdgeInsets.all(10),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Expanded(
                                  child: Text(
                                    '${m.authorName}${m.authorObserverCode != null ? ' (${m.authorObserverCode})' : ''} • ${m.authorLga}',
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w800,
                                      fontSize: 12,
                                      color: EmoraPalette.deepForest,
                                    ),
                                  ),
                                ),
                                Text(
                                  m.isPinned ? 'PINNED • ${m.timeLabel}' : m.timeLabel,
                                  style: TextStyle(
                                    fontSize: 11,
                                    fontWeight: m.isPinned ? FontWeight.bold : FontWeight.normal,
                                    color: m.isPinned ? EmoraPalette.advisoryGold : Colors.black54,
                                  ),
                                ),
                              ],
                            ),
                            if (m.replyToExcerpt != null) ...[
                              const SizedBox(height: 4),
                              Container(
                                padding: const EdgeInsets.all(6),
                                decoration: BoxDecoration(
                                  color: const Color(0xFFF1F5F9),
                                  borderRadius: BorderRadius.circular(6),
                                ),
                                child: Text(
                                  '${m.replyToAuthor ?? 'Agent'}: ${m.replyToExcerpt}',
                                  style: const TextStyle(fontSize: 11, color: Colors.black87),
                                ),
                              ),
                            ],
                            const SizedBox(height: 6),
                            Text(m.body, style: const TextStyle(fontSize: 13)),
                            const SizedBox(height: 4),
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Text(
                                  m.topicLabel,
                                  style: const TextStyle(
                                    fontSize: 10,
                                    fontWeight: FontWeight.w600,
                                    color: Colors.black54,
                                  ),
                                ),
                                TextButton(
                                  onPressed: () => setState(() => _replyTo = m),
                                  style: TextButton.styleFrom(
                                    minimumSize: Size.zero,
                                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                  ),
                                  child: const Text('Reply', style: TextStyle(fontSize: 11)),
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    );
                  },
                ),
        ),
        if (_replyTo != null)
          Container(
            color: const Color(0xFFECFDF5),
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    'Replying to ${_replyTo!.authorName}: ${_replyTo!.body}',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600),
                  ),
                ),
                TextButton(
                  onPressed: () => setState(() => _replyTo = null),
                  child: const Text('Cancel', style: TextStyle(fontSize: 11)),
                ),
              ],
            ),
          ),
        Container(
          color: EmoraPalette.crispWhite,
          padding: const EdgeInsets.all(10),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  key: const Key('forum_message_field'),
                  controller: _msgCtrl,
                  decoration: InputDecoration(
                    hintText: 'Ask polling agents anything...',
                    isDense: true,
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              SizedBox(
                width: 82,
                height: 44,
                child: ElevatedButton(
                  key: const Key('forum_send_button'),
                  onPressed: _send,
                  child: const Text('Send', style: TextStyle(fontWeight: FontWeight.bold)),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}
