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
        // Clean up any test rooms
        $qb = $this->db->getQueryBuilder();
        $qb->delete('talk_rooms')
            ->where($qb->expr()->like('token', $qb->createNamedParameter('test-%')));
        $qb->executeStatement();
    }

    public function testNonPersistentRoomIsIgnored(): void {
        // Create a normal room (is_persistent=0)
        $token = 'test-normal-' . uniqid();
        $qb = $this->db->getQueryBuilder();
        $qb->insert('talk_rooms')->values([
            'token'         => $qb->createNamedParameter($token),
            'name'          => $qb->createNamedParameter('Test Normal'),
            'type'          => $qb->createNamedParameter(1),
            'is_persistent' => $qb->createNamedParameter(0),
        ]);
        $qb->executeStatement();

        $room = $this->createMock(Room::class);
        $room->method('getToken')->willReturn($token);

        $event = $this->createMock(CallEndedEvent::class);
        $event->method('getRoom')->willReturn($room);

        $listener = new CallEndedListener($this->db, new NullLogger());
        $listener->handle($event);

        // Verify empty_since was NOT set
        $qb = $this->db->getQueryBuilder();
        $qb->select('empty_since')
            ->from('talk_rooms')
            ->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
        $result = $qb->executeQuery();
        $row = $result->fetch();
        $result->closeCursor();

        $this->assertNull($row['empty_since']);
    }

    public function testPersistentRoomSetsEmptySince(): void {
        // Create a persistent room
        $token = 'test-persistent-' . uniqid();
        $qb = $this->db->getQueryBuilder();
        $qb->insert('talk_rooms')->values([
            'token'         => $qb->createNamedParameter($token),
            'name'          => $qb->createNamedParameter('Test Persistent'),
            'type'          => $qb->createNamedParameter(1),
            'is_persistent' => $qb->createNamedParameter(1),
        ]);
        $qb->executeStatement();

        $room = $this->createMock(Room::class);
        $room->method('getToken')->willReturn($token);

        $event = $this->createMock(CallEndedEvent::class);
        $event->method('getRoom')->willReturn($room);

        $listener = new CallEndedListener($this->db, new NullLogger());
        $listener->handle($event);

        // Verify empty_since WAS set
        $qb = $this->db->getQueryBuilder();
        $qb->select('empty_since')
            ->from('talk_rooms')
            ->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
        $result = $qb->executeQuery();
        $row = $result->fetch();
        $result->closeCursor();

        $this->assertNotNull($row['empty_since']);
        $this->assertGreaterThan(0, (int)$row['empty_since']);
    }
}