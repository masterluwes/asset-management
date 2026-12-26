/*
 * Form basics for every HAMS screen (TI2-184), loaded once by hams.shell:
 * a * on every required field, an eye button on every password field, and after a failed submit
 * a count of the fields to fix at the top, then a scroll to and focus on the first one.
 * It also opens and closes the forms that sit in a small window (x-hams-dialog).
 * Typed values come back from the server through old(); this script only reads the page.
 * Words come from the script tag's data-* attributes so they stay in the translation files.
 */
(() => {
    const words = document.currentScript.dataset;
    const control = "input:not([type=hidden]):not([type=submit]):not([type=button]), select, textarea";

    function labelOf(field) {
        if (field.matches("fieldset")) return field.querySelector("legend");
        return field.closest("label") || (field.id && document.querySelector(`label[for="${CSS.escape(field.id)}"]`));
    }

    /** Returns how many fields of the form got a *. */
    function markRequired(form) {
        let marked = 0;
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
                marked++;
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
            marked++;
        }

        return marked;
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
        const refused = document.querySelector("dialog[data-open]");
        if (refused) openDialog(refused);
    }

    function run() {
        listenForDialogs();
        const marked = [...document.querySelectorAll("form")].filter((form) => {
            addEyeButtons(form);
            return markRequired(form) > 0;
        });
        if (marked.length) {
            // "* required" once on the screen, above the first form that has a *, and once in each window.
            const inWindow = marked.filter((form) => form.closest("dialog"));
            for (const form of [marked.find((form) => !inWindow.includes(form)), ...inWindow].filter(Boolean)) {
                const note = document.createElement("p");
                note.className = "required-note";
                note.textContent = words.requiredNote;
                form.prepend(note);
            }
        }
        showProblems();
    }

    document.readyState === "loading" ? document.addEventListener("DOMContentLoaded", run) : run();
})();
