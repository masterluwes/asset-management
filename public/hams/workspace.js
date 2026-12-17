"use strict";

const app = document.getElementById("app");
const modal = document.getElementById("dialog");
let toastTimer;
let previewState = "Ready";
const listControls = new Map();
function stateScreen() {
  if (previewState === "Loading")
    return panel(
      "Loading workspace",
      '<div class="pad" role="status"><span>Loading view…</span><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></div>'
    );
  if (previewState === "Error")
    return panel(
      "Workspace unavailable",
      empty(
        "Unable to load this view",
        "Retry to return to the workspace.",
        "exclamation-circle"
      ) +
        '<div class="toolbar">' +
        action("Retry", "retry", "redo") +
        "</div>"
    );
  if (hamsSession && current === baseMenus[role][0]) {
    const records = document.getElementById("live-inventory").innerHTML;
    if (current === "tasks") return screen(current) + records;
    if (role === "system" || records.includes("property-dashboard")) return records;
    const actions = [["inspections","Inspect a room","Open the room checklist","clipboard-check","teal"],
         ["defects","Defect reports","Review equipment issues","flag","amber"],
         ["assignment","Assign a repair","Review unassigned work","user-plus","violet"]];
    return '<div class="live-dashboard">' + records + panel("Quick actions", shortcuts(actions)) + '</div>';
  }
  return screen(current);
}
function toast(text) {
  const node = document.getElementById("toast");
  node.textContent = text;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => (node.textContent = ""), 3300);
}
function sidebar() {
  return (
    '<aside class="sidebar" id="navigation" aria-label="Workspace sidebar">' +
    (hamsSession ? '<a href="'+esc(hamsSession.home)+'">'+brand()+'</a>' + propertyCard() : brand()) +
    '<button type="button" class="drawer-close icon-button" data-action="menu" aria-label="Close navigation">' +
    icon("times") +
    '</button><nav aria-label="Main navigation" data-workflow="navigation">' +
    "</nav>" +
    (hamsSession
      ? ""
      : '<button class="switcher" data-action="roles">' +
        icon("layer-group") +
        "<span><strong>Role preview</strong><small>Development only</small></span>" +
        icon("angle-down") +
        "</button>") +
    "</aside>"
  );
}
// Same markup as resources/views/hams/partials/property-card.blade.php.
function propertyCard() {
  const [name, code] = hamsSession.property ? hamsSession.property.split(" · ") : ["All properties", ""];
  return '<div class="property-card" title="' + esc([name, code, roles[role]].filter(Boolean).join(" · ")) + '"><span class="property-dot" aria-hidden="true"></span><div><strong>' + esc(name) +
    "</strong><small>" + (code ? esc(code) + " &middot; " : "") + esc(roles[role]) + "</small></div></div>";
}
function initials(name) {
  return name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join("").toUpperCase();
}
function profileMenu() {
  const accountName = hamsSession ? hamsSession.name : roles[role];
  return (
    // The label starts with the visible name, so voice control can say what it sees (label-content-name-mismatch).
    '<details id="account"><summary aria-label="' + esc(accountName) + ', Account menu"><span class="avatar" aria-hidden="true">' +
    initials(accountName) +
    '</span><span class="account-name">' +
    esc(accountName) +
    "</span>" +
    icon("chevron-down") +
    '</summary><div class="popover">' +
    link("profile", "My profile", "user") +
    (hamsSession
      ? '<form method="post" action="' +
        esc(hamsSession.logout) +
        '"><input type="hidden" name="_token" value="' +
        esc(hamsSession.csrf) +
        '"><button type="submit" class="plain">' +
        icon("sign-out-alt") +
        "Sign out</button></form>"
      : action("Switch role", "roles", "layer-group", "plain") +
        link("signIn", "Sign out of preview", "sign-out-alt")) +
    "</div></details>"
  );
}
function authScreen(id) {
  const notes = {
    signIn: "Access your property workspace.",
    forgot: "Request a password reset link.",
    reset: "Choose a new password for your account.",
    activate: "Set up your invited account.",
  };
  const fields = {
    signIn: field("Email", "email") + field("Password", "password"),
    forgot: field("Account email", "email"),
    reset:
      field("New password", "password") + field("Confirm password", "password"),
    activate:
      field("Display name") +
      field("New password", "password") +
      field("Confirm password", "password"),
  };
  return (
    '<main id="main" class="auth" tabindex="-1"><div>' +
    brand() +
    '<section class="panel pad"><h1>' +
    title(id) +
    "</h1><p>" +
    notes[id] +
    "</p>" +
    fields[id] +
    previewEnd(
      {
        signIn: "Sign in",
        forgot: "Send reset link",
        reset: "Reset password",
        activate: "Activate account",
      }[id]
    ) +
    '<div class="auth-links">' +
    (id === "signIn"
      ? link("forgot", "Forgot password?") +
        link("activate", "Preview invitation activation")
      : link("signIn", "Back to sign in")) +
    (id === "forgot" ? link("reset", "Preview reset screen") : "") +
    "</div></section>" +
    action("Open development role preview", "roles", "layer-group") +
    "</div></main>"
  );
}
function render(focus = false) {
  window.hamsWorkflows?.unmount();
  if (modal.open) modal.close();
  let [, requestedRole, id, origin] = location.hash.split("/");
  const priorRole = role;
  if (hamsSession && requestedRole === hamsSession.role && Object.hasOwn(hamsSession.links, id)) {
    location.replace(hamsSession.links[id]);
    return;
  }
  if (hamsSession && (requestedRole !== hamsSession.role || Object.hasOwn(authPages, id))) {
    // Signed in: another role's pages and the preview sign-in screens are off limits.
    requestedRole = hamsSession.role;
    id = origin = undefined;
    history.replaceState(null, "", "#/" + requestedRole + "/" + baseMenus[requestedRole][0]);
  }
  role = Object.hasOwn(roles, requestedRole) ? requestedRole : "property";
  if (priorRole !== role || id === "signIn") clearWorkDrafts();
  const enteringInspection = current !== "inspections" || priorRole !== role;
  current = id && /^[a-zA-Z]+$/.test(id) ? id : baseMenus[role][0];
  // Signed-in Super Admins manage real accounts on the server-rendered user access screen.
  if (hamsSession?.accessUrl && current === "admins") return location.replace(hamsSession.accessUrl);
  if (enteringInspection && current === "inspections" && role !== "maintenance" && allowed("inspections")) {
    inspectionAsset = sampleAssets.find(a=>a.tag===location.hash.split("/")[4]) || inspectionAsset;
    inspectionCondition = currentInspectionDraft().condition;
  }
  from = origin && allowed(origin) ? origin : "";
  const canSee = allowed(current);
  const heading =
    current === "dashboard" ? "Property dashboard" : title(current);
  document.title =
    (canSee || Object.hasOwn(authPages, current) ? heading : "Access denied") +
    " · HAMS";
  document.body.classList.toggle("collapsed", collapsed);
  document.body.classList.remove("drawer");
  if (Object.hasOwn(authPages, current)) app.innerHTML = authScreen(current);
  else {
    const back = children[current]
      ? from || children[current][1].find(allowed)
      : "";
    app.innerHTML =
      sidebar() +
      '<div class="scrim" data-action="menu"></div><div class="workspace"><header class="top"><div class="top-left"><button class="icon-button" data-action="menu" title="Toggle navigation" aria-label="Toggle navigation" aria-controls="navigation">' +
      icon("bars") +
      '</button><nav class="crumb" aria-label="Breadcrumb"><a href="'+url(baseMenus[role][0])+'">' +
      roles[role] +
      '</a> <b aria-hidden="true">/</b> <span aria-current="page">' +
      esc(canSee ? title(current) : "Access denied") +
      '</span></nav></div><div class="top-right">' +
      '<button class="search-trigger" data-action="search" aria-keyshortcuts="Control+K">'+icon("search")+'<span>Find a page</span><kbd>Ctrl K</kbd></button>' +
      (allowed("notifications")
        ? link("notifications", "", "bell", "icon-button bell")
        : "") +
      profileMenu() +
      '</div></header><main id="main" tabindex="-1">' +
      (canSee && back
        ? (back === "roomDetail" && current === "assetDetail" && sampleAssets.some(a => a.tag === location.hash.split("/")[4])
          ? '<a class="back" href="'+sampleRecordUrl("roomDetail",sampleAssets.find(a => a.tag === location.hash.split("/")[4]).room.number,allowed("locations") ? "locations" : "roomAssets")+'">'+icon("arrow-left")+'Back to room details</a>'
          : (back==="repairDetail" && repairForRoute() ? '<a class="back" href="'+sampleRecordUrl("repairDetail",repairForRoute().tag,role==="maintenance"?"assigned":"maintenance")+'">'+icon("arrow-left")+'Back to repair details</a>' : link(back, "Back to " + title(back), "arrow-left", "back")))
        : "") +
      '<div class="page-head"><div><h1>' +
      esc(canSee ? heading : "Access denied") +
      "</h1>" +
      '</div><div class="page-actions"></div></div>' +
      (canSee ? stateScreen() : screen("denied")) +
      "</main></div>";
    app.querySelector(".bell")?.setAttribute("aria-label", "Notifications");
  }
  app.dataset.page = canSee ? current : "";
  app.dataset.role = role;
  // Collections share one page heading and one action area.
  if (canSee && listings[current] && previewState==="Ready") {
    const collection = app.querySelector("main > .panel");
    const header = collection?.querySelector(".panel-head");
    if (header) {
      app.querySelector(".page-actions").append(...header.querySelectorAll("a,button"));
      header.remove();
      collection.classList.add("collection");
    }
  }
  const repair = repairForRoute();
  const roomAssets = sampleAssets.filter(a=>a.room===inspectionAsset?.room);
  function markInspection() {
    if(inspectionAsset && role!=="maintenance") { lastInspectionTag=inspectionAsset.tag; lastWorkType="inspection"; }
  }
  window.hamsWorkflows?.mount(app, {
    stages,
    navigation: workspaceNavigation(),
    currentPage: current,
    activeItem: menu().includes(current) ? current : children[current]?.[1].find(id=>id===from && allowed(id)) || children[current]?.[1].find(allowed),
    expandSidebar: () => {
      if (!collapsed || matchMedia("(max-width: 850px)").matches) return false;
      toggleMenu();
      return true;
    },
    initialCondition: inspectionCondition,
    setCondition: (value) => {
      inspectionCondition = value;
      currentInspectionDraft().condition = value;
      markInspection();
      const summary = document.getElementById("room-inspection-summary");
      if (summary) summary.innerHTML = inspectionSummary();
    },
    initialNote: current === "inspections" ? currentInspectionDraft().note : "",
    setNote: value => { currentInspectionDraft().note = value; markInspection(); },
    assetLabel: !inspectionAsset || role === "maintenance" ? "" : inspectionAsset.name + " · " + inspectionAsset.tag,
    progressEditor: current === "progress",
    repairDraft:getRepairDraft(repair?.tag || "preview"),
    updateRepair: (key,value) => {
      const tag = repair?.tag || "preview";
      repairDrafts.set(tag,{...getRepairDraft(tag),[key]:value});
      if(repair){ lastRepairTag=tag; lastWorkType="repair"; }
    },
    repairRows: current === "assigned" ? repairRows.filter(r => ["Assigned","In Progress"].includes(r.stage))
      : current === "dashboard" ? repairRows.filter(r => r.stage !== "Verified") : repairRows, repairStage:repair?.stage, queuePage:current, recordHref:sampleRecordUrl, resume:resumeWork(),
    queueFilter:filters.get(role+"/"+current+"/queue") || {search:"",stage:""},
    rememberFilter:value=>filters.set(role+"/"+current+"/queue",value),
    step:!inspectionAsset || role==="maintenance"?null:{room:inspectionAsset.room.number,index:roomAssets.indexOf(inspectionAsset),total:roomAssets.length,name:inspectionAsset.name,tag:inspectionAsset.tag},
    activeRole: role, roleName: roles[role], assets: sampleAssets,
    hrefFor: (id) => allowed(id) ? url(id, current) : "",
    initialQueue: filters.get(role + "/dashboard/Priorities"),
    rememberQueue: (value) => filters.set(role + "/dashboard/Priorities", value),
  });
  syncSidebar();
  const controls = app.querySelectorAll(".filters input,.filters select");
  const saved = listControls.get(role + "/" + current) || [];
  controls.forEach((control, i) => {
    if (saved[i] !== undefined) control.value = saved[i];
  });
  refreshSampleListing();
  if (focus) {
    window.scrollTo(0, 0);
    document.getElementById("main").focus({ preventScroll: true });
  }
}
function syncSidebar() {
  const mobile = matchMedia("(max-width: 850px)").matches;
  const side = app.querySelector(".sidebar");
  if (side) side.inert = mobile && !document.body.classList.contains("drawer");
  app
    .querySelector('.top [data-action="menu"]')
    ?.setAttribute(
      "aria-expanded",
      String(mobile ? document.body.classList.contains("drawer") : !collapsed)
    );
}
function dialog(titleText, body) {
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
function roleOptions() {
  return (
    '<div class="role-list">' +
    Object.entries(roles)
      .map(
        ([id, name]) =>
          '<button data-role="' +
          id +
          '" aria-pressed="' +
          (role === id) +
          '">' +
          icon(
            {
              property: "hotel",
              staff: "clipboard-check",
              maintenance: "tools",
              system: "server",
            }[id]
          ) +
          name +
          icon(role === id ? "check" : "chevron-right") +
          "</button>"
      )
      .join("") +
    "</div>"
  );
}
function grantScreen() {
  dialog(
    "Role preview",
    "<p>Choose a development workspace. Permissions apply only to this preview.</p>" +
      roleOptions() +
      (optional[role]
        ? "<fieldset><legend>Individual grants</legend>" +
          Object.entries(optional[role])
            .map(
              ([id, name]) =>
                '<label class="check"><input type="checkbox" data-grant="' +
                id +
                '" ' +
                (grants[role].has(id) ? "checked" : "") +
                ">" +
                name +
                "</label>"
            )
            .join("") +
          "</fieldset>"
        : "") +
      '<div class="state-controls"><label>Display state<select id="preview-state">' +
      ["Ready", "Loading", "Error"]
        .map(
          (value) =>
            "<option " +
            (value === previewState ? "selected" : "") +
            ">" +
            value +
            "</option>"
        )
        .join("") +
      "</select></label>" +
      action("Open workspace", "openRole", "arrow-right", "button primary") +
      "</div>"
  );
}
function userForm(admin) {
  return (
    field("Name") +
    field("Email", "email") +
    (admin
      ? select("Property") + "<p>Role: Property Admin</p>"
      : '<label>Role<select id="invite-role"><option value="staff">Staff</option><option value="maintenance">Maintenance Personnel</option></select></label><div id="invite-grants">' +
        checkboxes(Object.values(optional.staff)) +
        "</div>") +
    previewEnd("Send invitation")
  );
}
const dialogs = {
  addAsset: ["assets", "Add asset", assetForm],
  editAsset: ["assets", "Edit asset", assetForm],
  move: [
    "assets",
    "Move asset",
    () =>
      facts(["Current floor", "Current room"]) +
      select("Destination floor") +
      select("Destination room") +
      previewEnd("Confirm move"),
  ],
  retire: [
    "assets",
    "Retire asset",
    () =>
      field("Reason for retirement", "textarea") +
      previewEnd("Confirm retirement"),
  ],
  addFloor: [
    "locations",
    "Add floor",
    () => field("Floor name") + previewEnd("Save floor"),
  ],
  addRoom: [
    "locations",
    "Add room",
    () =>
      select("Floor", sampleFloors) +
      field("Room number") +
      select("Room type",sampleRooms.map(r=>r.type)) +
      previewEnd("Save room"),
  ],
  assign: [
    "assignment",
    "Assign repair",
    () =>
      facts(["Defect", "Room", "Asset"], demoMode ? {Defect:repairRows.find(r=>r.stage==="Reported").issue,Room:"101",Asset:"TV remote"} : {}) +
      select("Maintenance personnel", demoMode ? ["Ben Cruz"] : [], demoMode ? "Select technician" : "No personnel available") +
      facts(["Assigned open repairs"],demoMode ? {"Assigned open repairs":String(repairRows.filter(r=>["Assigned","In Progress"].includes(r.stage)).length)} : {}) +
      field("Assignment note", "textarea") +
      previewEnd("Assign repair"),
  ],
  invite: ["users", "Invite property user", () => userForm(false)],
  inviteAdmin: [
    "admins",
    "Invite property administrator",
    () => userForm(true),
  ],
  revoke: [
    "users",
    "Revoke property access",
    () =>
      "<p>Revoking access removes this user’s access to the assigned property.</p>" +
      field("Reason", "textarea") +
      previewEnd("Confirm revocation"),
  ],
  backup: [
    "backups",
    "Back up system",
    () =>
      facts(["Last successful backup", "Backup size"]) +
      previewEnd("Start backup"),
  ],
  restore: [
    "backups",
    "Restore backup",
    () =>
      select("Backup", demoMode ? ["2026-12-10 02:00"] : [],demoMode ? "Choose backup" : "No backups available") +
      previewEnd("Confirm restore"),
  ],
};
function toggleMenu() {
  if (matchMedia("(max-width: 850px)").matches) {
    const opening = document.body.classList.toggle("drawer");
    if (opening) {
      syncSidebar();
      app.querySelector("nav a")?.focus();
    } else app.querySelector('.top button[data-action="menu"]')?.focus();
  } else {
    collapsed = !collapsed;
    document.body.classList.toggle("collapsed", collapsed);
  }
  syncSidebar();
}
function searchResults(query) {
  const ids = menu().filter((id) =>
    title(id).toLowerCase().includes(query.trim().toLowerCase())
  );
  return ids.length
    ? ids.map((id) => link(id, title(id), pages[id][1])).join("")
    : empty("No matching pages", "Try another page name.", "search");
}
document.addEventListener("click", (event) => {
  const el = event.target.closest("button,[data-action],a");
  if (!el) return;
  if (el.closest(".sidebar nav") && el.tagName === "A" && el.hash === location.hash && document.body.classList.contains("drawer")) toggleMenu();
  if (el.closest("dialog") && el.tagName === "A") modal.close();
  if (el.dataset.role) {
    role = el.dataset.role;
    grantScreen();
    modal.querySelector('[aria-pressed="true"]')?.focus();
    return;
  }
  const cmd = el.dataset.action;
  if (!cmd || (hamsSession && cmd === "roles")) return;
  if (["previousAsset","nextAsset"].includes(cmd) && current==="inspections" && role!=="maintenance" && allowed("inspections")) {
    const roomAssets=sampleAssets.filter(a=>a.room===inspectionAsset?.room);
    const next=roomAssets[roomAssets.indexOf(inspectionAsset)+(cmd==="nextAsset"?1:-1)];
    if(next){
      const picker=app.querySelector('[data-sample-picker="Asset"]');
      picker.value=next.tag;
      changeInspectionAsset(picker);
      const heading=app.querySelector(".condition-picker legend");
      // React mounts after the workspace has replaced the previous step.
      requestAnimationFrame(()=>{const target=heading || app.querySelector(".condition-picker legend"); if(target){target.tabIndex=-1;target.focus();}});
    }
    return;
  }
  if (cmd === "menu") toggleMenu();
  else if (cmd === "retry") {
    previewState = "Ready";
    render(true);
  } else if (cmd === "roles") {
    dialogOriginalRole = role;
    grantScreen();
  } else if (cmd === "close") modal.close();
  else if (cmd === "openRole") {
    const chosen = role;
    previewState = document.getElementById("preview-state").value;
    dialogOriginalRole = null;
    modal.close();
    clearWorkDrafts();
    location.hash = url(baseMenus[chosen][0]);
    render(true);
    toast(roles[chosen] + " preview opened");
  } else if (cmd === "search") {
    dialog(
      "Find a page",
      '<label>Page name<input id="page-search" type="search"></label><div class="search-results" id="matches">' +
        searchResults("") +
        "</div>"
    );
    document.getElementById("page-search").focus();
  } else if (dialogs[cmd] && allowed(dialogs[cmd][0]))
    dialog(dialogs[cmd][1], dialogs[cmd][2]());
});
let dialogOriginalRole = null;
modal.addEventListener("close", () => {
  if (dialogOriginalRole !== null) {
    role = dialogOriginalRole;
    dialogOriginalRole = null;
    render();
  }
});
document.addEventListener("input", (e) => {
  if(e.target.closest(".filters")) refreshSampleListing();
  if (e.target.closest(".filters"))
    listControls.set(
      role + "/" + current,
      [...app.querySelectorAll(".filters input,.filters select")].map(
        (c) => c.value
      )
    );
  if (e.target.id === "page-search")
    document.getElementById("matches").innerHTML = searchResults(
      e.target.value
    );
});
document.addEventListener("change", (e) => {
  if(e.target.dataset.samplePicker) changeInspectionAsset(e.target);
  if (e.target.id === "invite-role")
    document.getElementById("invite-grants").innerHTML = checkboxes(
      Object.values(optional[e.target.value])
    );
  if (e.target.dataset.grant) {
    const id = e.target.dataset.grant;
    if (e.target.checked) grants[role].add(id);
    else grants[role].delete(id);
  }
  if (e.target.id === "decision")
    document.getElementById("rejection").hidden = e.target.selectedIndex !== 1;
});
document.addEventListener("keydown", (e) => {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase()==="k" && !modal.open && app.querySelector(".search-trigger")) {
    e.preventDefault(); app.querySelector(".search-trigger").click(); return;
  }
  if (document.body.classList.contains("drawer") && !modal.open) {
    if (e.key === "Escape") toggleMenu();
    if (e.key === "Tab") {
      const items = app.querySelectorAll(".sidebar a,.sidebar button");
      if (e.shiftKey && document.activeElement === items[0]) {
        e.preventDefault();
        items[items.length - 1].focus();
      }
      if (!e.shiftKey && document.activeElement === items[items.length - 1]) {
        e.preventDefault();
        items[0].focus();
      }
    }
  }
  if (e.key === "Escape" && document.getElementById("account")?.open)
    document.getElementById("account").open = false;
});
document.addEventListener("click", (e) => {
  const account = document.getElementById("account");
  if (account?.open && !account.contains(e.target)) account.open = false;
});
window.addEventListener("hashchange", () => render(true));
matchMedia("(max-width: 850px)").addEventListener("change", () => {
  document.body.classList.remove("drawer");
  syncSidebar();
});
render();
