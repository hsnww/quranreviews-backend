<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;
use Tymon\JWTAuth\Exceptions\JWTException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Models\User;
use App\Models\Student;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use App\Mail\ResetPasswordMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{

    public function login(Request $request)
    {
        $credentials = $request->only('email', 'password');

        if (!Auth::attempt($credentials)) {
            return response()->json(['message' => 'بيانات الدخول غير صحيحة'], 401);
        }

        $user = Auth::user();

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'password_confirmation' => 'required|same:password',
            'institution' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'بيانات غير صحيحة',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        // إنشاء سجل طالب مرتبط بالمستخدم
        $student = Student::create([
            'user_id' => $user->id,
            'institution' => $request->institution ?? null,
        ]);

        EmailController::sendVerification($user);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'تم إنشاء الحساب بنجاح',
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'institution' => $student->institution ?? '—',
            ]
        ], 201);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'تم تسجيل الخروج بنجاح'
        ]);
    }

    /**
     * توكن جديد قبل انتهاء الحالي (التوكن ينتهي بعد مدة ثابتة من إنشائه).
     * الحالي يبقى صالحًا حتى ينتهي: لو انقطع الاتصال قبل وصول الجديد لا يخرج المستخدم من حسابه.
     */
    public function refreshToken(Request $request)
    {
        $token = $request->user()->createToken('auth_token');
        $minutes = (int) config('sanctum.expiration');

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $minutes > 0
                ? $token->accessToken->created_at->copy()->addMinutes($minutes)->toIso8601String()
                : null,
        ]);
    }

    /**
     * حذف الحساب نهائيًا بعد تأكيد كلمة المرور.
     * كلمة المرور الخاطئة ترجع 422 لا 401، لأن الواجهات تعامل 401 على أنه انتهاء الجلسة.
     */
    public function deleteUser(Request $request)
    {
        $user = $request->user();
        $password = $request->input('password');

        if (! is_string($password) || ! Hash::check($password, $user->password)) {
            return response()->json([
                'message' => 'كلمة المرور غير صحيحة',
                'errors' => ['password' => ['كلمة المرور غير صحيحة']],
            ], 422);
        }

        // دخول لوحة الإدارة مربوط بالبريد وحده: لو حُذف الحساب لأمكن لغيره التسجيل به ودخولها.
        if ($user->isAdmin()) {
            return response()->json(['message' => 'لا يمكن حذف حساب الإدارة'], 403);
        }

        DB::transaction(function () use ($user) {
            // هذه الجداول غير مربوطة بالمستخدم بمفتاح أجنبي، والباقي يُحذف تلقائيًا (cascade).
            $user->tokens()->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });

        return response()->json(['message' => 'تم حذف حسابك وبياناته نهائيًا']);
    }

    public function forgotPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|exists:users,email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'البريد الإلكتروني غير صحيح',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::where('email', $request->email)->first();
        $token = Str::random(60);
        
        // حفظ التوكن في جدول password_reset_tokens
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $request->email],
            ['token' => Hash::make($token), 'created_at' => now()]
        );

        // إرسال البريد الإلكتروني
        Mail::to($user->email)->send(new ResetPasswordMail($token, $user->email));

        return response()->json([
            'message' => 'تم إرسال رابط إعادة تعيين كلمة المرور'
        ]);
    }

    public function resetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required',
            'email' => 'required|email|exists:users,email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'بيانات غير صحيحة',
                'errors' => $validator->errors()
            ], 422);
        }

        // التحقق من صحة التوكن
        $passwordReset = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->where('created_at', '>', now()->subHour())
            ->first();

        if (!$passwordReset || !Hash::check($request->token, $passwordReset->token)) {
            return response()->json([
                'message' => 'التوكن غير صحيح أو منتهي الصلاحية'
            ], 400);
        }

        // تحديث كلمة المرور. فتح رابط الاستعادة يثبت ملكية البريد، فنؤكده إن لم يكن مؤكَّدًا.
        $user = User::where('email', $request->email)->first();
        $user->update([
            'password' => Hash::make($request->password)
        ]);
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        // إنهاء الجلسات القائمة: التوكن قابل للتجديد، فلا يبقى بيد من سُرب إليه بعد تغيير كلمة المرور.
        $user->tokens()->delete();

        // حذف التوكن المستخدم
        DB::table('password_reset_tokens')->where('email', $request->email)->delete();

        return response()->json([
            'message' => 'تم إعادة تعيين كلمة المرور بنجاح'
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        $user->load('student.memorization');

        $student = $user->student;

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->email_verified_at !== null,
            'institution' => $student?->institution ?? '—',
            'memorized_count' => $student?->memorization?->count() ?? 0,
        ]);
    }

    public function updateUser(Request $request)
    {
        $user = $request->user();
        $student = $user->student;

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|string|email|max:255|unique:users,email,' . $user->id,
            'institution' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:20',
            'dob' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'بيانات غير صحيحة',
                'errors' => $validator->errors()
            ], 422);
        }

        // تحديث بيانات المستخدم
        if ($request->has('name')) {
            $user->name = $request->name;
        }
        $emailChanged = $request->has('email') && strcasecmp($request->email, $user->email) !== 0;
        if ($request->has('email')) {
            $user->email = $request->email;
        }
        if ($emailChanged) {
            // البريد الجديد لم يُؤكَّد بعد.
            $user->email_verified_at = null;
        }
        $user->save();
        if ($emailChanged) {
            EmailController::sendVerification($user);
        }

        // تحديث بيانات الطالب
        if ($student) {
            if ($request->has('institution')) {
                $student->institution = $request->institution;
            }
            if ($request->has('phone')) {
                $student->phone = $request->phone;
            }
            if ($request->has('dob')) {
                $student->dob = $request->dob;
            }
            $student->save();
        }

        return response()->json([
            'message' => 'تم تحديث البيانات بنجاح',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'institution' => $student?->institution ?? '—',
                'phone' => $student?->phone ?? '—',
                'dob' => $student?->dob ?? '—',
            ]
        ]);
    }

}
