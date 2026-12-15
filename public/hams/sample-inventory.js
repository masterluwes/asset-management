"use strict";
const sampleFloors = [...new Set(sampleRooms.map((room) => room.floor))];
const sampleCategories = [
  ...new Set(sampleAssets.map((asset) => asset.category)),
];
const repairRows = sampleRepairs.map(repair => {
  const asset = sampleAssets.find(item=>item.tag===repair.tag);
  return {...repair, name:asset.name, room:asset.room.number};
});

function sampleRecordUrl(id, key, origin = current) {
  return url(id, origin) + "/" + encodeURIComponent(key);
}
function sampleRecordLink(id, key, text) {
  return allowed(id)
    ? '<a href="' + sampleRecordUrl(id, key) + '">' + esc(text) + "</a>"
    : esc(text);
}
function sampleTable(columns, rows) {
  if (!rows.length)
    return empty(
      "No matching results",
      "Try another room or search term.",
      "search"
    );
  return (
    '<table class="sample-table"><thead><tr>' +
    columns.map((c) => '<th scope="col">' + c + "</th>").join("") +
    "</tr></thead><tbody>" +
    rows
      .map(
        (row) =>
          "<tr>" +
          row
            .map(
              (cell, i) =>
                '<td data-label="' + columns[i] + '">' + cell + "</td>"
            )
            .join("") +
          "</tr>"
      )
      .join("") +
    "</tbody></table>"
  );
}
function sampleAssetTable(assets) {
  const symbols = { Entertainment: "tv", Accessories: "gamepad", "Climate control": "snowflake", Appliances: "plug", Security: "lock" };
  return sampleTable(
    ["Asset", "Location", "Category", "Lifecycle", "Condition"],
    assets.map((a) => [
      '<div class="inventory-identity"><span class="inventory-symbol">'+icon(symbols[a.category])+'</span><div>'+sampleRecordLink("assetDetail", a.tag, a.name)+'<small>'+a.tag+'</small></div></div>',
      'Room '+a.room.number+'<small class="inventory-floor">'+a.room.floor+'</small>',
      a.category,
      a.status,
      '<span class="inventory-condition" data-working="'+(a.condition==="Working")+'">'+a.condition+'</span>',
    ])
  );
}
function sampleInventoryListing(id) {
  const rooms = id === "locations";
  const filters =
    '<label>Search<input type="search" placeholder="'+(rooms ? 'Room number or room type' : 'Asset, tag or room number')+'"></label>' +
    select("Floor", sampleFloors, "All floors") +
    select(
      "Room",
      sampleRooms.map((r) => r.number),
      "All rooms"
    ) +
    (id === "assets"
      ? '<details class="inventory-extra"><summary>More filters</summary><div>'+select("Category", sampleCategories, "All categories") +
        field("Asset tag") +
        select("Lifecycle status", lifecycle, "All statuses")+'</div></details>'
      : "");
  let controls = "";
  if (rooms)
    controls =
      action("Add floor", "addFloor", "plus") +
      action("Add room", "addRoom", "plus", "button primary");
  if (id === "assets")
    controls = action("Add asset", "addAsset", "plus", "button primary");
  return panel(
    listings[id][0],
    '<div class="filters inventory-filters">' + filters + '</div><div class="inventory-summary"><span id="sample-count" role="status"></span><button type="button" id="clear-inventory">Clear filters</button></div><div id="sample-results"></div>',
    controls
  );
}
function refreshSampleListing() {
  refreshDemoListing();
  const output = document.getElementById("sample-results");
  if (!output) return;
  const controls = [...app.querySelectorAll(".filters input,.filters select")];
  const floor = controls[1].value;
  const roomSelect = controls[2];
  for (const option of roomSelect.options) {
    const room = sampleRooms.find(r=>r.number===option.value);
    option.hidden = option.disabled = Boolean(room && floor && room.floor !== floor);
  }
  if (roomSelect.selectedOptions[0]?.disabled) roomSelect.value = "";
  const [search, , number, category, tag, status] = controls.map(el => el.value);
  const terms = search.trim().toLowerCase().split(/\s+/).filter(Boolean);
  const matches = text => terms.every(term => text.toLowerCase().includes(term));
  const advanced = app.querySelector(".inventory-extra");
  if (advanced && (category || tag || status)) advanced.open = true;
  const roomMatches = (room) =>
    (!floor || room.floor === floor) && (!number || room.number === number);
  let records, content;
  if (current === "locations") {
    records = sampleRooms.filter(
      (r) =>
        roomMatches(r) &&
        matches("Room " + r.number + " " + r.floor + " " + r.type)
    );
    content = sampleTable(
      ["Room", "Floor", "Room type", "Assets"],
      records.map((r) => [
        sampleRecordLink("roomDetail", r.number, "Room " + r.number),
        r.floor,
        r.type,
        r.equipment.length,
      ])
    );
  } else {
    records = sampleAssets.filter(
      (a) =>
        roomMatches(a.room) &&
        (!category || category === a.category) &&
        (!status || status === a.status) &&
        (!tag || a.tag.toLowerCase().includes(tag.trim().toLowerCase())) &&
        matches([
          a.name,
          a.tag,
          "Room " + a.room.number,
          a.room.floor,
          a.category,
          a.condition,
        ]
          .join(" "))
    );
    content = sampleAssetTable(records);
  }
  const available = current === "locations" ? sampleRooms.length : sampleAssets.length;
  const rooms = current === "locations";
  output.innerHTML = available ? content : table(
    rooms ? ["Room","Floor","Room type","Assets"] : ["Asset","Location","Category","Lifecycle","Condition"],
    rooms ? "No rooms available" : "No assets registered"
  ) + '<div class="list-foot">'+link(rooms ? "roomDetail" : "assetDetail",rooms ? "Preview room details" : "Preview asset details","","button")+'</div>';
  document.getElementById("sample-count").textContent = records.length + " of " +
    (rooms ? sampleRooms.length + " rooms" : sampleAssets.length + " assets");
  document.getElementById("sample-count").hidden = !available;
  const clear = document.getElementById("clear-inventory");
  clear.disabled = !controls.some(el => el.value);
  clear.onclick = () => {
    for (const el of controls) el.value = "";
    controls[0].dispatchEvent(new Event("input", {bubbles:true}));
    controls[0].focus();
  };
}
function sampleAssetInfo() {
  const key = location.hash.split("/")[4];
  const a = sampleAssets.find((item) => item.tag === key);
  if (!a)
    return facts([
      "Asset tag",
      "Category",
      "Floor",
      "Room",
      "Lifecycle status",
      "Last inspection condition",
    ]);
  return facts(
    [
      "Asset",
      "Asset tag",
      "Category",
      "Floor",
      "Room",
      "Lifecycle status",
      "Last inspection condition",
    ],
    {
      Asset: a.name,
      "Asset tag": a.tag,
      Category: a.category,
      Floor: a.room.floor,
      Room: a.room.number,
      "Lifecycle status": a.status,
      "Last inspection condition": a.condition,
    }
  );
}
function sampleRoomInfo() {
  if (role === "maintenance")
    return panel("Assigned rooms", empty("No rooms assigned", "", "building"));
  const room = sampleRooms.find(
    (r) => r.number === location.hash.split("/")[4]
  );
  if (!room)
    return panel(
      "Room information",
      empty("Select a room", "", "building")
    );
  return (
    panel(
      "Room " + room.number,
      facts(["Floor", "Room type", "Assets"], {
        Floor: room.floor,
        "Room type": room.type,
        Assets: room.equipment.length,
      })
    ) +
    panel(
      "Room inventory",
      sampleAssetTable(sampleAssets.filter((a) => a.room === room))
    )
  );
}

// Only property-wide inspection previews can browse the sample inventory.
let inspectionAsset = sampleAssets[0];
const inspectionDrafts = new Map();
const repairDrafts = new Map();
let lastInspectionTag = "", lastRepairTag = "", lastWorkType = "";
function repairForRoute() {
  return repairRows.find(r=>r.tag===location.hash.split("/")[4]);
}
function resumeWork() {
  const repair=repairRows.find(r=>r.tag===lastRepairTag);
  const asset=sampleAssets.find(a=>a.tag===lastInspectionTag);
  const repairResume=repair && allowed("progress") && Object.values(getRepairDraft(repair.tag)).some(Boolean)
    ? {context:"Room "+repair.room+" · "+repair.name,detail:repair.issue,label:"Continue repair",href:sampleRecordUrl("progress",repair.tag,current)} : null;
  const hasRoomDraft = asset && sampleAssets.some(a=>a.room===asset.room && Object.values(inspectionDrafts.get(role+"/"+a.tag) || {}).some(Boolean));
  const inspectionResume=hasRoomDraft && allowed("inspections")
    ? {context:"Room "+asset.room.number+" · "+asset.name,detail:"Room inspection in progress",label:"Continue inspection",href:sampleRecordUrl("inspections",asset.tag,current)} : null;
  return (lastWorkType==="repair" && repairResume) || inspectionResume || repairResume;
}
function getRepairDraft(tag) {
  return repairDrafts.get(tag) || {stage:"",action:"",remarks:""};
}
function clearWorkDrafts() {
  inspectionDrafts.clear();
  inspectionAsset = sampleAssets[0];
  inspectionCondition = "";
  repairDrafts.clear();
  lastInspectionTag = lastRepairTag = lastWorkType = "";
}
function inspectionKey() {
  return role + "/" + (inspectionAsset?.tag || "preview");
}
function currentInspectionDraft() {
  const key = inspectionKey();
  if (!inspectionDrafts.has(key)) inspectionDrafts.set(key,{condition:"",note:""});
  return inspectionDrafts.get(key);
}
function inspectionSummary() {
  if (role === "maintenance") return empty("No rooms assigned for inspection","","clipboard-list");
  if (!inspectionAsset) return empty("No rooms available", "Rooms appear here once a property inventory is available.", "building");
  const room = inspectionAsset.room;
  const rows = sampleAssets.filter(a=>a.room===room).map(a=>{
    const draft = inspectionDrafts.get(role+"/"+a.tag);
    const row = [esc(a.name),esc(a.tag),esc(draft?.condition || "Unchecked")];
    if(current === "inspectReview") row.push(esc(draft?.note || "—"));
    return row;
  });
  const done = rows.filter(row=>row[2]!=="Unchecked").length;
  return facts(["Floor","Room","Completed","Remaining"],{Floor:room.floor,Room:room.number,Completed:String(done),Remaining:String(rows.length-done)})+
    sampleTable(current === "inspectReview" ? ["Asset","Tag","Condition","Inspection notes"] : ["Asset","Tag","Condition"],rows);
}
function sampleInspectionPicker() {
  if (!inspectionAsset) return panel("Room selection",
    '<div class="formgrid">'+select("Floor",[],"No floors available")+select("Room",[],"No rooms available")+"</div>");
  const room = inspectionAsset.room;
  function picker(label, values, selected) {
    return (
      "<label>" +
      label +
      '<select data-sample-picker="' +
      label +
      '">' +
      values
        .map(
          ([key, name]) =>
            '<option value="' +
            key +
            '"' +
            (key === selected ? " selected" : "") +
            ">" +
            name +
            "</option>"
        )
        .join("") +
      "</select></label>"
    );
  }
  const inRoom = sampleAssets.filter((a) => a.room === room);
  return (
    panel(
      "Room selection",
      '<div class="formgrid">' +
        picker(
          "Floor",
          sampleFloors.map((f) => [f, f]),
          room.floor
        ) +
        picker(
          "Room",
          sampleRooms
            .filter((r) => r.floor === room.floor)
            .map((r) => [r.number, "Room " + r.number]),
          room.number
        ) +
        picker(
          "Asset",
          inRoom.map((a) => [a.tag, a.name + " · " + a.tag]),
          inspectionAsset.tag
        ) +
        "</div>"
    )
  );
}
function changeInspectionAsset(control) {
  const value = control.value;
  const kind = control.dataset.samplePicker;
  inspectionAsset = sampleAssets.find((a) =>
    kind === "Floor"
      ? a.room.floor === value
      : kind === "Room"
      ? a.room.number === value
      : a.tag === value
  );
  inspectionCondition = currentInspectionDraft().condition;
  if (sampleAssets.some(a => a.room===inspectionAsset.room && Object.values(inspectionDrafts.get(role+"/"+a.tag) || {}).some(Boolean))) lastInspectionTag = inspectionAsset.tag;
  render();
  app.querySelector('[data-sample-picker="' + kind + '"]')?.focus();
}
