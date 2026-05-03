<?php
declare(strict_types=1);

namespace OCA\TalkOpenRooms\Migration;

use Closure;
use Doctrine\DBAL\Types\Types;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds 3 columns to talk_rooms:
 *   is_persistent      SMALLINT  default 0  — OpenRoom flag
 *   keepalive_seconds  INT       default 300 — seconds before "closing" after last user leaves (0=∞)
 *   empty_since        BIGINT    nullable    — unix ts when room last became empty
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
                'notnull'  => true,
                'default'  => 0,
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
