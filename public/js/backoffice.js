const apiBase = document.querySelector('meta[name="api-base"]').content;
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const homeUrl = document.querySelector('meta[name="home-url"]').content;
const role = document.querySelector('meta[name="user-role"]').content;
const currentUserId = Number(document.querySelector('meta[name="user-id"]').content);
const content = document.querySelector("#backofficeContent");
const dialog = document.querySelector("#recordDialog");
const dialogContent = document.querySelector("#dialogContent");
const messageBox = document.querySelector("#backofficeMessage");
let activePage = "dashboard";
let customers = [];
let gowns = [];
let reservations = [];
let team = [];

function escapeHtml(value) {
  return String(value ?? "").replace(/[&<>"']/g, (character) => {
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

function peso(value) {
  return `₱${Number(value || 0).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

function showMessage(text, success = false) {
  messageBox.textContent = text;
  messageBox.className = `note ${success ? "ok" : "no"}`;
  messageBox.hidden = false;
}

async function api(path, { method = "GET", body, query } = {}) {
  const params = new URLSearchParams(query || {});
  const url = `${apiBase}/${path}${params.toString() ? `?${params}` : ""}`;
  const headers = { Accept: "application/json" };
  const options = { method, credentials: "same-origin", headers };
  if (body !== undefined) {
    headers["X-CSRF-TOKEN"] = csrfToken;
    if (body instanceof FormData) {
      if (method !== "POST") {
        body.set("_method", method);
        options.method = "POST";
      }
      options.body = body;
    } else {
      headers["Content-Type"] = "application/json";
      options.body = JSON.stringify(body);
    }
  }
  const response = await fetch(url, options);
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

function setPage(page) {
  if (["reports", "team"].includes(page) && role !== "admin") {
    showMessage("Only an owner/admin can open that section.");
    return;
  }
  activePage = page;
  document.querySelectorAll("#backofficeNav [data-page]").forEach((button) => {
    if (button.dataset.page === page) {
      button.setAttribute("aria-current", "page");
    } else {
      button.removeAttribute("aria-current");
    }
  });
  return loadPage(page).catch((error) => {
    content.innerHTML = `<p class="note no">${escapeHtml(error.message)}</p>`;
  });
}

function button(action, id, label, style = "ghost") {
  return `<button class="btn ${style} sm" type="button" data-action="${action}" data-id="${id}">${label}</button>`;
}

function actionsForReservation(reservation, includeEdit = true) {
  const items = [];
  if (includeEdit) items.push(button("edit-reservation", reservation.id, "Edit"));
  const isServiceRequest = ["Custom-made gown", "Alteration"].includes(reservation.service_type);
  if (isServiceRequest && !["cancelled", "completed"].includes(reservation.status)) {
    items.push(button(
      "reply-service-request",
      reservation.id,
      reservation.status === "pending" ? "Reply & approve" : "Reply",
      "soft",
    ));
  }
  if (reservation.service_type === "Gown rental" && !reservation.rental?.returned_at) {
    if (!reservation.rental?.released_at) {
      items.push(button("release", reservation.id, "Release gown", "soft"));
    } else {
      items.push(button("return", reservation.id, "Record return", "soft"));
    }
  }
  if (!["cancelled", "completed"].includes(reservation.status)) {
    items.push(button("payment", reservation.id, "Add payment", "soft"));
    items.push(button("cancel", reservation.id, "Cancel"));
  }
  return items.join(" ");
}

async function loadPage(page) {
  messageBox.hidden = true;
  content.innerHTML = '<p class="note">Loading…</p>';
  if (page === "dashboard") return renderDashboard(await api("dashboard"));
  if (page === "gowns") {
    gowns = (await api("gowns")).gowns;
    return renderGowns();
  }
  if (page === "customers") {
    customers = (await api("customers")).customers;
    return renderCustomers();
  }
  if (page === "reservations") {
    reservations = (await api("reservations")).reservations;
    return renderReservations("Reservations", reservations);
  }
  if (page === "services") {
    reservations = (await api("reservations")).reservations.filter((item) =>
      ["Alteration", "Custom-made gown"].includes(item.service_type),
    );
    return renderReservations("Alteration and custom-made requests", reservations, false);
  }
  if (page === "returns") {
    reservations = (await api("reservations")).reservations.filter(
      (item) => item.service_type === "Gown rental" && item.rental?.released_at && !item.rental.returned_at,
    );
    return renderReturns();
  }
  if (page === "reports") return renderReports();
  if (page === "team") {
    team = (await api("team")).users;
    return renderTeam();
  }
}

function renderDashboard(data) {
  const cards = [
    ["Active gowns", data.metrics.active_gowns],
    ["Pending reservations", data.metrics.pending_reservations],
    ["Open alterations", data.metrics.open_alterations],
    ["Outstanding balance", peso(data.metrics.outstanding_balance)],
    ["Returns due / overdue", data.metrics.returns_due],
  ];
  content.innerHTML = `
    <div class="backoffice-metrics">${cards.map(([label, value]) => `<article class="backoffice-metric"><span>${label}</span><strong>${value}</strong></article>`).join("")}</div>
    <div class="backoffice-columns">
      <section class="backoffice-card"><h2>Upcoming reservations</h2>${data.upcoming.length ? `<div class="table-scroll"><table><thead><tr><th>Date</th><th>Customer</th><th>Service</th><th>Status</th></tr></thead><tbody>${data.upcoming.map((item) => {
        const gownNames = (item.details || []).map((detail) => detail.gown_name).join(", ");
        return `<tr><td>${escapeHtml(item.event_date)}</td><td>${escapeHtml(item.contact_name)}</td><td>${escapeHtml(item.service_type)}${gownNames ? ` · ${escapeHtml(gownNames)}` : ""}</td><td><span class="status-pill">${escapeHtml(item.status)}</span></td></tr>`;
      }).join("")}</tbody></table></div>` : '<p class="meta">No upcoming reservations.</p>'}</section>
      <section class="backoffice-card"><h2>Recent payments</h2>${data.recent_payments.length ? `<ul class="backoffice-activity">${data.recent_payments.map((payment) => `<li><strong>${peso(payment.amount)}</strong><span>${escapeHtml(payment.reservation?.contact_name || "Customer")} · ${escapeHtml(payment.payment_type)} · ${escapeHtml(payment.paid_at)}</span></li>`).join("")}</ul>` : '<p class="meta">No payment records yet.</p>'}</section>
    </div>`;
}

function renderGowns() {
  content.innerHTML = `
    <div class="backoffice-section-heading"><div><h2>Gown inventory</h2><p class="meta">Manage the catalogue and rental prices shown on the public website.</p></div>${role === "admin" ? '<button class="btn sm" data-action="new-gown">Add gown</button>' : ""}</div>
    <div class="table-scroll"><table><thead><tr><th>Photo</th><th>Gown</th><th>Category</th><th>Size</th><th>Rental price</th><th>Availability</th><th></th></tr></thead><tbody>${gowns.map((gown) => `<tr><td>${gown.image_url ? `<img class="backoffice-gown-photo" src="${escapeHtml(gown.image_url)}" alt="${escapeHtml(gown.name)}">` : "No photo"}</td><td>${escapeHtml(gown.name)}</td><td>${escapeHtml(gown.category)}</td><td>${escapeHtml(gown.size)}</td><td>${peso(gown.rental_price)}</td><td><span class="status-pill">${gown.is_active ? "Active" : "Unavailable"}</span></td><td>${role === "admin" ? `${button("edit-gown", gown.id, "Edit")}${gown.is_active ? button("archive-gown", gown.id, "Archive") : button("make-gown-available", gown.id, "Mark available", "soft")}` : ""}</td></tr>`).join("")}</tbody></table></div>`;
}

function renderCustomers() {
  content.innerHTML = `
    <div class="backoffice-section-heading"><div><h2>Customers</h2><p class="meta">Customer accounts and contact details.</p></div><button class="btn sm" data-action="new-customer">Add customer</button></div>
    <div class="table-scroll"><table><thead><tr><th>Name</th><th>Phone</th><th>Email</th><th>Login</th><th>Account</th><th></th></tr></thead><tbody>${customers.map((customer) => `<tr><td>${escapeHtml(customer.name)}</td><td>${escapeHtml(customer.phone)}</td><td>${customer.email.endsWith(".invalid") ? "Not provided" : escapeHtml(customer.email)}</td><td><span class="status-pill">${customer.has_login ? "Enabled" : "No login"}</span></td><td><span class="status-pill">${customer.is_active ? "Active" : "Disabled"}</span></td><td>${button("edit-customer", customer.id, "Edit")}${customer.is_active ? button("archive-customer", customer.id, "Disable") : ""}</td></tr>`).join("")}</tbody></table></div>`;
}

function renderReservations(title, records, allowCreate = true) {
  content.innerHTML = `
    <div class="backoffice-section-heading"><div><h2>${escapeHtml(title)}</h2><p class="meta">Create, update, and track reservations. Cancellation keeps the business history.</p></div>${allowCreate ? '<button class="btn sm" data-action="new-reservation">New reservation</button>' : ""}</div>
    <div class="table-scroll"><table><thead><tr><th>Event date</th><th>Customer</th><th>Service / gown</th><th>Amount / paid</th><th>Status</th><th>Actions</th></tr></thead><tbody>${records.map((item) => {
      const paid = Number(item.payments_sum_amount || 0);
      const gownNames = (item.details || []).map((detail) => detail.gown_name).join(", ") || item.gown_name;
      const status = item.status === "confirmed" && ["Custom-made gown", "Alteration"].includes(item.service_type)
        ? "approved"
        : item.status;
      return `<tr><td>${escapeHtml(item.event_date)}${item.rental ? `<small>Return by ${escapeHtml(item.rental.due_date)}</small>` : ""}</td><td>${escapeHtml(item.contact_name)}<small>${escapeHtml(item.contact_phone)}</small>${item.payment_reference ? `<small>GCash reference: ${escapeHtml(item.payment_reference)}</small>` : ""}</td><td>${escapeHtml(item.service_type)}${gownNames ? `<small>${escapeHtml(gownNames)}</small>` : ""}</td><td>${peso(item.quoted_amount)}<small>Paid ${peso(paid)} · Balance ${peso(Math.max(0, item.quoted_amount - paid))}</small>${item.payments?.length ? item.payments.map((payment) => `<small>${escapeHtml(payment.payment_type)} · ${peso(payment.amount)} ${button("edit-payment", payment.id, "Edit")}${button("delete-payment", payment.id, "Delete")}</small>`).join("") : ""}</td><td><span class="status-pill">${escapeHtml(status)}</span></td><td class="action-cell">${actionsForReservation(item, true)}</td></tr>`;
    }).join("")}</tbody></table></div>`;
}

function renderReturns() {
  const today = new Date().toISOString().slice(0, 10);
  content.innerHTML = `
    <div class="backoffice-section-heading"><div><h2>Rental returns</h2><p class="meta">Track gowns currently out, overdue returns, and condition on check-in.</p></div></div>
    <div class="table-scroll"><table><thead><tr><th>Due date</th><th>Customer</th><th>Gown</th><th>Rental status</th><th></th></tr></thead><tbody>${reservations.map((item) => {
      const overdue = item.rental.due_date < today;
      return `<tr><td>${escapeHtml(item.rental.due_date)}<small>${overdue ? '<span class="overdue-label">OVERDUE</span>' : "On schedule"}</small></td><td>${escapeHtml(item.contact_name)}<small>${escapeHtml(item.contact_phone)}</small></td><td>${escapeHtml(item.gown_name)}</td><td><span class="status-pill">${item.rental.released_at ? "Out with customer" : "Not released"}</span></td><td>${!item.rental.released_at ? button("release", item.id, "Release gown", "soft") : button("return", item.id, "Record return", "soft")}</td></tr>`;
    }).join("") || '<tr><td colspan="5">No gowns are currently out or awaiting return.</td></tr>'}</tbody></table></div>`;
}

function renderReports() {
  const today = new Date();
  const formatDate = (date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
  const todayValue = formatDate(today);
  const monthStart = formatDate(new Date(today.getFullYear(), today.getMonth(), 1));
  content.innerHTML = `
    <div class="backoffice-section-heading"><div><h2>Business reports</h2><p class="meta">Summaries use reservation event dates and recorded payment dates.</p></div></div>
    <div class="row report-presets"><button class="btn ghost sm" type="button" data-report-range="day">Today</button><button class="btn ghost sm" type="button" data-report-range="week">This week</button><button class="btn ghost sm" type="button" data-report-range="month">This month</button></div>
    <form id="reportForm" class="backoffice-filter"><label>From<input type="date" name="from" required value="${monthStart}"></label><label>To<input type="date" name="to" required value="${todayValue}"></label><button class="btn sm">Generate report</button></form>
    <div id="reportResults" class="backoffice-card"><p class="meta">Choose a period to view its summary.</p></div>`;
  document.querySelectorAll("[data-report-range]").forEach((button) => {
    button.addEventListener("click", () => {
      const start = new Date(today.getFullYear(), today.getMonth(), today.getDate());
      if (button.dataset.reportRange === "week") {
        start.setDate(start.getDate() - ((start.getDay() + 6) % 7));
      } else if (button.dataset.reportRange === "month") {
        start.setDate(1);
      }
      const form = document.querySelector("#reportForm");
      form.elements.from.value = formatDate(start);
      form.elements.to.value = todayValue;
      form.requestSubmit();
    });
  });
  document.querySelector("#reportForm").addEventListener("submit", async (event) => {
    event.preventDefault();
    const range = Object.fromEntries(new FormData(event.currentTarget));
    try {
      const report = await api("reports", { query: range });
      document.querySelector("#reportResults").innerHTML = `
        <h3>${escapeHtml(report.period.from)} – ${escapeHtml(report.period.to)}</h3>
        <div class="report-summary"><p><strong>${report.transactions}</strong><span>Reservations</span></p><p><strong>${peso(report.payments_received)}</strong><span>Payments received</span></p></div>
        <h3>By service</h3>${report.services.length ? `<ul class="report-list">${report.services.map((row) => `<li>${escapeHtml(row.service_type)} <strong>${row.total}</strong></li>`).join("")}</ul>` : '<p class="meta">No reservations in this period.</p>'}
        <h3>Daily payments</h3>${report.daily_payments.length ? `<ul class="report-list">${report.daily_payments.map((row) => `<li>${escapeHtml(row.day)} <strong>${peso(row.total)}</strong></li>`).join("")}</ul>` : '<p class="meta">No payments in this period.</p>'}`;
    } catch (error) {
      showMessage(error.message);
    }
  });
}

function renderTeam() {
  content.innerHTML = `
    <div class="backoffice-section-heading"><div><h2>Staff and administrators</h2><p class="meta">Only an owner/admin can grant or remove management access.</p></div><button class="btn sm" data-action="new-team">Add team member</button></div>
    <div class="table-scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Access</th><th></th></tr></thead><tbody>${team.map((member) => `<tr><td>${escapeHtml(member.name)}${member.id === currentUserId ? "<small>You</small>" : ""}</td><td>${escapeHtml(member.email)}</td><td>${escapeHtml(member.role)}</td><td><span class="status-pill">${member.is_active ? "Active" : "Disabled"}</span></td><td>${button("edit-team", member.id, "Edit")}${member.is_active ? button("deactivate-team", member.id, "Disable") : ""}</td></tr>`).join("")}</tbody></table></div>`;
}

function openForm(title, fields, initial, save, submitLabel = "Save changes") {
  dialogContent.innerHTML = `
    <h2>${escapeHtml(title)}</h2>
    <form id="recordForm" class="backoffice-form">
      ${fields.map((field) => {
        const value = initial?.[field.name] ?? field.default ?? "";
        const required = field.required ? "required" : "";
        if (field.type === "select" || field.type === "multiselect") {
          const selectedValues = new Set((Array.isArray(value) ? value : [value]).map(String));
          const multiple = field.type === "multiselect";
          return `<label>${escapeHtml(field.label)}<select name="${field.name}" ${multiple ? 'multiple size="5"' : ""} ${required}>${field.options.map(([optionValue, label]) => `<option value="${escapeHtml(optionValue)}" ${selectedValues.has(String(optionValue)) ? "selected" : ""}>${escapeHtml(label)}</option>`).join("")}</select></label>`;
        }
        if (field.type === "textarea") {
          return `<label>${escapeHtml(field.label)}<textarea name="${field.name}" rows="${field.rows || 5}" maxlength="${field.maxLength || 4000}" ${required}>${escapeHtml(value)}</textarea></label>`;
        }
        if (field.type === "file") {
          const preview = field.imageUrl
            ? `<img class="backoffice-gown-preview" src="${escapeHtml(field.imageUrl)}" alt="Current gown photo">`
            : "";
          return `<label>${escapeHtml(field.label)}${preview}<input name="${field.name}" type="file" accept="${escapeHtml(field.accept || "")}" ${required}>${field.help ? `<small class="meta">${escapeHtml(field.help)}</small>` : ""}</label>`;
        }
        if (field.type === "checkbox") {
          return `<label class="backoffice-check"><input type="checkbox" name="${field.name}" ${value ? "checked" : ""}>${escapeHtml(field.label)}</label>`;
        }
        if (field.type === "password") {
          const inputId = `record-${field.name}`;
          return `<label>${escapeHtml(field.label)}<span class="backoffice-password-field"><input id="${inputId}" name="${field.name}" type="password" value="${escapeHtml(value)}" ${required}><button class="backoffice-password-toggle" type="button" aria-label="Show password" aria-controls="${inputId}" aria-pressed="false"><svg class="eye-open" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-closed" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10.5 10.5 0 0 0 4-.8"/></svg></button></span></label>`;
        }
        return `<label>${escapeHtml(field.label)}<input name="${field.name}" type="${field.type || "text"}" value="${escapeHtml(value)}" ${field.min !== undefined ? `min="${field.min}"` : ""} ${field.step ? `step="${field.step}"` : ""} ${required}>${field.help ? `<small class="meta">${escapeHtml(field.help)}</small>` : ""}</label>`;
      }).join("")}
      <div class="row"><button class="btn" type="submit">${escapeHtml(submitLabel)}</button><button class="btn ghost" type="button" data-action="close-dialog">Cancel</button></div>
    </form>`;
  const form = document.querySelector("#recordForm");
  const serviceSelect = form.querySelector('select[name="service_type"]');
  if (serviceSelect) {
    const updateServiceFields = () => {
      fields.forEach((field) => {
        const control = form.querySelector(`[name="${field.name}"]`);
        if (!control) return;

        const label = control.closest("label");
        if (field.serviceTypes && label) {
          const visible = field.serviceTypes.includes(serviceSelect.value);
          label.hidden = !visible;
          control.disabled = !visible;
        }

        if (field.labelsByService && label) {
          const labelText = [...label.childNodes].find(
            (node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim(),
          );
          if (labelText) {
            labelText.textContent = ` ${field.labelsByService[serviceSelect.value] || field.label}`;
          }
        }

        if (field.placeholdersByService && control instanceof HTMLTextAreaElement) {
          control.placeholder =
            field.placeholdersByService[serviceSelect.value] ||
            field.placeholder ||
            "";
        }
      });
    };
    serviceSelect.addEventListener("change", updateServiceFields);
    updateServiceFields();
  }
  dialog.showModal();
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const formData = new FormData(event.currentTarget);
    const hasFileField = fields.some((field) => field.type === "file");
    let data;
    if (hasFileField) {
      fields.forEach((field) => {
        if (field.type === "checkbox") {
          formData.set(field.name, formData.has(field.name) ? "1" : "0");
        } else if (field.type === "file") {
          const file = formData.get(field.name);
          if (!file || file.size === 0) formData.delete(field.name);
        }
      });
      data = formData;
    } else {
      data = Object.fromEntries(formData);
      fields.forEach((field) => {
        if (field.type === "checkbox") data[field.name] = formData.has(field.name);
        else if (field.type === "multiselect") data[field.name] = formData.getAll(field.name).map(Number);
        else if (data[field.name] === "") data[field.name] = null;
      });
    }
    try {
      const result = await save(data);
      dialog.close();
      await setPage(activePage);
      showMessage(result.email_warning || result.message || "Changes saved.", !result.email_warning);
    } catch (error) {
      showMessage(error.message);
    }
  });
}

document.addEventListener("click", (event) => {
  const toggle = event.target.closest(".backoffice-password-toggle");
  if (!toggle) return;
  const input = document.getElementById(toggle.getAttribute("aria-controls"));
  if (!input) return;
  const visible = input.type === "password";
  input.type = visible ? "text" : "password";
  toggle.setAttribute("aria-pressed", String(visible));
  toggle.setAttribute("aria-label", visible ? "Hide password" : "Show password");
});

function gownFields(gown = {}) {
  return [
    { name: "name", label: "Gown name", required: true },
    { name: "category", label: "Occasion/category", required: true },
    {
      name: "silhouette",
      label: "Silhouette",
      type: "select",
      required: true,
      options: [
        ["aline", "A-Line Gown"],
        ["ball", "Ball Gown"],
        ["mermaid", "Mermaid Gown"],
        ["Trumpet Gown", "Trumpet Gown"],
        ["Sheath Gown", "Sheath Gown"],
        ["Column Gown", "Column Gown"],
        ["Empire Waist Gown", "Empire Waist Gown"],
        ["Fit-and-Flare Gown", "Fit-and-Flare Gown"],
        ["Tea-Length Gown", "Tea-Length Gown"],
        ["High-Low Gown", "High-Low Gown"],
        ["Princess Gown", "Princess Gown"],
        ["Drop-Waist Gown", "Drop-Waist Gown"],
        ["Basque-Waist Gown", "Basque-Waist Gown"],
        ["Asymmetrical Gown", "Asymmetrical Gown"],
        ["Wrap Gown", "Wrap Gown"],
        ["Godet Gown", "Godet Gown"],
        ["Tiered Gown", "Tiered Gown"],
        ["Peplum Gown", "Peplum Gown"],
        ["Cocoon Gown", "Cocoon Gown"],
        ["Modified A-Line Gown", "Modified A-Line Gown"],
      ],
    },
    { name: "size", label: "Size", required: true },
    { name: "rental_price", label: "Rental price (PHP)", type: "number", min: 0, step: "0.01", required: true },
    { name: "description", label: "Description", type: "textarea" },
    { name: "image", label: "Gown photo (JPG, PNG, or WebP; max 5 MB)", type: "file", accept: "image/jpeg,image/png,image/webp", imageUrl: gown.image_url, help: gown.image_url ? "Choose a new photo to replace the current one, or leave empty to keep it." : "" },
    { name: "is_active", label: "Available in public collection", type: "checkbox", default: true },
  ];
}

function customerFields(customer = {}, isNew = false) {
  const fields = [
    { name: "name", label: "Full name", required: true },
    { name: "phone", label: "Phone", required: true },
    { name: "email", label: "Email (optional for walk-ins)", type: "email" },
  ];
  if (isNew) fields.push({ name: "password", label: "Login password (leave blank for a walk-in record)", type: "password" });
  else fields.push({ name: "is_active", label: "Account active", type: "checkbox" });
  return fields;
}

async function reservationFields(reservation, serviceType) {
  const [customerData, gownData] = await Promise.all([api("customers"), api("gowns")]);
  customers = customerData.customers.filter((customer) => customer.is_active);
  gowns = gownData.gowns.filter((gown) => gown.is_active);
  return [
    { name: "user_id", label: "Customer", type: "select", required: true, options: customers.map((customer) => [customer.id, `${customer.name} · ${customer.phone}`]) },
    { name: "service_type", label: "Service", type: "select", required: true, default: serviceType || "Gown rental", options: [["Gown rental", "Gown rental"], ["Custom-made gown", "Custom-made gown"], ["Alteration", "Alteration"]] },
    { name: "event_date", label: "Event date", labelsByService: { "Gown rental": "Event / pickup date", "Custom-made gown": "Event date", Alteration: "Fitting / event date" }, type: "date", required: true },
    { name: "due_date", label: "Expected gown return", type: "date", serviceTypes: ["Gown rental"] },
    { name: "gown_ids", label: "Gowns (select multiple for one reservation)", type: "multiselect", options: gowns.map((gown) => [gown.id, `${gown.name} · ${gown.size}`]), serviceTypes: ["Gown rental"] },
    { name: "status", label: "Status", labelsByService: { "Gown rental": "Rental status", "Custom-made gown": "Tailoring request status", Alteration: "Alteration request status" }, type: "select", required: true, default: "pending", options: ["pending", "confirmed", "in_progress", "completed", "cancelled"].map((status) => [status, status.replace("_", " ")]) },
    { name: "quoted_amount", label: "Agreed total (PHP)", type: "number", min: 0, step: "0.01" },
    {
      name: "notes",
      label: "Instructions / notes",
      labelsByService: {
        "Gown rental": "Rental instructions / notes",
        "Custom-made gown": "Design details and measurements",
        Alteration: "Alteration details and instructions",
      },
      placeholdersByService: {
        "Gown rental": "Pickup, return, or other rental instructions.",
        "Custom-made gown": "Describe design preferences, fabric, colours, occasion, and measurements.",
        Alteration: "Describe the garment and the changes or fitting needed.",
      },
      type: "textarea",
      rows: 8,
    },
  ];
}

function paymentFields(payment) {
  return [
    { name: "amount", label: "Amount (PHP)", type: "number", min: 0.01, step: "0.01", required: true },
    { name: "payment_type", label: "Type", type: "select", required: true, options: ["deposit", "rental", "alteration", "custom", "balance"].map((type) => [type, type]) },
    { name: "method", label: "Method", type: "select", required: true, options: ["cash", "ewallet", "bank", "card"].map((method) => [method, method]) },
    { name: "receipt_reference", label: "Receipt/reference" },
    { name: "paid_at", label: "Paid at", type: "datetime-local", required: true },
  ];
}

function teamFields(member, isNew = false) {
  const fields = [
    { name: "name", label: "Full name", required: true },
    { name: "phone", label: "Phone", required: true },
    { name: "email", label: "Email", type: "email", required: true },
    { name: "role", label: "Role", type: "select", required: true, options: [["staff", "Staff"], ["admin", "Owner/admin"]] },
  ];
  if (isNew) fields.push({ name: "password", label: "Initial password (min 12 characters)", type: "password", required: true });
  else {
    fields.push({ name: "password", label: "New password (optional, min 12 characters)", type: "password" });
    fields.push({ name: "is_active", label: "Account active", type: "checkbox" });
  }
  return fields;
}

document.addEventListener("click", async (event) => {
  const target = event.target.closest("[data-page], [data-action]");
  if (!target) return;
  if (target.dataset.page) return setPage(target.dataset.page);
  const id = Number(target.dataset.id);
  const reservation = reservations.find((item) => item.id === id);
  const gown = gowns.find((item) => item.id === id);
  const customer = customers.find((item) => item.id === id);
  const member = team.find((item) => item.id === id);
  try {
    switch (target.dataset.action) {
      case "new-gown":
      case "edit-gown": {
        const existing = target.dataset.action === "edit-gown" ? gown : null;
        if (existing) openForm("Edit gown", gownFields(existing), existing, (data) => api(`gowns/${id}`, { method: "PUT", body: data }));
        else openForm("Add gown", gownFields(), null, (data) => api("gowns", { method: "POST", body: data }));
        break;
      }
      case "archive-gown":
        if (confirm("Archive this gown? Existing reservation history will remain.")) {
          await api(`gowns/${id}`, { method: "DELETE" });
          setPage(activePage);
        }
        break;
      case "make-gown-available":
        if (confirm("Mark this gown as available in the public collection?")) {
          await api(`gowns/${id}`, { method: "PUT", body: { ...gown, is_active: true } });
          setPage(activePage);
        }
        break;
      case "new-customer":
      case "edit-customer": {
        const existing = target.dataset.action === "edit-customer" ? customer : null;
        if (existing) openForm("Edit customer", customerFields(existing), existing, (data) => api(`customers/${id}`, { method: "PUT", body: data }));
        else openForm("Add customer", customerFields({}, true), null, (data) => api("customers", { method: "POST", body: data }));
        break;
      }
      case "archive-customer":
        if (confirm("Disable this customer's account? Records will be retained.")) {
          await api(`customers/${id}`, { method: "DELETE" });
          setPage(activePage);
        }
        break;
      case "new-reservation": {
        const fields = await reservationFields(null);
        openForm("New walk-in reservation", fields, { status: "pending", service_type: "Gown rental" }, (data) => api("reservations", { method: "POST", body: data }));
        break;
      }
      case "edit-reservation": {
        const fields = await reservationFields(reservation);
        const selectedIds = reservation.details?.map((detail) => detail.gown_id) || (reservation.gown_id === null ? [] : [reservation.gown_id]);
        openForm("Update reservation", fields, { ...reservation, due_date: reservation.rental?.due_date, gown_ids: selectedIds }, (data) => api(`reservations/${id}`, { method: "PUT", body: data }));
        break;
      }
      case "reply-service-request": {
        const approving = reservation.status === "pending";
        openForm(
          approving ? "Reply and approve request" : "Reply to service request",
          [{
            name: "reply",
            label: "Reply to customer",
            type: "textarea",
            rows: 8,
            required: true,
          }],
          {},
          (data) => api(`reservations/${id}/reply`, { method: "POST", body: data }),
          approving ? "Reply & approve" : "Send reply",
        );
        break;
      }
      case "cancel":
        if (confirm("Cancel this reservation? Payment and reservation history will be retained.")) {
          await api(`reservations/${id}`, { method: "DELETE" });
          setPage(activePage);
        }
        break;
      case "payment":
        openForm("Record payment", paymentFields(), { paid_at: new Date().toISOString().slice(0, 16), payment_type: "deposit", method: "cash" }, (data) => api(`reservations/${id}/payments`, { method: "POST", body: data }));
        break;
      case "edit-payment": {
        const payment = reservations.flatMap((item) => item.payments || []).find((item) => item.id === id);
        openForm("Edit payment record", paymentFields(payment), { ...payment, paid_at: payment.paid_at?.slice(0, 16) }, (data) => api(`payments/${id}`, { method: "PUT", body: data }));
        break;
      }
      case "delete-payment":
        if (confirm("Delete this payment record? The reservation balance will be recalculated.")) {
          await api(`payments/${id}`, { method: "DELETE" });
          setPage(activePage);
        }
        break;
      case "release":
        if (confirm("Record this gown as released to the customer?")) {
          const result = await api(`reservations/${id}/release`, { method: "POST", body: {} });
          setPage(activePage);
          showMessage(result.email_warning || "Gown release recorded.", !result.email_warning);
        }
        break;
      case "return":
        openForm("Record gown return", [
          { name: "return_condition", label: "Condition", type: "select", required: true, options: [["good", "Good"], ["minor_damage", "Minor damage"], ["damaged", "Damaged"]] },
          { name: "late_fee", label: "Additional damage fee (PHP)", type: "number", min: 0, step: "0.01", default: 0, help: "Late returns are charged automatically at 1% of the rental price per overdue day." },
          { name: "return_notes", label: "Inspection notes", type: "textarea", maxLength: 2000 },
        ], { return_condition: "good", late_fee: 0 }, (data) => api(`reservations/${id}/return`, { method: "POST", body: data }));
        break;
      case "new-team":
      case "edit-team": {
        const existing = target.dataset.action === "edit-team" ? member : null;
        if (existing) openForm("Edit team member", teamFields(existing), existing, (data) => api(`team/${id}`, { method: "PUT", body: data }));
        else openForm("Add team member", teamFields({}, true), null, (data) => api("team", { method: "POST", body: data }));
        break;
      }
      case "deactivate-team":
        if (confirm("Disable this team account? They will no longer be able to sign in.")) {
          await api(`team/${id}`, { method: "DELETE" });
          setPage(activePage);
        }
        break;
      case "close-dialog":
        dialog.close();
        break;
    }
  } catch (error) {
    showMessage(error.message);
  }
});

document.querySelector("#staffSignOut").addEventListener("click", async () => {
  try {
    const response = await fetch("/api/logout", {
      method: "POST",
      credentials: "same-origin",
      headers: { Accept: "application/json", "X-CSRF-TOKEN": csrfToken },
    });
    if (!response.ok) throw new Error("Could not sign out. Please try again.");
    window.location.href = homeUrl;
  } catch (error) {
    showMessage(error.message);
  }
});

document.querySelectorAll("[data-admin-only]").forEach((button) => {
  if (role !== "admin") button.hidden = true;
});

setPage("dashboard");
