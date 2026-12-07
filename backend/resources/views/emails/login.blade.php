@if(file_exists(public_path('images/logo.jpg')))
<p><img src="{{ $message->embed(public_path('images/logo.jpg')) }}" alt="The Corporate Canvas" width="72" height="72" style="border-radius:10px"></p>
@endif
<p>Dear {{ $user->name }},</p>

<p>A login has been created for you{{ $user->tenant ? ' for ' . $user->tenant->name : '' }}.</p>

<table cellpadding="4">
    <tr><td>Access</td><td><strong>{{ $roleLabel }}</strong></td></tr>
    <tr><td>Sign-in page</td><td><a href="{{ $url }}">{{ $url }}</a></td></tr>
    <tr><td>Email</td><td>{{ $user->email }}</td></tr>
    <tr><td>Temporary password</td><td><strong>{{ $plainPassword }}</strong></td></tr>
</table>

<p>You will be asked to choose your own password when you first sign in.</p>

@if($user->role === 'tenant')
<p>In your portal you can see your rent invoices, payments, electricity bills, security deposit and lease documents, and download invoice PDFs.</p>
@endif

<p>Thank you</p>
<p style="color:#888;font-size:12px">The Corporate Canvas — Your Perfect Workspace</p>
