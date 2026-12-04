(function () {
  "use strict";
  // contadores de caracteres (título / descrição)
  document.querySelectorAll("[data-count]").forEach(function (el) {
    var r = el.getAttribute("data-count").split(",").map(Number);
    var c = document.createElement("small");
    c.className = "counter";
    el.insertAdjacentElement("afterend", c);
    function upd() {
      var n = el.value.length;
      c.textContent = n + " caracteres (ideal " + r[0] + " a " + r[1] + ")";
      c.className = "counter " + (n >= r[0] && n <= r[1] ? "good" : "bad");
    }
    el.addEventListener("input", upd); upd();
  });

  // prévia do Google
  var t = document.getElementById("f_seo_title"), d = document.getElementById("f_seo_description"), u = document.getElementById("f_site_url");
  var pt = document.getElementById("serp-title"), pd = document.getElementById("serp-desc"), pu = document.getElementById("serp-url");
  if (t && pt) {
    function cut(s, n) { return s.length > n ? s.slice(0, n - 1).trim() + "…" : s; }
    function render() {
      pt.textContent = cut(t.value || "Título da página", 60);
      pd.textContent = cut(d.value || "A descrição da página aparece aqui.", 160);
      var url = (u && u.value) || location.origin + location.pathname.replace(/admin\/.*$/, "");
      pu.textContent = url.replace(/^https?:\/\//, "").replace(/\/$/, "").replace(/\//g, " › ");
    }
    [t, d, u].forEach(function (el) { if (el) el.addEventListener("input", render); });
    render();
  }

  // fecha o menu mobile ao tocar fora
  document.addEventListener("click", function (e) {
    if (document.body.classList.contains("navopen") && !e.target.closest(".side") && !e.target.closest(".burger")) {
      document.body.classList.remove("navopen");
    }
  });
})();
