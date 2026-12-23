"use strict";

// Interactive HAMS workspace widgets in plain JavaScript (the project does not use React).
// workspace.js calls hamsWorkflows.mount(app, props) after each render and unmount() before
// the next one; each element with data-workflow="<name>" becomes the matching widget below.
(() => {
  const esc = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
  const icon = (name) => '<i class="fas fa-' + esc(name) + '" aria-hidden="true"></i>';
  // An empty link target leaves the href off, as the React version did.
  const href = (url) => (url ? ' href="' + esc(url) + '"' : "");
  const options = (values) => values.map((v) => "<option>" + esc(v) + "</option>").join("");
  // Select the option with this value, or the first option when none matches.
  function choose(select, value) {
    const match = [...select.options].find((o) => o.value === value);
    (match || select.options[0]).selected = true;
  }

  const queues = [
    ["All items", "clipboard-check", "No items need attention", "activity", "View activity history"],
    ["Defects", "flag", "No defects need attention", "defects", "View defect reports"],
    ["Inspections", "clipboard-list", "No inspections need attention", "inspections", "Open room inspections"],
    ["Repairs", "tools", "No repairs need attention", "maintenance", "View maintenance queue"],
  ];

  function priorities(el, { hrefFor, initialQueue, rememberQueue, repairRows }, signal) {
    let selected = initialQueue || queues[0][0];
    function outcome() {
      const [, , message, target, label] = queues.find(([name]) => name === selected) || queues[0];
      if (repairRows.length > 0 && ["All items", "Defects", "Repairs"].includes(selected)) {
        return (
          '<div class="attention-lines" aria-live="polite">' +
          repairRows
            .map(
              (r) =>
                "<a" + href(hrefFor("repairDetail") + "/" + r.tag) + "><div><strong>Room " + esc(r.room) + " · " + esc(r.name) +
                "</strong><small>" + esc(r.issue) + "</small></div><span>" + esc(r.stage) + "</span></a>"
            )
            .join("") +
          '<a class="queue-section-link"' + href(hrefFor(target)) + ">" + esc(label) + " " + icon("arrow-right") + "</a></div>"
        );
      }
      return (
        '<div class="queue-outcome" aria-live="polite"><strong>' + esc(message) + "</strong>" +
        (hrefFor(target) ? "<a" + href(hrefFor(target)) + ">" + esc(label) + " " + icon("arrow-right") + "</a>" : "") +
        "</div>"
      );
    }
    el.innerHTML =
      '<div class="queue-filters" role="group" aria-label="Filter priorities">' +
      queues.map(([name]) => '<button aria-pressed="' + (selected === name) + '">' + esc(name) + "</button>").join("") +
      "</div>" + outcome();
    el.addEventListener("click", (event) => {
      const button = event.target.closest(".queue-filters button");
      if (!button) return;
      selected = button.textContent;
      rememberQueue(selected);
      el.querySelectorAll(".queue-filters button").forEach((b) => b.setAttribute("aria-pressed", String(b === button)));
      el.lastElementChild.outerHTML = outcome();
    }, { signal });
  }

  const outcomes = {
    Working: ["check-circle", "Operating as expected", "Include this asset in the inspection summary."],
    Defective: ["exclamation-circle", "A repair may be needed", "Describe the problem in a linked defect report."],
    Missing: ["question-circle", "Asset could not be located", "Report the missing item for property follow-up."],
  };

  function condition(el, { initialCondition, setCondition, initialNote, setNote, hrefFor, assetLabel, step }, signal) {
    let selected = initialCondition;
    function result() {
      if (!selected) return "";
      const report = selected !== "Working" && hrefFor("inspectionDefect");
      const [symbol, heading, detail] = outcomes[selected];
      return (
        '<div class="workflow-result">' + icon(symbol) + "<div><strong>" + esc(heading) + "</strong><p>" + esc(detail) + "</p>" +
        (report ? "<a" + href(report) + ">Preview linked report " + icon("arrow-right") + "</a>" : "") + "</div></div>"
      );
    }
    el.innerHTML =
      '<div class="workflow-body">' +
      (step
        ? '<div class="step-meta"><strong>Room ' + esc(step.room) + "</strong><span>Asset " + (step.index + 1) + " of " + step.total +
          '</span><progress aria-label="Position in room checklist" value="' + (step.index + 1) + '" max="' + step.total + '"></progress></div>'
        : "") +
      '<fieldset class="condition-picker"><legend>' + esc(step?.name || assetLabel || "How did you find the asset?") + "</legend>" +
      (step ? '<small class="asset-serial">' + esc(step.tag) + "</small>" : "") +
      "<div>" +
      Object.entries(outcomes)
        .map(([name, [symbol]]) => '<button type="button" aria-pressed="' + (name === selected) + '">' + icon(symbol) + esc(name) + "</button>")
        .join("") +
      "</div></fieldset>" +
      '<label for="inspection-note">Inspection notes</label>' +
      '<textarea id="inspection-note" rows="3" placeholder="Describe what you observed">' + esc(initialNote) + "</textarea>" +
      '<div aria-live="polite">' + result() + "</div></div>";
    el.addEventListener("click", (event) => {
      const button = event.target.closest(".condition-picker button");
      if (!button) return;
      selected = button.textContent;
      el.querySelectorAll(".condition-picker button").forEach((b) => b.setAttribute("aria-pressed", String(b === button)));
      el.querySelector('[aria-live="polite"]').innerHTML = result();
      setCondition(selected);
    }, { signal });
    el.addEventListener("input", (event) => {
      if (event.target.id === "inspection-note") setNote(event.target.value);
    }, { signal });
  }

  const instructions = {
    Reported: "The reported defect is ready for triage.",
    Assigned: "A maintenance team member has been assigned to the repair.",
    "In Progress": "Maintenance records the action taken and progress on the repair.",
    Resolved: "Repair work is complete and awaits verification.",
    Verified: "The repair outcome has been checked and the workflow is complete.",
  };

  function journey(el, { stages, progressEditor, repairDraft, updateRepair, repairStage }, signal) {
    let selected = progressEditor ? repairDraft.stage : repairStage || "";
    function steps() {
      const index = stages.indexOf(selected);
      return stages
        .map((stage, i) => {
          const state = !selected ? "" : i === index ? "Current" : i < index ? "Completed" : "Upcoming";
          return (
            '<li data-state="' + state + '"' + (i === index ? ' aria-current="step"' : "") + '><span class="journey-mark">' +
            icon(state === "Completed" ? "check" : "circle") + "</span><div><strong>" + esc(stage) + "</strong> " +
            (state ? '<small class="status-badge">' + state + "</small>" : "") +
            '<small class="byline">Responsible person — · Date —</small></div></li>'
          );
        })
        .join("");
    }
    const result = () =>
      selected
        ? '<div class="workflow-result">' + icon("route") + "<div><strong>" + esc(selected) + "</strong><p>" + esc(instructions[selected]) + "</p></div></div>"
        : "";
    el.innerHTML =
      '<div class="workflow-body"><label>' + (progressEditor ? "Next status" : "Preview a workflow stage") +
      '<select><option value="">Select a stage</option>' + options(progressEditor ? ["In Progress", "Resolved"] : stages) + "</select></label>" +
      '<ol class="journey">' + steps() + "</ol>" +
      '<div aria-live="polite">' + result() + "</div>" +
      (progressEditor
        ? '<div class="repair-fields">' +
          [["action", "Action taken"], ["remarks", "Remarks"]]
            .map(([key, label]) => '<div><label for="repair-' + key + '">' + label + '</label><textarea id="repair-' + key + '" rows="3">' + esc(repairDraft[key]) + "</textarea></div>")
            .join("") +
          "</div>"
        : "") +
      "</div>";
    choose(el.querySelector("select"), selected);
    el.addEventListener("change", (event) => {
      if (event.target.tagName !== "SELECT") return;
      selected = event.target.value;
      if (progressEditor) updateRepair("stage", selected);
      el.querySelector(".journey").innerHTML = steps();
      el.querySelector('[aria-live="polite"]').innerHTML = result();
    }, { signal });
    el.addEventListener("input", (event) => {
      const key = event.target.id?.replace("repair-", "");
      if (event.target.tagName === "TEXTAREA" && (key === "action" || key === "remarks")) updateRepair(key, event.target.value);
    }, { signal });
  }

  const workActions = {
    inspections: ["clipboard-check", "Inspect a room", "Check the condition of each asset in the room."],
    assigned: ["wrench", "Assigned repairs", "Review your assignments and update repair progress."],
    reportDefect: ["flag", "Report a defect", "Identify the asset and describe the problem."],
    roomAssets: ["boxes", "Room assets", "Look up equipment by room or asset tag."],
    history: ["history", "Inspection history", "Read previous room inspection records."],
    verification: ["check-double", "Verify repairs", "Review resolved work and record a decision."],
    reports: ["chart-bar", "Reports and exports", "Preview reports by period and location."],
    work: ["tools", "Maintenance work list", "Browse reported and assigned issues."],
    completed: ["check-circle", "Completed repairs", "Review completed work."],
    notifications: ["bell", "Notifications", "Check your workspace inbox."],
    locations: ["building", "Floors and rooms", "See the floors and rooms of your property."],
    profile: ["user-circle", "My profile", "Review account settings and sessions."],
  };

  function shift(el, { activeRole, hrefFor, resume }) {
    // Maintenance Personnel with room inspections as extra work (TI2-178) get the Staff home; only they have Room assets.
    const maintenance = activeRole === "maintenance" && !hrefFor("roomAssets");
    const ids = (maintenance
      ? ["assigned", "work", "completed", "reportDefect", "inspections", "locations", "notifications", "profile"]
      : ["inspections", "reportDefect", "roomAssets", "history", "verification", "reports", "notifications", "profile"]
    ).filter((id) => hrefFor(id));
    // Until the repair pages exist (no link to them), the banner says so instead of promising a queue.
    const maintenanceTitle = hrefFor("assigned") || hrefFor("work") ? "Your repair queue" : "No repairs to show yet";
    const actionInfo = (id) =>
      maintenance && id === "inspections" ? ["clipboard-check", "Assigned inspections", "Review rooms assigned to you."] : workActions[id];
    const first = ids[0];
    const rest = resume ? ids : ids.slice(1);
    const [, label, hint] = actionInfo(first);
    el.innerHTML =
      '<div class="shift-home ' + (maintenance ? "repair-shift" : "room-shift") + '"><section class="shift-lead"><div><h2>' +
      esc(resume?.context || (maintenance ? maintenanceTitle : "Room operations")) + "</h2><p>" + esc(resume?.detail || hint) + "</p></div>" +
      "<a" + href(resume?.href || hrefFor(first)) + ' class="button primary">' + esc(resume?.label || label) + " " + icon("arrow-right") + "</a></section>" +
      '<section aria-label="Workspace actions" class="shift-actions">' +
      rest
        .map((id) => {
          const [symbol, title, detail] = actionInfo(id);
          return "<a" + href(hrefFor(id)) + '><span class="shift-icon">' + icon(symbol) + "</span><span><strong>" + esc(title) +
            "</strong><small>" + esc(detail) + "</small></span>" + icon("angle-right") + "</a>";
        })
        .join("") +
      "</section></div>";
  }

  function repairQueue(el, { repairRows, queuePage, recordHref, queueFilter, rememberFilter }, signal) {
    let filter = queueFilter;
    const detailPage = queuePage === "defects" ? "defectDetail" : "repairDetail";
    function results() {
      const terms = filter.search.toLowerCase().trim().split(/\s+/);
      const rows = repairRows.filter(
        (r) => (!filter.stage || r.stage === filter.stage) && terms.every((term) => [r.room, r.name, r.tag, r.issue, r.stage].join(" ").toLowerCase().includes(term))
      );
      const emptyMessage = repairRows.length ? "No matching repairs"
        : queuePage === "defects" ? "No defects reported"
        : queuePage === "assigned" ? "No maintenance tasks assigned"
        : "No repairs recorded";
      return (
        (repairRows.length > 0 ? '<p class="queue-total" role="status">' + rows.length + " of " + repairRows.length + " repairs</p>" : "") +
        rows
          .map(
            (r) =>
              '<article class="repair-line"><div><h3>Room ' + esc(r.room) + " <span>·</span> " + esc(r.name) + '</h3><small class="asset-serial">' + esc(r.tag) +
              "</small><p>" + esc(r.issue) + '</p></div><span class="repair-status">' + esc(r.stage) + '</span><div class="repair-links">' +
              "<a" + href(recordHref(detailPage, r.tag)) + ">View details</a>" +
              (["assigned", "maintenance"].includes(queuePage) ? '<a class="button primary"' + href(recordHref("progress", r.tag)) + ">Update progress</a>" : "") +
              "</div></article>"
          )
          .join("") +
        (rows.length
          ? ""
          : '<div class="empty" role="status"><strong>' + emptyMessage + "</strong>" +
            (repairRows.length > 0
              ? '<button class="button">Clear filters</button>'
              : "<a" + href(recordHref(detailPage, "")) + ">Preview " + (queuePage === "defects" ? "defect" : "repair") + " details</a>") +
            "</div>")
      );
    }
    el.innerHTML =
      '<div class="repair-queue"><div class="queue-tools">' +
      '<label>Search<input placeholder="Room, asset or issue" type="search" value="' + esc(filter.search) + '"></label>' +
      '<label>Repair status<select><option value="">All statuses</option>' + options(["Reported", "Assigned", "In Progress", "Resolved", "Verified"]) + "</select></label>" +
      "</div>" + results() + "</div>";
    const queue = el.firstElementChild;
    const search = queue.querySelector("input");
    const stage = queue.querySelector("select");
    choose(stage, filter.stage);
    function update(next) {
      filter = next;
      rememberFilter(next);
      while (queue.lastElementChild !== queue.firstElementChild) queue.lastElementChild.remove();
      queue.insertAdjacentHTML("beforeend", results());
    }
    search.addEventListener("input", () => {
      search.setAttribute("value", search.value);
      update({ ...filter, search: search.value });
    }, { signal });
    stage.addEventListener("change", () => update({ ...filter, stage: stage.value }), { signal });
    el.addEventListener("click", (event) => {
      if (!event.target.closest(".empty button")) return;
      search.value = "";
      search.setAttribute("value", "");
      choose(stage, "");
      update({ search: "", stage: "" });
    }, { signal });
  }

  function defectLocation(el, { assets }, signal) {
    let floor = "", room = "", tag = "";
    const floors = [...new Set(assets.map((a) => a.room.floor))];
    function fields() {
      const rooms = [...new Set(assets.filter((a) => a.room.floor === floor).map((a) => a.room.number))];
      return (
        '<label>Floor<select><option value="">Select floor</option>' + options(floors) + "</select></label>" +
        "<label>Room<select" + (floor ? "" : ' disabled=""') + '><option value="">Select room</option>' + options(rooms) + "</select></label>" +
        "<label>Asset<select" + (room ? "" : ' disabled=""') + '><option value="">Select asset</option>' +
        assets.filter((a) => a.room.number === room).map((a) => '<option value="' + esc(a.tag) + '">' + esc(a.name) + " · " + esc(a.tag) + "</option>").join("") +
        "</select></label>"
      );
    }
    el.innerHTML = '<section class="panel"><header class="panel-head"><h2>Asset location</h2></header><div class="formgrid">' + fields() + "</div></section>";
    const grid = el.querySelector(".formgrid");
    function draw(focusIndex) {
      // Redrawing replaces the dropdowns, so hand focus back to the one the user was in.
      const hadFocus = grid.contains(document.activeElement);
      grid.innerHTML = fields();
      const selects = grid.querySelectorAll("select");
      [floor, room, tag].forEach((value, i) => choose(selects[i], value));
      if (hadFocus) selects[focusIndex].focus();
    }
    grid.addEventListener("change", (event) => {
      const index = [...grid.querySelectorAll("select")].indexOf(event.target);
      if (index === 0) [floor, room, tag] = [event.target.value, "", ""];
      if (index === 1) [room, tag] = [event.target.value, ""];
      if (index === 2) tag = event.target.value;
      draw(index);
    }, { signal });
  }

  const sectionIcons = {
    "Property operations": "building", Maintenance: "tools", Administration: "briefcase",
    "System administration": "server", "Technical operations": "sliders-h", Account: "user-circle",
  };

  function navigation(el, { navigation: items, activeItem, currentPage, expandSidebar }, signal) {
    const activeSection = items.find((item) => item.id === activeItem)?.group;
    let open = activeSection === "Workspace" ? null : activeSection;
    const groups = new Map();
    for (const item of items) {
      if (!groups.has(item.group)) groups.set(item.group, []);
      groups.get(item.group).push(item);
    }
    const destination = (item) =>
      "<a" + href(item.href) + ' title="' + esc(item.label) + '"' +
      (currentPage === item.id ? ' aria-current="page"' : "") + (activeItem === item.id ? ' class="active"' : "") + ">" +
      icon(item.icon) + "<span>" + esc(item.label) + "</span></a>";
    el.innerHTML = Array.from(groups, ([group, members]) => {
      if (group === "Workspace") return '<div class="nav-group nav-home">' + members.map(destination).join("") + "</div>";
      const panelId = "nav-" + group.toLowerCase().replaceAll(" ", "-");
      const expanded = open === group;
      return (
        '<div class="nav-group nav-section"><button type="button" class="section-toggle" title="' + esc(group) + '" data-group="' + esc(group) +
        '" aria-controls="' + panelId + '" aria-expanded="' + expanded + '" data-current="' + (activeSection === group) + '">' +
        icon(sectionIcons[group]) + "<span>" + esc(group) + '</span><i aria-hidden="true" class="fas fa-chevron-right disclosure-arrow"></i></button>' +
        '<div id="' + panelId + '" class="section-links"' + (expanded ? "" : ' hidden=""') + ">" + members.map(destination).join("") + "</div></div>"
      );
    }).join("");
    el.addEventListener("click", (event) => {
      const toggle = event.target.closest(".section-toggle");
      if (!toggle) return;
      const group = toggle.dataset.group;
      const wasCompact = expandSidebar();
      open = wasCompact || open !== group ? group : null;
      el.querySelectorAll(".section-toggle").forEach((button) => {
        const expanded = button.dataset.group === open;
        button.setAttribute("aria-expanded", String(expanded));
        document.getElementById(button.getAttribute("aria-controls")).hidden = !expanded;
      });
    }, { signal });
  }

  const widgets = { navigation, priorities, condition, journey, shift, defectLocation, repairQueue };
  let mounted = [];

  window.hamsWorkflows = {
    mount(container, props) {
      container.querySelectorAll("[data-workflow]").forEach((element) => {
        const controller = new AbortController();
        widgets[element.dataset.workflow](element, props, controller.signal);
        mounted.push([element, controller]);
      });
    },
    // The workspace replaces the page after this, so each widget only drops its listeners and markup.
    unmount() {
      mounted.forEach(([element, controller]) => {
        controller.abort();
        element.replaceChildren();
      });
      mounted = [];
    },
  };
})();
