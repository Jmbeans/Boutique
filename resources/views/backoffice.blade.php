<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="api-base" content="{{ url('/api/management') }}" />
    <meta name="home-url" content="{{ route('home') }}" />
    <meta name="user-role" content="{{ Auth::user()->role }}" />
    <meta name="user-id" content="{{ Auth::id() }}" />
    <title>Staff workspace | RM Boutique</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link
      href="https://fonts.googleapis.com/css2?family=Bodoni+Moda:wght@500;700&family=Figtree:wght@400;500;600;700&display=swap"
      rel="stylesheet"
    />
    <link rel="stylesheet" href="{{ asset('styles.css') }}" />
  </head>
  <body class="backoffice-body">
    <header>
      <div class="wrap nav backoffice-topbar">
        <a class="logo" href="{{ route('home') }}">RM Boutique</a>
        <div class="backoffice-user">
          <span>{{ Auth::user()->name }} · {{ ucfirst(Auth::user()->role) }}</span>
          <button class="btn ghost sm" id="staffSignOut" type="button">Sign out</button>
        </div>
      </div>
    </header>
    <main class="wrap backoffice-main">
      <div class="backoffice-heading">
        <div>
          <p class="service-eyebrow">Boutique operations</p>
          <h1>Staff workspace</h1>
        </div>
        <a class="btn ghost sm" href="{{ route('home') }}">View website</a>
      </div>
      <div id="backofficeMessage" class="note" role="status" hidden></div>
      <nav id="backofficeNav" class="backoffice-nav" aria-label="Management sections">
        <button type="button" data-page="dashboard" aria-current="page">Overview</button>
        <button type="button" data-page="reservations">Reservations</button>
        <button type="button" data-page="services">Alterations &amp; custom</button>
        <button type="button" data-page="returns">Returns</button>
        <button type="button" data-page="gowns">Gowns</button>
        <button type="button" data-page="customers">Customers</button>
        <button type="button" data-page="reports" data-admin-only>Reports</button>
        <button type="button" data-page="team" data-admin-only>Team</button>
      </nav>
      <section id="backofficeContent" class="backoffice-content" aria-live="polite">
        <p class="note">Loading the management workspace…</p>
      </section>
    </main>
    <dialog id="recordDialog" class="backoffice-dialog">
      <form method="dialog" class="dialog-close-row">
        <button class="btn ghost sm" aria-label="Close dialog">Close</button>
      </form>
      <div id="dialogContent"></div>
    </dialog>
    <script src="{{ asset('js/backoffice.js') }}" defer></script>
  </body>
</html>
