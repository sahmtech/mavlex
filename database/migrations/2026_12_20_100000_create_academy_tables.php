<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The academy: sections of video lessons (YouTube or Vimeo) written by the support team for all businesses.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('academy_sections', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 150);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('academy_videos', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('section_id');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('provider', 20);
            $table->string('video_id', 50);
            // The private hash of an unlisted Vimeo video
            $table->string('video_hash', 50)->nullable();
            $table->string('url', 500);
            $table->string('thumbnail_url', 500)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign('section_id')->references('id')->on('academy_sections')->onDelete('cascade');
            $table->index(['section_id', 'is_active', 'sort_order']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('academy_videos');
        Schema::dropIfExists('academy_sections');
    }
};
