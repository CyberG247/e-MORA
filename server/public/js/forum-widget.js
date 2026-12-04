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

    const mobileMode = Boolean(options.mobileMode);
    const height = options.height || '470px';
    let activeTopic = '';
    let messages = [];
    let lastMessageId = 0;
    let replyToId = null;
    let canPost = true;
    let canModerate = false;
    let timerId = null;

    const backBtnHtml = typeof options.onClose === 'function'
      ? `<button type="button" class="emora-mobile-close-btn" aria-label="Close mobile forum" title="Close"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg></button>`
      : '';

    host.innerHTML = `
      <div id="${mobileMode ? 'emora-agents-forum-mobile' : 'emora-agents-forum'}" class="emora-wa-shell">
        <div class="emora-wa-header" style="${mobileMode ? 'padding:8px 12px;' : ''}">
          <div style="display:flex;align-items:center;gap:${mobileMode ? '8px' : '12px'};min-width:0;flex:1;">
            ${backBtnHtml}
            <div style="position:relative;flex-shrink:0;">
              <img src="/assets/apc-logo.png" alt="APC Logo" style="width:${mobileMode ? '34px' : '40px'};height:${mobileMode ? '32px' : '36px'};border-radius:10px;object-fit:cover;border:1px solid #E2E8F0;" />
              <span style="position:absolute;bottom:-1px;right:-2px;width:9px;height:9px;border-radius:9999px;background:#3BA656;border:2px solid #FFFFFF;"></span>
            </div>
            <div style="min-width:0;">
              <div style="font-size:${mobileMode ? '13.5px' : '15px'};font-weight:800;color:#111827;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                ${mobileMode ? 'Jigawa Agents Forum' : 'Jigawa State Polling Agents General Forum'}
              </div>
              <div style="font-size:${mobileMode ? '11px' : '12px'};color:#3BA656;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                Online &bull; <span class="emora-forum-participants">0</span> ${mobileMode ? 'Agents (27 LGAs)' : 'Active Members across 27 LGAs'}
              </div>
            </div>
          </div>
          <div style="display:flex;align-items:center;gap:5px;flex-shrink:0;">
            <button type="button" class="apc-btn apc-btn-outline emora-toggle-topics" style="padding:${mobileMode ? '5px 8px' : '6px 10px'};font-size:${mobileMode ? '11px' : '12px'};">Topics</button>
            <button type="button" class="apc-btn apc-btn-outline emora-refresh-chat" style="padding:${mobileMode ? '5px 8px' : '6px 10px'};font-size:${mobileMode ? '11px' : '12px'};" title="Refresh chat">${mobileMode ? '&#8635;' : 'Refresh'}</button>
          </div>
        </div>

        <div style="background:#FFFBEB;border-bottom:1px solid #FDE68A;color:#78350F;padding:5px 12px;font-size:${mobileMode ? '10.5px' : '11px'};font-weight:600;text-align:center;">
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
              <select class="emora-topic-select" style="border:0;background:#F0F2F5;color:#267D3E;font-size:11px;font-weight:700;border-radius:999px;padding:4px 8px;outline:none;max-width:${mobileMode ? '104px' : '128px'};">
                ${Object.entries(TOPICS).map(([k, v]) => `<option value="${k}">${esc(v)}</option>`).join('')}
              </select>
              <textarea rows="1" maxlength="2000" required placeholder="Type a message" class="emora-forum-input" style="flex:1;min-width:0;border:0;outline:none;background:transparent;font-size:14px;padding:7px 4px;resize:none;"></textarea>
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
        if (typeof options.onCountChange === 'function') {
          options.onCountChange(messages.length);
        }
        if (fullReload || incoming.length > 0 || messages.length === 0) {
          renderFeed();
          if (fullReload) feedEl.scrollTop = feedEl.scrollHeight;
        }
      } catch (_) {}
    }

    host.querySelector('.emora-mobile-close-btn')?.addEventListener('click', () => {
      if (typeof options.onClose === 'function') options.onClose();
    });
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
    return {
      reload: () => loadMessages(true),
      focusInput: () => inputEl?.focus(),
      destroy: () => clearInterval(timerId),
    };
  }

  let activeFloatingController = null;

  function mountFloating(options = {}) {
    if (activeFloatingController) {
      const existingFab = document.getElementById('emora-forum-fab');
      const existingModal = document.getElementById('emora-forum-mobile-modal');
      if (existingFab && existingModal) {
        const bottomOffset = options.bottomOffset || '22px';
        existingFab.style.setProperty('--fab-bottom', bottomOffset);
        existingModal.style.setProperty('--fab-bottom', bottomOffset);
        return activeFloatingController;
      }
    }

    const bottomOffset = options.bottomOffset || '22px';
    const allowGuestLogin = options.allowGuestLogin !== false;
    let mountedChat = null;
    let isOpen = false;
    let badgeTimer = null;

    const nowClock = () => {
      const d = new Date();
      return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
    };

    const fab = document.createElement('button');
    fab.id = 'emora-forum-fab';
    fab.type = 'button';
    fab.className = 'emora-forum-fab';
    fab.setAttribute('aria-label', 'Open Agents Group Forum');
    fab.setAttribute('aria-expanded', 'false');
    fab.style.setProperty('--fab-bottom', bottomOffset);
    fab.innerHTML = `
      <span class="emora-forum-fab-dot" aria-hidden="true"></span>
      <svg width="19" height="19" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm-3 11H7v-2h10v2zm0-4H7V7h10v2z"/></svg>
      <span>Agents Forum</span>
      <span id="emora-forum-fab-badge" class="emora-forum-fab-badge">0</span>
    `;

    const modal = document.createElement('div');
    modal.id = 'emora-forum-mobile-modal';
    modal.className = 'emora-mobile-chat-modal';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-label', 'Jigawa State Polling Agents Group Forum');
    modal.style.setProperty('--fab-bottom', bottomOffset);
    modal.innerHTML = `
      <div class="emora-mobile-statusbar">
        <span class="emora-mobile-clock">${nowClock()}</span>
        <div class="emora-mobile-notch" aria-hidden="true"></div>
        <span style="display:inline-flex;align-items:center;gap:4px;" aria-hidden="true">
          <svg width="13" height="11" viewBox="0 0 24 24" fill="currentColor"><path d="M2 22h20V2z"/></svg>
          <svg width="16" height="11" viewBox="0 0 26 14" fill="none"><rect x="1" y="2" width="21" height="10" rx="2" stroke="currentColor" stroke-width="2"/><rect x="3" y="4" width="15" height="6" rx="1" fill="#3BA656"/><rect x="23" y="5" width="2" height="4" rx="1" fill="currentColor"/></svg>
        </span>
      </div>
      <div id="emora-floating-forum-body" style="flex:1;min-height:0;display:flex;flex-direction:column;"></div>
    `;

    document.body.appendChild(fab);
    document.body.appendChild(modal);

    const badgeEl = document.getElementById('emora-forum-fab-badge');
    const bodyEl = document.getElementById('emora-floating-forum-body');
    const clockEl = modal.querySelector('.emora-mobile-clock');

    function updateBadge(count) {
      if (badgeEl) badgeEl.textContent = String(count || 0);
    }

    async function refreshBadgeSilently() {
      try {
        const res = await fetch('/api/v1/forum/messages', { headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        const data = (await res.json()).data || {};
        updateBadge(Array.isArray(data.messages) ? data.messages.length : 0);
      } catch (_) {}
    }

    function renderGuestLogin() {
      if (mountedChat) {
        mountedChat.destroy();
        mountedChat = null;
      }
      bodyEl.innerHTML = `
        <div style="display:flex;flex-direction:column;height:100%;background:#F5F8FB;">
          <div class="emora-wa-header" style="padding:10px 14px;">
            <div style="display:flex;align-items:center;gap:8px;">
              <button type="button" class="emora-mobile-close-btn" id="emora-float-guest-close" aria-label="Close mobile forum">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="15 18 9 12 15 6"/></svg>
              </button>
              <img src="/assets/apc-logo.png" alt="APC Logo" style="width:32px;height:30px;border-radius:8px;object-fit:cover;border:1px solid #E2E8F0;" />
              <div style="font-size:13.5px;font-weight:800;color:#111827;">Agents Group Forum</div>
            </div>
          </div>
          <div style="padding:20px 18px;overflow-y:auto;flex:1;">
            <span class="apc-pill apc-pill-blue" style="margin-bottom:10px;">MOBILE CHAT LOGIN</span>
            <h3 style="margin:0 0 6px;font-size:18px;color:#111827;">Sign In to Polling Agents Chat</h3>
            <p style="margin:0 0 14px;font-size:12.5px;color:#526071;">Connect directly with APC polling agents across all 27 Jigawa LGAs.</p>
            <div id="emora-float-login-err" style="display:none;background:#FEF2F2;color:#C51D25;padding:9px;border-radius:8px;font-size:12px;margin-bottom:10px;"></div>
            <form id="emora-float-login-form" style="display:grid;gap:10px;">
              <input id="emora-float-email" type="email" class="apc-input" value="observer.dutse@emora.local" required />
              <input id="emora-float-password" type="password" class="apc-input" value="Emora@2026!Secure" required />
              <button type="submit" class="apc-btn apc-btn-green" style="padding:11px;">Open Agents Group Chat</button>
            </form>
          </div>
        </div>
      `;
      document.getElementById('emora-float-guest-close')?.addEventListener('click', close);
      document.getElementById('emora-float-login-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const err = document.getElementById('emora-float-login-err');
        err.style.display = 'none';
        const res = await fetch('/api/v1/auth/login', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({
            email: document.getElementById('emora-float-email').value,
            password: document.getElementById('emora-float-password').value,
            device_name: 'floating-mobile-forum',
          }),
        });
        if (!res.ok) {
          const d = await res.json().catch(() => ({}));
          err.textContent = d.message || 'Sign-in failed.';
          err.style.display = 'block';
          return;
        }
        await ensureForumLoaded();
      });
    }

    async function ensureForumLoaded() {
      const res = await fetch('/api/v1/auth/me', { headers: { Accept: 'application/json' } });
      if (!res.ok) {
        if (allowGuestLogin) renderGuestLogin();
        else bodyEl.innerHTML = '<div style="padding:24px;text-align:center;color:#526071;font-size:13px;">Sign in required to join Agents Group Forum.</div>';
        return;
      }
      if (!mountedChat) {
        mountedChat = mount('emora-floating-forum-body', {
          mobileMode: true,
          onClose: close,
          onCountChange: updateBadge,
        });
      } else {
        await mountedChat.reload();
      }
      window.setTimeout(() => mountedChat?.focusInput(), 60);
    }

    async function open() {
      if (clockEl) clockEl.textContent = nowClock();
      isOpen = true;
      modal.classList.add('open');
      fab.setAttribute('aria-expanded', 'true');
      await ensureForumLoaded();
    }

    function close() {
      isOpen = false;
      modal.classList.remove('open');
      fab.setAttribute('aria-expanded', 'false');
    }

    function toggle() {
      if (isOpen) close();
      else open();
    }

    function onKeyDown(e) {
      if (e.key === 'Escape' && isOpen) close();
    }

    fab.addEventListener('click', toggle);
    document.addEventListener('keydown', onKeyDown);
    refreshBadgeSilently();
    badgeTimer = window.setInterval(refreshBadgeSilently, 10000);

    function destroy() {
      document.removeEventListener('keydown', onKeyDown);
      if (badgeTimer) clearInterval(badgeTimer);
      if (mountedChat) {
        mountedChat.destroy();
        mountedChat = null;
      }
      fab.remove();
      modal.remove();
      activeFloatingController = null;
    }

    activeFloatingController = {
      open,
      close,
      toggle,
      reload: () => (mountedChat ? mountedChat.reload() : refreshBadgeSilently()),
      destroy,
    };
    return activeFloatingController;
  }

  return { mount, mountFloating };
})();
