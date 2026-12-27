// Asset lists: a click anywhere on a row opens the asset. The tag stays a real link for the keyboard,
// a new tab and screen readers; clicks on other links or controls, and text being selected, are left alone.
document.querySelectorAll("[data-row-links]").forEach((table) => {
  table.addEventListener("click", (event) => {
    const row = event.target.closest("tbody tr");
    const link = row?.querySelector("[data-row-link]");
    if (!link || event.target.closest("a, button, input, select, textarea, summary, label, .tick")) return;
    if (window.getSelection()?.toString()) return;
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1) {
      window.open(link.href, "_blank", "noopener");
    } else {
      window.location.assign(link.href);
    }
  });
  table.querySelectorAll("tbody tr").forEach((row) => { if (row.querySelector("[data-row-link]")) row.classList.add("row-link"); });
});

// Ticked assets: a bar at the bottom says how many, and sends them for repair or prints their labels.
const bar = document.querySelector("[data-ticked]");
if (bar) {
  const boxes = [...document.querySelectorAll('input[name="ids[]"][form="' + bar.id + '"]')];
  const all = document.querySelector("[data-tick-all]");
  const ticked = () => boxes.filter((box) => box.checked);
  const send = bar.querySelector(".button.primary");
  const show = () => {
    const count = ticked().length;
    // Those already in repair are not sent again, but their labels can be printed.
    const sending = ticked().filter((box) => box.dataset.state !== "repair").length;
    bar.hidden = !count;
    bar.querySelector("[data-count]").textContent = bar.dataset.selected.replace(":count", count);
    send.hidden = !sending;
    bar.querySelector("[data-send-label]").textContent = bar.dataset.sendText.replace(":count", sending);
    if (all) { all.checked = count > 0 && count === boxes.length; all.indeterminate = count > 0 && count < boxes.length; }
  };
  boxes.forEach((box) => box.addEventListener("change", show));
  all?.addEventListener("change", () => { boxes.forEach((box) => { box.checked = all.checked; }); show(); });
  bar.querySelector("[data-clear]").addEventListener("click", () => { boxes.forEach((box) => { box.checked = false; }); show(); });
  bar.querySelector("[data-print-labels]")?.addEventListener("click", () => {
    window.open(bar.dataset.labels + "?" + ticked().map((box) => "ids[]=" + box.value).join("&"), "_blank", "noopener");
  });
  // The browser may bring ticks back after the Back button.
  addEventListener("pageshow", show);
}

// Choosing a floor or type filters at once; the filters under "More filters" too.
document.querySelector("[data-registry-filters]")?.addEventListener("change", (event) => {
  if (!event.target.matches("select")) return;
  // Another floor: the room chosen before is not on it.
  if (event.target.name === "floor") event.currentTarget.elements.room.value = "";
  event.currentTarget.requestSubmit();
});
