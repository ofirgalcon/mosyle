<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MosyleAddAgentSyncFields extends Migration
{
    private $tableName = 'mosyle';

    public function up()
    {
        $capsule = new Capsule();

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->string('mdm_agent_ver')->nullable();
            $table->integer('device_info_last_sync')->nullable();
            $table->integer('device_info_sync_count')->nullable();
        });
    }

    public function down()
    {
        $capsule = new Capsule();
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->dropColumn([
                'mdm_agent_ver',
                'device_info_last_sync',
                'device_info_sync_count',
            ]);
        });
    }
}
