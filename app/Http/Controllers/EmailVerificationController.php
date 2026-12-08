<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmailVerificationCodeService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmailVerificationController extends Controller
{
    public function verify(string $id, string $hash): RedirectResponse
    {
        $user = User::query()->findOrFail($id);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        if (Auth::id() === $user->id) {
            Auth::setUser($user);
        }

        return Auth::id() === $user->id
            ? redirect()->route('account', ['verified' => 1])
            : redirect()->route('auth', ['verified' => 1]);
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'customer' && $user->has_login, 403);

        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Your email address is already verified.',
                'email_verified' => true,
            ]);
        }

        try {
            app(EmailVerificationCodeService::class)->sendForUser($user);
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return response()->json([
                'error' => 'We could not send the verification code. Check the Gmail App Password in your mail settings, then try again.',
            ], 503);
        }

        return response()->json([
            'message' => 'A verification code has been sent to your email.',
            'email_verified' => false,
        ]);
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'customer' && $user->has_login, 403);

        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Your email address is already verified.',
                'email_verified' => true,
            ]);
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ]);

        if (! app(EmailVerificationCodeService::class)->verifyUser($user, $data['code'])) {
            return response()->json([
                'error' => 'That verification code is incorrect or expired. Request a new code and try again.',
            ], 422);
        }

        return response()->json([
            'message' => 'Your email address has been verified.',
            'email_verified' => true,
        ]);
    }
}
