<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\Migration;

use Closure;
use Doctrine\DBAL\Types\Types;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds columns to talk_rooms for OpenRooms support:
 *
 *   is_persistent      — 0/1 flag, marks room as an OpenRoom
 *   keepalive_seconds  — seconds before room is considered "closed" after last user leaves
 *                        (0 = never closes, default 300 = 5 minutes)
 *   empty_since        — unix timestamp of when the room last became empty
 */
class Version20250601000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if (!$schema->hasTable('talk_rooms')) {
            return null;
        }

        $table = $schema->getTable('talk_rooms');

        if (!$table->hasColumn('is_persistent')) {
            $table->addColumn('is_persistent', Types::SMALLINT, [
                'notnull' => true,
                'default' => 0,
                'unsigned' => true,
            ]);
        }

        if (!$table->hasColumn('keepalive_seconds')) {
            $table->addColumn('keepalive_seconds', Types::INTEGER, [
                'notnull' => true,
                'default' => 300,
            ]);
        }

        if (!$table->hasColumn('empty_since')) {
            $table->addColumn('empty_since', Types::BIGINT, [
                'notnull' => false,
                'default' => null,
            ]);
        }

        return $schema;
    }
}