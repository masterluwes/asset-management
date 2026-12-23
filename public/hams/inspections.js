// Room inspections (TI2-31): keep an unsent draft on the phone, and block submit until every asset has a result.
(function () {
  "use strict";

  document.querySelectorAll("[data-clear-draft]").forEach(function (marker) {
    localStorage.removeItem(marker.dataset.clearDraft);
  });

  var form = document.querySelector(".inspection-form");
  if (!form) return;

  var key = form.dataset.draftKey;
  var items = Array.prototype.slice.call(form.querySelectorAll(".checklist-item"));

  var DRAFT_MAX_AGE = 24 * 60 * 60 * 1000;

  // A draft older than 24 hours is dropped.
  function readDraft() {
    try {
      var stored = JSON.parse(localStorage.getItem(key));
      if (stored && stored.savedAt && Date.now() - stored.savedAt < DRAFT_MAX_AGE) return stored.items || {};
    } catch (e) {}
    localStorage.removeItem(key);
    return {};
  }

  // Values the server sent back (after an error or a room change) win over the draft.
  if (form.dataset.hasInput !== "1") {
    var draft = readDraft();
    items.forEach(function (item) {
      var id = item.dataset.asset;
      var saved = draft[id] || {};
      var radio = saved.result && item.querySelector('input[type=radio][value="' + saved.result + '"]');
      if (radio) radio.checked = true;
      if (saved.note) item.querySelector("textarea").value = saved.note;
    });
  }

  // "2 of 6 checked", kept up to date while answering.
  var progress = form.querySelector(".checklist-progress");
  function showProgress() {
    var checked = items.filter(function (item) {
      return item.querySelector("input[type=radio]:checked");
    }).length;
    progress.textContent = progress.dataset.template.replace(":checked", checked).replace(":total", items.length);
  }
  showProgress();

  function saveDraft() {
    var draft = {};
    items.forEach(function (item) {
      var checked = item.querySelector("input[type=radio]:checked");
      var note = item.querySelector("textarea").value;
      if (checked || note) draft[item.dataset.asset] = { result: checked ? checked.value : null, note: note };
    });
    localStorage.setItem(key, JSON.stringify({ savedAt: Date.now(), items: draft }));
  }

  form.addEventListener("change", function (event) {
    var item = event.target.closest(".checklist-item");
    if (item && item.querySelector("input[type=radio]:checked")) item.classList.remove("missing");
    showProgress();
    saveDraft();
  });
  form.addEventListener("input", saveDraft);

  var submitting = false;
  form.addEventListener("submit", function (event) {
    var missing = items.filter(function (item) {
      return !item.querySelector("input[type=radio]:checked");
    });
    items.forEach(function (item) {
      item.classList.toggle("missing", missing.indexOf(item) !== -1);
    });
    var message = form.querySelector(".missing-message");
    if (missing.length) {
      event.preventDefault();
      message.textContent = form.dataset.missingMessage;
      message.hidden = false;
      var reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      missing[0].scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "center" });
      missing[0].querySelector("input[type=radio]").focus({ preventScroll: true });
      return;
    }
    // The server ignores a repeated submit; this just avoids sending one.
    if (submitting) {
      event.preventDefault();
      return;
    }
    submitting = true;
    form.querySelector(".submit-bar button").disabled = true;
  });
  // Coming back with the Back button restores the page from cache with Submit still disabled.
  window.addEventListener("pageshow", function (event) {
    if (event.persisted) {
      submitting = false;
      form.querySelector(".submit-bar button").disabled = false;
    }
  });
})();
