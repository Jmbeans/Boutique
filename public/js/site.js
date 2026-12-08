const peso = (n) => "₱" + n.toLocaleString("en-PH");
let G = [];
const $ = (s) => document.querySelector(s);
let loggedInUser = null;
let authError = null;
const mobileMenuToggle = $("#mobileMenuToggle");
const mainNavigation = $("#mainNavigation");

function closeMobileNavigation() {
  mainNavigation.classList.remove("is-open");
  mobileMenuToggle.setAttribute("aria-expanded", "false");
  mobileMenuToggle.setAttribute("aria-label", "Open navigation menu");
}

mobileMenuToggle.addEventListener("click", () => {
  const isOpen = mobileMenuToggle.getAttribute("aria-expanded") === "true";
  mobileMenuToggle.setAttribute("aria-expanded", String(!isOpen));
  mobileMenuToggle.setAttribute(
    "aria-label",
    isOpen ? "Open navigation menu" : "Close navigation menu",
  );
  mainNavigation.classList.toggle("is-open", !isOpen);
});

mainNavigation.addEventListener("click", (event) => {
  if (event.target.closest("a")) closeMobileNavigation();
});

document.addEventListener("keydown", (event) => {
  if (
    event.key === "Escape" &&
    mobileMenuToggle.getAttribute("aria-expanded") === "true"
  ) {
    closeMobileNavigation();
    mobileMenuToggle.focus();
  }
});

async function apiRequest(action, { method = "GET", body, query } = {}) {
  const params = new URLSearchParams(query);
  const endpoint = {
    me: "me",
    gowns: "gowns",
    availability: "availability",
    reservations: "reservations",
    reservation: "reservations",
    register: "register",
    login: "login",
    logout: "logout",
  }[action];
  if (!endpoint) throw new Error("Unknown request.");
  const apiBase = document.querySelector('meta[name="api-base"]').content;
  const url = `${apiBase}/${endpoint}${params.toString() ? `?${params}` : ""}`;
  const options = {
    method,
    credentials: "same-origin",
    headers: { Accept: "application/json" },
  };

  if (body !== undefined) {
    options.headers["Content-Type"] = "application/json";
    options.headers["X-CSRF-TOKEN"] = document
      .querySelector('meta[name="csrf-token"]')
      .getAttribute("content");
    options.body = JSON.stringify(body);
  }

  const response = await fetch(url, options);
  const data = await response.json();
  if (!response.ok) throw new Error(apiError(data));
  return data;
}

function apiError(data) {
  return (
    data.error ||
    data.message ||
    Object.values(data.errors || {})[0]?.[0] ||
    "The request could not be completed."
  );
}

const authReady = apiRequest("me")
  .then(({ user }) => {
    loggedInUser = user;
    if (user) {
      const accountLink = $("#accountLink");
      const isStaff = user.role === "staff" || user.role === "admin";
      accountLink.textContent = isStaff ? "Staff workspace" : user.name;
      accountLink.href = document.querySelector(
        `meta[name="${isStaff ? "backoffice" : "account"}-url"]`,
      ).content;
    }
    return user;
  })
  .catch((error) => {
    authError = error;
    console.error("Could not check the current account session.", error);
    return null;
  });

apiRequest("gowns")
  .then(({ gowns }) => {
    G = gowns;
    cats.splice(1, cats.length - 1, ...new Set(G.map((gown) => gown.cat)));
    $("#chips").innerHTML = cats
      .map(
        (category) =>
          `<button class="chip" aria-pressed="${category === cat}" data-c="${escapeHtml(category)}">${escapeHtml(category)}</button>`,
      )
      .join("");
    $("#flinks").innerHTML = cats
      .slice(1)
      .map(
        (category) =>
          `<li><a href="#collection" data-c="${escapeHtml(category)}">${escapeHtml(category)} gowns</a></li>`,
      )
      .join("");
    render();
    drawBag();
  })
  .catch((error) => {
    console.error("Could not load the current gown inventory.", error);
    $("#result").textContent = "The gown collection could not be loaded.";
    $("#grid").innerHTML =
      '<div class="empty">Please refresh the page or contact RM Boutique for assistance.</div>';
  });

function escapeHtml(value) {
  return String(value).replace(/[&<>"']/g, (character) => {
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

function findGown(id) {
  return G.find((gown) => gown.id === Number(id));
}

const gownPreviewDialog = $("#gownPreviewDialog");
let gownPreviewTrigger = null;

function openGownPreview(gown, trigger) {
  if (!gown?.image_url) return;

  gownPreviewTrigger = trigger;
  const image = $("#gownPreviewImage");
  image.src = gown.image_url;
  image.alt = `${gown.name} gown preview`;
  $("#gownPreviewTitle").textContent = gown.name;
  $("#gownPreviewDetails").textContent = `${gown.cat} · Size ${gown.size}`;
  gownPreviewDialog.showModal();
}

async function requireAccount(action = "reserve") {
  loggedInUser = await authReady;
  if (authError) {
    window.alert("We couldn’t verify your account. Please try again.");
    return false;
  }
  if (loggedInUser) return true;
  const authUrl = document.querySelector('meta[name="auth-url"]').content;
  window.location.href =
    authUrl + "?redirect=" +
    encodeURIComponent(window.location.pathname) +
    "&action=" +
    encodeURIComponent(action);
  return false;
}
let cat = "All",
  bag = [];
const cats = ["All"];
$("#chips").innerHTML = cats
  .map(
    (c) =>
      `<button class="chip" aria-pressed="${c === "All"}" data-c="${c}">${c}</button>`,
  )
  .join("");
$("#flinks").innerHTML = cats
  .slice(1)
  .map((c) => `<li><a href="#collection" data-c="${c}">${c} gowns</a></li>`)
  .join("");
function setCat(c) {
  cat = c;
  document
    .querySelectorAll(".chip")
    .forEach((b) => b.setAttribute("aria-pressed", b.dataset.c === c));
  render();
}
function render() {
  const q = $("#q").value.trim().toLowerCase(),
    s = $("#size").value,
    so = $("#sort").value;
  let l = G.filter(
    (g) =>
      (cat === "All" || g.cat === cat) &&
      (!s || g.size === s) &&
      (!q || (g.name + " " + g.cat).toLowerCase().includes(q)),
  );
  if (so === "pa") l.sort((a, b) => a.price - b.price);
  if (so === "pd") l.sort((a, b) => b.price - a.price);
  if (so === "n") l.sort((a, b) => a.name.localeCompare(b.name));
  $("#result").textContent = l.length + " of " + G.length + " gowns";
  $("#grid").innerHTML = l.length
    ? l
        .map(
          (g) =>
            `<article class="card"><div class="pic">${g.image_url ? `<button class="gown-image-preview" type="button" data-preview="${g.id}" aria-label="View a larger photo of ${escapeHtml(g.name)}"><img src="${escapeHtml(g.image_url)}" alt="${escapeHtml(g.name)}"></button>` : '<div class="gown-photo-placeholder">Gown photo not added</div>'}</div><div class="b"><h3>${escapeHtml(g.name)}</h3><div class="meta">${escapeHtml(g.cat)} · Size ${escapeHtml(g.size)}</div><div class="price"><span>${peso(g.price)} <span class="meta" style="font-weight:400">/ event</span></span><button class="btn sm ${bag.includes(g.id) ? "ghost" : ""}" data-add="${g.id}">${bag.includes(g.id) ? "In bag" : "Add to bag"}</button></div></div></article>`,
        )
        .join("")
    : `<div class="empty">No gowns match your search. Clear the filters or try another category.</div>`;
}
function drawBag() {
  $("#count").textContent = bag.length;
  $("#bag").innerHTML = bag.length
    ? bag
        .map(
          (i) => {
            const gown = findGown(i);
            return `<li><span>${escapeHtml(gown.name)}<br><span class="meta">Size ${escapeHtml(gown.size)}</span></span><span>${peso(gown.price)}<br><button class="link" data-rm="${gown.id}">Remove</button></span></li>`;
          },
        )
        .join("")
    : `<li class="meta">Your bag is empty. Add a gown from the collection.</li>`;
  $("#total").textContent = peso(bag.reduce((total, id) => total + findGown(id).price, 0));
}
document.addEventListener("click", async (e) => {
  const t = e.target.closest("[data-c],[data-add],[data-rm],[data-preview]");
  if (!t) return;
  if (t.dataset.preview) {
    openGownPreview(findGown(t.dataset.preview), t);
    return;
  }
  if (t.dataset.c) setCat(t.dataset.c);
  if (t.dataset.add) {
    if (!(await requireAccount("rent"))) return;
    const i = +t.dataset.add;
    bag = bag.includes(i) ? bag.filter((x) => x !== i) : [...bag, i];
    drawBag();
    render();
  }
  if (t.dataset.rm) {
    bag = bag.filter((x) => x !== +t.dataset.rm);
    drawBag();
    render();
  }
});
gownPreviewDialog.addEventListener("close", () => {
  if (gownPreviewTrigger?.isConnected) gownPreviewTrigger.focus();
  gownPreviewTrigger = null;
});

gownPreviewDialog.addEventListener("click", (event) => {
  if (event.target === gownPreviewDialog) gownPreviewDialog.close();
});
["#q", "#size", "#sort"].forEach((s) => $(s).addEventListener("input", render));
$("#bagBtn").onclick = () => {
  $("#drawer").classList.add("open");
  $("#close").focus();
};
const shut = () => {
  $("#drawer").classList.remove("open");
  $("#bagBtn").focus();
};
$("#close").onclick = shut;
$("#go").addEventListener("click", (event) => {
  if (!bag.length) return;
  event.preventDefault();
  const url = new URL($("#go").href);
  url.searchParams.set("gowns", bag.join(","));
  window.location.href = url.toString();
});
document.addEventListener("keydown", (e) => {
if (e.key === "Escape" && gownPreviewDialog.open) gownPreviewDialog.close();
if (e.key === "Escape" && $("#drawer").classList.contains("open")) shut();
});
render();
drawBag();
