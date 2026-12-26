// Room inspections (TI2-31): keep an unsent draft on the phone, and block submit until every asset has a result.
(function () {
  "use strict";

  var DRAFT_MAX_AGE = 24 * 60 * 60 * 1000;

  document.querySelectorAll("[data-clear-draft]").forEach(function (marker) {
    localStorage.removeItem(marker.dataset.clearDraft);
  });

  // Older drafts were kept per room only. Phones are shared, so nobody can tell whose they are: drop them, never restore them.
  Object.keys(localStorage).forEach(function (stored) {
    if (/^hams-inspection-\d+$/.test(stored)) localStorage.removeItem(stored);
  });

  // A room that was started on this phone but not submitted says so, and its button says Continue.
  document.querySelectorAll("[data-draft]").forEach(function (room) {
    var count = 0;
    try {
      var stored = JSON.parse(localStorage.getItem(room.dataset.draft));
      if (stored && Date.now() - stored.savedAt < DRAFT_MAX_AGE) {
        count = Object.keys(stored.items).filter(function (id) { return stored.items[id].result; }).length;
      }
    } catch (e) {}
    if (!count) return;
    var note = room.querySelector(".half-done");
    note.textContent = note.dataset.text.replace(":count", count);
    note.hidden = false;
    var button = room.querySelector("[data-continue]");
    button.firstChild.textContent = button.dataset.continue;
  });

  // Add an asset: the search narrows the list, and the usual ones step aside while searching.
  var find = document.querySelector("[data-find-type]");
  if (find) {
    var types = Array.prototype.slice.call(document.querySelectorAll("[data-types] li"));
    var usual = document.querySelector("[data-usual]");
    find.addEventListener("input", function () {
      var wanted = find.value.trim().toLowerCase();
      types.forEach(function (type) { type.hidden = type.dataset.name.indexOf(wanted) === -1; });
      if (usual) usual.hidden = wanted !== "";
      document.querySelector("[data-no-type]").hidden = types.some(function (type) { return !type.hidden; });
    });
  }

  // Where is it from: another room asks which one, anything else asks for the details of a new asset.
  var add = document.querySelector("[data-add-found]");
  if (add) {
    var from = add.querySelector("[data-from]");
    var fresh = add.querySelector("[data-new]");
    var send = add.querySelector("[data-add-label]");
    var showSource = function () {
      var source = add.querySelector("input[name=source]:checked");
      var moved = !!source && source.value === "moved";
      if (from) {
        from.hidden = !moved;
        from.querySelectorAll("input[name=asset]").forEach(function (asset) { asset.required = moved; });
      }
      fresh.hidden = moved;
      send.textContent = moved ? send.dataset.moveLabel : send.dataset.addLabel;
    };
    add.addEventListener("change", showSource);
    // Set after forms.js has put its *, so that stays on the question and not on the first answer.
    addEventListener("load", function () { add.querySelector("input[name=source]").required = true; });
    showSource();
    if (from) {
      var rooms = Array.prototype.slice.call(from.querySelectorAll("[data-room]"));
      var typed = from.querySelector("[data-from-room]");
      var showRooms = function () {
        var wanted = typed.value.trim().toLowerCase();
        rooms.forEach(function (room) {
          room.hidden = wanted === "" ? rooms.length > 6 : room.dataset.room.indexOf(wanted) !== 0;
        });
        from.querySelector("[data-no-room]").hidden = wanted === "" || rooms.some(function (room) { return !room.hidden; });
      };
      typed.addEventListener("input", showRooms);
      showRooms();
    }
  }

  var form = document.querySelector(".inspection-form");
  if (!form) return;

  var key = form.dataset.draftKey;
  var items = Array.prototype.slice.call(form.querySelectorAll(".checklist-item"));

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
  var areas = Array.prototype.slice.call(form.querySelectorAll(".checklist-area"));
  function showProgress() {
    var checked = items.filter(function (item) {
      return item.querySelector("input[type=radio]:checked");
    }).length;
    progress.textContent = progress.dataset.template.replace(":checked", checked).replace(":total", items.length);
    areas.forEach(function (area) {
      var own = area.querySelectorAll(".checklist-item");
      var done = area.querySelectorAll("input[type=radio]:checked").length;
      area.querySelector("[data-area-progress]").textContent = area.dataset.template.replace(":checked", done).replace(":total", own.length);
      area.classList.toggle("done", done === own.length);
    });
  }
  showProgress();
  // Areas that were finished before stay folded; at least one is open.
  areas.forEach(function (area) { area.open = !area.classList.contains("done"); });
  if (areas.length && !areas.some(function (area) { return area.open; })) areas[areas.length - 1].open = true;

  // "What is wrong?": one tap on a usual reason writes the note; Other opens the note to type in.
  function showReasons(item) {
    var note = item.querySelector("textarea");
    var chips = Array.prototype.slice.call(item.querySelectorAll("[data-reason]"));
    var known = chips.some(function (chip) { return chip.dataset.reason && chip.dataset.reason === note.value; });
    var other = item.dataset.other === "1" || (note.value !== "" && !known);
    chips.forEach(function (chip) {
      chip.setAttribute("aria-pressed", String(chip.dataset.reason ? !other && chip.dataset.reason === note.value : other));
    });
    var missing = item.querySelector(".result-missing input").checked;
    item.querySelector(".reasons").hidden = missing;
    note.hidden = !missing && !other;
    // A missing asset has nothing to photograph.
    item.querySelector("[data-photo]").hidden = missing;
  }
  items.forEach(showReasons);
  // Scanning a label goes to that asset in this list instead of leaving it.
  var scanNote = form.querySelector("[data-scan-note]");
  document.addEventListener("hams:scan", function (event) {
    event.preventDefault();
    var id = (event.detail.match(/\/(?:hardware|asset-registry)\/(\d+)\/?$/) || [])[1];
    var item = items.filter(function (row) { return id ? row.dataset.asset === id : row.dataset.tag.toLowerCase() === event.detail.toLowerCase(); })[0];
    scanNote.hidden = !!item;
    if (!item) return scanNote.scrollIntoView({ block: "center" });
    item.closest("details").open = true;
    item.scrollIntoView({ block: "center" });
    item.querySelector("input[type=radio]").focus();
    items.forEach(function (row) { row.classList.toggle("scanned", row === item); });
  });

  form.addEventListener("click", function (event) {
    var chip = event.target.closest("[data-reason]");
    if (!chip) return;
    var item = chip.closest(".checklist-item");
    var note = item.querySelector("textarea");
    item.dataset.other = chip.dataset.reason ? "0" : "1";
    note.value = chip.dataset.reason && chip.getAttribute("aria-pressed") !== "true" ? chip.dataset.reason : "";
    showReasons(item);
    if (!chip.dataset.reason) note.focus();
    saveDraft();
  });

  // Photos are made smaller on the phone and sent at once, so weak hotel wifi only carries a small file.
  function smaller(file) {
    return createImageBitmap(file).then(function (image) {
      var scale = Math.min(1, 1600 / Math.max(image.width, image.height));
      var canvas = document.createElement("canvas");
      canvas.width = Math.round(image.width * scale);
      canvas.height = Math.round(image.height * scale);
      canvas.getContext("2d").drawImage(image, 0, 0, canvas.width, canvas.height);
      return new Promise(function (done) { canvas.toBlob(function (blob) { done(blob || file); }, "image/jpeg", 0.8); });
    }).catch(function () { return file; });
  }
  form.querySelectorAll("[data-photo]").forEach(function (box) {
    var input = box.querySelector("input");
    var text = box.querySelector("[data-photo-text]");
    var status = box.querySelector("[data-photo-status]");
    input.addEventListener("change", function (event) {
      event.stopPropagation();
      if (!input.files.length) return;
      status.textContent = text.dataset.sending;
      smaller(input.files[0]).then(function (photo) {
        var data = new FormData();
        data.append("photo", photo, "photo.jpg");
        data.append("_token", form.querySelector("[name=_token]").value);
        return fetch(box.dataset.photo, { method: "POST", body: data, headers: { Accept: "application/json" } });
      }).then(function (response) {
        if (!response.ok) throw new Error();
        return response.json();
      }).then(function (saved) {
        // A refused photo also answers with status 200.
        if (!saved.url) throw new Error();
        var link = box.querySelector("a");
        link.href = link.querySelector("img").src = saved.url;
        link.hidden = false;
        text.textContent = text.dataset.again;
        status.textContent = "";
      }).catch(function () { status.textContent = text.dataset.failed; }).finally(function () { input.value = ""; });
    });
  });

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
    if (event.target.type === "radio") {
      // A problem that turns out fine loses its note.
      if (event.target.value === "working") {
        item.querySelector("textarea").value = "";
        item.dataset.other = "0";
      }
      showReasons(item);
    }
    showProgress();
    // Moving on to another area folds the finished ones, so the page gets shorter and nothing jumps under the thumb.
    areas.forEach(function (area) {
      if (area.open && area.classList.contains("done") && !area.contains(event.target)) {
        var before = event.target.getBoundingClientRect().top;
        area.open = false;
        window.scrollBy(0, event.target.getBoundingClientRect().top - before);
      }
    });
    saveDraft();
  });
  form.addEventListener("input", saveDraft);
  // Answers that came back from the server (a correction, or a room that changed) are kept like typed ones.
  if (form.dataset.hasInput === "1") saveDraft();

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
      areas.forEach(function (area) { if (area.querySelector(".checklist-item.missing")) area.open = true; });
      missing[0].scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "center" });
      missing[0].querySelector("input[type=radio]").focus({ preventScroll: true });
    } else {
      message.hidden = true;
    }
  });
})();
