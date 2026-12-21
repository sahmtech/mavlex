<?php

namespace App\Console\Commands;

use App\Services\SupportTicketService;
use Illuminate\Console\Command;

class CloseResolvedSupportTickets extends Command
{
    protected $signature = 'support:close-resolved';

    protected $description = 'Close the support tickets that stayed solved for 3 days without an answer from the client';

    public function handle(SupportTicketService $service)
    {
        $this->info('Closed: '.$service->closeResolved());

        return 0;
    }
}
