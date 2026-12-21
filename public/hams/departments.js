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
