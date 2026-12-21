<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The places of a branch where tables stand (hall, terrace, family section...), and the place of each table.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('res_table_areas', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('business_id');
            $table->unsignedInteger('location_id');
            $table->string('name_ar', 100);
            $table->string('name_en', 100)->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['business_id', 'location_id']);
        });

        Schema::table('res_tables', function (Blueprint $table) {
            $table->unsignedInteger('area_id')->nullable()->after('location_id')->index();
        });
    }

    public function down()
    {
        Schema::table('res_tables', function (Blueprint $table) {
            $table->dropIndex(['area_id']);
            $table->dropColumn('area_id');
        });
        Schema::dropIfExists('res_table_areas');
    }
};
