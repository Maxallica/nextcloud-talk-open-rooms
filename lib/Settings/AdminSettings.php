<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\Settings;

use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;

class AdminSettings implements ISettings {
    public function __construct(
        private IL10N $l,
        private IURLGenerator $url,
    ) {}

    public function getForm(): TemplateResponse {
        return new TemplateResponse('talk_open_rooms', 'admin', [], 'blank');
    }

    public function getSection(): string {
        return 'talk';
    }

    public function getPriority(): int {
        return 50;
    }
}
