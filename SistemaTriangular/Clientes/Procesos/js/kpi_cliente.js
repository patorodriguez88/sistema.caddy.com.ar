// Ficha del cliente → Tablero → "Calidad de servicio": FDR y OTD de los envíos del cliente, por mes y en los
// últimos 90 días, con el semáforo del catálogo de Home → Indicadores (Procesos/php/kpi_cliente.php).
function cargarServicioCliente(clienteId) {
  var $b = $("#kpi_cliente_bloque").hide();
  var esc = function (t) { return $("<div>").text(t == null ? "" : String(t)).html(); };
  var colores = { verde: ["rgba(10,207,151,.16)", "#08a77a"], amarillo: ["rgba(255,188,0,.18)", "#b98300"], rojo: ["rgba(250,92,124,.16)", "#d93b5c"] };

  function valor(d, base) {
    if (!d || d.valor === null) return '<span class="text-muted">—</span>';
    var c = colores[d.color] || ["transparent", "inherit"];
    var txt = d.valor.toLocaleString("es-AR", { maximumFractionDigits: 1 }) + "%";
    var tip = Math.round(d.num / 100).toLocaleString("es-AR") + " de " + Math.round(d.den).toLocaleString("es-AR") + " " + base;
    return '<span title="' + esc(tip) + '" style="display:inline-block;min-width:58px;padding:2px 8px;border-radius:6px;font-weight:600;background:' + c[0] + ";color:" + c[1] + '">' + txt + "</span>";
  }

  $.post("Procesos/php/kpi_cliente.php", { id: clienteId }, null, "json").done(function (r) {
    if (!r || !r.ok) return;
    var u = r.ultimos90;
    if (!u || !u.visitas) return; // sin visitas en los últimos meses: no hay nada para mostrar
    var meses = Object.values(r.meses);
    var cat = r.catalogo || {};
    var fila = function (sigla, nombre, base) {
      var k = cat[sigla] || {};
      var ayuda = (k.Formula || "") + (k.Objetivo ? " · Objetivo: " + k.Objetivo : "");
      return '<tr><td class="text-start"><b title="' + esc(ayuda) + '" style="cursor:help;color:#727cf5">' + sigla + "</b> " + esc(nombre) +
        (k.Objetivo ? ' <small class="text-muted">(' + esc(k.Objetivo) + ")</small>" : "") + "</td>" +
        meses.map(function (m) { return '<td style="' + (m.enCurso ? "opacity:.55" : "") + '">' + valor(m[sigla], base) + "</td>"; }).join("") +
        '<td style="border-left:1px solid var(--ct-border-color)">' + valor(u[sigla], base) + "</td></tr>";
    };
    var html = '<table class="table table-sm mb-0 text-end" style="font-size:.85rem"><thead><tr class="text-muted"><th class="text-start fw-normal">Indicador</th>' +
      meses.map(function (m) { return '<th class="fw-normal">' + esc(m.etiqueta) + (m.enCurso ? " · en curso" : "") + "</th>"; }).join("") +
      '<th class="fw-bold" style="border-left:1px solid var(--ct-border-color)">Últimos 90 días</th></tr></thead><tbody>' +
      fila("FDR", "Entregas fallidas", "visitas") + fila("OTD", "Entregas a tiempo", "entregas con fecha prometida") + "</tbody></table>" +
      '<div class="text-muted small mt-1">' + u.visitas.toLocaleString("es-AR") + " visitas en 90 días" +
      (u.coberturaOTD !== null ? " · el OTD se mide sobre el " + u.coberturaOTD + "% de las entregas, las que tienen fecha prometida" : "") + "</div>";
    $("#kpi_cliente_tabla").html(html);
    $b.show();
  });
}
