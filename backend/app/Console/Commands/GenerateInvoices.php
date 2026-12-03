<?php

namespace App\Console\Commands;

use App\Services\InvoiceService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateInvoices extends Command
{
    protected $signature = 'invoices:generate {--date= : Run as if today were this date (YYYY-MM-DD)}';

    protected $description = 'Create this month\'s rent invoices for leases whose invoice day has arrived';

    public function handle(InvoiceService $service): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date')) : now();
        $result = $service->generateDue($date);

        $this->info('Created: ' . count($result['created']) . ', already invoiced: ' . $result['skipped'] . ', failed: ' . count($result['failed']));
        foreach ($result['created'] as $no) {
            $this->line("  + {$no}");
        }
        foreach ($result['failed'] as $f) {
            $this->error("  ! {$f['tenant']}: {$f['error']}");
        }

        return count($result['failed']) ? self::FAILURE : self::SUCCESS;
    }
}
