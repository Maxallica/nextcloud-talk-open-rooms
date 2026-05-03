# Talk OpenRooms

**Discord-style persistent voice channels for Nextcloud Talk**

Transform any Talk conversation into a persistent voice channel. Users can join instantly without ringing or "Start call" dialogs — just like Discord or TeamSpeak.

## Features

- **🔓 Open Rooms** — Mark any Talk room as an "OpenRoom" with one click
- **⚡ Instant Join** — Users auto-join the call immediately when entering the room
- **🤫 Silent** — No ringing, no call notifications — seamless entry like Discord
- **🟢 Live Status** — See who's in the room and if it's active
- **💰 Resource Efficient** — Calls end when empty (no wasted CPU/RAM)
- **🔒 E2EE Compatible** — Keys renegotiate on join (normal, secure behavior)

## How It Works

1. **Moderator enables OpenRoom** on a conversation (click the 🔒 button)
2. **Room gets a 🟢 badge** showing it's an OpenRoom
3. **Anyone who enters** the room automatically joins the call
4. **When everyone leaves**, the call ends normally (saves resources)
5. **Next person enters** → auto-joins again, instantly

## Installation

### From Nextcloud App Store (recommended)

1. Go to your Nextcloud admin panel
2. Navigate to **Apps → Communication**
3. Search for "Talk OpenRooms"
4. Click **Download and enable**

### Manual Installation

```bash
# 1. Clone or download the app
git clone https://github.com/Maxallica/nextcloud-talk-open-rooms.git talk_open_rooms

# 2. Copy to your Nextcloud apps directory
cp -r talk_open_rooms /var/www/html/apps/

# 3. Set proper ownership
chown -R www-data:www-data /var/www/html/apps/talk_open_rooms

# 4. Enable the app
sudo -u www-data php occ app:enable talk_open_rooms

# 5. Run the database migration
sudo -u www-data php occ migrations:execute talk_open_rooms

# 6. Clear cache
sudo -u www-data php occ maintenance:repair
```

## Usage

### For Moderators

1. Open any Talk conversation
2. Look for the **🔒 Open: OFF** button in the conversation actions menu (three dots)
3. Click it to enable OpenRoom mode
4. A **🟢 Open** badge will appear next to the room name

### For Users

1. Open a conversation with the **🟢 Open** badge
2. You'll see "Opening room..." briefly
3. You're automatically in the call — no dialog, no ringing
4. Start talking, share your screen, etc.
5. When you leave, the call continues for others
6. When everyone leaves, the call ends

## Admin Settings

Go to **Settings → Talk → Talk OpenRooms** to configure:

- **Default keepalive** (seconds) — How long to show "Opening..." after the last user leaves
  - `0` = Always ready (room opens instantly even if empty)
  - `300` = 5 minutes (default)
  - Higher values give more time before the room "closes"

## Requirements

- Nextcloud 27–30
- Talk app installed and configured
- PHP 8.0+

## E2EE (End-to-End Encryption)

When E2EE is enabled and a new user joins an empty OpenRoom, encryption keys are renegotiated. **This is normal and secure** — rekeying on join is standard behavior in any E2EE system (like Signal, WhatsApp, etc.). No special action needed.

## Troubleshooting

### Auto-join not working?

1. Make sure JavaScript is enabled in your browser
2. Check browser console for errors (F12)
3. Verify the room is actually marked as OpenRoom (🟢 badge visible)
4. Try refreshing the page

### Call ends immediately after joining?

This shouldn't happen, but if it does:
1. Check if your Nextcloud cron is running: `sudo -u www-data php occ maintenance:repair`
2. Verify the database migration ran: `sudo -u www-data php occ migrations:status talk_open_rooms`

### Badge not showing?

1. Clear browser cache (Ctrl+Shift+R)
2. Check if Talk app is up to date
3. Verify the app is enabled: `sudo -u www-data php occ app:list | grep talk_open_rooms`

## Development

### Testing

```bash
# Run unit tests
cd /var/www/html/apps/talk_open_rooms
php ../../vendor/bin/phpunit tests/
```

### Project Structure

```
talk_open_rooms/
├── appinfo/
│   ├── info.xml              # App metadata
│   └── routes.php            # API routes
├── lib/
│   ├── AppInfo/
│   │   └── Application.php   # App bootstrap
│   ├── BackgroundJob/
│   │   └── KeepAliveJob.php  # Cleanup job (every 60s)
│   ├── Controller/
│   │   ├── AdminController.php
│   │   └── RoomController.php # API endpoints
│   ├── Listener/
│   │   └── CallEndedListener.php # Event handler
│   ├── Migration/
│   │   └── Version20250601000000.php
│   └── Settings/
│       └── AdminSettings.php
├── src/
│   └── open-rooms.js         # Frontend (no build step)
├── templates/
│   └── admin.php             # Admin settings UI
├── tests/
│   └── CallEndedListenerTest.php
└── LICENSE                   # AGPL v3
```

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Run tests
5. Submit a pull request

## License

AGPL v3 — See [LICENSE](LICENSE) for details.

## Support

- **Issues:** https://github.com/Maxallica/nextcloud-talk-open-rooms/issues
- **Discussions:** https://github.com/Maxallica/nextcloud-talk-open-rooms/discussions

---

Built with ❤️ for the Nextcloud community