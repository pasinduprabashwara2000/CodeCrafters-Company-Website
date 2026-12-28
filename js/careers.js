(function () {
    "use strict";
    var list = document.getElementById("cr-jobs");
    var form = document.getElementById("cr-form");
    if (!list || !form) return;
    var select = form.querySelector('[name="job_id"]');
    var submit = document.getElementById("cr-submit");
    var statusEl = document.getElementById("cr-status");
    var success = document.getElementById("cr-success");

    function el(tag, text, cls) {
        var n = document.createElement(tag);
        if (text) n.textContent = text;
        if (cls) n.className = cls;
        return n;
    }

    function bullets(box, title, text) {
        var lines = String(text || "").split("\n").map(function (s) { return s.trim(); }).filter(Boolean);
        if (!lines.length) return;
        box.appendChild(el("h4", title));
        var ul = el("ul");
        lines.forEach(function (s) { ul.appendChild(el("li", s)); });
        box.appendChild(ul);
    }

    function render(jobs) {
        list.textContent = "";
        if (!jobs.length) {
            list.appendChild(el("p", "There are no open roles right now. Please check back soon."));
            form.hidden = true;
            return;
        }
        jobs.forEach(function (j) {
            var card = el("article", "", "cr-job");
            card.appendChild(el("h3", j.title));
            var tags = el("div", "", "cr-tags");
            [j.department, j.location, j.work_mode, j.employment_type, j.experience].forEach(function (t) {
                if (t) tags.appendChild(el("span", t));
            });
            card.appendChild(tags);
            card.appendChild(el("p", j.summary));
            bullets(card, "What you will do", j.responsibilities);
            bullets(card, "What we look for", j.requirements);
            var btn = el("button", "Apply for this role →", "btn-primary");
            btn.type = "button";
            btn.addEventListener("click", function () {
                select.value = String(j.id);
                document.getElementById("apply").scrollIntoView({ behavior: "smooth" });
            });
            card.appendChild(btn);
            list.appendChild(card);
            var opt = el("option", j.title);
            opt.value = j.id;
            select.appendChild(opt);
        });
        if (jobs.length === 1) select.value = String(jobs[0].id);
    }

    fetch("api/jobs.php").then(function (r) { return r.json(); }).then(function (j) {
        if (!j.ok) throw new Error();
        render(j.jobs);
    }).catch(function () {
        list.textContent = "Open roles could not be loaded. Please refresh the page.";
    });

    function setStatus(msg, ok) {
        statusEl.textContent = msg;
        statusEl.classList.toggle("is-ok", !!ok);
    }

    form.addEventListener("submit", function (e) {
        e.preventDefault();
        var file = form.querySelector('[name="cv"]').files[0];
        if (file && file.size > 2 * 1024 * 1024) { setStatus("Your CV must be 2 MB or smaller."); return; }
        submit.disabled = true;
        setStatus("Submitting…", true);
        fetch("api/apply.php", { method: "POST", body: new FormData(form) }).then(function (r) {
            return r.json().catch(function () { return {}; });
        }).then(function (j) {
            if (!j.ok) throw new Error(j.error || "Something went wrong. Please try again.");
            form.hidden = true;
            success.hidden = false;
            success.focus();
        }).catch(function (err) {
            setStatus(err.message);
            submit.disabled = false;
        });
    });
})();
