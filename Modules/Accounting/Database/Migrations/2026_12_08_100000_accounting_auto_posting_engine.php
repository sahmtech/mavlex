<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Auto posting engine (phase 2):
 * - rules can apply to all branches (location_id null) and use the new rule kinds
 *   ("invoice" rules per operation type, "payment" rules per payment method)
 * - rule lines can use the contact's own ledger account and the new amount types
 * - posted documents are linked to the source transaction / payment
 * - posting failures are logged so they can be reviewed and reposted
 */
return new class extends Migration
{
    public function up()
    {
        DB::statement('ALTER TABLE accounting_mapping_setting_auto_migrations MODIFY `type` VARCHAR(50) NOT NULL');
        DB::statement('ALTER TABLE accounting_mapping_setting_auto_migrations MODIFY `payment_status` VARCHAR(30) NULL');
        DB::statement('ALTER TABLE accounting_mapping_setting_auto_migrations MODIFY `method` VARCHAR(50) NULL');
        DB::statement('ALTER TABLE accounting_mapping_setting_auto_migrations MODIFY `location_id` INT UNSIGNED NULL');

        DB::statement('ALTER TABLE accounting_acc_trans_mapping_setting_auto_migrations MODIFY `amount` VARCHAR(50) NOT NULL');
        DB::statement('ALTER TABLE accounting_acc_trans_mapping_setting_auto_migrations MODIFY `accounting_account_id` BIGINT NULL');
        DB::statement('ALTER TABLE accounting_acc_trans_mapping_setting_auto_migrations MODIFY `ref_no` VARCHAR(100) NULL');

        Schema::table('accounting_acc_trans_mapping_setting_auto_migrations', function (Blueprint $table) {
            if (! Schema::hasColumn('accounting_acc_trans_mapping_setting_auto_migrations', 'account_role')) {
                // null = the fixed account of the line, "contact" = the customer / supplier ledger
                // of the operation (the line account is the fallback when there is no contact)
                $table->string('account_role', 20)->nullable()->after('accounting_account_id');
            }
        });

        Schema::table('accounting_acc_trans_mappings', function (Blueprint $table) {
            if (! Schema::hasColumn('accounting_acc_trans_mappings', 'transaction_id')) {
                $table->unsignedInteger('transaction_id')->nullable()->index();
            }
            if (! Schema::hasColumn('accounting_acc_trans_mappings', 'transaction_payment_id')) {
                $table->unsignedInteger('transaction_payment_id')->nullable()->index();
            }
        });

        if (! Schema::hasTable('accounting_auto_posting_logs')) {
            Schema::create('accounting_auto_posting_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id')->index();
                $table->unsignedInteger('transaction_id')->nullable()->index();
                $table->unsignedInteger('transaction_payment_id')->nullable()->index();
                $table->string('source_type', 50)->nullable();
                $table->string('reference', 191)->nullable();
                $table->text('message');
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('accounting_auto_posting_logs');

        Schema::table('accounting_acc_trans_mappings', function (Blueprint $table) {
            if (Schema::hasColumn('accounting_acc_trans_mappings', 'transaction_payment_id')) {
                $table->dropColumn('transaction_payment_id');
            }
            if (Schema::hasColumn('accounting_acc_trans_mappings', 'transaction_id')) {
                $table->dropColumn('transaction_id');
            }
        });

        Schema::table('accounting_acc_trans_mapping_setting_auto_migrations', function (Blueprint $table) {
            if (Schema::hasColumn('accounting_acc_trans_mapping_setting_auto_migrations', 'account_role')) {
                $table->dropColumn('account_role');
            }
        });
    }
};
