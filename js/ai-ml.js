(function () {
    "use strict";

    var tabs = Array.prototype.slice.call(document.querySelectorAll(".ml-tabs [role=tab]"));
    if (!tabs.length) return;

    var panels = tabs.map(function (t) { return document.getElementById(t.getAttribute("aria-controls")); });
    document.documentElement.classList.add("ml-js");

    function select(index, focus) {
        tabs.forEach(function (t, i) {
            var on = i === index;
            t.setAttribute("aria-selected", on ? "true" : "false");
            t.tabIndex = on ? 0 : -1;
            if (panels[i]) panels[i].hidden = !on;
        });
        if (focus) tabs[index].focus();
    }

    tabs.forEach(function (t, i) {
        t.addEventListener("click", function () { select(i, false); });
        t.addEventListener("keydown", function (e) {
            var n = tabs.length, next = null;
            if (e.key === "ArrowRight" || e.key === "ArrowDown") next = (i + 1) % n;
            else if (e.key === "ArrowLeft" || e.key === "ArrowUp") next = (i - 1 + n) % n;
            else if (e.key === "Home") next = 0;
            else if (e.key === "End") next = n - 1;
            if (next !== null) { e.preventDefault(); select(next, true); }
        });
    });

    select(0, false);
})();
