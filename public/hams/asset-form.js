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
      const ticked = floor.querySelectorAll("input[type=checkbox]:checked").length;
      const badge = floor.querySelector("[data-floor-ticked]");
      badge.textContent = badge.dataset.label.replace(":count", ticked);
      badge.hidden = ticked === 0;
      all += ticked;
    });
    total.textContent = all === 0 ? labels.none : all === 1 ? labels.one : labels.many.replace(":count", all);
  }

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
      preview.textContent = "";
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
