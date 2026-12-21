// Invite several people at once (TI2-175): "Add another person" copies the first row empty, each row can be
// removed while more than one is left, and the send button says how many invites it will send.
// Words come from the rows' data-* attributes so they stay in the translation files.
"use strict";

document.querySelectorAll("[data-invite-rows]").forEach((rows) => {
  const form = rows.closest("form");
  const add = form.querySelector("[data-add-row]");
  const send = form.querySelector("[data-invite-send]");
  const words = rows.dataset;
  const max = Number(words.max);
  let next = Math.max(...[...rows.querySelectorAll("[name^='people[']")].map((field) => Number(field.name.match(/^people\[(\d+)\]/)?.[1] ?? 0))) + 1;

  function refresh() {
    const all = rows.querySelectorAll("[data-invite-row]");
    all.forEach((row, index) => {
      row.querySelector("legend").textContent = words.person.replace("#", index + 1);
      row.querySelector("[data-remove-row]").hidden = all.length === 1;
    });
    add.hidden = all.length >= max;
    send.textContent = all.length === 1 ? words.sendOne : words.sendMany.replace("#", all.length);
  }

  add.addEventListener("click", () => {
    const row = rows.querySelector("[data-invite-row]").cloneNode(true);
    row.querySelectorAll(".error").forEach((message) => message.remove());
    row.querySelectorAll("input, select").forEach((field) => {
      field.name = field.name.replace(/^people\[[^\]]*\]/, `people[${next}]`);
      field.removeAttribute("aria-invalid");
      field.removeAttribute("aria-describedby");
      if (field.tagName === "SELECT") {
        field.selectedIndex = 0;
      } else {
        field.value = "";
      }
    });
    next++;
    rows.append(row);
    refresh();
    row.querySelector("input").focus();
  });

  rows.addEventListener("click", (event) => {
    const remove = event.target.closest("[data-remove-row]");
    if (!remove) {
      return;
    }
    const row = remove.closest("[data-invite-row]");
    const focusTarget = row.previousElementSibling || row.nextElementSibling;
    row.remove();
    refresh();
    focusTarget.querySelector("input").focus();
  });

  refresh();
});
