<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="api-base" content="{{ url('/api') }}" />
    <meta name="auth-url" content="{{ route('auth') }}" />
    <title>Reset your password | RM Boutique</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link
      href="https://fonts.googleapis.com/css2?family=Bodoni+Moda:ital,wght@0,500;0,700&family=Figtree:wght@400;500;600&display=swap"
      rel="stylesheet"
    />
    <link rel="stylesheet" href="{{ asset('styles.css') }}" />
    <style>
      .reset-panel {
        width: min(34rem, calc(100% - 2rem));
        margin: 8vh auto;
        padding: clamp(1.5rem, 5vw, 3rem);
        background: var(--surface);
        border: 1px solid var(--line);
        border-radius: 12px;
      }

      .reset-panel h1 {
        margin-top: 0;
      }

      .reset-form {
        display: grid;
        gap: 1rem;
      }

      .reset-form label {
        display: grid;
        gap: 0.4rem;
      }

      .reset-form input {
        width: 100%;
      }

      .password-field {
        position: relative;
      }

      .reset-form .password-field input {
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

      .reset-message {
        border: 1.5px solid var(--accent);
        border-radius: 10px;
        padding: 0.75rem 1rem;
      }
    </style>
  </head>
  <body>
    <main class="reset-panel">
      <a href="{{ route('auth') }}">RM Boutique</a>
      <h1>Choose a new password</h1>
      <p>Enter a new password for your account.</p>
      <form class="reset-form" id="passwordResetForm">
        <input type="hidden" name="token" value="{{ $token }}" />
        <label>
          Email address
          <input
            type="email"
            name="email"
            value="{{ request('email') }}"
            autocomplete="email"
            required
          />
        </label>
        <label>
          New password
          <span class="password-field">
            <input id="newPassword" type="password" name="password" autocomplete="new-password" minlength="8" required />
            <button class="password-toggle" type="button" aria-label="Show password" aria-controls="newPassword" aria-pressed="false">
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
          Confirm new password
          <span class="password-field">
            <input id="confirmPassword" type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required />
            <button class="password-toggle" type="button" aria-label="Show password" aria-controls="confirmPassword" aria-pressed="false">
              <svg class="eye-open" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                <circle cx="12" cy="12" r="3" />
              </svg>
              <svg class="eye-closed" viewBox="0 0 24 24" aria-hidden="true">
                <path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8" />
                <path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7s-3.6 7-10 7a10.5 10.5 0 0 1-4-.8M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7" />
              </svg>
            </button>
          </span>
        </label>
        <div class="reset-message" id="resetMessage" role="alert" hidden></div>
        <button class="btn" type="submit">Update password</button>
      </form>
    </main>
    <script>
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

      document
        .querySelector("#passwordResetForm")
        .addEventListener("submit", async (event) => {
          event.preventDefault();
          const form = event.currentTarget;
          const button = form.querySelector('button[type="submit"]');
          const output = document.querySelector("#resetMessage");
          const data = Object.fromEntries(new FormData(form));
          button.disabled = true;
          try {
            const response = await fetch(
              `${document.querySelector('meta[name="api-base"]').content}/password/reset`,
              {
                method: "POST",
                credentials: "same-origin",
                headers: {
                  Accept: "application/json",
                  "Content-Type": "application/json",
                  "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify(data),
              },
            );
            const result = await response.json();
            if (!response.ok) {
              throw new Error(
                result.error ||
                  result.message ||
                  Object.values(result.errors || {})[0]?.[0] ||
                  "The request could not be completed.",
              );
            }
            const authUrl = new URL(
              document.querySelector('meta[name="auth-url"]').content,
              window.location.href,
            );
            authUrl.searchParams.set("password_reset", "1");
            authUrl.searchParams.set("email", data.email);
            window.location.href = authUrl.href;
          } catch (error) {
            output.textContent = error.message;
            output.hidden = false;
          } finally {
            button.disabled = false;
          }
        });
    </script>
  </body>
</html>
