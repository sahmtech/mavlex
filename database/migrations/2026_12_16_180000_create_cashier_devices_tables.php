<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cashier devices (points of sale): each one is linked to a single installation
 * of the cashier app by a one-time code, and their number is limited per client.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('cashier_devices', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('business_id')->index();
            $table->unsignedInteger('location_id')->index();
            $table->string('name', 100);
            // Waiting code; null while an installation is linked
            $table->string('pairing_code', 20)->nullable();
            // Kept so the same installation can repeat a link whose reply was lost
            $table->string('used_code', 20)->nullable();
            $table->boolean('is_active')->default(1);
            // Set by the superadmin only; the client cannot undo it
            $table->boolean('is_blocked')->default(0);
            // manual: added in the dashboard | auto: was working before devices existed
            $table->string('source', 10)->default('manual');

            $table->string('installation_id', 64)->nullable()->index();
            $table->string('token_hash', 64)->nullable();
            $table->string('device_name', 191)->nullable();
            $table->string('platform', 50)->nullable();
            $table->string('os_version', 191)->nullable();
            $table->string('app_version', 50)->nullable();
            $table->dateTime('installed_at')->nullable();
            $table->unsignedInteger('linked_by')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();

            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['business_id', 'pairing_code']);
        });

        Schema::create('cashier_device_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('cashier_device_id')->index();
            $table->unsignedInteger('business_id')->index();
            $table->string('action', 30);
            $table->string('details', 500)->nullable();
            $table->unsignedInteger('user_id')->nullable();
            $table->dateTime('created_at')->nullable();
        });

        // null = follow the package, 0 = unlimited
        Schema::table('business', function (Blueprint $table) {
            $table->unsignedInteger('cashier_device_limit')->nullable();
        });

        if (Schema::hasTable('packages')) {
            Schema::table('packages', function (Blueprint $table) {
                $table->integer('cashier_device_count')->default(0)->comment('No. of cashier devices, 0 = infinite option.');
            });
        }
    }

    public function down()
    {
        if (Schema::hasTable('packages')) {
            Schema::table('packages', function (Blueprint $table) {
                $table->dropColumn('cashier_device_count');
            });
        }
        Schema::table('business', function (Blueprint $table) {
            $table->dropColumn('cashier_device_limit');
        });
        Schema::dropIfExists('cashier_device_logs');
        Schema::dropIfExists('cashier_devices');
    }
};
