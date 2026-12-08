<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="api-base" content="{{ url('/api') }}" />
    <title>Reserve a gown | RM Boutique</title>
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
        <a class="btn ghost sm" href="{{ route('home') }}#collection">Browse gowns</a>
      </div>
    </header>

    <main class="wrap service-page">
      <a class="service-back" href="{{ route('home') }}">&larr; Back to RM Boutique</a>
      <div class="service-layout">
        <section class="service-copy">
          <p class="service-eyebrow">Gown rental</p>
          <h1>Reserve a gown</h1>
          <p class="service-intro">
            Select the gown or gowns you’d like and tell us your event date.
            We’ll confirm availability and contact you about the deposit.
          </p>
          <div class="service-next">
            <h2>Before you pay</h2>
            <p>
              Submit your request first. Our team will confirm the reservation
              and deposit amount before you send any GCash payment.
            </p>
          </div>
          @include('partials.gcash-payment')
        </section>

        <section class="service-form-panel" aria-label="Gown reservation form">
          <h2>Your reservation</h2>
          <p class="meta">Sign in to send a gown reservation request.</p>
          <p id="reservationLoading" class="note" role="status">Checking your account…</p>
          <div id="reservationAuth" class="service-auth-required" hidden>
            <p>You’ll need to sign in before you can reserve a gown.</p>
            <a class="btn" href="{{ route('auth', ['redirect' => url()->full()]) }}">Sign in or register</a>
          </div>
          <div id="reservationError" class="note no" role="alert" hidden></div>
          <form id="reservationForm" class="f service-request-form" hidden>
            <label>
              Gown(s)
              <select id="reservationGowns" multiple size="7" required></select>
              <span class="meta">On a computer, hold Ctrl (Windows) or Command (Mac) to select more than one.</span>
            </label>
            <label>
              Event date
              <input id="reservationDate" type="date" required />
            </label>
            <label>
              Expected return date
              <input id="reservationReturnDate" type="date" required />
            </label>
            <label>
              Full name
              <input id="reservationName" required autocomplete="name" />
            </label>
            <label>
              Mobile number
              <input id="reservationPhone" type="tel" required autocomplete="tel" />
            </label>
            <label>
              GCash transaction reference (optional)
              <input id="paymentReference" type="text" maxlength="100" autocomplete="off" placeholder="Enter the reference number from your GCash receipt" />
              <span class="meta">If you have already paid, staff will use this number to verify your payment before confirming the reservation. Leave it blank if you have not paid yet.</span>
            </label>
            <label>
              Notes
              <textarea id="reservationNotes" rows="8" maxlength="4000" placeholder="Event details or questions"></textarea>
            </label>
            <div id="reservationMessage" class="note" role="status" hidden></div>
            <button class="btn" type="submit">Send reservation request</button>
          </form>
        </section>
      </div>
    </main>

    <script>
      const reservationForm = document.querySelector("#reservationForm");
      const reservationLoading = document.querySelector("#reservationLoading");
      const reservationAuth = document.querySelector("#reservationAuth");
      const reservationError = document.querySelector("#reservationError");
      const reservationMessage = document.querySelector("#reservationMessage");
      const reservationGowns = document.querySelector("#reservationGowns");
      const apiBase = document.querySelector('meta[name="api-base"]').content;
      const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

      const reservationDate = document.querySelector("#reservationDate");
      const reservationReturnDate = document.querySelector("#reservationReturnDate");
      const today = new Date().toISOString().slice(0, 10);
      reservationDate.min = today;
      reservationReturnDate.min = today;
      reservationDate.addEventListener("change", () => {
        reservationReturnDate.min = reservationDate.value || today;
        if (reservationReturnDate.value && reservationReturnDate.value < reservationReturnDate.min) {
          reservationReturnDate.value = "";
        }
      });

      function showMessage(element, text, success = false) {
        element.textContent = text;
        element.className = `note ${success ? "ok" : "no"}`;
        element.hidden = false;
      }

      async function readResponse(response) {
        const data = await response.json();
        if (!response.ok) {
          throw new Error(
            data.error ||
              data.message ||
              Object.values(data.errors || {})[0]?.[0] ||
              "The request could not be completed.",
          );
        }
        return data;
      }

      async function preparePage() {
        try {
          const [accountResponse, gownsResponse] = await Promise.all([
            fetch(`${apiBase}/me`, { credentials: "same-origin", headers: { Accept: "application/json" } }),
            fetch(`${apiBase}/gowns`, { headers: { Accept: "application/json" } }),
          ]);
          const [{ user }, { gowns }] = await Promise.all([
            readResponse(accountResponse),
            readResponse(gownsResponse),
          ]);
          reservationLoading.hidden = true;
          if (!user) {
            reservationAuth.hidden = false;
            return;
          }

          reservationGowns.innerHTML = gowns.map((gown) =>
            `<option value="${gown.id}">${escapeHtml(gown.name)} · Size ${escapeHtml(gown.size)} · ₱${Number(gown.price).toLocaleString("en-PH")}</option>`,
          ).join("");
          const requestedGowns = new Set(
            new URLSearchParams(window.location.search)
              .get("gowns")
              ?.split(",")
              .map(Number) || [],
          );
          [...reservationGowns.options].forEach((option) => {
            option.selected = requestedGowns.has(Number(option.value));
          });
          document.querySelector("#reservationName").value = user.name;
          document.querySelector("#reservationPhone").value = user.phone;
          if (!gowns.length) {
            showMessage(reservationError, "There are no gowns available to reserve right now.");
            return;
          }
          reservationForm.hidden = false;
        } catch (error) {
          reservationLoading.hidden = true;
          showMessage(reservationError, error.message);
        }
      }

      function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, (character) => ({
          "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
        })[character]);
      }

      reservationForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        reservationMessage.hidden = true;
        const gownIds = [...reservationGowns.selectedOptions].map((option) => Number(option.value));
        if (!gownIds.length) {
          showMessage(reservationMessage, "Choose at least one gown.");
          return;
        }
        try {
          const response = await fetch(`${apiBase}/reservations`, {
            method: "POST",
            credentials: "same-origin",
            headers: {
              Accept: "application/json",
              "Content-Type": "application/json",
              "X-CSRF-TOKEN": csrfToken,
            },
            body: JSON.stringify({
              type: "Gown rental",
              date: reservationDate.value,
              returnDate: reservationReturnDate.value,
              name: document.querySelector("#reservationName").value.trim(),
              phone: document.querySelector("#reservationPhone").value.trim(),
              payment_reference: document.querySelector("#paymentReference").value.trim(),
              gownIds,
              notes: document.querySelector("#reservationNotes").value.trim(),
            }),
          });
          const data = await readResponse(response);
          showMessage(
            reservationMessage,
            data.email_warning || "Your reservation request has been sent. Our team will contact you to confirm availability and payment.",
            !data.email_warning,
          );
          reservationForm.hidden = true;
        } catch (error) {
          showMessage(reservationMessage, error.message);
          if (error.message === "Unauthenticated.") reservationAuth.hidden = false;
        }
      });

      preparePage();
    </script>
  </body>
</html>
