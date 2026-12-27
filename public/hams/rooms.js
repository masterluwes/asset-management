"use strict";
// Room type editor: a tick with a quantity per asset type, the totals beside it, and the kitchen as one switch.
const editor = document.querySelector("[data-type-editor]");
if (editor) {
  const rows = [...editor.querySelectorAll("[data-type-row]")].map(row => ({
    row, area: row.closest("[data-area]"), tick: row.querySelector("input[type=checkbox]"), count: row.querySelector("input[type=number]"), steps: row.querySelectorAll("[data-step]"),
  }));
  const kitchen = editor.querySelector("[data-kitchen-switch]");
  const kitchenRows = rows.filter(({ row }) => "kitchenRow" in row.dataset);
  const amount = ({ tick, count }) => tick.checked ? Number(count.value) || 0 : 0;
  const show = () => {
    let total = 0;
    for (const item of rows) {
      item.row.classList.toggle("off", !item.tick.checked);
      item.steps[0].disabled = !item.tick.checked || Number(item.count.value) <= 1;
      item.steps[1].disabled = Number(item.count.value) >= Number(item.count.max);
      total += amount(item);
    }
    for (const label of editor.querySelectorAll("[data-area-count]")) {
      const area = label.closest("[data-area]");
      const sum = rows.filter(item => item.area === area).reduce((all, item) => all + amount(item), 0);
      label.textContent = sum === 1 ? label.dataset.one : label.dataset.many.replace(":count", sum);
    }
    editor.querySelector("[data-total]").textContent = total;
    if (kitchen) kitchen.checked = kitchenRows.length > 0 && kitchenRows.every(({ tick }) => tick.checked);
  };
  for (const item of rows) {
    for (const button of item.steps) {
      button.addEventListener("click", () => {
        // The first press of + on an unticked row ticks it with the number that is there.
        if (!item.tick.checked) item.tick.checked = true;
        else item.count.value = Math.min(Number(item.count.max), Math.max(1, Number(item.count.value) + Number(button.dataset.step)));
        item.count.dispatchEvent(new Event("change", { bubbles: true }));
      });
    }
  }
  kitchen?.addEventListener("change", () => {
    for (const { tick } of kitchenRows) tick.checked = kitchen.checked;
    show();
  });
  editor.querySelector("form").addEventListener("input", show);
  editor.querySelector("form").addEventListener("change", show);
  show();
}
// "Add your own asset": points at a type that is already listed, and shows what the tags will look like.
const own = document.querySelector("[data-own-asset]");
if (own) {
  const types = JSON.parse(own.dataset.types);
  const also = { jacuzzi: "Bathtub", "bath tub": "Bathtub", tv: "Television", aircon: "Air conditioner", ac: "Air conditioner", fridge: "Refrigerator", ref: "Refrigerator", cr: "Toilet",
    phone: "Telephone", safe: "In-room safe", kettle: "Electric kettle", router: "Wifi access point", wifi: "Wifi access point", closet: "Wardrobe", cabinet: "Wardrobe", couch: "Sofa", lamp: "Bedside lamp", heater: "Water heater", sink: "Bathroom sink" };
  const plain = text => text.toLowerCase().replace(/[^a-z0-9 ]/g, "").replace(/s$/, "").trim();
  const mean = own.querySelector("[data-mean-text]");
  const example = own.querySelector("[data-example]");
  const { own_name: name, own_code: code, own_department: department } = own.elements;
  const update = () => {
    const typed = plain(name.value);
    const match = typed.length < 2 ? null : types.find(type => plain(type) === typed) ?? types.find(type => type === also[typed])
      ?? (typed.length > 3 ? types.find(type => plain(type).startsWith(typed)) : null);
    mean.hidden = !match;
    mean.textContent = match ? own.dataset.mean.replace(":name", match) : "";
    if (!code.dataset.typed) code.value = typed.replace(/ /g, "").slice(0, 3).toUpperCase();
    example.textContent = example.dataset.example.replace(":example", [example.dataset.property, department.selectedOptions[0]?.dataset.code || "ENG", code.value.toUpperCase() || "JAC", "0001"].join("-"));
  };
  if (code.value) code.dataset.typed = "1";
  code.addEventListener("input", () => { code.dataset.typed = code.value ? "1" : ""; });
  own.addEventListener("input", update);
  update();
}
// Shared list: the name, code and area are only asked for a new asset type.
const shared = document.querySelector("[data-shared-asset]");
if (shared) {
  const block = shared.querySelector("[data-new-only]");
  const update = () => {
    block.hidden = shared.elements.type_id.value !== "new";
    for (const field of block.querySelectorAll("input, select")) field.disabled = block.hidden;
  };
  shared.elements.type_id.addEventListener("change", update);
  update();
}
