<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;line-height:1.5;max-width:660px">
@if(file_exists(public_path('images/logo.jpg')))
<p><img src="{{ $message->embed(public_path('images/logo.jpg')) }}" alt="" width="64" height="64" style="border-radius:8px"></p>
@endif
{!! $html !!}
</div>
