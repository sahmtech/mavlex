<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('support_departments', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->boolean('is_active')->default(1);
            $table->timestamps();
        });

        Schema::create('support_department_users', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('department_id')->unique();
            $table->unsignedInteger('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->increments('id');
            $table->string('ticket_no', 20)->unique();
            $table->unsignedInteger('business_id')->index();
            $table->unsignedInteger('location_id')->nullable()->index();
            $table->unsignedInteger('department_id')->nullable()->index();
            $table->unsignedInteger('assigned_to')->nullable()->index();
            $table->unsignedInteger('created_by')->index();
            $table->string('subject');
            $table->string('priority', 20)->default('medium');
            $table->string('status', 20)->default('open')->index();
            $table->timestamp('last_reply_at')->nullable();
            $table->timestamps();
        });

        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('ticket_id')->index();
            $table->unsignedInteger('user_id')->nullable();
            $table->text('body');
            $table->boolean('is_note')->default(0);
            $table->timestamps();
        });

        Schema::create('support_ticket_attachments', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('message_id')->index();
            $table->string('original_name');
            $table->string('path');
            $table->timestamps();
        });

        $now = now();
        foreach (['Billing', 'Bug Report', 'Feature Request', 'Subscription issue', 'Technical Support'] as $name) {
            DB::table('support_departments')->insert([
                'name' => $name,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down()
    {
        Schema::dropIfExists('support_ticket_attachments');
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('support_department_users');
        Schema::dropIfExists('support_departments');
    }
};
