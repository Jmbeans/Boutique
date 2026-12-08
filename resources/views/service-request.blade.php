<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="api-base" content="{{ url('/api') }}" />
    <title>{{ $title }} | RM Boutique</title>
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
          <a class="btn ghost sm" href="{{ route('home') }}#services">Our services</a>
      </div>
    </header>

    <main class="wrap service-page">
      <a class="service-back" href="{{ route('home') }}#services">
        &larr; Back to RM Boutique
      </a>
      <div class="service-layout">
        <section class="service-copy">
          <p class="service-eyebrow">Made for you</p>
          <h1>{{ $title }}</h1>
          <p class="service-intro">{{ $intro }}</p>
          <div class="service-next">
            <h2>What happens next?</h2>
            <p>
              Send us your request and our team will contact you to discuss the
              details, arrange a fitting if needed, and confirm timing.
            </p>
          </div>
          @include('partials.gcash-payment')
        </section>

        <section class="service-form-panel" aria-label="{{ $title }} form">
          <h2>Your request</h2>
          <p class="meta">Sign in to send your request to RM Boutique.</p>

          <p id="requestLoading" class="note" role="status">
            Checking your account…
          </p>
          <div id="authRequired" class="service-auth-required" hidden>
            <p>You’ll need to sign in before you can send this request.</p>
            <a
              class="btn"
              href="{{ route('auth', ['redirect' => url()->current()]) }}"
              >Sign in or register</a
            >
          </div>
          <div id="pageError" class="note no" role="alert" hidden></div>

          <form id="requestForm" class="f service-request-form" hidden>
            <input type="hidden" id="serviceType" value="{{ $serviceType }}" />
            <label>
              Full name
              <input id="requestName" required autocomplete="name" />
            </label>
            <label>
              Mobile number
              <input
                id="requestPhone"
                type="tel"
                required
                autocomplete="tel"
              />
            </label>
            <label>
              Event date
              <input id="requestDate" type="date" required />
            </label>
            <label>
              GCash transaction reference (optional)
              <input
                id="requestPaymentReference"
                type="text"
                maxlength="100"
                autocomplete="off"
                placeholder="Enter the reference number from your GCash receipt"
              />
              <span class="meta">If you have already paid, staff will use this number to verify your payment. Leave it blank if you have not paid yet.</span>
            </label>
            <label>
              {{ $notesLabel }}
              <textarea
                id="requestNotes"
                rows="8"
                maxlength="4000"
                placeholder="{{ $notesPlaceholder }}"
              ></textarea>
            </label>
            <div id="requestMessage" class="note" role="status" hidden></div>
            <button class="btn" type="submit">Send request</button>
          </form>
        </section>
      </div>
    </main>

    <script>
      const requestForm = document.querySelector("#requestForm");
      const requestLoading = document.querySelector("#requestLoading");
      const authRequired = document.querySelector("#authRequired");
      const pageError = document.querySelector("#pageError");
      const requestMessage = document.querySelector("#requestMessage");
      const apiBase = document.querySelector('meta[name="api-base"]').content;
      const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

      document.querySelector("#requestDate").min = new Date()
        .toISOString()
        .slice(0, 10);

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

      async function prepareForm() {
        try {
          const response = await fetch(`${apiBase}/me`, {
            credentials: "same-origin",
            headers: { Accept: "application/json" },
          });
          const { user } = await readResponse(response);
          requestLoading.hidden = true;
          if (!user) {
            authRequired.hidden = false;
            return;
          }

          document.querySelector("#requestName").value = user.name;
          document.querySelector("#requestPhone").value = user.phone;
          requestForm.hidden = false;
        } catch (error) {
          requestLoading.hidden = true;
          showMessage(pageError, error.message);
        }
      }

      requestForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        requestMessage.hidden = true;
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
              type: document.querySelector("#serviceType").value,
              date: document.querySelector("#requestDate").value,
              name: document.querySelector("#requestName").value.trim(),
              phone: document.querySelector("#requestPhone").value.trim(),
              payment_reference: document
                .querySelector("#requestPaymentReference")
                .value.trim(),
              notes: document.querySelector("#requestNotes").value.trim(),
            }),
          });
          const data = await readResponse(response);
          showMessage(
            requestMessage,
            data.email_warning || "Your request has been sent. Our team will contact you to confirm the details and payment amount.",
            !data.email_warning,
          );
          document.querySelector("#requestDate").value = "";
          document.querySelector("#requestPaymentReference").value = "";
          document.querySelector("#requestNotes").value = "";
        } catch (error) {
          showMessage(requestMessage, error.message);
          if (error.message === "Unauthenticated.") {
            authRequired.hidden = false;
          }
        }
      });

      prepareForm();
    </script>
  </body>
</html>
