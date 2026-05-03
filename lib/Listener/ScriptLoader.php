<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\Listener;

use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/**
 * Injects open-rooms.js into every Nextcloud page.
 *
 * Why not use <js> in info.xml?
 *   The <js> tag only loads scripts on pages rendered by this app's own
 *   controllers. Talk runs under /apps/spreed/ — a different app — so
 *   <js> never fires there.
 *
 * This listener fires on BeforeTemplateRenderedEvent, which Nextcloud
 * dispatches before rendering ANY page regardless of which app owns it.
 *
 * Util::addScript('talk_open_rooms', 'open-rooms') loads:
 *   /apps/talk_open_rooms/js/open-rooms.js
 */
class ScriptLoader implements IEventListener {
    public function handle(Event $event): void {
        if (!$event instanceof BeforeTemplateRenderedEvent) {
            return;
        }

        // Only inject on full HTML pages, not AJAX/JSON responses
        if (!$event->isLoggedIn()) {
            return;
        }

        Util::addScript('talk_open_rooms', 'open-rooms');
    }
}
