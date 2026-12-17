<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Editable formats (Settings → Formats): every email the app sends and the fixed texts on the invoice.
 * Texts use {{placeholders}}; anything not set falls back to the defaults below.
 */
class Templates
{
    public const DISCLAIMER = 'DISCLAIMER:
This message contains confidential information and is intended only for the individual named. If you are not the named addressee, you should not disseminate, distribute or copy this email. Please notify the sender immediately by e-mail if you have received this email by mistake and delete this e-mail from your system. If you are not the intended recipient, you are notified that disclosing, copying, distributing or taking any action in reliance on the contents of this information is strictly prohibited.';

    public const SIGNATURE = 'Warm Regards,
{{sender_name}}
({{department}})
{{company_name}}';

    /** key => [label, help, fields => [field => default], placeholders => [name => description]] */
    public static function catalogue(): array
    {
        $common = [
            'company_name' => 'Your company name (CAPITALS)',
            'sender_name' => 'Who signs the email (company profile)',
            'department' => 'Department (company profile)',
            'bank_details' => 'Your bank details, one line',
            'tenant_name' => 'Tenant / company name',
            'contact_person' => 'Tenant’s main contact person',
        ];

        return [
            'email_invoice' => [
                'label' => 'Invoice email',
                'help' => 'Sent with the monthly invoices (rent + electricity together), each attached as a PDF.',
                'fields' => [
                    'subject' => '{{what}}',
                    'body' => "Dear Sir/Madam,\n\nPlease find enclosed {{what}}. Kindly make the payment as soon as possible. After making payment, kindly share a screenshot of the payment. If you are deducting TDS, please share the TDS certificate on a quarterly basis. In case you have any queries related to the invoice, GST input & TDS, please send this email only.\n\n{{invoice_list}}\n\nBefore printing the documents, kindly check the details and if there is any modification required, please confirm the same.\n\n".self::DISCLAIMER."\n\n".self::SIGNATURE,
                ],
                'placeholders' => [
                    'what' => 'e.g. Rent Invoice for December 2026 & Electricity Invoice for November 2026',
                    'invoice_list' => 'One line per invoice: number, amount, due date',
                    'total' => 'Total of the invoices in this email',
                ] + $common,
            ],
            'email_reminder_upcoming' => [
                'label' => 'Reminder — rent due soon',
                'help' => 'Sent 5 days and 1 day before the due date.',
                'fields' => [
                    'subject' => 'Rent reminder — {{invoice_no}} due on {{due_date}}',
                    'body' => "Dear {{contact_person}},\n\nThis is a friendly reminder that invoice {{invoice_no}} for {{building}} is due on {{due_date}}. Balance payable: Rs. {{balance}}.\n\nPayment details: {{bank_details}}\n\nIf you have already paid, please ignore this message or reply with the payment reference.\n\n".self::SIGNATURE,
                ],
                'placeholders' => ['invoice_no' => 'Invoice number', 'due_date' => 'Due date', 'balance' => 'Amount still due', 'building' => 'Building name'] + $common,
            ],
            'email_reminder_due_today' => [
                'label' => 'Reminder — rent due today',
                'help' => 'Sent on the due date.',
                'fields' => [
                    'subject' => 'Rent due today — {{invoice_no}}',
                    'body' => "Dear {{contact_person}},\n\nThis is a reminder that invoice {{invoice_no}} for {{building}} is due today ({{due_date}}). Balance payable: Rs. {{balance}}.\n\nPayment details: {{bank_details}}\n\nIf you have already paid, please ignore this message or reply with the payment reference.\n\n".self::SIGNATURE,
                ],
                'placeholders' => ['invoice_no' => 'Invoice number', 'due_date' => 'Due date', 'balance' => 'Amount still due', 'building' => 'Building name'] + $common,
            ],
            'email_reminder_overdue' => [
                'label' => 'Reminder — rent overdue',
                'help' => 'Sent 1, 7 and 15 days after the grace period (managers are copied at 15 days).',
                'fields' => [
                    'subject' => 'Rent overdue — {{invoice_no}} ({{days_overdue}} days)',
                    'body' => "Dear {{contact_person}},\n\nOur records show that invoice {{invoice_no}} for {{building}} was due on {{due_date}} and is still unpaid ({{days_overdue}} days overdue). Balance payable: Rs. {{balance}}.\n\nAs per the rent agreement, delayed payment attracts interest @ 10% p.a. Kindly clear the dues at the earliest.\n\nPayment details: {{bank_details}}\n\nIf you have already paid, please reply with the payment reference.\n\n".self::SIGNATURE,
                ],
                'placeholders' => ['invoice_no' => 'Invoice number', 'due_date' => 'Due date', 'balance' => 'Amount still due', 'days_overdue' => 'Days since the due date', 'building' => 'Building name'] + $common,
            ],
            'email_rent_increase' => [
                'label' => 'Rent increase intimation',
                'help' => 'Sent before a rent escalation falls due under the lease (timing in Schedule).',
                'fields' => [
                    'subject' => 'Intimation of rent revision — {{offices}}, {{building}} w.e.f. {{effective_date}}',
                    'body' => "Dear {{contact_person}},\n\nGreetings from {{company_name}}.\n\nAs per the rent agreement for {{offices}}, {{building}}, the monthly rent is due for revision by {{increase_pct}}% with effect from {{effective_date}}.\n\nCurrent monthly rent: Rs. {{current_rent}} + GST\nRevised monthly rent from {{effective_date}}: Rs. {{new_rent}} + GST\n\nRent invoices from {{effective_month}} onwards will be raised at the revised rent. This is an advance intimation for your records and budgeting. In case of any query, please reply to this email.\n\n".self::DISCLAIMER."\n\n".self::SIGNATURE,
                ],
                'placeholders' => self::leasePh() + $common,
            ],
            'email_lease_expiry' => [
                'label' => 'Lease ending — renewal notice',
                'help' => 'Sent before the lease tenure completes, with the rent proposed on renewal (timing in Schedule).',
                'fields' => [
                    'subject' => 'Lease of {{offices}}, {{building}} ending on {{lease_end}} — renewal',
                    'body' => "Dear {{contact_person}},\n\nGreetings from {{company_name}}.\n\nThis is to inform you that the lease of {{offices}}, {{building}} (from {{lease_start}} to {{lease_end}}) will complete on {{lease_end}}.\n\nWe value our association and would be happy to renew it. On renewal from {{renewal_date}}, the monthly rent will be Rs. {{new_rent}} + GST, an increase of {{increase_pct}}% over the current rent of Rs. {{current_rent}}. Other terms will remain as per the present agreement unless agreed otherwise.\n\nKindly confirm by {{reply_by}} whether you wish to renew, so that the renewed agreement can be prepared and notarised in time. If you do not wish to continue, please inform us in writing and plan the handover of the premises by {{lease_end}}.\n\n".self::DISCLAIMER."\n\n".self::SIGNATURE,
                ],
                'placeholders' => self::leasePh() + ['renewal_date' => 'Day after the lease ends', 'reply_by' => 'Reply by (30 days before the lease ends)'] + $common,
            ],
            'email_login' => [
                'label' => 'Login details email',
                'help' => 'Sent when a login is created or a password is reset.',
                'fields' => [
                    'subject' => 'Your login for {{company_name}}',
                    'body' => "Dear {{name}},\n\nA login has been created for you{{for_tenant}}.\n\nAccess: {{access}}\nSign-in page: {{login_url}}\nEmail: {{email}}\nTemporary password: {{password}}\n\nYou will be asked to choose your own password when you first sign in.\n\n".self::SIGNATURE,
                ],
                'placeholders' => ['name' => 'Person’s name', 'access' => 'Their access, e.g. Tenant', 'login_url' => 'Sign-in page', 'email' => 'Their email', 'password' => 'Temporary password', 'for_tenant' => '“ for <tenant name>” for tenant logins'] + $common,
            ],
            'invoice' => [
                'label' => 'Invoice (PDF)',
                'help' => 'Fixed texts printed on every tax invoice. Company, bank and stamp come from the company profile.',
                'fields' => [
                    'title' => 'Tax Invoice',
                    'electricity_title' => 'Tax Invoice (Electricity)',
                    'declaration' => 'We declare that this invoice shows the actual price of the services described and that all particulars are true and correct.',
                    'terms' => '',
                    'footer' => 'This is a Computer Generated Invoice',
                ],
                'placeholders' => [],
            ],
        ];
    }

    private static function leasePh(): array
    {
        return [
            'offices' => 'Offices with floor, e.g. Ground Floor Office No. 1',
            'building' => 'Building name',
            'current_rent' => 'Rent now (per month)',
            'new_rent' => 'Rent after the increase',
            'increase_pct' => 'Increase %',
            'effective_date' => 'Date the new rent starts',
            'effective_month' => 'Month the new rent starts, e.g. April 2027',
            'lease_start' => 'Lease start date',
            'lease_end' => 'Lease end date',
        ];
    }

    /** Saved values merged over the defaults for one template. */
    public static function get(string $key): array
    {
        $cat = self::catalogue()[$key] ?? null;
        abort_unless($cat, 404);
        $saved = (Setting::getValue('templates', []) ?? [])[$key] ?? [];

        return array_merge($cat['fields'], array_intersect_key(array_filter($saved, fn ($v) => $v !== null), $cat['fields']));
    }

    public static function render(string $text, array $vars): string
    {
        $one = fn (string $t) => preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn ($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], $t);
        $out = [];
        foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
            $r = $one($line);
            // A line that is only placeholders (e.g. "({{department}})") and came out empty is dropped.
            if (preg_match('/\{\{/', $line) && trim(preg_replace('/\{\{\s*[a-z_]+\s*\}\}/', '', $line), " ()-,:") === '' && trim($r, " ()-,:") === '') {
                continue;
            }
            $out[] = $r;
        }

        return implode("\n", $out);
    }

    /** Values shared by every email. */
    public static function commonVars(?array $c = null): array
    {
        $c ??= Company::profile();

        return [
            'company_name' => mb_strtoupper($c['legal_name']),
            'sender_name' => $c['email_sender_name'],
            'department' => $c['email_department'],
            'bank_details' => trim(implode(', ', array_filter([
                $c['bank_holder'] ?: $c['legal_name'], $c['bank_name'], $c['bank_account'] ? 'A/c No. '.$c['bank_account'] : null, $c['bank_branch_ifsc'],
            ]))),
        ];
    }

    /** Plain text → safe HTML paragraphs (blank line = new paragraph); lines starting with an UPPERCASE word and ":" are bold. */
    public static function toHtml(string $text): string
    {
        $paras = preg_split('/\n\s*\n/', trim(str_replace("\r", '', $text)));

        return collect($paras)->map(function ($p) {
            $html = nl2br(e($p));
            $html = preg_replace('/^([A-Z][A-Z \/&]+:)/', '<strong>$1</strong>', $html);
            $small = str_starts_with($p, 'DISCLAIMER') ? ' style="font-size:11px;color:#666"' : '';

            return "<p{$small}>{$html}</p>";
        })->implode("\n");
    }
}
