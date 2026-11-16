<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        $this->dropColumns('transactions', ['tax_1_id', 'tax_1', 'tax_2_id', 'tax_2', 'tax_total']);
        $this->dropColumns('transaction_sell_lines', ['tax_1_id', 'tax_1', 'tax_2_id', 'tax_2']);
    }

    public function down()
    {
        // The cashier amounts stay in tax_id, tax_amount, tax2_id and tax2_amount.
    }

    private function dropColumns($table, array $columns)
    {
        $existing = array_values(array_filter($columns, function ($column) use ($table) {
            return Schema::hasColumn($table, $column);
        }));

        if (empty($existing)) {
            return;
        }

        $foreignKeys = DB::select(
            'SELECT CONSTRAINT_NAME, COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND REFERENCED_TABLE_NAME IS NOT NULL
               AND COLUMN_NAME IN ('.implode(',', array_fill(0, count($existing), '?')).')',
            array_merge([$table], $existing)
        );

        $parts = [];
        foreach ($foreignKeys as $foreignKey) {
            $parts[] = 'DROP FOREIGN KEY `'.$foreignKey->CONSTRAINT_NAME.'`';
        }
        foreach ($existing as $column) {
            $parts[] = 'DROP COLUMN `'.$column.'`';
        }

        DB::statement('ALTER TABLE `'.$table.'` '.implode(', ', $parts));
    }
};
