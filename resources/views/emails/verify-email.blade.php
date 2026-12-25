@extends('emails.layouts.taahud', ['title' => 'تأكيد البريد الإلكتروني'])

@section('content')
    <p style="margin:0 0 12px;">السلام عليكم {{ $name }}،</p>
    <p style="margin:0 0 12px;">شكرًا لتسجيلك في تعاهُد. اضغط الزر لتأكيد بريدك، فتصلك تحديثات المنصة ويمكنك استعادة حسابك إن نسيت كلمة المرور.</p>
    <p style="text-align:center;margin:24px 0;">
        <a href="{{ $verifyUrl }}" style="display:inline-block;background-color:#2c5530;color:#ffffff;padding:12px 32px;border-radius:8px;text-decoration:none;font-weight:bold;">تأكيد البريد</a>
    </p>
    <p style="margin:0;font-size:13px;color:#6b7280;">الرابط صالح {{ $days }} يومًا. إن لم تسجّل في تعاهُد فتجاهل هذه الرسالة.</p>
@endsection

@section('footer')
    <div>وصلتك هذه الرسالة لأن بريدك سُجّل في تعاهُد.</div>
@endsection
