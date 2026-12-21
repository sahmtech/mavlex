<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restaurant table orders shared by the waiter, cashier and kitchen apps (they were kept in Firestore).
 * An order has no effect on stock or accounting: the cashier uploads the invoice as before.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('table_orders', function (Blueprint $table) {
            $table->increments('id');
            // Made by the app, so that a request sent twice does not create two orders
            $table->uuid('uuid');
            $table->unsignedInteger('business_id');
            $table->unsignedInteger('location_id');
            $table->unsignedInteger('res_table_id')->index();
            // = res_table_id while the order is open, null afterwards: one open order per table
            $table->unsignedInteger('open_table_key')->nullable()->unique();
            $table->unsignedInteger('order_no');
            // open | paid | cancelled
            $table->string('status', 20)->default('open');
            // waiter | cashier
            $table->string('source', 20)->default('waiter');
            $table->unsignedInteger('contact_id')->nullable();
            $table->unsignedInteger('waiter_id')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('products_count', 22, 4)->default(0);
            $table->decimal('addons_count', 22, 4)->default(0);
            $table->decimal('products_total', 22, 4)->default(0);
            $table->decimal('addons_total', 22, 4)->default(0);
            $table->decimal('total', 22, 4)->default(0);
            // Increases with every change
            $table->unsignedInteger('version')->default(1);
            // Set while a cashier is taking the payment
            $table->unsignedInteger('checkout_by')->nullable();
            $table->dateTime('checkout_at')->nullable();
            $table->string('invoice_no', 191)->nullable()->index();
            $table->unsignedInteger('created_by');
            $table->unsignedInteger('closed_by')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'uuid']);
            $table->index(['business_id', 'location_id', 'status']);
        });

        Schema::create('table_order_lines', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('table_order_id');
            $table->uuid('uuid');
            // The product line that an add-on belongs to
            $table->unsignedInteger('parent_line_id')->nullable()->index();
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('variation_id');
            $table->string('name', 191);
            $table->string('variation_name', 191)->nullable();
            $table->decimal('quantity', 22, 4);
            $table->decimal('unit_price', 22, 4)->default(0);
            $table->decimal('unit_price_inc_tax', 22, 4)->default(0);
            $table->decimal('tax_1', 22, 4)->nullable();
            $table->decimal('tax_2', 22, 4)->nullable();
            $table->decimal('tax_total', 22, 4)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('kitchen_status', 20)->default('new');
            $table->unsignedInteger('created_by');
            $table->dateTime('cancelled_at')->nullable();
            $table->unsignedInteger('cancelled_by')->nullable();
            $table->dateTime('billed_at')->nullable();
            $table->string('invoice_no', 191)->nullable();
            $table->timestamps();

            $table->unique(['table_order_id', 'uuid']);
        });

        Schema::create('table_order_counters', function (Blueprint $table) {
            $table->unsignedInteger('location_id')->primary();
            $table->unsignedInteger('last_no')->default(0);
        });

        Schema::create('table_order_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('table_order_id')->index();
            $table->string('action', 30);
            $table->unsignedInteger('user_id')->nullable();
            $table->text('details')->nullable();
            $table->dateTime('created_at')->nullable();
        });
    }

    public function down()
    {
        Schema::dropIfExists('table_order_logs');
        Schema::dropIfExists('table_order_counters');
        Schema::dropIfExists('table_order_lines');
        Schema::dropIfExists('table_orders');
    }
};
