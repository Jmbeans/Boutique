<?php

namespace App\Http\Controllers;

use App\Models\Gown;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\ServiceRequestReplyNotification;
use App\Services\EmailVerificationCodeService;
use App\Services\GownAvailability;
use App\Services\ReservationStatusNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class BackOfficeController extends Controller
{
    private const SERVICES = ['Gown rental', 'Custom-made gown', 'Alteration'];

    private const SILHOUETTES = [
        'ball',
        'mermaid',
        'aline',
        'Trumpet Gown',
        'Sheath Gown',
        'Column Gown',
        'Empire Waist Gown',
        'Fit-and-Flare Gown',
        'Tea-Length Gown',
        'High-Low Gown',
        'Princess Gown',
        'Drop-Waist Gown',
        'Basque-Waist Gown',
        'Asymmetrical Gown',
        'Wrap Gown',
        'Godet Gown',
        'Tiered Gown',
        'Peplum Gown',
        'Cocoon Gown',
        'Modified A-Line Gown',
    ];

    public function page()
    {
        return view('backoffice');
    }

    public function dashboard(): JsonResponse
    {
        $activeReservations = Reservation::query()->whereNotIn('status', ['cancelled', 'completed']);
        $balanceRows = Reservation::query()
            ->whereNotIn('status', ['cancelled'])
            ->withSum('payments', 'amount')
            ->get(['id', 'quoted_amount']);

        return response()->json([
            'metrics' => [
                'active_gowns' => Gown::query()->where('is_active', true)->count(),
                'pending_reservations' => (clone $activeReservations)->where('status', 'pending')->count(),
                'open_alterations' => (clone $activeReservations)
                    ->where('service_type', 'Alteration')
                    ->count(),
                'outstanding_balance' => round($balanceRows->sum(
                    fn (Reservation $reservation) => max(
                        0,
                        (float) $reservation->quoted_amount - (float) ($reservation->payments_sum_amount ?? 0)
                    )
                ), 2),
                'returns_due' => Rental::query()->whereNotNull('released_at')->whereNull('returned_at')
                    ->whereDate('due_date', '<=', now()->toDateString())->count(),
            ],
            'upcoming' => Reservation::query()
                ->with(['user:id,name,phone,email', 'rental', 'details:id,reservation_id,gown_name'])
                ->whereNotIn('status', ['cancelled', 'completed'])
                ->whereDate('event_date', '>=', now()->toDateString())
                ->orderBy('event_date')
                ->limit(8)
                ->get(),
            'recent_payments' => Payment::query()
                ->with(['reservation:id,contact_name', 'receivedBy:id,name'])
                ->orderByDesc('paid_at')
                ->limit(8)
                ->get(),
        ]);
    }

    public function gowns(): JsonResponse
    {
        $gowns = Gown::query()->orderBy('is_active', 'desc')->orderBy('name')->get()
            ->map(fn (Gown $gown) => $this->gownPayload($gown));

        return response()->json([
            'gowns' => $gowns,
        ]);
    }

    public function storeGown(Request $request): JsonResponse
    {
        $data = $this->validateGown($request);
        $image = $data['image'] ?? null;
        unset($data['image']);
        $gown = DB::transaction(function () use ($data, $image) {
            $lastGown = Gown::query()->orderByDesc('id')->lockForUpdate()->first();
            $id = ($lastGown?->id ?? -1) + 1;
            if ($id > 255) {
                throw ValidationException::withMessages([
                    'name' => 'The supported gown inventory limit has been reached.',
                ]);
            }

            if ($image) {
                $data['image_path'] = $this->storeGownPhoto($image);
            }

            return Gown::query()->create(['id' => $id, ...$data]);
        });

        return response()->json(['gown' => $this->gownPayload($gown)], 201);
    }

    public function updateGown(Request $request, Gown $gown): JsonResponse
    {
        $data = $this->validateGown($request);
        $image = $data['image'] ?? null;
        unset($data['image']);
        $oldImagePath = $gown->image_path;
        if ($image) {
            $data['image_path'] = $this->storeGownPhoto($image);
        }
        $gown->update($data);
        if ($image && $oldImagePath && Storage::disk('public')->exists($oldImagePath)
            && ! Storage::disk('public')->delete($oldImagePath)) {
            throw new RuntimeException('The previous gown photo could not be removed from storage.');
        }
        $gown = $gown->fresh();

        return response()->json(['gown' => $this->gownPayload($gown)]);
    }

    public function archiveGown(Gown $gown): JsonResponse
    {
        $gown->update(['is_active' => false]);

        return response()->json(['ok' => true, 'message' => 'Gown archived; reservation history was kept.']);
    }

    public function customers(): JsonResponse
    {
        return response()->json([
            'customers' => User::query()->where('role', 'customer')->orderBy('name')->get([
                'id', 'name', 'phone', 'email', 'is_active', 'has_login', 'created_at',
            ]),
        ]);
    }

    public function storeCustomer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'email' => ['nullable', 'email', 'max:254', Rule::unique('users', 'email')],
            'password' => ['nullable', 'string', 'min:8', 'max:1024'],
        ]);
        if (! empty($data['password']) && empty($data['email'])) {
            throw ValidationException::withMessages([
                'email' => 'An email address is required when creating a customer login.',
            ]);
        }
        $hasLogin = ! empty($data['email']) && ! empty($data['password']);
        $email = empty($data['email'])
            ? 'walk-in+'.Str::uuid().'@rm-boutique.invalid'
            : mb_strtolower(trim($data['email']));
        $password = $data['password'] ?? Str::random(64);
        $customer = User::query()->create([
            'name' => trim($data['name']),
            'phone' => trim($data['phone']),
            'email' => $email,
            'password_hash' => Hash::make($password),
            'role' => 'customer',
            'is_active' => true,
            'has_login' => $hasLogin,
        ]);
        if ($hasLogin) {
            try {
                app(EmailVerificationCodeService::class)->sendForUser($customer);
            } catch (TransportExceptionInterface $exception) {
                report($exception);

                return response()->json([
                    'error' => 'The customer was saved, but we could not send the verification code. Check the Gmail App Password in your mail settings.',
                ], 503);
            }
        }

        return response()->json(['customer' => $this->customerPayload($customer)], 201);
    }

    public function updateCustomer(Request $request, User $customer): JsonResponse
    {
        abort_unless($customer->role === 'customer', 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'email' => ['nullable', 'email', 'max:254', Rule::unique('users', 'email')->ignore($customer->id)],
            'is_active' => ['required', 'boolean'],
        ]);
        if (empty($data['email'])) {
            if ($customer->has_login) {
                throw ValidationException::withMessages(['email' => 'An email is required for a customer login.']);
            }
            unset($data['email']);
        } else {
            $data['email'] = mb_strtolower(trim($data['email']));
        }
        $emailChanged = $customer->has_login && $customer->email !== ($data['email'] ?? $customer->email);
        if ($emailChanged) {
            $data['email_verified_at'] = null;
        }
        $customer->update($data);
        if ($emailChanged) {
            try {
                app(EmailVerificationCodeService::class)->sendForUser($customer);
            } catch (TransportExceptionInterface $exception) {
                report($exception);

                return response()->json([
                    'error' => 'The customer was updated, but we could not send the verification code. Check the Gmail App Password in your mail settings.',
                ], 503);
            }
        }

        return response()->json(['customer' => $this->customerPayload($customer->fresh())]);
    }

    public function archiveCustomer(User $customer): JsonResponse
    {
        abort_unless($customer->role === 'customer', 404);
        $customer->update(['is_active' => false]);

        return response()->json(['ok' => true, 'message' => 'Customer access was disabled; records were kept.']);
    }

    public function reservations(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'])],
            'service' => ['nullable', Rule::in(self::SERVICES)],
        ]);
        $query = Reservation::query()->with([
            'user:id,name,phone,email',
            'rental',
            'details:id,reservation_id,gown_id,gown_name,unit_price',
            'payments:id,reservation_id,amount,payment_type,method,receipt_reference,paid_at',
        ])->withSum('payments', 'amount')->orderByDesc('created_at')->orderByDesc('id');
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (isset($data['service'])) {
            $query->where('service_type', $data['service']);
        }

        return response()->json(['reservations' => $query->limit(500)->get()]);
    }

    public function storeReservation(Request $request): JsonResponse
    {
        $data = $this->validateReservation($request);
        $customer = User::query()->where('role', 'customer')->where('is_active', true)->findOrFail($data['user_id']);

        $reservation = DB::transaction(function () use ($data, $customer) {
            $gowns = Gown::query()->whereIn('id', $data['gown_ids'])->orderBy('id')->lockForUpdate()
                ->get()->keyBy('id');
            if ($gowns->count() !== count($data['gown_ids'])) {
                abort(422, 'One or more selected gowns are no longer available.');
            }
            $selectedGowns = collect($data['gown_ids'])->map(fn ($id) => $gowns->get($id));
            foreach ($selectedGowns as $gown) {
                if (! $gown->is_active && ! in_array((int) $gown->id, $existingGownIds, true)) {
                    throw ValidationException::withMessages([
                        'gown_ids' => 'One or more selected gowns are no longer available.',
                    ]);
                }
                $end = $data['due_date'] ?? $data['event_date'];
                if (! app(GownAvailability::class)->isAvailable($gown->id, $data['event_date'], $end)) {
                    throw ValidationException::withMessages([
                        'gown_ids' => 'One or more selected gowns are not available for those dates.',
                    ]);
                }
            }
            $firstGown = $selectedGowns->first();

            $reservation = Reservation::query()->create([
                'user_id' => $customer->id,
                'service_type' => $data['service_type'],
                'event_date' => $data['event_date'],
                'gown_id' => $firstGown?->id,
                'gown_name' => $firstGown?->name,
                'contact_name' => $customer->name,
                'contact_phone' => $customer->phone,
                'notes' => $data['notes'] ?? '',
                'status' => $data['status'] ?? 'pending',
                'source' => 'walk-in',
                'quoted_amount' => $data['quoted_amount'] ?? $selectedGowns->sum(fn (Gown $gown) => (float) $gown->rental_price),
            ]);

            $this->syncReservationDetails($reservation, $selectedGowns);
            if ($firstGown) {
                Rental::query()->create([
                    'reservation_id' => $reservation->id,
                    'rental_price' => $reservation->quoted_amount,
                    'pickup_date' => $data['event_date'],
                    'due_date' => $data['due_date'] ?? $data['event_date'],
                ]);
                if (! in_array($reservation->status, ['cancelled', 'completed'], true)) {
                    Gown::query()->whereIn('id', $selectedGowns->pluck('id'))->update(['is_active' => false]);
                }
            }

            return $reservation;
        });
        $emailSent = app(ReservationStatusNotifier::class)->send($reservation);

        return response()->json([
            'reservation' => $reservation->load(['user', 'rental', 'details']),
            ...$this->emailWarning($emailSent),
        ], 201);
    }

    public function updateReservation(Request $request, Reservation $reservation): JsonResponse
    {
        $data = $this->validateReservation($request, $reservation);

        $result = DB::transaction(function () use ($data, $reservation) {
            $reservation = Reservation::query()->whereKey($reservation->id)->lockForUpdate()
                ->with(['details', 'rental'])
                ->firstOrFail();
            $previousStatus = $reservation->status;
            $customer = User::query()->where('role', 'customer')->where('is_active', true)->findOrFail($data['user_id']);
            $gowns = Gown::query()->whereIn('id', $data['gown_ids'])->orderBy('id')->lockForUpdate()
                ->get()->keyBy('id');
            if ($gowns->count() !== count($data['gown_ids'])) {
                abort(422, 'One or more selected gowns are no longer available.');
            }
            $selectedGowns = collect($data['gown_ids'])->map(fn ($id) => $gowns->get($id));
            $firstGown = $selectedGowns->first();
            $existingRental = $reservation->rental;
            $existingGownIds = $reservation->details->isNotEmpty()
                ? $reservation->details->pluck('gown_id')->map(fn ($id) => (int) $id)->all()
                : ($reservation->gown_id === null ? [] : [(int) $reservation->gown_id]);
            $newGownIds = $selectedGowns->pluck('id')->map(fn ($id) => (int) $id)->all();
            sort($existingGownIds);
            sort($newGownIds);

            $newDueDate = $data['due_date'] ?? $data['event_date'];
            if ($existingRental && ($existingRental->released_at || $existingRental->returned_at)
                && ($data['service_type'] !== 'Gown rental'
                    || $existingGownIds !== $newGownIds
                    || $reservation->event_date->toDateString() !== $data['event_date']
                    || $existingRental->due_date->toDateString() !== $newDueDate)) {
                throw ValidationException::withMessages([
                    'gown_ids' => 'A released or returned rental cannot be moved to another gown or date.',
                ]);
            }
            if ($existingRental?->released_at && ! $existingRental->returned_at
                && ($data['status'] === 'cancelled' || $existingRental->due_date->toDateString() !== $newDueDate)) {
                throw ValidationException::withMessages([
                    'status' => 'Return a released gown before cancelling or changing its return date.',
                ]);
            }

            foreach ($selectedGowns as $gown) {
                $end = $data['due_date'] ?? $data['event_date'];
                if (! app(GownAvailability::class)->isAvailable($gown->id, $data['event_date'], $end, $reservation->id)) {
                    throw ValidationException::withMessages([
                        'gown_ids' => 'One or more selected gowns are not available for those dates.',
                    ]);
                }
            }

            $quotedAmount = $data['quoted_amount'] ?? $selectedGowns->sum(fn (Gown $gown) => (float) $gown->rental_price);
            if ((float) $reservation->payments()->sum('amount') > (float) $quotedAmount) {
                throw ValidationException::withMessages([
                    'quoted_amount' => 'The agreed total cannot be lower than payments already recorded.',
                ]);
            }
            if ($data['service_type'] === 'Gown rental' && $data['status'] === 'completed'
                && ! $reservation->rental?->returned_at) {
                throw ValidationException::withMessages([
                    'status' => 'Record the gown return before completing a rental.',
                ]);
            }

            $reservation->update([
                'user_id' => $customer->id,
                'service_type' => $data['service_type'],
                'event_date' => $data['event_date'],
                'gown_id' => $firstGown?->id,
                'gown_name' => $firstGown?->name,
                'contact_name' => $customer->name,
                'contact_phone' => $customer->phone,
                'notes' => $data['notes'] ?? '',
                'status' => $data['status'],
                'quoted_amount' => $quotedAmount,
            ]);

            $this->syncReservationDetails($reservation, $selectedGowns);
            if ($firstGown) {
                Rental::query()->updateOrCreate(
                    ['reservation_id' => $reservation->id],
                    [
                        'rental_price' => $reservation->quoted_amount,
                        'pickup_date' => $data['event_date'],
                        'due_date' => $data['due_date'] ?? $data['event_date'],
                    ],
                );
            } else {
                Rental::query()->where('reservation_id', $reservation->id)->delete();
            }

            $this->syncGownAvailability($reservation, $existingGownIds, $newGownIds);

            return [
                'reservation' => $reservation,
                'status_changed' => $previousStatus !== $reservation->status,
            ];
        });
        $reservation = $result['reservation'];
        $emailSent = null;
        if ($result['status_changed']) {
            $emailSent = app(ReservationStatusNotifier::class)->send($reservation);
        }

        return response()->json([
            'reservation' => $reservation->fresh(['user', 'rental', 'details']),
            ...$this->emailWarning($emailSent),
        ]);
    }

    public function replyToServiceRequest(Request $request, Reservation $reservation): JsonResponse
    {
        abort_unless(
            in_array($reservation->service_type, ['Custom-made gown', 'Alteration'], true),
            404,
        );
        if (in_array($reservation->status, ['cancelled', 'completed'], true)) {
            return response()->json([
                'error' => 'Replies can only be sent for open service requests.',
            ], 422);
        }

        $data = $request->validate([
            'reply' => ['required', 'string', 'max:4000'],
        ]);
        $reservation->loadMissing('user');
        $customer = $reservation->user;
        if (! $customer || ! $customer->is_active || ! $customer->has_login || ! $customer->hasVerifiedEmail()) {
            return response()->json([
                'error' => 'The customer needs an active account with a verified email address to receive a reply.',
            ], 422);
        }

        $reply = trim($data['reply']);
        $approved = $reservation->status === 'pending';
        $reservation->update([
            'staff_reply' => $reply,
            'status' => $approved ? 'confirmed' : $reservation->status,
        ]);
        $reservation->load(['user', 'details', 'rental']);

        try {
            $customer->notify(new ServiceRequestReplyNotification($reservation, $reply, $approved));
            $emailSent = true;
        } catch (TransportExceptionInterface $exception) {
            report($exception);
            $emailSent = false;
        }

        return response()->json([
            'reservation' => $reservation->fresh(['user', 'details', 'rental']),
            'approved' => $approved,
            'message' => $approved
                ? 'The request was approved and the reply was sent.'
                : 'The reply was sent to the customer.',
            ...$this->emailWarning($emailSent),
        ]);
    }

    public function cancelReservation(Reservation $reservation): JsonResponse
    {
        DB::transaction(function () use ($reservation) {
            $reservation = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            abort_if($reservation->status === 'completed', 422, 'Completed reservations cannot be cancelled.');
            abort_if($reservation->rental?->released_at && ! $reservation->rental->returned_at, 422, 'Record the gown return before cancelling this reservation.');
            $reservation->update(['status' => 'cancelled']);
            $gownIds = $reservation->details()->pluck('gown_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            if ($gownIds === [] && $reservation->gown_id !== null) {
                $gownIds = [(int) $reservation->gown_id];
            }
            foreach ($gownIds as $gownId) {
                $this->reactivateGownIfUnused($gownId);
            }
        });

        return response()->json(['ok' => true, 'message' => 'Reservation cancelled; its audit and payment history was kept.']);
    }

    public function addPayment(Request $request, Reservation $reservation): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'payment_type' => ['required', Rule::in(['deposit', 'rental', 'alteration', 'custom', 'balance'])],
            'method' => ['required', Rule::in(['cash', 'ewallet', 'bank', 'card'])],
            'receipt_reference' => ['nullable', 'string', 'max:100'],
            'paid_at' => ['required', 'date'],
        ]);

        $payment = DB::transaction(function () use ($data, $reservation, $request) {
            $reservation = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($reservation->status === 'cancelled') {
                throw ValidationException::withMessages(['amount' => 'Payments cannot be added to a cancelled reservation.']);
            }
            $paid = (float) $reservation->payments()->sum('amount');
            $balance = (float) $reservation->quoted_amount - $paid;
            if ((float) $data['amount'] > $balance) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds the remaining quoted balance.']);
            }

            return $reservation->payments()->create([
                ...$data,
                'received_by' => $request->user()->id,
            ]);
        });

        return response()->json(['payment' => $payment], 201);
    }

    public function updatePayment(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'payment_type' => ['required', Rule::in(['deposit', 'rental', 'alteration', 'custom', 'balance'])],
            'method' => ['required', Rule::in(['cash', 'ewallet', 'bank', 'card'])],
            'receipt_reference' => ['nullable', 'string', 'max:100'],
            'paid_at' => ['required', 'date'],
        ]);

        $payment = DB::transaction(function () use ($data, $payment) {
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $reservation = Reservation::query()->whereKey($payment->reservation_id)->lockForUpdate()->firstOrFail();
            $otherPayments = (float) $reservation->payments()->whereKeyNot($payment->id)->sum('amount');
            if ((float) $data['amount'] + $otherPayments > (float) $reservation->quoted_amount) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds the remaining quoted balance.']);
            }
            $payment->update($data);

            return $payment;
        });

        return response()->json(['payment' => $payment->fresh()]);
    }

    public function deletePayment(Payment $payment): JsonResponse
    {
        $payment->delete();

        return response()->json(['ok' => true, 'message' => 'Payment record deleted.']);
    }

    public function releaseRental(Reservation $reservation): JsonResponse
    {
        $rental = DB::transaction(function () use ($reservation) {
            $reservation = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            abort_unless($reservation->service_type === 'Gown rental', 422, 'Only rental reservations can be released.');
            abort_if(in_array($reservation->status, ['cancelled', 'completed'], true), 422, 'This reservation cannot be released.');
            $rental = $reservation->rental;
            abort_unless($rental && ! $rental->returned_at && ! $rental->released_at, 422, 'This rental is not available for release.');
            $rental->update(['released_at' => now()]);
            $reservation->update(['status' => 'in_progress']);

            return $rental;
        });
        $emailSent = app(ReservationStatusNotifier::class)->send($reservation->fresh(['user', 'details', 'rental']));

        return response()->json([
            'ok' => true,
            'rental' => $rental->fresh(),
            ...$this->emailWarning($emailSent),
        ]);
    }

    public function returnRental(Request $request, Reservation $reservation): JsonResponse
    {
        $data = $request->validate([
            'return_condition' => ['required', Rule::in(['good', 'minor_damage', 'damaged'])],
            'return_notes' => ['nullable', 'string', 'max:2000'],
            'late_fee' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'returned_at' => ['nullable', 'date'],
        ]);
        $result = DB::transaction(function () use ($data, $reservation) {
            $reservation = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            abort_unless($reservation->service_type === 'Gown rental' && $reservation->rental, 422, 'Rental details were not found.');
            abort_unless($reservation->rental->released_at, 422, 'Record the gown release before recording its return.');
            abort_if($reservation->rental->returned_at, 422, 'This gown has already been returned.');
            $rental = $reservation->rental;
            $returnedAt = isset($data['returned_at']) ? Carbon::parse($data['returned_at']) : now();
            $lateDays = max(
                0,
                (int) $rental->due_date->copy()->startOfDay()->diffInDays($returnedAt->copy()->startOfDay(), false),
            );
            $automaticLateFee = round((float) $rental->rental_price * $lateDays / 100, 2);
            $totalLateFee = round($automaticLateFee + (float) ($data['late_fee'] ?? 0), 2);
            $rental->update([
                ...$data,
                'late_fee' => $totalLateFee,
                'returned_at' => $returnedAt,
            ]);
            if ($totalLateFee > 0) {
                $reservation->increment('quoted_amount', $totalLateFee);
            }
            $reservation->update(['status' => 'completed']);

            return [
                'rental' => $rental,
                'late_days' => $lateDays,
                'calculated_late_fee' => $automaticLateFee,
            ];
        });
        $emailSent = app(ReservationStatusNotifier::class)->send($reservation->fresh(['user', 'details', 'rental']));

        return response()->json([
            'ok' => true,
            'rental' => $result['rental']->fresh(),
            'late_days' => $result['late_days'],
            'calculated_late_fee' => $result['calculated_late_fee'],
            ...$this->emailWarning($emailSent),
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = $data['from'] ?? now()->startOfMonth()->toDateString();
        $to = $data['to'] ?? now()->toDateString();

        return response()->json([
            'period' => ['from' => $from, 'to' => $to],
            'transactions' => Reservation::query()->whereBetween('event_date', [$from, $to])->count(),
            'payments_received' => round((float) Payment::query()->whereBetween('paid_at', [
                $from.' 00:00:00', $to.' 23:59:59',
            ])->sum('amount'), 2),
            'services' => Reservation::query()
                ->whereBetween('event_date', [$from, $to])
                ->select('service_type', DB::raw('count(*) as total'))
                ->groupBy('service_type')
                ->get(),
            'daily_payments' => Payment::query()
                ->whereBetween('paid_at', [$from.' 00:00:00', $to.' 23:59:59'])
                ->select(DB::raw('DATE(paid_at) as day'), DB::raw('SUM(amount) as total'))
                ->groupBy('day')
                ->orderBy('day')
                ->get(),
        ]);
    }

    public function team(): JsonResponse
    {
        return response()->json([
            'users' => User::query()->whereIn('role', ['staff', 'admin'])->orderBy('role')->orderBy('name')
                ->get(['id', 'name', 'phone', 'email', 'role', 'is_active']),
        ]);
    }

    public function storeTeamMember(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:12', 'max:1024'],
            'role' => ['required', Rule::in(['staff', 'admin'])],
        ]);
        $data['email'] = mb_strtolower(trim($data['email']));
        $data['is_active'] = true;
        $data['has_login'] = true;
        $member = User::query()->create([
            ...$data,
            'password_hash' => Hash::make($data['password']),
        ]);

        return response()->json(['user' => $member->only('id', 'name', 'phone', 'email', 'role', 'is_active')], 201);
    }

    public function updateTeamMember(Request $request, User $member): JsonResponse
    {
        abort_unless(in_array($member->role, ['staff', 'admin'], true), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:7', 'max:30'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')->ignore($member->id)],
            'password' => ['nullable', 'string', 'min:12', 'max:1024'],
            'role' => ['required', Rule::in(['staff', 'admin'])],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['email'] = mb_strtolower(trim($data['email']));
        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            $data['password_hash'] = Hash::make($data['password']);
            unset($data['password']);
        }
        if ($member->is($request->user()) && ($data['role'] !== 'admin' || ! $data['is_active'])) {
            throw ValidationException::withMessages(['role' => 'You cannot remove your own active administrator access.']);
        }
        if ($member->role === 'admin' && ($data['role'] !== 'admin' || ! $data['is_active'])
            && User::query()->where('role', 'admin')->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages(['role' => 'At least one active administrator must remain.']);
        }

        $member->update($data);

        return response()->json(['user' => $member->fresh()->only('id', 'name', 'phone', 'email', 'role', 'is_active')]);
    }

    public function deactivateTeamMember(Request $request, User $member): JsonResponse
    {
        abort_unless(in_array($member->role, ['staff', 'admin'], true), 404);
        abort_if($member->is($request->user()), 422, 'You cannot deactivate your own account.');
        if ($member->role === 'admin' && User::query()->where('role', 'admin')->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages(['user' => 'At least one active administrator must remain.']);
        }
        $member->update(['is_active' => false]);

        return response()->json(['ok' => true]);
    }

    private function validateGown(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'category' => ['required', 'string', 'max:40'],
            'silhouette' => ['required', Rule::in(self::SILHOUETTES)],
            'size' => ['required', 'string', 'max:10'],
            'rental_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
    }

    private function storeGownPhoto(UploadedFile $image): string
    {
        $path = $image->store('gowns', 'public');
        if (! $path) {
            throw new RuntimeException('The gown photo could not be saved.');
        }

        return $path;
    }

    private function gownPayload(Gown $gown): array
    {
        $data = $gown->toArray();
        unset($data['color_name'], $data['color_hex']);
        $data['image_url'] = $gown->image_path
            ? rtrim(request()->getBaseUrl(), '/').'/storage/'.ltrim($gown->image_path, '/')
            : null;

        return $data;
    }

    private function validateReservation(Request $request, ?Reservation $reservation = null): array
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'customer')],
            'service_type' => ['required', Rule::in(self::SERVICES)],
            'event_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:event_date'],
            'gown_id' => [
                'nullable',
                'integer',
                Rule::exists('gowns', 'id'),
            ],
            'gown_ids' => ['nullable', 'array', 'max:20'],
            'gown_ids.*' => ['required', 'integer', 'distinct', Rule::exists('gowns', 'id')],
            'quoted_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'status' => ['required', Rule::in(['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'])],
        ]);
        $gownIds = $data['gown_ids'] ?? (isset($data['gown_id']) ? [(int) $data['gown_id']] : []);
        if ($data['service_type'] === 'Gown rental' && $gownIds === []) {
            throw ValidationException::withMessages(['gown_ids' => 'Choose at least one gown for a rental.']);
        }
        if ($data['service_type'] !== 'Gown rental') {
            $gownIds = [];
            $data['gown_id'] = null;
            $data['due_date'] = null;
        } elseif ($data['status'] === 'in_progress' && ! $reservation?->rental?->released_at) {
            throw ValidationException::withMessages([
                'status' => 'Release the gown before marking a rental in progress.',
            ]);
        } elseif ($data['status'] === 'completed' && ! $reservation?->rental?->returned_at) {
            throw ValidationException::withMessages([
                'status' => 'Record the gown return before completing a rental.',
            ]);
        }
        $data['gown_ids'] = $gownIds;

        return $data;
    }

    private function syncGownAvailability(Reservation $reservation, array $existingGownIds, array $newGownIds): void
    {
        $isReserved = $reservation->service_type === 'Gown rental'
            && ! in_array($reservation->status, ['cancelled', 'completed'], true);

        if ($isReserved) {
            Gown::query()->whereIn('id', $newGownIds)->update(['is_active' => false]);
        }

        foreach (array_diff($existingGownIds, $newGownIds) as $removedGownId) {
            $this->reactivateGownIfUnused((int) $removedGownId);
        }

        if (! $isReserved) {
            foreach (array_unique([...$existingGownIds, ...$newGownIds]) as $gownId) {
                $this->reactivateGownIfUnused((int) $gownId);
            }
        }
    }

    private function reactivateGownIfUnused(int $gownId): void
    {
        $hasActiveReservation = Reservation::query()
            ->where('service_type', 'Gown rental')
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->where(function ($query) use ($gownId) {
                $query->whereHas('details', fn ($details) => $details->where('gown_id', $gownId))
                    ->orWhere(function ($withoutDetails) use ($gownId) {
                        $withoutDetails->whereDoesntHave('details')->where('gown_id', $gownId);
                    });
            })
            ->exists();

        if (! $hasActiveReservation) {
            Gown::query()->whereKey($gownId)->update(['is_active' => true]);
        }
    }

    private function syncReservationDetails(Reservation $reservation, $gowns): void
    {
        $existingIds = $reservation->details()->pluck('gown_id')->map(fn ($id) => (int) $id)->all();
        $newIds = $gowns->pluck('id')->map(fn ($id) => (int) $id)->all();
        sort($existingIds);
        sort($newIds);

        if ($existingIds !== $newIds) {
            $reservation->details()->delete();
        }

        foreach ($gowns as $gown) {
            $reservation->details()->updateOrCreate(
                ['gown_id' => $gown->id],
                ['gown_name' => $gown->name, 'unit_price' => $gown->rental_price],
            );
        }
    }

    private function emailWarning(?bool $sent): array
    {
        return $sent === false ? [
            'email_warning' => 'The change was saved, but we could not send the email update. Check the Gmail App Password in the mail settings.',
        ] : [];
    }

    private function customerPayload(User $customer): array
    {
        return $customer->only('id', 'name', 'phone', 'email', 'is_active', 'has_login', 'created_at');
    }
}
