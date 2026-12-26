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
