"use strict";
document.querySelector("[data-property-picker]")?.addEventListener("change", event => {
  location.assign(event.target.value);
});
// Calendar: choosing a month or a year opens it.
document.querySelector("[data-month-picker]")?.addEventListener("change", event => event.currentTarget.requestSubmit());
// Also loaded on the floors and rooms page, which has no property form.
const propertyForm = document.querySelector("form.property-fields[action*='/properties']");
const confirmationFields = document.getElementById("switch-off");
function updateConfirmation() {
  if (!confirmationFields) return;
  const inactive = propertyForm.elements.status.value === "inactive";
  confirmationFields.hidden = !inactive;
  confirmationFields.disabled = !inactive;
  for (const field of confirmationFields.elements) field.required = inactive;
}
if (propertyForm) {
  propertyForm.elements.status.addEventListener("change", updateConfirmation);
  updateConfirmation();
  propertyForm.elements.code.addEventListener("blur", event => {
    event.target.value = event.target.value.trim().toUpperCase();
  });
}
// Asset registry: the room picker only offers rooms on the chosen floor.
const floorPicker = document.querySelector("[data-floor-picker]");
const roomPicker = document.querySelector("[data-room-picker]");
if (floorPicker && roomPicker) {
  const allRooms = [...roomPicker.querySelectorAll("option[data-floor]")];
  const narrowRooms = () => {
    const keep = roomPicker.value;
    roomPicker.replaceChildren(roomPicker.options[0], ...allRooms.filter(o => !floorPicker.value || o.dataset.floor === floorPicker.value));
    roomPicker.value = [...roomPicker.options].some(o => o.value === keep) ? keep : "";
  };
  floorPicker.addEventListener("change", narrowRooms);
  narrowRooms();
}
// Rooms (TI2-183): only a guest room has a room type, and only a new type has its own fields. Hidden fields are not sent.
for (const form of document.querySelectorAll("form:has([data-kind-picker])")) {
  const kind = form.querySelector("[data-kind-picker]");
  const typeField = form.querySelector("[data-guest-only]");
  const typePicker = typeField.querySelector("select");
  const newType = form.querySelector("[data-new-type]");
  const show = (block, on) => {
    block.hidden = !on;
    for (const field of block.querySelectorAll("input, select")) field.disabled = !on;
  };
  // The Add room pages list what the room will hold; a new type shows the list it copies.
  const holds = document.querySelector("[data-type-holds]");
  const showHolds = (guest, making) => {
    const copied = newType.querySelector("[data-copy-picker]").value;
    const wanted = !guest ? "space" : making ? copied || "new" : typePicker.value;
    const kitchen = newType.querySelector("[data-kitchen]").checked;
    let list;
    for (const block of holds.querySelectorAll("[data-holds]")) {
      block.hidden = block.dataset.holds !== wanted;
      if (!block.hidden) list = block;
      // The copied type's own total no longer fits once its kitchen is taken out or added.
      const title = block.querySelector(":scope > p");
      if (title) title.hidden = making;
    }
    const own = list?.querySelector("[data-kitchen-list]");
    if (own) own.hidden = making && !kitchen;
    holds.querySelector("[data-holds-kitchen]").hidden = !(making && kitchen && !own);
    if (making && !copied && kitchen) list.hidden = true;
  };
  const update = () => {
    const guest = kind.value === "guest_room";
    show(typeField, guest);
    if (!newType) return;
    const making = guest && typePicker.value === "new";
    show(newType, making);
    newType.querySelector("[name=new_type_name]").required = making;
    if (holds) showHolds(guest, making);
  };
  newType?.addEventListener("change", update);
  // Runs before forms.js marks the required fields, so the new type's name gets its * too.
  newType?.querySelector("[name=new_type_name]").setAttribute("required", "");
  kind.addEventListener("change", update);
  typePicker.addEventListener("change", update);
  document.addEventListener("DOMContentLoaded", () => setTimeout(update));
}
// Copying a type that has a kitchen ticks "With kitchen", so it is only left out on purpose.
for (const picker of document.querySelectorAll("[data-copy-picker]")) {
  picker.addEventListener("change", () => {
    picker.form.querySelector("[data-kitchen]").checked = "hasKitchen" in (picker.selectedOptions[0]?.dataset ?? {});
  });
}
// "Copy" on a room type opens the Add form with that type already chosen to copy from.
for (const button of document.querySelectorAll("[data-copy-from]")) {
  button.addEventListener("click", () => {
    const picker = document.querySelector("#add-class [data-copy-picker]");
    picker.value = button.dataset.copyFrom;
    picker.dispatchEvent(new Event("change", { bubbles: true }));
  });
}
document.querySelector("[data-tick-all]")?.addEventListener("change", event => {
  for (const box of event.target.form.elements) if (box.name === "rooms[]") box.checked = event.target.checked;
});
document.querySelector("[data-submit-on-change]")?.addEventListener("change", event => event.target.form.requestSubmit());
// Asset registry on phones: the filters fold behind one button.
const filterToggle = document.querySelector(".filter-toggle");
filterToggle?.addEventListener("click", () => {
  const open = filterToggle.getAttribute("aria-expanded") !== "true";
  filterToggle.setAttribute("aria-expanded", String(open));
  document.getElementById("asset-filters").classList.toggle("open", open);
});
function togglePropertyMenu() {
  const mobile = matchMedia("(max-width:850px)").matches;
  const on = document.body.classList.toggle(mobile ? "drawer" : "collapsed");
  if (!mobile) try { localStorage.setItem("hamsMenu", on ? "icons" : "full"); } catch {}
}
document.querySelectorAll("[data-menu]").forEach(button => button.addEventListener("click", togglePropertyMenu));
document.addEventListener("keydown", event => {
  if (event.key === "Escape") document.body.classList.remove("drawer");
});
if (propertyForm && location.hash === "#create") propertyForm.elements.name.focus();
