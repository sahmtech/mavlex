<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Errors sent by the cashier app, and the key that encrypts the backups it
 * keeps on the device.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('cashier_error_reports', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('business_id')->index();
            $table->unsignedInteger('location_id')->nullable();
            $table->unsignedInteger('cashier_device_id')->nullable();
            $table->unsignedInteger('user_id')->nullable();
            $table->string('installation_id', 64);
            // crash | upload | print | backup
            $table->string('type', 20)->index();
            // The same error of the same installation is one row with a counter
            $table->string('fingerprint', 64);
            $table->string('message', 1000);
            $table->text('stack')->nullable();
            $table->string('device_name', 191)->nullable();
            $table->string('platform', 50)->nullable();
            $table->string('os_version', 191)->nullable();
            $table->string('app_version', 50)->nullable();
            $table->unsignedInteger('occurrences')->default(1);
            // All dates are UTC: clients and superadmin run in different timezones
            $table->dateTime('first_at');
            $table->dateTime('last_at')->index();
            $table->dateTime('received_at');
            $table->dateTime('resolved_at')->nullable();
            $table->unsignedInteger('resolved_by')->nullable();

            $table->unique(['business_id', 'installation_id', 'fingerprint'], 'cashier_error_unique');
        });

        Schema::create('cashier_backup_keys', function (Blueprint $table) {
            $table->unsignedInteger('business_id')->primary();
            $table->string('secret', 64);
            $table->dateTime('created_at')->nullable();
        });
    }

    public function down()
    {
        Schema::dropIfExists('cashier_backup_keys');
        Schema::dropIfExists('cashier_error_reports');
    }
};
