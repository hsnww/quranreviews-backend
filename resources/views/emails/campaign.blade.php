@extends('emails.layouts.taahud', ['title' => $subject])

@section('content')
    <p style="margin:0 0 12px;">السلام عليكم {{ $name }}،</p>
    <div class="campaign-body">{!! $bodyHtml !!}</div>
    @if ($verifyUrl)
        <div style="margin:28px 0 0;padding:16px;background-color:#f0f7f1;border-radius:8px;text-align:center;">
            <p style="margin:0 0 12px;font-size:15px;">أكّد بريدك لتستمر في تلقّي تحديثات تعاهُد:</p>
            <a href="{{ $verifyUrl }}" style="display:inline-block;background-color:#2c5530;color:#ffffff;padding:12px 32px;border-radius:8px;text-decoration:none;font-weight:bold;">تأكيد البريد</a>
        </div>
    @endif
@endsection

@section('footer')
    <div>وصلتك هذه الرسالة لأنك عضو في تعاهُد.
        <a href="{{ $unsubscribeUrl }}" style="color:#6b7280;">إيقاف رسائل التحديثات</a>
    </div>
@endsection
