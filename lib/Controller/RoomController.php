<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\Controller;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Simplified API endpoints for Talk OpenRooms.
 * Works with NC 33 / Talk 18+ schema.
 */
class RoomController extends OCSController {
    public function __construct(
        string $appName,
        IRequest $request,
        private IDBConnection $db,
        private IUserSession $userSession,
    ) {
        parent::__construct($appName, $request);
    }

    /**
     * POST /ocs/v2.php/apps/talk_open_rooms/api/v1/room/{token}/persistent
     * Toggle OpenRoom mode on a room.
     */
    #[NoAdminRequired]
    public function toggle(string $token): DataResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new DataResponse([], Http::STATUS_UNAUTHORIZED);
        }

        // Simple toggle - just flip the is_persistent flag
        $qb = $this->db->getQueryBuilder();
        $qb->select('is_persistent')
            ->from('talk_rooms')
            ->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
        $result = $qb->executeQuery();
        $row = $result->fetch();
        $result->closeCursor();

        if (!$row) {
            return new DataResponse(['error' => 'Room not found'], Http::STATUS_NOT_FOUND);
        }

        $newValue = $row['is_persistent'] ? 0 : 1;
        
        $qb = $this->db->getQueryBuilder();
        $qb->update('talk_rooms')
            ->set('is_persistent', $qb->createNamedParameter($newValue, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
            ->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
        $qb->executeStatement();

        return new DataResponse([
            'token' => $token,
            'isOpenRoom' => (bool)$newValue,
        ]);
    }

    /**
     * GET /ocs/v2.php/apps/talk_open_rooms/api/v1/room/{token}/status
     * Get OpenRoom status.
     */
    #[NoAdminRequired]
    public function status(string $token): DataResponse {
        $qb = $this->db->getQueryBuilder();
        $qb->select('is_persistent')
            ->from('talk_rooms')
            ->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
        $result = $qb->executeQuery();
        $row = $result->fetch();
        $result->closeCursor();

        if (!$row) {
            return new DataResponse(['error' => 'Room not found'], Http::STATUS_NOT_FOUND);
        }

        return new DataResponse([
            'token' => $token,
            'isOpenRoom' => (bool)$row['is_persistent'],
        ]);
    }
}