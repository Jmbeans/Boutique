<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\EmailVerificationCodeNotification;
use App\Notifications\ReservationStatusNotification;
use App\Notifications\ServiceRequestReplyNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class BoutiqueFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_boutique_and_auth_pages_render(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('The collection')
            ->assertSee('id="mainNavigation"', false)
            ->assertSee('id="mobileMenuToggle"', false)
            ->assertSee('aria-controls="mainNavigation"', false)
            ->assertSee('name="backoffice-url"', false)
            ->assertSee(route('backoffice'), false)
            ->assertSee('id="gownPreviewDialog"', false)
            ->assertSee('id="gownPreviewImage"', false)
            ->assertDontSee('Choose any password you want')
            ->assertDontSee('Private styling')
            ->assertDontSee('id="form"', false);
        $this->get(route('reservations.create'))
            ->assertOk()
            ->assertSee('Reserve a gown')
            ->assertSee('id="reservationForm"', false)
            ->assertDontSee('Reservation reference:')
            ->assertDontSee('Save your reference number')
            ->assertSee('GCash transaction reference')
            ->assertSee('id="paymentReference"', false)
            ->assertSee('id="reservationNotes" rows="8"', false)
            ->assertSee('aria-label="RM Boutique GCash QR code"', false);
        $this->get('/auth')
            ->assertOk()
            ->assertSee('Welcome back')
            ->assertSee('Verify email and create account')
            ->assertSee('aria-controls="loginPassword"', false)
            ->assertSee('aria-controls="registerPassword"', false)
            ->assertSee('id="registerPasswordConfirmation"', false)
            ->assertSee('aria-controls="registerPasswordConfirmation"', false)
            ->assertSee('input.type = visible ? "text" : "password"', false);
    }

    public function test_stylesheet_uses_forwarded_https_scheme(): void
    {
        $this->withHeader('X-Forwarded-Proto', 'https')
            ->get('/')
            ->assertOk()
            ->assertSee('<link rel="stylesheet" href="https://localhost/styles.css"', false);
    }

    public function test_password_reset_email_link_opens_reset_form_and_updates_password(): void
    {
        Notification::fake();
        $user = $this->makeUser('customer', 'reset-customer@example.com');

        $response = $this->postJson('/api/password/forgot', [
            'email' => strtoupper($user->email),
        ])->assertOk()
            ->assertJsonPath('message', 'If an active account exists for that email, a password reset link has been sent.');

        $token = null;
        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            function (ResetPassword $notification) use (&$token): bool {
                $token = $notification->token;

                return true;
            },
        );
        $this->assertNotNull($token);

        $this->get(route('password.reset', [
            'token' => $token,
            'email' => $user->email,
        ]))->assertOk()
            ->assertSee('Choose a new password')
            ->assertSee('name="password_confirmation"', false)
            ->assertSee('aria-controls="newPassword"', false)
            ->assertSee('aria-controls="confirmPassword"', false);

        $this->postJson('/api/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-customer-password',
            'password_confirmation' => 'new-customer-password',
        ])->assertOk()
            ->assertJsonPath('message', 'Your password has been updated. You can now sign in.');

        $this->assertTrue(Hash::check('new-customer-password', $user->fresh()->password_hash));
        $this->get(route('auth', [
            'password_reset' => 1,
            'email' => $user->email,
        ]))->assertOk()
            ->assertSee('id="loginForm"', false)
            ->assertSee('password_reset', false);
        $this->postJson('/api/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'another-customer-password',
            'password_confirmation' => 'another-customer-password',
        ])->assertUnprocessable();
    }

    public function test_password_reset_request_does_not_disclose_unknown_emails(): void
    {
        Notification::fake();

        $this->postJson('/api/password/forgot', [
            'email' => 'missing@example.com',
        ])->assertOk()
            ->assertJsonPath('message', 'If an active account exists for that email, a password reset link has been sent.');

        Notification::assertNothingSent();
    }

    public function test_custom_tailoring_and_alterations_have_request_pages(): void
    {
        $this->get(route('services.tailoring'))
            ->assertOk()
            ->assertSee('Request custom tailoring')
            ->assertSee('value="Custom-made gown"', false)
            ->assertSee('id="requestForm"', false)
            ->assertSee('id="requestPaymentReference"', false)
            ->assertSee('id="requestNotes"', false)
            ->assertSee('rows="8"', false)
            ->assertDontSee('Save your reference number')
            ->assertSee('aria-label="RM Boutique GCash QR code"', false)
            ->assertSeeInOrder([
                'class="service-copy"',
                'id="gcashTitle"',
                'class="service-form-panel"',
            ], false);

        $this->get(route('services.alterations'))
            ->assertOk()
            ->assertSee('Book alterations')
            ->assertSee('value="Alteration"', false)
            ->assertSee('id="requestForm"', false)
            ->assertSee('id="requestPaymentReference"', false)
            ->assertSee('id="requestNotes"', false)
            ->assertSee('rows="8"', false)
            ->assertDontSee('Save your reference number')
            ->assertSee('aria-label="RM Boutique GCash QR code"', false)
            ->assertSeeInOrder([
                'class="service-copy"',
                'id="gcashTitle"',
                'class="service-form-panel"',
            ], false);
    }

    public function test_tailoring_and_alteration_requests_save_gcash_references(): void
    {
        Notification::fake();
        $customer = $this->makeUser('customer', 'service-payment-reference@example.com');
        $customer->markEmailAsVerified();
        $this->actingAs($customer);

        foreach ([
            ['Custom-made gown', 'TAILOR123'],
            ['Alteration', 'ALTER123'],
        ] as [$serviceType, $paymentReference]) {
            $this->postJson('/api/reservations', [
                'type' => $serviceType,
                'date' => now()->addDays(10)->toDateString(),
                'name' => $customer->name,
                'phone' => $customer->phone,
                'payment_reference' => $paymentReference,
                'notes' => '',
            ])->assertCreated();

            $this->assertDatabaseHas('reservations', [
                'user_id' => $customer->id,
                'service_type' => $serviceType,
                'payment_reference' => $paymentReference,
            ]);
        }
    }

    public function test_staff_can_reply_and_approve_only_alteration_and_tailoring_requests(): void
    {
        Notification::fake();
        $staff = $this->makeUser('staff', 'service-reply-staff@example.com');
        $customer = $this->makeUser('customer', 'service-reply-customer@example.com');
        $customer->markEmailAsVerified();
        $this->actingAs($staff);
        $replies = [];

        foreach (['Custom-made gown', 'Alteration'] as $serviceType) {
            $reservation = $this->postJson('/api/management/reservations', [
                'user_id' => $customer->id,
                'service_type' => $serviceType,
                'event_date' => now()->addDays(30)->toDateString(),
                'quoted_amount' => 1000,
                'status' => 'pending',
                'notes' => 'Customer service request.',
            ])->assertCreated()->json('reservation');
            $reply = 'We have reviewed your '.$serviceType.' request.';
            $replies[] = $reply;

            $this->postJson('/api/management/reservations/'.$reservation['id'].'/reply', [
                'reply' => $reply,
            ])->assertOk()
                ->assertJsonPath('approved', true)
                ->assertJsonPath('reservation.status', 'confirmed')
                ->assertJsonPath('reservation.staff_reply', $reply);

            $this->assertDatabaseHas('reservations', [
                'id' => $reservation['id'],
                'status' => 'confirmed',
                'staff_reply' => $reply,
            ]);
            Notification::assertSentTo(
                $customer,
                ServiceRequestReplyNotification::class,
                fn (ServiceRequestReplyNotification $notification) => $notification->reservation->id === $reservation['id']
                    && $notification->reply === $reply
                    && $notification->approved,
            );
        }

        $this->actingAs($customer)
            ->getJson('/api/reservations')
            ->assertOk()
            ->assertJsonFragment(['staff_reply' => $replies[0]])
            ->assertJsonFragment(['staff_reply' => $replies[1]]);

        $this->actingAs($staff);
        $rental = $this->postJson('/api/management/reservations', [
            'user_id' => $customer->id,
            'service_type' => 'Gown rental',
            'event_date' => now()->addDays(40)->toDateString(),
            'due_date' => now()->addDays(42)->toDateString(),
            'gown_ids' => [0],
            'quoted_amount' => 1000,
            'status' => 'pending',
        ])->assertCreated()->json('reservation');

        $this->postJson('/api/management/reservations/'.$rental['id'].'/reply', [
            'reply' => 'This route is only for service requests.',
        ])->assertNotFound();
    }

    public function test_staff_and_admin_can_open_staff_workspace_from_account_page(): void
    {
        foreach (['staff', 'admin'] as $role) {
            $user = $this->makeUser($role, $role.'-account@example.com');
            $this->actingAs($user)
                ->get('/account')
                ->assertOk()
                ->assertSee('Staff workspace')
                ->assertSee(route('backoffice'));
        }

        $customer = $this->makeUser('customer', 'customer-account@example.com');
        $this->actingAs($customer)
            ->get('/account')
            ->assertOk()
            ->assertDontSee('Staff workspace')
            ->assertDontSee(route('backoffice'));
    }

    public function test_registration_and_rental_reservation_flow(): void
    {
        Notification::fake();
        $account = [
            'name' => 'Taylor Customer',
            'phone' => '09123456789',
            'email' => 'Taylor@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];

        $mismatchedAccount = $account;
        $mismatchedAccount['password_confirmation'] = 'different-password';
        $this->postJson('/api/register', $mismatchedAccount)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        Notification::assertNothingSent();

        $this->postJson('/api/register', $account)->assertAccepted()
            ->assertJsonPath('email', 'taylor@example.com');
        $this->assertDatabaseMissing('users', ['email' => 'taylor@example.com']);
        $code = null;
        Notification::assertSentOnDemand(
            EmailVerificationCodeNotification::class,
            function (EmailVerificationCodeNotification $notification) use (&$code): bool {
                $code = $notification->code;

                return true;
            },
        );
        $this->assertNotNull($code);
        $wrongCode = $code === '999999'
            ? '000000'
            : str_pad((string) ((int) $code + 1), 6, '0', STR_PAD_LEFT);
        $this->postJson('/api/register/verify', [
            'email' => $account['email'],
            'code' => $wrongCode,
        ])->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['email' => 'taylor@example.com']);

        $this->postJson('/api/register/verify', [
            'email' => $account['email'],
            'code' => $code,
        ])->assertCreated()
            ->assertJsonPath('user.email', 'taylor@example.com')
            ->assertJsonPath('user.email_verified', true);
        $customer = User::query()->where('email', 'taylor@example.com')->firstOrFail();
        $this->assertTrue($customer->hasVerifiedEmail());

        $this->postJson('/api/logout')->assertOk();
        $this->postJson('/api/login', [
            'email' => $account['email'],
            'password' => $account['password'],
        ])->assertOk()->assertJsonPath('user.name', 'Taylor Customer');
        $this->postJson('/api/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('email_verified', true);

        $this->postJson('/api/reservations', [
            'type' => 'Private styling',
            'date' => now()->addDays(10)->toDateString(),
            'name' => 'Taylor Customer',
            'phone' => '09123456789',
            'notes' => '',
        ])->assertUnprocessable();

        $this->postJson('/api/register', $account)
            ->assertConflict()
            ->assertJsonPath('error', 'An account already exists with this email. Sign in to request a verification code.');

        $reservation = [
            'type' => 'Gown rental',
            'date' => now()->addDays(10)->toDateString(),
            'returnDate' => now()->addDays(12)->toDateString(),
            'name' => 'Taylor Customer',
            'phone' => '09123456789',
            'payment_reference' => 'GCASH123456789',
            'gownIds' => [0, 1],
            'notes' => '',
        ];

        $this->postJson('/api/reservations', [
            ...$reservation,
            'returnDate' => now()->addDays(9)->toDateString(),
        ])->assertUnprocessable();

        $createdReservation = $this->postJson('/api/reservations', $reservation)
            ->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->json();
        Notification::assertSentTo(
            $customer,
            ReservationStatusNotification::class,
            fn (ReservationStatusNotification $notification) => $notification->reservation->status === 'pending',
        );
        $this->assertDatabaseCount('reservation_details', 2);
        $this->assertDatabaseHas('rentals', [
            'reservation_id' => $createdReservation['id'],
            'due_date' => $reservation['returnDate'],
        ]);
        $this->getJson('/api/availability?gownId=0&date='.$reservation['returnDate'])
            ->assertOk()
            ->assertJsonPath('available', false);
        $this->getJson('/api/reservations')
            ->assertOk()
            ->assertJsonFragment(['gown_name' => 'Marisol'])
            ->assertJsonFragment(['gown_name' => 'Celestine'])
            ->assertJsonPath('reservations.0.payment_reference', 'GCASH123456789');
        $this->getJson('/api/gowns')
            ->assertOk()
            ->assertJsonMissing(['name' => 'Marisol'])
            ->assertJsonMissing(['name' => 'Celestine']);

        $this->postJson('/api/reservations', $reservation)
            ->assertConflict()
            ->assertJsonPath('error', 'One of the selected gowns is already reserved for this date.');

        $staff = $this->makeUser('staff', 'reference-review-staff@example.com');
        $this->actingAs($staff)
            ->getJson('/api/management/reservations')
            ->assertOk()
            ->assertJsonFragment(['payment_reference' => 'GCASH123456789'])
            ->assertJsonPath('reservations.0.rental.due_date', $reservation['returnDate']);
    }

    public function test_back_office_access_and_database_driven_gown_crud(): void
    {
        $customer = $this->makeUser('customer', 'customer@example.com');
        $this->actingAs($customer)
            ->get('/staff')
            ->assertForbidden();
        $this->getJson('/api/management/gowns')->assertForbidden();

        $staff = $this->makeUser('staff', 'staff@example.com');
        $this->actingAs($staff)
            ->postJson('/api/management/gowns', [
                'name' => 'Restricted gown',
                'category' => 'Evening',
                'silhouette' => 'ball',
                'size' => 'M',
                'rental_price' => 2500,
                'is_active' => true,
            ])
            ->assertForbidden();
        $this->getJson('/api/management/team')->assertForbidden();

        $admin = $this->makeUser('admin', 'admin@example.com');
        $this->actingAs($admin)
            ->get('/staff')
            ->assertOk()
            ->assertSee('Staff workspace');

        Storage::fake('public');
        $gown = $this->post('/api/management/gowns', [
            'name' => 'New studio gown',
            'category' => 'Evening',
            'silhouette' => 'mermaid',
            'size' => 'M',
            'rental_price' => 2500,
            'is_active' => true,
            'image' => $this->fakeGownPhoto('studio-gown.png'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('gown');
        $this->assertSame(12, $gown['id']);
        Storage::disk('public')->assertExists($gown['image_path']);

        $this->getJson('/api/gowns')
            ->assertOk()
            ->assertJsonFragment(['name' => 'New studio gown'])
            ->assertJsonFragment(['image_url' => '/storage/'.$gown['image_path']])
            ->assertJsonMissingPath('gowns.0.cname')
            ->assertJsonMissingPath('gowns.0.col');

        $oldImagePath = $gown['image_path'];
        $updatedGown = $this->post('/api/management/gowns/'.$gown['id'], [
            '_method' => 'PUT',
            'category' => 'Evening',
            'silhouette' => 'Modified A-Line Gown',
            'size' => 'M',
            'rental_price' => 2500,
            'is_active' => true,
            'name' => 'Updated studio gown',
            'image' => $this->fakeGownPhoto('studio-gown-updated.png'),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('gown.name', 'Updated studio gown')
            ->assertJsonPath('gown.silhouette', 'Modified A-Line Gown')
            ->json('gown');
        Storage::disk('public')->assertMissing($oldImagePath);
        Storage::disk('public')->assertExists($updatedGown['image_path']);

        $this->deleteJson('/api/management/gowns/'.$gown['id'])
            ->assertOk();
        $this->getJson('/api/gowns')
            ->assertOk()
            ->assertJsonMissing(['name' => 'Updated studio gown']);
    }

    public function test_staff_can_track_rental_payments_returns_and_date_availability(): void
    {
        Notification::fake();
        $customer = $this->makeUser('customer', 'rental-customer@example.com');
        $customer->markEmailAsVerified();
        $staff = $this->makeUser('staff', 'rental-staff@example.com');
        $eventDate = now()->addDays(15)->toDateString();
        $dueDate = now()->addDays(18)->toDateString();

        $this->actingAs($staff);
        $reservation = $this->postJson('/api/management/reservations', [
            'user_id' => $customer->id,
            'service_type' => 'Gown rental',
            'event_date' => $eventDate,
            'due_date' => $dueDate,
            'gown_ids' => [0, 1],
            'quoted_amount' => 1000,
            'status' => 'confirmed',
            'notes' => '',
        ])->assertCreated()->json('reservation');
        $this->assertDatabaseCount('reservation_details', 2);

        $this->getJson('/api/availability?gownId=0&date='.$eventDate)
            ->assertOk()
            ->assertJsonPath('available', false);
        $this->getJson('/api/availability?gownId=0&date='.now()->addDays(17)->toDateString())
            ->assertOk()
            ->assertJsonPath('available', false);
        $this->getJson('/api/availability?gownId=1&date='.$eventDate)
            ->assertOk()
            ->assertJsonPath('available', false);

        $this->postJson('/api/management/reservations/'.$reservation['id'].'/payments', [
            'amount' => 300,
            'payment_type' => 'deposit',
            'method' => 'cash',
            'receipt_reference' => 'RCPT-100',
            'paid_at' => now()->toDateTimeString(),
        ])->assertCreated();

        $this->postJson('/api/management/reservations/'.$reservation['id'].'/payments', [
            'amount' => 800,
            'payment_type' => 'balance',
            'method' => 'cash',
            'paid_at' => now()->toDateTimeString(),
        ])->assertUnprocessable();

        $this->postJson('/api/management/reservations/'.$reservation['id'].'/payments', [
            'amount' => 700,
            'payment_type' => 'balance',
            'method' => 'cash',
            'receipt_reference' => 'RCPT-101',
            'paid_at' => now()->toDateTimeString(),
        ])->assertCreated();

        $this->postJson('/api/management/reservations/'.$reservation['id'].'/release', [])
            ->assertOk();
        Notification::assertSentTo(
            $customer,
            ReservationStatusNotification::class,
            fn (ReservationStatusNotification $notification) => $notification->reservation->status === 'in_progress',
        );
        $this->deleteJson('/api/management/reservations/'.$reservation['id'])
            ->assertUnprocessable();
        $this->postJson('/api/management/reservations/'.$reservation['id'].'/return', [
            'return_condition' => 'good',
            'return_notes' => 'Returned in good condition.',
            'late_fee' => 50,
        ])->assertOk();
        Notification::assertSentTo(
            $customer,
            ReservationStatusNotification::class,
            fn (ReservationStatusNotification $notification) => $notification->reservation->status === 'completed',
        );

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation['id'],
            'status' => 'completed',
            'quoted_amount' => 1050,
        ]);
        $this->getJson('/api/availability?gownId=0&date='.$eventDate)
            ->assertOk()
            ->assertJsonPath('available', false);
        $this->getJson('/api/availability?gownId=1&date='.$eventDate)
            ->assertOk()
            ->assertJsonPath('available', false);
        $this->getJson('/api/gowns')
            ->assertOk()
            ->assertJsonMissing(['name' => 'Marisol'])
            ->assertJsonMissing(['name' => 'Celestine']);

        $manualAdmin = $this->makeUser('admin', 'manual-availability-admin@example.com');
        $this->actingAs($manualAdmin);
        $this->putJson('/api/management/gowns/0', [
            'name' => 'Marisol',
            'category' => 'Wedding',
            'silhouette' => 'ball',
            'size' => 'M',
            'rental_price' => 6500,
            'is_active' => true,
        ])->assertOk();
        $this->putJson('/api/management/gowns/1', [
            'name' => 'Celestine',
            'category' => 'Wedding',
            'silhouette' => 'mermaid',
            'size' => 'S',
            'rental_price' => 6000,
            'is_active' => true,
        ])->assertOk();
        $this->getJson('/api/availability?gownId=0&date='.$eventDate)
            ->assertOk()
            ->assertJsonPath('available', true);
        $this->getJson('/api/gowns')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Marisol'])
            ->assertJsonFragment(['name' => 'Celestine']);
        $this->postJson('/api/management/reservations', [
            'user_id' => $customer->id,
            'service_type' => 'Gown rental',
            'event_date' => $eventDate,
            'due_date' => $dueDate,
            'gown_id' => 0,
            'quoted_amount' => 1000,
            'status' => 'confirmed',
        ])->assertCreated();
        $this->actingAs($staff);
        $this->getJson('/api/management/reports')->assertForbidden();

        $admin = $this->makeUser('admin', 'rental-admin@example.com');
        $this->actingAs($admin)
            ->getJson('/api/management/reports')
            ->assertOk()
            ->assertJsonPath('payments_received', 1000);
    }

    public function test_late_rental_return_adds_one_percent_of_rental_price_per_day(): void
    {
        $customer = $this->makeUser('customer', 'late-return-customer@example.com');
        $staff = $this->makeUser('staff', 'late-return-staff@example.com');
        $eventDate = now()->subDays(6)->toDateString();
        $dueDate = now()->subDays(4)->toDateString();
        $returnedAt = now()->subDay()->setTime(12, 0)->toDateTimeString();

        $this->actingAs($staff);
        $reservation = $this->postJson('/api/management/reservations', [
            'user_id' => $customer->id,
            'service_type' => 'Gown rental',
            'event_date' => $eventDate,
            'due_date' => $dueDate,
            'gown_ids' => [0],
            'quoted_amount' => 2000,
            'status' => 'confirmed',
            'notes' => '',
        ])->assertCreated()->json('reservation');

        $this->postJson('/api/management/reservations/'.$reservation['id'].'/release', [])
            ->assertOk();
        $this->postJson('/api/management/reservations/'.$reservation['id'].'/return', [
            'return_condition' => 'good',
            'returned_at' => $returnedAt,
        ])->assertOk()
            ->assertJsonPath('late_days', 3)
            ->assertJsonPath('calculated_late_fee', 60);

        $this->assertDatabaseHas('rentals', [
            'reservation_id' => $reservation['id'],
            'late_fee' => 60,
        ]);
        $this->assertDatabaseHas('reservations', [
            'id' => $reservation['id'],
            'quoted_amount' => 2060,
            'status' => 'completed',
        ]);
    }

    public function test_admin_can_manage_customer_and_staff_accounts_without_self_lockout(): void
    {
        Notification::fake();
        $admin = $this->makeUser('admin', 'account-admin@example.com');
        $this->actingAs($admin);

        $customer = $this->postJson('/api/management/customers', [
            'name' => 'Walk-in Customer',
            'phone' => '09123456789',
            'email' => 'walkin@example.com',
            'password' => 'customer-password',
        ])->assertCreated()->json('customer');
        $this->assertDatabaseHas('users', ['id' => $customer['id'], 'role' => 'customer']);

        $walkIn = $this->postJson('/api/management/customers', [
            'name' => 'Walk-in Profile',
            'phone' => '09123456780',
            'email' => 'walkin-profile@example.com',
        ])->assertCreated()->json('customer');
        $this->assertDatabaseHas('users', ['id' => $walkIn['id'], 'has_login' => false]);
        $this->postJson('/api/register', [
            'name' => 'Walk-in Profile',
            'phone' => '09123456780',
            'email' => 'walkin-profile@example.com',
            'password' => 'customer-password',
            'password_confirmation' => 'customer-password',
        ])->assertAccepted();
        $this->assertDatabaseHas('users', [
            'id' => $walkIn['id'],
            'has_login' => false,
        ]);
        $code = null;
        Notification::assertSentOnDemand(
            EmailVerificationCodeNotification::class,
            function (EmailVerificationCodeNotification $notification) use (&$code): bool {
                $code = $notification->code;

                return true;
            },
        );
        $this->postJson('/api/register/verify', [
            'email' => 'walkin-profile@example.com',
            'code' => $code,
        ])->assertCreated()->assertJsonPath('user.email', 'walkin-profile@example.com');
        $this->assertDatabaseHas('users', [
            'id' => $walkIn['id'],
            'has_login' => true,
        ]);
        $this->actingAs($admin);

        $this->putJson('/api/management/customers/'.$customer['id'], [
            'name' => 'Updated Customer',
            'phone' => '09987654321',
            'email' => 'walkin@example.com',
            'is_active' => true,
        ])->assertOk()->assertJsonPath('customer.name', 'Updated Customer');

        $this->deleteJson('/api/management/customers/'.$customer['id'])->assertOk();
        $this->postJson('/api/login', [
            'email' => 'walkin@example.com',
            'password' => 'customer-password',
        ])->assertUnauthorized();

        $staff = $this->postJson('/api/management/team', [
            'name' => 'Boutique Staff',
            'phone' => '09123456780',
            'email' => 'boutique-staff@example.com',
            'password' => 'staff-initial-password',
            'role' => 'staff',
        ])->assertCreated()->json('user');
        $this->assertSame('staff', $staff['role']);

        $this->putJson('/api/management/team/'.$admin->id, [
            'name' => $admin->name,
            'phone' => $admin->phone,
            'email' => $admin->email,
            'role' => 'staff',
            'is_active' => true,
        ])->assertUnprocessable();
        $this->getJson('/api/management/team')->assertOk();
    }

    public function test_changing_a_customer_login_email_requires_reverification(): void
    {
        Notification::fake();
        $admin = $this->makeUser('admin', 'email-change-admin@example.com');
        $customer = $this->makeUser('customer', 'email-change-customer@example.com');
        $customer->markEmailAsVerified();

        $this->actingAs($admin)
            ->putJson('/api/management/customers/'.$customer->id, [
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => 'new-customer-email@example.com',
                'is_active' => true,
            ])
            ->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'email' => 'new-customer-email@example.com',
            'email_verified_at' => null,
        ]);
        Notification::assertSentTo($customer->fresh(), EmailVerificationCodeNotification::class);
    }

    public function test_unverified_customer_can_verify_with_a_code_before_reserving(): void
    {
        Notification::fake();
        $customer = $this->makeUser('customer', 'code-customer@example.com');
        $this->actingAs($customer);

        $response = $this->postJson('/api/email/verification-notification');
        $this->assertSame(200, $response->status(), $response->getContent());
        $response->assertJsonPath('email_verified', false);
        $code = null;
        Notification::assertSentTo(
            $customer,
            EmailVerificationCodeNotification::class,
            function (EmailVerificationCodeNotification $notification) use (&$code): bool {
                $code = $notification->code;

                return true;
            },
        );
        $this->postJson('/api/email/verify-code', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('email_verified', true);
        $this->assertTrue($customer->fresh()->hasVerifiedEmail());
    }

    public function test_registration_does_not_create_an_account_when_code_delivery_fails(): void
    {
        Notification::shouldReceive('send')
            ->once()
            ->with(
                \Mockery::type(AnonymousNotifiable::class),
                \Mockery::type(EmailVerificationCodeNotification::class),
            )
            ->andThrow(new TransportException('SMTP AUTH SECRET'));

        $response = $this->postJson('/api/register', [
            'name' => 'Email Failure Customer',
            'phone' => '09123456789',
            'email' => 'smtp-failure@example.com',
            'password' => 'customer-password',
            'password_confirmation' => 'customer-password',
        ])->assertServiceUnavailable()
            ->assertJsonPath('error', 'We could not send the verification code. Check the Gmail App Password in your mail settings, then try again.');

        $response->assertDontSee('SMTP AUTH SECRET');
        $this->assertDatabaseMissing('users', ['email' => 'smtp-failure@example.com']);
    }

    public function test_registration_code_is_invalidated_after_five_incorrect_attempts(): void
    {
        Notification::fake();
        $account = [
            'name' => 'Limited Attempts Customer',
            'phone' => '09123456789',
            'email' => 'limited-attempts@example.com',
            'password' => 'customer-password',
            'password_confirmation' => 'customer-password',
        ];
        $this->postJson('/api/register', $account)->assertAccepted();

        $code = null;
        Notification::assertSentOnDemand(
            EmailVerificationCodeNotification::class,
            function (EmailVerificationCodeNotification $notification) use (&$code): bool {
                $code = $notification->code;

                return true;
            },
        );
        $wrongCode = $code === '000000' ? '000001' : '000000';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/register/verify', [
                'email' => $account['email'],
                'code' => $wrongCode,
            ])->assertUnprocessable();
        }

        $this->postJson('/api/register/verify', [
            'email' => $account['email'],
            'code' => $code,
        ])->assertUnprocessable();
        $this->assertDatabaseMissing('users', ['email' => $account['email']]);
    }

    public function test_status_email_failure_is_reported_without_exposing_smtp_details(): void
    {
        $customer = $this->makeUser('customer', 'status-email-failure@example.com');
        $customer->markEmailAsVerified();
        Notification::shouldReceive('send')
            ->once()
            ->andThrow(new TransportException('SMTP AUTH SECRET'));

        $response = $this->actingAs($customer)->postJson('/api/reservations', [
            'type' => 'Gown rental',
            'date' => now()->addDays(10)->toDateString(),
            'returnDate' => now()->addDays(12)->toDateString(),
            'name' => $customer->name,
            'phone' => $customer->phone,
            'gownIds' => [0],
        ])->assertCreated()
            ->assertJsonPath('email_warning', 'Your request was saved, but we could not send the email update. Check the Gmail App Password in the mail settings.');

        $response->assertDontSee('SMTP AUTH SECRET');
        $this->assertDatabaseHas('reservations', [
            'user_id' => $customer->id,
            'status' => 'pending',
        ]);
    }

    private function makeUser(string $role, string $email): User
    {
        return User::query()->create([
            'name' => ucfirst($role).' User',
            'phone' => '09123456789',
            'email' => $email,
            'password_hash' => Hash::make('secure-test-password'),
            'role' => $role,
            'is_active' => true,
            'has_login' => true,
        ]);
    }

    private function fakeGownPhoto(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC'),
        );
    }
}
