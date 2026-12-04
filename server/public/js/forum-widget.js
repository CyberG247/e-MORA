window.EmoraForumWidget = (function () {
  const TOPICS = {
    general: 'General Q&A',
    logistics: 'Logistics & Materials',
    accreditation: 'Accreditation / BVAS',
    safety: 'Safety & Escalation',
    guidance: 'Control Room Guidance',
  };

  const SENDER_COLORS = ['#E62B34', '#3BA656', '#1E9FD0', '#885623', '#267D3E', '#7C3AED'];
  const WALLPAPER_SVG = encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="140" height="140" viewBox="0 0 140 140"><g fill="none" stroke="#B7AEA0" stroke-opacity="0.22" stroke-width="1.2"><rect x="16" y="18" width="22" height="16" rx="4"/><path d="M22 34l-4 5 1-5"/><circle cx="88" cy="28" r="10"/><path d="M84 28l3 3 5-6"/><path d="M114 78c0-6 5-10 11-10s11 4 11 10-5 10-11 10c-2 0-4-.5-6-1.4L112 90l2-6c-.1-1.9 0-3.9 0-6z"/><rect x="28" y="88" width="24" height="18" rx="5"/><path d="M33 95h14M33 100h9"/></g></svg>');

  function esc(v) {
    return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function mount(containerId, options = {}) {
    const host = document.getElementById(containerId);
    if (!host) return null;

    const height = options.height || '470px';
    let activeTopic = '';
    let messages = [];
    let lastMessageId = 0;
    let replyToId = null;
    let canPost = true;
    let canModerate = false;
    let timerId = null;

    host.innerHTML = `
      <div id="emora-agents-forum" class="emora-wa-shell">
        <div class="emora-wa-header">
          <div style="display:flex;align-items:center;gap:12px;min-width:0;">
            <div style="position:relative;flex-shrink:0;">
              <img src="/assets/apc-logo.png" alt="APC Logo" style="width:40px;height:36px;border-radius:10px;object-fit:cover;border:1px solid #E2E8F0;" />
              <span style="position:absolute;bottom:-1px;right:-2px;width:10px;height:10px;border-radius:9999px;background:#3BA656;border:2px solid #FFFFFF;"></span>
            </div>
            <div style="min-width:0;">
              <div style="font-size:15px;font-weight:800;color:#111827;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                Jigawa State Polling Agents General Forum
              </div>
              <div style="font-size:12px;color:#3BA656;font-weight:700;">
                Online &bull; <span class="emora-forum-participants">0</span> Active Members across 27 LGAs
              </div>
            </div>
          </div>
          <div style="display:flex;align-items:center;gap:6px;">
            <button type="button" class="apc-btn apc-btn-outline emora-toggle-topics" style="padding:6px 10px;font-size:12px;">Topics</button>
            <button type="button" class="apc-btn apc-btn-outline emora-refresh-chat" style="padding:6px 10px;font-size:12px;">Refresh</button>
          </div>
        </div>

        <div style="background:#FFFBEB;border-bottom:1px solid #FDE68A;color:#78350F;padding:5px 14px;font-size:11px;font-weight:600;text-align:center;">
          Internal APC Non-Official Polling Agents Group Chat &bull; Never share voter choices or unverified allegations as facts.
        </div>

        <div class="emora-forum-pinned" style="display:none;background:#ECF9F0;border-bottom:1px solid #BBF7D0;padding:7px 14px;font-size:12px;color:#267D3E;"></div>

        <div class="emora-forum-topics" style="display:none;flex-wrap:wrap;gap:6px;padding:8px 14px;border-bottom:1px solid #E2E8F0;background:#F8FAFC;">
          <button type="button" data-topic="" class="emora-topic-pill emora-topic-active">All Topics</button>
          ${Object.entries(TOPICS).map(([k, v]) => `<button type="button" data-topic="${k}" class="emora-topic-pill">${esc(v)}</button>`).join('')}
        </div>

        <div class="emora-wa-canvas emora-forum-feed" style="height:${height};background-image:url('data:image/svg+xml,${WALLPAPER_SVG}');">
          <div style="text-align:center;color:#526071;font-size:13px;padding:24px 0;">Loading shared polling agents chat...</div>
        </div>

        <div class="emora-wa-composer-tray emora-composer-box">
          <div class="emora-reply-bar" style="display:none;background:#FFFFFF;border-left:4px solid #3BA656;border-radius:8px;padding:6px 10px;margin-bottom:8px;font-size:12px;justify-content:space-between;align-items:center;gap:8px;">
            <span class="emora-reply-label" style="color:#267D3E;font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>
            <button type="button" class="emora-reply-cancel" style="border:0;background:transparent;color:#E62B34;font-weight:800;cursor:pointer;">&#10005;</button>
          </div>
          <div class="emora-forum-error" style="color:#E62B34;font-size:11.5px;font-weight:700;margin-bottom:4px;"></div>
          <form class="emora-forum-form" style="display:flex;align-items:flex-end;gap:8px;">
            <div class="emora-wa-pill">
              <select class="emora-topic-select" style="border:0;background:#F0F2F5;color:#267D3E;font-size:11px;font-weight:700;border-radius:999px;padding:4px 8px;outline:none;max-width:128px;">
                ${Object.entries(TOPICS).map(([k, v]) => `<option value="${k}">${esc(v)}</option>`).join('')}
              </select>
              <textarea rows="1" maxlength="2000" required placeholder="Type a message" class="emora-forum-input" style="flex:1;border:0;outline:none;background:transparent;font-size:14px;padding:7px 4px;resize:none;"></textarea>
            </div>
            <button type="submit" title="Send" class="emora-wa-send-btn">
              <svg width="19" height="19" viewBox="0 0 24 24" fill="currentColor"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
            </button>
          </form>
        </div>

        <div class="emora-readonly-box" style="display:none;border-top:1px solid #E2E8F0;background:#F0F2F5;padding:10px 14px;font-size:12px;color:#526071;text-align:center;">
          Read-Only Oversight Mode &mdash; Your role can monitor the group forum without posting.
        </div>
      </div>
    `;

    const feedEl = host.querySelector('.emora-forum-feed');
    const pinnedEl = host.querySelector('.emora-forum-pinned');
    const participantsEl = host.querySelector('.emora-forum-participants');
    const topicsBar = host.querySelector('.emora-forum-topics');
    const composerBox = host.querySelector('.emora-composer-box');
    const readonlyBox = host.querySelector('.emora-readonly-box');
    const formEl = host.querySelector('.emora-forum-form');
    const inputEl = host.querySelector('.emora-forum-input');
    const topicSelectEl = host.querySelector('.emora-topic-select');
    const errorEl = host.querySelector('.emora-forum-error');
    const replyBar = host.querySelector('.emora-reply-bar');
    const replyLabel = host.querySelector('.emora-reply-label');

    function initials(name) {
      const p = String(name || 'AG').trim().split(/\s+/);
      return p.length >= 2 ? (p[0][0] + p[1][0]).toUpperCase() : (p[0] || 'AG').slice(0, 2).toUpperCase();
    }

    function colorFor(m) {
      return SENDER_COLORS[Math.abs(Number(m.author_id || 0)) % SENDER_COLORS.length];
    }

    function renderPinned(pinned) {
      if (!Array.isArray(pinned) || pinned.length === 0) {
        pinnedEl.style.display = 'none';
        pinnedEl.innerHTML = '';
        return;
      }
      pinnedEl.style.display = 'block';
      pinnedEl.innerHTML = pinned.map((m) => `<div><strong>PINNED (${esc(m.author_name)}):</strong> ${esc(m.body)}</div>`).join('');
    }

    function renderFeed() {
      const nearBottom = feedEl.scrollHeight - feedEl.scrollTop - feedEl.clientHeight < 90;
      if (messages.length === 0) {
        feedEl.innerHTML = '<div class="emora-wa-date-pill">Today</div><div style="text-align:center;color:#526071;font-size:13px;padding:18px 0;">No messages yet. Ask a question to all polling agents!</div>';
        return;
      }

      let html = '';
      let lastDate = '';
      messages.forEach((m) => {
        if ((m.date_label || 'Today') !== lastDate) {
          lastDate = m.date_label || 'Today';
          html += `<div class="emora-wa-date-pill">${esc(lastDate)}</div>`;
        }

        const replyHtml = m.reply_to
          ? `<div style="border-left:3px solid #3BA656;background:rgba(17,24,39,0.05);padding:4px 8px;border-radius:6px;font-size:11.5px;color:#3B4A54;margin-bottom:5px;"><strong style="color:#267D3E;">${esc(m.reply_to.author_name)}</strong><br>${esc(m.reply_to.excerpt)}</div>`
          : '';
        const modBtns = canModerate
          ? `<button type="button" data-pin-id="${esc(m.public_id)}" style="border:0;background:transparent;color:#885623;font-size:10.5px;font-weight:700;cursor:pointer;padding:0;">${m.is_pinned ? 'Unpin' : 'Pin'}</button>
             ${m.is_moderated_hidden ? '' : `<button type="button" data-hide-id="${esc(m.public_id)}" style="border:0;background:transparent;color:#E62B34;font-size:10.5px;font-weight:700;cursor:pointer;padding:0;">Hide</button>`}`
          : '';
        const replyBtn = (canPost && !m.is_moderated_hidden)
          ? `<button type="button" data-reply-id="${esc(m.id)}" data-reply-author="${esc(m.author_name)}" data-reply-body="${esc(m.body)}" style="border:0;background:transparent;color:#3BA656;font-size:10.5px;font-weight:700;cursor:pointer;padding:0;">Reply</button>`
          : '';

        if (m.is_mine) {
          html += `
            <div class="emora-wa-row emora-wa-row-mine">
              <div class="emora-wa-bubble emora-wa-bubble-out">
                ${replyHtml}
                <div style="white-space:pre-wrap;">${esc(m.body)}</div>
                <div class="emora-wa-meta-row">
                  ${modBtns ? `<span style="margin-right:auto;display:flex;gap:8px;">${modBtns}</span>` : ''}
                  <span>${esc(m.time_label || '')}</span>
                  <span style="color:#1E9FD0;font-weight:800;">&#10003;&#10003;</span>
                </div>
              </div>
            </div>
          `;
        } else {
          const color = colorFor(m);
          const subTag = [m.author_lga, m.author_observer_code].filter(Boolean).join(' • ');
          html += `
            <div class="emora-wa-row">
              <div class="emora-wa-avatar" style="background:${color}1A;color:${color};border:1.5px solid ${color}45;">${esc(initials(m.author_name))}</div>
              <div class="emora-wa-bubble emora-wa-bubble-in">
                <div style="display:flex;align-items:baseline;justify-content:space-between;gap:8px;margin-bottom:2px;">
                  <span style="font-weight:800;font-size:12.5px;color:${color};">${esc(m.author_name)}</span>
                  <span style="font-size:10px;color:#667781;white-space:nowrap;">${esc(subTag)}</span>
                </div>
                ${replyHtml}
                <div style="white-space:pre-wrap;">${esc(m.body)}</div>
                <div class="emora-wa-meta-row">
                  <span style="margin-right:auto;display:flex;gap:8px;">${replyBtn} ${modBtns}</span>
                  <span>${esc(m.time_label || '')}</span>
                </div>
              </div>
            </div>
          `;
        }
      });

      feedEl.innerHTML = html;

      feedEl.querySelectorAll('[data-reply-id]').forEach((btn) => {
        btn.addEventListener('click', () => {
          replyToId = Number(btn.getAttribute('data-reply-id'));
          replyLabel.textContent = `Replying to ${btn.getAttribute('data-reply-author')}: "${(btn.getAttribute('data-reply-body') || '').slice(0, 65)}"`;
          replyBar.style.display = 'flex';
          inputEl?.focus();
        });
      });

      feedEl.querySelectorAll('[data-pin-id]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          await fetch(`/api/v1/forum/messages/${encodeURIComponent(btn.getAttribute('data-pin-id'))}/pin`, { method: 'POST' });
          loadMessages(true);
        });
      });

      feedEl.querySelectorAll('[data-hide-id]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const reason = window.prompt('Moderation reason (logged to immutable audit trail):', 'Policy compliance review');
          if (!reason || reason.trim().length < 3) return;
          await fetch(`/api/v1/forum/messages/${encodeURIComponent(btn.getAttribute('data-hide-id'))}/moderate`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ reason: reason.trim() }),
          });
          loadMessages(true);
        });
      });

      if (nearBottom) feedEl.scrollTop = feedEl.scrollHeight;
    }

    async function loadMessages(fullReload = false) {
      const params = new URLSearchParams();
      if (activeTopic) params.set('topic', activeTopic);
      if (!fullReload && lastMessageId > 0) params.set('after_id', String(lastMessageId));

      try {
        const res = await fetch(`/api/v1/forum/messages?${params}`, { headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        const data = (await res.json()).data || {};
        canPost = Boolean(data.can_post);
        canModerate = Boolean(data.can_moderate);
        composerBox.style.display = canPost ? 'block' : 'none';
        readonlyBox.style.display = canPost ? 'none' : 'block';
        participantsEl.textContent = String(data.participants_count ?? 0);
        renderPinned(data.pinned || []);

        const incoming = Array.isArray(data.messages) ? data.messages : [];
        if (fullReload || lastMessageId === 0) {
          messages = incoming;
        } else if (incoming.length > 0) {
          const seen = new Set(messages.map((m) => m.id));
          incoming.forEach((m) => { if (!seen.has(m.id)) messages.push(m); });
        }

        if (messages.length > 0) lastMessageId = Math.max(...messages.map((m) => Number(m.id)));
        if (fullReload || incoming.length > 0 || messages.length === 0) {
          renderFeed();
          if (fullReload) feedEl.scrollTop = feedEl.scrollHeight;
        }
      } catch (_) {}
    }

    host.querySelector('.emora-toggle-topics')?.addEventListener('click', () => {
      topicsBar.style.display = topicsBar.style.display === 'none' ? 'flex' : 'none';
    });
    host.querySelector('.emora-refresh-chat')?.addEventListener('click', () => loadMessages(true));
    host.querySelector('.emora-reply-cancel')?.addEventListener('click', () => {
      replyToId = null;
      replyBar.style.display = 'none';
    });
    topicsBar.querySelectorAll('[data-topic]').forEach((btn) => {
      btn.addEventListener('click', () => {
        topicsBar.querySelectorAll('[data-topic]').forEach((b) => b.classList.remove('emora-topic-active'));
        btn.classList.add('emora-topic-active');
        activeTopic = btn.getAttribute('data-topic') || '';
        lastMessageId = 0;
        loadMessages(true);
      });
    });

    inputEl?.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        formEl?.requestSubmit();
      }
    });

    formEl?.addEventListener('submit', async (e) => {
      e.preventDefault();
      errorEl.textContent = '';
      const body = (inputEl.value || '').trim();
      if (!body) return;
      const res = await fetch('/api/v1/forum/messages', {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ body, topic: topicSelectEl.value || 'general', reply_to_message_id: replyToId }),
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
    });

    loadMessages(true);
    timerId = window.setInterval(() => loadMessages(false), 3500);
    return { reload: () => loadMessages(true), destroy: () => clearInterval(timerId) };
  }

  return { mount };
})();
