/* Loyvo for WooCommerce: SMS length counter and the "Send test SMS" button. */
(function () {
  "use strict";
  var t = (window.loyvoWc && window.loyvoWc.i18n) || {};
  var BASIC = "@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞ\u001bÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
  var EXT = "^{}\\[~]|€\f";

  /* Same rules as Loyvo: GSM-7 160/153 (extension characters count twice), else Unicode 70/67. */
  function count(text) {
    var gsm = 0;
    var chars = Array.from(text);
    for (var i = 0; i < chars.length; i++) {
      var c = chars[i];
      if (EXT.indexOf(c) >= 0) gsm += 2;
      else if (BASIC.indexOf(c) >= 0) gsm += 1;
      else {
        var n = text.length; // UTF-16 code units, like Loyvo
        return { chars: n, parts: n === 0 ? 0 : n <= 70 ? 1 : Math.ceil(n / 67), unicode: true };
      }
    }
    return { chars: gsm, parts: gsm === 0 ? 0 : gsm <= 160 ? 1 : Math.ceil(gsm / 153), unicode: false };
  }

  function fmt(s, a) {
    return s.replace(/%(\d)\$s/g, function (_, i) { return a[Number(i) - 1]; });
  }

  document.querySelectorAll("textarea[data-loyvo-sms]").forEach(function (area) {
    var out = document.createElement("p");
    out.className = "description";
    area.insertAdjacentElement("afterend", out);
    var update = function () {
      var c = count(area.value);
      out.textContent = fmt(t.counter || "%1$s · %2$s · %3$s", [c.chars, c.parts, c.unicode ? t.unicode : t.gsm]);
      out.style.color = c.parts > 1 ? "#996800" : "";
    };
    area.addEventListener("input", update);
    update();
  });

  var btn = document.getElementById("loyvo-test-send");
  if (btn) {
    btn.addEventListener("click", function () {
      var result = document.getElementById("loyvo-test-result");
      var body = new URLSearchParams({ action: "loyvo_wc_test_sms", nonce: btn.dataset.nonce, phone: document.getElementById("loyvo-test-phone").value });
      btn.disabled = true;
      result.style.color = "";
      result.textContent = t.sending || "…";
      fetch(window.loyvoWc.ajaxUrl, { method: "POST", credentials: "same-origin", body: body })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          result.style.color = r.success ? "#008a20" : "#b32d2e";
          result.textContent = (r.data && r.data.message) || (r.success ? "OK" : "Error");
        })
        .catch(function (e) { result.style.color = "#b32d2e"; result.textContent = String(e); })
        .finally(function () { btn.disabled = false; });
    });
  }
})();
