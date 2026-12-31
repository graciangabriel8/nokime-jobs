/* The waitlist on the closed page: sends the form to api/attente.php and says how it went, without leaving the page. */
(function () {
  var f = document.getElementById("liste"), ok = document.getElementById("listeOk");
  if (!f || !ok || !window.fetch) return;
  var err = f.querySelector(".liste-err"), go = f.querySelector("button");
  f.addEventListener("submit", function (e) {
    e.preventDefault();
    err.hidden = true; go.disabled = true;
    var stop = window.AbortController ? new AbortController() : null;   // a stalled connection: say so after 20 s
    var late = setTimeout(function () { if (stop) stop.abort(); }, 20000);
    fetch(f.action, { method: "POST", body: new FormData(f), signal: stop ? stop.signal : undefined }).then(function (r) {
      clearTimeout(late);
      if (!r.ok) throw new Error(String(r.status));
      f.hidden = true; document.querySelector(".door-body .lead").hidden = true; ok.hidden = false; ok.focus();
    }).catch(function () { clearTimeout(late); err.hidden = false; go.disabled = false; });
  });
})();
