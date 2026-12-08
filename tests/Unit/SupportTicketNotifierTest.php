<?php

namespace Tests\Unit;

use App\SupportTicket;
use App\Utils\SupportTicketNotifier;
use PHPUnit\Framework\TestCase;

class SupportTicketNotifierTest extends TestCase
{
    public function test_ticket_numbers_start_at_st_9001(): void
    {
        $this->assertSame('ST-9001', SupportTicket::numberFor(1));
        $this->assertSame('ST-9002', SupportTicket::numberFor(2));
    }

    public function test_emails_follow_the_event_and_recipient_toggles(): void
    {
        $notifier = new SupportTicketNotifier();
        $settings = [
            'support_ticket_email_enabled' => 1,
            'support_ticket_notify_superadmins' => 1,
            'support_ticket_notify_custom' => 1,
            'support_ticket_custom_emails' => 'email1@example.com, email2@example.com',
            'support_ticket_superadmin_created' => 1,
            'support_ticket_superadmin_replied' => 0,
            'support_ticket_notify_creator' => 1,
            'support_ticket_notify_location' => 1,
            'support_ticket_customer_created' => 0,
            'support_ticket_customer_replied' => 1,
        ];

        $created = $notifier->collect($settings, 'created', ['admin@example.com'], 'owner@shop.com', 'owner@shop.com', 'branch@shop.com');
        $this->assertEqualsCanonicalizing(
            ['admin@example.com', 'email1@example.com', 'email2@example.com'],
            $created
        );

        $replied = $notifier->collect($settings, 'replied', ['admin@example.com'], 'staff@shop.com', 'owner@shop.com', 'branch@shop.com');
        $this->assertEqualsCanonicalizing(
            ['staff@shop.com', 'owner@shop.com', 'branch@shop.com'],
            $replied
        );
    }

    public function test_master_switch_blocks_every_email(): void
    {
        $notifier = new SupportTicketNotifier();

        $this->assertSame([], $notifier->collect([
            'support_ticket_email_enabled' => 0,
            'support_ticket_notify_superadmins' => 1,
            'support_ticket_superadmin_created' => 1,
        ], 'created', ['admin@example.com'], null, null, null));
    }
}
