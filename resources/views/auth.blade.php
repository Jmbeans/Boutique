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
    <meta name="backoffice-url" content="{{ route('backoffice') }}" />
    <title>Sign in or register | RM Boutique</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link
      href="https://fonts.googleapis.com/css2?family=Bodoni+Moda:ital,wght@0,500;0,700&family=Figtree:wght@400;500;600&display=swap"
      rel="stylesheet"
    />
    <link rel="stylesheet" href="{{ asset('styles.css') }}" />
    <style>
      .auth-page {
        min-height: 100vh;
      }

      .auth-layout {
        min-height: calc(100vh - 4rem);
        display: grid;
        grid-template-columns: minmax(280px, 0.85fr) minmax(360px, 1.15fr);
      }

      .auth-visual {
        background: var(--tile);
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: flex-start;
        padding: clamp(2rem, 7vw, 7rem);
        border-right: 1px solid var(--line);
      }

      .auth-monogram {
        width: 5rem;
        height: 5rem;
        border: 1.5px solid var(--accent);
        border-radius: 50%;
        display: grid;
        place-items: center;
        color: var(--accent);
        font-family: "Bodoni Moda", Georgia, serif;
        font-size: 1.7rem;
        margin-bottom: 2rem;
      }

      .auth-visual h1 {
        max-width: 8ch;
        font-size: clamp(3rem, 6vw, 5.5rem);
        letter-spacing: -0.03em;
      }

      .auth-visual p {
        max-width: 28rem;
        color: var(--muted);
        font-size: 1.05rem;
        margin: 1.25rem 0 0;
      }

      .auth-panel {
        width: min(38rem, 100%);
        margin: auto;
        padding: 3rem clamp(1.25rem, 7vw, 5rem);
      }

      .auth-panel h2 {
        font-size: clamp(2.2rem, 5vw, 3.4rem);
        margin: 1.5rem 0 0.4rem;
      }

      .auth-tabs {
        display: grid;
        grid-template-columns: 1fr 1fr;
        border-bottom: 1px solid var(--line);
      }

      .auth-tab {
        border: 0;
        border-bottom: 2px solid transparent;
        background: transparent;
        color: var(--muted);
        padding: 0.8rem;
        cursor: pointer;
        font-weight: 600;
      }

      .auth-tab[aria-selected="true"] {
        color: var(--accent);
        border-bottom-color: var(--accent);
      }

      .auth-lead {
        color: var(--muted);
        margin: 0 0 1.5rem;
      }

      .auth-form {
        display: grid;
        gap: 1rem;
      }

      .auth-form label {
        display: grid;
        gap: 0.35rem;
        font-weight: 500;
        font-size: 0.95rem;
      }

      .auth-form input:not([type="checkbox"]) {
        width: 100%;
        min-height: 3rem;
        border: 1.5px solid var(--line);
        border-radius: 10px;
        background: var(--surface);
        padding: 0.7rem 0.85rem;
      }

      .password-field {
        position: relative;
      }

      .auth-form .password-field input {
        padding-right: 3rem;
      }

      .password-toggle {
        position: absolute;
        top: 50%;
        right: 0.55rem;
        display: grid;
        place-items: center;
        width: 2rem;
        height: 2rem;
        padding: 0;
        border: 0;
        border-radius: 6px;
        background: transparent;
        color: var(--muted);
        cursor: pointer;
        transform: translateY(-50%);
      }

      .password-toggle:hover {
        color: var(--ink);
      }

      .password-toggle svg {
        width: 1.2rem;
        height: 1.2rem;
        fill: none;
        stroke: currentColor;
        stroke-linecap: round;
        stroke-linejoin: round;
        stroke-width: 1.7;
      }

      .password-toggle[aria-pressed="false"] .eye-closed,
      .password-toggle[aria-pressed="true"] .eye-open {
        display: none;
      }

      .auth-fields {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1rem;
      }

      .auth-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
      }

      .auth-check {
        display: flex !important;
        grid-template-columns: auto 1fr;
        flex-direction: row;
        align-items: center;
        gap: 0.5rem !important;
        color: var(--muted);
        font-weight: 400 !important;
      }

      .auth-text-button {
        border: 0;
        background: transparent;
        color: var(--accent);
        padding: 0;
        cursor: pointer;
        text-decoration: underline;
        text-underline-offset: 0.2rem;
      }

      .auth-submit {
        width: 100%;
        justify-content: center;
        margin-top: 0.25rem;
      }

      .auth-message {
        border: 1.5px solid var(--line);
        border-radius: 10px;
        background: var(--surface);
        padding: 0.75rem 1rem;
        color: var(--muted);
      }

      .auth-message.error {
        border-color: var(--accent);
      }

      .auth-message.success {
        border-color: #2f8f5b;
      }

      @media (max-width: 800px) {
        .auth-layout {
          grid-template-columns: 1fr;
        }

        .auth-visual {
          min-height: 18rem;
          border-right: 0;
          border-bottom: 1px solid var(--line);
        }

        .auth-monogram {
          width: 4rem;
          height: 4rem;
        }

        .auth-visual h1 {
          font-size: clamp(2.8rem, 12vw, 4.5rem);
        }

        .auth-panel {
          padding-block: 2.5rem;
        }
      }

      @media (max-width: 520px) {
        .auth-fields {
          grid-template-columns: 1fr;
        }

        .auth-row {
          align-items: flex-start;
        }
      }
    </style>
  </head>
  <body class="auth-page">
    <header>
      <div class="wrap nav">
        <a class="logo" href="{{ route('home') }}">RM Boutique</a>
        <a class="btn ghost sm" href="{{ route('home') }}">Back to boutique</a>
      </div>
    </header>

    <main class="auth-layout">
      <section class="auth-visual" aria-label="RM Boutique">
        <div class="auth-monogram">RM</div>
        <h1>Your occasion starts here.</h1>
        <p>
          Sign in to reserve gowns, request alterations, and manage your
          boutique appointments.
        </p>
      </section>

      <section class="auth-panel">
        <div class="auth-tabs" role="tablist" aria-label="Account options">
          <button
            class="auth-tab"
            id="loginTab"
            type="button"
            role="tab"
            aria-selected="true"
            aria-controls="loginPanel"
          >
            Sign in
          </button>
          <button
            class="auth-tab"
            id="registerTab"
            type="button"
            role="tab"
            aria-selected="false"
            aria-controls="registerPanel"
          >
            Register
          </button>
        </div>

        <div id="loginPanel" role="tabpanel" aria-labelledby="loginTab">
          <h2>Welcome back</h2>
          <p class="auth-lead">Sign in to continue with RM Boutique.</p>
          <form class="auth-form" id="loginForm" novalidate>
            <label
              >Email address<input
                type="email"
                id="loginEmail"
                required
                autocomplete="email"
            /></label>
            <label>
              Password
              <span class="password-field">
                <input
                  type="password"
                  id="loginPassword"
                  required
                  autocomplete="current-password"
                  minlength="8"
                />
                <button
                  class="password-toggle"
                  type="button"
                  aria-label="Show password"
                  aria-controls="loginPassword"
                  aria-pressed="false"
                >
                  <svg class="eye-open" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                    <circle cx="12" cy="12" r="3" />
                  </svg>
                  <svg class="eye-closed" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8" />
                    <path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10.5 10.5 0 0 0 4-.8" />
                  </svg>
                </button>
              </span>
            </label>
            <div class="auth-row">
              <button class="auth-text-button" type="button" id="forgotButton">
                Forgot password?
              </button>
            </div>
            <div
              class="auth-message"
              id="loginMessage"
              role="alert"
              hidden
            ></div>
            <button class="btn auth-submit" type="submit">Sign in</button>
          </form>
        </div>

        <div
          id="registerPanel"
          role="tabpanel"
          aria-labelledby="registerTab"
          hidden
        >
          <div id="registerEntry">
            <h2>Create your account</h2>
            <p class="auth-lead">Your boutique details, in one place.</p>
            <form class="auth-form" id="registerForm" novalidate>
              <div class="auth-fields">
                <label
                  >Full name<input
                    type="text"
                    id="registerName"
                    required
                    autocomplete="name"
                /></label>
                <label
                  >Mobile number<input
                    type="tel"
                    id="registerPhone"
                    required
                    autocomplete="tel"
                /></label>
              </div>
              <label
                >Email address<input
                  type="email"
                  id="registerEmail"
                  required
                  autocomplete="email"
              /></label>
              <label>
                Password
                <span class="password-field">
                  <input
                    type="password"
                    id="registerPassword"
                    required
                    autocomplete="new-password"
                    minlength="8"
                  />
                  <button
                    class="password-toggle"
                    type="button"
                    aria-label="Show password"
                    aria-controls="registerPassword"
                    aria-pressed="false"
                  >
                    <svg class="eye-open" viewBox="0 0 24 24" aria-hidden="true">
                      <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                      <circle cx="12" cy="12" r="3" />
                    </svg>
                    <svg class="eye-closed" viewBox="0 0 24 24" aria-hidden="true">
                      <path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8" />
                      <path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10.5 10.5 0 0 0 4-.8" />
                    </svg>
                  </button>
                </span>
              </label>
              <label>
                Confirm password
                <span class="password-field">
                  <input
                    type="password"
                    id="registerPasswordConfirmation"
                    required
                    autocomplete="new-password"
                    minlength="8"
                  />
                  <button
                    class="password-toggle"
                    type="button"
                    aria-label="Show password"
                    aria-controls="registerPasswordConfirmation"
                    aria-pressed="false"
                  >
                    <svg class="eye-open" viewBox="0 0 24 24" aria-hidden="true">
                      <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                      <circle cx="12" cy="12" r="3" />
                    </svg>
                    <svg class="eye-closed" viewBox="0 0 24 24" aria-hidden="true">
                      <path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8" />
                      <path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10.5 10.5 0 0 0 4-.8" />
                    </svg>
                  </button>
                </span>
              </label>
              <p class="meta">Choose any password you want; it does not need to match your email password.</p>
              <label class="auth-check"
                ><input type="checkbox" id="registerTerms" required /> I agree
                to the boutique terms and privacy notice</label
              >
              <div
                class="auth-message"
                id="registerMessage"
                role="alert"
                hidden
              ></div>
              <button class="btn auth-submit" type="submit">
                Create account
              </button>
            </form>
          </div>
          <div id="registerVerificationStage" hidden>
            <h2>Check your email</h2>
            <p class="auth-lead">
              Enter the 6-digit code sent to
              <strong id="registrationCodeEmail"></strong>. The code expires in
              10 minutes.
            </p>
            <form class="auth-form" id="registerVerificationForm" novalidate>
              <label>
                Verification code
                <input
                  type="text"
                  id="registrationCode"
                  inputmode="numeric"
                  autocomplete="one-time-code"
                  pattern="[0-9]{6}"
                  minlength="6"
                  maxlength="6"
                  required
                />
              </label>
              <div
                class="auth-message"
                id="registerVerificationMessage"
                role="alert"
                hidden
              ></div>
              <button class="btn auth-submit" type="submit">Verify email and create account</button>
              <div class="auth-row">
                <button class="auth-text-button" type="button" id="resendRegistrationCode">
                  Resend code
                </button>
                <button class="auth-text-button" type="button" id="changeRegistrationDetails">
                  Change registration details
                </button>
              </div>
            </form>
          </div>
        </div>
      </section>
    </main>

    <script>
      const loginTab = document.querySelector("#loginTab");
      const registerTab = document.querySelector("#registerTab");
      const loginPanel = document.querySelector("#loginPanel");
      const registerPanel = document.querySelector("#registerPanel");

      function showPanel(panel) {
        const registering = panel === "register";
        loginTab.setAttribute("aria-selected", String(!registering));
        registerTab.setAttribute("aria-selected", String(registering));
        loginPanel.hidden = registering;
        registerPanel.hidden = !registering;
      }

      loginTab.addEventListener("click", () => showPanel("login"));
      registerTab.addEventListener("click", () => showPanel("register"));

      document.querySelectorAll(".password-toggle").forEach((button) => {
        button.addEventListener("click", () => {
          const input = document.getElementById(
            button.getAttribute("aria-controls"),
          );
          const visible = input.type === "password";
          input.type = visible ? "text" : "password";
          button.setAttribute("aria-pressed", String(visible));
          button.setAttribute(
            "aria-label",
            visible ? "Hide password" : "Show password",
          );
        });
      });

      function message(element, text, type = "error") {
        element.textContent = text;
        element.className = `auth-message ${type}`;
        element.hidden = false;
      }

      if (new URLSearchParams(window.location.search).get("verified") === "1") {
        message(
          document.querySelector("#loginMessage"),
          "Your email has been verified. You can now sign in.",
          "success",
        );
      }

      const authParams = new URLSearchParams(window.location.search);
      if (authParams.get("password_reset") === "1") {
        showPanel("login");
        document.querySelector("#loginEmail").value =
          authParams.get("email") || "";
        message(
          document.querySelector("#loginMessage"),
          "Your password has been updated. You can now sign in.",
          "success",
        );
        document.querySelector("#loginPassword").focus();
      }

      async function post(action, body) {
        const apiBase = document.querySelector('meta[name="api-base"]').content;
        const csrf = document.querySelector('meta[name="csrf-token"]').content;
        const response = await fetch(`${apiBase}/${action}`, {
          method: "POST",
          credentials: "same-origin",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": csrf,
          },
          body: JSON.stringify(body),
        });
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

      function finishLogin(user) {
        if (user && ["staff", "admin"].includes(user.role)) {
          window.location.href = document.querySelector(
            'meta[name="backoffice-url"]',
          ).content;
          return;
        }
        const params = new URLSearchParams(window.location.search);
        const redirect = params.get("redirect");
        const action = params.get("action");
        const homeUrl = document.querySelector('meta[name="home-url"]').content;
        const destination = redirect
          ? new URL(redirect, window.location.href)
          : null;
        const home = new URL(homeUrl, window.location.href);
        if (destination?.origin === window.location.origin) {
          if (destination.pathname !== home.pathname) {
            window.location.href = destination.href;
            return;
          }

          const services = {
            tailoring: "Custom-made gown",
            alteration: "Alteration",
          };
          const section =
            action === "rent" ? "collection" : action ? "reserve" : "top";
          const service = services[action];
          window.location.href = `${homeUrl}${service ? `?service=${encodeURIComponent(service)}` : ""}#${section}`;
          return;
        }
        window.location.href = document.querySelector(
          'meta[name="account-url"]',
        ).content;
      }

      document
        .querySelector("#loginForm")
        .addEventListener("submit", async (event) => {
          event.preventDefault();
          const output = document.querySelector("#loginMessage");
          const email = document.querySelector("#loginEmail").value.trim();
          const password = document.querySelector("#loginPassword").value;

          try {
            const { user } = await post("login", { email, password });
            finishLogin(user);
          } catch (error) {
            message(output, error.message);
          }
        });

      document
        .querySelector("#registerForm")
        .addEventListener("submit", async (event) => {
          event.preventDefault();
          const output = document.querySelector("#registerMessage");
          const name = document.querySelector("#registerName").value.trim();
          const phone = document.querySelector("#registerPhone").value.trim();
          const email = document
            .querySelector("#registerEmail")
            .value.trim()
            .toLowerCase();
          const password = document.querySelector("#registerPassword").value;
          const passwordConfirmation = document.querySelector(
            "#registerPasswordConfirmation",
          ).value;
          const terms = document.querySelector("#registerTerms").checked;

          if (password !== passwordConfirmation) {
            message(output, "The password confirmation does not match.");
            document.querySelector("#registerPasswordConfirmation").focus();
            return;
          }

          if (!terms) {
            message(
              output,
              "Please agree to the boutique terms and privacy notice.",
            );
            return;
          }

          try {
            await post("register", {
              name,
              phone,
              email,
              password,
              password_confirmation: passwordConfirmation,
            });
            document.querySelector("#registrationCodeEmail").textContent = email;
            document.querySelector("#registerEntry").hidden = true;
            document.querySelector("#registerVerificationStage").hidden = false;
            document.querySelector("#registerPassword").value = "";
            document.querySelector("#registerPasswordConfirmation").value = "";
            document.querySelector("#registrationCode").focus();
          } catch (error) {
            message(output, error.message);
          }
        });

      document
        .querySelector("#registerVerificationForm")
        .addEventListener("submit", async (event) => {
          event.preventDefault();
          const output = document.querySelector("#registerVerificationMessage");
          const email = document.querySelector("#registrationCodeEmail").textContent;
          const code = document.querySelector("#registrationCode").value.trim();

          try {
            const { user } = await post("register/verify", { email, code });
            finishLogin(user);
          } catch (error) {
            message(output, error.message);
          }
        });

      document
        .querySelector("#resendRegistrationCode")
        .addEventListener("click", async () => {
          const output = document.querySelector("#registerVerificationMessage");
          const email = document.querySelector("#registrationCodeEmail").textContent;

          try {
            const result = await post("register/resend", { email });
            message(output, result.message, "success");
          } catch (error) {
            message(output, error.message);
          }
        });

      document
        .querySelector("#changeRegistrationDetails")
        .addEventListener("click", () => {
          document.querySelector("#registerVerificationStage").hidden = true;
          document.querySelector("#registerEntry").hidden = false;
          document.querySelector("#registerEmail").focus();
        });

      document.querySelector("#forgotButton").addEventListener("click", async (event) => {
        const button = event.currentTarget;
        const output = document.querySelector("#loginMessage");
        const email = document.querySelector("#loginEmail").value.trim();
        if (!email) {
          message(output, "Enter your email address first, then select Forgot password?");
          document.querySelector("#loginEmail").focus();
          return;
        }

        button.disabled = true;
        try {
          const result = await post("password/forgot", { email });
          message(output, result.message, "success");
        } catch (error) {
          message(output, error.message);
        } finally {
          button.disabled = false;
        }
      });
    </script>
  </body>
</html>
