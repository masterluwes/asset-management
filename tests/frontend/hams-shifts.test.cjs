const { test } = require("node:test");
const assert = require("node:assert/strict");
const { chromium } = require("playwright");

const preview = new URL(process.env.HAMS_PREVIEW_URL || "http://localhost:8000/hams/index.html");
const base = preview.href;
const routes = {
  staff: ["tasks","inspections","inspectReview","history","reportDefect","inspectionDefect","roomAssets","roomDetail","assetDetail","verification","verifyDetail","reports","notifications","profile","sessions"],
  maintenance: ["tasks","work","assigned","repairDetail","progress","completed","reportDefect","inspections","inspectReview","inspectionDefect","notifications","profile","sessions"],
};
const combo = (page,name) => page.getByRole("combobox",{name,exact:true});

for (const role of Object.keys(routes)) {
  test(role+" preview features, role permissions and responsive navigation", async () => {
    const browser = await chromium.launch({channel:process.env.CHROME_CHANNEL || "chrome"});
    try {
      const page = await browser.newPage({viewport:{width:1280,height:900}});
      await page.route("**/inventory-data.js", route => route.fulfill({
        path: require.resolve("./fixtures/inventory.js"), contentType: "application/javascript"
      }));
      page.setDefaultTimeout(6000);
      const issues=[];
      page.on("pageerror",error=>issues.push(error.message));
      page.on("response",r=>{if(r.status()>=400) issues.push(r.url());});
      page.on("request",r=>{if(r.method()!=="GET") issues.push(r.method()+" "+r.url());});
      const visit = async id => {
        await page.goto(base+"#/"+role+"/"+id);
        await page.waitForFunction(id=>current===id.split("/")[0],id);
      };
      await visit("tasks");
      const restricted=role==="staff"?"reports":"inspections";
      await visit(restricted);
      await page.getByRole("heading",{name:"Access denied",exact:true}).waitFor();
      await page.getByRole("button",{name:/Role preview/}).click();
      for(const box of await page.locator("dialog [data-grant]").all()) await box.check();
      await page.getByRole("button",{name:"Open workspace"}).click();
      await page.locator(".shift-lead").waitFor();
      if(role==="staff") {
        await page.locator(".shift-lead a").click();
        await page.getByText("Asset 1 of 3",{exact:true}).waitFor();
        await page.getByRole("button",{name:"Working",exact:true}).click();
        await page.getByRole("button",{name:"Next asset"}).click();
        await page.getByText("Asset 2 of 3",{exact:true}).waitFor();
        await visit("tasks");
        await page.getByRole("link",{name:"Continue inspection"}).click();
        assert.equal(await combo(page,"Asset").inputValue(),"101-RC-01");
        await page.getByRole("button",{name:"Previous asset"}).click();
        assert.equal(await page.getByRole("button",{name:"Working",exact:true}).getAttribute("aria-pressed"),"true");
        await combo(page,"Room").selectOption("102");
        await combo(page,"Asset").selectOption("102-AC-01");
        await page.getByRole("button",{name:"Defective",exact:true}).click();
        await page.getByLabel("Inspection notes").fill("Fan runs but air is warm");
        await combo(page,"Asset").selectOption("102-TV-01");
        await page.getByRole("button",{name:"Working",exact:true}).click();
        await page.getByRole("link",{name:"Review inspection"}).click();
        await page.getByText("Fan runs but air is warm",{exact:true}).waitFor();
        assert.match(await page.locator("dl").innerText(),/Completed\s+2/);
        await page.getByRole("link",{name:/Back to Room inspections/i}).click();
        await combo(page,"Asset").selectOption("102-AC-01");
        assert.equal(await page.getByLabel("Inspection notes").inputValue(),"Fan runs but air is warm");
        await page.getByRole("link",{name:"Preview linked report"}).click();
        await page.getByText("Aircon · 102-AC-01",{exact:true}).waitFor();
        assert.equal(await page.getByLabel("Description",{exact:true}).inputValue(),"Fan runs but air is warm");
        await visit("verification");
        await page.getByRole("link",{name:"Preview verification"}).click();
        await combo(page,"Verification decision").selectOption("Reject repair");
        await page.getByLabel("Reason for rejection").fill("Needs another check");
        assert.ok(await page.getByRole("button",{name:"Submit verification"}).isDisabled());
        await visit("reports");
        await combo(page,"Report type").selectOption("Monthly summary");
        await combo(page,"Format").selectOption("PDF");
        assert.ok(await page.getByRole("button",{name:"Export report"}).isDisabled());
        await visit("history");
        await page.getByLabel("From",{exact:true}).fill("2026-12-01");
        await page.getByRole("cell",{name:"Room 101",exact:true}).waitFor();
        await page.getByLabel("From",{exact:true}).fill("2026-12-11");
        await page.getByText("No matching results",{exact:true}).waitFor();
      } else {
        await page.locator(".shift-lead a").click();
        await combo(page,"Repair status").selectOption("Assigned");
        await page.getByRole("link",{name:"View details"}).click();
        await page.getByRole("link",{name:"Update progress"}).click();
        await combo(page,"Next status").selectOption("Resolved");
        await page.getByLabel("Action taken",{exact:true}).fill("Checked thermostat");
        await page.getByLabel("Remarks",{exact:true}).fill("Ready for verification");
        assert.equal(await page.locator('.journey [aria-current="step"] strong').innerText(),"Resolved");
        assert.ok(await page.getByRole("button",{name:"Save progress"}).isDisabled());
        await page.goBack();
        await page.getByRole("link",{name:"Update progress"}).click();
        assert.equal(await page.getByLabel("Action taken",{exact:true}).inputValue(),"Checked thermostat");
        await visit("tasks");
        await page.getByRole("link",{name:"Continue repair"}).click();
        assert.equal(await page.getByLabel("Action taken",{exact:true}).inputValue(),"Checked thermostat");
        await visit("assigned");
        await combo(page,"Repair status").selectOption("In Progress");
        await page.getByRole("link",{name:"Update progress"}).click();
        assert.equal(await page.getByLabel("Action taken",{exact:true}).inputValue(),"");
        for(const queue of ["completed","work"]){
          await visit(queue);
          await page.getByRole("link",{name:queue==="completed"?"Preview repair details":"View details"}).first().click();
          assert.equal(await page.getByRole("link",{name:"Update progress"}).count(),0);
        }
        await visit("inspections");
        await page.getByText("No assets available to inspect",{exact:true}).waitFor();
      }
      await visit("reportDefect");
      assert.ok(await combo(page,"Room").isDisabled());
      await combo(page,"Floor").selectOption("Floor 1");
      await combo(page,"Room").selectOption("101");
      await combo(page,"Asset").selectOption("101-RC-01");
      await combo(page,"Problem type").selectOption("Physical damage");
      await page.getByLabel("Description").fill("Cracked cover");
      await combo(page,"Floor").selectOption("Floor 2");
      assert.equal(await combo(page,"Room").inputValue(),"");
      assert.ok(await page.getByRole("button",{name:"Submit report"}).isDisabled());
      await visit("profile");
      await page.getByRole("link",{name:"View sessions"}).click();
      await page.getByText("No sessions available",{exact:true}).waitFor();
      for (const width of [375,390,768,1024,1280,1440]){
        await page.setViewportSize({width,height:850});
        for(const id of routes[role]){
          await visit(id);
          assert.notEqual(await page.locator("h1").innerText(),"Access denied",id);
          assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),width+" "+id);
        }
      }
      for(const id of ["users","assignment","assets",role==="staff"?"progress":"verification"]){
        await visit(id);
        await page.getByRole("heading",{name:"Access denied",exact:true}).waitFor();
      }
      await page.setViewportSize({width:375,height:812});
      await visit("tasks");
      await page.getByRole("button",{name:"Toggle navigation"}).click();
      await page.getByRole("navigation",{name:"Main navigation"}).getByRole("button",{name:"Account",exact:true}).click();
      await page.locator("nav").getByRole("link",{name:"Notifications"}).click();
      await page.getByText(role === "maintenance" ? "Room 102 aircon assigned for repair" : "Room 103 TV repair ready for verification",{exact:true}).waitFor();
      assert.ok(await page.locator(".sidebar").evaluate(el=>el.inert));
      await page.getByRole("button",{name:"Find a page"}).click();
      await page.getByLabel("Page name").fill("profile");
      await page.getByRole("dialog").getByRole("link",{name:"My profile"}).click();
      await page.getByLabel("Display name").fill("Preview");
      await page.getByLabel("Account menu").click();
      await page.getByRole("link",{name:"Sign out of preview"}).click();
      await page.getByRole("heading",{name:"Sign in",exact:true}).waitFor();
      assert.deepEqual(issues,[]);
    } finally { await browser.close(); }
  });
}
