<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\Listener;

use OCA\Spreed\Events\CallEndedEvent;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * When Talk ends a call (last participant left), record empty_since on
 * persistent rooms so the frontend knows to auto-open on next entry.
 * We let the call end normally — no resources wasted.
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

        $token = $event->getRoom()->getToken();

        $qb = $this->db->getQueryBuilder();
        $qb->select('is_persistent')
            ->from('talk_rooms')
            ->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));

        $result = $qb->executeQuery();
        $row    = $result->fetch();
        $result->closeCursor();

        if (!$row || empty($row['is_persistent'])) {
            return;
        }

        $upd = $this->db->getQueryBuilder();
        $upd->update('talk_rooms')
            ->set('empty_since', $upd->createNamedParameter(time(), IQueryBuilder::PARAM_INT))
            ->where($upd->expr()->eq('token', $upd->createNamedParameter($token)));
        $upd->executeStatement();

        $this->logger->debug('TalkOpenRooms: {token} call ended, marked empty', ['token' => $token]);
    }
}
