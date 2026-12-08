@php
    use App\Support\Money;
    $inv = $invoice;
    $t = $inv->tenant;
    $c = $company;
    $amt = fn ($v) => Money::inr($v, false);
    $half = fn ($r) => rtrim(rtrim(number_format($r / 2, 2), '0'), '.');
    $state = fn ($gstin) => $gstin ? substr($gstin, 0, 2) : null;
    $tenantState = $state($t->gstin);
    $kindTitle = ($inv->kind ?? 'rent') === 'electricity' ? $tpl['electricity_title'] : $tpl['title'];
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 22px 26px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .title { text-align: center; font-weight: bold; font-size: 13px; margin-bottom: 3px; }
    .frame { border: 1px solid #000; }
    .b { border: 1px solid #000; }
    .bt { border-top: 1px solid #000; } .bb { border-bottom: 1px solid #000; } .bl { border-left: 1px solid #000; } .br { border-right: 1px solid #000; }
    .p { padding: 3px 5px; }
    .lbl { font-size: 8.5px; }
    .bold { font-weight: bold; }
    .r { text-align: right; } .c { text-align: center; }
    .it { font-style: italic; }
    .co { font-size: 10px; font-weight: bold; }
    .items th { font-weight: normal; font-size: 8.5px; border-bottom: 1px solid #000; border-left: 1px solid #000; padding: 3px; }
    .items td { border-left: 1px solid #000; padding: 2px 4px; }
    .items .first { border-left: 0; }
    .sum th, .sum td { border: 1px solid #000; padding: 2px 4px; font-size: 8.5px; }
    .sig { height: 60px; }
</style>
</head>
<body>
<div class="title">{{ $kindTitle }}</div>
<table class="frame">
    <tr>
        <td class="br" style="width:52%">
            <table>
                <tr>
                    @if($logo)<td style="width:64px" class="p"><img src="{{ $logo }}" style="width:58px;height:58px"></td>@endif
                    <td class="p">
                        <div class="co">{{ $c['legal_name'] }}</div>
                        @if($c['address'])<div>{{ $c['address'] }}</div>@endif
                        @if($c['city_line'])<div>{{ $c['city_line'] }}</div>@endif
                        @if($c['udyam'])<div style="font-size:8px">UDYAM : {{ $c['udyam'] }}</div>@endif
                        @if($c['gstin'])<div>GSTIN/UIN: {{ $c['gstin'] }}</div>@endif
                        <div>State Name : {{ $c['state_name'] }}, Code : {{ $c['state_code'] }}</div>
                        @if($c['cin'])<div>CIN: {{ $c['cin'] }}</div>@endif
                        @if($c['email'] || $c['phone'])<div>{{ trim(($c['phone'] ? 'Ph: '.$c['phone'] : '').($c['email'] ? '  E-Mail: '.$c['email'] : '')) }}</div>@endif
                    </td>
                </tr>
            </table>
            <div class="bt p">
                <div class="lbl">Buyer (Bill to)</div>
                <div class="bold" style="font-size:10.5px">{{ $t->name }}</div>
                <div>{!! nl2br(e($t->billing_address)) !!}</div>
                <table style="margin-top:2px">
                    @if($t->gstin)<tr><td style="width:70px">GSTIN/UIN</td><td>: {{ $t->gstin }}</td></tr>@endif
                    <tr><td>State Name</td><td>: {{ $t->is_interstate ? ($tenantState ? 'Code : '.$tenantState : 'Other state') : $c['state_name'].', Code : '.$c['state_code'] }}</td></tr>
                    @if($t->pan)<tr><td>PAN</td><td>: {{ $t->pan }}</td></tr>@endif
                </table>
            </div>
        </td>
        <td>
            <table>
                <tr><td class="p br bb" style="width:50%"><div class="lbl">Invoice No.</div><div class="bold">{{ $inv->invoice_no }}</div></td>
                    <td class="p bb"><div class="lbl">Dated</div><div class="bold">{{ $inv->issue_date->format('j-M-y') }}</div></td></tr>
                <tr><td class="p br bb"><div class="lbl">Delivery Note</div>&nbsp;</td><td class="p bb"><div class="lbl">Mode/Terms of Payment</div>{{ $inv->due_date ? 'Due by '.$inv->due_date->format('d-m-Y') : '' }}</td></tr>
                <tr><td class="p br bb"><div class="lbl">Reference No. &amp; Date.</div>&nbsp;</td><td class="p bb"><div class="lbl">Other References</div>{{ $inv->building->name }}</td></tr>
                <tr><td class="p br bb"><div class="lbl">Buyer’s Order No.</div>&nbsp;</td><td class="p bb"><div class="lbl">Dated</div>&nbsp;</td></tr>
                <tr><td class="p br bb"><div class="lbl">Dispatch Doc No.</div>&nbsp;</td><td class="p bb"><div class="lbl">Delivery Note Date</div>&nbsp;</td></tr>
                <tr><td class="p br bb"><div class="lbl">Dispatched through</div>&nbsp;</td><td class="p bb"><div class="lbl">Destination</div>&nbsp;</td></tr>
                <tr><td class="p" colspan="2" style="height:34px"><div class="lbl">Terms of Delivery</div></td></tr>
            </table>
        </td>
    </tr>
    <tr>
        <td colspan="2" class="bt" style="padding:0">
            <table class="items">
                <tr>
                    <th class="first c" style="width:22px">Sl<br>No.</th>
                    <th class="c">Particulars</th>
                    <th class="c" style="width:60px">HSN/SAC</th>
                    <th class="c" style="width:50px">Quantity</th>
                    <th class="c" style="width:50px">Rate</th>
                    <th class="c" style="width:28px">per</th>
                    <th class="c" style="width:90px">Amount</th>
                </tr>
                @foreach($inv->lines as $i => $line)
                    @php $parts = preg_split('/\r?\n/', $line->description); @endphp
                    <tr>
                        <td class="first">{{ $i + 1 }}</td>
                        <td>
                            <div class="bold" style="margin-left:14px">{{ array_shift($parts) }}</div>
                            @foreach($parts as $pline)<div class="it" style="margin-left:14px">{{ $pline }}</div>@endforeach
                        </td>
                        <td>{{ $line->sac_code }}</td><td></td><td></td><td></td>
                        <td class="r bold">{{ $amt($line->amount) }}</td>
                    </tr>
                @endforeach
                @php $byRate = $inv->lines->where('gst_rate', '>', 0)->groupBy(fn ($l) => (string) (float) $l->gst_rate); @endphp
                @foreach($byRate as $rate => $g)
                    @if($intra)
                        <tr><td class="first"></td><td class="r bold it">Output CGST @ {{ $half((float) $rate) }}%</td><td></td><td></td><td></td><td></td><td class="r bold">{{ $amt($g->sum('gst_amount') / 2) }}</td></tr>
                        <tr><td class="first"></td><td class="r bold it">Output SGST @ {{ $half((float) $rate) }}%</td><td></td><td></td><td></td><td></td><td class="r bold">{{ $amt($g->sum('gst_amount') / 2) }}</td></tr>
                    @else
                        <tr><td class="first"></td><td class="r bold it">Output IGST @ {{ rtrim(rtrim(number_format((float) $rate, 2), '0'), '.') }}%</td><td></td><td></td><td></td><td></td><td class="r bold">{{ $amt($g->sum('gst_amount')) }}</td></tr>
                    @endif
                @endforeach
                @if(abs($roundOff) >= 0.01)
                    <tr><td class="first"></td><td class="r it">Round Off</td><td></td><td></td><td></td><td></td><td class="r">{{ ($roundOff < 0 ? '(-)' : '').$amt(abs($roundOff)) }}</td></tr>
                @endif
                <tr><td class="first" style="height:{{ max(260 - 40 * $inv->lines->count(), 60) }}px"></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
                <tr>
                    <td class="first bt"></td><td class="bt r">Total</td><td class="bt"></td><td class="bt"></td><td class="bt"></td><td class="bt"></td>
                    <td class="bt r bold" style="font-size:11px">&#8377; {{ $amt($inv->total) }}</td>
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td colspan="2" class="bt p">
            <table><tr><td class="lbl">Amount Chargeable (in words)</td><td class="r it lbl">E. &amp; O.E</td></tr></table>
            <div class="bold" style="font-size:10.5px">{{ $words }}</div>
        </td>
    </tr>
    <tr>
        <td colspan="2" class="bt" style="padding:0">
            <table class="sum">
                <tr>
                    <th rowspan="2" class="c" style="border-left:0">HSN/SAC</th><th rowspan="2" class="c">Taxable<br>Value</th>
                    @if($intra)<th colspan="2" class="c">CGST</th><th colspan="2" class="c">SGST/UTGST</th>@else<th colspan="2" class="c">IGST</th>@endif
                    <th rowspan="2" class="c" style="border-right:0">Total<br>Tax Amount</th>
                </tr>
                <tr>
                    @if($intra)<th class="c">Rate</th><th class="c">Amount</th><th class="c">Rate</th><th class="c">Amount</th>@else<th class="c">Rate</th><th class="c">Amount</th>@endif
                </tr>
                @foreach($summary as $s)
                    <tr>
                        <td style="border-left:0">{{ $s['sac'] }}</td><td class="r">{{ $amt($s['taxable']) }}</td>
                        @if($intra)
                            <td class="c">{{ $half($s['rate']) }}%</td><td class="r">{{ $amt($s['tax'] / 2) }}</td><td class="c">{{ $half($s['rate']) }}%</td><td class="r">{{ $amt($s['tax'] / 2) }}</td>
                        @else
                            <td class="c">{{ rtrim(rtrim(number_format($s['rate'], 2), '0'), '.') }}%</td><td class="r">{{ $amt($s['tax']) }}</td>
                        @endif
                        <td class="r" style="border-right:0">{{ $amt($s['tax']) }}</td>
                    </tr>
                @endforeach
                <tr class="bold">
                    <td class="r" style="border-left:0">Total</td><td class="r">{{ $amt($summary->sum('taxable')) }}</td>
                    @if($intra)<td></td><td class="r">{{ $amt($summary->sum('tax') / 2) }}</td><td></td><td class="r">{{ $amt($summary->sum('tax') / 2) }}</td>@else<td></td><td class="r">{{ $amt($summary->sum('tax')) }}</td>@endif
                    <td class="r" style="border-right:0">{{ $amt($summary->sum('tax')) }}</td>
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td colspan="2" class="bt p">
            <span class="lbl">Tax Amount (in words) :</span> <span class="bold">{{ $taxWords }}</span>
        </td>
    </tr>
    <tr>
        <td class="p" style="width:52%">
            @if($c['pan'])<div>Company’s PAN &nbsp;&nbsp;: <span class="bold">{{ $c['pan'] }}</span></div>@endif
            <div style="margin-top:6px;text-decoration:underline">Declaration</div>
            <div>{!! nl2br(e($tpl['declaration'])) !!}</div>
            @if(trim($tpl['terms'] ?? ''))<div style="margin-top:6px">{!! nl2br(e($tpl['terms'])) !!}</div>@endif
            @if($inv->notes)<div style="margin-top:6px">{{ $inv->notes }}</div>@endif
        </td>
        <td class="p">
            <div>Company’s Bank Details</div>
            <table>
                <tr><td style="width:92px">A/c Holder’s Name</td><td>: <span class="bold">{{ $c['bank_holder'] ?: $c['legal_name'] }}</span></td></tr>
                <tr><td>Bank Name</td><td>: <span class="bold">{{ $c['bank_name'] }}</span></td></tr>
                <tr><td>A/c No.</td><td>: <span class="bold">{{ $c['bank_account'] }}</span></td></tr>
                <tr><td>Branch &amp; IFS Code</td><td>: <span class="bold" style="font-size:8px">{{ $c['bank_branch_ifsc'] }}</span></td></tr>
            </table>
        </td>
    </tr>
    <tr>
        <td class="bt"></td>
        <td class="bt bl p r">
            <div class="bold">for {{ $c['legal_name'] }}</div>
            <div class="sig">@if($signature)<img src="{{ $signature }}" style="max-height:58px;max-width:170px">@endif</div>
            <div>Authorised Signatory</div>
        </td>
    </tr>
</table>
<div class="c" style="margin-top:4px">{{ $tpl['footer'] }}</div>
</body>
</html>
