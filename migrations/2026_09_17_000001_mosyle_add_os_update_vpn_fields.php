<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MosyleAddOsUpdateVpnFields extends Migration
{
    private $tableName = 'mosyle';

    public function up()
    {
        $capsule = new Capsule();

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->string('needosupdate')->nullable();
            $table->mediumText('OSUpdateStatus')->nullable();
            $table->mediumText('AvailableOSUpdates')->nullable();
            $table->boolean('isActivationLockEnabled')->nullable();
            $table->string('useremail')->nullable();
            $table->integer('date_last_push')->nullable();
            $table->boolean('hasvpn')->nullable();
            $table->string('vpn_status')->nullable();
        });

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->index('needosupdate');
            $table->index('isActivationLockEnabled');
            $table->index('useremail');
            $table->index('date_last_push');
            $table->index('hasvpn');
            $table->index('vpn_status');
        });
    }

    public function down()
    {
        $capsule = new Capsule();
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->dropIndex(['needosupdate']);
            $table->dropIndex(['isActivationLockEnabled']);
            $table->dropIndex(['useremail']);
            $table->dropIndex(['date_last_push']);
            $table->dropIndex(['hasvpn']);
            $table->dropIndex(['vpn_status']);

            $table->dropColumn([
                'needosupdate',
                'OSUpdateStatus',
                'AvailableOSUpdates',
                'isActivationLockEnabled',
                'useremail',
                'date_last_push',
                'hasvpn',
                'vpn_status',
            ]);
        });
    }
}
