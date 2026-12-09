// Home → Indicadores: tablero con semáforo (php/kpi_api.php). Mensual: 6 meses; semanal: 8 semanas.
(function () {
  var tipo = "mes";
  var ultimo = null;
  var esc = function (t) { return $("<div>").text(t == null ? "" : String(t)).html(); };

  function formato(k, v) {
    if (v === null || v === undefined) return "—";
    if (k.Unidad === "%") return v.toLocaleString("es-AR", { maximumFractionDigits: 1 }) + "%";
    if (k.Unidad === "$") return "$ " + Math.round(v).toLocaleString("es-AR");
    if (k.Unidad === "km") return v.toLocaleString("es-AR", { maximumFractionDigits: 1 }) + " km";
    if (k.Unidad === "h") return v.toLocaleString("es-AR", { maximumFractionDigits: 1 }) + " h";
    return v.toLocaleString("es-AR", { maximumFractionDigits: 1 });
  }

  function ayuda(k) {
    return "<b>" + esc(k.Nombre) + "</b>" + (k.NombreEn ? " <i>(" + esc(k.NombreEn) + ")</i>" : "") +
      "<br>" + esc(k.Formula) + "<br><b>Objetivo:</b> " + esc(k.Objetivo || "—") +
      (k.Duenio ? "<br><b>Dueño:</b> " + esc(k.Duenio) : "") + (k.Nota ? "<br><span class='text-muted'>" + esc(k.Nota) + "</span>" : "");
  }

  function sigla(k) {
    return '<span class="kpi-sigla" tabindex="0" data-bs-toggle="popover" data-bs-trigger="hover focus" data-bs-html="true" data-bs-placement="right" ' +
      'data-bs-content="' + esc(ayuda(k)) + '">' + esc(k.Sigla) + "</span>";
  }

  function celda(k, d, enCurso) {
    if (!d || d.valor === null) return '<td class="' + (enCurso ? "kpi-encurso" : "") + '">—</td>';
    var tip = d.den ? 'title="' + esc(formatoBase(k, d)) + '"' : "";
    return '<td class="' + (enCurso ? "kpi-encurso" : "") + '"><span class="kpi-val ' + (d.color ? "kpi-" + d.color : "") + '" ' + tip + ">" +
      formato(k, d.valor) + "</span>" + (d.extra ? '<div class="small text-muted">' + esc(d.extra) + "</div>" : "") + "</td>";
  }

  function formatoBase(k, d) {
    var n = function (x) { return Math.round(x).toLocaleString("es-AR"); };
    if (k.Unidad === "%") return n(d.num / 100) + " de " + n(d.den);
    if (k.Unidad === "$") return "$ " + n(d.num) + " / " + n(d.den);
    return n(d.num) + " / " + n(d.den);
  }

  function render(r) {
    ultimo = r;
    $("#kpi_calculado").text("· calculado " + r.calculado);
    $("#kpi_editar_ayuda").html(r.puedeEditar ? ". Tocá el objetivo de un indicador para cambiarlo" : "");
    var hoy = r.hoy;
    var cols = r.periodos.map(function (p) { return { p: p, enCurso: hoy >= p.desde && hoy <= p.hasta }; });

    // Empresa: activos del TMS, agrupados. Decisión del 7/12: el cumplimiento mensual de la empresa es OTIF (todavía
    // sin dato, Etapa 2); OTD se mira por ruta (abajo) y por cliente (su ficha), no como indicador de la empresa.
    var SOLO_DETALLE = ["OTD"], EN_TABLA = ["OTIF"];
    var activos = r.catalogo.filter(function (k) {
      return (k.Estado === "activo" && SOLO_DETALLE.indexOf(k.Sigla) < 0) || EN_TABLA.indexOf(k.Sigla) >= 0;
    });
    var html = '<table class="kpi-tabla"><thead><tr><th class="izq">Indicador</th><th class="izq">Objetivo</th>' +
      cols.map(function (c) { return '<th class="' + (c.enCurso ? "kpi-encurso" : "") + '">' + esc(c.p.etiqueta) + "</th>"; }).join("") + "</tr></thead><tbody>";
    var grupo = "";
    activos.forEach(function (k) {
      if (k.Grupo !== grupo) { grupo = k.Grupo; html += '<tr class="grupo"><td colspan="' + (cols.length + 2) + '">' + esc(grupo) + "</td></tr>"; }
      var vals = (r.empresa || {})[k.Sigla] || {};
      var valores = k.Estado === "pendiente"
        ? '<td colspan="' + cols.length + '" class="text-muted fst-italic" style="text-align:center">Se calcula desde la Etapa 2: ' + esc((k.Nota || "falta registrar el dato").replace(/^Etapa 2:\s*/i, "")) + "</td>"
        : cols.map(function (c) { return celda(k, vals[c.p.clave], c.enCurso); }).join("");
      html += '<tr><td class="izq">' + sigla(k) + '<span class="kpi-nombre">' + esc(k.Nombre) + "</span></td>" +
        '<td class="izq">' + (r.puedeEditar ? '<a href="#" class="kpi-editar" data-sigla="' + esc(k.Sigla) + '">' + esc(k.Objetivo || "definir") + "</a>" : esc(k.Objetivo || "—")) + "</td>" +
        valores + "</tr>";
    });
    $("#kpi_empresa").html(html + "</tbody></table>");

    // OTD por ruta (recorrido de la entrega), todos los períodos
    var otd = r.catalogo.find(function (k) { return k.Sigla === "OTD"; });
    var rutas = r.rutas || [];
    if (!otd || !rutas.length) {
      $("#kpi_rutas").html('<div class="text-muted">Sin entregas con fecha prometida en el rango.</div>');
    } else {
      var ho = '<table class="kpi-tabla"><thead><tr><th class="izq">Recorrido</th><th>Entregas</th>' +
        cols.map(function (c) { return '<th class="' + (c.enCurso ? "kpi-encurso" : "") + '">' + esc(c.p.etiqueta) + "</th>"; }).join("") + "</tr></thead><tbody>";
      rutas.forEach(function (x) {
        ho += '<tr><td class="izq">' + esc(x.nombre) + ' <small class="text-muted">' + x.numero + "</small></td><td>" + x.entregas.toLocaleString("es-AR") + "</td>" +
          cols.map(function (c) { return celda(otd, (x.valores.OTD || {})[c.p.clave], c.enCurso); }).join("") + "</tr>";
      });
      $("#kpi_rutas").html(ho + "</tbody></table>");
    }

    // FDR por repartidor, todos los períodos
    var fdr = r.catalogo.find(function (k) { return k.Sigla === "FDR"; });
    var reps = r.repartidores || [];
    if (!fdr || !reps.length) {
      $("#kpi_repartidores").html('<div class="text-muted">Sin visitas de repartidores en el rango.</div>');
    } else {
      var hr = '<table class="kpi-tabla"><thead><tr><th class="izq">Repartidor</th><th>Visitas</th>' +
        cols.map(function (c) { return '<th class="' + (c.enCurso ? "kpi-encurso" : "") + '">' + esc(c.p.etiqueta) + "</th>"; }).join("") + "</tr></thead><tbody>";
      reps.forEach(function (x) {
        hr += '<tr><td class="izq">' + esc(x.nombre) + "</td><td>" + x.visitas.toLocaleString("es-AR") + "</td>" +
          cols.map(function (c) { return celda(fdr, (x.valores.FDR || {})[c.p.clave], c.enCurso); }).join("") + "</tr>";
      });
      $("#kpi_repartidores").html(hr + "</tbody></table>");
    }

    // Externos: último período cerrado
    var cerrados = cols.filter(function (c) { return !c.enCurso; });
    var pc = cerrados.length ? cerrados[cerrados.length - 1].p : r.periodos[r.periodos.length - 1];
    $("#kpi_ext_periodo").text(pc.etiqueta);
    var ks = ["SC", "IR", "CPS", "CPO"].map(function (s) { return r.catalogo.find(function (k) { return k.Sigla === s; }); }).filter(Boolean);
    var ext = Object.values(r.externos || {}).filter(function (x) { return x.valores.CPS && x.valores.CPS[pc.clave]; });
    if (!ext.length) {
      $("#kpi_externos").html('<div class="text-muted">Sin servicios de transportistas externos en ese período.</div>');
    } else {
      var h = '<table class="kpi-tabla"><thead><tr><th class="izq">Transportista</th><th>Servicios</th>' +
        ks.map(function (k) { return "<th>" + sigla(k) + "</th>"; }).join("") + "</tr></thead><tbody>";
      ext.sort(function (a, b) { return (b.valores.CPS[pc.clave].den || 0) - (a.valores.CPS[pc.clave].den || 0); });
      ext.forEach(function (x) {
        h += '<tr><td class="izq">' + esc(x.nombre) + "</td><td>" + Math.round(x.valores.CPS[pc.clave].den).toLocaleString("es-AR") + "</td>" +
          ks.map(function (k) { return celda(k, (x.valores[k.Sigla] || {})[pc.clave], false); }).join("") + "</tr>";
      });
      $("#kpi_externos").html(h + "</tbody></table>");
    }

    // Próximamente
    $("#kpi_pendientes").html(r.catalogo.filter(function (k) { return k.Estado === "pendiente" && EN_TABLA.indexOf(k.Sigla) < 0; }).map(function (k) {
      return '<span class="kpi-pend">' + sigla(k) + "<span>" + esc(k.Nombre) + '</span><small class="text-muted">· ' + esc(k.Sistema) + "</small></span>";
    }).join(""));

    document.querySelectorAll('[data-bs-toggle="popover"]').forEach(function (el) { new bootstrap.Popover(el); });
  }

  function cargar(refrescar) {
    $("#kpi_empresa").html('<div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm"></span> Calculando…</div>');
    $.post("php/kpi_api.php", { accion: "datos", tipo: tipo, refrescar: refrescar ? 1 : 0 }, null, "json")
      .done(function (r) { if (r.ok) render(r); else $("#kpi_empresa").html('<div class="text-danger">' + esc(r.error) + "</div>"); })
      .fail(function (x) { $("#kpi_empresa").html('<div class="text-danger">' + esc((x.responseJSON && x.responseJSON.error) || "No se pudieron calcular los indicadores.") + "</div>"); });
  }

  $(document).on("click", ".kpi-modo [data-tipo]", function () {
    tipo = $(this).data("tipo");
    $(".kpi-modo .btn").removeClass("btn-primary").addClass("btn-light");
    $(this).removeClass("btn-light").addClass("btn-primary");
    cargar(false);
  });
  $("#kpi_refrescar").on("click", function () { cargar(true); });

  // Editar objetivo y semáforo (quien administra Datos → Variables)
  $(document).on("click", ".kpi-editar", function (e) {
    e.preventDefault();
    var k = ultimo.catalogo.find(function (x) { return x.Sigla === $(e.currentTarget).data("sigla"); });
    var f = $("#kpi_form")[0];
    f.sigla.value = k.Sigla; f.objetivo.value = k.Objetivo || ""; f.duenio.value = k.Duenio || "";
    f.verde.value = k.Verde !== null ? parseFloat(k.Verde) : ""; f.amarillo.value = k.Amarillo !== null ? parseFloat(k.Amarillo) : "";
    $("#kpi_modal_titulo").text(k.Sigla + " · " + k.Nombre);
    $("#kpi_modal_sentido").text(k.Sentido === "mayor"
      ? "Más es mejor: verde si el valor es igual o mayor que \"Verde desde\"; amarillo si es igual o mayor que \"Amarillo desde\"; si no, rojo. Vacíos = sin semáforo."
      : "Menos es mejor: verde si el valor es igual o menor que \"Verde desde\"; amarillo si es igual o menor que \"Amarillo desde\"; si no, rojo. Vacíos = sin semáforo.");
    new bootstrap.Modal(document.getElementById("kpi_modal")).show();
  });
  $("#kpi_form").on("submit", function (e) {
    e.preventDefault();
    var datos = $(this).serializeArray().reduce(function (o, c) { o[c.name] = c.value; return o; }, { accion: "guardar" });
    $.post("php/kpi_api.php", datos, null, "json").done(function (r) {
      if (!r.ok) return Swal.fire({ icon: "warning", title: "No se guardó", text: r.error });
      bootstrap.Modal.getInstance(document.getElementById("kpi_modal")).hide();
      cargar(false);
    }).fail(function (x) { Swal.fire({ icon: "error", title: "Error", text: (x.responseJSON && x.responseJSON.error) || "No se pudo guardar." }); });
  });

  cargar(false);
})();
