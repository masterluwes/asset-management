// Asset lists: a click anywhere on a row opens the asset. The tag stays a real link for the keyboard,
// a new tab and screen readers; clicks on other links or controls, and text being selected, are left alone.
document.querySelectorAll("[data-row-links]").forEach((table) => {
  table.addEventListener("click", (event) => {
    const row = event.target.closest("tbody tr");
    const link = row?.querySelector("[data-row-link]");
    if (!link || event.target.closest("a, button, input, select, textarea, summary, label")) return;
    if (window.getSelection()?.toString()) return;
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1) {
      window.open(link.href, "_blank", "noopener");
    } else {
      window.location.assign(link.href);
    }
  });
  table.querySelectorAll("tbody tr").forEach((row) => { if (row.querySelector("[data-row-link]")) row.classList.add("row-link"); });
});
