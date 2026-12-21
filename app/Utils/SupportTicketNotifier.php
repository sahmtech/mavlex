<?php

namespace App\Utils;

use App\SupportAgent;
use App\SupportTicket;
use App\System;
use Illuminate\Support\Facades\Mail;

class SupportTicketNotifier
{
    public function collect(
        array $settings,
        string $event,
        array $adminEmails,
        ?string $creatorEmail,
        ?string $ownerEmail,
        ?string $locationEmail
    ): array {
        if ((int) ($settings['support_ticket_email_enabled'] ?? 0) !== 1) {
            return [];
        }

        $adminEvent = [
            'created' => 'support_ticket_superadmin_created',
            'replied' => 'support_ticket_superadmin_replied',
            'status' => 'support_ticket_superadmin_status',
        ][$event] ?? null;
        $customerEvent = [
            'created' => 'support_ticket_customer_created',
            'replied' => 'support_ticket_customer_replied',
            'status' => 'support_ticket_customer_status',
        ][$event] ?? null;

        $emails = [];
        if ($adminEvent && (int) ($settings[$adminEvent] ?? 0) === 1) {
            if ((int) ($settings['support_ticket_notify_superadmins'] ?? 0) === 1) {
                $emails = array_merge($emails, $adminEmails);
            }
            if ((int) ($settings['support_ticket_notify_custom'] ?? 0) === 1) {
                $emails = array_merge($emails, $this->splitEmails($settings['support_ticket_custom_emails'] ?? ''));
            }
        }

        if ($customerEvent && (int) ($settings[$customerEvent] ?? 0) === 1) {
            if ((int) ($settings['support_ticket_notify_creator'] ?? 0) === 1) {
                $emails[] = $creatorEmail;
                $emails[] = $ownerEmail;
            }
            if ((int) ($settings['support_ticket_notify_location'] ?? 0) === 1) {
                $emails[] = $locationEmail;
            }
        }

        $clean = [];
        foreach ($emails as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $clean[$email] = $email;
            }
        }

        return array_values($clean);
    }

    public function splitEmails(?string $value): array
    {
        return preg_split('/\s*,\s*/', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** After the response, so that a slow mail server does not delay the conversation */
    public function send(SupportTicket $ticket, string $event, string $detail): void
    {
        app()->terminating(function () use ($ticket, $event, $detail) {
            $this->sendNow($ticket, $event, $detail);
        });
    }

    public function sendNow(SupportTicket $ticket, string $event, string $detail): void
    {
        try {
            $settings = $this->settings();
            $admins = [];
            if ((int) ($settings['support_ticket_notify_superadmins'] ?? 0) === 1) {
                $admins = SupportAgent::superadmins()->pluck('email')->filter()->all();
            }

            $ticket->loadMissing(['creator', 'business.owner', 'location']);
            $teamEmails = $this->collect($settings, $event, $admins, null, null, null);
            $emails = $this->collect(
                $settings,
                $event,
                $admins,
                $ticket->creator->email ?? null,
                optional(optional($ticket->business)->owner)->email,
                optional($ticket->location)->email
            );

            if ($emails === []) {
                return;
            }

            $subject = __('support_tickets.mail_subject', [
                'number' => $ticket->ticket_no,
                'subject' => $ticket->subject,
            ]);
            // The client cannot open the page of the support team
            $body = fn (string $route) => __('support_tickets.mail_body', [
                'number' => $ticket->ticket_no,
                'subject' => $ticket->subject,
                'event' => __('support_tickets.events.'.$event),
                'detail' => $detail,
                'url' => route($route, $ticket->id),
            ]);

            foreach ($emails as $email) {
                $route = in_array($email, $teamEmails) ? 'superadmin.support-tickets.show' : 'support.show';
                Mail::raw($body($route), function ($message) use ($email, $subject) {
                    $message->to($email)->subject($subject);
                });
            }
        } catch (\Throwable $e) {
            \Log::warning('Support ticket email skipped: '.$e->getMessage());
        }
    }

    public function settings(): array
    {
        $stored = System::getProperties([
            'support_ticket_email_enabled',
            'support_ticket_notify_superadmins',
            'support_ticket_notify_custom',
            'support_ticket_custom_emails',
            'support_ticket_superadmin_created',
            'support_ticket_superadmin_replied',
            'support_ticket_superadmin_status',
            'support_ticket_notify_creator',
            'support_ticket_notify_location',
            'support_ticket_customer_created',
            'support_ticket_customer_replied',
            'support_ticket_customer_status',
        ], true);

        $keys = [
            'support_ticket_email_enabled',
            'support_ticket_notify_superadmins',
            'support_ticket_notify_custom',
            'support_ticket_superadmin_created',
            'support_ticket_superadmin_replied',
            'support_ticket_superadmin_status',
            'support_ticket_notify_creator',
            'support_ticket_notify_location',
            'support_ticket_customer_created',
            'support_ticket_customer_replied',
            'support_ticket_customer_status',
        ];
        $settings = ['support_ticket_custom_emails' => (string) data_get($stored, 'support_ticket_custom_emails', '')];
        foreach ($keys as $key) {
            $settings[$key] = (int) data_get($stored, $key, 0);
        }

        return $settings;
    }
}
