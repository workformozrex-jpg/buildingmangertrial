@php($inv = $invoice)
<p>Dear {{ $inv->tenant->contact_person }},</p>

<p>Please find attached invoice <strong>{{ $inv->invoice_no }}</strong> from {{ $inv->building->owner_name }}
for {{ $inv->building->name }}.</p>

<table cellpadding="4">
    <tr><td>Period</td><td>{{ optional($inv->period_start)->format('M Y') ?? '—' }}</td></tr>
    <tr><td>Amount</td><td><strong>{{ \App\Support\Money::inr($inv->total) }}</strong></td></tr>
    <tr><td>Due date</td><td>{{ $inv->due_date->format('d-m-Y') }}</td></tr>
</table>

@if($inv->building->bank_details)
<p><strong>Payment details</strong><br>{!! nl2br(e($inv->building->bank_details)) !!}</p>
@endif

<p>Thank you,<br>{{ $inv->building->owner_name }}</p>
