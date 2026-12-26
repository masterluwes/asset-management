const { test } = require("node:test");
const assert = require("node:assert/strict");
const { readFileSync } = require("node:fs");
const { join } = require("node:path");
const { chromium } = require("playwright");

const script = readFileSync(join(__dirname, "../../public/hams/forms.js"), "utf8");
const home = "http://hams.test/";

/** Opens a page with forms.js as hams.shell loads it; every request that sends a form is counted. */
async function open(t, body) {
  const browser = await chromium.launch({ channel: process.env.CHROME_CHANNEL || "chrome" });
  t.after(() => browser.close());
  const context = await browser.newContext();
  const page = await context.newPage();
  const state = { posts: 0, reachable: true, hold: null };
  const html = `<!DOCTYPE html><meta charset="utf-8"><title>Page</title>
    <script defer src="/forms.js" data-saving="Saving…" data-offline="Not sent." data-required-note="* required" data-error-fields="" data-old-fields=""></script>
    <p class="offline-note" role="status" data-offline="No internet connection." data-online="You are back online."></p>
    <a href="/elsewhere">Menu</a> <a href="#part">Part</a>
    ${body}
    <dialog id="unsaved"><button type="button" data-discard>Discard and continue</button><button type="button" data-close>Keep editing</button></dialog>`;
  await context.route("**/*", async route => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    if (path === "/forms.js") return state.reachable ? route.fulfill({ contentType: "text/javascript", body: script }) : route.abort();
    if (request.method() === "POST") {
      state.posts++;
      if (state.hold) await state.hold;
      return route.fulfill({ contentType: "text/html", body: "<h1>Saved</h1>" });
    }
    return route.fulfill({ contentType: "text/html", body: path === "/" ? html : "<h1>Elsewhere</h1>" });
  });
  page.setDefaultTimeout(8000);
  await page.goto(home);
  return { page, context, state };
}

const form = '<form method="post" action="/save"><input name="name" value="Lobby"><button class="button" name="act" value="1">Save</button></form>';

test("a form is sent once and its button says Saving", async t => {
  const { page, state } = await open(t, form);
  let release;
  state.hold = new Promise(resolve => { release = resolve; });
  const label = await page.evaluate(() => {
    const button = document.querySelector("form button");
    button.click();
    button.click();
    return button.textContent;
  });
  assert.equal(label, "Saving…");
  release();
  await page.getByRole("heading", { name: "Saved" }).waitFor();
  assert.equal(state.posts, 1);
});

test("a link asks before typed values are lost, and only then", async t => {
  const { page } = await open(t, form);
  const asks = () => page.locator("#unsaved").evaluate(dialog => dialog.open);
  await page.fill("[name=name]", "Pool");
  await page.getByRole("link", { name: "Part" }).click();
  assert.equal(await asks(), false);
  await page.getByRole("link", { name: "Menu" }).click();
  assert.equal(await asks(), true);
  await page.getByRole("button", { name: "Keep editing" }).click();
  assert.equal(await page.inputValue("[name=name]"), "Pool");
  await page.fill("[name=name]", "Lobby"); // back to what was saved
  await page.getByRole("link", { name: "Menu" }).click();
  await page.getByRole("heading", { name: "Elsewhere" }).waitFor();

  await page.goto(home);
  await page.fill("[name=name]", "Pool");
  await page.getByRole("link", { name: "Menu" }).click();
  await page.getByRole("button", { name: "Discard and continue" }).click();
  await page.getByRole("heading", { name: "Elsewhere" }).waitFor();
});

test("saving one form asks when another one has typed values, and saving the only one does not", async t => {
  const { page, state } = await open(t, form + '<form method="post" action="/other"><input name="other"></form>');
  await page.fill("[name=other]", "typed");
  await page.getByRole("button", { name: "Save" }).click();
  assert.equal(await page.locator("#unsaved").evaluate(dialog => dialog.open), true);
  assert.equal(state.posts, 0);
  await page.getByRole("button", { name: "Discard and continue" }).click();
  await page.getByRole("heading", { name: "Saved" }).waitFor();

  await page.goto(home);
  await page.fill("[name=name]", "Pool");
  await page.getByRole("button", { name: "Save" }).click();
  await page.getByRole("heading", { name: "Saved" }).waitFor();
  assert.equal(state.posts, 2);
});

test("without a connection nothing is sent, the values stay and it can be sent later", async t => {
  const { page, context, state } = await open(t, form);
  await page.fill("[name=name]", "Pool");
  await context.setOffline(true);
  await page.getByText("No internet connection.").waitFor();
  await page.getByRole("button", { name: "Save" }).click();
  await page.getByRole("alert").getByText("Not sent.").waitFor();
  assert.equal(await page.inputValue("[name=name]"), "Pool");
  assert.equal(state.posts, 0);
  await context.setOffline(false);
  await page.getByText("You are back online.").waitFor();
  assert.equal(await page.getByText("Not sent.").count(), 0);
  await page.getByRole("button", { name: "Save" }).click();
  await page.getByRole("heading", { name: "Saved" }).waitFor();
});

test("a checklist on Wi-Fi without internet keeps its answers and can be submitted again", async t => {
  const { page, state } = await open(t, '<form method="post" action="/save" data-draft-key="x" data-check-connection data-offline="Saved on this device."><input name="note"><div class="submit-bar"><button class="button">Submit</button></div></form>');
  await page.fill("[name=note]", "Broken lamp");
  state.reachable = false;
  await page.getByRole("button", { name: "Submit" }).click();
  await page.getByRole("alert").getByText("Saved on this device.").waitFor();
  assert.equal(await page.inputValue("[name=note]"), "Broken lamp");
  assert.equal(state.posts, 0);
  state.reachable = true;
  await page.getByRole("button", { name: "Submit" }).click();
  await page.getByRole("heading", { name: "Saved" }).waitFor();
  assert.equal(state.posts, 1);
});
