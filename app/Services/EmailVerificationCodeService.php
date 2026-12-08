<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\EmailVerificationCodeNotification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use JsonException;

class EmailVerificationCodeService
{
    private const EXPIRY_MINUTES = 10;

    private const MAX_ATTEMPTS = 5;

    public function beginRegistration(string $email, array $registration): void
    {
        $this->issueCode($this->registrationKey($email), $email, [
            'email_hash' => $this->emailHash($email),
            'registration' => Crypt::encryptString(json_encode($registration, JSON_THROW_ON_ERROR)),
        ]);
    }

    public function resendRegistration(string $email): bool
    {
        $key = $this->registrationKey($email);
        $record = Cache::get($key);

        if (! is_array($record) || ! isset($record['registration'])) {
            return false;
        }

        $this->issueCode($key, $email, [
            'email_hash' => $this->emailHash($email),
            'registration' => $record['registration'],
        ]);

        return true;
    }

    public function verifyRegistration(string $email, string $code): ?array
    {
        $record = $this->matchingCode($this->registrationKey($email), $code);

        if (! $record || ! isset($record['registration'])) {
            return null;
        }

        try {
            $registration = json_decode(
                Crypt::decryptString($record['registration']),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            Cache::forget($this->registrationKey($email));
            throw $exception;
        }

        return is_array($registration) ? $registration : null;
    }

    public function completeRegistration(string $email): void
    {
        Cache::forget($this->registrationKey($email));
    }

    public function sendForUser(User $user): void
    {
        $this->issueCode($this->userKey($user), $user->email, [
            'email_hash' => $this->emailHash($user->email),
        ], $user);
    }

    public function verifyUser(User $user, string $code): bool
    {
        $key = $this->userKey($user);
        $record = $this->matchingCode($key, $code);

        if (! $record || ! hash_equals($record['email_hash'] ?? '', $this->emailHash($user->email))) {
            Cache::forget($key);

            return false;
        }

        if (! $user->markEmailAsVerified()) {
            return false;
        }

        event(new Verified($user));
        Cache::forget($key);

        return true;
    }

    private function issueCode(string $key, string $email, array $metadata, ?User $user = null): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(self::EXPIRY_MINUTES);

        Cache::put($key, [
            ...$metadata,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => $expiresAt->timestamp,
        ], $expiresAt);

        $notification = new EmailVerificationCodeNotification($code);
        if ($user) {
            $user->notify($notification);
        } else {
            Notification::route('mail', $email)->notify($notification);
        }
    }

    private function matchingCode(string $key, string $code): ?array
    {
        $record = Cache::get($key);
        if (! is_array($record)
            || ! isset($record['code_hash'], $record['expires_at'], $record['attempts'])
            || $record['expires_at'] <= now()->timestamp
            || $record['attempts'] >= self::MAX_ATTEMPTS) {
            Cache::forget($key);

            return null;
        }

        if (! Hash::check($code, $record['code_hash'])) {
            $record['attempts']++;
            if ($record['attempts'] >= self::MAX_ATTEMPTS) {
                Cache::forget($key);
            } else {
                Cache::put($key, $record, max(1, $record['expires_at'] - now()->timestamp));
            }

            return null;
        }

        return $record;
    }

    private function registrationKey(string $email): string
    {
        return 'email-verification:registration:'.$this->emailHash($email);
    }

    private function userKey(User $user): string
    {
        return 'email-verification:user:'.$user->getKey();
    }

    private function emailHash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }
}
