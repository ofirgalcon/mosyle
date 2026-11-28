<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MosyleAddSyncStatus extends Migration
{
    private $tableName = 'mosyle';

    public function up()
    {
        $capsule = new Capsule();
        
        if ($capsule::schema()->hasTable($this->tableName)) {
            // Add new column for MunkiReport client check-in timestamp
            if (!$capsule::schema()->hasColumn($this->tableName, 'munkireport_checkin_timestamp')) {
                $capsule::schema()->table($this->tableName, function (Blueprint $table) {
                    $table->bigInteger('munkireport_checkin_timestamp')->nullable();
                });
            }
            
            // Add sync_status column
            if (!$capsule::schema()->hasColumn($this->tableName, 'sync_status')) {
                $capsule::schema()->table($this->tableName, function (Blueprint $table) {
                    $table->string('sync_status')->nullable();
                });
            }
            
            // Add indexes for the new columns
            $capsule::connection()->getPdo()->exec('CREATE INDEX IF NOT EXISTS mosyle_munkireport_checkin_timestamp_index ON mosyle (munkireport_checkin_timestamp)');
            $capsule::connection()->getPdo()->exec('CREATE INDEX IF NOT EXISTS mosyle_sync_status_index ON mosyle (sync_status)');
        }
    }

    public function down()
    {
        $capsule = new Capsule();
        
        if ($capsule::schema()->hasTable($this->tableName)) {
            // Remove the indexes we added
            $capsule::connection()->getPdo()->exec('DROP INDEX IF EXISTS mosyle_munkireport_checkin_timestamp_index ON mosyle');
            $capsule::connection()->getPdo()->exec('DROP INDEX IF EXISTS mosyle_sync_status_index ON mosyle');
            
            // Drop the new columns
            if ($capsule::schema()->hasColumn($this->tableName, 'munkireport_checkin_timestamp')) {
                $capsule::schema()->table($this->tableName, function (Blueprint $table) {
                    $table->dropColumn('munkireport_checkin_timestamp');
                });
            }
            
            if ($capsule::schema()->hasColumn($this->tableName, 'sync_status')) {
                $capsule::schema()->table($this->tableName, function (Blueprint $table) {
                    $table->dropColumn('sync_status');
                });
            }
        }
    }
}
