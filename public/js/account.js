const apiBase = document.querySelector('meta[name="api-base"]').content;
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

async function api(action, options = {}) {
  const endpoints = {
    me: "me",
    reservations: "reservations",
    logout: "logout",
    verification: "email/verification-notification",
    "verification-code": "email/verify-code",
  };
  const endpoint = endpoints[action];
  if (!endpoint) throw new Error("Unknown request.");
  const headers = {
    Accept: "application/json",
    ...(options.headers || {}),
  };
  if (options.method === "POST") {
    headers["X-CSRF-TOKEN"] = csrfToken;
  }
  const response = await fetch(`${apiBase}/${endpoint}`, {
    ...options,
    credentials: "same-origin",
    headers,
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

function showMessage(text, type = "no") {
  const message = document.querySelector("#accountMessage");
  message.textContent = text;
  message.className = `note ${type}`;
  message.hidden = false;
}

function showError(error) {
  showMessage(error.message);
}

async function loadAccount() {
  try {
    if (new URLSearchParams(window.location.search).get("verified") === "1") {
      showMessage("Your email address has been verified.", "ok");
    }

    const { user } = await api("me");
    if (!user) {
      window.location.href = document.querySelector(
        'meta[name="auth-url"]',
      ).content;
      return;
    }

    document.querySelector("#accountDetails").textContent =
      `Signed in as ${user.name} · ${user.email}`;
    if (user.role === "customer" && !user.email_verified) {
      document.querySelector("#emailVerificationText").textContent =
        `Please verify ${user.email} with a code sent to your inbox before making a reservation.`;
      document.querySelector("#emailVerificationNotice").hidden = false;
    }
    const { reservations } = await api("reservations");
    const list = document.querySelector("#reservationList");
    list.innerHTML = reservations.length
      ? reservations
          .map(
            (request) => {
              const gownNames = (request.details || [])
                .map((detail) => detail.gown_name)
                .join(", ");
              const status =
                request.status === "confirmed" &&
                ["Custom-made gown", "Alteration"].includes(request.service_type)
                  ? "approved"
                  : request.status;
              return `<li><strong>${escapeHtml(request.service_type)}${gownNames ? ` · ${escapeHtml(gownNames)}` : ""}</strong><span>${escapeHtml(request.event_date)} · ${escapeHtml(status)}</span>${request.notes ? `<p>${escapeHtml(request.notes)}</p>` : ""}${request.staff_reply ? `<p class="account-reply"><strong>Reply from RM Boutique:</strong> ${escapeHtml(request.staff_reply)}</p>` : ""}</li>`;
            },
          )
          .join("")
      : '<li class="meta">You haven’t sent any requests yet.</li>';
  } catch (error) {
    showError(error);
  }
}

document.querySelector("#resendVerification").addEventListener("click", async () => {
  const notice = document.querySelector("#emailVerificationNotice");
  const text = document.querySelector("#emailVerificationText");
  const button = document.querySelector("#resendVerification");
  button.disabled = true;
  try {
    const result = await api("verification", { method: "POST" });
    text.textContent = result.message;
    notice.className = "note ok";
    document.querySelector("#emailVerificationCodeForm").hidden = false;
  } catch (error) {
    showError(error);
  } finally {
    button.disabled = false;
  }
});

document
  .querySelector("#emailVerificationCodeForm")
  .addEventListener("submit", async (event) => {
    event.preventDefault();
    const code = document.querySelector("#emailVerificationCode").value.trim();
    try {
      const result = await api("verification-code", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify({ code }),
      });
      document.querySelector("#emailVerificationNotice").hidden = true;
      showMessage(result.message, "ok");
    } catch (error) {
      showError(error);
    }
  });

function escapeHtml(value) {
  return value.replace(/[&<>"']/g, (character) => {
    const entities = {
      "&": "&amp;",
      "<": "&lt;",
      ">": "&gt;",
      '"': "&quot;",
      "'": "&#39;",
    };
    return entities[character];
  });
}

document.querySelector("#signOut").addEventListener("click", async () => {
  try {
    await api("logout", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
      },
      body: "{}",
    });
    window.location.href = document.querySelector(
      'meta[name="home-url"]',
    ).content;
  } catch (error) {
    showError(error);
  }
});

loadAccount();
