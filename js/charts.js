/*
 * Tooltip for report charts. Any element with data-tip-label / data-tip-value
 * shows a tooltip on hover and on keyboard focus. Text is inserted with
 * textContent, never innerHTML, because labels come from the database.
 */
(function () {
    var tip = document.createElement("div");
    tip.className = "chart-tip";
    tip.setAttribute("role", "tooltip");
    hide();

    var value = document.createElement("strong");
    var label = document.createElement("span");
    var note = document.createElement("small");
    tip.append(value, label, note);
    document.body.appendChild(tip);

    function show(el, x, y) {
        value.textContent = el.dataset.tipValue || "";
        label.textContent = el.dataset.tipLabel || "";
        note.textContent = el.dataset.tipNote || "";
        tip.hidden = false;
        tip.style.display = "";

        var box = tip.getBoundingClientRect();
        var left = Math.min(x + 14, window.innerWidth - box.width - 8);
        var top = y - box.height - 12;
        if (top < 8) {
            top = y + 18;
        }
        tip.style.left = Math.max(8, left) + "px";
        tip.style.top = top + "px";
    }

    // Hide through both the attribute and an inline style, so the tooltip
    // disappears even if an older cached stylesheet overrides [hidden].
    function hide() {
        tip.hidden = true;
        tip.style.display = "none";
    }

    document.querySelectorAll("[data-tip-label]").forEach(function (el) {
        el.addEventListener("pointermove", function (event) {
            show(el, event.clientX, event.clientY);
        });
        el.addEventListener("pointerleave", hide);
        el.addEventListener("focus", function () {
            var r = el.getBoundingClientRect();
            show(el, r.left + r.width / 2, r.top);
        });
        el.addEventListener("blur", hide);
    });

    window.addEventListener("scroll", hide, { passive: true });

    // Safety net: hide whenever the pointer is over anything that isn't a
    // chart mark, or leaves the window, in case a pointerleave is missed.
    document.addEventListener("pointerover", function (event) {
        var target = event.target;
        if (!target.closest || !target.closest("[data-tip-label]")) {
            hide();
        }
    });
    document.documentElement.addEventListener("mouseleave", hide);
})();
