<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\VerifyEmailMail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** تأكيد البريد وإلغاء الاشتراك. روابط البريد تفتح الباكند ثم تحوّل إلى صفحة في الواجهة. */
class EmailController extends Controller
{
    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return $this->toFrontend('expired');
        }

        $user = User::find($id);
        if (! $user || ! hash_equals(sha1($user->email), $hash)) {
            return $this->toFrontend('invalid');
        }

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $this->toFrontend('verified');
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->email_verified_at !== null) {
            return response()->json(['message' => 'بريدك مؤكَّد بالفعل']);
        }

        if (! static::sendVerification($user)) {
            return response()->json(['message' => 'تعذّر إرسال الرسالة الآن، حاول لاحقًا'], 503);
        }

        return response()->json(['message' => 'أرسلنا رابط التأكيد إلى ' . $user->email]);
    }

    /** GET من رابط الرسالة، وPOST من زر إلغاء الاشتراك في Gmail (List-Unsubscribe-Post). */
    public function unsubscribe(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $valid = $request->hasValidSignature();
        $user = $valid ? User::find($id) : null;

        if ($user && $user->updates_unsubscribed_at === null) {
            $user->forceFill(['updates_unsubscribed_at' => now()])->save();
        }

        if ($request->isMethod('post')) {
            return response()->json(['ok' => (bool) $user], $user ? 200 : 403);
        }

        return $this->toFrontend($user ? 'unsubscribed' : 'invalid');
    }

    /** إرسال رسالة التأكيد مباشرة (رسالة وظيفية خارج الحد اليومي للتحديثات). */
    public static function sendVerification(User $user): bool
    {
        if (! $user->hasDeliverableEmail()) {
            return false;
        }

        try {
            Mail::to($user->email)->send(new VerifyEmailMail($user));

            return true;
        } catch (Throwable $e) {
            Log::warning('verification mail failed', ['user' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    private function toFrontend(string $status): RedirectResponse
    {
        return redirect()->away(rtrim(config('app.frontend_url'), '/') . '/email-status?status=' . $status);
    }
}
