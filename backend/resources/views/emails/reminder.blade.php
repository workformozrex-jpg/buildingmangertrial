@php($inv = $invoice)
@if(file_exists(public_path('images/logo.jpg')))
<p><img src="{{ $message->embed(public_path('images/logo.jpg')) }}" alt="The Corporate Canvas" width="72" height="72" style="border-radius:10px"></p>
@endif
<p>Dear {{ $inv->tenant->contact_person }},</p>

@if($kind === 'overdue')
<p>Our records show that rent invoice <strong>{{ $inv->invoice_no }}</strong> was due on
{{ $inv->due_date->format('d-m-Y') }} and is still unpaid ({{ $inv->daysOverdue() }} days overdue).</p>
@elseif($kind === 'due_today')
<p>This is a reminder that rent invoice <strong>{{ $inv->invoice_no }}</strong> is due <strong>today</strong>.</p>
@else
<p>This is a friendly reminder that rent invoice <strong>{{ $inv->invoice_no }}</strong> is due on
<strong>{{ $inv->due_date->format('d-m-Y') }}</strong>.</p>
@endif

<p>Balance payable: <strong>{{ \App\Support\Money::inr($inv->balance) }}</strong></p>

@if($inv->building->bank_details)
<p><strong>Payment details</strong><br>{!! nl2br(e($inv->building->bank_details)) !!}</p>
@endif

<p>If you have already paid, please ignore this message or reply with the payment reference.</p>
<p>Thank you,<br>{{ $inv->building->owner_name }}</p>
<p style="color:#888;font-size:12px">The Corporate Canvas — Your Perfect Workspace</p>
