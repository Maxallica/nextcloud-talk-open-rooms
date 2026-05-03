/**
 * Talk OpenRooms — open-rooms.js
 *
 * Loaded via ScriptLoader (BeforeTemplateRenderedEvent) on every Nextcloud page.
 * Only activates when the user is on a Talk conversation URL.
 *
 * Talk URL pattern: https://cloud.example.com/apps/spreed/#/TOKEN
 * OCS API base:     https://cloud.example.com/ocs/v2.php/apps/talk_open_rooms/api/v1/room
 */

(function () {
    'use strict';

    // Guard: only run once even if somehow included twice
    if (window._talkOpenRoomsLoaded) return;
    window._talkOpenRoomsLoaded = true;

    // OC.webroot is '' for root installs, '/nextcloud' for subpath installs.
    // This gives us the correct base for both cases.
    const OCS_BASE = OC.webroot + '/ocs/v2.php/apps/talk_open_rooms/api/v1/room';

    const state = {
        currentToken:     null,
        isOpenRoom:       false,
        callActive:       false,
        participantCount: 0,
        isJoining:        false,
        pollTimer:        null,
        joinRetryCount:   0,
    };

    // ── API ──────────────────────────────────────────────────────────────────

    async function apiGet(token) {
        try {
            const r = await fetch(`${OCS_BASE}/${token}/status`, {
                headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
            });
            if (!r.ok) return null;
            return (await r.json())?.ocs?.data ?? null;
        } catch (e) {
            return null;
        }
    }

    async function apiToggle(token) {
        try {
            const r = await fetch(`${OCS_BASE}/${token}/persistent`, {
                method: 'POST',
                headers: {
                    'OCS-APIRequest': 'true',
                    'Content-Type': 'application/json',
                    requesttoken: OC.requestToken,
                },
                body: '{}',
            });
            if (!r.ok) {
                const msg = (await r.json().catch(() => ({})))?.ocs?.data?.error ?? `Error ${r.status}`;
                OC.Notification.showTemporary(msg);
                return null;
            }
            return (await r.json())?.ocs?.data ?? null;
        } catch (e) {
            return null;
        }
    }

    // ── Badge ────────────────────────────────────────────────────────────────

    function injectStyles() {
        if (document.getElementById('tpr-styles')) return;
        const s = document.createElement('style');
        s.id = 'tpr-styles';
        s.textContent = `
            @keyframes tpr-spin { to { transform: rotate(360deg); } }
            #tpr-open-badge {
                display: inline-flex; align-items: center; gap: 6px;
                background: linear-gradient(135deg, #667eea, #764ba2);
                color: #fff; border-radius: 16px;
                padding: 3px 10px; font-size: 11px; font-weight: 600;
                margin-left: 8px; user-select: none;
            }
            #tpr-toggle-btn {
                background: none;
                border: 1px solid var(--color-border, #ddd);
                border-radius: 6px; padding: 5px 10px; cursor: pointer;
                font-size: 12px; color: var(--color-text-light, #555);
                display: inline-flex; align-items: center; gap: 4px;
            }
            #tpr-toggle-btn:hover { background: var(--color-background-hover, #f5f5f5); }
            #tpr-loading-overlay {
                position: fixed; inset: 0; background: rgba(0,0,0,.72);
                z-index: 9999; display: flex; flex-direction: column;
                align-items: center; justify-content: center;
                color: #fff; font-family: system-ui, sans-serif;
            }
            #tpr-loading-spinner {
                width: 48px; height: 48px;
                border: 4px solid rgba(255,255,255,.3); border-top-color: #fff;
                border-radius: 50%; animation: tpr-spin 1s linear infinite;
                margin-bottom: 16px;
            }
        `;
        document.head.appendChild(s);
    }

    function upsertBadge(isOpenRoom, count, callActive) {
        let badge = document.getElementById('tpr-open-badge');
        if (!isOpenRoom) { badge?.remove(); return; }

        if (!badge) {
            badge = document.createElement('span');
            badge.id = 'tpr-open-badge';
            // Talk renders the conversation title in different places across versions
            const anchor = document.querySelector(
                '.conversation-header__title, ' +
                '.top-bar__conversation-name, ' +
                '[data-testid="conversationTitle"], ' +
                '.toastui-editor-main'  // fallback
            );
            anchor?.parentElement?.appendChild(badge);
        }

        const icon  = callActive ? '🟢' : '🟡';
        const label = callActive ? 'Open' : 'Opening…';
        badge.textContent = `${icon} ${label}${count > 0 ? ` · ${count}` : ''}`;
    }

    function showLoadingOverlay(show) {
        if (!show) { document.getElementById('tpr-loading-overlay')?.remove(); return; }
        if (document.getElementById('tpr-loading-overlay')) return;

        const overlay = document.createElement('div');
        overlay.id = 'tpr-loading-overlay';

        const spinner = document.createElement('div');
        spinner.id = 'tpr-loading-spinner';

        const text = document.createElement('div');
        text.style.cssText = 'font-size:18px;font-weight:500;';
        text.textContent = 'Opening room…';

        overlay.appendChild(spinner);
        overlay.appendChild(text);
        document.body.appendChild(overlay);
    }

    function upsertToggleButton(token, isOpenRoom) {
        document.getElementById('tpr-toggle-btn')?.remove();

        const menu = document.querySelector(
            '.conversation-actions, ' +
            '.top-bar__actions, ' +
            '[data-testid="conversationActions"]'
        );
        if (!menu) return;

        const btn = document.createElement('button');
        btn.id = 'tpr-toggle-btn';
        btn.textContent = isOpenRoom ? '🔓 Open: ON' : '🔒 Open: OFF';
        btn.title       = isOpenRoom ? 'Disable OpenRoom' : 'Enable OpenRoom';

        btn.addEventListener('click', async () => {
            btn.disabled = true;
            btn.textContent = '…';
            const data = await apiToggle(token);
            if (data) {
                state.isOpenRoom = data.isOpenRoom;
                upsertBadge(state.isOpenRoom, state.participantCount, state.callActive);
                btn.textContent = data.isOpenRoom ? '🔓 Open: ON' : '🔒 Open: OFF';
                OC.Notification.showTemporary(
                    data.isOpenRoom ? 'OpenRoom enabled 🔓' : 'OpenRoom disabled'
                );
            }
            btn.disabled = false;
        });

        menu.appendChild(btn);
    }

    // ── Auto-join ────────────────────────────────────────────────────────────

    function tryAutoJoin() {
        if (!state.isOpenRoom || state.isJoining) return;

        // Already in call?
        if (document.querySelector(
            '[data-testid="leaveCallButton"], .call-button--hangup, .top-bar__button--hangup'
        )) {
            showLoadingOverlay(false);
            return;
        }

        const joinBtn = document.querySelector(
            '[data-testid="joinCallButton"], ' +
            '.call-button--join, ' +
            '.top-bar__button--join, ' +
            'button.button-vue--vue-primary[aria-label*="call" i], ' +
            'button[aria-label*="Join call" i], ' +
            'button[aria-label*="Start call" i]'
        );
        if (!joinBtn || joinBtn.disabled) return;

        state.isJoining = true;
        showLoadingOverlay(true);

        setTimeout(() => {
            joinBtn.click();
            setTimeout(() => {
                const inCall = !!document.querySelector(
                    '[data-testid="leaveCallButton"], .call-button--hangup'
                );
                if (!inCall && state.isOpenRoom && state.joinRetryCount < 3) {
                    state.isJoining = false;
                    state.joinRetryCount++;
                    tryAutoJoin();
                } else {
                    showLoadingOverlay(false);
                    state.isJoining = false;
                    state.joinRetryCount = 0;
                }
            }, 3000);
        }, 500);
    }

    // ── Poll ─────────────────────────────────────────────────────────────────

    async function poll(token) {
        const data = await apiGet(token);
        if (!data) return;

        state.isOpenRoom       = data.isOpenRoom;
        state.callActive       = data.callActive;
        state.participantCount = data.participantCount ?? 0;

        upsertBadge(state.isOpenRoom, state.participantCount, state.callActive);

        if (state.isOpenRoom && !state.isJoining) {
            tryAutoJoin();
        }
    }

    // ── Navigation ───────────────────────────────────────────────────────────

    function getToken() {
        const callPath = window.location.pathname.match(/\/call\/([a-zA-Z0-9_-]{8,})/);
        if (callPath) return callPath[1];

        const hash = window.location.hash.match(/^#\/([a-zA-Z0-9_-]{8,})/);
        if (hash) return hash[1];

        const path = window.location.pathname.match(/\/apps\/spreed\/([a-zA-Z0-9_-]{8,})/);
        if (path) return path[1];

        return null;
    }

    function isTalkPage() {
        return window.location.pathname.includes('/call/') || window.location.pathname.includes('/apps/spreed');
    }

    function onTokenChange(token) {
        if (token === state.currentToken) return;

        clearInterval(state.pollTimer);
        showLoadingOverlay(false);
        document.getElementById('tpr-open-badge')?.remove();
        document.getElementById('tpr-toggle-btn')?.remove();

        Object.assign(state, {
            currentToken:     token,
            isOpenRoom:       false,
            callActive:       false,
            participantCount: 0,
            isJoining:        false,
            joinRetryCount:   0,
        });

        if (!token) return;

        poll(token);
        state.pollTimer = setInterval(() => poll(token), 5000);
        observeHeader(token);
    }

    function observeHeader(token) {
        const root = document.querySelector('#content-vue, .main-view, body');
        if (!root) return;

        const obs = new MutationObserver(() => {
            if (!document.getElementById('tpr-toggle-btn')) {
                upsertToggleButton(token, state.isOpenRoom);
            }
        });
        obs.observe(root, { childList: true, subtree: true });
        setTimeout(() => obs.disconnect(), 600_000); // 10 min max
    }

    function boot() {
        // Only activate on Talk pages
        if (!isTalkPage()) return;

        injectStyles();
        onTokenChange(getToken());

        // Watch for SPA navigation (Vue Router doesn't fire standard events)
        let last = location.href;
        setInterval(() => {
            if (location.href !== last) {
                last = location.href;
                if (isTalkPage()) onTokenChange(getToken());
            }
        }, 500);

        window.addEventListener('hashchange', () => {
            if (isTalkPage()) onTokenChange(getToken());
        });
        window.addEventListener('popstate', () => {
            if (isTalkPage()) onTokenChange(getToken());
        });
    }

    // ── Start ────────────────────────────────────────────────────────────────

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

})();
