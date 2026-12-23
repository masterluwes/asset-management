const { test } = require("node:test");
const assert = require("node:assert/strict");
const { readFileSync } = require("node:fs");
const { join } = require("node:path");
const vm = require("node:vm");

// The signed-in home and menu title of a Maintenance account, from the links the server gives it (TI2-178).
function maintenanceHome(links) {
  const home = { dataset: { workflow: "shift" }, innerHTML: "" };
  const context = vm.createContext({
    window: { hamsSession: { role: "maintenance", home: "/workspace", links } },
    document: { getElementById: () => null, addEventListener: () => {} },
    AbortController,
    home: { querySelectorAll: () => [home] },
  });
  for (const file of ["navigation.js", "workflows.js"]) {
    vm.runInContext(readFileSync(join(__dirname, "../../public/hams", file), "utf8"), context);
  }
  const title = vm.runInContext(
    'role = "maintenance"; window.hamsWorkflows.mount(home, { activeRole: role, hrefFor: id => allowed(id) ? url(id) : "" }); title("inspections")',
    context
  );
  return { html: home.innerHTML, title };
}

test("Maintenance with room inspections as extra work gets the Staff home", () => {
  const { html, title } = maintenanceHome({ profile: "/p", locations: "/l", roomAssets: "/room-assets", inspections: "/inspections" });
  assert.match(html, /Room operations/);
  assert.match(html, /href="\/inspections"[^>]*>Inspect a room/);
  assert.match(html, /href="\/room-assets"/);
  assert.doesNotMatch(html, /repair queue|Assigned inspections/i);
  assert.equal(title, "Room inspections");
});

test("Maintenance without extra work is told there are no repairs yet and sent to Floors and rooms", () => {
  const { html, title } = maintenanceHome({ profile: "/p", locations: "/l" });
  assert.match(html, /<h2>No repairs to show yet<\/h2>/);
  assert.match(html, /href="\/l" class="button primary">Floors and rooms/);
  assert.doesNotMatch(html, /Your repair queue/);
  assert.doesNotMatch(html, /Room assets/);
  assert.equal(title, "Assigned inspections");
});

test("Maintenance with a repair list keeps its queue first", () => {
  const { html } = maintenanceHome({ profile: "/p", locations: "/l", assigned: "/a" });
  assert.match(html, /Your repair queue/);
  assert.match(html, /href="\/a" class="button primary">Assigned repairs/);
});
