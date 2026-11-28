<?php
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class Mosyle extends Migration
{
    public function up()
    {
        $capsule = new Capsule();
        $capsule::schema()->create('mosyle', function (Blueprint $table) {
            $table->increments('id');
            $table->string('serial_number');
            $table->integer('last_beat')->nullable();
            $table->string('mosyle_user')->nullable();
            $table->boolean('in_mosyle')->nullable();
            $table->string('mosyle_user_type')->nullable();
            $table->string('mosyle_enrollment_type')->nullable();
            $table->boolean('is_supervised')->nullable();
            $table->integer('registered_date')->nullable();
            $table->integer('date_info')->nullable();
            $table->string('open_direct_device_link')->nullable();
            $table->string('activation_bypass')->nullable();
            $table->string('AutoSetupAdminAccounts')->nullable();

            $table->unique('serial_number');
            $table->index('last_beat');
            $table->index('mosyle_user');
            $table->index('mosyle_user_type');
            $table->index('in_mosyle');
            $table->index('mosyle_enrollment_type');
            $table->index('is_supervised');
            $table->index('registered_date');
            $table->index('date_info');
            $table->index('open_direct_device_link');
            $table->index('activation_bypass');
            $table->index('AutoSetupAdminAccounts');
            
        });
    }
    
    public function down()
    {
        $capsule = new Capsule();
        $capsule::schema()->dropIfExists('mosyle');
    }
}
