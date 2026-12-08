<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;

/**
 * The outgoing mail server, set in Settings → Emails → Mail server (overrides MAIL_* in .env).
 * The password is stored encrypted with APP_KEY and never sent back to the browser.
 */
class MailServer
{
    public const PRESETS = [
        'titan' => ['label' => 'Titan / GoDaddy Professional Email (titan.email)', 'host' => 'smtp.titan.email', 'port' => 465, 'encryption' => 'ssl'],
        'titan_eu' => ['label' => 'Titan — EU-hosted accounts', 'host' => 'smtp0101.titan.email', 'port' => 465, 'encryption' => 'ssl'],
        'godaddy' => ['label' => 'GoDaddy Workspace Email (secureserver.net)', 'host' => 'smtpout.secureserver.net', 'port' => 465, 'encryption' => 'ssl'],
        'microsoft' => ['label' => 'Microsoft 365 / GoDaddy Microsoft 365', 'host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls'],
        'google' => ['label' => 'Gmail / Google Workspace (app password)', 'host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls'],
        'custom' => ['label' => 'Other', 'host' => '', 'port' => 587, 'encryption' => 'tls'],
    ];

    public const DEFAULTS = [
        'enabled' => false, 'preset' => 'titan', 'host' => 'smtp.titan.email', 'port' => 465, 'encryption' => 'ssl',
        'username' => '', 'from_address' => '', 'from_name' => '', 'reply_to' => '', 'bcc_self' => true,
    ];

    /** Saved settings without the password (has_password tells whether one is saved). */
    public static function get(): array
    {
        $s = Setting::getValue('mail_server', []) ?? [];
        $out = array_merge(self::DEFAULTS, array_intersect_key($s, self::DEFAULTS));
        $out['has_password'] = ! empty($s['password']);

        return $out;
    }

    public static function password(): ?string
    {
        $enc = (Setting::getValue('mail_server', []) ?? [])['password'] ?? null;
        try {
            return $enc ? Crypt::decryptString($enc) : null;
        } catch (\Throwable) {
            return null; // APP_KEY changed: the password must be entered again
        }
    }

    public static function save(array $data, ?string $password): void
    {
        $old = Setting::getValue('mail_server', []) ?? [];
        $data = array_intersect_key($data, self::DEFAULTS);
        $data['password'] = $password !== null && $password !== '' ? Crypt::encryptString($password) : ($old['password'] ?? null);
        Setting::put('mail_server', $data);
    }

    /** Point Laravel's mailer at the saved server (called on every request and job). */
    public static function apply(?array $s = null, ?string $password = null): void
    {
        $s ??= self::get();
        if (! $s['enabled'] || ! $s['host']) {
            return;
        }
        $ssl = $s['encryption'] === 'ssl';
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host' => $s['host'],
            'mail.mailers.smtp.port' => (int) $s['port'],
            'mail.mailers.smtp.scheme' => $ssl ? 'smtps' : 'smtp', // 465 = SSL; 587 = STARTTLS
            'mail.mailers.smtp.encryption' => $s['encryption'] ?: null,
            'mail.mailers.smtp.username' => $s['username'] ?: null,
            'mail.mailers.smtp.password' => $password ?? self::password(),
            'mail.mailers.smtp.timeout' => 20,
            'mail.from.address' => $s['from_address'] ?: $s['username'],
            'mail.from.name' => $s['from_name'] ?: config('mail.from.name'),
        ]);
        app('mail.manager')->forgetMailers();
    }

    /** Settings people get wrong, in plain words. */
    public static function explain(\Throwable $e): string
    {
        $m = $e->getMessage();

        return match (true) {
            (bool) preg_match('/535|authentic|credentials|Username and Password/i', $m) => 'The mail server refused the email address or password. Check the password (the one you use to sign in to webmail) and that the username is the full email address.',
            (bool) preg_match('/getaddrinfo|resolve|Name or service/i', $m) => 'The mail server name could not be found. Check the server name, and that this computer is online.',
            (bool) preg_match('/timed out|timeout|Connection refused|Unable to connect/i', $m) => 'Could not connect to the mail server. Try port 587 with STARTTLS (some networks block 465), or check the firewall.',
            (bool) preg_match('/certificate|SSL|TLS/i', $m) => 'Secure connection failed. Use SSL with port 465, or STARTTLS with port 587.',
            (bool) preg_match('/550|553|sender|not owned|relay/i', $m) => 'The server refused the sender. The “From” address must be the same mailbox you sign in with (or an alias of it).',
            default => 'Sending failed: '.mb_substr($m, 0, 300),
        };
    }
}
