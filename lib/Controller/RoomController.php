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
 * OCS API controller for Talk OpenRooms.
 *
 * Endpoints:
 *   POST /api/v1/room/{token}/persistent  — toggle OpenRoom (moderators only)
 *   GET  /api/v1/room/{token}/status      — get room state (room members only)
 *
 * Participant type constants from OCA\Spreed\Participant:
 *   OWNER     = 1
 *   MODERATOR = 2
 *   USER      = 4  (regular member)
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

    // -------------------------------------------------------------------------
    // POST /api/v1/room/{token}/persistent
    // Toggle OpenRoom mode — moderators only
    // -------------------------------------------------------------------------

    #[NoAdminRequired]
    public function toggle(string $token): DataResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new DataResponse([], Http::STATUS_UNAUTHORIZED);
        }

        // Only owners (1) and moderators (2) may toggle OpenRoom mode
        if (!$this->isModerator($token, $user->getUID())) {
            return new DataResponse(
                ['error' => 'Only moderators can change OpenRoom mode'],
                Http::STATUS_FORBIDDEN
            );
        }

        // Read current flag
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

        // Flip the flag; also clear empty_since when enabling
        $qb = $this->db->getQueryBuilder();
        $upd = $qb->update('talk_rooms')
            ->set('is_persistent', $qb->createNamedParameter($newValue, IQueryBuilder::PARAM_INT));
        if ($newValue === 1) {
            $upd->set('empty_since', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL));
        }
        $upd->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
        $qb->executeStatement();

        return new DataResponse([
            'token'      => $token,
            'isOpenRoom' => (bool)$newValue,
        ]);
    }

    // -------------------------------------------------------------------------
    // GET /api/v1/room/{token}/status
    // Returns isOpenRoom + callActive + participantCount
    // Any room member may call this.
    // -------------------------------------------------------------------------

    #[NoAdminRequired]
    public function status(string $token): DataResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new DataResponse([], Http::STATUS_UNAUTHORIZED);
        }

        // Fetch room row — we need id, is_persistent, active_since, empty_since
        $qb = $this->db->getQueryBuilder();
        $qb->select('r.id', 'r.is_persistent', 'r.active_since', 'r.empty_since')
            ->from('talk_rooms', 'r')
            ->where($qb->expr()->eq('r.token', $qb->createNamedParameter($token)));
        $result = $qb->executeQuery();
        $row = $result->fetch();
        $result->closeCursor();

        if (!$row) {
            return new DataResponse(['error' => 'Room not found'], Http::STATUS_NOT_FOUND);
        }

        // Security: only room members see OpenRoom status
        // (public rooms are world-joinable so we allow non-members there,
        // but for private rooms we check membership)
        // Simple check: if the user is a participant, allow. Otherwise deny.
        // Note: we don't block non-members from knowing a room exists —
        // they'd see it in the Talk sidebar anyway.
        // We DO block non-members from seeing participant counts.
        $isMember = $this->isParticipant($token, $user->getUID());

        // Count active participants (in_call > 0 means they are in the call)
        // in_call is a bitmask in Talk 12+; any non-zero value = in call
        $participantCount = 0;
        if ($isMember) {
            $qb2 = $this->db->getQueryBuilder();
            $qb2->selectAlias($qb2->func()->count('*'), 'cnt')
                ->from('talk_participants')
                ->where($qb2->expr()->eq(
                    'room_id',
                    $qb2->createNamedParameter((int)$row['id'], IQueryBuilder::PARAM_INT)
                ))
                ->andWhere($qb2->expr()->gt(
                    'in_call',
                    $qb2->createNamedParameter(0, IQueryBuilder::PARAM_INT)
                ));
            $cResult = $qb2->executeQuery();
            $cRow = $cResult->fetch();
            $cResult->closeCursor();
            $participantCount = (int)($cRow['cnt'] ?? 0);
        }

        // active_since is set by Talk when a call is running, NULL otherwise
        $callActive = $row['active_since'] !== null && $row['active_since'] !== false;

        return new DataResponse([
            'token'            => $token,
            'isOpenRoom'       => (bool)$row['is_persistent'],
            'callActive'       => $callActive,
            'participantCount' => $participantCount,
            'emptySince'       => ($row['empty_since'] && $row['empty_since'] !== false)
                                    ? (int)$row['empty_since']
                                    : null,
        ]);
    }

    // -------------------------------------------------------------------------
    // Helpers — direct DB queries, no Talk internals dependency
    // -------------------------------------------------------------------------

    /**
     * Returns true if $userId is an owner (1) or moderator (2) of the room.
     */
    private function isModerator(string $token, string $userId): bool {
        $qb = $this->db->getQueryBuilder();
        $qb->selectAlias($qb->func()->count('*'), 'cnt')
            ->from('talk_participants', 'p')
            ->join('p', 'talk_rooms', 'r', $qb->expr()->eq('p.room_id', 'r.id'))
            ->where($qb->expr()->eq('r.token',      $qb->createNamedParameter($token)))
            ->andWhere($qb->expr()->eq('p.user_id', $qb->createNamedParameter($userId)))
            ->andWhere($qb->expr()->in(
                'p.participant_type',
                $qb->createNamedParameter([1, 2], IQueryBuilder::PARAM_INT_ARRAY)
            ));
        $result = $qb->executeQuery();
        $row = $result->fetch();
        $result->closeCursor();
        return (int)($row['cnt'] ?? 0) > 0;
    }

    /**
     * Returns true if $userId is any kind of participant in the room.
     */
    private function isParticipant(string $token, string $userId): bool {
        $qb = $this->db->getQueryBuilder();
        $qb->selectAlias($qb->func()->count('*'), 'cnt')
            ->from('talk_participants', 'p')
            ->join('p', 'talk_rooms', 'r', $qb->expr()->eq('p.room_id', 'r.id'))
            ->where($qb->expr()->eq('r.token',      $qb->createNamedParameter($token)))
            ->andWhere($qb->expr()->eq('p.user_id', $qb->createNamedParameter($userId)));
        $result = $qb->executeQuery();
        $row = $result->fetch();
        $result->closeCursor();
        return (int)($row['cnt'] ?? 0) > 0;
    }
}
