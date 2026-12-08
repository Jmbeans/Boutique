<?php

namespace App\Http\Controllers;

use App\Models\Gown;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\User;
use App\Services\EmailVerificationCodeService;
use App\Services\GownAvailability;
use App\Services\ReservationStatusNotifier;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ApiController extends Controller
{
    private const SERVICES = [
        'Gown rental',
        'Custom-made gown',
        'Alteration',
    ];

    public function me(): JsonResponse
    {
        $user = Auth::user();

        return response()->json([
            'user' => $user ? $this->publicUser($user) : null,
        ]);
    }

    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'gownId' => ['required', 'integer', Rule::exists('gowns', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);
        $available = app(GownAvailability::class)->isAvailable(
            (int) $data['gownId'],
            $data['date'],
            $data['date'],
        );

        return response()->json(['available' => $available]);
    }

    public function gowns(): JsonResponse
    {
        $gowns = Gown::query()->where('is_active', true)->orderBy('name')->get()
            ->map(fn (Gown $gown) => [
                'id' => $gown->id,
                'name' => $gown->name,
                'cat' => $gown->category,
                'type' => $gown->silhouette,
                'size' => $gown->size,
                'price' => (float) $gown->rental_price,
                'image_url' => $gown->image_path
                    ? rtrim(request()->getBaseUrl(), '/').'/storage/'.ltrim($gown->image_path, '/')
                    : null,
            ]);

        return response()->json(['gowns' => $gowns]);
    }

    public function reservations(): JsonResponse
    {
        $reservations = Reservation::query()
            ->where('user_id', Auth::id())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->with('details:id,reservation_id,gown_name')
            ->get(['id', 'service_type', 'event_date', 'gown_name', 'payment_reference', 'notes', 'staff_reply', 'status', 'created_at']);

        return response()->json(['reservations' => $reservations]);
    }

    public function register(Request $request): JsonResponse
    {
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email'))),
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'min:8', 'max:1024', 'confirmed'],
        ]);

        $existingUser = User::query()->where('email', $data['email'])->first();
        if ($existingUser) {
            if ($existingUser->role !== 'customer' || ! $existingUser->is_active || $existingUser->has_login) {
                return response()->json([
                    'error' => 'An account already exists with this email. Sign in to request a verification code.',
                ], 409);
            }
        }

        try {
            app(EmailVerificationCodeService::class)->beginRegistration($data['email'], [
                'name' => trim($data['name']),
                'phone' => trim($data['phone']),
                'email' => $data['email'],
                'password' => $data['password'],
                'existing_customer_id' => $existingUser?->id,
            ]);
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return response()->json([
                'error' => 'We could not send the verification code. Check the Gmail App Password in your mail settings, then try again.',
            ], 503);
        }

        return response()->json([
            'message' => 'A verification code has been sent to your email. Enter it here to finish creating your account.',
            'email' => $data['email'],
        ], 202);
    }

    public function resendRegistrationCode(Request $request): JsonResponse
    {
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email'))),
        ]);
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
        ]);

        try {
            $sent = app(EmailVerificationCodeService::class)->resendRegistration($data['email']);
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return response()->json([
                'error' => 'We could not send the verification code. Check the Gmail App Password in your mail settings, then try again.',
            ], 503);
        }

        if (! $sent) {
            return response()->json([
                'error' => 'This registration code expired. Submit the registration form again to request a new one.',
            ], 422);
        }

        return response()->json(['message' => 'A new verification code has been sent.']);
    }

    public function verifyRegistration(Request $request): JsonResponse
    {
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email'))),
        ]);
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'code' => ['required', 'string', 'digits:6'],
        ]);
        $service = app(EmailVerificationCodeService::class);
        $registration = $service->verifyRegistration($data['email'], $data['code']);

        if (! $registration) {
            return response()->json([
                'error' => 'That verification code is incorrect or expired. Request a new code and try again.',
            ], 422);
        }

        try {
            $user = DB::transaction(function () use ($registration) {
                if (! empty($registration['existing_customer_id'])) {
                    $customer = User::query()->lockForUpdate()->find($registration['existing_customer_id']);
                    if (! $customer
                        || $customer->role !== 'customer'
                        || ! $customer->is_active
                        || $customer->has_login
                        || $customer->email !== $registration['email']) {
                        return null;
                    }

                    $customer->update([
                        'name' => $registration['name'],
                        'phone' => $registration['phone'],
                        'password_hash' => Hash::make($registration['password']),
                        'has_login' => true,
                        'email_verified_at' => now(),
                    ]);

                    return $customer->fresh();
                }

                return User::query()->create([
                    'name' => $registration['name'],
                    'phone' => $registration['phone'],
                    'email' => $registration['email'],
                    'password_hash' => Hash::make($registration['password']),
                    'role' => 'customer',
                    'is_active' => true,
                    'has_login' => true,
                    'email_verified_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23000') {
                return response()->json([
                    'error' => 'An account already exists with this email. Sign in to request a verification code.',
                ], 409);
            }

            throw $exception;
        }

        if (! $user) {
            return response()->json([
                'error' => 'This customer account can no longer be converted. Please contact RM Boutique.',
            ], 409);
        }

        $service->completeRegistration($data['email']);
        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'user' => $this->publicUser($user),
            'message' => 'Your email is verified and your account is ready.',
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email'))),
        ]);
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($data + ['is_active' => true, 'has_login' => true])) {
            return response()->json([
                'error' => 'We could not match that email and password.',
            ], 401);
        }

        $request->session()->regenerate();

        return response()->json(['user' => $this->publicUser(Auth::user())]);
    }

    public function sendPasswordResetLink(Request $request): JsonResponse
    {
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email'))),
        ]);
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();
        if ($user && $user->is_active && $user->has_login) {
            try {
                Password::sendResetLink($data);
            } catch (TransportExceptionInterface $exception) {
                report($exception);

                return response()->json([
                    'error' => 'We could not send the password reset email. Check the Gmail App Password in your mail settings, then try again.',
                ], 503);
            }
        }

        return response()->json([
            'message' => 'If an active account exists for that email, a password reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->merge([
            'email' => mb_strtolower(trim((string) $request->input('email'))),
        ]);
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'min:8', 'max:1024', 'confirmed'],
        ]);

        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill(['password_hash' => $password])->save();
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'error' => 'This password reset link is invalid or expired. Request a new one and try again.',
            ], 422);
        }

        return response()->json([
            'message' => 'Your password has been updated. You can now sign in.',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    public function storeReservation(Request $request): JsonResponse
    {
        if ($request->user()->role === 'customer' && ! $request->user()->hasVerifiedEmail()) {
            return response()->json([
                'error' => 'Verify your email address before sending a reservation request.',
                'email_verification_required' => true,
            ], 403);
        }

        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(self::SERVICES)],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'returnDate' => ['required_if:type,Gown rental', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'gownId' => ['nullable', 'integer', Rule::exists('gowns', 'id')],
            'gownIds' => ['nullable', 'array', 'min:1', 'max:20'],
            'gownIds.*' => ['required', 'integer', 'distinct', Rule::exists('gowns', 'id')],
        ]);

        $gownIds = $data['gownIds'] ?? (isset($data['gownId']) ? [(int) $data['gownId']] : []);
        if ($data['type'] === 'Gown rental' && $gownIds === []) {
            return response()->json(['error' => 'Choose a gown for your rental request.'], 422);
        }

        if ($data['type'] !== 'Gown rental') {
            $gownIds = [];
        }

        try {
            $reservation = DB::transaction(function () use ($data, $gownIds) {
                $gowns = Gown::query()->whereIn('id', $gownIds)->orderBy('id')->lockForUpdate()
                    ->get()->keyBy('id');
                if ($gowns->count() !== count($gownIds)) {
                    return null;
                }

                foreach ($gownIds as $gownId) {
                    if (! app(GownAvailability::class)->isAvailable(
                        (int) $gownId,
                        $data['date'],
                        $data['returnDate'],
                    )) {
                        return null;
                    }
                }

                $selectedGowns = collect($gownIds)->map(fn ($id) => $gowns->get($id));
                $firstGown = $selectedGowns->first();
                $reservation = Reservation::query()->create([
                    'user_id' => Auth::id(),
                    'service_type' => $data['type'],
                    'event_date' => $data['date'],
                    'gown_id' => $firstGown?->id,
                    'gown_name' => $firstGown?->name,
                    'contact_name' => trim($data['name']),
                    'contact_phone' => trim($data['phone']),
                    'payment_reference' => filled($data['payment_reference'] ?? null)
                        ? trim($data['payment_reference'])
                        : null,
                    'notes' => trim($data['notes'] ?? ''),
                    'status' => 'pending',
                    'source' => 'online',
                    'quoted_amount' => $selectedGowns->sum(fn (Gown $gown) => (float) $gown->rental_price),
                ]);

                foreach ($selectedGowns as $gown) {
                    $reservation->details()->create([
                        'gown_id' => $gown->id,
                        'gown_name' => $gown->name,
                        'unit_price' => $gown->rental_price,
                    ]);
                }
                if ($firstGown) {
                    Rental::query()->create([
                        'reservation_id' => $reservation->id,
                        'rental_price' => $reservation->quoted_amount,
                        'pickup_date' => $data['date'],
                        'due_date' => $data['returnDate'],
                    ]);
                }
                Gown::query()->whereIn('id', $gownIds)->update(['is_active' => false]);

                return $reservation;
            });
        } catch (QueryException $exception) {
            if ($data['type'] === 'Gown rental' && $exception->getCode() === '23000') {
                return response()->json([
                    'error' => 'One of the selected gowns is already reserved for this date.',
                ], 409);
            }

            throw $exception;
        }

        if (! $reservation) {
            return response()->json([
                'error' => 'One of the selected gowns is already reserved for this date.',
            ], 409);
        }

        $emailSent = app(ReservationStatusNotifier::class)->send($reservation);

        return response()->json([
            'id' => $reservation->id,
            'status' => $reservation->status,
            ...($emailSent === false ? [
                'email_warning' => 'Your request was saved, but we could not send the email update. Check the Gmail App Password in the mail settings.',
            ] : []),
        ], 201);
    }

    private function publicUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'email' => $user->email,
            'role' => $user->role,
            'email_verified' => $user->hasVerifiedEmail(),
        ];
    }
}
