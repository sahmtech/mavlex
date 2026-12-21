<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            // Sent by the app, so a repeated request does not open a second ticket
            $table->uuid('uuid')->nullable()->unique()->after('id');
            $table->string('source', 20)->default('web')->after('created_by');
            $table->text('context')->nullable()->after('source');
            $table->boolean('awaiting_support')->default(1)->index()->after('status');
            $table->timestamp('resolved_at')->nullable()->index()->after('last_reply_at');
        });

        Schema::table('support_ticket_messages', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id');
            $table->boolean('is_staff')->default(0)->after('is_note');
        });

        Schema::create('support_ticket_reads', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('ticket_id');
            $table->unsignedInteger('user_id')->index();
            $table->unsignedInteger('last_message_id');
            $table->unique(['ticket_id', 'user_id']);
        });

        // Chosen by the superadmin only. Not a role permission: the admin of every business has all of those.
        Schema::create('support_agents', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id')->unique();
            $table->timestamps();
        });

        // Messages written by somebody from outside the business are replies of the support team
        DB::statement('UPDATE support_ticket_messages m
            JOIN support_tickets t ON t.id = m.ticket_id
            JOIN users u ON u.id = m.user_id
            SET m.is_staff = 1 WHERE u.business_id <> t.business_id');
        DB::statement("UPDATE support_tickets t SET t.awaiting_support = 0
            WHERE t.status IN ('resolved', 'closed') OR (SELECT m.is_staff FROM support_ticket_messages m
                WHERE m.ticket_id = t.id AND m.is_note = 0 ORDER BY m.id DESC LIMIT 1) = 1");
        // Tickets solved before this change get the full period before they are closed
        DB::table('support_tickets')->where('status', 'resolved')->update(['resolved_at' => now()]);
    }

    public function down()
    {
        Schema::dropIfExists('support_agents');
        Schema::dropIfExists('support_ticket_reads');
        Schema::table('support_ticket_messages', function (Blueprint $table) {
            $table->dropColumn(['uuid', 'is_staff']);
        });
        Schema::table('support_tickets', function (Blueprint $table) {
            $table->dropColumn(['uuid', 'source', 'context', 'awaiting_support', 'resolved_at']);
        });
    }
};
