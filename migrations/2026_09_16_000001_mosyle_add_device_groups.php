<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MosyleAddDeviceGroups extends Migration
{
    private $tableName = 'mosyle';

    public function up()
    {
        $capsule = new Capsule();

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->string('deviceudid')->nullable();
            $table->mediumText('device_groups')->nullable();
        });

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->index('deviceudid');
        });
    }

    public function down()
    {
        $capsule = new Capsule();
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->dropIndex(['deviceudid']);
            $table->dropColumn(['deviceudid', 'device_groups']);
        });
    }
}
