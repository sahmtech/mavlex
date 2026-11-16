<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        DB::statement('ALTER TABLE transactions MODIFY tax_amount DECIMAL(22,4) NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE transactions MODIFY tax2_amount DECIMAL(22,4) NOT NULL DEFAULT 0');
    }

    public function down()
    {
        DB::statement('ALTER TABLE transactions MODIFY tax_amount DECIMAL(22,10) NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE transactions MODIFY tax2_amount DECIMAL(22,10) NOT NULL DEFAULT 0');
    }
};
