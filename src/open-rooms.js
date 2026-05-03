/**
 * Talk OpenRooms — Discord-style persistent voice channels
 *
 * No build step. Loaded as a plain JS file via info.xml <js> tag.
 *
 * Features:
 *  1. OPEN ROOM BADGE — shows a 🟢 "Open" indicator next to the room name
 *  2. AUTO-JOIN — when you enter an OpenRoom, the call starts automatically
 *     without any "Start call" dialog or ringing
 *  3. LOADING STATE — shows "Opening room..." while the call is being prepared
 *  4. MODERATOR TOGGLE — small "🔓 Open Room" button in the actions menu
 *  5. PARTICIPANT COUNT — shows how many people are in the room
 *
 * How it works:
 * - When a room is marked as "persistent", users auto-join on entry
 * - The call ends when the last person leaves (saves resources)
 * - The next person to enter auto-starts the call instantly
 * - No ringing, no call notifications — silent join like Discord
 */

(function () {
    'use strict';

    const APP = 'talk_open_rooms';
    const OCS = OC.generateUrl('/ocs/v2.php/apps/talk_open_rooms/api/v1/room');

    // State for the current room
    const state = {
        currentToken: null,
        isOpenRoom: false,
        callActive: false,
        participantCount: 0,
        emptySince: null,
        isJoining: false,
        pollTimer: null,
        joinRetryCount: 0,
    };

    // ────────────────────────────────────────────────────────────────
    // API helpers
    // ────────────────────────────────────────────────────────────────

    async function apiGet(token) {
        try {
            const r = await fetch(`${OCS}/${token}/status`, {
                headers: {
                    'OCS-APIRequest': 'true',
                    'Accept': 'application/json',
                },
            });
            if (!r.ok) return null;
            const json = await r.json();
            return json?.ocs?.data ?? null;
        } catch (e) {
            console.debug('[OpenRooms] API error:', e);
            return null;
        }
    }

    async function apiToggle(token) {
        try {
            const r = await fetch(`${OCS}/${token}/persistent`, {
                method: 'POST',
                headers: {
                    'OCS-APIRequest': 'true',
                    'Content-Type': 'application/json',
                    'requesttoken': OC.requestToken,
                },
                body: JSON.stringify({}),
            });
            if (!r.ok) {
                const err = await r.json().catch(() => ({}));
                OC.Notification.showTemporary(
                    (err?.ocs?.data?.error) || `Failed to toggle OpenRoom (${r.status})`
                );
                return null;
            }
            const json = await r.json();
            return json?.ocs?.data ?? null;
        } catch (e) {
            console.debug('[OpenRooms] Toggle error:', e);
            return null;
        }
    }

    // ────────────────────────────────────────────────────────────────
    // UI: Open Room Badge
    // ────────────────────────────────────────────────────────────────

    function upsertBadge(isOpenRoom, participantCount, callActive) {
        let badge = document.getElementById('tpr-open-badge');

        if (!isOpenRoom) {
            badge?.remove();
            return;
        }

        if (!badge) {
            badge = document.createElement('span');
            badge.id = 'tpr-open-badge';
            badge.style.cssText = `
                display: inline-flex; align-items: center; gap: 6px;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: #fff; border-radius: 16px;
                padding: 4px 12px; font-size: 12px; font-weight: 600;
                margin-left: 8px; cursor: default; user-select: none;
                box-shadow: 0 2px 8px rgba(102, 126, 234, 0.3);
                animation: tpr-pulse 2s ease-in-out infinite;
            `;

            // Add pulse animation
            if (!document.getElementById('tpr-pulse-style')) {
                const style = document.createElement('style');
                style.id = 'tpr-pulse-style';
                style.textContent = `
                    @keyframes tpr-pulse {
                        0%, 100% { box-shadow: 0 2px 8px rgba(102, 126, 234, 0.3); }
                        50% { box-shadow: 0 2px 16px rgba(102, 126, 234, 0.6); }
                    }
                `;
                document.head.appendChild(style);
            }

            // Try to inject next to the conversation name
            const header = document.querySelector(
                '.conversation-header__title, .top-bar__conversation-name, [data-testid="conversationTitle"]'
            );
            header?.parentElement?.appendChild(badge);
        }

        const statusIcon = callActive ? '🟢' : '🟡';
        const statusText = callActive ? 'Open' : 'Opening...';
        const countText = participantCount > 0 ? ` &middot; ${participantCount}` : '';

        badge.innerHTML = `${statusIcon} ${statusText}${countText}`;
    }

    // ────────────────────────────────────────────────────────────────
    // UI: Loading/Preparing overlay
    // ────────────────────────────────────────────────────────────────

    function showLoadingOverlay(show) {
        let overlay = document.getElementById('tpr-loading-overlay');

        if (!show) {
            overlay?.remove();
            return;
        }

        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'tpr-loading-overlay';
            overlay.style.cssText = `
                position: fixed; top: 0; left: 0; right: 0; bottom: 0;
                background: rgba(0, 0, 0, 0.7); z-index: 9999;
                display: flex; flex-direction: column;
                align-items: center; justify-content: center;
                color: white; font-family: -apple-system, BlinkMacSystemFont, sans-serif;
            `;

            const spinner = document.createElement('div');
            spinner.style.cssText = `
                width: 48px; height: 48px;
                border: 4px solid rgba(255, 255, 255, 0.3);
                border-top-color: #fff;
                border-radius: 50%;
                animation: tpr-spin 1s linear infinite;
                margin-bottom: 16px;
            `;

            const spinStyle = document.createElement('style');
            spinStyle.textContent = `@keyframes tpr-spin { to { transform: rotate(360deg); } }`;
            document.head.appendChild(spinStyle);

            const text = document.createElement('div');
            text.style.cssText = 'font-size: 18px; font-weight: 500;';
            text.textContent = 'Opening room...';

            overlay.appendChild(spinner);
            overlay.appendChild(text);
            document.body.appendChild(overlay);
        }
    }

    // ────────────────────────────────────────────────────────────────
    // UI: Moderator toggle button
    // ────────────────────────────────────────────────────────────────

    function upsertToggleButton(token, isOpenRoom) {
        // Remove stale button
        document.getElementById('tpr-toggle-btn')?.remove();

        // Find the actions menu
        const actionsMenu = document.querySelector(
            '.conversation-actions, .top-bar__actions, [data-testid="conversationActions"]'
        );
        if (!actionsMenu) return;

        const btn = document.createElement('button');
        btn.id = 'tpr-toggle-btn';
        btn.title = isOpenRoom ? 'Disable OpenRoom' : 'Enable OpenRoom';
        btn.style.cssText = `
            background: none; border: 1px solid var(--color-border, #ddd);
            border-radius: 6px; padding: 6px 12px; cursor: pointer;
            font-size: 12px; color: var(--color-text-light, #555);
            display: flex; align-items: center; gap: 4px;
            transition: all 0.2s;
        `;
        btn.innerHTML = isOpenRoom ? '🔓 Open: ON' : '🔒 Open: OFF';

        btn.addEventListener('mouseenter', () => {
            btn.style.background = 'var(--color-background-hover, #f5f5f5)';
        });
        btn.addEventListener('mouseleave', () => {
            btn.style.background = 'none';
        });

        btn.addEventListener('click', async () => {
            btn.disabled = true;
            btn.textContent = '…';
            const data = await apiToggle(token);
            if (data) {
                state.isOpenRoom = data.isOpenRoom;
                upsertBadge(state.isOpenRoom, state.participantCount, state.callActive);
                btn.innerHTML = data.isOpenRoom ? '🔓 Open: ON' : '🔒 Open: OFF';
                btn.title = data.isOpenRoom ? 'Disable OpenRoom' : 'Enable OpenRoom';
                OC.Notification.showTemporary(
                    data.isOpenRoom ? 'OpenRoom enabled 🔓' : 'OpenRoom disabled'
                );
            }
            btn.disabled = false;
        });

        actionsMenu.appendChild(btn);
    }

    // ────────────────────────────────────────────────────────────────
    // AUTO-JOIN: Silent, instant join (no ringing)
    // ────────────────────────────────────────────────────────────────

    function tryAutoJoin() {
        if (!state.isOpenRoom) return;

        // Already in a call?
        const alreadyInCall = document.querySelector(
            '[data-testid="leaveCallButton"], .call-button--hangup, .top-bar__button--hangup'
        );
        if (alreadyInCall) {
            showLoadingOverlay(false);
            return;
        }

        // Check if we're already trying to join
        if (state.isJoining) return;

        // Look for the "Join call" or "Start call" button
        const joinBtn = document.querySelector(
            '[data-testid="joinCallButton"], .call-button--join, .top-bar__button--join, button[aria-label*="call" i]'
        );

        if (joinBtn && !joinBtn.disabled) {
            state.isJoining = true;
            showLoadingOverlay(true);

            // Click the join button
            setTimeout(() => {
                joinBtn.click();
                state.joinRetryCount = 0;

                // Check if join succeeded after a delay
                setTimeout(() => {
                    const stillNotInCall = !document.querySelector(
                        '[data-testid="leaveCallButton"], .call-button--hangup'
                    );
                    if (stillNotInCall && state.isOpenRoom) {
                        // Retry if still not in call
                        state.isJoining = false;
                        if (state.joinRetryCount < 3) {
                            state.joinRetryCount++;
                            tryAutoJoin();
                        } else {
                            showLoadingOverlay(false);
                            state.isJoining = false;
                        }
                    } else {
                        showLoadingOverlay(false);
                        state.isJoining = false;
                    }
                }, 3000);
            }, 400);
        }
    }

    // ────────────────────────────────────────────────────────────────
    // Polling: update state every 5 seconds
    // ────────────────────────────────────────────────────────────────

    async function poll(token) {
        const data = await apiGet(token);
        if (!data) return;

        state.isOpenRoom = data.isOpenRoom;
        state.callActive = data.callActive;
        state.participantCount = data.participantCount ?? 0;
        state.emptySince = data.emptySince;

        upsertBadge(state.isOpenRoom, state.participantCount, state.callActive);

        // Auto-join if room is open but call is not active (needs to start)
        if (state.isOpenRoom && !state.callActive && !state.isJoining) {
            tryAutoJoin();
        }
    }

    // ────────────────────────────────────────────────────────────────
    // Navigation: detect when the active Talk conversation changes
    // ────────────────────────────────────────────────────────────────

    function getTokenFromURL() {
        // Talk URL formats: /apps/spreed, /call/{token}, /apps/talk
        const m = window.location.pathname.match(/\/(?:call|apps\/talk)\/([a-zA-Z0-9_-]+)/)
               || window.location.hash.match(/#\/([a-zA-Z0-9_-]+)/);
        return m ? m[1] : null;
    }

    function onTokenChange(token) {
        if (token === state.currentToken) return;
        state.currentToken = token;
        state.isOpenRoom = false;
        state.callActive = false;
        state.participantCount = 0;
        state.isJoining = false;
        state.joinRetryCount = 0;

        // Clean up
        clearInterval(state.pollTimer);
        showLoadingOverlay(false);
        document.getElementById('tpr-open-badge')?.remove();
        document.getElementById('tpr-toggle-btn')?.remove();

        if (!token) return;

        // Immediate fetch, then periodic
        poll(token);
        state.pollTimer = setInterval(() => poll(token), 5000);

        // Re-render toggle button when UI re-renders
        observeHeader(token);
    }

    function watchNavigation() {
        // Check on load
        onTokenChange(getTokenFromURL());

        // Check on navigation events
        window.addEventListener('hashchange', () => onTokenChange(getTokenFromURL()));
        window.addEventListener('popstate', () => onTokenChange(getTokenFromURL()));

        // Poll for URL changes (Vue Router doesn't fire events)
        let lastPath = location.pathname + location.hash;
        setInterval(() => {
            const now = location.pathname + location.hash;
            if (now !== lastPath) {
                lastPath = now;
                onTokenChange(getTokenFromURL());
            }
        }, 500);
    }

    function observeHeader(token) {
        const target = document.querySelector('.top-bar, .conversation-header, #content-vue');
        if (!target) return;

        const observer = new MutationObserver(() => {
            if (!document.getElementById('tpr-toggle-btn')) {
                upsertToggleButton(token, state.isOpenRoom);
            }
        });
        observer.observe(target, { childList: true, subtree: true });

        // Stop observing after 30s to avoid memory leak
        setTimeout(() => observer.disconnect(), 30000);
    }

    // ────────────────────────────────────────────────────────────────
    // Boot
    // ────────────────────────────────────────────────────────────────

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', watchNavigation);
    } else {
        watchNavigation();
    }

})();