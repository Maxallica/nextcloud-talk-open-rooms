<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use OCP\IRequest;

class AdminController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private IConfig $config,
    ) {
        parent::__construct($appName, $request);
    }

    #[AuthorizedAdminSetting(settings: \OCA\TalkOpenRooms\Settings\AdminSettings::class)]
    public function index(): TemplateResponse {
        return new TemplateResponse('talk_open_rooms', 'admin', [
            'default_keepalive' => $this->config->getAppValue('talk_open_rooms', 'default_keepalive', '300'),
        ], 'blank');
    }

    #[AuthorizedAdminSetting(settings: \OCA\TalkOpenRooms\Settings\AdminSettings::class)]
    public function save(): TemplateResponse {
        $keepalive = max(0, (int)$this->request->getParam('default_keepalive', 300));

        $this->config->setAppValue('talk_open_rooms', 'default_keepalive', (string)$keepalive);

        return new TemplateResponse('talk_open_rooms', 'admin', [
            'default_keepalive' => $keepalive,
            'saved'             => true,
        ], 'blank');
    }
}