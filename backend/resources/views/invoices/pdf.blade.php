@php
    use App\Support\Money;
    $inv = $invoice;
    $b = $inv->building;
    $t = $inv->tenant;
    $rs = fn ($v) => 'Rs. ' . Money::inr($v, false);
    $taxable = $inv->lines->where('gst_rate', '>', 0)->sum('amount');
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
    h1 { font-size: 20px; margin: 0; }
    .muted { color: #555; }
    table { width: 100%; border-collapse: collapse; }
    .box td { vertical-align: top; padding: 6px 0; }
    .lines th, .lines td { border: 1px solid #bbb; padding: 6px; }
    .lines th { background: #f1f1f1; text-align: left; }
    .r { text-align: right; }
    .tot td { padding: 4px 6px; }
    .grand td { font-weight: bold; font-size: 13px; border-top: 2px solid #111; }
    .foot { margin-top: 24px; }
</style>
</head>
<body>
<table class="box">
    <tr>
        <td>
            @if(file_exists(public_path('images/logo.jpg')))
                <img src="{{ public_path('images/logo.jpg') }}" alt="The Corporate Canvas" style="width:64px;height:64px;border-radius:8px;margin-bottom:6px">
            @endif
            <h1>{{ $b->owner_name }}</h1>
            <div class="muted">{{ $b->name }}, {{ $b->address }}, {{ $b->city }}, {{ $b->state }} {{ $b->pincode }}</div>
            @if($b->gstin)<div>GSTIN: {{ $b->gstin }}</div>@endif
        </td>
        <td class="r">
            <h1>TAX INVOICE</h1>
            <div>Invoice no: <strong>{{ $inv->invoice_no }}</strong></div>
            <div>Date: {{ $inv->issue_date->format('d-m-Y') }}</div>
            <div>Due date: <strong>{{ $inv->due_date->format('d-m-Y') }}</strong></div>
            @if($inv->period_start)<div>Period: {{ $inv->period_start->format('M Y') }}</div>@endif
        </td>
    </tr>
</table>

<table class="box" style="margin-top:12px">
    <tr>
        <td>
            <strong>Bill to</strong><br>
            {{ $t->name }}<br>
            {{ $t->billing_address }}<br>
            @if($t->gstin)GSTIN: {{ $t->gstin }}<br>@endif
            @if($t->pan)PAN: {{ $t->pan }}<br>@endif
            @if($inv->lease && $inv->lease->offices->count())
                Premises: Office {{ $inv->lease->offices->pluck('unit_no')->implode(', ') }}, {{ $b->name }}
            @endif
        </td>
    </tr>
</table>

<table class="lines" style="margin-top:12px">
    <thead>
    <tr><th>#</th><th>Description</th><th>SAC</th><th class="r">Amount</th><th class="r">GST %</th><th class="r">GST</th></tr>
    </thead>
    <tbody>
    @foreach($inv->lines as $i => $line)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $line->description }}</td>
            <td>{{ $line->sac_code }}</td>
            <td class="r">{{ $rs($line->amount) }}</td>
            <td class="r">{{ rtrim(rtrim($line->gst_rate, '0'), '.') ?: '0' }}</td>
            <td class="r">{{ $rs($line->gst_amount) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="tot" style="margin-top:8px; width: 50%; margin-left: 50%;">
    <tr><td>Sub-total</td><td class="r">{{ $rs($inv->subtotal) }}</td></tr>
    @if($inv->gst_amount > 0)
        @if($intra)
            <tr><td>CGST</td><td class="r">{{ $rs($inv->gst_amount / 2) }}</td></tr>
            <tr><td>SGST</td><td class="r">{{ $rs($inv->gst_amount / 2) }}</td></tr>
        @else
            <tr><td>IGST</td><td class="r">{{ $rs($inv->gst_amount) }}</td></tr>
        @endif
    @endif
    <tr class="grand"><td>Total (rounded)</td><td class="r">{{ $rs($inv->total) }}</td></tr>
    @if($inv->amount_paid > 0)
        <tr><td>Received</td><td class="r">{{ $rs($inv->amount_paid) }}</td></tr>
        <tr><td><strong>Balance due</strong></td><td class="r"><strong>{{ $rs($inv->balance) }}</strong></td></tr>
    @endif
</table>

<p><strong>Amount in words:</strong> {{ $words }}</p>

<div class="foot">
    @if($b->bank_details)
        <strong>Payment details</strong><br>{!! nl2br(e($b->bank_details)) !!}
    @endif
    <p class="muted">Please pay by the due date. TDS deducted, if any, should be reported with the payment reference.</p>
    <p style="margin-top:36px">For {{ $b->owner_name }}<br><br>Authorised signatory</p>
    <p class="muted" style="margin-top:24px;font-size:10px">The Corporate Canvas — Your Perfect Workspace</p>
</div>
</body>
</html>
