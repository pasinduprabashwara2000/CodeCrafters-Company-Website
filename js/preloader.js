/* Site-wide preloader. Loaded synchronously in <head> so it paints before the page content. */
(function () {
    "use strict";
    var css =
        "#cc-preloader{position:fixed;inset:0;z-index:99999;display:grid;place-items:center;background:#f7f9ff;transition:opacity .4s ease,visibility .4s ease}" +
        "#cc-preloader.is-done{opacity:0;visibility:hidden;pointer-events:none}" +
        ".cc-pl-box{display:grid;justify-items:center;gap:18px}" +
        ".cc-pl-ring{position:relative;width:84px;height:84px;display:grid;place-items:center}" +
        ".cc-pl-ring::before{content:'';position:absolute;inset:0;border-radius:50%;border:3px solid #e4e8f3;border-top-color:#4267ff;border-right-color:#7a4dff;animation:cc-spin .9s linear infinite}" +
        ".cc-pl-ring img{width:44px;height:auto;animation:cc-pulse 1.4s ease-in-out infinite}" +
        ".cc-pl-word{font:800 20px/1 'Plus Jakarta Sans',system-ui,sans-serif;color:#111936;letter-spacing:-.3px}" +
        ".cc-pl-word span{background:linear-gradient(90deg,#4267ff,#7a4dff);-webkit-background-clip:text;background-clip:text;color:transparent}" +
        "@keyframes cc-spin{to{transform:rotate(360deg)}}" +
        "@keyframes cc-pulse{50%{transform:scale(.88);opacity:.75}}" +
        "@media (prefers-reduced-motion:reduce){.cc-pl-ring::before,.cc-pl-ring img{animation-duration:3s}#cc-preloader{transition:none}}";

    var style = document.createElement("style");
    style.textContent = css;
    document.head.appendChild(style);

    var el = document.createElement("div");
    el.id = "cc-preloader";
    el.setAttribute("role", "status");
    el.setAttribute("aria-label", "Loading");
    el.innerHTML = '<div class="cc-pl-box"><div class="cc-pl-ring"><img src="img/logo-icon.png" alt="" width="44" height="24"></div>' +
        '<div class="cc-pl-word">Code<span>Crafters</span></div></div>';
    document.documentElement.appendChild(el);

    var finished = false;
    function done() {
        if (finished) return;
        finished = true;
        el.classList.add("is-done");
        setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); }, 600);
    }

    if (document.readyState === "complete") { done(); }
    else { window.addEventListener("load", done); }
    window.addEventListener("pageshow", function (e) { if (e.persisted) done(); }); /* back/forward cache */
    setTimeout(done, 6000); /* never trap the visitor if a resource hangs */
})();
