<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\Listener;

use OCA\Spreed\Events\CallEndedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Listens to CallEndedEvent for persistent rooms.
 * 
 * When a call ends in a persistent room (last person left), we update the
 * empty_since timestamp so the frontend knows the room needs to "open" 
 * (auto-join) when the next person enters.
 * 
 * The call ends normally to save server resources (CPU, RAM, bandwidth).
 * The next person to enter will auto-join without seeing a "Start call" dialog.
 */
class CallEndedListener implements IEventListener {
    public function __construct(
        private IDBConnection $db,
        private LoggerInterface $logger,
    ) {}

    public function handle(Event $event): void {
        if (!$event instanceof CallEndedEvent) {
            return;
        }

        $room = $event->getRoom();
        $token = $room->getToken();

        // Check if this is a persistent room
        $qb = $this->db->getQueryBuilder();
        $qb->select('is_persistent')
            ->from('talk_rooms')
            ->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));

        $result = $qb->executeQuery();
        $row = $result->fetch();
        $result->closeCursor();

        if (!$row || empty($row['is_persistent'])) {
            return; // Normal room — nothing to do
        }

        // Mark when the room became empty so frontend knows to auto-open
        $this->markEmptySince($token);
        $this->logger->debug('OpenRoom {token}: call ended, marked as empty', ['token' => $token]);
    }

    private function markEmptySince(string $token): void {
        $qb = $this->db->getQueryBuilder();
        $qb->update('talk_rooms')
            ->set('empty_since', $qb->createNamedParameter(time(), \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
            ->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
        $qb->executeStatement();
    }
}