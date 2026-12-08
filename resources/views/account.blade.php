<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="api-base" content="{{ url('/api') }}" />
    <meta name="home-url" content="{{ route('home') }}" />
    <meta name="auth-url" content="{{ route('auth') }}" />
    <meta name="account-url" content="{{ route('account') }}" />
    <title>My account | RM Boutique</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link
      href="https://fonts.googleapis.com/css2?family=Bodoni+Moda:ital,wght@0,500;0,700&family=Figtree:wght@400;500;600&display=swap"
      rel="stylesheet"
    />
    <link rel="stylesheet" href="{{ asset('styles.css') }}" />
  </head>
  <body>
    <header>
      <div class="wrap nav">
        <a class="logo" href="{{ route('home') }}">RM Boutique</a>
        <button class="btn ghost sm" id="signOut" type="button">
          Sign out
        </button>
      </div>
    </header>
    <main class="wrap account-main">
      <h1>My boutique account</h1>
      <p class="meta" id="accountDetails">Loading your account…</p>
      <div class="note no" id="emailVerificationNotice" role="status" hidden>
        <p id="emailVerificationText"></p>
        <button class="btn sm" id="resendVerification" type="button">
          Send verification code
        </button>
        <form id="emailVerificationCodeForm" hidden>
          <label for="emailVerificationCode">6-digit verification code</label>
          <input
            id="emailVerificationCode"
            type="text"
            inputmode="numeric"
            autocomplete="one-time-code"
            pattern="[0-9]{6}"
            minlength="6"
            maxlength="6"
            required
          />
          <button class="btn sm" type="submit">Verify email</button>
        </form>
      </div>
      <section class="account-reservations">
        <h2>My requests</h2>
        <div id="accountMessage" class="note" role="status" hidden></div>
        <ul class="account-list" id="reservationList"></ul>
      </section>
      <div class="row" style="margin-top: 1.5rem">
        <a class="btn" href="{{ route('home') }}#collection">Browse gowns</a>
        <a class="btn ghost" href="{{ route('reservations.create') }}">Make a reservation</a>
        @if (in_array(Auth::user()->role, ['staff', 'admin'], true))
          <a class="btn ghost" href="{{ route('backoffice') }}">Staff workspace</a>
        @endif
      </div>
    </main>
    <script src="{{ asset('js/account.js') }}" defer></script>
  </body>
</html>
