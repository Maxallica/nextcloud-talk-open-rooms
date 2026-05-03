<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

class AdminController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
    ) {
        parent::__construct($appName, $request);
    }

    #[AuthorizedAdminSetting(settings: \OCA\TalkOpenRooms\Settings\AdminSettings::class)]
    public function index(): TemplateResponse {
        return new TemplateResponse('talk_open_rooms', 'admin', [], 'blank');
    }

    #[AuthorizedAdminSetting(settings: \OCA\TalkOpenRooms\Settings\AdminSettings::class)]
    public function save(): TemplateResponse {
        return new TemplateResponse('talk_open_rooms', 'admin', [
            'saved' => true,
        ], 'blank');
    }
}
