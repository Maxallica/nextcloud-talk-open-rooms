# Talk OpenRooms — Architecture & Implementation

## Overview

Talk OpenRooms transforms Nextcloud Talk conversations into Discord-style persistent voice channels. The implementation is minimal, resource-efficient, and requires no external services.

## Key Design Decisions

### 1. Resource Efficiency
**Decision:** Calls end when the last person leaves (no headless participants, no ghost users)

**Rationale:** 
- Saves CPU, RAM, and bandwidth on the server
- No need for artificial keepalive mechanisms
- Simpler implementation (no complex state management)
- Users don't notice the difference — auto-join is instant

**Trade-off:** The first person to re-enter after everyone left needs to start the call, but this happens automatically via auto-join.

### 2. Auto-Join via Frontend
**Decision:** Use JavaScript to automatically click the "Join call" button

**Rationale:**
- No core modifications needed
- Works with any Talk version
- Easy to maintain and update
- Respects Talk's existing call flow

**Trade-off:** Slightly hacky (DOM manipulation), but reliable across Talk versions.

### 3. No Room Cap
**Decision:** Removed maximum persistent rooms limit

**Rationale:**
- Since calls end when empty, there's no resource concern
- Admins don't need to manage limits
- Simpler UX (no "max reached" errors)

**Trade-off:** None — this is pure simplification.

### 4. Database Flags
**Decision:** Store persistence state in `talk_rooms` table

**Columns:**
- `is_persistent` (tinyint) — Is this an OpenRoom?
- `keepalive_seconds` (int) — How long to show "Opening..." after empty
- `empty_since` (bigint) — Timestamp when room became empty

**Rationale:**
- Minimal schema changes
- Easy to query and maintain
- Survives server restarts

## Data Flow

### Enabling OpenRoom Mode
```
Moderator clicks "🔒 Open: OFF"
    ↓
POST /ocs/v2.php/apps/talk_open_rooms/api/v1/room/{token}/persistent
    ↓
RoomController::toggle()
    ↓
UPDATE talk_rooms SET is_persistent=1, keepalive_seconds=N, empty_since=NULL
    ↓
Frontend shows "🟢 Open" badge
```

### User Enters OpenRoom
```
User navigates to room
    ↓
open-rooms.js detects token change
    ↓
GET /ocs/v2.php/apps/talk_open_rooms/api/v1/room/{token}/status
    ↓
Response: { isOpenRoom: true, callActive: false, participantCount: 0 }
    ↓
showLoadingOverlay(true) → "Opening room..."
    ↓
Auto-click "Join call" button
    ↓
WebRTC connection established
    ↓
showLoadingOverlay(false)
    ↓
User in call (no ringing, no dialog)
```

### Last Person Leaves
```
All participants leave call
    ↓
Talk dispatches CallEndedEvent
    ↓
CallEndedListener::handle()
    ↓
Check if is_persistent=1
    ↓
UPDATE talk_rooms SET empty_since=NOW()
    ↓
Call ends normally (saves resources)
```

### Keepalive Cleanup
```
Every 60 seconds (Nextcloud cron)
    ↓
KeepAliveJob::run()
    ↓
Find rooms WHERE is_persistent=1 AND empty_since IS NOT NULL
    ↓
For each room:
    if (keepalive_seconds > 0 AND time_since_empty >= keepalive_seconds):
        UPDATE talk_rooms SET empty_since=NULL
    ↓
Room is now "closed" (next person will see "Opening..." again)
```

## Component Details

### Backend (PHP)

#### Application.php
- Bootstrap class
- Registers CallEndedListener for CallEndedEvent
- No other hooks needed

#### CallEndedListener.php
- Listens to CallEndedEvent
- Checks if room is persistent
- Sets `empty_since` timestamp
- That's it — simple!

#### RoomController.php
- `toggle(token)` — Enable/disable OpenRoom mode
- `status(token)` — Get room state and participant count
- Helper methods for permission checks

#### KeepAliveJob.php
- Runs every 60 seconds
- Clears stale `empty_since` timestamps
- Only processes rooms past their keepalive timeout

#### AdminController.php & AdminSettings.php
- Simple admin panel
- Configure default keepalive duration
- Display E2EE warning

#### Migration
- Adds 3 columns to `talk_rooms`:
  - `is_persistent` (SMALLINT, default 0)
  - `keepalive_seconds` (INT, default 300)
  - `empty_since` (BIGINT, nullable)

### Frontend (JavaScript)

#### open-rooms.js
No build step — plain vanilla JS loaded via info.xml.

**Key Functions:**
- `apiGet(token)` — Fetch room status
- `apiToggle(token)` — Toggle OpenRoom mode
- `upsertBadge()` — Show/hide 🟢 badge with participant count
- `showLoadingOverlay()` — Display "Opening room..." overlay
- `tryAutoJoin()` — Auto-click join button with retry logic
- `poll(token)` — Update state every 5 seconds
- `watchNavigation()` — Detect room changes (SPA navigation)
- `observeHeader()` — Re-inject toggle button when UI re-renders

**State Management:**
```javascript
state = {
    currentToken: null,
    isOpenRoom: false,
    callActive: false,
    participantCount: 0,
    emptySince: null,
    isJoining: false,
    pollTimer: null,
    joinRetryCount: 0,
}
```

**Auto-Join Logic:**
1. Check if room is OpenRoom
2. Check if not already in call
3. Show loading overlay
4. Find and click "Join call" button
5. Wait 3 seconds
6. If still not in call, retry (max 3 times)
7. Hide loading overlay

## API Specification

### POST /ocs/v2.php/apps/talk_open_rooms/api/v1/room/{token}/persistent

Toggle OpenRoom mode (moderators only).

**Response:**
```json
{
  "ocs": {
    "data": {
      "token": "abc123",
      "isOpenRoom": true,
      "keepaliveSeconds": 300
    }
  }
}
```

### GET /ocs/v2.php/apps/talk_open_rooms/api/v1/room/{token}/status

Get room status (members only).

**Response:**
```json
{
  "ocs": {
    "data": {
      "token": "abc123",
      "isOpenRoom": true,
      "callActive": true,
      "participantCount": 3,
      "emptySince": null
    }
  }
}
```

## Security Considerations

### Permissions
- Only moderators can toggle OpenRoom mode
- Only room members can view status
- Respects Talk's existing ACL system

### E2EE
- Keys renegotiate when new user joins empty room
- This is **normal and secure** (standard E2EE behavior)
- No server-side key storage
- Admin warning displayed in settings

### Resource Protection
- No cap needed (calls end when empty)
- Keepalive timeout prevents infinite "opening" state
- Background job cleans up stale states

## Performance

### Server Impact
- **Idle rooms:** Zero impact (call ended, no processes)
- **Active rooms:** Same as normal Talk calls
- **Database:** 3 extra columns, minimal overhead
- **Background job:** Runs every 60s, processes only persistent rooms

### Client Impact
- **JavaScript:** ~300 lines, no dependencies
- **Polling:** Every 5 seconds (only when viewing OpenRoom)
- **DOM manipulation:** Minimal, targeted selectors
- **Memory:** Negligible (small state object)

## Testing

### Unit Tests
- `testNonPersistentRoomIsIgnored` — Normal rooms unaffected
- `testPersistentRoomSetsEmptySince` — OpenRooms get timestamp

### Manual Testing
1. Enable OpenRoom on a conversation
2. Verify badge appears
3. Enter room → auto-join works
4. Leave room → call continues for others
5. Everyone leaves → call ends
6. Re-enter → auto-join again
7. Check admin settings
8. Verify E2EE warning

## Future Improvements

### Optional (Not in MVP)
1. **Talk Core Integration** — Native support without DOM hacking
2. **Room Templates** — Pre-configured OpenRoom settings
3. **Bulk Operations** — Enable OpenRoom on multiple rooms
4. **Statistics** — Track OpenRoom usage
5. **Mobile App** — Native mobile support

### Upstream Contribution
If Talk core adds support for persistent rooms, we could:
1. Submit PR to add `setCancelled()` to `BeforeCallEndedEvent`
2. Contribute native OpenRoom UI components
3. Add official persistent room type

But for now, this app works perfectly as-is!

## Comparison with Alternatives

### Option A: Headless Client (Not Chosen)
- ❌ Requires separate daemon process
- ❌ Complex state management
- ❌ Higher resource usage
- ❌ E2EE complications

### Option B: Extended Call Manager (Chosen)
- ✅ Simple implementation
- ✅ No external processes
- ✅ Resource efficient
- ✅ Easy to maintain
- ✅ Works with existing Talk

## Conclusion

Talk OpenRooms is a minimal, elegant solution that delivers Discord-style persistent voice channels without modifying Talk core or adding external services. The implementation is:

- **Simple:** ~500 lines of PHP, ~300 lines of JS
- **Efficient:** Zero resource usage when rooms are empty
- **Reliable:** Works with Talk 27-30, no breaking changes
- **Secure:** Respects permissions, E2EE compatible
- **Maintainable:** Clear code structure, well-documented

Perfect for a single developer to build and maintain! 🎉