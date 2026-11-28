<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * The 2025-08-28 migration created these indexes with CREATE INDEX IF NOT EXISTS,
 * which MySQL 8 rejects. This migration only adds the indexes when they are missing.
 * It does not add or drop the columns from that earlier migration.
 */
class MosyleEnsureSyncStatusIndexes extends Migration
{
    private $tableName = 'mosyle';

    private $indexes = [
        'mosyle_munkireport_checkin_timestamp_index' => 'munkireport_checkin_timestamp',
        'mosyle_sync_status_index' => 'sync_status',
    ];

    public function up()
    {
        $capsule = new Capsule();
        if (!$capsule::schema()->hasTable($this->tableName)) {
            return;
        }
        foreach ($this->indexes as $index => $column) {
            if (!$capsule::schema()->hasColumn($this->tableName, $column)) {
                continue;
            }
            if ($this->indexExists($capsule, $index)) {
                continue;
            }
            $capsule::schema()->table($this->tableName, function (Blueprint $table) use ($column, $index) {
                $table->index($column, $index);
            });
        }
    }

    public function down()
    {
        $capsule = new Capsule();
        if (!$capsule::schema()->hasTable($this->tableName)) {
            return;
        }
        foreach (array_keys($this->indexes) as $index) {
            if (!$this->indexExists($capsule, $index)) {
                continue;
            }
            $this->dropIndex($capsule, $index);
        }
    }

    private function indexExists($capsule, $index)
    {
        $conn = $capsule::connection();
        $driver = $conn->getDriverName();
        if ($driver === 'sqlite') {
            $rows = $conn->select(
                'SELECT 1 AS present FROM sqlite_master WHERE type = ? AND name = ?',
                ['index', $index]
            );
            return !empty($rows);
        }
        $table = $conn->getTablePrefix() . $this->tableName;
        $rows = $conn->select(
            'SELECT 1 AS present FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1',
            [$table, $index]
        );
        return !empty($rows);
    }

    private function dropIndex($capsule, $index)
    {
        $conn = $capsule::connection();
        $driver = $conn->getDriverName();
        if ($driver === 'sqlite') {
            $conn->statement('DROP INDEX IF EXISTS ' . $index);
            return;
        }
        $table = $conn->getTablePrefix() . $this->tableName;
        $conn->statement('DROP INDEX `' . str_replace('`', '', $index) . '` ON `' . str_replace('`', '', $table) . '`');
    }
}
