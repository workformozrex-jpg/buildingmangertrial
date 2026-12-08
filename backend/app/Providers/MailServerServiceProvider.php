<?php

namespace App\Providers;

use App\Support\MailServer;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Uses the mail server saved in Settings → Emails, and adds Reply-To / a copy to yourself on every email. */
class MailServerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('settings')) {
                return;
            }
            MailServer::apply();
        } catch (\Throwable) {
            return; // database not ready (install, migrate): .env mail settings are used
        }

        Event::listen(MessageSending::class, function (MessageSending $event) {
            $s = MailServer::get();
            if (! $s['enabled']) {
                return;
            }
            $msg = $event->message;
            if ($s['reply_to'] && ! $msg->getReplyTo()) {
                $msg->replyTo($s['reply_to']);
            }
            // Mail sent by the app does not appear in webmail's Sent folder, so keep a copy in the inbox.
            $self = $s['from_address'] ?: $s['username'];
            if ($s['bcc_self'] && $self) {
                $msg->addBcc($self);
            }
        });
    }
}
