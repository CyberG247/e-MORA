import 'dart:async';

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
  static const List<Color> _senderPalette = [
    Color(0xFFE62B34),
    Color(0xFF3BA656),
    Color(0xFF1E9FD0),
    Color(0xFF885623),
    Color(0xFF267D3E),
    Color(0xFF7C3AED),
  ];

  static const Color _chatCanvas = Color(0xFFEFEAE2);
  static const Color _outgoingGreen = Color(0xFFD9FDD3);
  static const Color _trayGray = Color(0xFFF0F2F5);

  ForumMessage? _replyTo;
  final _msgCtrl = TextEditingController();
  Timer? _pollTimer;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      widget.controller.loadForumMessages();
    });
    if (widget.controller.enableLivePolling) {
      _pollTimer = Timer.periodic(const Duration(seconds: 6), (_) {
        if (mounted && widget.controller.isOnline) {
          widget.controller.loadForumMessages();
        }
      });
    }
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _msgCtrl.dispose();
    super.dispose();
  }

  Color _colorFor(ForumMessage m) {
    final seed = m.authorId != 0
        ? m.authorId
        : m.authorName.codeUnits.fold<int>(0, (acc, c) => acc + c);
    return _senderPalette[seed.abs() % _senderPalette.length];
  }

  String _initials(String name) {
    final parts = name.trim().split(RegExp(r'\s+'));
    if (parts.length >= 2) {
      return '${parts[0][0]}${parts[1][0]}'.toUpperCase();
    }
    return name.trim().isEmpty
        ? 'AG'
        : name.trim().substring(0, name.trim().length >= 2 ? 2 : 1).toUpperCase();
  }

  Future<void> _send() async {
    final text = _msgCtrl.text.trim();
    if (text.isEmpty) return;

    final ok = await widget.controller.sendForumMessage(
      body: text,
      topic: 'general',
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

    return Container(
      color: _chatCanvas,
      child: Column(
        children: [
          Container(
            color: EmoraPalette.crispWhite,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            child: Row(
              children: [
                ClipRRect(
                  borderRadius: BorderRadius.circular(8),
                  child: Image.asset(
                    'assets/images/apc_logo.png',
                    width: 36,
                    height: 32,
                    fit: BoxFit.cover,
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Jigawa Polling Agents Forum',
                        style: EmoraTypography.display(
                          fontWeight: FontWeight.w800,
                          fontSize: 15,
                          color: const Color(0xFF111B21),
                        ),
                      ),
                      Text(
                        'Online • Shared 27 LGAs Group Chat',
                        style: EmoraTypography.editorial(
                          fontSize: 11,
                          fontWeight: FontWeight.w600,
                          color: EmoraPalette.primaryGreen,
                        ),
                      ),
                    ],
                  ),
                ),
                IconButton(
                  key: const Key('forum_refresh_button'),
                  tooltip: 'Refresh Messages',
                  icon: const Icon(
                    Icons.refresh,
                    size: 20,
                    color: EmoraPalette.deepForest,
                  ),
                  onPressed: () => widget.controller.loadForumMessages(),
                ),
              ],
            ),
          ),
          const Divider(height: 1, color: Color(0xFFE2E8F0)),
          Expanded(
            child: messages.isEmpty
                ? const Center(
                    child: Text(
                      'No messages yet. Say hello to fellow agents!',
                      style: TextStyle(color: Color(0xFF54656F), fontSize: 13),
                    ),
                  )
                : ListView.builder(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
                    itemCount: messages.length,
                    itemBuilder: (context, index) {
                      final m = messages[index];
                      final showDate = index == 0 ||
                          messages[index - 1].dateLabel != m.dateLabel;
                      return Column(
                        children: [
                          if (showDate)
                            Container(
                              margin: const EdgeInsets.symmetric(vertical: 6),
                              padding: const EdgeInsets.symmetric(
                                horizontal: 12,
                                vertical: 4,
                              ),
                              decoration: BoxDecoration(
                                color: EmoraPalette.crispWhite,
                                borderRadius: BorderRadius.circular(8),
                                boxShadow: const [
                                  BoxShadow(
                                    color: Color(0x14000000),
                                    blurRadius: 2,
                                  ),
                                ],
                              ),
                              child: Text(
                                m.dateLabel,
                                style: const TextStyle(
                                  fontSize: 11,
                                  fontWeight: FontWeight.w700,
                                  color: Color(0xFF54656F),
                                ),
                              ),
                            ),
                          _buildMessageBubble(m),
                        ],
                      );
                    },
                  ),
          ),
          if (_replyTo != null)
            Container(
              color: _trayGray,
              padding: const EdgeInsets.fromLTRB(12, 6, 12, 0),
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                decoration: BoxDecoration(
                  color: EmoraPalette.crispWhite,
                  borderRadius: BorderRadius.circular(8),
                  border: const Border(
                    left: BorderSide(color: EmoraPalette.primaryGreen, width: 4),
                  ),
                ),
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
                    GestureDetector(
                      onTap: () => setState(() => _replyTo = null),
                      child: const Icon(Icons.close, size: 16, color: EmoraPalette.criticalCrimson),
                    ),
                  ],
                ),
              ),
            ),
          Container(
            color: _trayGray,
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
            child: Row(
              children: [
                Expanded(
                  child: Container(
                    decoration: BoxDecoration(
                      color: EmoraPalette.crispWhite,
                      borderRadius: BorderRadius.circular(24),
                      boxShadow: const [
                        BoxShadow(color: Color(0x14000000), blurRadius: 2),
                      ],
                    ),
                    child: TextField(
                      key: const Key('forum_message_field'),
                      controller: _msgCtrl,
                      decoration: const InputDecoration(
                        hintText: 'Type a message',
                        isDense: true,
                        border: InputBorder.none,
                        contentPadding: EdgeInsets.symmetric(
                          horizontal: 16,
                          vertical: 11,
                        ),
                      ),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                SizedBox(
                  width: 44,
                  height: 44,
                  child: ElevatedButton(
                    key: const Key('forum_send_button'),
                    onPressed: _send,
                    style: ElevatedButton.styleFrom(
                      backgroundColor: EmoraPalette.primaryGreen,
                      foregroundColor: EmoraPalette.crispWhite,
                      padding: EdgeInsets.zero,
                      shape: const CircleBorder(),
                    ),
                    child: const Icon(Icons.send, size: 19),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildMessageBubble(ForumMessage m) {
    final senderColor = _colorFor(m);

    if (m.isMine) {
      return Align(
        alignment: Alignment.centerRight,
        child: Container(
          constraints: const BoxConstraints(maxWidth: 290),
          margin: const EdgeInsets.only(bottom: 6),
          padding: const EdgeInsets.fromLTRB(11, 8, 10, 6),
          decoration: const BoxDecoration(
            color: _outgoingGreen,
            borderRadius: BorderRadius.only(
              topLeft: Radius.circular(14),
              bottomLeft: Radius.circular(14),
              bottomRight: Radius.circular(14),
            ),
            boxShadow: [BoxShadow(color: Color(0x18000000), blurRadius: 2)],
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (m.replyToExcerpt != null) _replyBox(m),
              Text(
                m.body,
                style: EmoraTypography.editorial(
                  fontSize: 13.5,
                  fontWeight: FontWeight.w400,
                  color: const Color(0xFF111B21),
                ),
              ),
              const SizedBox(height: 2),
              Row(
                mainAxisSize: MainAxisSize.min,
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  Text(
                    m.timeLabel,
                    style: EmoraTypography.data(
                      fontSize: 10.5,
                      fontWeight: FontWeight.w500,
                      color: const Color(0xFF667781),
                    ),
                  ),
                  const SizedBox(width: 3),
                  const Icon(Icons.done_all, size: 14, color: Color(0xFF0284C7)),
                ],
              ),
            ],
          ),
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          CircleAvatar(
            radius: 14,
            backgroundColor: senderColor.withValues(alpha: 0.14),
            child: Text(
              _initials(m.authorName),
              style: TextStyle(
                color: senderColor,
                fontSize: 10,
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
          const SizedBox(width: 6),
          Flexible(
            child: InkWell(
              onTap: () => setState(() => _replyTo = m),
              borderRadius: BorderRadius.circular(14),
              child: Container(
                constraints: const BoxConstraints(maxWidth: 280),
                padding: const EdgeInsets.fromLTRB(11, 7, 10, 6),
                decoration: const BoxDecoration(
                  color: EmoraPalette.crispWhite,
                  borderRadius: BorderRadius.only(
                    topRight: Radius.circular(14),
                    bottomLeft: Radius.circular(14),
                    bottomRight: Radius.circular(14),
                  ),
                  boxShadow: [BoxShadow(color: Color(0x18000000), blurRadius: 2)],
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Flexible(
                          child: Text(
                            m.authorName,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontWeight: FontWeight.w800,
                              fontSize: 12.5,
                              color: senderColor,
                            ),
                          ),
                        ),
                        const SizedBox(width: 6),
                        Text(
                          m.authorLga,
                          style: const TextStyle(
                            fontSize: 10,
                            color: Color(0xFF667781),
                          ),
                        ),
                      ],
                    ),
                    if (m.replyToExcerpt != null) _replyBox(m),
                    const SizedBox(height: 2),
                    Text(
                      m.body,
                      style: EmoraTypography.editorial(
                        fontSize: 13.5,
                        fontWeight: FontWeight.w400,
                        color: const Color(0xFF111B21),
                      ),
                    ),
                    const SizedBox(height: 2),
                    Align(
                      alignment: Alignment.bottomRight,
                      child: Text(
                        m.timeLabel,
                        style: EmoraTypography.data(
                          fontSize: 10.5,
                          fontWeight: FontWeight.w500,
                          color: const Color(0xFF667781),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _replyBox(ForumMessage m) {
    return Container(
      margin: const EdgeInsets.only(top: 4, bottom: 4),
      padding: const EdgeInsets.all(6),
      decoration: BoxDecoration(
        color: const Color(0xFFF1F5F9),
        borderRadius: BorderRadius.circular(6),
        border: const Border(
          left: BorderSide(color: EmoraPalette.primaryGreen, width: 3),
        ),
      ),
      child: Text(
        '${m.replyToAuthor ?? 'Agent'}: ${m.replyToExcerpt}',
        style: const TextStyle(fontSize: 11, color: Colors.black87),
      ),
    );
  }
}
