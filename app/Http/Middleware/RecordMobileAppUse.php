<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** يحفظ وقت أول استعمال لتطبيق الجوال. يُعرف التطبيق بترويسة عميل Dart الافتراضية: «Dart/3.x (dart:io)». */
class RecordMobileAppUse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (str_starts_with((string) $request->userAgent(), 'Dart/')) {
            $user = $request->user();
            if ($user instanceof User && $user->app_first_seen_at === null) {
                // toBase: دون تغيير updated_at.
                User::query()->whereKey($user->id)->whereNull('app_first_seen_at')
                    ->toBase()->update(['app_first_seen_at' => now()]);
            }
        }

        return $response;
    }
}
