const { test } = require("node:test");
const assert = require("node:assert/strict");
const { chromium } = require("playwright");
const base = process.env.HAMS_PREVIEW_URL || "http://localhost:8000/hams/index.html";

test("empty workspaces render correctly at each breakpoint and only link to permitted pages", async t => {
  const browser=await chromium.launch({channel:process.env.CHROME_CHANNEL || "chrome"});
  try {
    const page=await browser.newPage({viewport:{width:1440,height:900}});
    const errors=[];
    page.on("pageerror", e=>errors.push(e.message));
    page.on("response", r=>{if(r.status()>=400) errors.push(r.status()+" "+r.url())});
    page.on("request", r=>{if(r.method()!=="GET") errors.push(r.method()+" "+r.url())});
    await page.goto(base);
    await page.locator("h1").waitFor();
    assert.deepEqual(await page.evaluate(()=>[sampleRooms.length,sampleAssets.length,repairRows.length]),[0,0,0]);
    const sidebar=page.getByRole("navigation",{name:"Main navigation"});
    await sidebar.getByRole("link",{name:"Dashboard",exact:true}).waitFor();
    assert.equal(await sidebar.getByRole("link").count(),1);
    const operations=sidebar.getByRole("button",{name:"Property operations",exact:true});
    await operations.focus();
    await page.keyboard.press("Space");
    assert.equal(await operations.getAttribute("aria-expanded"),"true");
    await sidebar.getByRole("link",{name:"Asset registry",exact:true}).click();
    await page.getByRole("heading",{name:"Asset registry",exact:true}).waitFor();
    assert.equal(await operations.getAttribute("aria-expanded"),"true");
    assert.equal(await sidebar.getByRole("link",{name:"Asset registry"}).getAttribute("aria-current"),"page");
    await sidebar.getByRole("button",{name:"Maintenance",exact:true}).click();
    assert.equal(await operations.getAttribute("aria-expanded"),"false");
    await page.getByRole("button",{name:"Toggle navigation"}).click();
    await sidebar.getByRole("button",{name:"Account",exact:true}).click();
    assert.ok(await page.locator("body").evaluate(el=>!el.classList.contains("collapsed")));
    await sidebar.getByRole("link",{name:"My profile",exact:true}).click();
    await page.goBack();
    await sidebar.getByRole("link",{name:"Asset registry",exact:true}).waitFor();
    const paths = await page.evaluate(()=>{
      const result={};
      for(const r of Object.keys(roles)){
        const menus=[...baseMenus[r],...Object.keys(optional[r] || {})];
        result[r]=[...new Set([...menus,...Object.keys(children).filter(id=>children[id][1].some(p=>menus.includes(p))),...Object.keys(authPages)])];
      }
      return result;
    });
    let checked=0, links=0;
    for (const [r,ids] of Object.entries(paths)) {
      await page.goto(base+"#/"+r+"/"+ids[0]);
      if(["staff","maintenance"].includes(r)) {
        await page.getByRole("button",{name:/Role preview/}).click();
        for(const grant of await page.locator("dialog [data-grant]").all()) await grant.check();
        await page.getByRole("button",{name:"Open workspace"}).click();
      }
      for(const width of [375,390,768,1024,1280,1440]){
        await page.setViewportSize({width,height:840});
        for(const id of ids){
          await page.goto(base+"#/"+r+"/"+id);
          await page.waitForFunction(id=>current===id,id);
          const state=await page.evaluate(()=>({
            h1:document.querySelector("h1")?.textContent,
            width:document.documentElement.scrollWidth,
            broken:/NaN|undefined|\[object Object\]/.test(document.querySelector("main").innerText),
            targets:[...document.querySelectorAll('a[href^="#/"]')].map(a=>a.hash.split("/").slice(1,3))
          }));
          assert.ok(state.h1 && state.h1!=="Access denied",r+"/"+id);
          assert.ok(!state.broken,r+"/"+id);
          assert.ok(state.width<=width,r+"/"+id+" overflow at "+width);
          for(const [targetRole,targetPage] of state.targets){
            assert.equal(targetRole,r);assert.ok(ids.includes(targetPage),r+"/"+id+" -> "+targetPage);
          }
          checked++;links+=state.targets.length;
        }
      }
    }
    await page.goto(base+"#/system/properties");
    await page.keyboard.press("Control+k");
    await page.getByLabel("Page name").fill("backup");
    await page.getByRole("dialog").getByRole("link",{name:"Backup and restore"}).click();
    await page.getByRole("button",{name:"Preview restore"}).click();
    await page.keyboard.press("Escape");
    assert.ok(await page.getByRole("button",{name:"Preview restore"}).evaluate(el=>el===document.activeElement));
    await page.goto(base+"#/property/users");
    await page.getByRole("button",{name:"Invite user"}).click();
    await page.locator("#invite-role").selectOption("maintenance");
    assert.equal(await page.getByRole("dialog").getByText("Verify repairs",{exact:true}).count(),0);
    await page.keyboard.press("Escape");
    assert.deepEqual(errors,[]);
    t.diagnostic(checked+" role/page/viewport checks; "+links+" rendered link targets checked.");
  } finally { await browser.close(); }
});
