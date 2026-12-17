<?php

namespace App\Mail;

use App\Models\User;
use App\Support\Templates;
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

    public function vars(): array
    {
        $this->user->loadMissing('tenant');

        $b = $this->user->tenant?->building_id;

        return Templates::commonVars($b ? \App\Support\Company::forBuilding($b) : null) + [
            'name' => $this->user->name,
            'access' => [
                'admin' => 'Admin', 'manager' => 'Building manager', 'accountant' => 'Accountant',
                'ca' => 'Chartered accountant (read-only)', 'tenant' => 'Tenant',
            ][$this->user->role] ?? $this->user->role,
            'login_url' => rtrim(config('app.frontend_url') ?: env('FRONTEND_URL') ?: config('app.url'), '/').'/login',
            'email' => $this->user->email,
            'password' => $this->plainPassword,
            'for_tenant' => $this->user->tenant ? ' for '.$this->user->tenant->name : '',
            'tenant_name' => $this->user->tenant?->name ?? '',
            'contact_person' => $this->user->name,
        ];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: Templates::render(Templates::get('email_login')['subject'], $this->vars()));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.template', with: [
            'html' => Templates::toHtml(Templates::render(Templates::get('email_login')['body'], $this->vars())),
        ]);
    }
}
