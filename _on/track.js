/* ON LP Kit - rastreamento próprio + eventos de conversão para os pixels configurados no painel. */
(function () {
  "use strict";
  var C = window.ON_CFG || {};
  var qs = new URLSearchParams(location.search);
  var mobile = /Mobi|Android|iPhone|iPad/i.test(navigator.userAgent) ? 1 : 0;

  function send(o) {
    if (!C.log) return;
    o.m = mobile;
    try {
      var body = JSON.stringify(o);
      var url = (C.root || "") + "_on/hit.php";
      if (navigator.sendBeacon) { navigator.sendBeacon(url, new Blob([body], { type: "text/plain" })); }
      else { var x = new XMLHttpRequest(); x.open("POST", url, true); x.send(body); }
    } catch (e) { /* silencioso */ }
  }

  function service() {
    var m = document.querySelector("[data-service]");
    return m ? m.getAttribute("data-service") : document.title;
  }

  // origem do visitante (UTM / referência)
  function source() {
    var s = qs.get("utm_source") || "";
    if (!s && qs.get("gclid")) s = "google-ads";
    if (!s && qs.get("fbclid")) s = "facebook";
    if (!s && document.referrer) { try { s = new URL(document.referrer).hostname.replace(/^www\./, ""); } catch (e) {} }
    return s;
  }

  // 1) visita (única por sessão = "u")
  var uniq = 0;
  try { if (!sessionStorage.getItem("on_seen")) { sessionStorage.setItem("on_seen", "1"); uniq = 1; } } catch (e) { uniq = 1; }
  send({ t: "view", u: uniq, s: source(), c: qs.get("utm_campaign") || "", k: qs.get("utm_term") || qs.get("kw") || "" });

  // 2) conversões e cliques
  function label(el) {
    return el.getAttribute("data-pos") || el.id || (el.textContent || "").replace(/\s+/g, " ").trim().slice(0, 40) || el.tagName.toLowerCase();
  }
  document.addEventListener("click", function (e) {
    var el = e.target.closest ? e.target.closest("a,button,summary") : null;
    if (!el) return;
    var lab = label(el);
    var wa = el.tagName === "A" && /^https:\/\/wa\.me\//.test(el.getAttribute("href") || "");
    if (wa) {
      send({ t: "wa", l: lab, c: qs.get("utm_campaign") || "" });
      var svc = service();
      try { if (window.fbq) window.fbq("track", "Lead", { content_name: svc, content_category: lab }); } catch (x) {}
      try { if (window.ttq) window.ttq.track("Contact", { content_name: svc }); } catch (x) {}
      try { if (window.clarity) window.clarity("event", "whatsapp_click"); } catch (x) {}
      try { if (window.uetq) window.uetq.push("event", "whatsapp_click", { event_category: "lead", event_label: lab }); } catch (x) {}
      try { if (window.hj) window.hj("event", "whatsapp_click"); } catch (x) {}
      try { if (window.lintrk && C.liConv) window.lintrk("track", { conversion_id: C.liConv }); } catch (x) {}
    } else {
      send({ t: "click", l: lab });
    }
  }, true);

  // 3) profundidade de rolagem (25/50/75/100%)
  if (C.scroll) {
    var marks = [25, 50, 75, 100], done = {}, ticking = false;
    var onScroll = function () {
      ticking = false;
      var h = document.documentElement.scrollHeight - window.innerHeight;
      if (h <= 0) return;
      var pct = Math.round((window.scrollY / h) * 100);
      marks.forEach(function (m) {
        if (pct >= m && !done[m]) {
          done[m] = 1;
          send({ t: "scroll", l: String(m) });
          window.dataLayer = window.dataLayer || [];
          window.dataLayer.push({ event: "scroll_depth", percent: m });
        }
      });
    };
    window.addEventListener("scroll", function () { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } }, { passive: true });
  }
})();
