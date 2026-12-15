"use strict";
document.querySelector("[data-property-picker]")?.addEventListener("change", event => {
  location.assign(event.target.value);
});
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
function togglePropertyMenu() {
  const mobile = matchMedia("(max-width:850px)").matches;
  document.body.classList.toggle(mobile ? "drawer" : "collapsed");
}
document.querySelectorAll("[data-menu]").forEach(button => button.addEventListener("click", togglePropertyMenu));
document.addEventListener("keydown", event => {
  if (event.key === "Escape") document.body.classList.remove("drawer");
});
if (propertyForm && location.hash === "#create") propertyForm.elements.name.focus();
