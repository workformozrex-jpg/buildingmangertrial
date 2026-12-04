<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class LoginDetailsMail extends Mailable
{
    use Queueable;

    public function __construct(public User $user, public string $plainPassword)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your login for ' . config('app.name'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.login', with: [
            'url' => rtrim(config('app.frontend_url') ?: env('FRONTEND_URL') ?: config('app.url'), '/') . '/login',
            'roleLabel' => [
                'admin' => 'Admin', 'manager' => 'Building manager', 'accountant' => 'Accountant',
                'ca' => 'Chartered accountant (read-only)', 'tenant' => 'Tenant',
            ][$this->user->role] ?? $this->user->role,
        ]);
    }
}
