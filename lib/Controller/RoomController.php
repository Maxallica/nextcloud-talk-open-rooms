<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\Controller;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * API endpoints for Talk OpenRooms.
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
     */
    #[NoAdminRequired]
    public function toggle(string $token): DataResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new DataResponse([], Http::STATUS_UNAUTHORIZED);
        }

        if (!$this->isModerator($token, $user->getUID())) {
            return new DataResponse(['error' => 'Must be a moderator to enable OpenRooms'], Http::STATUS_FORBIDDEN);
        }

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
        $keepalive = (int)$this->request->getParam('keepalive_seconds', 300);

        $qb = $this->db->getQueryBuilder();
        $qb->update('talk_rooms')
            ->set('is_persistent',     $qb->createNamedParameter($newValue, IQueryBuilder::PARAM_INT))
            ->set('keepalive_seconds', $qb->createNamedParameter($keepalive, IQueryBuilder::PARAM_INT))
            ->set('empty_since',       $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
            ->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
        $qb->executeStatement();

        return new DataResponse([
            'token'            => $token,
            'isOpenRoom'       => (bool)$newValue,
            'keepaliveSeconds' => $keepalive,
        ]);
    }

    /**
     * GET /ocs/v2.php/apps/talk_open_rooms/api/v1/room/{token}/status
     */
    #[NoAdminRequired]
    public function status(string $token): DataResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new DataResponse([], Http::STATUS_UNAUTHORIZED);
        }

        if (!$this->isParticipant($token, $user->getUID())) {
            return new DataResponse([], Http::STATUS_FORBIDDEN);
        }

        $qb = $this->db->getQueryBuilder();
        $qb->select('is_persistent', 'keepalive_seconds', 'empty_since', 'active_since')
            ->from('talk_rooms')
            ->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
        $result = $qb->executeQuery();
        $row = $result->fetch();
        $result->closeCursor();

        if (!$row) {
            return new DataResponse([], Http::STATUS_NOT_FOUND);
        }

        // Count active participants in the call
        $qb = $this->db->getQueryBuilder();
        $qb->selectAlias($qb->func()->count('*'), 'cnt')
            ->from('talk_sessions', 's')
            ->join('s', 'talk_attendees', 'a', $qb->expr()->eq('s.attendee_id', 'a.id'))
            ->join('a', 'talk_rooms', 'r', $qb->expr()->eq('a.room_id', 'r.id'))
            ->where($qb->expr()->eq('r.token', $qb->createNamedParameter($token)))
            ->andWhere($qb->expr()->gt('s.in_call', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)));
        $countResult = $qb->executeQuery();
        $countRow = $countResult->fetch();
        $countResult->closeCursor();

        return new DataResponse([
            'token'            => $token,
            'isOpenRoom'       => (bool)$row['is_persistent'],
            'callActive'       => $row['active_since'] !== null,
            'participantCount' => (int)($countRow['cnt'] ?? 0),
            'emptySince'       => $row['empty_since'] ? (int)$row['empty_since'] : null,
        ]);
    }

    private function isModerator(string $token, string $userId): bool {
        $qb = $this->db->getQueryBuilder();
        $qb->selectAlias($qb->func()->count('*'), 'cnt')
            ->from('talk_attendees', 'a')
            ->join('a', 'talk_rooms', 'r', $qb->expr()->eq('a.room_id', 'r.id'))
            ->where($qb->expr()->eq('r.token', $qb->createNamedParameter($token)))
            ->andWhere($qb->expr()->eq('a.actor_id', $qb->createNamedParameter($userId)))
            ->andWhere($qb->expr()->eq('a.actor_type', $qb->createNamedParameter('users')))
            ->andWhere($qb->expr()->in('a.participant_type',
                $qb->createNamedParameter([1, 2, 6], IQueryBuilder::PARAM_INT_ARRAY)));
        $result = $qb->executeQuery();
        $row = $result->fetch();
        $result->closeCursor();
        return (int)($row['cnt'] ?? 0) > 0;
    }

    private function isParticipant(string $token, string $userId): bool {
        $qb = $this->db->getQueryBuilder();
        $qb->selectAlias($qb->func()->count('*'), 'cnt')
            ->from('talk_attendees', 'a')
            ->join('a', 'talk_rooms', 'r', $qb->expr()->eq('a.room_id', 'r.id'))
            ->where($qb->expr()->eq('r.token', $qb->createNamedParameter($token)))
            ->andWhere($qb->expr()->eq('a.actor_id', $qb->createNamedParameter($userId)))
            ->andWhere($qb->expr()->eq('a.actor_type', $qb->createNamedParameter('users')));
        $result = $qb->executeQuery();
        $row = $result->fetch();
        $result->closeCursor();
        return (int)($row['cnt'] ?? 0) > 0;
    }
}