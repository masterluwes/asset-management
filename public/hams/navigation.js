"use strict";

// The preview has no server session. Grants reset when the page reloads.
// On /workspace the server sets window.hamsSession and the role is locked to the signed-in user.
const hamsSession = window.hamsSession || null;
const roles = {
  property: "Property Admin",
  staff: "Staff",
  maintenance: "Maintenance Personnel",
  system: "Super Admin",
};
const pages = {
  dashboard: ["Dashboard", "th-large", "Workspace"],
  tasks: ["My tasks", "tasks", "Workspace"],
  calendar: ["Calendar", "calendar-alt", "Workspace"],
  overview: ["System overview", "th-large", "Workspace"],
  personalAssets: ["My assigned assets", "box", "Account"],
  assets: ["Asset registry", "boxes", "Property operations"],
  locations: ["Floors and rooms", "building", "Property operations"],
  departments: ["Departments", "sitemap", "Property operations"],
  inspections: ["Room inspections", "clipboard-check", "Property operations"],
  history: ["Inspection history", "history", "Property operations"],
  defects: ["Defect reports", "flag", "Property operations"],
  reportDefect: ["Report a defect", "flag", "Property operations"],
  roomAssets: ["Room assets", "boxes", "Property operations"],
  maintenance: ["Maintenance management", "tools", "Maintenance"],
  work: ["Maintenance work list", "tools", "Maintenance"],
  assignment: ["Repair assignment", "user-plus", "Maintenance"],
  verification: ["Repair verification", "check-double", "Maintenance"],
  assigned: ["Assigned repairs", "wrench", "Maintenance"],
  completed: ["Completed repairs", "check-circle", "Maintenance"],
  users: ["Users and permissions", "users", "Administration"],
  reports: ["Reports and exports", "chart-bar", "Administration"],
  activity: ["Activity history", "history", "Administration"],
  properties: ["Properties", "hotel", "System administration"],
  provisioning: [
    "Property provisioning",
    "plus-square",
    "System administration",
  ],
  admins: ["Property administrators", "user-shield", "System administration"],
  assetTypes: ["Asset types", "tags", "System administration"],
  health: ["System health", "heartbeat", "Technical operations"],
  lists: ["Reference lists", "list", "Technical operations"],
  backups: ["Backup and restore", "database", "Technical operations"],
  audit: ["Technical audit logs", "history", "Technical operations"],
  settings: ["Settings", "cog", "Account"],
  profile: ["My profile", "user-circle", "Account"],
  notifications: ["Notifications", "bell", "Account"],
};
// Signed in, Staff and Maintenance Personnel open on the same dashboard as a Property Admin.
if (hamsSession?.managed) pages.tasks = ["Dashboard", "th-large", "Workspace"];
// Signed in, both open the page titled "History", so the menu says the same.
if (hamsSession?.links?.reports) pages.reports[0] = "Value and warranties";
if (hamsSession) pages.activity[0] = pages.audit[0] = "History";
// Signed in, this menu item opens the real user access screen (see workspace.js render()).
if (hamsSession?.links?.admins) pages.admins = ["User access", "user-shield", "System administration"];
const baseMenus = {
  property: [
    "dashboard",
    "assets",
    "locations",
    "inspections",
    "history",
    "defects",
    "maintenance",
    "assignment",
    "verification",
    "users",
    "reports",
    "activity",
    "notifications",
    "settings",
    "profile",
  ],
  system: [
    "overview",
    "properties",
    "provisioning",
    "admins",
    "health",
    "lists",
    "backups",
    "audit",
    "settings",
    "profile",
  ],
  staff: ["tasks", "profile"],
  maintenance: [
    "tasks",
    "work",
    "assigned",
    "completed",
    "reportDefect",
    "profile",
  ],
};
const optional = {
  staff: {
    inspections: "Inspect rooms",
    history: "View inspection history",
    reportDefect: "Report defects",
    roomAssets: "View room assets",
    verification: "Verify repairs",
    reports: "Export reports",
    notifications: "Receive notifications",
  },
  maintenance: {
    inspections: "Inspect assigned rooms",
    notifications: "Receive notifications",
  },
};
const grants = {
  staff: new Set(["inspections", "history", "reportDefect", "roomAssets"]),
  maintenance: new Set(),
};
const children = {
  assetDetail: ["Asset details", ["assets", "roomAssets"]],
  assetForm: ["Asset form", ["assets"]],
  inspectReview: ["Inspection review", ["inspections"]],
  defectForm: ["Report a defect", ["defects", "reportDefect"]],
  inspectionDefect: ["Report from inspection", ["defects", "reportDefect"]],
  defectDetail: ["Defect details", ["defects"]],
  repairDetail: [
    "Repair details",
    ["maintenance", "assigned", "work", "completed"],
  ],
  progress: ["Repair progress", ["assigned", "maintenance"]],
  verifyDetail: ["Verify repair", ["verification"]],
  userDetail: ["User details", ["users"]],
  sessions: ["Sessions", ["profile"]],
  roomDetail: ["Room details", ["locations", "roomAssets", "inspections"]],
};
const authPages = {
  signIn: "Sign in",
  activate: "Activate invitation",
  forgot: "Forgot password",
  reset: "Reset password",
};
const lifecycle = ["Deployed", "In Storage", "For Maintenance", "Retired"];
const conditions = ["Working", "Defective", "Missing"];
const stages = ["Reported", "Assigned", "In Progress", "Resolved", "Verified"];
let role = "property",
  current = "dashboard",
  from = "",
  inspectionCondition = "",
  collapsed = false;
const filters = new Map();
function menu() {
  // Signed in: the workspace home, then only pages that are built for this role (the server's links).
  if (hamsSession) {
    return [...new Set([
      baseMenus[role][0],
      ...Object.keys(hamsSession.links || {}).filter(id => pages[id] && id !== "profile"),
      "profile",
    ])];
  }
  // The preview without sign-in shows every planned page. A Set keeps each page once.
  return [...new Set([
    ...baseMenus[role].filter((id) => id !== "profile"),
    ...Array.from(grants[role] || []),
    "profile",
  ])];
}
function allowed(id) {
  if (id === "inspectionDefect")
    return (
      menu().includes("inspections") &&
      (menu().includes("defects") || menu().includes("reportDefect"))
    );
  return (
    menu().includes(id) ||
    (Object.hasOwn(children, id) &&
      children[id][1].some((parent) => menu().includes(parent)))
  );
}
function title(id) {
  if (id === "settings" && role === "system") return "System settings";
  if (id === "inspections" && role === "maintenance" && !menu().includes("roomAssets"))
    return "Assigned inspections";
  if (id === "verification" && role === "staff")
    return "Repairs waiting for verification";
  return (
    pages[id]?.[0] || children[id]?.[0] || authPages[id] || "Access denied"
  );
}
function icon(name) {
  return '<i aria-hidden="true" class="fas fa-' + name + '"></i>';
}
function esc(value) {
  return String(value).replace(
    /[&<>"']/g,
    (c) =>
      ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[
        c
      ])
  );
}
function url(id, origin = "") {
  if (hamsSession?.links?.[id]) return hamsSession.links[id];
  return (hamsSession?.home || "") + "#/" + role + "/" + id + (origin ? "/" + origin : "");
}
function link(id, label = title(id), symbol = "", cls = "") {
  if (!allowed(id) && !authPages[id]) return "";
  const origin = cls === "back" || !Object.hasOwn(children, id) ? "" : current;
  return (
    '<a class="' +
    cls +
    '" href="' +
    url(id, origin) +
    '">' +
    (symbol ? icon(symbol) : "") +
    esc(label) +
    "</a>"
  );
}
function action(label, cmd, symbol = "", cls = "button") {
  return (
    '<button type="button" class="' +
    cls +
    '" data-action="' +
    cmd +
    '">' +
    (symbol ? icon(symbol) : "") +
    esc(label) +
    "</button>"
  );
}
function brand() {
  return '<div class="brand"><span class="monogram" aria-hidden="true">H</span><div><strong>HAMS</strong><small>Hospitality Asset Management</small></div></div>';
}
function panel(heading, content, extra = "") {
  return (
    '<section class="panel"><header class="panel-head"><h2>' +
    heading +
    "</h2>" +
    extra +
    "</header>" +
    content +
    "</section>"
  );
}
function empty(heading, detail = "") {
  return (
    '<div class="empty"><strong>' +
    heading +
    "</strong>" +
    (detail ? "<p>" + detail + "</p>" : "") +
    "</div>"
  );
}
function table(cols, message, symbol = "inbox") {
  return (
    "<table><thead><tr>" +
    cols.map((c) => '<th scope="col">' + c + "</th>").join("") +
    '</tr></thead><tbody><tr><td colspan="' +
    cols.length +
    '">' +
    empty(message, "", symbol) +
    "</td></tr></tbody></table>"
  );
}
function select(label, options = [], hint = "Select an option") {
  return (
    "<label>" +
    label +
    '<select><option value="">' +
    hint +
    "</option>" +
    options.map((v) => "<option>" + esc(v) + "</option>").join("") +
    "</select></label>"
  );
}
function field(label, type = "text") {
  return (
    "<label>" +
    label +
    (type === "textarea"
      ? '<textarea rows="3"></textarea>'
      : '<input type="' + type + '" autocomplete="off">') +
    "</label>"
  );
}
function formSection(legend, fields) {
  return '<fieldset class="form-section"><legend>'+esc(legend)+'</legend><div class="formgrid">'+fields+'</div></fieldset>';
}
function facts(labels, values = {}) {
  return (
    '<dl class="facts">' +
    labels
      .map(
        (v) =>
          "<div><dt>" + v + "</dt><dd>" + esc(values[v] ?? "—") + "</dd></div>"
      )
      .join("") +
    "</dl>"
  );
}
function disabled(label) {
  return (
    '<button type="button" disabled class="button primary">' +
    label +
    "</button>"
  );
}
function previewEnd(label) {
  return (
    '<div class="footer">' +
    disabled(label) +
    "<small>Interface preview · Changes are not saved.</small></div>"
  );
}
function checkboxes(names) {
  return (
    "<fieldset><legend>Individual permissions</legend>" +
    names
      .map(
        (x) =>
          '<label class="check"><input type="checkbox">' + esc(x) + "</label>"
      )
      .join("") +
    "</fieldset>"
  );
}

function dialog(titleText, body) {
  const modal = document.getElementById("dialog");
  modal.innerHTML =
    '<div class="dialog-head"><h2 id="dialog-title">' +
    titleText +
    '</h2><button data-action="close" aria-label="Close dialog" class="icon-button">' +
    icon("times") +
    '</button></div><div class="dialog-content">' +
    body +
    "</div>";
  if (!modal.open) modal.showModal();
}
function searchResults(query) {
  const ids = menu().filter((id) =>
    title(id).toLowerCase().includes(query.trim().toLowerCase())
  );
  return ids.length
    ? ids.map((id) => link(id, title(id), pages[id][1])).join("")
    : empty("No matching pages", "Try another page name.", "search");
}
// The top bar's search works the same on the workspace home and on server-rendered pages: pages, and for a property's
// own people also its rooms and assets.
let finding = 0;
function foundLinks(heading, symbol, found) {
  return found.length ? "<h3>" + heading + "</h3>" + found.map((item) =>
    '<a href="' + esc(item.url) + '">' + icon(symbol) + "<span>" + esc(item.label) + "<small>" + esc(item.detail) + "</small></span></a>").join("") : "";
}
async function findAnything(query) {
  const matches = document.getElementById("matches"), turn = ++finding;
  if (!hamsSession?.find || !query.trim()) return void (matches.innerHTML = searchResults(query));
  // Wait until typing stops; an older answer never replaces a newer one.
  await new Promise((done) => setTimeout(done, 200));
  if (turn !== finding) return;
  try {
    const answer = await fetch(hamsSession.find + "?q=" + encodeURIComponent(query), { headers: { Accept: "application/json" } });
    if (!answer.ok) throw new Error();
    const found = await answer.json();
    if (turn !== finding) return;
    const ids = menu().filter((id) => title(id).toLowerCase().includes(query.trim().toLowerCase()));
    matches.innerHTML = foundLinks("Rooms", "door-closed", found.rooms) + foundLinks("Assets", "cube", found.assets)
      + (ids.length ? "<h3>Pages</h3>" + ids.map((id) => link(id, title(id), pages[id][1])).join("") : "")
      || empty("Nothing found", "Check the spelling, or try a room number or tag.");
  } catch (e) {
    if (turn === finding) matches.innerHTML = empty("The search did not work", "Check your connection and try again.");
  }
}
document.addEventListener("click", (event) => {
  if (event.target.closest('#dialog :is([data-action="close"], a)')) document.getElementById("dialog").close();
  if (!event.target.closest(".search-trigger")) return;
  dialog(
    hamsSession?.find ? "Find a room or asset" : "Find a page",
    '<label>' + (hamsSession?.find ? "Room number, asset, tag or serial" : "Page name") + '<input id="page-search" type="search" autocomplete="off" spellcheck="false"></label><div class="search-results" id="matches" aria-live="polite">' +
      searchResults("") +
      "</div>"
  );
  document.getElementById("page-search").focus();
});
document.addEventListener("input", (event) => {
  if (event.target.id === "page-search") findAnything(event.target.value);
});
// A QR scanner works as a keyboard: it types the label's address very fast and presses Enter. That opens the asset from
// any page, unless someone is typing in a field. A page can use the scan itself by cancelling "hams:scan".
let scanned = "", lastKey = 0;
document.addEventListener("keydown", (event) => {
  if (!hamsSession?.find || event.ctrlKey || event.metaKey || event.altKey) return;
  const open = (text) => { location.href = hamsSession.find + "?q=" + encodeURIComponent(text); };
  if (event.target.id === "page-search") {
    if (event.key === "Enter" && event.target.value.trim()) { event.preventDefault(); open(event.target.value.trim()); }
    return;
  }
  if (event.target.closest?.("textarea, select, [contenteditable], input:not([type=radio]):not([type=checkbox]):not([type=submit])")) return;
  if (event.timeStamp - lastKey > 100) scanned = "";
  lastKey = event.timeStamp;
  if (event.key.length === 1) scanned += event.key;
  if (event.key !== "Enter" || scanned.length < 5) return;
  // Not the Enter of the button or answer that has the focus.
  event.preventDefault();
  const text = scanned.trim();
  scanned = "";
  if (document.dispatchEvent(new CustomEvent("hams:scan", { detail: text, cancelable: true }))) open(text);
}, true);
document.addEventListener("keydown", (event) => {
  const trigger = document.querySelector(".search-trigger");
  if (!trigger || !(event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== "k") return;
  event.preventDefault();
  if (!document.querySelector("dialog[open]")) trigger.click();
});

// Also loaded as an isolated ES module on server-rendered inventory and account pages.
function workspaceNavigation() {
  return menu().map(id => ({ id, label: title(id), icon: pages[id][1], group: pages[id][2], href: url(id) }));
}

const nativeNav = document.getElementById("hams-navigation");
if (nativeNav && hamsSession) {
  role = hamsSession.role;
  const navigation = workspaceNavigation();
  const built = navigation.filter(item => hamsSession.links[item.id]);
  const path = item => new URL(item.href).pathname;
  // The page's own menu item first: /properties/create is also under /properties.
  const active = (location.pathname === new URL(hamsSession.home).pathname ? navigation[0] : built.find(item => location.pathname === path(item)))
    || built.find(item => location.pathname.startsWith(path(item) + "/"));
  window.hamsWorkflows.mount(nativeNav, {
    navigation,
    currentPage: active?.id,
    activeItem: active?.id,
    expandSidebar() {
      // On HAMS pages the menu opens for this page only; the size chosen with the menu button is kept.
      if (document.body.matches(".collapsed") && innerWidth > 850) {
        document.body.classList.remove("collapsed");
        return true;
      }
      if (!document.body.matches(".sidebar-collapse") || innerWidth < 768) return false;
      document.querySelector(".sidebar-toggle").click();
      return true;
    }
  });
}
