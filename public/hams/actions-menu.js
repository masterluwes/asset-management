// The Actions menu of one person (TI2-190). Opening, Esc and closing on a click outside are the browser's own popover;
// this places the menu under its button and opens it again when one of its forms was refused.
"use strict";

document.querySelectorAll(".actions-menu").forEach((menu) => {
  if (!menu.showPopover) {
    return; // An older browser shows the actions in the row itself.
  }
  const button = document.querySelector(`[popovertarget="${menu.id}"]`);
  const refused = menu.querySelector("details[open]");

  menu.addEventListener("toggle", (event) => {
    if (event.target !== menu) {
      // One of the actions opened: keep its whole form in view.
      menu.scrollIntoView({ block: "nearest" });
      return;
    }
    if (event.newState === "closed") {
      menu.querySelectorAll("details[open]").forEach((action) => { action.open = false; });
      return;
    }
    const box = button.getBoundingClientRect();
    const left = Math.min(box.right, document.documentElement.clientWidth - 12) - menu.offsetWidth;
    menu.style.left = `${Math.max(12, left) + window.scrollX}px`;
    menu.style.top = `${box.bottom + 6 + window.scrollY}px`;
    menu.scrollIntoView({ block: "nearest" });
  }, true);

  if (refused) {
    menu.showPopover();
  }
});
