<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4: reversing entries, audit log, voucher documents, fixed asset disposal
 * and bank reconciliation completion data.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('accounting_acc_trans_mappings', function (Blueprint $table) {
            if (! Schema::hasColumn('accounting_acc_trans_mappings', 'reversal_of_id')) {
                $table->unsignedBigInteger('reversal_of_id')->nullable()->after('transaction_payment_id');
                $table->index('reversal_of_id', 'aatm_reversal_of_idx');
            }
            if (! Schema::hasColumn('accounting_acc_trans_mappings', 'reversed_by_id')) {
                $table->unsignedBigInteger('reversed_by_id')->nullable()->after('reversal_of_id');
                $table->timestamp('reversed_at')->nullable()->after('reversed_by_id');
            }
        });

        if (! Schema::hasTable('accounting_audit_logs')) {
            Schema::create('accounting_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id');
                $table->unsignedInteger('user_id')->nullable();
                $table->string('action', 40);
                $table->string('entity', 40);
                $table->unsignedBigInteger('entity_id')->nullable();
                $table->string('ref_no', 191)->nullable();
                $table->text('description')->nullable();
                $table->longText('old_values')->nullable();
                $table->longText('new_values')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['business_id', 'created_at'], 'aal_business_date_idx');
                $table->index(['entity', 'entity_id'], 'aal_entity_idx');
            });
        }

        if (! Schema::hasTable('accounting_vouchers')) {
            Schema::create('accounting_vouchers', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id');
                $table->string('voucher_type', 16)->comment('receipt | payment');
                $table->string('voucher_no', 191);
                $table->dateTime('voucher_date');
                $table->unsignedInteger('contact_id')->nullable();
                $table->unsignedInteger('transaction_id')->nullable();
                $table->unsignedInteger('transaction_payment_id')->nullable();
                $table->unsignedBigInteger('acc_trans_mapping_id')->nullable();
                $table->unsignedBigInteger('account_id')->nullable()->comment('counter account of an account voucher');
                $table->unsignedBigInteger('cash_account_id')->nullable()->comment('cash / bank account of an account voucher');
                $table->decimal('amount', 22, 4);
                $table->string('method', 191)->nullable();
                $table->text('note')->nullable();
                $table->string('status', 16)->default('posted')->comment('posted | cancelled');
                $table->dateTime('cancelled_at')->nullable();
                $table->unsignedInteger('cancelled_by')->nullable();
                $table->text('cancel_reason')->nullable();
                $table->unsignedBigInteger('reversal_mapping_id')->nullable();
                $table->unsignedInteger('created_by');
                $table->timestamps();
                $table->unique(['business_id', 'voucher_type', 'voucher_no'], 'av_number_unique');
                $table->index('transaction_payment_id', 'av_payment_idx');
                $table->index('acc_trans_mapping_id', 'av_mapping_idx');
            });
        }

        Schema::table('accounting_fixed_assets', function (Blueprint $table) {
            if (! Schema::hasColumn('accounting_fixed_assets', 'acquisition_mapping_id')) {
                $table->unsignedBigInteger('acquisition_mapping_id')->nullable()->after('depreciation_expense_account_id');
                $table->date('disposal_date')->nullable()->after('status');
                $table->decimal('disposal_proceeds', 22, 4)->nullable()->after('disposal_date');
                $table->unsignedBigInteger('disposal_mapping_id')->nullable()->after('disposal_proceeds');
                $table->text('notes')->nullable()->after('disposal_mapping_id');
            }
        });

        Schema::table('accounting_bank_reconciliations', function (Blueprint $table) {
            if (! Schema::hasColumn('accounting_bank_reconciliations', 'completed_at')) {
                $table->dateTime('completed_at')->nullable()->after('status');
                $table->unsignedInteger('completed_by')->nullable()->after('completed_at');
            }
        });

        // Existing account payment vouchers (PV...) become voucher documents with the same number.
        $vouchers = DB::table('accounting_acc_trans_mappings as m')
            ->where('m.type', 'payment_voucher')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('accounting_vouchers as v')->whereColumn('v.acc_trans_mapping_id', 'm.id');
            })
            ->get();
        foreach ($vouchers as $m) {
            $lines = DB::table('accounting_accounts_transactions')->where('acc_trans_mapping_id', $m->id)->get();
            $debit = $lines->firstWhere('type', 'debit');
            $credit = $lines->firstWhere('type', 'credit');
            DB::table('accounting_vouchers')->insert([
                'business_id' => $m->business_id,
                'voucher_type' => 'payment',
                'voucher_no' => $m->ref_no,
                'voucher_date' => $m->operation_date,
                'acc_trans_mapping_id' => $m->id,
                'account_id' => $debit->accounting_account_id ?? null,
                'cash_account_id' => $credit->accounting_account_id ?? null,
                'amount' => (float) $lines->where('type', 'debit')->sum('amount'),
                'note' => $m->note,
                'status' => 'posted',
                'created_by' => $m->created_by ?: 0,
                'created_at' => $m->created_at,
                'updated_at' => $m->updated_at,
            ]);
        }
    }

    public function down()
    {
        Schema::dropIfExists('accounting_vouchers');
        Schema::dropIfExists('accounting_audit_logs');
        Schema::table('accounting_acc_trans_mappings', function (Blueprint $table) {
            $table->dropIndex('aatm_reversal_of_idx');
            $table->dropColumn(['reversal_of_id', 'reversed_by_id', 'reversed_at']);
        });
        Schema::table('accounting_fixed_assets', function (Blueprint $table) {
            $table->dropColumn(['acquisition_mapping_id', 'disposal_date', 'disposal_proceeds', 'disposal_mapping_id', 'notes']);
        });
        Schema::table('accounting_bank_reconciliations', function (Blueprint $table) {
            $table->dropColumn(['completed_at', 'completed_by']);
        });
    }
};
