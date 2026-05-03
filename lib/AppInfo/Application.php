<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\AppInfo;

use OCA\TalkOpenRooms\Listener\CallEndedListener;
use OCA\TalkOpenRooms\Listener\ScriptLoader;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;

/**
 * Entry point for Talk OpenRooms.
 * 
 * This app transforms Talk conversations into Discord-style persistent voice channels:
 * - Rooms are marked as "always open" for members
 * - When the last person leaves, the call ends (saves resources)
 * - When someone enters, they auto-join instantly (no "Start call" dialog)
 * - No ringing or call notifications — silent join like Discord/TeamSpeak
 */
class Application extends App implements IBootstrap {
    public const APP_ID = 'talk_open_rooms';

    public function __construct() {
        parent::__construct(self::APP_ID);
    }

    public function register(IRegistrationContext $context): void {
        // Inject open-rooms.js on EVERY Nextcloud page (including /apps/spreed/).
        // The <js> tag in info.xml only loads on this app's own pages,
        // so we use BeforeTemplateRenderedEvent instead.
        $context->registerEventListener(
            BeforeTemplateRenderedEvent::class,
            ScriptLoader::class,
        );

        // Record empty_since when a persistent room's call ends
        $context->registerEventListener(
            \OCA\Spreed\Events\CallEndedEvent::class,
            CallEndedListener::class,
        );
    }

    public function boot(IBootContext $context): void {}
}
