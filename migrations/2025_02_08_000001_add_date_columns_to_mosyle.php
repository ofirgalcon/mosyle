<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class AddDateColumnsToMosyle extends Migration
{
    private $tableName = 'mosyle';

    public function up()
    {
        $capsule = new Capsule();
        
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->integer('DeviceInfoAttemptDate')->nullable();
            $table->integer('DeviceInfoSuccessDate')->nullable();
            $table->integer('LastDeviceTokenDate')->nullable();
            $table->integer('LastRemoteNotificationDate')->nullable();
            $table->integer('MacCommandsAttemptDate')->nullable();
            $table->integer('MacCommandsReplyAckAttemptDate')->nullable();
            $table->integer('MacCommandsReplyAckSuccessDate')->nullable();
            $table->integer('MacCommandsReplyResultsAttemptDate')->nullable();
            $table->integer('MacCommandsReplyResultsSuccessDate')->nullable();
            $table->integer('MacCommandsSuccessDate')->nullable();
        });

        // Create indexes for commonly queried date fields
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->index('DeviceInfoSuccessDate');
            $table->index('LastDeviceTokenDate');
            $table->index('MacCommandsSuccessDate');
        });
    }

    public function down()
    {
        $capsule = new Capsule();
        
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->dropColumn([
                'DeviceInfoAttemptDate',
                'DeviceInfoSuccessDate',
                'LastDeviceTokenDate',
                'LastRemoteNotificationDate',
                'MacCommandsAttemptDate',
                'MacCommandsReplyAckAttemptDate',
                'MacCommandsReplyAckSuccessDate',
                'MacCommandsReplyResultsAttemptDate',
                'MacCommandsReplyResultsSuccessDate',
                'MacCommandsSuccessDate'
            ]);
        });
    }
} 