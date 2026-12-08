<?php

use App\Http\Controllers\ApiController;
use App\Http\Controllers\BackOfficeController;
use App\Http\Controllers\EmailVerificationController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::view('/', 'boutique')->name('home');
Route::view('/auth', 'auth')->name('auth');
Route::redirect('/login', '/auth')->name('login');
Route::view('/password/reset/{token}', 'password-reset')->name('password.reset');
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');
Route::view('/reservations', 'reservation')->name('reservations.create');
Route::view('/services/custom-tailoring', 'service-request', [
    'title' => 'Request custom tailoring',
    'serviceType' => 'Custom-made gown',
    'intro' => 'Share your occasion, design ideas, and measurements. Our team will follow up to discuss your made-to-measure gown.',
    'notesLabel' => 'Design details and measurements',
    'notesPlaceholder' => 'Tell us about your event, preferred silhouette, fabric, colours, and measurements.',
])->name('services.tailoring');
Route::view('/services/alterations', 'service-request', [
    'title' => 'Book alterations',
    'serviceType' => 'Alteration',
    'intro' => 'Tell us what needs adjusting and when you need it. We’ll review your request and contact you to arrange the fitting.',
    'notesLabel' => 'Garment and alterations needed',
    'notesPlaceholder' => 'Describe the garment and the changes you need, such as a hem, fit, or sleeve adjustment.',
])->name('services.alterations');
Route::get('/account', function () {
    return Auth::check()
        ? view('account')
        : redirect()->route('auth');
})->middleware('active')->name('account');
Route::get('/staff', [BackOfficeController::class, 'page'])
    ->middleware(['auth', 'role:staff,admin'])
    ->name('backoffice');

Route::prefix('api')->name('api.')->middleware('active')->group(function () {
    Route::get('/me', [ApiController::class, 'me'])->name('me');
    Route::get('/availability', [ApiController::class, 'availability'])->name('availability');
    Route::get('/gowns', [ApiController::class, 'gowns'])->name('gowns');
    Route::get('/reservations', [ApiController::class, 'reservations'])
        ->middleware('auth')
        ->name('reservations.index');
    Route::post('/register', [ApiController::class, 'register'])
        ->middleware('throttle:5,1')
        ->name('register');
    Route::post('/register/resend', [ApiController::class, 'resendRegistrationCode'])
        ->middleware('throttle:3,1')
        ->name('register.resend');
    Route::post('/register/verify', [ApiController::class, 'verifyRegistration'])
        ->middleware('throttle:10,1')
        ->name('register.verify');
    Route::post('/login', [ApiController::class, 'login'])->name('login');
    Route::post('/password/forgot', [ApiController::class, 'sendPasswordResetLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::post('/password/reset', [ApiController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('password.update');
    Route::post('/logout', [ApiController::class, 'logout'])
        ->middleware('auth')
        ->name('logout');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware(['auth', 'throttle:6,1'])
        ->name('verification.send');
    Route::post('/email/verify-code', [EmailVerificationController::class, 'verifyCode'])
        ->middleware(['auth', 'throttle:10,1'])
        ->name('verification.verify-code');
    Route::post('/reservations', [ApiController::class, 'storeReservation'])
        ->middleware('auth')
        ->name('reservations.store');

    Route::prefix('management')->name('management.')->middleware(['auth', 'role:staff,admin'])->group(function () {
        Route::get('/dashboard', [BackOfficeController::class, 'dashboard'])->name('dashboard');
        Route::get('/gowns', [BackOfficeController::class, 'gowns'])->name('gowns.index');
        Route::post('/gowns', [BackOfficeController::class, 'storeGown'])->middleware('role:admin')->name('gowns.store');
        Route::put('/gowns/{gown}', [BackOfficeController::class, 'updateGown'])->middleware('role:admin')->name('gowns.update');
        Route::delete('/gowns/{gown}', [BackOfficeController::class, 'archiveGown'])->middleware('role:admin')->name('gowns.destroy');

        Route::get('/customers', [BackOfficeController::class, 'customers'])->name('customers.index');
        Route::post('/customers', [BackOfficeController::class, 'storeCustomer'])->name('customers.store');
        Route::put('/customers/{customer}', [BackOfficeController::class, 'updateCustomer'])->name('customers.update');
        Route::delete('/customers/{customer}', [BackOfficeController::class, 'archiveCustomer'])->name('customers.destroy');

        Route::get('/reservations', [BackOfficeController::class, 'reservations'])->name('reservations.index');
        Route::post('/reservations', [BackOfficeController::class, 'storeReservation'])->name('reservations.store');
        Route::post('/reservations/{reservation}/reply', [BackOfficeController::class, 'replyToServiceRequest'])
            ->middleware('throttle:10,1')
            ->name('reservations.reply');
        Route::put('/reservations/{reservation}', [BackOfficeController::class, 'updateReservation'])->name('reservations.update');
        Route::delete('/reservations/{reservation}', [BackOfficeController::class, 'cancelReservation'])->name('reservations.destroy');
        Route::post('/reservations/{reservation}/payments', [BackOfficeController::class, 'addPayment'])->name('payments.store');
        Route::post('/reservations/{reservation}/release', [BackOfficeController::class, 'releaseRental'])->name('rentals.release');
        Route::post('/reservations/{reservation}/return', [BackOfficeController::class, 'returnRental'])->name('rentals.return');
        Route::put('/payments/{payment}', [BackOfficeController::class, 'updatePayment'])->name('payments.update');
        Route::delete('/payments/{payment}', [BackOfficeController::class, 'deletePayment'])->name('payments.destroy');

        Route::get('/reports', [BackOfficeController::class, 'reports'])->middleware('role:admin')->name('reports');
        Route::get('/team', [BackOfficeController::class, 'team'])->middleware('role:admin')->name('team.index');
        Route::post('/team', [BackOfficeController::class, 'storeTeamMember'])->middleware('role:admin')->name('team.store');
        Route::put('/team/{member}', [BackOfficeController::class, 'updateTeamMember'])->middleware('role:admin')->name('team.update');
        Route::delete('/team/{member}', [BackOfficeController::class, 'deactivateTeamMember'])->middleware('role:admin')->name('team.destroy');
    });
});
