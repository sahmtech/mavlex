<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('superadmin_communicator_logs', function (Blueprint $table) {
            $table->string('channel', 20)->default('database')->after('message');
        });

        Schema::create('superadmin_communicator_recipients', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('log_id')->index();
            $table->unsignedInteger('user_id')->index();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamps();
            $table->unique(['log_id', 'user_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('superadmin_communicator_recipients');
        Schema::table('superadmin_communicator_logs', function (Blueprint $table) {
            $table->dropColumn('channel');
        });
    }
};
