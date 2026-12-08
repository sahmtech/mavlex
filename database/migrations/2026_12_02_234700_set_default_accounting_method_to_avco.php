<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        DB::statement("ALTER TABLE business MODIFY accounting_method ENUM('fifo', 'lifo', 'avco') NOT NULL DEFAULT 'avco'");
    }

    public function down()
    {
        DB::statement("ALTER TABLE business MODIFY accounting_method ENUM('fifo', 'lifo', 'avco') NOT NULL DEFAULT 'fifo'");
    }
};
