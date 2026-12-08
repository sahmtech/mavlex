<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * Stocktake (فروقات الجرد): a count document per branch, its lines, and its permissions.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('business_id')->index();
            $table->unsignedInteger('location_id')->index();
            $table->string('ref_no', 191);
            $table->dateTime('count_date');
            // counting | approved | cancelled
            $table->string('status', 20)->default('counting')->index();
            // all | category | brand | manual
            $table->string('scope_type', 20)->default('all');
            $table->unsignedInteger('scope_id')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('shortage_value', 22, 4)->default(0);
            $table->decimal('surplus_value', 22, 4)->default(0);
            $table->unsignedInteger('shortage_transaction_id')->nullable();
            $table->unsignedInteger('surplus_transaction_id')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->unsignedInteger('approved_by')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->unsignedInteger('cancelled_by')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'ref_no']);
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('stock_count_id')->index();
            $table->unsignedInteger('product_id')->index();
            $table->unsignedInteger('variation_id')->index();
            // Quantity of the system when the count started (shown to the counter)
            $table->decimal('system_qty', 22, 4)->default(0);
            // Quantity of the system when the counted quantity was entered: the variance is measured from it,
            // so sales / purchases made after the item was counted do not distort the variance
            $table->decimal('book_qty', 22, 4)->nullable();
            $table->decimal('counted_qty', 22, 4)->nullable();
            $table->dateTime('counted_at')->nullable();
            $table->unsignedInteger('counted_by')->nullable();
            $table->decimal('difference', 22, 4)->default(0);
            $table->decimal('unit_cost', 22, 4)->default(0);
            $table->decimal('difference_value', 22, 4)->default(0);
            $table->string('reason', 30)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['stock_count_id', 'variation_id']);
        });

        foreach (['stock_count.view', 'stock_count.create', 'stock_count.approve', 'stock_count.cancel'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
    }

    public function down()
    {
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
    }
};
