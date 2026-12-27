/*
 * Form basics for every HAMS screen (TI2-184), loaded once by hams.shell:
 * a * on every required field, an eye button on every password field, and after a failed submit
 * a count of the fields to fix at the top, then a scroll to and focus on the first one.
 * It also opens and closes the forms that sit in a small window (x-hams-dialog), sends a form only once with
 * "Saving…" on its button, asks before typed values are lost, and says when there is no internet connection.
 * Typed values come back from the server through old(); this script only reads the page.
 * Words come from the script tag's data-* attributes so they stay in the translation files.
 */
(() => {
    const words = document.currentScript.dataset;
    const ownAddress = document.currentScript.src;
    const control = "input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea";

    function labelOf(field) {
        if (field.matches("fieldset")) return field.querySelector("legend");
        return field.closest("label") || (field.id && document.querySelector(`label[for="${CSS.escape(field.id)}"]`));
    }

    function markRequired(form) {
        for (const field of form.querySelectorAll("[required]")) {
            const label = labelOf(field);
            if ((label && label.querySelector(".required-mark")) || (!label && field.matches("fieldset"))) continue;
            const mark = document.createElement("span");
            mark.className = "required-mark";
            mark.setAttribute("aria-hidden", "true"); // the required attribute already tells screen readers
            mark.textContent = " *";
            if (!label) {
                // A field named only by aria-label, like a reason box in a table row: the * goes right after it.
                field.after(mark);
                continue;
            }
            // Keep the label's words and the * together in one span, since labels are flex columns.
            const text = [...label.childNodes].find((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim());
            if (text) {
                const caption = document.createElement("span");
                caption.className = "label-text";
                text.replaceWith(caption);
                caption.append(text.textContent.trim(), mark);
            } else {
                label.prepend(mark);
            }
        }
    }

    function addEyeButtons(form) {
        for (const field of form.querySelectorAll("input[type=password]")) {
            // Hidden fields, like the sign-in page's anti-autofill decoy, have nothing to show.
            if (field.getAttribute("aria-hidden") === "true" || field.style.display === "none") continue;
            const wrap = document.createElement("span");
            wrap.className = "password-wrap";
            field.before(wrap);
            wrap.append(field);
            const eye = document.createElement("button");
            eye.type = "button";
            eye.className = "password-eye";
            eye.setAttribute("aria-pressed", "false");
            eye.setAttribute("aria-label", words.showPassword);
            eye.innerHTML = '<i class="fas fa-eye" aria-hidden="true"></i>';
            eye.addEventListener("click", () => {
                const show = field.type === "password";
                field.type = show ? "text" : "password";
                eye.setAttribute("aria-pressed", String(show));
                eye.setAttribute("aria-label", show ? words.hidePassword : words.showPassword);
                eye.firstElementChild.className = show ? "fas fa-eye-slash" : "fas fa-eye";
            });
            wrap.append(eye);
        }
    }

    const listed = (value) => (value || "").split(" ").filter(Boolean);
    const baseName = (name) => name.split("[")[0];

    /**
     * The form that was sent: its field names best match the sent input and the error keys. Fields the form has
     * but did not send count against it, so an Edit form with _method loses to an Add form with the same fields.
     */
    function sentForm(errorKeys) {
        const sent = new Set([...listed(words.oldFields), ...errorKeys].map((key) => key.split(".")[0]));
        let best = null;
        let bestScore = 0;
        let tied = false;
        for (const form of document.querySelectorAll("form")) {
            const names = new Set([...form.querySelectorAll("[name]")].map((field) => baseName(field.name)));
            const matches = [...names].filter((name) => sent.has(name)).length;
            const score = matches ? matches - (names.size - matches) : 0;
            if (matches && (best === null || score > bestScore)) [best, bestScore, tied] = [form, score, false];
            else if (matches && score === bestScore) tied = true;
        }
        // Identical forms, like one reason box per table row, can't be told apart: better no focus than the wrong row.
        return tied ? null : best;
    }

    /**
     * Fallback for forms that don't mark their fields: the fields the server's error keys name ("results.5" is
     * results[5], "permissions.0" is permissions[]), or else the form's empty required fields.
     */
    function namedFields() {
        const errorKeys = listed(words.errorFields);
        const form = errorKeys.length && sentForm(errorKeys);
        if (!form) return [];
        form.closest("details")?.setAttribute("open", ""); // an Edit form tucked away in a closed <details>
        const named = errorKeys.flatMap((key) => {
            const [head, ...rest] = key.split(".");
            const candidates = [head + rest.map((part) => `[${part}]`).join(""), `${head}[]`];
            return candidates.map((name) => form.querySelector(`[name="${CSS.escape(name)}"]`)).filter(Boolean).slice(0, 1);
        });
        const isEmpty = (field) => (field.type === "checkbox" || field.type === "radio" ? !field.checked : !field.value);
        const fields = named.length ? named : [...form.querySelectorAll(control)].filter((field) => field.required && isEmpty(field));
        fields.forEach((field) => field.setAttribute("aria-invalid", "true"));
        return fields;
    }

    /** Fields the server flagged: aria-invalid, or a field with an error message beside it. In page order. */
    function invalidFields() {
        const fields = new Set(document.querySelectorAll("form [aria-invalid=true]"));
        if (!fields.size && !document.querySelector("form .error:not(.feedback)")) {
            namedFields().forEach((field) => fields.add(field));
        }
        document.querySelectorAll("form .error:not(.feedback)").forEach((message, index) => {
            if (message.parentElement.closest("[aria-invalid=true]")) return; // e.g. inside a flagged fieldset
            const field = message.parentElement.querySelector(control);
            if (!field) return;
            message.id ||= `field-error-${index}`;
            field.setAttribute("aria-invalid", "true");
            field.setAttribute("aria-describedby", [field.getAttribute("aria-describedby"), message.id].filter(Boolean).join(" "));
            fields.add(field);
        });
        return [...fields].sort((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1));
    }

    function showProblems() {
        const fields = invalidFields();
        if (!fields.length) return;
        // Right above the form with the first problem, so on a long page it is in view with the field.
        const summary = document.createElement("p");
        summary.className = "feedback error form-summary";
        summary.setAttribute("role", "alert");
        summary.textContent = fields.length === 1 ? words.oneProblem : words.manyProblems.replace(":count", fields.length);
        fields[0].closest("form").before(summary);
        refused.add(fields[0].closest("form"));

        const dialog = fields[0].closest("dialog");
        if (dialog && !dialog.open) dialog.showModal();
        const first = fields[0].matches("fieldset") ? fields[0].querySelector(control) || fields[0] : fields[0];
        const behavior = matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth";
        // Show the message and the field together when they fit; otherwise the field wins.
        const fits = first.getBoundingClientRect().bottom - summary.getBoundingClientRect().top < window.innerHeight - 16;
        (fits ? summary : first).scrollIntoView({ block: fits ? "start" : "center", behavior });
        first.focus({ preventScroll: true });
    }

    function openDialog(dialog) {
        if (dialog.matches("details")) {
            // A form that opens in the page itself, from a button elsewhere on it.
            dialog.open = !dialog.open;
            if (dialog.open) dialog.querySelector(control)?.focus();
            return;
        }
        dialog.showModal();
        dialog.querySelector(control)?.focus(); // not the close button, which comes first
    }

    /** A click beside the window does not close it, so typed values are never lost by accident; Esc and Cancel do. */
    function listenForDialogs() {
        document.addEventListener("click", (event) => {
            const opener = event.target.closest("[data-opens]");
            if (opener) openDialog(document.getElementById(opener.dataset.opens));
            else if (event.target.closest("[data-close]")) event.target.closest("dialog")?.close();
        });
        const sentBack = document.querySelector("dialog[data-open]");
        if (sentBack) openDialog(sentBack);
    }

    /* Sending a form: once, with its button saying so. */

    const sending = new Map(); // form => what puts its button back
    const checked = new WeakSet(); // forms whose connection was just checked

    function showSending(form, button) {
        form.setAttribute("aria-busy", "true");
        const content = [...button.childNodes];
        button.setAttribute("aria-busy", "true");
        if (button.matches(".button")) {
            button.style.minWidth = `${button.offsetWidth}px`;
            const spinner = document.createElement("i");
            spinner.className = "fas fa-spinner fa-spin";
            spinner.setAttribute("aria-hidden", "true");
            button.replaceChildren(spinner, form.dataset.busy || words.saving);
        }
        sending.set(form, () => {
            form.removeAttribute("aria-busy");
            button.removeAttribute("aria-busy");
            button.style.minWidth = "";
            button.replaceChildren(...content);
            sending.delete(form);
        });
    }

    function showNotSent(form, button) {
        document.querySelectorAll(".offline-error").forEach((message) => message.remove());
        const message = document.createElement("p");
        message.className = "feedback error offline-error";
        message.setAttribute("role", "alert");
        message.textContent = form.dataset.offline || words.offline;
        const bar = button.closest(".submit-bar"); // stays in view at the bottom of a long checklist
        bar ? bar.prepend(message) : (button.closest(".dialog-actions, .filter-actions, .footer") || button).before(message);
        button.scrollIntoView({ block: "nearest" }); // the message pushed it down
    }

    /** A phone can be on Wi-Fi that has no internet, which only a request can tell. */
    async function reachable() {
        try {
            await fetch(ownAddress, { method: "HEAD", cache: "no-store", signal: AbortSignal.timeout?.(8000) });
            return true;
        } catch {
            return false;
        }
    }

    /** Listens on the document, so a form's own checks run first and can still stop it. */
    async function onSubmit(event) {
        const form = event.target;
        if (event.defaultPrevented || form.method !== "post") return;
        if (sending.has(form)) return event.preventDefault();
        const button = event.submitter || form.querySelector("button:not([type=button])");
        if (!button) return;
        if (!leaving && unsavedForms(form).length) {
            event.preventDefault();
            return askToLeave(() => form.requestSubmit(button));
        }
        if (!navigator.onLine) {
            event.preventDefault();
            return showNotSent(form, button);
        }
        showSending(form, button);
        if (shrinking.has(form)) {
            // Sent right after choosing a photo: the large original must not go out instead.
            event.preventDefault();
            await shrinking.get(form);
            sending.get(form)?.();
            return form.requestSubmit(button);
        }
        if ("checkConnection" in form.dataset && !checked.has(form)) {
            event.preventDefault();
            const connected = await reachable();
            sending.get(form)?.();
            if (!connected) return showNotSent(form, button);
            checked.add(form);
            form.requestSubmit(button);
            checked.delete(form);
            return;
        }
        leaving = true;
    }

    /* Leaving a page with typed values that were not saved. */

    const touched = new Set();
    const refused = new Set(); // sent back by the server: its values look untouched but are not saved
    let leaving = false;
    let leave = null; // what to do once the person chooses to discard

    function hasChanged(field) {
        if (!field.name || field.disabled || !field.matches(control)) return false;
        if (field.matches("[type=checkbox], [type=radio]")) return field.checked !== field.defaultChecked;
        if (field.matches("select")) {
            return field.selectedIndex !== Math.max(0, [...field.options].findIndex((option) => option.defaultSelected));
        }
        return field.value !== field.defaultValue;
    }

    /** Not the checklist, which keeps its answers on the device, nor a window the person closed. */
    function unsavedForms(except) {
        return [...new Set([...touched, ...refused])].filter((form) => form !== except && form.isConnected
            && form.method === "post" && !form.matches("[data-draft-key]") && !form.closest("dialog:not([open])")
            && (refused.has(form) || [...form.elements].some(hasChanged)));
    }

    function askToLeave(proceed) {
        leave = proceed;
        document.getElementById("unsaved").showModal();
    }

    function listenForLeaving() {
        if (!document.getElementById("unsaved")) return; // the sign-in pages have nothing to lose
        document.addEventListener("input", (event) => event.target.form && touched.add(event.target.form));
        document.addEventListener("change", (event) => event.target.form && touched.add(event.target.form));
        document.addEventListener("click", (event) => {
            if (event.target.closest("[data-discard]")) {
                leaving = true;
                document.getElementById("unsaved").close();
                return leave();
            }
            const link = event.target.closest("a[href]");
            if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const samePage = link.hash && link.href.split("#")[0] === location.href.split("#")[0];
            if (samePage || link.download || (link.target && link.target !== "_self") || !link.protocol.startsWith("http")) return;
            if (!unsavedForms().length) return;
            event.preventDefault();
            askToLeave(() => location.assign(link.href));
        });
        // Closing the tab, reloading and Back: only the browser may ask, in its own words.
        addEventListener("beforeunload", (event) => {
            if (!leaving && unsavedForms().length) event.preventDefault();
        });
    }

    /* The line under the top bar while there is no connection. */

    function showConnection() {
        const note = document.querySelector(".offline-note");
        if (!note) return;
        note.classList.toggle("is-offline", !navigator.onLine);
        if (!navigator.onLine) {
            note.textContent = note.dataset.offline;
        } else if (note.textContent) {
            note.textContent = note.dataset.online;
            document.querySelectorAll(".offline-error").forEach((message) => message.remove());
            setTimeout(() => navigator.onLine && (note.textContent = ""), 5000);
        }
    }

    /* Phone photos are often larger than the server takes; 1600 px is plenty to see what is wrong. */
    window.hamsSmallerPhoto = async (file) => {
        try {
            const image = await createImageBitmap(file);
            const scale = Math.min(1, 1600 / Math.max(image.width, image.height));
            const canvas = document.createElement("canvas");
            canvas.width = Math.round(image.width * scale);
            canvas.height = Math.round(image.height * scale);
            canvas.getContext("2d").drawImage(image, 0, 0, canvas.width, canvas.height);
            const blob = await new Promise((done) => canvas.toBlob(done, "image/jpeg", 0.8));
            return blob && blob.size < file.size ? new File([blob], file.name.replace(/\.\w+$/, "") + ".jpg", { type: "image/jpeg" }) : file;
        } catch {
            return file;
        }
    };

    const shrinking = new Map(); // form => its photo that is still being made smaller

    function onPhoto(event) {
        const input = event.target;
        if (!input.matches?.("input[type=file][name=photo]") || !input.files[0]) return;
        const work = shrinkPhoto(input).finally(() => shrinking.get(input.form) === work && shrinking.delete(input.form));
        shrinking.set(input.form, work);
    }

    async function shrinkPhoto(input) {
        const chosen = input.files[0];
        const photo = await window.hamsSmallerPhoto(chosen);
        // Something else may have been picked in the meantime.
        if (photo === chosen || input.files[0] !== chosen) return;
        const files = new DataTransfer();
        files.items.add(photo);
        input.files = files.files;
    }

    function run() {
        listenForDialogs();
        listenForLeaving();
        document.addEventListener("submit", onSubmit);
        document.addEventListener("change", onPhoto);
        document.querySelectorAll("[data-print]").forEach((button) => button.addEventListener("click", () => print()));
        addEventListener("online", showConnection);
        addEventListener("offline", showConnection);
        // A page brought back with the Back button gets its buttons back.
        addEventListener("pageshow", (event) => {
            if (!event.persisted) return;
            leaving = false;
            sending.forEach((restore) => restore());
            showConnection();
        });
        showConnection();
        document.querySelectorAll("form").forEach((form) => {
            addEyeButtons(form);
            markRequired(form);
        });
        showProblems();
    }

    document.readyState === "loading" ? document.addEventListener("DOMContentLoaded", run) : run();
})();
