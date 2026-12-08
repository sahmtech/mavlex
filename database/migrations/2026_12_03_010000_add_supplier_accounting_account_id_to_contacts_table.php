<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            if (! Schema::hasColumn('contacts', 'supplier_accounting_account_id')) {
                $table->unsignedBigInteger('supplier_accounting_account_id')->nullable()->after('accounting_account_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            if (Schema::hasColumn('contacts', 'supplier_accounting_account_id')) {
                $table->dropColumn('supplier_accounting_account_id');
            }
        });
    }
};
