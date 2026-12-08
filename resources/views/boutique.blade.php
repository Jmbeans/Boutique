<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta
      name="viewport"
      content="width=device-width, initial-scale=1, viewport-fit=cover"
    />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="api-base" content="{{ url('/api') }}" />
    <meta name="home-url" content="{{ route('home') }}" />
    <meta name="auth-url" content="{{ route('auth') }}" />
    <meta name="account-url" content="{{ route('account') }}" />
    <meta name="backoffice-url" content="{{ route('backoffice') }}" />
    <title>RM Boutique – Gown rental, tailoring and alterations in Maco</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link
      href="https://fonts.googleapis.com/css2?family=Bodoni+Moda:ital,wght@0,500;0,700;1,500&family=Figtree:wght@400;500;600&display=swap"
      rel="stylesheet"
    />
    <link rel="stylesheet" href="{{ asset('styles.css') }}" />
  </head>
  <body>
    <header>
      <div class="wrap nav">
        <a class="logo" href="{{ route('home') }}#top">RM Boutique</a>
        <nav class="nav-links" id="mainNavigation" aria-label="Main">
          <a class="l" href="#collection">Collection</a
          ><a class="l" href="#services">Tailoring &amp; alterations</a
          ><a class="l" href="{{ route('reservations.create') }}">Reserve</a
          ><a class="l" href="#visit">Visit</a>
          <a class="btn ghost sm" id="accountLink" href="{{ route('auth') }}">Sign in</a>
        </nav>
        <button
          class="btn ghost sm mobile-menu-toggle"
          id="mobileMenuToggle"
          type="button"
          aria-label="Open navigation menu"
          aria-controls="mainNavigation"
          aria-expanded="false"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M4 6h16M4 12h16M4 18h16" />
          </svg>
        </button>
        <button class="btn ghost sm" id="bagBtn" aria-controls="drawer">
          Bag (<span id="count">0</span>)
        </button>
      </div>
    </header>

    <main id="top">
      <div class="wrap hero">
        <div>
          <h1>Wear the occasion well.</h1>
          <p>
            Gowns to rent for weddings, graduations, pageants and parties, plus
            made-to-measure gowns and careful alterations. Visit us in
            Panibasan, Maco, Davao de Oro.
          </p>
          <div class="row">
            <a class="btn" href="#collection">Browse gowns</a
            ><a class="btn ghost" href="{{ route('reservations.create') }}">Reserve a date</a>
          </div>
        </div>
      </div>

      <section id="collection" class="wrap">
        <div class="sec-head">
          <h2>The collection</h2>
          <span class="meta" id="result"></span>
        </div>
        <div class="tools">
          <input
            type="search"
            id="q"
            placeholder="Search by name or color"
            aria-label="Search gowns"
          />
          <select id="size" aria-label="Size">
            <option value="">All sizes</option>
            <option>XS</option>
            <option>S</option>
            <option>M</option>
            <option>L</option>
          </select>
          <select id="sort" aria-label="Sort">
            <option value="f">Featured</option>
            <option value="pa">Price: low to high</option>
            <option value="pd">Price: high to low</option>
            <option value="n">Name</option>
          </select>
        </div>
        <div class="chips" id="chips" role="group" aria-label="Occasion"></div>
        <div class="grid" id="grid" aria-live="polite"></div>
      </section>

      <div class="band">
        <section id="services" class="wrap">
          <div class="sec-head"><h2>Made for you</h2></div>
          <div class="svc">
            <div>
              <h3>Custom tailoring</h3>
              <p>
                Tell us the event, the silhouette and the fabric you have in
                mind. We take your preferences and measurements and make the
                gown to match.
              </p>
              <a
                class="auth-service-link"
                href="{{ route('services.tailoring') }}"
                >Request custom tailoring</a
              >
            </div>
            <div>
              <h3>Alterations</h3>
              <p>
                Bring a gown you rent or own. We record your fitting
                instructions and keep you updated until it’s ready to collect.
              </p>
              <a
                class="auth-service-link"
                href="{{ route('services.alterations') }}"
                >Book alterations</a
              >
            </div>
          </div>
        </section>
      </div>

      <section id="reserve" class="wrap res">
        <div>
          <h2 style="font-size: clamp(1.9rem, 4vw, 2.8rem)">Ready to reserve?</h2>
          <p class="meta">
            Choose your gown and event date on the reservation page. Our team
            will confirm the details and deposit amount.
          </p>
        </div>
        <a class="btn" href="{{ route('reservations.create') }}">Start a reservation</a>
      </section>
    </main>

    <footer id="visit">
      <div class="wrap">
        <div class="cols">
          <div>
            <h3>RM Boutique</h3>
            <p>
              Gown rental, custom tailoring and alterations.<br />Panibasan,
              Maco, Davao de Oro<br />Owner: Remedios S. Mangubat
            </p>
          </div>
          <div>
            <h3>Collections</h3>
            <ul id="flinks"></ul>
          </div>
          <div>
            <h3>Follow us</h3>
            <ul>
              <li><a href="#">Facebook</a></li>
              <li><a href="#">Instagram</a></li>
            </ul>
          </div>
        </div>
        <small
          >© 2026 RM Boutique. Gown photos and prices shown are samples.</small
        >
      </div>
    </footer>

    <aside class="drawer" id="drawer" aria-label="Reservation bag">
      <div
        style="
          display: flex;
          justify-content: space-between;
          align-items: center;
        "
      >
        <h2 style="font-size: 1.6rem">Your bag</h2>
        <button class="link" id="close">Close</button>
      </div>
      <ul id="bag"></ul>
      <div class="meta">Rental per event, before deposit and balance.</div>
      <div
        style="display: flex; justify-content: space-between; font-weight: 600"
      >
        <span>Total rental</span><span id="total">₱0</span>
      </div>
      <a class="btn" href="{{ route('reservations.create') }}" id="go">Continue to reservation</a>
    </aside>

    <dialog
      class="gown-preview-dialog"
      id="gownPreviewDialog"
      aria-labelledby="gownPreviewTitle"
    >
      <form method="dialog" class="gown-preview-close-row">
        <button class="btn ghost sm" aria-label="Close gown preview">Close</button>
      </form>
      <figure>
        <img id="gownPreviewImage" alt="" />
        <figcaption>
          <h2 id="gownPreviewTitle"></h2>
          <p id="gownPreviewDetails" class="meta"></p>
        </figcaption>
      </figure>
    </dialog>

    <script src="{{ asset('js/site.js') }}" defer></script>
  </body>
</html>
