<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\Tests\Unit;

use OCA\TalkOpenRooms\Listener\CallEndedListener;
use OCA\Spreed\Events\CallEndedEvent;
use OCA\Spreed\Room;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Run with:
 *   cd /var/www/html && php vendor/bin/phpunit apps/talk_open_rooms/tests/
 */
class CallEndedListenerTest extends TestCase {
    private IDBConnection $db;

    protected function setUp(): void {
        $this->db = \OC::$server->getDatabaseConnection();
    }

    protected function tearDown(): void {
        $qb = $this->db->getQueryBuilder();
        $qb->delete('talk_rooms')
            ->where($qb->expr()->like('token', $qb->createNamedParameter('test-openrooms-%')));
        $qb->executeStatement();
    }

    public function testNonPersistentRoomIsIgnored(): void {
        $token = 'test-openrooms-normal-' . uniqid();
        $this->insertRoom($token, 0);

        $listener = new CallEndedListener($this->db, new NullLogger());
        $listener->handle($this->makeEvent($token));

        $this->assertNull($this->getEmptySince($token));
    }

    public function testPersistentRoomSetsEmptySince(): void {
        $token = 'test-openrooms-persistent-' . uniqid();
        $this->insertRoom($token, 1);

        $listener = new CallEndedListener($this->db, new NullLogger());
        $listener->handle($this->makeEvent($token));

        $emptySince = $this->getEmptySince($token);
        $this->assertNotNull($emptySince);
        $this->assertGreaterThan(0, (int)$emptySince);
    }

    // -------------------------------------------------------------------------

    private function insertRoom(string $token, int $isPersistent): void {
        $qb = $this->db->getQueryBuilder();
        $qb->insert('talk_rooms')->values([
            'token'         => $qb->createNamedParameter($token),
            'name'          => $qb->createNamedParameter('Test Room'),
            'type'          => $qb->createNamedParameter(1),
            'is_persistent' => $qb->createNamedParameter($isPersistent),
        ]);
        $qb->executeStatement();
    }

    private function getEmptySince(string $token): mixed {
        $qb = $this->db->getQueryBuilder();
        $qb->select('empty_since')
            ->from('talk_rooms')
            ->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
        $result = $qb->executeQuery();
        $row    = $result->fetch();
        $result->closeCursor();
        return $row ? $row['empty_since'] : null;
    }

    private function makeEvent(string $token): CallEndedEvent {
        $room = $this->createMock(Room::class);
        $room->method('getToken')->willReturn($token);
        $event = $this->createMock(CallEndedEvent::class);
        $event->method('getRoom')->willReturn($room);
        return $event;
    }
}
