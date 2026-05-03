<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\BackgroundJob;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Runs every 60 seconds.
 * Clears stale empty_since timestamps once the keepalive window has elapsed.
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

        $qb = $this->db->getQueryBuilder();
        $qb->select('id', 'token', 'keepalive_seconds', 'empty_since')
            ->from('talk_rooms')
            ->where($qb->expr()->eq('is_persistent', $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->isNotNull('empty_since'));

        $result = $qb->executeQuery();
        $rows   = $result->fetchAll();
        $result->closeCursor();

        foreach ($rows as $row) {
            $keepalive = (int)$row['keepalive_seconds'];
            if ($keepalive === 0) {
                continue; // 0 = indefinite, never auto-close
            }

            $emptyFor = $now - (int)$row['empty_since'];
            if ($emptyFor >= $keepalive) {
                $upd = $this->db->getQueryBuilder();
                $upd->update('talk_rooms')
                    ->set('empty_since', $upd->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
                    ->where($upd->expr()->eq(
                        'id',
                        $upd->createNamedParameter((int)$row['id'], IQueryBuilder::PARAM_INT)
                    ));
                $upd->executeStatement();

                $this->logger->debug(
                    'TalkOpenRooms: {token} keepalive timeout ({sec}s) — cleared',
                    ['token' => $row['token'], 'sec' => $keepalive]
                );
            }
        }
    }
}
