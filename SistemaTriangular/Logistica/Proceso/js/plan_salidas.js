// Logística → Plan de Salidas: calendario semanal por recorrido, localidades que pisa, reglas, excepciones
// y "Probar" la fecha prometida. Backend: Proceso/php/plan_salidas.php (regla en plan_salidas_lib.php).
(function () {
  var API = "Proceso/php/plan_salidas.php";
  var D = null; // última respuesta de "datos"
  var locActual = null; // recorrido abierto en el modal de localidades
  var esc = function (t) { return $("<div>").text(t == null ? "" : String(t)).html(); };

  function post(datos) {
    return $.post(API, datos, null, "json").then(function (r) {
      if (!r || !r.ok) {
        Swal.fire({ icon: "warning", text: (r && r.error) || "No se pudo guardar." });
        return $.Deferred().reject().promise();
      }
      return r;
    }, function (x) {
      Swal.fire({ icon: "error", text: (x.responseJSON && x.responseJSON.error) || "Error de conexión." });
      return $.Deferred().reject().promise();
    });
  }

  function cargar() {
    return post({ accion: "datos" }).then(function (r) {
      D = r;
      pintarPlan();
      pintarConfig();
      pintarExcepciones();
      var enPlan = {};
      r.plan.forEach(function (p) { enPlan[p.numero] = true; });
      $("#ps_agregar").html('<option value="">+ Agregar recorrido…</option>' + r.recorridos.filter(function (x) { return !enPlan[x.Numero]; })
        .map(function (x) { return '<option value="' + x.Numero + '">' + x.Numero + " · " + esc(x.Nombre) + "</option>"; }).join(""));
      $("#ps_exc [name=recorrido]").html(r.recorridos.map(function (x) { return '<option value="' + x.Numero + '">' + x.Numero + " · " + esc(x.Nombre) + "</option>"; }).join(""));
      $("#ps_localidades_dl").html(r.localidades.map(function (l) { return '<option value="' + esc(l.Localidad) + '">'; }).join(""));
      $("#ps_loc_nueva").html(r.localidades.map(function (l) { return '<option value="' + l.id + '">' + esc(l.Localidad) + "</option>"; }).join(""));
    });
  }

  function pintarPlan() {
    var filtro = ($("#ps_filtro").val() || "").toLowerCase();
    var dias = [1, 2, 3, 4, 5, 6, 7];
    var filas = D.plan.filter(function (p) {
      if (!filtro) return true;
      var txt = (p.numero + " " + p.nombre + " " + p.localidades.map(function (l) { return l.nombre; }).join(" ")).toLowerCase();
      return txt.indexOf(filtro) >= 0;
    });
    if (!D.plan.length) {
      $("#ps_plan").html('<div class="text-center text-muted py-4">El plan está vacío. Usá <b>Precargar desde lo real</b> para arrancar con las salidas de las últimas 8 semanas, o agregá un recorrido.</div>');
      return;
    }
    var html = '<table class="ps-tabla"><thead><tr><th class="izq">Recorrido</th>' +
      dias.map(function (d) { return '<th class="' + (d === 6 ? "ps-sabado" : "") + '">' + D.dias[d].substr(0, 3) + "</th>"; }).join("") +
      '<th class="izq">Localidades del interior</th><th></th></tr></thead><tbody>';
    filas.forEach(function (p) {
      html += '<tr><td class="izq"><b>' + p.numero + "</b> " + esc(p.nombre) + (p.activoRecorrido ? "" : ' <span class="badge bg-secondary">inactivo</span>') + "</td>";
      dias.forEach(function (d) {
        var x = p.dias[d];
        var on = x && x.activo;
        html += '<td class="' + (d === 6 ? "ps-sabado" : "") + '"><span class="ps-dia ' + (on ? "on" : "off") + '" data-rec="' + p.numero + '" data-dia="' + d + '">' +
          '<span class="ps-h">' + (on ? (x.hora || "sin hora") : (x && x.hora ? x.hora : "—")) + "</span>" +
          (x && x.semanas != null ? '<span class="ps-sem" title="Salió ese día en ' + x.semanas + ' de las últimas 8 semanas">' + x.semanas + "/8</span>" : "") +
          "</span></td>";
      });
      var locs = p.localidades.slice(0, 8).map(function (l) { return '<span class="ps-loc">' + esc(l.nombre) + "</span>"; }).join("") +
        (p.localidades.length > 8 ? ' <span class="text-muted">+' + (p.localidades.length - 8) + "</span>" : "");
      html += '<td class="izq ps-locs"><a href="#" class="ps-editar-loc me-1" data-rec="' + p.numero + '" title="Editar localidades"><i class="mdi mdi-pencil"></i></a>' + (locs || '<span class="text-muted">Solo Capital / sin localidades</span>') + "</td>" +
        '<td><a href="#" class="text-danger ps-quitar" data-rec="' + p.numero + '" title="Sacar del plan"><i class="mdi mdi-close"></i></a></td></tr>';
    });
    $("#ps_plan").html(html + "</tbody></table>");
  }

  function pintarConfig() {
    var c = D.config;
    $("#cfg_sabado_habil").prop("checked", c.sabado_habil === "1");
    $("#cfg_interior_mismo_dia").prop("checked", c.interior_mismo_dia === "1");
    $("#cfg_corte_flex").val((c.corte_flex || "").substr(0, 5));
    $("#cfg_tope_horas").val(c.tope_horas);
  }

  function pintarExcepciones() {
    var tipos = { feriado: "Feriado", no_sale: "No sale", sale: "Salida extra" };
    if (!D.excepciones.length) { $("#ps_exc_lista").html('<div class="text-muted small">Sin feriados ni excepciones cargadas.</div>'); return; }
    $("#ps_exc_lista").html('<table class="table table-sm mb-0 small"><tbody>' + D.excepciones.map(function (e) {
      var f = e.Fecha.split("-").reverse().join("/");
      return "<tr><td>" + f + "</td><td><b>" + tipos[e.Tipo] + "</b>" + (e.Recorrido ? " · " + e.Recorrido + " " + esc(e.Nombre || "") : "") + (e.Hora ? " · " + e.Hora : "") +
        (e.Nota ? '<div class="text-muted">' + esc(e.Nota) + "</div>" : "") + '</td><td class="text-end"><a href="#" class="text-danger ps-exc-borrar" data-id="' + e.id + '"><i class="mdi mdi-delete-outline"></i></a></td></tr>';
    }).join("") + "</tbody></table>");
  }

  function cargarCobertura() {
    post({ accion: "cobertura" }).then(function (r) {
      if (!r.sinSalida.length) { $("#ps_cobertura").html('<span class="text-success"><i class="mdi mdi-check-circle"></i> Todas las localidades del interior con envíos tienen al menos una salida planificada.</span>'); return; }
      $("#ps_cobertura").html(r.sinSalida.map(function (x) {
        return '<span class="ps-loc" style="margin:2px">' + esc(x.nombre) + ' <b>' + x.envios + "</b>" + (x.enLocalidades ? "" : ' <span class="text-danger">· no está en Localidades</span>') + "</span>";
      }).join(" ") + '<div class="mt-1">Envíos entre el ' + r.desde.split("-").reverse().join("/") + " y el " + r.hasta.split("-").reverse().join("/") + ".</div>");
    });
  }

  function recarga() { return cargar().then(cargarCobertura); }

  // ---- eventos ----
  $(document).on("input", "#ps_filtro", function () { if (D) pintarPlan(); });

  $(document).on("click", ".ps-dia", function () {
    var rec = $(this).data("rec"), dia = $(this).data("dia");
    var p = D.plan.filter(function (x) { return x.numero == rec; })[0] || { dias: {} };
    var x = p.dias[dia] || {};
    var $f = $("#ps_form_dia");
    $f.find("[name=recorrido]").val(rec);
    $f.find("[name=dia]").val(dia);
    $f.find("[name=activo]").prop("checked", true); // tocar un día es para que salga; para apagarlo, se destilda
    $f.find("[name=hora]").val(x.hora || "");
    $("#ps_dia_titulo").text(rec + " · " + (p.nombre || "") + " · " + D.dias[dia]);
    bootstrap.Modal.getOrCreateInstance(document.getElementById("ps_modal_dia")).show();
  });

  $("#ps_form_dia").on("submit", function (ev) {
    ev.preventDefault();
    var $f = $(this);
    post({ accion: "dia", recorrido: $f.find("[name=recorrido]").val(), dia: $f.find("[name=dia]").val(),
      activo: $f.find("[name=activo]").is(":checked") ? 1 : 0, hora: $f.find("[name=hora]").val() }).then(function () {
      bootstrap.Modal.getInstance(document.getElementById("ps_modal_dia")).hide();
      recarga();
    });
  });

  $("#ps_agregar").on("change", function () {
    var n = $(this).val();
    if (!n) return;
    var r = D.recorridos.filter(function (x) { return x.Numero == n; })[0];
    D.plan.unshift({ numero: parseInt(n, 10), nombre: r ? r.Nombre : "", activoRecorrido: 1, dias: {}, localidades: [] });
    $("#ps_filtro").val("");
    pintarPlan();
    $(this).val("");
    Swal.fire({ icon: "info", text: "Tocá los días en que sale para guardarlo en el plan." });
  });

  $(document).on("click", ".ps-quitar", function (ev) {
    ev.preventDefault();
    var rec = $(this).data("rec");
    Swal.fire({ icon: "question", text: "¿Sacar el recorrido " + rec + " del plan (días y localidades)?", showCancelButton: true, confirmButtonText: "Sacar", cancelButtonText: "Cancelar" })
      .then(function (s) { if (s.isConfirmed) post({ accion: "quitar_recorrido", recorrido: rec }).then(recarga); });
  });

  function pintarLocModal() {
    var p = D.plan.filter(function (x) { return x.numero == locActual; })[0] || { localidades: [] };
    $("#ps_loc_lista").html(p.localidades.length ? p.localidades.map(function (l) {
      return '<span class="ps-loc" style="margin:2px">' + esc(l.nombre) + (l.envios ? ' <small class="text-muted">' + l.envios + "</small>" : "") +
        ' <a href="#" class="text-danger ps-loc-quitar" data-id="' + l.id + '"><i class="mdi mdi-close"></i></a></span>';
    }).join(" ") : '<div class="text-muted small">Sin localidades del interior.</div>');
  }

  $(document).on("click", ".ps-editar-loc", function (ev) {
    ev.preventDefault();
    locActual = $(this).data("rec");
    var p = D.plan.filter(function (x) { return x.numero == locActual; })[0];
    $("#ps_loc_titulo").text("Localidades · " + locActual + " " + (p ? p.nombre : ""));
    pintarLocModal();
    bootstrap.Modal.getOrCreateInstance(document.getElementById("ps_modal_loc")).show();
  });

  $("#ps_loc_agregar").on("click", function () {
    post({ accion: "localidad", recorrido: locActual, idLocalidad: $("#ps_loc_nueva").val() }).then(function () { cargar().then(pintarLocModal); cargarCobertura(); });
  });

  $(document).on("click", ".ps-loc-quitar", function (ev) {
    ev.preventDefault();
    post({ accion: "localidad", recorrido: locActual, idLocalidad: $(this).data("id"), quitar: 1 }).then(function () { cargar().then(pintarLocModal); cargarCobertura(); });
  });

  $(document).on("change", ".ps-cfg", function () {
    var v = this.type === "checkbox" ? (this.checked ? "1" : "0") : $(this).val();
    post({ accion: "config", clave: $(this).data("clave"), valor: v }).then(function () { D.config[$(this).data("clave")] = v; }.bind(this), function () { pintarConfig(); });
  });

  $("#ps_exc [name=tipo]").on("change", function () {
    $(".ps-exc-rec").toggleClass("d-none", this.value === "feriado");
    $(".ps-exc-hora").toggleClass("d-none", this.value !== "sale");
  });

  $("#ps_exc").on("submit", function (ev) {
    ev.preventDefault();
    var datos = $(this).serializeArray().reduce(function (o, x) { o[x.name] = x.value; return o; }, { accion: "excepcion" });
    post(datos).then(function () { $("#ps_exc")[0].reset(); $("#ps_exc [name=tipo]").trigger("change"); cargar(); });
  });

  $(document).on("click", ".ps-exc-borrar", function (ev) {
    ev.preventDefault();
    post({ accion: "excepcion_borrar", id: $(this).data("id") }).then(cargar);
  });

  $("#ps_probar").on("submit", function (ev) {
    ev.preventDefault();
    var $f = $(this);
    post({ accion: "probar", alta: $f.find("[name=alta]").val(), flex: $f.find("[name=flex]").val() === "1" ? 1 : 0, localidad: $f.find("[name=localidad]").val() }).then(function (r) {
      var colores = { flex_mismo_dia: "success", flex_dia_siguiente: "info", capital: "primary", interior: "primary", tope: "warning" };
      $("#ps_probar_res").html('<div class="alert alert-' + (colores[r.regla] || "secondary") + ' mb-0 py-2"><div class="ps-regla"><b>' + r.dia + " " + r.fecha.split("-").reverse().join("/") + "</b></div>" +
        '<div class="small">' + esc(r.texto) + "</div></div>");
    });
  });

  $("#ps_precargar").on("click", function () {
    Swal.fire({
      icon: "question", title: "Precargar desde lo real",
      html: "Arma el plan con las salidas y las entregas de las últimas 8 semanas:<br>• un recorrido sale un día si salió ese día en al menos 3 de las 8 semanas;<br>• pisa una localidad del interior si entregó ahí al menos 3 envíos.<br><br>Reemplaza lo que vino de una precarga anterior. <b>Lo que cargaste o cambiaste a mano no se toca.</b>",
      showCancelButton: true, confirmButtonText: "Precargar", cancelButtonText: "Cancelar"
    }).then(function (s) {
      if (!s.isConfirmed) return;
      Swal.fire({ title: "Precargando…", didOpen: function () { Swal.showLoading(); }, allowOutsideClick: false });
      post({ accion: "precargar" }).then(function (r) {
        var sin = Object.keys(r.sinLocalidad || {});
        Swal.fire({ icon: "success", title: "Plan precargado",
          html: "Del " + r.desde.split("-").reverse().join("/") + " al " + r.hasta.split("-").reverse().join("/") + ": " + r.dias + " salidas semanales y " + r.localidades + " localidades." +
            (sin.length ? '<div class="text-start small mt-2">Estas localidades llegan con un nombre que no está en Logística → Localidades y no se pudieron asignar: ' + sin.map(esc).join(", ") + "</div>" : "") });
        recarga();
      });
    });
  });

  // Probar: arranca con ahora
  var ahora = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().substr(0, 16);
  $("#ps_probar [name=alta]").val(ahora);
  recarga();
})();
