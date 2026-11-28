<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MosyleExpand extends Migration
{
    private $tableName = 'mosyle';

    public function up()
    {
        $capsule = new Capsule();
        
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->string('asset_tag')->nullable();
            $table->boolean('EnrolledViaDEP')->nullable();
            $table->boolean('IsActivationLockManageable')->nullable();
            $table->boolean('IsUserEnrollment')->nullable();
            $table->boolean('UserApprovedEnrollment')->nullable();
        });

        // Create indexes
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->index('asset_tag');
            $table->index('EnrolledViaDEP');
            $table->index('IsActivationLockManageable');
            $table->index('IsUserEnrollment');
            $table->index('UserApprovedEnrollment');
        });
    }

    public function down()
    {
        $capsule = new Capsule();
        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->dropColumn('asset_tag');
            $table->dropColumn('EnrolledViaDEP');
            $table->dropColumn('IsActivationLockManageable');
            $table->dropColumn('IsUserEnrollment');
            $table->dropColumn('UserApprovedEnrollment');
        });
    }
}
