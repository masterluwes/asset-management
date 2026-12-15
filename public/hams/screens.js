"use strict";

function metrics(items) {
  return (
    '<div class="metrics">' +
    items
      .map(
        ([name, symbol, color, target, count]) => {
          const contents = '<div class="metric-heading"><span class="tile ' + color + '">' +
            icon(symbol) + '</span><span>' + name + '</span></div><div class="metric-value"><strong>' + (count ?? "—") + '</strong>' +
            (target ? icon('arrow-right') : '') + '</div>';
          return target && allowed(target)
            ? '<a class="metric" href="' + url(target) + '">' + contents + '</a>'
            : '<article class="metric">' + contents + '</article>';
        }
      )
      .join("") +
    "</div>"
  );
}
function shortcuts(items) {
  return (
    '<div class="shortcuts">' +
    items
      .filter(([id]) => allowed(id))
      .map(
        ([id, name, hint, symbol, color]) =>
          '<a href="' +
          url(id, current) +
          '"><span class="tile ' +
          color +
          '">' +
          icon(symbol) +
          "</span><span><strong>" +
          name +
          "</strong><small>" +
          hint +
          "</small></span>" +
          icon("chevron-right") +
          "</a>"
      )
      .join("") +
    "</div>"
  );
}
function roomDirectory() {
  const floors = sampleFloors.map(floor => {
    const rooms = sampleRooms.filter(room => room.floor === floor);
    return '<section class="floor-row"><h3>'+esc(floor)+'</h3><div class="floor-rooms">'+rooms.map(room => {
      const assets = sampleAssets.filter(asset => asset.room === room);
      const issues = assets.filter(asset => asset.condition !== "Working").length;
      const status = issues ? issues+(issues===1?" asset needs attention":" assets need attention") : "All working";
      return '<div class="room-entry">'+sampleRecordLink("roomDetail",room.number,"Room "+room.number)+
        '<small>'+esc(room.type)+' &middot; '+assets.length+' assets</small><span class="room-condition" data-attention="'+Boolean(issues)+'">'+status+'</span></div>';
    }).join("")+'</div></section>';
  }).join("");
  return panel("Rooms by floor", floors || empty("No rooms available"), link("locations","View all rooms"));
}
function shiftRecords() {
  if (!demoMode) return "";
  if (role === "maintenance") {
    const assigned = repairRows.filter(r=>["Assigned","In Progress"].includes(r.stage));
    return panel("Current assignments",sampleTable(["Room","Equipment","Status"],assigned.map(r=>
      ["Room "+r.room,sampleRecordLink("repairDetail",r.tag,r.name),r.stage])),link("assigned","View assignments"));
  }
  return allowed("history") ? panel("Recent inspections",sampleTable(listings.history[1],demoListingRows("history")),link("history","View history")) : "";
}
function dashboard() {
  const resume = resumeWork();
  const items = [
    ["assets", "Browse assets", "Find equipment by room", "boxes", "violet"],
    [
      "inspections",
      "Inspect a room",
      "Open the room checklist",
      "clipboard-check",
      "teal",
    ],
    [
      "assignment",
      "Assign a repair",
      "Review unassigned work",
      "tools",
      "amber",
    ],
  ];
  return (
    (resume ? '<section class="admin-resume"><div><small>Current draft</small><strong>'+esc(resume.context)+'</strong></div><a class="button primary" href="'+resume.href+'">'+resume.label+'</a></section>' : "") + metrics([
      ["Registered assets", "boxes", "violet", "assets", sampleAssets.length || null],
      ["Open defects", "flag", "rose", "defects",repairRows.filter(r=>r.stage !== "Verified").length || null],
      ["Assets under maintenance", "tools", "amber", "maintenance", sampleAssets.length ? sampleAssets.filter(a => a.status === "For Maintenance").length : null],
      ["Property rooms", "building", "teal", "locations", sampleRooms.length || null],
    ]) +
    '<div class="dashboard-grid"><div>' +
    panel(
      "Needs attention",
      '<div data-workflow="priorities"></div>'
    ) +
    "</div><div>" +
    panel("Quick actions", shortcuts(items)) +
    "</div></div>" +
    roomDirectory() +
    '<details class="dashboard-breakdown"'+(sampleRooms.length ? ' open' : '')+'><summary>Property breakdown</summary><div class="dashboard-grid"><div>' +
    panel(
      "Asset condition overview",
      !sampleAssets.length ? empty("No asset conditions recorded") : '<div class="condition-chart">'+conditions.map((condition,i)=>{
        const count=sampleAssets.filter(a=>a.condition===condition).length;
        return '<div><span>'+condition+'</span><span class="condition-scale"><i class="d'+i+'" style="width:'+100*count/sampleAssets.length+'%"></i></span><b>'+count+'</b></div>';
      }).join("")+'</div>'
    ) +
    "</div><div>" +
    panel("Maintenance status", facts(stages,!repairRows.length ? {} : Object.fromEntries(stages.map(s=>[s,String(repairRows.filter(r=>r.stage===s).length)])))) +
    "</div></div>" +
    '</details><div class="equal">' +
    panel(
      "Repairs waiting for verification",
      demoMode ? sampleTable(listings.verification[1],demoListingRows("verification")) : empty("No resolved repairs to verify", "", "check-double"),
      link("verification", "View queue")
    ) +
    panel(
      "Recent activity",
      demoMode ? sampleTable(listings.activity[1],demoListingRows("activity")) : empty("No activity recorded", "", "history"),
      link("activity", "View history")
    ) +
    "</div>"
  );
}
const listings = {
  assets: [
    "Asset directory",
    ["Asset tag", "Category", "Floor / Room", "Lifecycle status", "Condition"],
    "No assets registered yet",
    "boxes",
  ],
  roomAssets: [
    "Room inventory",
    ["Asset tag", "Category", "Room", "Condition"],
    "No room assets available",
    "boxes",
  ],
  locations: [
    "Property locations",
    ["Floor", "Room", "Room type", "Assets"],
    "No rooms available",
    "building",
  ],
  history: [
    "Inspection records",
    ["Room", "Inspector", "Submitted", "Conditions"],
    "No inspections recorded",
    "clipboard-check",
  ],
  defects: [
    "Reported defects",
    ["Asset", "Room", "Problem type", "Reporter", "Status"],
    "No defects reported",
    "flag",
  ],
  maintenance: [
    "Repair queue",
    ["Asset", "Room", "Problem", "Assigned to", "Status"],
    "No repairs recorded",
    "tools",
  ],
  work: [
    "Reported assets",
    ["Asset", "Room", "Problem", "Status"],
    "No defective assets reported",
    "tools",
  ],
  assigned: [
    "Your assignments",
    ["Asset", "Room", "Assignment date", "Status"],
    "No maintenance tasks assigned",
    "wrench",
  ],
  assignment: [
    "Unassigned defects",
    ["Asset", "Room", "Problem", "Reported"],
    "No repairs awaiting assignment",
    "user-plus",
  ],
  verification: [
    "Resolved repairs",
    ["Asset", "Room", "Action taken", "Resolved by"],
    "No repairs waiting for verification",
    "check-double",
  ],
  completed: [
    "Completed work",
    ["Asset", "Room", "Resolved", "Verified"],
    "No completed repairs",
    "check-circle",
  ],
  users: [
    "Property users",
    ["Name", "Role", "Permissions", "Status"],
    "No users found",
    "users",
  ],
  properties: [
    "Property directory",
    ["Property", "Property administrator", "Status"],
    "No properties provisioned",
    "hotel",
  ],
  admins: [
    "Administrator accounts",
    ["Administrator", "Property", "Invitation", "Status"],
    "No administrator accounts",
    "user-shield",
  ],
  audit: [
    "Technical events",
    ["Date", "Administrator", "Action", "Result"],
    "No technical events recorded",
    "history",
  ],
  activity: [
    "Property activity",
    ["Date", "Person", "Action", "Location"],
    "No activity recorded",
    "history",
  ],
  notifications: [
    "Inbox",
    ["Date", "Notification", "Status"],
    "No notifications",
    "bell",
  ],
  backups: [
    "Backup history",
    ["Started", "Size", "Result", "Completed"],
    "No backups available",
    "database",
  ],
  lists: [
    "Reference values",
    ["List", "Value", "Status"],
    "No reference values available",
    "list",
  ],
};
function demoListingRows(id) {
  const stage = {assignment:"Reported", verification:"Resolved", completed:"Verified"}[id];
  if (stage) return repairRows.filter(r => r.stage === stage).map(r => {
    const target = id === "verification" ? "verifyDetail" : "repairDetail";
    return [sampleRecordLink(target,r.tag,r.name), "Room "+r.room,
      id === "assignment" ? r.issue : id === "verification" ? r.action : "2026-12-09",
      id === "verification" ? "Ben Cruz" : "2026-12-10"];
  });
  const records = {
    history:[["Room 101","Mia Santos","2026-12-10","2 working, 1 defective"],["Room 102","Mia Santos","2026-12-10","3 working, 1 defective"]],
    users:[["Ana Reyes","Property Admin","Property administration","Active"],["Mia Santos","Staff","Room inspections","Active"],["Ben Cruz","Maintenance Personnel","Assigned repairs","Active"]],
    properties:[["Harbor House","Ana Reyes","Active"]],
    admins:[["Ana Reyes","Harbor House","Accepted","Active"]],
    audit:[["2026-12-09","System administrator","Provisioned Harbor House","Success"]],
    activity:[["2026-12-10","Mia Santos","Reported TV remote defect","Room 101"],["2026-12-10","Ben Cruz","Replaced TV cable","Room 103"]],
    notifications:role === "maintenance" ? [["2026-12-10","Room 102 aircon assigned for repair","Unread"]] : [["2026-12-10","Room 103 TV repair ready for verification","Unread"]],
    backups:[["2026-12-10 02:00","24 MB","Success","2026-12-10 02:01"]],
    lists:[...sampleCategories.map(c=>["Asset categories",c,"Active"]), ...sampleRooms.map(r=>["Room types",r.type,"Active"]),["Problem types","Physical damage","Active"],...conditions.map(c=>["Conditions",c,"Active"])]
  };
  return records[id] || [];
}
function refreshDemoListing() {
  const target = document.getElementById("demo-results");
  if (!target) return;
  const [search,...filters] = app.querySelectorAll(".filters input,.filters select");
  const rows = demoListingRows(current).filter(row => {
    const words = row.join(" ").replace(/<[^>]*>/g,"").toLowerCase();
    if (!search.value.toLowerCase().trim().split(/\s+/).every(word=>words.includes(word))) return false;
    return filters.every((field,i)=>{
      if (!field.value) return true;
      if (field.type === "date") {
        const date = current === "history" ? row[2] : row[0];
        return i === 0 ? date >= field.value : date <= field.value;
      }
      return current === "completed" ? field.value === "Verified" : row.includes(field.value);
    });
  });
  target.innerHTML = sampleTable(listings[current][1],rows);
}
function listing(id) {
  const [heading, columns, message, symbol] = listings[id];
  let filtersHtml = "",
    actions = "",
    detail = "";
  if (["assets", "roomAssets", "locations"].includes(id)) return sampleInventoryListing(id);
  if (["maintenance","assigned","work","defects"].includes(id)) return panel(heading,'<div data-workflow="repairQueue"></div>',
    id==="defects"?link("defectForm","Report a defect","plus","button primary"):"");
  if (id === "completed") {
    filtersHtml =
      filtersHtml +
      select(
        "Repair status",
        ["Resolved", "Verified"],
        "All statuses"
      );
    detail = link("repairDetail", "Preview repair details", "eye", "button");
  }
  if (id === "assignment")
    actions = action(
      "Preview assignment",
      "assign",
      "user-plus",
      "button primary"
    );
  if (id === "verification")
    actions = link(
      "verifyDetail",
      "Preview verification",
      "check-double",
      "button primary"
    );
  if (id === "users") {
    actions = action("Invite user", "invite", "user-plus", "button primary");
    filtersHtml =
      select(
        "Role",
        ["Property Admin", "Staff", "Maintenance Personnel"],
        "All roles"
      ) +
      select(
        "Account status",
        ["Invited", "Active", "Revoked"],
        "All statuses"
      );
    detail = link("userDetail", "Preview user details", "eye", "button");
  }
  if (id === "properties")
    actions = link("provisioning", "Add property", "plus", "button primary");
  if (id === "admins")
    actions = action("Invite administrator", "inviteAdmin", "user-plus");
  if (id === "backups")
    actions =
      action("Preview backup", "backup", "database") +
      action("Preview restore", "restore", "history");
  if (id === "lists")
    filtersHtml = select(
      "Reference list",
      ["Asset categories", "Room types", "Problem types", "Conditions"],
      "All lists"
    );
  if (["history", "audit", "activity"].includes(id))
    filtersHtml = field("From", "date") + field("To", "date");
  return (
    panel(
      heading,
      '<div class="filters">' +
        field("Search", "search") +
        filtersHtml +
        "</div>" +
        (demoMode ? '<div id="demo-results"></div>' : table(columns, message, symbol)) +
        (detail ? '<div class="list-foot">'+detail+'</div>' : ""),
      actions
    )
  );
}
function inspection() {
  const roomAssets=sampleAssets.filter(a=>a.room===inspectionAsset?.room);
  const position=roomAssets.indexOf(inspectionAsset);
  const guided=Boolean(inspectionAsset) && role!=="maintenance";
  return (
    (role !== "maintenance" ? sampleInspectionPicker() : panel(
      "Room selection",
      '<div class="formgrid">' +
        select("Floor", [], "No floors available") +
        select("Room", [], "No rooms available") +
        "</div>" +
        facts(["Property", "Room type", "Room assets"])
    ) +
    panel(
      "Inspection checklist",
      '<div class="progress"><span>Completed <b>—</b></span><span>Remaining <b>—</b></span></div><div class="track"></div>' +
        empty("No assets available to inspect", "", "clipboard-list")
    )) +
    panel(
      "Asset condition",
      '<div data-workflow="condition"></div>'
    ) +
    (guided ? '<details class="checklist-details"><summary>Room checklist</summary><div id="room-inspection-summary">'+inspectionSummary()+'</div></details>' : "") +
    '<div class="sticky-actions">' +
    (guided && position>0 ? action("Previous asset","previousAsset","arrow-left") : "") +
    link(
      "inspectReview",
      "Review inspection",
      "arrow-right",
      guided && position<roomAssets.length-1 ? "button" : "button primary"
    ) +
    (guided && position<roomAssets.length-1 ? action("Next asset","nextAsset","arrow-right","button primary") : "") +
    "</div>"
  );
}
function defectForm(auto) {
  return (
    (auto ? "" : '<div data-workflow="defectLocation"></div>') +
    panel(
      auto ? "From inspection" : "Report context",
      facts(
        auto
          ? [
              "Property",
              "Floor",
              "Room",
              "Asset",
              "Reporter",
              "Reported date",
              "Condition",
            ]
          : ["Property", "Reporter", "Reported date"],
        auto && inspectionAsset && role !== "maintenance" ? { Condition: inspectionCondition, Floor: inspectionAsset.room.floor, Room: inspectionAsset.room.number, Asset: inspectionAsset.name + " · " + inspectionAsset.tag } : { Condition: inspectionCondition }
      )
    ) +
    panel(
      "Problem details",
      '<div class="formgrid">' +
        (auto
          ? ""
          : select("Condition", ["Defective", "Missing"])) +
        select("Problem type", ["Not working","Physical damage","Missing item","Other"], "Select problem type") +
        select("Severity · optional", [], "Pending confirmation") +
        (auto ? '<div><label for="inspection-description">Description</label><textarea id="inspection-description" rows="3">'+esc(currentInspectionDraft().note)+'</textarea></div>' : field("Description", "textarea")) +
        '</div><div class="attachment">' +
        icon("paperclip") +
        " Photo or video attachment · Optional preview</div>" +
        previewEnd("Submit report")
    )
  );
}
function assetForm() {
  return (
    '<div class="formgrid">' +
    field("Asset tag") +
    select("Category",sampleCategories) +
    field("Model") +
    field("Serial number") +
    select("Lifecycle status", lifecycle) +
    select("Floor",sampleFloors) +
    select("Room",sampleRooms.map(r=>r.number)) +
    "</div>" +
    facts(["Last inspection condition"]) +
    previewEnd("Save asset")
  );
}
function repairDetail() {
  const repair = repairForRoute();
  return (
    panel(
      repair ? "Room "+repair.room+" · "+repair.name : "Repair summary",
      facts([
        "Asset",
        "Room",
        "Problem type",
        "Current status",
        "Assigned to",
        "Assigned by",
      ],repair ? {Asset:repair.name,Room:repair.room,"Problem type":repair.issue,"Current status":repair.stage,"Assigned to":repair.stage==="Reported"?"Unassigned":"Ben Cruz"} : {})
    ) +
    panel(
      "Repair timeline",
      '<div data-workflow="journey"></div>'
    ) +
    panel(
      "Work record",
      facts(["Action taken", "Remarks"],repair?.action ? {"Action taken":repair.action} : {}) +
        '<div class="toolbar">' +
        (role === "maintenance" && ["work","completed"].includes(from) ? "" : repair ? '<a class="button primary" href="'+sampleRecordUrl("progress",repair.tag,"repairDetail")+'">Update progress</a>' : link("progress", "Update progress", "edit", "button")) +
        link("verifyDetail", "Preview verification", "check-double", "button") +
        "</div>"
    )
  );
}
function reports() {
  return (
    panel(
      "Report options",
      formSection("Report and format",select("Report type", [
          "Asset inventory",
          "Room inspections",
          "Defects",
          "Maintenance",
          "Monthly summary",
        ]) +
        select("Format", ["CSV", "PDF"])) +
        formSection("Period and location",field("From", "date") +
        field("To", "date") +
        select("Floor", sampleFloors, "All floors") +
        select("Room", sampleRooms.map(r=>r.number), "All rooms")) +
        previewEnd("Export report")
    ) +
    panel(
      "Monthly report",
      '<div class="formgrid">' +
        field("Reporting month", "month") +
        "</div>" +
        empty(
          "No monthly report available",
          "Report contents and recipients are awaiting approval.",
          "calendar-alt"
        )
    ) +
    panel(
      "Report history",
      table(
        ["Report", "Period", "Format", "Created"],
        "No reports available",
        "file-alt"
      )
    )
  );
}
function settings() {
  return panel(
    role === "system" ? "Platform preferences" : "Property preferences",
    '<div class="formgrid">' +
      field(role === "system" ? "System name" : "Property name") +
      select("Time zone", [], "Use configured time zone") +
      select("Language", ["English"]) +
      "</div>" +
      previewEnd("Save settings")
  );
}
function screen(id) {
  if (listings[id]) return listing(id);
  switch (id) {
    case "dashboard":
      return dashboard();
    case "overview":
      return '<div class="console-layout">'+
        panel("Property administration",shortcuts([
          ["properties","Property directory","Review property records and provisioning status","hotel","violet"],
          ["admins",hamsSession?.accessUrl ? "User access" : "Administrator accounts",hamsSession?.accessUrl ? "Invite Property Admins and revoke or restore accounts" : "Manage invitations for property administrators","user-shield","violet"],
          ["lists","Reference lists","Review system-wide categories and reference values","list","violet"]
        ]),link("provisioning","Provision property","plus","button primary"))+
        panel("Technical operations",shortcuts([
          ["health","System health","Monitor service availability","heartbeat","teal"],
          ["backups","Backup and restore","Review backup results and restore options","database","teal"],
          ["audit","Technical audit logs","Inspect system administration events","history","teal"]
        ]))+'</div>'+panel("System monitoring",facts(["Application status","Database connection","Last backup","Last health check"]))+
        panel("Recent technical activity",demoMode ? sampleTable(listings.audit[1],demoListingRows("audit")) : empty("No technical events recorded","","history"),link("audit","View log"));
    case "tasks": return '<div data-workflow="shift"></div>'+shiftRecords();
    case "assetForm":
      return panel("Asset information", assetForm());
    case "assetDetail":
      return (
        panel(
          "Asset information",
          sampleAssetInfo() +
            (allowed("assets")
              ? '<div class="toolbar">' +
                action("Edit asset", "editAsset", "edit") +
                action("Move asset", "move", "exchange-alt") +
                action("Retire asset", "retire", "archive") +
                "</div>"
              : "")
        ) +
        panel(
          "Asset history",
          empty("No asset history recorded", "", "history")
        )
      );
    case "roomDetail": return sampleRoomInfo();
    case "inspections":
      return inspection();
    case "inspectReview":
      return panel(
        "Inspection summary",
        inspectionSummary() +
          previewEnd("Submit inspection")
      );
    case "reportDefect":
    case "defectForm":
    case "inspectionDefect":
      return defectForm(id === "inspectionDefect");
    case "defectDetail":
      if (repairForRoute()) {
        const r=repairForRoute();
        return panel("Room "+r.room+" · "+r.name, facts(["Asset tag","Room","Condition","Description","Status"],{"Asset tag":r.tag,Room:r.room,Condition:"Defective",Description:r.issue,Status:r.stage})+
          '<div class="toolbar"><a class="button" href="'+sampleRecordUrl("repairDetail",r.tag,"defects")+'">View repair details</a></div>')+
          panel("Attachments",empty("No attachments","","paperclip"));
      }
      return (
        panel(
          "Defect information",
          facts([
            "Property",
            "Floor",
            "Room",
            "Asset",
            "Problem type",
            "Condition",
            "Severity",
            "Description",
            "Reporter",
            "Reported date",
            "Status",
          ])
        ) + panel("Attachments", empty("No attachments", "", "paperclip"))
      );
    case "repairDetail":
      return repairDetail();
    case "progress":
      return panel(
        repairForRoute() ? "Room "+repairForRoute().room+" · "+repairForRoute().name : "Repair progress",
        '<div data-workflow="journey"></div>' +
          '<div class="attachment">' +
          icon("paperclip") +
          " Repair photo or video · Optional preview</div>" +
          previewEnd("Save progress")
      );
    case "verifyDetail":
      const resolved = repairForRoute() || repairRows.find(r=>r.stage === "Resolved");
      return panel(
        "Repair verification",
        facts([
          "Asset",
          "Room",
          "Action taken",
          "Resolved by",
          "Resolved date",
        ], resolved ? {Asset:resolved.name,Room:resolved.room,"Action taken":resolved.action,"Resolved by":"Ben Cruz","Resolved date":"2026-12-10"} : {}) +
          '<div class="pad"><label>Verification decision<select id="decision"><option>Confirm repair</option><option>Reject repair</option></select></label><div id="rejection" hidden>' +
          field("Reason for rejection", "textarea") +
          "<p>Proposed outcome: return to In Progress for further repair.</p></div></div>" +
          previewEnd("Submit verification")
      );
    case "reports":
      return reports();
    case "userDetail":
      return panel(
        "Account information",
        facts(["Name", "Email", "Property", "Role", "Account status"], demoMode ? {Name:"Mia Santos",Email:"mia@example.test",Property:"Harbor House",Role:"Staff","Account status":"Active"} : {}) +
          '<div class="pad">' +
          checkboxes(Object.values(optional.staff)) +
          "</div>" +
          previewEnd("Save permissions") +
          '<div class="toolbar">' +
          action("Revoke property access", "revoke", "user-times") +
          "</div>"
      );
    case "profile":
      return (
        panel(
          "Profile settings",
          '<div class="formgrid">' +
            field("Display name") +
            field("Email", "email") +
            "</div>" +
            facts(["Current role", "Account status"],{"Current role":roles[role]}) +
            previewEnd("Save profile")
        ) +
        panel(
          "Account security",
          '<div class="toolbar">' +
            link("sessions", "View sessions", "desktop", "button") +
            "</div>"
        )
      );
    case "sessions":
      return panel(
        "Signed-in devices",
        table(
          ["Device", "Last active", "Session status"],
          "No sessions available",
          "desktop"
        )
      );
    case "settings":
      return settings();
    case "provisioning":
      return panel(
        "Property information",
        formSection("Property details",field("Property name")+field("Location")) +
          formSection("Initial administrator",field("Administrator name")+field("Administrator email","email")) +
          previewEnd("Provision property")
      );
    case "health":
      return (
        panel(
          "Service monitoring",
          facts([
            "Application status",
            "Database connection",
            "Storage availability",
            "Last health check",
          ])
        ) +
        panel(
          "Technical incidents",
          empty("No health events available", "", "heartbeat")
        )
      );
    default:
      return (
        empty(
          "Access denied",
          "This page is outside the current role’s permissions.",
          "lock"
        ) + link(menu()[0], "Return to workspace", "arrow-left", "button")
      );
  }
}
