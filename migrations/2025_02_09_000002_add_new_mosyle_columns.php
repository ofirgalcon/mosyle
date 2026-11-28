<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class AddNewMosyleColumns extends Migration
{
    private $tableName = 'mosyle';

    public function up()
    {
        $capsule = new Capsule();
        // Add the new columns
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->boolean('device_is_invalid')->nullable();
            $table->string('school_name', 100)->nullable();
            $table->boolean('location_enabled')->nullable();
            $table->boolean('user_approval_dismissed')->nullable();
        });

        // Create indexes (optional, but can help if you filter by these columns)
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->index('device_is_invalid');
            $table->index('school_name');
            $table->index('location_enabled');
            $table->index('user_approval_dismissed');
        });
    }

    public function down()
    {
        $capsule = new Capsule();
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            // Drop indexes (if you need to use dropIndex, ensure the correct index names or pass an array of column names)
            $table->dropIndex(['device_is_invalid']);
            $table->dropIndex(['school_name']);
            $table->dropIndex(['location_enabled']);
            $table->dropIndex(['user_approval_dismissed']);

            $table->dropColumn([
                'device_is_invalid',
                'school_name',
                'location_enabled',
                'user_approval_dismissed'
            ]);
        });
    }
} 