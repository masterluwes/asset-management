// Asset forms (TI2-181): the model list shows only the chosen category's models, and the chosen model's spec fields
// are shown while every other model's are hidden and left out of the form. The server checks both again.
document.querySelectorAll("[data-category-picker]").forEach((category) => {
  const form = category.closest("form");
  const model = form.querySelector("[data-model-picker]");
  const specSets = form.querySelectorAll("[data-spec-fields]");

  function showSpecs() {
    const fieldset = model.selectedOptions[0]?.dataset.fieldset || "";
    specSets.forEach((set) => {
      const shown = set.dataset.specFields === fieldset;
      set.hidden = !shown;
      set.querySelectorAll("input, select, textarea").forEach((field) => { field.disabled = !shown; });
    });
  }

  function filterModels() {
    for (const option of model.options) {
      if (!option.value) continue;
      const fits = option.dataset.category === category.value;
      option.hidden = !fits;
      option.disabled = !fits;
    }
    if (model.selectedOptions[0]?.disabled) {
      model.value = "";
      // Lets the tag preview (departments.js) follow the cleared model.
      model.dispatchEvent(new Event("change"));
    }
    model.disabled = !category.value;
    showSpecs();
  }

  category.addEventListener("change", filterModels);
  model.addEventListener("change", showSpecs);
  filterModels();
});

// Register asset rooms: one floor open at a time, and ticked rooms counted per floor and in total, so
// rooms ticked on a closed floor are not forgotten. Closed floors keep their ticks and still send them.
document.querySelectorAll("[data-rooms-total]").forEach((total) => {
  const box = total.closest("fieldset");
  const floors = box.querySelectorAll("[data-room-floor]");
  const labels = JSON.parse(total.dataset.labels);

  function count() {
    let all = 0;
    floors.forEach((floor) => {
      const ticked = floor.querySelectorAll("input[name='room_ids[]']:checked").length;
      const badge = floor.querySelector("[data-floor-ticked]");
      badge.textContent = badge.dataset.label.replace(":count", ticked);
      badge.hidden = ticked === 0;
      all += ticked;
    });
    total.textContent = all === 0 ? labels.none : all === 1 ? labels.one : labels.many.replace(":count", all);
  }

  // "Whole floor" ticks or unticks every room of its floor.
  floors.forEach((floor) => {
    const all = floor.querySelector("[data-whole-floor]");
    const boxes = [...floor.querySelectorAll("input[name='room_ids[]']")];
    const tick = all.querySelector("input");
    const follow = () => {
      tick.checked = boxes.every((room) => room.checked);
      tick.indeterminate = !tick.checked && boxes.some((room) => room.checked);
    };
    all.hidden = false;
    tick.addEventListener("change", () => boxes.forEach((room) => { room.checked = tick.checked; }));
    floor.addEventListener("change", follow);
    follow();
  });
  floors.forEach((floor) => floor.addEventListener("toggle", () => {
    // Browsers without <details name> support still close the other floors.
    if (floor.open) floors.forEach((other) => { if (other !== floor) other.open = false; });
  }));
  box.addEventListener("change", count);
  count();
});

// Purchase group: the value today, by the same sum as HamsAssetRecordController::currentValue(). When registering, a cost
// also makes the useful life required; the server checks that again.
document.querySelectorAll("[data-value-preview]").forEach((preview) => {
  const form = preview.closest("form");
  const { purchase_date: date, purchase_cost: cost, useful_life_years: life } = form.elements;
  const money = (amount) => `${preview.dataset.currency} ${amount.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`.trim();

  function show() {
    if (life.hasAttribute("data-needed-with-cost")) life.required = cost.value !== "";
    const ready = [date, cost, life].every((field) => field.value !== "" && field.validity.valid);
    if (!ready) {
      preview.textContent = cost.value !== "" && life.value !== "" && date.value === "" ? preview.dataset.needsDate : "";
      return;
    }
    const [year, month, day] = date.value.split("-").map(Number);
    const [thisYear, thisMonth, today] = date.max.split("-").map(Number);
    const months = Number(life.value) * 12;
    const passed = (thisYear - year) * 12 + thisMonth - month - (today < day ? 1 : 0);
    const used = Math.max(0, Math.min(months, passed));
    preview.textContent = (used === months ? preview.dataset.done : preview.dataset.text)
      .replace(":amount", money(Number(cost.value) * (1 - used / months)))
      .replace(":monthly", money(Number(cost.value) / months));
  }

  [date, cost, life].forEach((field) => field.addEventListener("input", show));
  show();
});

// Check before you register: totals follow the ticks, and Register sends a few whole rooms at a time so the page can
// show how far it is. The server works out each room again, so stopping and pressing Register once more adds nothing twice.
const fill = document.querySelector("[data-fill-rooms]");
if (fill) {
  const button = document.querySelector("[data-fill-button]");
  const rooms = [...fill.querySelectorAll("input[name='rooms[]']")];
  const table = fill.querySelector(".fill-types");
  const progress = fill.querySelector("[data-fill-progress]");
  const bar = progress.querySelector("progress");
  const text = progress.querySelector("[data-fill-text]");
  const number = (count) => count.toLocaleString("en-US");
  const words = (count, one, many) => count === 1 ? one : many.replace(":count", number(count));
  const assets = (list) => list.reduce((sum, room) => sum + Number(room.dataset.count), 0);
  const BATCH = 60;

  function show() {
    const ticked = rooms.filter((room) => room.checked);
    const total = assets(ticked);
    fill.querySelector("[data-fill-total]").textContent = number(total);
    const places = fill.querySelector("[data-fill-rooms-total]");
    places.textContent = words(ticked.length, places.dataset.one, places.dataset.many);
    button.textContent = total ? words(total, button.dataset.one, button.dataset.many) : button.dataset.none;
    button.disabled = total === 0;
    const departments = {};
    for (const room of ticked) for (const [name, count] of Object.entries(JSON.parse(room.dataset.departments))) departments[name] = (departments[name] || 0) + count;
    const list = fill.querySelector("[data-fill-departments]");
    list.textContent = Object.entries(departments).sort(([a], [b]) => (a === "") - (b === "") || a.localeCompare(b)).map(([name, count]) => `${name || list.dataset.unknown} ${number(count)}`).join(", ");
    for (const row of table.querySelectorAll("[data-class-row]")) {
      const own = ticked.filter((room) => room.dataset.class === row.dataset.classRow);
      row.querySelector("[data-class-rooms]").textContent = words(own.length, table.dataset.roomsOne, table.dataset.roomsMany);
      row.querySelector("[data-class-assets]").textContent = words(assets(own), table.dataset.assetsOne, table.dataset.assetsMany);
    }
    for (const floor of fill.querySelectorAll("[data-fill-floor]")) {
      const boxes = [...floor.querySelectorAll("input[name='rooms[]']")];
      const on = boxes.filter((room) => room.checked).length;
      const count = floor.querySelector("[data-floor-count]");
      count.textContent = count.dataset.label.replace(":ticked", on).replace(":count", boxes.length);
      const all = floor.querySelector("[data-tick-floor]");
      all.closest("label").hidden = false;
      all.checked = on === boxes.length;
      all.indeterminate = on > 0 && !all.checked;
    }
  }

  fill.addEventListener("change", (event) => {
    if (event.target.matches("[data-tick-floor]")) {
      for (const room of event.target.closest("[data-fill-floor]").querySelectorAll("input[name='rooms[]']")) room.checked = event.target.checked;
    }
    if (event.target.matches("[data-department-all]")) {
      for (const select of fill.querySelectorAll("[data-department-one]")) select.value = event.target.value;
    }
    show();
  });
  const stay = (event) => event.preventDefault();
  fill.addEventListener("submit", async (event) => {
    event.preventDefault();
    const waiting = rooms.filter((room) => room.checked);
    const total = assets(waiting);
    let done = 0;
    const shared = new FormData(fill);
    shared.delete("rooms[]");
    button.disabled = true;
    bar.hidden = false;
    bar.max = total;
    window.addEventListener("beforeunload", stay);
    try {
      while (waiting.length) {
        text.textContent = progress.dataset.text.replace(":done", number(done)).replace(":total", number(total));
        progress.scrollIntoView({ block: "nearest" });
        const batch = [waiting.shift()];
        while (waiting.length && assets(batch) + Number(waiting[0].dataset.count) <= BATCH) batch.push(waiting.shift());
        const body = new FormData();
        for (const [key, value] of shared) body.append(key, value);
        for (const room of batch) body.append("rooms[]", room.value);
        const answer = await fetch(fill.action, { method: "POST", headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" }, body });
        const saved = await answer.json();
        if (!answer.ok) throw new Error(Object.values(saved.errors || {})[0]?.[0] || "");
        done += saved.assets;
        bar.value = done;
        for (const room of batch) room.checked = false;
      }
      window.removeEventListener("beforeunload", stay);
      location.href = `${fill.dataset.labelsUrl}?registered=${done}`;
    } catch (error) {
      window.removeEventListener("beforeunload", stay);
      show();
      text.textContent = [error.message, progress.dataset.stopped.replace(":done", number(done))].filter(Boolean).join(" ");
    }
  });
  show();
}
