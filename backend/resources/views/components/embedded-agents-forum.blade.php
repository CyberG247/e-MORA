@php
    $forumHeight = $height ?? '480px';
    $forumFetchUrl = $fetchUrl ?? route('forum.messages');
    $forumPostUrl = $postUrl ?? route('forum.messages.store');
    $forumPinBaseUrl = $pinBaseUrl ?? url('/forum/messages');
    $forumModerateBaseUrl = $moderateBaseUrl ?? url('/forum/messages');
    $forumCanPost = (bool) ($canPost ?? true);
    $forumCanModerate = (bool) ($canModerate ?? false);

    $wallpaperSvg = rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="140" height="140" viewBox="0 0 140 140"><g fill="none" stroke="#B7AEA0" stroke-opacity="0.22" stroke-width="1.2"><rect x="16" y="18" width="22" height="16" rx="4"/><path d="M22 34l-4 5 1-5"/><circle cx="88" cy="28" r="10"/><path d="M84 28l3 3 5-6"/><path d="M114 78c0-6 5-10 11-10s11 4 11 10-5 10-11 10c-2 0-4-.5-6-1.4L112 90l2-6c-.1-1.9 0-3.9 0-6z"/><rect x="28" y="88" width="24" height="18" rx="5"/><path d="M33 95h14M33 100h9"/><circle cx="86" cy="112" r="8"/><path d="M58 54l6 6M64 54l-6 6"/></g></svg>');
@endphp

<div id="emora-agents-forum" class="emora-wa-shell">
    {{-- Top WhatsApp-style Header --}}
    <div class="emora-wa-header">
        <div style="display:flex;align-items:center;gap:12px;min-width:0;">
            <div style="position:relative;flex-shrink:0;">
                <div style="width:40px;height:40px;border-radius:9999px;background:linear-gradient(135deg,#008751,#005A36);color:#FFFFFF;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;box-shadow:0 1px 3px rgba(0,0,0,0.14);">
                    JG
                </div>
                <span style="position:absolute;bottom:0;right:0;width:10px;height:10px;border-radius:9999px;background:#22C55E;border:2px solid #FFFFFF;"></span>
            </div>
            <div style="min-width:0;">
                <div style="font-size:15px;font-weight:800;color:#111B21;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                    Jigawa State Polling Agents General Forum
                </div>
                <div style="font-size:12px;color:#008751;font-weight:600;">
                    Online &bull; <span id="emora-forum-participants">0</span> Active Members across 27 LGAs
                </div>
            </div>
        </div>
        <div style="display:flex;align-items:center;gap:6px;">
            <button type="button" id="emora-toggle-topics-btn" title="Filter Topics" class="emora-wa-icon-btn">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
            </button>
            <button type="button" id="emora-forum-refresh-btn" title="Refresh Chat" class="emora-wa-icon-btn">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
            </button>
        </div>
    </div>

    {{-- Thin Non-Official Compliance Strip --}}
    <div style="background:#FFFBEB;border-bottom:1px solid #FDE68A;color:#78350F;padding:5px 14px;font-size:11px;font-weight:600;text-align:center;">
        Internal Non-Official Agents Chat &bull; Never share voter choices or unverified allegations as facts.
    </div>

    {{-- Pinned Strip --}}
    <div id="emora-forum-pinned" style="display:none;background:#E7F8EE;border-bottom:1px solid #BBF7D0;padding:7px 14px;font-size:12px;color:#065F46;"></div>

    {{-- Collapsible Topic Filter Pills --}}
    <div id="emora-forum-topics" style="display:none;flex-wrap:wrap;gap:6px;padding:8px 14px;border-bottom:1px solid #E2E8F0;background:#F8FAFC;">
        <button type="button" data-topic="" class="emora-topic-pill emora-topic-active">All Topics</button>
        @foreach(\App\Models\ChatMessage::TOPICS as $slug => $label)
            <button type="button" data-topic="{{ $slug }}" class="emora-topic-pill">{{ $label }}</button>
        @endforeach
    </div>

    {{-- WhatsApp-style Patterned Chat Canvas --}}
    <div id="emora-forum-feed" class="emora-wa-canvas" style="height:{{ $forumHeight }};background-image:url('data:image/svg+xml,{{ $wallpaperSvg }}');">
        <div style="text-align:center;color:#54656F;font-size:13px;padding:24px 0;">Loading polling agents group chat...</div>
    </div>

    {{-- Bottom Floating Pill Input Bar --}}
    @if($forumCanPost)
        <div class="emora-wa-composer-tray">
            <div id="emora-forum-reply-bar" style="display:none;background:#FFFFFF;border-left:4px solid #008751;border-radius:8px;padding:6px 10px;margin-bottom:8px;font-size:12px;justify-content:space-between;align-items:center;gap:8px;box-shadow:0 1px 2px rgba(0,0,0,0.08);">
                <span id="emora-forum-reply-label" style="color:#005A36;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>
                <button type="button" id="emora-forum-reply-cancel" style="border:0;background:transparent;color:#DC2626;font-weight:800;cursor:pointer;font-size:12px;">&#10005;</button>
            </div>
            <div id="emora-forum-error" style="color:#DC2626;font-size:11px;font-weight:700;margin-bottom:4px;"></div>

            <form id="emora-forum-form" style="display:flex;align-items:flex-end;gap:8px;">
                <div class="emora-wa-pill">
                    <select id="emora-forum-topic-input" aria-label="Message topic" class="emora-wa-topic-select">
                        @foreach(\App\Models\ChatMessage::TOPICS as $slug => $label)
                            <option value="{{ $slug }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <textarea id="emora-forum-input" rows="1" maxlength="2000" required placeholder="Type a message" class="emora-wa-textarea"></textarea>
                </div>
                <button type="submit" id="emora-forum-send-btn" title="Send message" class="emora-wa-send-btn">
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="currentColor"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
                </button>
            </form>
        </div>
    @else
        <div style="border-top:1px solid #E2E8F0;background:#F0F2F5;padding:10px 14px;font-size:12px;color:#54656F;text-align:center;">
            Read-Only Oversight Mode &mdash; Authorised auditors &amp; viewers can monitor chat without posting.
        </div>
    @endif
</div>

<style>
    .emora-wa-shell {
        background: #EFEAE2;
        border: 1px solid #D1D7DB;
        border-radius: 14px;
        overflow: hidden;
        box-shadow: 0 6px 22px rgba(11, 21, 16, 0.08);
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    .emora-wa-header {
        background: #FFFFFF;
        border-bottom: 1px solid #E2E8F0;
        padding: 10px 14px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
    }
    .emora-wa-icon-btn {
        border: 0;
        background: #F1F5F9;
        color: #334155;
        width: 34px;
        height: 34px;
        border-radius: 9999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }
    .emora-wa-icon-btn:hover {
        background: #E2E8F0;
        color: #008751;
    }
    .emora-wa-canvas {
        overflow-y: auto;
        padding: 14px 14px 18px;
        background-color: #EFEAE2;
        background-repeat: repeat;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .emora-wa-date-pill {
        align-self: center;
        background: rgba(255, 255, 255, 0.94);
        color: #54656F;
        font-size: 11px;
        font-weight: 700;
        padding: 4px 12px;
        border-radius: 8px;
        box-shadow: 0 1px 2px rgba(11, 20, 26, 0.12);
        margin: 6px 0;
    }
    .emora-wa-row {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        width: 100%;
    }
    .emora-wa-row-mine {
        justify-content: flex-end;
    }
    .emora-wa-avatar {
        width: 30px;
        height: 30px;
        border-radius: 9999px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 800;
        flex-shrink: 0;
        margin-top: 2px;
        box-shadow: 0 1px 2px rgba(0,0,0,0.1);
    }
    .emora-wa-bubble {
        position: relative;
        max-width: min(78%, 540px);
        padding: 7px 10px 6px 11px;
        box-shadow: 0 1px 2px rgba(11, 20, 26, 0.13);
        font-size: 13.5px;
        line-height: 1.4;
        color: #111B21;
        word-break: break-word;
    }
    .emora-wa-bubble-in {
        background: #FFFFFF;
        border-radius: 0 12px 12px 12px;
    }
    .emora-wa-bubble-in::before {
        content: "";
        position: absolute;
        top: 0;
        left: -7px;
        width: 0;
        height: 0;
        border-top: 8px solid #FFFFFF;
        border-left: 8px solid transparent;
    }
    .emora-wa-bubble-out {
        background: #D9FDD3;
        border-radius: 12px 0 12px 12px;
    }
    .emora-wa-bubble-out::before {
        content: "";
        position: absolute;
        top: 0;
        right: -7px;
        width: 0;
        height: 0;
        border-top: 8px solid #D9FDD3;
        border-right: 8px solid transparent;
    }
    .emora-wa-meta-row {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 6px;
        margin-top: 2px;
        font-size: 10.5px;
        color: #667781;
    }
    .emora-wa-composer-tray {
        background: #F0F2F5;
        padding: 8px 12px;
        border-top: 1px solid #D1D7DB;
    }
    .emora-wa-pill {
        flex: 1;
        display: flex;
        align-items: center;
        gap: 6px;
        background: #FFFFFF;
        border-radius: 24px;
        padding: 4px 12px;
        box-shadow: 0 1px 2px rgba(11, 20, 26, 0.08);
    }
    .emora-wa-topic-select {
        border: 0;
        background: #F0F2F5;
        color: #005A36;
        font-size: 11px;
        font-weight: 700;
        border-radius: 999px;
        padding: 4px 8px;
        outline: none;
        max-width: 125px;
    }
    .emora-wa-textarea {
        flex: 1;
        border: 0;
        outline: none;
        background: transparent;
        font-size: 14px;
        font-family: inherit;
        color: #111B21;
        padding: 7px 4px;
        resize: none;
        max-height: 96px;
        line-height: 1.35;
    }
    .emora-wa-send-btn {
        width: 42px;
        height: 42px;
        border-radius: 9999px;
        border: 0;
        background: #008751;
        color: #FFFFFF;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        box-shadow: 0 2px 6px rgba(0, 135, 81, 0.35);
    }
    .emora-wa-send-btn:hover {
        background: #005A36;
    }
    .emora-topic-pill {
        border: 1px solid #CBD5E1;
        background: #FFFFFF;
        color: #334155;
        border-radius: 999px;
        padding: 4px 10px;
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
        const toggleTopicsBtn = document.getElementById('emora-toggle-topics-btn');
        const refreshBtn = document.getElementById('emora-forum-refresh-btn');
        const formEl = document.getElementById('emora-forum-form');
        const inputEl = document.getElementById('emora-forum-input');
        const topicInputEl = document.getElementById('emora-forum-topic-input');
        const errorEl = document.getElementById('emora-forum-error');
        const replyBar = document.getElementById('emora-forum-reply-bar');
        const replyLabel = document.getElementById('emora-forum-reply-label');
        const replyCancel = document.getElementById('emora-forum-reply-cancel');

        const senderColors = ['#D94E28', '#008751', '#2563EB', '#7C3AED', '#B4821E', '#0D9488'];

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

        function senderPalette(m) {
            const key = Number(m.author_id || 0) || (m.author_name || '').split('').reduce((a, c) => a + c.charCodeAt(0), 0);
            const hex = senderColors[Math.abs(key) % senderColors.length];
            return hex;
        }

        function initialsOf(name) {
            const parts = String(name || 'A').trim().split(/\s+/);
            if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
            return (parts[0] || 'A').slice(0, 2).toUpperCase();
        }

        function renderPinned(pinned) {
            if (!Array.isArray(pinned) || pinned.length === 0) {
                pinnedEl.style.display = 'none';
                pinnedEl.innerHTML = '';
                return;
            }
            pinnedEl.style.display = 'block';
            pinnedEl.innerHTML = pinned.map(function (m) {
                return `<div style="margin-bottom:2px;"><strong>PINNED (${esc(m.author_name)}):</strong> ${esc(m.body)}</div>`;
            }).join('');
        }

        function renderFeed() {
            const wasNearBottom = feedEl.scrollHeight - feedEl.scrollTop - feedEl.clientHeight < 90;

            if (messages.length === 0) {
                feedEl.innerHTML = '<div class="emora-wa-date-pill">Today</div><div style="text-align:center;color:#54656F;font-size:13px;padding:18px 0;">No messages in this topic yet. Say hello to fellow agents!</div>';
                return;
            }

            let html = '';
            let lastDate = '';

            messages.forEach(function (m) {
                const dateLabel = m.date_label || 'Today';
                if (dateLabel !== lastDate) {
                    html += `<div class="emora-wa-date-pill">${esc(dateLabel)}</div>`;
                    lastDate = dateLabel;
                }

                const replyBlock = m.reply_to
                    ? `<div style="border-left:3px solid #008751;background:rgba(11,20,26,0.05);padding:4px 8px;border-radius:6px;font-size:11.5px;color:#3B4A54;margin-bottom:5px;"><strong style="color:#008751;">${esc(m.reply_to.author_name)}</strong><br>${esc(m.reply_to.excerpt)}</div>`
                    : '';

                const modButtons = canModerate
                    ? `<button type="button" data-pin-id="${esc(m.public_id)}" style="border:0;background:transparent;color:#B4821E;font-size:10.5px;font-weight:700;cursor:pointer;padding:0;">${m.is_pinned ? 'Unpin' : 'Pin'}</button>
                       ${m.is_moderated_hidden ? '' : `<button type="button" data-hide-id="${esc(m.public_id)}" style="border:0;background:transparent;color:#DC2626;font-size:10.5px;font-weight:700;cursor:pointer;padding:0;">Hide</button>`}`
                    : '';

                const replyBtn = (canPost && !m.is_moderated_hidden)
                    ? `<button type="button" data-reply-id="${esc(m.id)}" data-reply-author="${esc(m.author_name)}" data-reply-body="${esc(m.body)}" style="border:0;background:transparent;color:#008751;font-size:10.5px;font-weight:700;cursor:pointer;padding:0;">Reply</button>`
                    : '';

                const checks = m.is_mine
                    ? `<span style="color:#0284C7;font-weight:800;font-size:11px;letter-spacing:-1px;" title="Delivered to Polling Agents Forum">&#10003;&#10003;</span>`
                    : '';

                if (m.is_mine) {
                    html += `
                        <div class="emora-wa-row emora-wa-row-mine">
                            <div class="emora-wa-bubble emora-wa-bubble-out">
                                ${replyBlock}
                                <div style="white-space:pre-wrap;color:${m.is_moderated_hidden ? '#667781' : '#111B21'};">${esc(m.body)}</div>
                                <div class="emora-wa-meta-row">
                                    ${modButtons ? `<span style="margin-right:auto;display:flex;gap:8px;">${modButtons}</span>` : ''}
                                    <span>${esc(m.time_label || '')}</span>
                                    ${checks}
                                </div>
                            </div>
                        </div>
                    `;
                } else {
                    const color = senderPalette(m);
                    const subTag = [m.author_lga, m.author_observer_code].filter(Boolean).join(' • ');
                    html += `
                        <div class="emora-wa-row">
                            <div class="emora-wa-avatar" style="background:${color}18;color:${color};border:1.5px solid ${color}45;">
                                ${esc(initialsOf(m.author_name))}
                            </div>
                            <div class="emora-wa-bubble emora-wa-bubble-in">
                                <div style="display:flex;align-items:baseline;justify-content:space-between;gap:8px;margin-bottom:2px;">
                                    <span style="font-weight:800;font-size:12.5px;color:${color};">${esc(m.author_name)}</span>
                                    <span style="font-size:10px;color:#667781;white-space:nowrap;">${esc(subTag)}</span>
                                </div>
                                ${replyBlock}
                                <div style="white-space:pre-wrap;color:${m.is_moderated_hidden ? '#667781' : '#111B21'};">${esc(m.body)}</div>
                                <div class="emora-wa-meta-row">
                                    <span style="margin-right:auto;display:flex;gap:8px;align-items:center;">
                                        ${replyBtn}
                                        ${modButtons}
                                    </span>
                                    <span>${esc(m.time_label || '')}</span>
                                </div>
                            </div>
                        </div>
                    `;
                }
            });

            feedEl.innerHTML = html;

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
                // Keep UI responsive during temporary network drops.
            }
        }

        toggleTopicsBtn?.addEventListener('click', function () {
            topicsBar.style.display = topicsBar.style.display === 'none' ? 'flex' : 'none';
        });

        refreshBtn?.addEventListener('click', function () {
            loadMessages(true);
        });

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

        inputEl?.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                formEl?.requestSubmit();
            }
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
