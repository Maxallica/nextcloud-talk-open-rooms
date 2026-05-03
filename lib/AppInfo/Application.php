<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\AppInfo;

use OCA\TalkOpenRooms\Listener\CallEndedListener;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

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
        // We don't need to intercept call ending — we let calls end normally
        // to save server resources. Instead, we handle auto-join on the frontend.
        // 
        // This listener is kept for future extensibility (e.g., if we want to
        // show a "room is opening..." state before auto-join).
        $context->registerEventListener(
            \OCA\Spreed\Events\CallEndedEvent::class,
            CallEndedListener::class,
        );
    }

    public function boot(IBootContext $context): void {}
}