<?php

namespace App\Console\Commands;

use App\Services\LeaseNoticeService;
use Illuminate\Console\Command;

/** Daily: rent increase intimations and lease-ending renewal notices (days before: Settings → Emails → Schedule). */
class SendLeaseNotices extends Command
{
    protected $signature = 'lease:notices';

    protected $description = 'Email rent increase intimations and lease renewal notices that are due';

    public function handle(LeaseNoticeService $service): int
    {
        $this->info('Notices sent: '.$service->sendDue());

        return self::SUCCESS;
    }
}
