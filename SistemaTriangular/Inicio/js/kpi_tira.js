// Home (Panel de Control): lo de HOY, como se decidió el 7/12 para el Panel: entregas fallidas del día (FDR) y salida a
// tiempo de las rutas (base del PPC), con el semáforo del catálogo. El resto (OTIF del mes, por ruta, por repartidor)
// está en Home → Indicadores, adonde lleva el clic. Se actualiza cada 5 minutos.
(function () {
  var $t = $("#cp-kpi");
  if (!$t.length) return; // sin permiso para ver indicadores
  var esc = function (x) { return $("<div>").text(x == null ? "" : String(x)).html(); };
  var pct = function (v) { return v === null || v === undefined ? "—" : v.toLocaleString("es-AR", { maximumFractionDigits: 1 }) + "%"; };
  var n = function (x) { return Math.round(x).toLocaleString("es-AR"); };

  function item(sigla, nombre, detalle, d, k) {
    k = k || {};
    return '<div class="cp-kpi-item" title="' + esc((k.Formula || nombre) + (k.Objetivo ? " · Objetivo: " + k.Objetivo : "")) + '">' +
      '<span class="cp-kpi-sigla">' + esc(sigla) + "</span>" +
      '<span class="cp-kpi-txt">' + esc(nombre) + "<br>" + detalle + "</span>" +
      '<span class="cp-kpi-val ' + (d.color ? "cp-kpi-" + d.color : "") + '">' + pct(d.valor) + "</span></div>";
  }

  function cargar() {
    $.post("php/kpi_api.php", { accion: "hoy" }, null, "json").done(function (r) {
      if (!r || !r.ok) return;
      var cat = r.catalogo || {};
      var html =
        item("FDR", "Entregas fallidas hoy", n(r.FDR.num / 100) + " de " + n(r.FDR.den) + " visitas", r.FDR, cat.FDR) +
        item("PPC", "Salida a tiempo hoy", n(r.PPC.num / 100) + " de " + n(r.PPC.den) + " rutas hasta las 15:30" +
          (r.sinSalir ? ' · <span class="' + (r.pasoHorario ? "text-danger" : "") + '">' + r.sinSalir + " sin salir</span>" : ""), r.PPC, cat.PPC) +
        '<div class="cp-kpi-item cp-kpi-link"><span class="cp-kpi-sigla">OTIF</span><span class="cp-kpi-txt">Mes, por ruta y por repartidor<br>en Indicadores</span><i class="mdi mdi-arrow-right ms-auto"></i></div>';
      $t.html(html).removeClass("d-none");
    });
  }
  cargar();
  setInterval(cargar, 5 * 60 * 1000);
})();
