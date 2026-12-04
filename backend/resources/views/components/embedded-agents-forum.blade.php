@php
    $forumHeight = $height ?? '440px';
    $forumFetchUrl = $fetchUrl ?? route('forum.messages');
    $forumPostUrl = $postUrl ?? route('forum.messages.store');
    $forumPinBaseUrl = $pinBaseUrl ?? url('/forum/messages');
    $forumModerateBaseUrl = $moderateBaseUrl ?? url('/forum/messages');
    $forumCanPost = (bool) ($canPost ?? true);
    $forumCanModerate = (bool) ($canModerate ?? false);
@endphp

<div id="emora-agents-forum" style="background:#FFFFFF;border:1px solid #d7e3dc;border-top:4px solid #008751;border-radius:12px;overflow:hidden;box-shadow:0 4px 14px rgba(11,21,16,0.06);">
    <div style="background:#005A36;color:#FFFFFF;padding:12px 16px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;">
        <div>
            <div style="font-size:16px;font-weight:800;">Jigawa State Polling Agents General Forum</div>
            <div style="font-size:11px;color:#D1FAE5;">
                Shared Group Chat across all 27 LGAs &bull; Non-Official Internal Communication &bull; <span id="emora-forum-participants">0</span> Active Members
            </div>
        </div>
        <div style="display:flex;align-items:center;gap:8px;font-size:11px;font-weight:700;background:rgba(255,255,255,0.14);padding:4px 10px;border-radius:999px;">
            <span style="display:inline-block;width:8px;height:8px;border-radius:999px;background:#34D399;"></span>
            <span>Live Group Chat</span>
        </div>
    </div>

    <div style="background:#FFFBEB;border-bottom:1px solid #FDE68A;color:#78350F;padding:8px 14px;font-size:11px;font-weight:600;">
        Compliance Reminder: Never share voter choices, citizens' private information, unverified fraud claims as facts, or harassment.
    </div>

    <div id="emora-forum-pinned" style="display:none;background:#ECFDF5;border-bottom:1px solid #A7F3D0;padding:8px 14px;font-size:12px;"></div>

    <div id="emora-forum-topics" style="display:flex;flex-wrap:wrap;gap:6px;padding:10px 14px;border-bottom:1px solid #e2e8f0;background:#F6F9F7;">
        <button type="button" data-topic="" class="emora-topic-pill emora-topic-active">All Topics</button>
        @foreach(\App\Models\ChatMessage::TOPICS as $slug => $label)
            <button type="button" data-topic="{{ $slug }}" class="emora-topic-pill">{{ $label }}</button>
        @endforeach
    </div>

    <div id="emora-forum-feed" style="height:{{ $forumHeight }};overflow-y:auto;padding:14px;background:#F8FAF9;display:flex;flex-direction:column;gap:10px;">
        <div style="text-align:center;color:#64748b;font-size:13px;padding:24px 0;">Loading polling agents group chat...</div>
    </div>

    @if($forumCanPost)
        <div style="border-top:1px solid #d7e3dc;background:#FFFFFF;padding:12px 14px;">
            <div id="emora-forum-reply-bar" style="display:none;background:#ECFDF5;border:1px solid #A7F3D0;border-radius:8px;padding:6px 10px;margin-bottom:8px;font-size:12px;justify-content:space-between;align-items:center;gap:8px;">
                <span id="emora-forum-reply-label" style="color:#005A36;font-weight:600;"></span>
                <button type="button" id="emora-forum-reply-cancel" style="border:0;background:transparent;color:#991B1B;font-weight:800;cursor:pointer;font-size:11px;">Cancel</button>
            </div>

            <form id="emora-forum-form" style="display:flex;flex-direction:column;gap:8px;">
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                    <select id="emora-forum-topic-input" style="border:1px solid #cbd5e1;border-radius:8px;padding:7px 10px;font-size:12px;font-weight:700;color:#005A36;background:#F6F9F7;">
                        @foreach(\App\Models\ChatMessage::TOPICS as $slug => $label)
                            <option value="{{ $slug }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <span id="emora-forum-error" style="color:#DC2626;font-size:12px;font-weight:600;"></span>
                </div>
                <div style="display:flex;gap:8px;align-items:flex-end;">
                    <textarea id="emora-forum-input" rows="2" maxlength="2000" required placeholder="Ask a question to all Jigawa polling agents or share a helpful update..." style="flex:1;border:1px solid #cbd5e1;border-radius:8px;padding:9px 11px;font-size:13px;font-family:inherit;resize:vertical;"></textarea>
                    <button type="submit" id="emora-forum-send-btn" style="border:0;border-radius:8px;padding:11px 18px;background:#008751;color:#FFFFFF;font-size:13px;font-weight:800;cursor:pointer;white-space:nowrap;">Send</button>
                </div>
            </form>
        </div>
    @else
        <div style="border-top:1px solid #e2e8f0;background:#F8FAFC;padding:10px 14px;font-size:12px;color:#475569;text-align:center;">
            Read-Only Oversight View — Your role can monitor group forum discussions but cannot post messages.
        </div>
    @endif
</div>

<style>
    .emora-topic-pill {
        border: 1px solid #cbd5e1;
        background: #FFFFFF;
        color: #334155;
        border-radius: 999px;
        padding: 4px 11px;
        font-size: 11px;
        font-weight: 700;
        cursor: pointer;
    }
    .emora-topic-active {
        background: #008751;
        color: #FFFFFF;
        border-color: #008751;
    }
</style>

<script>
    (function () {
        const root = document.getElementById('emora-agents-forum');
        if (!root) return;

        const fetchUrl = @json($forumFetchUrl);
        const postUrl = @json($forumPostUrl);
        const pinBaseUrl = @json($forumPinBaseUrl);
        const moderateBaseUrl = @json($forumModerateBaseUrl);
        const csrfToken = @json(csrf_token());
        const canPost = @json($forumCanPost);
        const canModerate = @json($forumCanModerate);

        const feedEl = document.getElementById('emora-forum-feed');
        const pinnedEl = document.getElementById('emora-forum-pinned');
        const participantsEl = document.getElementById('emora-forum-participants');
        const topicsBar = document.getElementById('emora-forum-topics');
        const formEl = document.getElementById('emora-forum-form');
        const inputEl = document.getElementById('emora-forum-input');
        const topicInputEl = document.getElementById('emora-forum-topic-input');
        const errorEl = document.getElementById('emora-forum-error');
        const replyBar = document.getElementById('emora-forum-reply-bar');
        const replyLabel = document.getElementById('emora-forum-reply-label');
        const replyCancel = document.getElementById('emora-forum-reply-cancel');

        let activeTopic = '';
        let messages = [];
        let lastMessageId = 0;
        let replyToId = null;

        function esc(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function renderPinned(pinned) {
            if (!Array.isArray(pinned) || pinned.length === 0) {
                pinnedEl.style.display = 'none';
                pinnedEl.innerHTML = '';
                return;
            }
            pinnedEl.style.display = 'block';
            pinnedEl.innerHTML = pinned.map(function (m) {
                return `<div style="margin-bottom:4px;"><strong style="color:#005A36;">PINNED (${esc(m.author_name)}):</strong> ${esc(m.body)}</div>`;
            }).join('');
        }

        function renderFeed() {
            const wasNearBottom = feedEl.scrollHeight - feedEl.scrollTop - feedEl.clientHeight < 90;

            if (messages.length === 0) {
                feedEl.innerHTML = '<div style="text-align:center;color:#64748b;font-size:13px;padding:24px 0;">No messages in this topic yet. Start the conversation!</div>';
                return;
            }

            feedEl.innerHTML = messages.map(function (m) {
                const bg = m.is_mine ? '#ECFDF5' : '#FFFFFF';
                const border = m.is_mine ? '#008751' : '#e2e8f0';
                const agentBadge = m.author_observer_code
                    ? `<span style="background:#E2E8F0;color:#1E293B;padding:1px 6px;border-radius:999px;font-size:10px;font-weight:700;">${esc(m.author_observer_code)}</span>`
                    : `<span style="background:#FEF3C7;color:#92400E;padding:1px 6px;border-radius:999px;font-size:10px;font-weight:700;">${esc(m.author_role)}</span>`;
                const replyBlock = m.reply_to
                    ? `<div style="border-left:3px solid #008751;background:#F1F5F9;padding:4px 8px;border-radius:4px;font-size:11px;color:#334155;margin-bottom:6px;"><strong>${esc(m.reply_to.author_name)}:</strong> ${esc(m.reply_to.excerpt)}</div>`
                    : '';
                const modButtons = canModerate
                    ? `<button type="button" data-pin-id="${esc(m.public_id)}" style="border:0;background:transparent;color:#B4821E;font-size:11px;font-weight:700;cursor:pointer;">${m.is_pinned ? 'Unpin' : 'Pin'}</button>
                       ${m.is_moderated_hidden ? '' : `<button type="button" data-hide-id="${esc(m.public_id)}" style="border:0;background:transparent;color:#DC2626;font-size:11px;font-weight:700;cursor:pointer;">Hide</button>`}`
                    : '';
                const replyButton = (canPost && !m.is_moderated_hidden)
                    ? `<button type="button" data-reply-id="${esc(m.id)}" data-reply-author="${esc(m.author_name)}" data-reply-body="${esc(m.body)}" style="border:0;background:transparent;color:#008751;font-size:11px;font-weight:700;cursor:pointer;">Reply</button>`
                    : '';

                return `
                    <div style="background:${bg};border:1px solid ${border};border-radius:10px;padding:10px 12px;">
                        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:6px;margin-bottom:4px;">
                            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:6px;">
                                <strong style="font-size:13px;color:#0B1510;">${esc(m.author_name)}</strong>
                                ${agentBadge}
                                <span style="font-size:10px;color:#005A36;font-weight:700;">${esc(m.author_lga)}</span>
                                <span style="background:#F1F5F9;color:#475569;padding:1px 6px;border-radius:6px;font-size:10px;font-weight:600;">${esc(m.topic_label)}</span>
                            </div>
                            <span style="font-size:11px;color:#64748b;">${esc(m.time_label || m.created_ago || '')}</span>
                        </div>
                        ${replyBlock}
                        <div style="font-size:13px;color:${m.is_moderated_hidden ? '#64748b' : '#0B1510'};white-space:pre-wrap;word-break:break-word;">${esc(m.body)}</div>
                        <div style="margin-top:6px;display:flex;gap:12px;align-items:center;">
                            ${replyButton}
                            ${modButtons}
                        </div>
                    </div>
                `;
            }).join('');

            feedEl.querySelectorAll('[data-reply-id]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    replyToId = Number(btn.getAttribute('data-reply-id'));
                    const author = btn.getAttribute('data-reply-author');
                    const bodyText = btn.getAttribute('data-reply-body') || '';
                    replyLabel.textContent = `Replying to ${author}: "${bodyText.slice(0, 70)}"`;
                    replyBar.style.display = 'flex';
                    inputEl?.focus();
                });
            });

            feedEl.querySelectorAll('[data-pin-id]').forEach(function (btn) {
                btn.addEventListener('click', async function () {
                    const pid = btn.getAttribute('data-pin-id');
                    await fetch(`${pinBaseUrl}/${encodeURIComponent(pid)}/pin`, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                    });
                    loadMessages(true);
                });
            });

            feedEl.querySelectorAll('[data-hide-id]').forEach(function (btn) {
                btn.addEventListener('click', async function () {
                    const pid = btn.getAttribute('data-hide-id');
                    const reason = window.prompt('Enter moderation reason (audit logged):', 'Policy compliance review');
                    if (!reason || reason.trim().length < 3) return;
                    await fetch(`${moderateBaseUrl}/${encodeURIComponent(pid)}/moderate`, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                        body: JSON.stringify({ reason: reason.trim() })
                    });
                    loadMessages(true);
                });
            });

            if (wasNearBottom) {
                feedEl.scrollTop = feedEl.scrollHeight;
            }
        }

        async function loadMessages(fullReload) {
            const params = new URLSearchParams();
            if (activeTopic) params.set('topic', activeTopic);
            if (!fullReload && lastMessageId > 0) params.set('after_id', String(lastMessageId));

            try {
                const res = await fetch(`${fetchUrl}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const payload = await res.json();
                const data = payload.data || {};
                participantsEl.textContent = String(data.participants_count ?? 0);
                renderPinned(data.pinned || []);

                const incoming = Array.isArray(data.messages) ? data.messages : [];
                if (fullReload || lastMessageId === 0) {
                    messages = incoming;
                } else if (incoming.length > 0) {
                    const known = new Set(messages.map(m => m.id));
                    incoming.forEach(function (m) {
                        if (!known.has(m.id)) messages.push(m);
                    });
                }

                if (messages.length > 0) {
                    lastMessageId = Math.max.apply(null, messages.map(m => Number(m.id)));
                }
                if (fullReload || incoming.length > 0 || messages.length === 0) {
                    renderFeed();
                    if (fullReload) {
                        feedEl.scrollTop = feedEl.scrollHeight;
                    }
                }
            } catch (_) {
                // Keep UI responsive during temporary signal drops.
            }
        }

        topicsBar.querySelectorAll('[data-topic]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                topicsBar.querySelectorAll('[data-topic]').forEach(b => b.classList.remove('emora-topic-active'));
                btn.classList.add('emora-topic-active');
                activeTopic = btn.getAttribute('data-topic') || '';
                lastMessageId = 0;
                loadMessages(true);
            });
        });

        replyCancel?.addEventListener('click', function () {
            replyToId = null;
            replyBar.style.display = 'none';
        });

        formEl?.addEventListener('submit', async function (e) {
            e.preventDefault();
            errorEl.textContent = '';
            const body = (inputEl.value || '').trim();
            if (!body) return;

            try {
                const res = await fetch(postUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({
                        body: body,
                        topic: topicInputEl.value || 'general',
                        reply_to_message_id: replyToId
                    })
                });

                if (!res.ok) {
                    const err = await res.json().catch(() => ({}));
                    errorEl.textContent = err.message || 'Unable to send message.';
                    return;
                }

                inputEl.value = '';
                replyToId = null;
                replyBar.style.display = 'none';
                await loadMessages(false);
                feedEl.scrollTop = feedEl.scrollHeight;
            } catch (_) {
                errorEl.textContent = 'Network error while sending message.';
            }
        });

        loadMessages(true);
        window.setInterval(function () {
            loadMessages(false);
        }, 3500);
    })();
</script>
