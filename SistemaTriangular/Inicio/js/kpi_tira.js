// Home (Panel de Control): tira con los indicadores clave del mes en curso y el mes anterior, con el semáforo del
// catálogo. Usa el mismo cálculo y caché que Home → Indicadores (php/kpi_api.php); un clic lleva a esa pantalla.
(function () {
  var $t = $("#cp-kpi");
  if (!$t.length) return; // sin permiso para ver indicadores
  var SIGLAS = ["FDR", "OTD", "PPC", "RP"];
  var esc = function (x) { return $("<div>").text(x == null ? "" : String(x)).html(); };
  var fmt = function (k, v) {
    if (v === null || v === undefined) return "—";
    return v.toLocaleString("es-AR", { maximumFractionDigits: 1 }) + (k.Unidad === "%" ? "%" : "");
  };
  $.post("php/kpi_api.php", { accion: "datos", tipo: "mes" }, null, "json").done(function (r) {
    if (!r || !r.ok || !r.periodos || r.periodos.length < 2) return;
    var actual = r.periodos[r.periodos.length - 1].clave;
    var anterior = r.periodos[r.periodos.length - 2];
    var html = SIGLAS.map(function (s) {
      var k = r.catalogo.find(function (x) { return x.Sigla === s; });
      if (!k) return "";
      var vals = (r.empresa || {})[s] || {};
      var d = vals[actual] || {}, a = vals[anterior.clave] || {};
      return '<div class="cp-kpi-item" title="' + esc(k.Nombre + " · " + k.Formula + (k.Objetivo ? " · Objetivo: " + k.Objetivo : "")) + '">' +
        '<span class="cp-kpi-sigla">' + esc(s) + "</span>" +
        '<span class="cp-kpi-txt">' + esc(k.Nombre) + "<br>" + esc(anterior.etiqueta) + ": " + fmt(k, a.valor) + "</span>" +
        '<span class="cp-kpi-val ' + (d.color ? "cp-kpi-" + d.color : "") + '">' + fmt(k, d.valor) + "</span></div>";
    }).join("");
    if (html) $t.html(html).removeClass("d-none");
  });
})();
