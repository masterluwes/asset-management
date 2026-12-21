/*
 * Form basics for every HAMS screen (TI2-184), loaded once by hams.shell:
 * a * on every required field, an eye button on every password field, and after a failed submit
 * a count of the fields to fix at the top, then a scroll to and focus on the first one.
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
            if (!label || label.querySelector(".required-mark")) continue;
            const mark = document.createElement("span");
            mark.className = "required-mark";
            mark.setAttribute("aria-hidden", "true"); // the required attribute already tells screen readers
            mark.textContent = " *";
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

    /** Fields the server flagged: aria-invalid, or a field with an error message beside it. In page order. */
    function invalidFields() {
        const fields = new Set(document.querySelectorAll("form [aria-invalid=true]"));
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
        let summary = document.querySelector(".feedback.error[role=alert]");
        if (!summary) {
            summary = document.createElement("p");
            summary.className = "feedback error";
            summary.setAttribute("role", "alert");
            fields[0].closest("form").before(summary);
        }
        summary.textContent = fields.length === 1 ? words.oneProblem : words.manyProblems.replace(":count", fields.length);
        const first = fields[0].matches("fieldset") ? fields[0].querySelector(control) || fields[0] : fields[0];
        first.scrollIntoView({ block: "center", behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
        first.focus({ preventScroll: true });
    }

    function run() {
        const marked = [...document.querySelectorAll("form")].filter((form) => {
            addEyeButtons(form);
            return markRequired(form) > 0;
        });
        if (marked.length) {
            // "* required" once per screen, above the first form that has a *.
            const note = document.createElement("p");
            note.className = "required-note";
            note.textContent = words.requiredNote;
            marked[0].prepend(note);
        }
        showProblems();
    }

    document.readyState === "loading" ? document.addEventListener("DOMContentLoaded", run) : run();
})();
