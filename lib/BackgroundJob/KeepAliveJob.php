<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\BackgroundJob;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Cleanup job for Talk OpenRooms.
 * 
 * Runs every 60 seconds to clear stale empty_since timestamps
 * from persistent rooms that have passed their keepalive timeout.
 * 
 * Note: We don't need to actively manage calls — the call ends naturally
 * when the last person leaves, and auto-join handles reconnection.
 */
class KeepAliveJob extends TimedJob {
    public function __construct(
        ITimeFactory $time,
        private IDBConnection $db,
        private LoggerInterface $logger,
    ) {
        parent::__construct($time);
        $this->setInterval(60);
    }

    protected function run(mixed $argument): void {
        $now = time();

        // Find persistent rooms that have been empty longer than their timeout
        $qb = $this->db->getQueryBuilder();
        $qb->select('id', 'token', 'keepalive_seconds', 'empty_since')
            ->from('talk_rooms')
            ->where($qb->expr()->eq('is_persistent', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->isNotNull('empty_since'));

        $result = $qb->executeQuery();
        $rows = $result->fetchAll();
        $result->closeCursor();

        foreach ($rows as $row) {
            $keepalive = (int)$row['keepalive_seconds'];
            $emptySince = (int)$row['empty_since'];

            // keepalive=0 means indefinite — skip
            if ($keepalive === 0) {
                continue;
            }

            $emptyFor = $now - $emptySince;
            if ($emptyFor >= $keepalive) {
                // Timeout elapsed — clear the timestamp
                $upd = $this->db->getQueryBuilder();
                $upd->update('talk_rooms')
                    ->set('empty_since', $upd->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
                    ->where($upd->expr()->eq('id', $upd->createNamedParameter($row['id'], IQueryBuilder::PARAM_INT)));
                $upd->executeStatement();

                $this->logger->debug(
                    'TalkOpenRooms: room {token} keepalive timeout ({sec}s), cleared.',
                    ['token' => $row['token'], 'sec' => $keepalive]
                );
            }
        }
    }
}