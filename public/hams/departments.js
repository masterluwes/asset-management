// Suggests a department's short code from its name (TI2-180) until the code is typed by hand.
// Starter names get their own code; several words give their initials; one word its first letters.
"use strict";

function suggestDepartmentCode(name, starter) {
  const trimmed = name.trim();
  const known = Object.keys(starter).find((item) => item.toLowerCase() === trimmed.toLowerCase());
  if (known) {
    return starter[known];
  }
  const words = trimmed.toUpperCase().replace(/[^A-Z\s]/g, " ").split(/\s+/).filter(Boolean);
  if (words.length > 1) {
    return words.map((word) => word[0]).join("").slice(0, 4);
  }

  return (words[0] || "").slice(0, 3);
}

// Register form (TI2-182): shows the next tag, Property-Department-Type-Number, for the chosen department and model.
// The server assigns the real tag when saving; this only previews it.
document.querySelectorAll("[data-tag-preview]").forEach((preview) => {
  const form = preview.closest("form");
  const department = form.querySelector("[data-department-picker]");
  const model = form.querySelector("select[name=model_id]");
  const shown = preview.querySelector("strong");
  const pick = preview.querySelector("[data-tag-pick]");
  const numbers = JSON.parse(preview.dataset.numbers || "{}");

  function update() {
    const departmentCode = department.selectedOptions[0]?.dataset.code;
    const typeCode = model.selectedOptions[0]?.dataset.typeCode;
    // Until both are chosen, a plain hint stands in for the tag.
    shown.hidden = !departmentCode || !typeCode;
    pick.hidden = !shown.hidden;
    if (shown.hidden) {
      return;
    }
    const next = (numbers[departmentCode + "-" + typeCode] || 0) + 1;
    shown.textContent = [preview.dataset.property, departmentCode, typeCode, String(next).padStart(4, "0")].join("-");
  }

  department.addEventListener("change", update);
  model.addEventListener("change", update);
  update();
});

document.querySelectorAll("[data-department-form]").forEach((form) => {
  const name = form.querySelector("[data-department-name]");
  const code = form.querySelector("[data-department-code]");
  const starter = JSON.parse(form.dataset.starter || "{}");
  let typedByHand = code.value !== "";

  code.addEventListener("input", () => {
    typedByHand = code.value !== "";
  });
  name.addEventListener("input", () => {
    if (!typedByHand) {
      code.value = suggestDepartmentCode(name.value, starter);
    }
  });
});

// Asset types: fills the empty code boxes with the suggested codes. Nothing is saved until "Save codes".
document.querySelectorAll("[data-fill-codes]").forEach((button) => {
  const empty = () => [...button.form.querySelectorAll("[data-suggested]")].filter((input) => input.dataset.suggested && !input.value);
  button.hidden = empty().length === 0;
  button.addEventListener("click", () => {
    const boxes = empty();
    boxes.forEach((input) => { input.value = input.dataset.suggested; });
    boxes[0]?.focus();
  });
});
