<?php

namespace App\Http\Controllers\Api;

use App\Support\MailServer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** Settings → Emails → Mail server (admin). */
class MailServerController extends ApiController
{
    public function show()
    {
        return ['server' => MailServer::get(), 'presets' => MailServer::PRESETS, 'env' => [
            'host' => env('MAIL_HOST'), 'from' => env('MAIL_FROM_ADDRESS'),
        ]];
    }

    private function rules(): array
    {
        return [
            'enabled' => 'required|boolean',
            'preset' => 'required|in:'.implode(',', array_keys(MailServer::PRESETS)),
            'host' => 'required_if:enabled,true|nullable|string|max:150|regex:/^[A-Za-z0-9.-]+$/',
            'port' => 'required|integer|in:25,465,587,2525',
            'encryption' => 'required|in:ssl,tls',
            'username' => 'required_if:enabled,true|nullable|email|max:150',
            'password' => 'nullable|string|max:200',
            'from_address' => 'nullable|email|max:150',
            'from_name' => 'nullable|string|max:120',
            'reply_to' => 'nullable|email|max:150',
            'bcc_self' => 'required|boolean',
        ];
    }

    public function update(Request $request)
    {
        $data = $request->validate($this->rules());
        abort_if($data['enabled'] && ! $request->filled('password') && ! MailServer::get()['has_password'], 422, 'Enter the email password.');
        MailServer::save($data, $data['password'] ?? null);

        return $this->show() + ['message' => 'Mail server saved. Send a test email to check it.'];
    }

    /** Send a test email with the settings in the form (saved or not). */
    public function test(Request $request)
    {
        $data = $request->validate(['to' => 'required|email', 'host' => 'required|string|max:150|regex:/^[A-Za-z0-9.-]+$/', 'username' => 'required|email|max:150'] + $this->rules());
        $password = $request->filled('password') ? $data['password'] : MailServer::password();
        abort_unless($password, 422, 'Enter the email password.');
        MailServer::apply(['enabled' => true] + $data, $password);
        $from = $data['from_address'] ?: $data['username'];
        try {
            Mail::raw("This is a test email from The Corporate Canvas.\n\nServer: {$data['host']}:{$data['port']} ({$data['encryption']})\nFrom: {$from}\n\nIf you can read this, invoices and reminders will be sent from this address.", function ($m) use ($data, $from) {
                $m->to($data['to'])->subject('Test email — The Corporate Canvas');
                if ($data['reply_to']) {
                    $m->replyTo($data['reply_to']);
                }
                $m->from($from, $data['from_name'] ?: null);
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['sent' => false, 'message' => MailServer::explain($e)], 422);
        } finally {
            MailServer::apply(); // back to the saved settings
        }

        return ['sent' => true, 'message' => "Test email sent to {$data['to']}. Check that inbox (and spam)."];
    }
}
