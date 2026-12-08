@php use App\Support\Money; @endphp
<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;line-height:1.5;max-width:640px">
@if(file_exists(public_path('images/logo.jpg')))
<p><img src="{{ $message->embed(public_path('images/logo.jpg')) }}" alt="{{ $company['legal_name'] }}" width="64" height="64" style="border-radius:8px"></p>
@endif
<p>Dear Sir/Madam,</p>
<p>Please find enclosed {{ $what }}. Kindly make the payment as soon as possible. After making payment, kindly share a screenshot of the payment. If you are deducting TDS, please share the TDS certificate on a quarterly basis. In case you have any queries related to the invoice, GST input &amp; TDS, please send this email only.</p>
<p>Before printing the documents, kindly check the details and if there is any modification required, please confirm the same.</p>
<table cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-size:13px;margin:8px 0 14px">
    <tr style="background:#f3f3f3"><th align="left" style="border:1px solid #ddd">Invoice No.</th><th align="left" style="border:1px solid #ddd">For</th><th align="right" style="border:1px solid #ddd">Amount</th><th align="left" style="border:1px solid #ddd">Due date</th></tr>
    @foreach($invoices as $inv)
    <tr>
        <td style="border:1px solid #ddd">{{ $inv->invoice_no }}</td>
        <td style="border:1px solid #ddd">{{ ['rent' => 'Rent', 'electricity' => 'Electricity'][$inv->kind] ?? 'Invoice' }} — {{ $inv->building->name }}</td>
        <td align="right" style="border:1px solid #ddd">Rs. {{ Money::inr($inv->total, false) }}</td>
        <td style="border:1px solid #ddd">{{ $inv->due_date?->format('d-m-Y') }}</td>
    </tr>
    @endforeach
</table>
@if($company['bank_account'])
<p style="font-size:13px">Bank details for payment: <strong>{{ $company['bank_holder'] ?: $company['legal_name'] }}</strong>, {{ $company['bank_name'] }}, A/c No. <strong>{{ $company['bank_account'] }}</strong>, {{ $company['bank_branch_ifsc'] }}.</p>
@endif
<p style="font-size:11px;color:#666"><strong>DISCLAIMER:</strong><br>This message contains confidential information and is intended only for the individual named. If you are not the named addressee, you should not disseminate, distribute or copy this email. Please notify the sender immediately by e-mail if you have received this email by mistake and delete this e-mail from your system. If you are not the intended recipient, you are notified that disclosing, copying, distributing or taking any action in reliance on the contents of this information is strictly prohibited.</p>
<p>Warm Regards,<br>
@if($company['email_sender_name']){{ $company['email_sender_name'] }}<br>@endif
@if($company['email_department'])({{ $company['email_department'] }})<br>@endif
<strong>{{ mb_strtoupper($company['legal_name']) }}</strong></p>
</div>
