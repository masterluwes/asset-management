const { test } = require("node:test");
const assert = require("node:assert/strict");
const { chromium } = require("playwright");

test("HAMS workflows retain navigation context and respect preview permissions", async () => {
  const browser = await chromium.launch({ channel: process.env.CHROME_CHANNEL || "chrome" });
  try {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    await page.route("**/inventory-data.js", route => route.fulfill({
      path: require.resolve("./fixtures/inventory.js"), contentType: "application/javascript"
    }));
    const errors = [];
    const writes = [];
    page.on("pageerror", error => errors.push(error.message));
    page.on("request", request => {
      if (request.method() !== "GET") writes.push(request.method());
    });
    const preview = new URL(process.env.HAMS_PREVIEW_URL || "http://localhost:8000/hams/index.html");
    const base = preview.href;
    await page.goto(base);
    await page.getByRole("link", { name: "Room 101", exact: true }).click();
    await page.getByRole("link", { name: "TV remote", exact: true }).click();
    await page.getByText("101-RC-01", { exact: true }).waitFor();
    await page.getByRole("link", { name: "Back to room details" }).click();
    await page.getByRole("heading", { name: "Room 101", exact: true }).waitFor();
    await page.goto(base + "#/property/assets");
    await page.getByRole("combobox", {name:"Room", exact:true}).selectOption("102");
    await page.getByRole("searchbox").fill("aircon");
    assert.equal(await page.locator(".sample-table tbody tr").count(), 1);
    await page.getByText("102-AC-01", {exact:true}).waitFor();
    await page.getByRole("button", {name:"Clear filters"}).click();
    await page.getByRole("searchbox").fill("102 aircon");
    await page.getByText("1 of 21 assets", {exact:true}).waitFor();
    await page.getByRole("button", {name:"Clear filters"}).click();
    await page.getByRole("combobox", {name:"Room", exact:true}).selectOption("101");
    await page.getByRole("combobox", {name:"Floor", exact:true}).selectOption("Floor 2");
    assert.equal(await page.getByRole("combobox", {name:"Room", exact:true}).inputValue(), "");
    await page.getByText("10 of 21 assets", {exact:true}).waitFor();
    await page.getByText("More filters", {exact:true}).click();
    await page.getByRole("combobox", {name:"Category", exact:true}).selectOption("Security");
    await page.getByRole("link", {name:"Room safe", exact:true}).click();
    await page.goBack();
    await page.getByText("1 of 21 assets", {exact:true}).waitFor();
    for (const width of [375,390,768,1024,1280,1440]) {
      await page.setViewportSize({width,height:844});
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
    }
    await page.setViewportSize({width:390,height:844});
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
    await page.goto(base);
    await page.getByRole("button", { name: "Defects", exact: true }).click();
    await page.getByRole("link", { name: "View defect reports" }).click();
    await page.goBack();
    await page.locator(".attention-lines").getByText("Room 102 · Aircon", {exact:true}).waitFor();
    await page.getByRole("link", { name: /Inspect a room/ }).click();
    await page.getByRole("combobox", {name:"Room", exact:true}).selectOption("102");
    await page.getByRole("combobox", {name:"Asset", exact:true}).selectOption("102-AC-01");
    await page.getByRole("button", { name: "Missing", exact: true }).click();
    await page.getByRole("link", { name: "Preview linked report" }).click();
    await page.getByText("Missing", { exact: true }).waitFor();
    await page.getByText("Aircon · 102-AC-01", {exact:true}).waitFor();
    await page.goto(base + "#/maintenance/repairDetail");
    await page.getByLabel("Preview a workflow stage").selectOption("Resolved");
    assert.equal(await page.locator('.journey [aria-current="step"] strong').innerText(), "Resolved");
    assert.equal(await page.locator('.journey [data-state="Completed"]').count(), 3);
    assert.equal(await page.getByRole("link", { name: "Preview verification" }).count(), 0);
    await page.goto(base + "#/system/repairDetail");
    await page.getByRole("heading", { name: "Access denied", exact: true }).waitFor();
    assert.equal(await page.locator("main [data-workflow]").count(), 0);
    await page.goto(base+"#/system/overview");
    await page.getByRole("link",{name:"Provision property",exact:true}).click();
    assert.ok(await page.getByRole("button",{name:"Provision property",exact:true}).isDisabled());
    await page.goto(base+"#/system/overview");
    await page.locator(".console-layout").getByRole("link",{name:/Technical audit logs/}).click();
    await page.getByRole("heading",{name:"Technical audit logs",exact:true}).waitFor();
    await page.goto(base+"#/property/defects");
    await page.getByRole("searchbox").fill("102");
    await page.getByRole("link",{name:"View details"}).click();
    await page.getByText("Fan runs, but the room does not cool.",{exact:true}).waitFor();
    await page.getByRole("link",{name:"View repair details"}).click();
    await page.getByRole("heading",{name:"Room 102 · Aircon",exact:true}).waitFor();
    assert.deepEqual(errors, []);
    assert.deepEqual(writes, []);
  } finally {
    await browser.close();
  }
});
