<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MosyleAddTuxudoFields extends Migration
{
    private $tableName = 'mosyle';

    public function up()
    {
        $capsule = new Capsule();

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            // Client-script app versions (not cleared when not in Mosyle)
            $table->string('security_app_ver')->nullable();
            $table->string('av_app_ver')->nullable();
            $table->string('mdm_agent_app_ver')->nullable();

            // list-devices API fields
            $table->string('agent_status')->nullable();
            $table->string('lostmode_status')->nullable();
            $table->boolean('is_muted')->nullable();
            $table->boolean('is_deleted')->nullable();
            $table->string('device_name')->nullable();
            $table->integer('date_lastlogin')->nullable();
            $table->integer('date_profiles_info')->nullable();
        });

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->index('agent_status');
            $table->index('lostmode_status');
            $table->index('is_muted');
            $table->index('is_deleted');
        });
    }

    public function down()
    {
        $capsule = new Capsule();
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->dropIndex(['agent_status']);
            $table->dropIndex(['lostmode_status']);
            $table->dropIndex(['is_muted']);
            $table->dropIndex(['is_deleted']);

            $table->dropColumn([
                'security_app_ver',
                'av_app_ver',
                'mdm_agent_app_ver',
                'agent_status',
                'lostmode_status',
                'is_muted',
                'is_deleted',
                'device_name',
                'date_lastlogin',
                'date_profiles_info',
            ]);
        });
    }
}
