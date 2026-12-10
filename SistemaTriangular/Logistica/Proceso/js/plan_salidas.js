// Logística → Plan de Salidas: calendario semanal por recorrido (Interior / Córdoba Capital), localidades que pisa,
// feriados y excepciones vistos en la semana con fecha, nombres de localidad sin reconocer (vincular / crear),
// mapa del interior y "Probar" la fecha prometida. Backend: Proceso/php/plan_salidas.php (+ plan_salidas_lib.php).
(function () {
  var API = "Proceso/php/plan_salidas.php";
  var CBA = { lat: -31.4201, lng: -64.1888 }; // salida desde Córdoba
  var D = null; // última respuesta de "datos"
  var COB = null; // última respuesta de "cobertura"
  var zona = "interior";
  var interiorManual = {}; // recorridos agregados desde la pestaña Interior que todavía no tienen localidades
  var locActual = null;
  var lunes = lunesDe(new Date());
  var esc = function (t) { return $("<div>").text(t == null ? "" : String(t)).html(); };
  var ddmm = function (iso) { var p = iso.split("-"); return p[2] + "/" + p[1]; };

  function lunesDe(d) { var x = new Date(d.getFullYear(), d.getMonth(), d.getDate()); x.setDate(x.getDate() - ((x.getDay() + 6) % 7)); return x; }
  function iso(d) { return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0"); }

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

  function idLocalidad(nombre) {
    var n = (nombre || "").trim().toLowerCase();
    var l = D.localidades.filter(function (x) { return x.Localidad.trim().toLowerCase() === n; })[0];
    return l ? parseInt(l.id, 10) : 0;
  }
  function esInterior(p) { return p.localidades.length > 0 || interiorManual[p.numero]; }
  function opcionesRecorridos(soloInterior) {
    var lista = soloInterior ? D.plan.filter(esInterior).map(function (p) { return { Numero: p.numero, Nombre: p.nombre }; }) : D.recorridos;
    return lista.map(function (x) { return '<option value="' + x.Numero + '">' + x.Numero + " · " + esc(x.Nombre) + "</option>"; }).join("");
  }

  function cargar() {
    return post({ accion: "datos" }).then(function (r) {
      D = r;
      pintarPlan();
      pintarConfig();
      pintarExcepciones();
      $("#ps_exc [name=recorrido]").html(opcionesRecorridos(false));
      $("#ps_localidades_dl").html(r.localidades.map(function (l) { return '<option value="' + esc(l.Localidad) + '">'; }).join(""));
    });
  }

  // ---- calendario ----
  function excDe(fecha) { return D.excepciones.filter(function (e) { return e.Fecha === fecha; }); }

  function pintarPlan() {
    var filtro = ($("#ps_filtro").val() || "").toLowerCase();
    var hoy = iso(new Date());
    var fechas = [1, 2, 3, 4, 5, 6, 7].map(function (d) { var x = new Date(lunes); x.setDate(x.getDate() + d - 1); return iso(x); });
    $("#ps_semana").text("Semana del " + ddmm(fechas[0]));
    var deZona = D.plan.filter(function (p) { return (zona === "interior") === !!esInterior(p); });
    $("#ps_n_interior").text(D.plan.filter(esInterior).length);
    $("#ps_n_capital").text(D.plan.length - D.plan.filter(esInterior).length);
    var enPlan = {};
    D.plan.forEach(function (p) { enPlan[p.numero] = true; });
    $("#ps_agregar").html('<option value="">+ Recorrido…</option>' + D.recorridos.filter(function (x) { return !enPlan[x.Numero]; })
      .map(function (x) { return '<option value="' + x.Numero + '">' + x.Numero + " · " + esc(x.Nombre) + "</option>"; }).join(""));
    $("#ps_ver_mapa").toggle(zona === "interior");

    var filas = deZona.filter(function (p) {
      if (!filtro) return true;
      return (p.numero + " " + p.nombre + " " + p.localidades.map(function (l) { return l.nombre; }).join(" ")).toLowerCase().indexOf(filtro) >= 0;
    });
    if (!D.plan.length) {
      $("#ps_plan").html('<div class="text-center text-muted py-4">El plan está vacío. Usá <b>Precargar desde lo real</b> para arrancar con las salidas de las últimas 8 semanas, o agregá un recorrido.</div>');
      return;
    }
    var feriado = {};
    fechas.forEach(function (f) { excDe(f).forEach(function (e) { if (e.Tipo === "feriado") feriado[f] = e.Nota || "Feriado"; }); });
    var html = '<table class="ps-tabla"><thead><tr><th class="izq">Recorrido</th>' + fechas.map(function (f, i) {
      var cls = (feriado[f] ? "ps-feriado " : "") + (f === hoy ? "ps-hoy" : "");
      return '<th class="' + cls + '"' + (feriado[f] ? ' title="' + esc(feriado[f]) + '"' : "") + ">" + D.dias[i + 1].substr(0, 3) + "<small>" + (feriado[f] ? "Feriado" : ddmm(f)) + "</small></th>";
    }).join("") + (zona === "interior" ? '<th class="izq">Localidades</th>' : "") + "<th></th></tr></thead><tbody>";
    filas.forEach(function (p) {
      html += '<tr><td class="izq"><div class="ps-rec" title="' + esc(p.numero + " · " + p.nombre) + '"><b>' + p.numero + "</b> " + esc(p.nombre) + (p.activoRecorrido ? "" : ' <span class="badge bg-secondary">inactivo</span>') + "</div></td>";
      fechas.forEach(function (f, i) {
        var d = i + 1, x = p.dias[d];
        var on = x && x.activo;
        var cls = on ? "on" : "off", txt = on ? (x.hora || "sale") : "—", tip = "";
        excDe(f).forEach(function (e) {
          if (parseInt(e.Recorrido, 10) !== p.numero) return;
          if (e.Tipo === "no_sale") { cls = "nosale"; tip = "No sale el " + ddmm(f) + (e.Nota ? ": " + e.Nota : ""); }
          if (e.Tipo === "sale") { cls = "extra"; txt = "extra " + (e.Hora || ""); tip = "Salida extra el " + ddmm(f) + (e.Nota ? ": " + e.Nota : ""); }
        });
        if (feriado[f] && on) { cls = "nosale"; tip = "Feriado: no sale"; }
        html += '<td class="' + (feriado[f] ? "ps-feriado" : "") + '"><span class="ps-dia ' + cls + '" data-rec="' + p.numero + '" data-dia="' + d + '"' + (tip ? ' title="' + esc(tip) + '"' : "") + ">" + txt +
          (x && x.semanas != null && cls !== "nosale" ? '<span class="ps-sem" title="Salió ese día en ' + x.semanas + ' de las últimas 8 semanas">' + x.semanas + "/8</span>" : "") + "</span></td>";
      });
      if (zona === "interior") {
        var locs = p.localidades.slice(0, 3).map(function (l) { return '<span class="ps-loc">' + esc(l.nombre) + "</span>"; }).join("") +
          (p.localidades.length > 3 ? ' <span class="text-muted">+' + (p.localidades.length - 3) + "</span>" : "");
        html += '<td class="izq ps-locs"><a href="#" class="ps-editar-loc me-1" data-rec="' + p.numero + '" title="Ver y editar localidades"><i class="mdi mdi-pencil"></i></a>' + (locs || '<span class="text-muted">Agregá las localidades que pisa</span>') + "</td>";
      }
      html += '<td><a href="#" class="text-danger ps-quitar" data-rec="' + p.numero + '" title="Sacar del plan"><i class="mdi mdi-close"></i></a></td></tr>';
    });
    if (!filas.length) html += '<tr><td colspan="10" class="text-muted py-3">' + (zona === "interior" ? "Ningún recorrido pisa localidades del interior." : "No hay recorridos de Capital en el plan.") + "</td></tr>";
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
      var dia = D.dias[((new Date(e.Fecha + "T12:00:00").getDay() + 6) % 7) + 1].substr(0, 3);
      return '<tr><td><a href="#" class="ps-ir-fecha" data-fecha="' + e.Fecha + '" title="Ver esa semana">' + dia + " " + e.Fecha.split("-").reverse().join("/") + "</a></td><td><b>" + tipos[e.Tipo] + "</b>" + (e.Recorrido ? " · " + e.Recorrido + " " + esc(e.Nombre || "") : "") + (e.Hora ? " · " + e.Hora : "") +
        (e.Nota ? '<div class="text-muted">' + esc(e.Nota) + "</div>" : "") + '</td><td class="text-end"><a href="#" class="text-danger ps-exc-borrar" data-id="' + e.id + '"><i class="mdi mdi-delete-outline"></i></a></td></tr>';
    }).join("") + "</tbody></table>");
  }

  // ---- cobertura: nombres sin reconocer y localidades sin salida ----
  function cargarCobertura() {
    return post({ accion: "cobertura" }).then(function (r) {
      COB = r;
      if (!r.sinLocalidad.length) $("#ps_sin_localidad").html('<span class="text-success"><i class="mdi mdi-check-circle"></i> Todos los nombres de localidad del interior se reconocen.</span>');
      else $("#ps_sin_localidad").html('<div class="table-responsive"><table class="table table-sm table-hover mb-2 small"><thead><tr class="text-muted"><th style="width:28px"></th><th>Cómo llega escrita</th><th class="text-end">Envíos</th><th>Domicilio de ejemplo</th><th></th></tr></thead><tbody>' +
        r.sinLocalidad.map(function (x, i) {
          var q = encodeURIComponent((x.ejemplo ? x.ejemplo + ", " : "") + x.nombre + ", Córdoba, Argentina");
          return '<tr><td><input type="checkbox" class="form-check-input ps-sl" data-i="' + i + '"></td><td><b>' + esc(x.nombre) + "</b>" +
            (x.textos.length > 1 ? ' <span class="text-muted">(' + x.textos.map(esc).join(" · ") + ")</span>" : "") + '</td><td class="text-end">' + x.envios + "</td><td>" + esc(x.ejemplo) + "</td>" +
            '<td class="text-nowrap"><a href="#" class="ps-ver-envios me-2" data-i="' + i + '"><i class="mdi mdi-format-list-bulleted"></i> Ver envíos</a>' +
            '<a href="https://www.google.com/maps/search/' + q + '" target="_blank" rel="noopener" title="Buscar en Google Maps"><i class="mdi mdi-google-maps"></i> Buscar</a></td></tr>';
        }).join("") + '</tbody></table></div><button type="button" class="btn btn-sm btn-primary" id="ps_vincular" disabled><i class="mdi mdi-link-variant"></i> Vincular seleccionadas…</button>' +
        ' <button type="button" class="btn btn-sm btn-light ps-ver-envios" id="ps_ver_envios_sel" disabled><i class="mdi mdi-format-list-bulleted"></i> Ver envíos de las seleccionadas</button>');

      if (!r.sinSalida.length) $("#ps_cobertura").html('<span class="text-success"><i class="mdi mdi-check-circle"></i> Todas las localidades del interior con envíos tienen al menos una salida planificada.</span>');
      else $("#ps_cobertura").html(r.sinSalida.map(function (x) {
        return '<a href="#" class="ps-loc ps-asignar" style="margin:2px" data-id="' + x.id + '" data-nombre="' + esc(x.nombre) + '">' + esc(x.nombre) + " <b>" + x.envios + "</b></a>";
      }).join(" ") + '<div class="mt-1">Envíos entre el ' + r.desde.split("-").reverse().join("/") + " y el " + r.hasta.split("-").reverse().join("/") + ".</div>");
    });
  }

  function recarga() { return cargar().then(cargarCobertura); }

  // ---- eventos: calendario ----
  $("#ps_tabs").on("click", "a", function (ev) { ev.preventDefault(); $("#ps_tabs a").removeClass("active"); $(this).addClass("active"); zona = $(this).data("zona"); pintarPlan(); });
  $("#ps_sem_ant").on("click", function () { lunes.setDate(lunes.getDate() - 7); pintarPlan(); });
  $("#ps_sem_sig").on("click", function () { lunes.setDate(lunes.getDate() + 7); pintarPlan(); });
  $("#ps_sem_hoy").on("click", function () { lunes = lunesDe(new Date()); pintarPlan(); });
  $(document).on("click", ".ps-ir-fecha", function (ev) { ev.preventDefault(); lunes = lunesDe(new Date($(this).data("fecha") + "T12:00:00")); pintarPlan(); });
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
    $("#ps_dia_titulo").text(rec + " · " + D.dias[dia]);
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
    var n = parseInt($(this).val(), 10);
    if (!n) return;
    var r = D.recorridos.filter(function (x) { return x.Numero == n; })[0];
    if (zona === "interior") interiorManual[n] = true;
    D.plan.unshift({ numero: n, nombre: r ? r.Nombre : "", activoRecorrido: 1, dias: {}, localidades: [] });
    $("#ps_filtro").val("");
    pintarPlan();
    Swal.fire({ icon: "info", text: "Tocá los días en que sale para guardarlo en el plan" + (zona === "interior" ? " y agregale las localidades que pisa (lápiz)." : ".") });
  });

  $(document).on("click", ".ps-quitar", function (ev) {
    ev.preventDefault();
    var rec = $(this).data("rec");
    Swal.fire({ icon: "question", text: "¿Sacar el recorrido " + rec + " del plan (días y localidades)?", showCancelButton: true, confirmButtonText: "Sacar", cancelButtonText: "Cancelar" })
      .then(function (s) { if (s.isConfirmed) post({ accion: "quitar_recorrido", recorrido: rec }).then(recarga); });
  });

  // ---- localidades de un recorrido ----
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
    $("#ps_loc_nueva").val("");
    pintarLocModal();
    bootstrap.Modal.getOrCreateInstance(document.getElementById("ps_modal_loc")).show();
  });

  $("#ps_loc_agregar").on("click", function () {
    var id = idLocalidad($("#ps_loc_nueva").val());
    if (!id) { Swal.fire({ icon: "warning", text: "Elegí una localidad de la lista. Si no está, vinculala o creala desde \"Nombres de localidad que no reconocemos\"." }); return; }
    post({ accion: "localidad", recorrido: locActual, idLocalidad: id }).then(function () { $("#ps_loc_nueva").val(""); cargar().then(pintarLocModal); cargarCobertura(); });
  });

  $(document).on("click", ".ps-loc-quitar", function (ev) {
    ev.preventDefault();
    post({ accion: "localidad", recorrido: locActual, idLocalidad: $(this).data("id"), quitar: 1 }).then(function () { cargar().then(pintarLocModal); cargarCobertura(); });
  });

  // ---- asignar una localidad sin salida ----
  $(document).on("click", ".ps-asignar", function (ev) {
    ev.preventDefault();
    var $f = $("#ps_form_asignar");
    $f.find("[name=idLocalidad]").val($(this).data("id"));
    $f.find("[name=recorrido]").html(opcionesRecorridos(true));
    $("#ps_asignar_titulo").text($(this).data("nombre"));
    bootstrap.Modal.getOrCreateInstance(document.getElementById("ps_modal_asignar")).show();
  });
  $("#ps_form_asignar").on("submit", function (ev) {
    ev.preventDefault();
    post({ accion: "localidad", recorrido: $(this).find("[name=recorrido]").val(), idLocalidad: $(this).find("[name=idLocalidad]").val() }).then(function () {
      bootstrap.Modal.getInstance(document.getElementById("ps_modal_asignar")).hide();
      recarga();
    });
  });

  // ---- vincular nombres sin reconocer ----
  $(document).on("change", ".ps-sl", function () { $("#ps_vincular, #ps_ver_envios_sel").prop("disabled", !$(".ps-sl:checked").length); });
  function elegidos() { return $(".ps-sl:checked").map(function () { return COB.sinLocalidad[$(this).data("i")]; }).get(); }
  $(document).on("click", "#ps_vincular", function () {
    var sel = elegidos();
    var envios = sel.reduce(function (a, x) { return a + x.envios; }, 0);
    $("#ps_vinc_nombres").html(sel.map(function (x) { return '<span class="ps-loc">' + esc(x.nombre) + " <b>" + x.envios + "</b></span>"; }).join(" ") + ' <span class="text-muted">· ' + envios + " envíos en 8 semanas</span>");
    var $f = $("#ps_form_vincular");
    $f[0].reset();
    $f.find("[name=nueva]").val(sel.length === 1 ? sel[0].nombre : "");
    $(".ps-vinc-nueva").addClass("d-none");
    $(".ps-vinc-existente").removeClass("d-none");
    bootstrap.Modal.getOrCreateInstance(document.getElementById("ps_modal_vincular")).show();
  });
  $("#ps_form_vincular [name=modo]").on("change", function () {
    $(".ps-vinc-nueva").toggleClass("d-none", this.value !== "nueva");
    $(".ps-vinc-existente").toggleClass("d-none", this.value !== "existente");
  });
  $("#ps_form_vincular").on("submit", function (ev) {
    ev.preventDefault();
    var $f = $(this), modo = $f.find("[name=modo]:checked").val();
    var textos = [];
    elegidos().forEach(function (x) { textos = textos.concat(x.textos); });
    var datos = { accion: "vincular", textos: textos, corregir: $f.find("[name=corregir]").is(":checked") ? 1 : 0 };
    if (modo === "existente") {
      datos.idLocalidad = idLocalidad($f.find("[name=existente]").val());
      if (!datos.idLocalidad) { Swal.fire({ icon: "warning", text: "Elegí una localidad de la lista, o marcá que es nueva." }); return; }
    } else {
      datos.nueva = $f.find("[name=nueva]").val();
      datos.cp = $f.find("[name=cp]").val();
    }
    post(datos).then(function (r) {
      bootstrap.Modal.getInstance(document.getElementById("ps_modal_vincular")).hide();
      Swal.fire({ icon: "success", text: "Vinculadas a " + r.localidad + "." + (r.corregidos ? " Se corrigió el nombre en " + r.corregidos + " envíos." : "") + " Si ningún recorrido pisa " + r.localidad + ", va a aparecer abajo para asignarla." });
      recarga();
    });
  });

  // ---- abrir un nombre en sus envíos y asignar la localidad de cada uno ----
  $(document).on("click", ".ps-ver-envios", function (ev) {
    ev.preventDefault();
    var sel = $(this).is("[data-i]") ? [COB.sinLocalidad[$(this).data("i")]] : elegidos();
    var textos = [];
    sel.forEach(function (x) { textos = textos.concat(x.textos); });
    $("#ps_envios_titulo").text("Envíos con localidad " + sel.map(function (x) { return "\"" + x.nombre + "\""; }).join(", "));
    $("#ps_env_lista").html('<tr><td colspan="7" class="text-center text-muted py-3"><span class="spinner-border spinner-border-sm"></span></td></tr>');
    $("#ps_env_todos").val("");
    $("#ps_env_tildar").prop("checked", false);
    bootstrap.Modal.getOrCreateInstance(document.getElementById("ps_modal_envios")).show();
    post({ accion: "envios_nombre", textos: textos }).then(function (r) {
      var sug = r.envios.filter(function (e) { return e.sugerida; }).length;
      $("#ps_env_resumen").text(r.envios.length + " envíos en 8 semanas · " + sug + " con localidad sugerida por el domicilio");
      $("#ps_env_lista").html(r.envios.map(function (e) {
        var q = encodeURIComponent(e.domicilio + ", Argentina");
        return '<tr><td><input type="checkbox" class="form-check-input ps-env-tilde"></td><td class="text-nowrap">' + e.fecha.split("-").reverse().join("/") + '</td><td class="text-nowrap">' + esc(e.codigo) + "</td><td>" + esc(e.remitente) + "</td><td>" + esc(e.destinatario) + "</td>" +
          '<td>' + esc(e.domicilio) + ' <a href="https://www.google.com/maps/search/' + q + '" target="_blank" rel="noopener" title="Ver en Google Maps"><i class="mdi mdi-google-maps"></i></a></td>' +
          '<td><input class="form-control form-control-sm ps-env-loc" list="ps_localidades_dl" data-id="' + e.id + '" value="' + esc(e.sugerida || "") + '" placeholder="Localidad"' + (e.sugerida ? ' title="Sugerida por el domicilio"' : "") + "></td></tr>";
      }).join("") || '<tr><td colspan="7" class="text-muted">Sin envíos en las últimas 8 semanas.</td></tr>');
    });
  });
  $("#ps_env_tildar").on("change", function () { $(".ps-env-tilde").prop("checked", this.checked); });
  $("#ps_env_aplicar").on("click", function () {
    var v = $("#ps_env_todos").val();
    if (!idLocalidad(v)) { Swal.fire({ icon: "warning", text: "Elegí una localidad de la lista." }); return; }
    $(".ps-env-tilde:checked").closest("tr").find(".ps-env-loc").val(v);
  });
  $("#ps_form_envios").on("submit", function (ev) {
    ev.preventDefault();
    var datos = { accion: "asignar_envios" }, malas = 0, n = 0;
    $(".ps-env-loc").each(function () {
      var v = $(this).val().trim();
      if (!v) return;
      var id = idLocalidad(v);
      if (!id) { malas++; $(this).addClass("is-invalid"); return; }
      $(this).removeClass("is-invalid");
      datos["asignar[" + $(this).data("id") + "]"] = id;
      n++;
    });
    if (malas) { Swal.fire({ icon: "warning", text: malas + " localidades no están en la lista (marcadas en rojo). Elegilas de la lista o creá la localidad con \"Vincular\" → nueva." }); return; }
    if (!n) { Swal.fire({ icon: "info", text: "No elegiste localidad para ningún envío." }); return; }
    post(datos).then(function (r) {
      bootstrap.Modal.getInstance(document.getElementById("ps_modal_envios")).hide();
      Swal.fire({ icon: "success", text: "Se corrigió la localidad de " + r.corregidos + " envíos." });
      recarga();
    });
  });

  // ---- reglas y excepciones ----
  $(document).on("change", ".ps-cfg", function () {
    var el = this, v = el.type === "checkbox" ? (el.checked ? "1" : "0") : $(el).val();
    post({ accion: "config", clave: $(el).data("clave"), valor: v }).then(function () { D.config[$(el).data("clave")] = v; }, pintarConfig);
  });

  $("#ps_exc [name=tipo]").on("change", function () {
    $(".ps-exc-rec").toggleClass("d-none", this.value === "feriado");
    $(".ps-exc-hora").toggleClass("d-none", this.value !== "sale");
  });

  $("#ps_exc").on("submit", function (ev) {
    ev.preventDefault();
    var datos = $(this).serializeArray().reduce(function (o, x) { o[x.name] = x.value; return o; }, { accion: "excepcion" });
    post(datos).then(function () {
      lunes = lunesDe(new Date(datos.fecha + "T12:00:00")); // mostrar la semana de la excepción
      $("#ps_exc")[0].reset();
      $("#ps_exc [name=tipo]").trigger("change");
      cargar();
    });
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
      $("#ps_probar_res").html('<div class="alert alert-' + (colores[r.regla] || "secondary") + ' mb-0 py-2"><div style="font-size:.95rem"><b>' + r.dia + " " + r.fecha.split("-").reverse().join("/") + "</b></div>" +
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
        Swal.fire({ icon: "success", title: "Plan precargado",
          html: "Del " + r.desde.split("-").reverse().join("/") + " al " + r.hasta.split("-").reverse().join("/") + ": " + r.dias + " salidas semanales y " + r.localidades + " localidades." +
            (Object.keys(r.sinLocalidad || {}).length ? '<div class="small mt-2">Algunos nombres de localidad no se reconocieron: vinculalos desde "Nombres de localidad que no reconocemos".</div>' : "") });
        recarga();
      });
    });
  });

  // ---- mapa del interior ----
  var M = { mapa: null, datos: null, marcas: {}, linea: null, info: null };

  function cargarGoogle() {
    if (window.google && google.maps) return $.Deferred().resolve().promise();
    var d = $.Deferred();
    if (!window.PS_MAPS_KEY) { d.reject("Falta la key de Google Maps (Conexion/google_config.php)."); return d.promise(); }
    window.psMapaListo = function () { d.resolve(); };
    var s = document.createElement("script");
    s.src = "https://maps.googleapis.com/maps/api/js?key=" + encodeURIComponent(window.PS_MAPS_KEY) + "&callback=psMapaListo&loading=async";
    s.onerror = function () { d.reject("No se pudo cargar Google Maps."); };
    document.head.appendChild(s);
    return d.promise();
  }

  function datosMapa(geocodificar) {
    return post({ accion: "mapa", geocodificar: geocodificar ? 1 : 0 }).then(function (r) {
      if (r.geo && r.geo.error) $("#ps_mapa_estado").text(r.geo.error);
      if (r.geo && r.geo.faltan > 0 && r.geo.hechas > 0) {
        $("#ps_mapa_estado").html('<span class="spinner-border spinner-border-sm"></span> Ubicando localidades en el mapa… faltan ' + r.geo.faltan);
        return datosMapa(true);
      }
      $("#ps_mapa_estado").text(r.localidades.length + " localidades del interior · envíos del " + r.desde.split("-").reverse().join("/") + " al " + r.hasta.split("-").reverse().join("/"));
      return r;
    });
  }

  function abrirMapa() {
    bootstrap.Modal.getOrCreateInstance(document.getElementById("ps_modal_mapa")).show();
    $("#ps_mapa_rec").html('<option value="">Todos</option>' + opcionesRecorridos(true));
    $("#ps_mapa_estado").html('<span class="spinner-border spinner-border-sm"></span> Cargando…');
    $.when(cargarGoogle(), datosMapa(true)).then(function (_, r) {
      M.datos = r;
      if (!M.mapa) {
        M.mapa = new google.maps.Map(document.getElementById("ps_mapa"), { center: { lat: -32.2, lng: -63.8 }, zoom: 7, mapTypeControl: false, streetViewControl: false, clickableIcons: false });
        M.info = new google.maps.InfoWindow();
        new google.maps.Marker({ map: M.mapa, position: CBA, title: "Córdoba (salida)", icon: { path: google.maps.SymbolPath.BACKWARD_CLOSED_ARROW, scale: 5, fillColor: "#313a46", fillOpacity: 1, strokeWeight: 1 } });
      }
      pintarMapa();
    }, function (err) { if (typeof err === "string") $("#ps_mapa_estado").text(err); });
  }
  $("#ps_ver_mapa").on("click", abrirMapa);
  $(document).on("click", ".ps-abrir-mapa", function (ev) { ev.preventDefault(); abrirMapa(); });

  function km(a, b) {
    var R = 6371, dLat = (b.lat - a.lat) * Math.PI / 180, dLng = (b.lng - a.lng) * Math.PI / 180;
    var x = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a.lat * Math.PI / 180) * Math.cos(b.lat * Math.PI / 180) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
    return 2 * R * Math.asin(Math.sqrt(x));
  }
  // Distancia de un punto a un tramo (proyección plana local; alcanza para decenas de km).
  function kmTramo(p, a, b) {
    var k = Math.cos(p.lat * Math.PI / 180) * 111.32, ky = 110.57;
    var ax = (a.lng - p.lng) * k, ay = (a.lat - p.lat) * ky, bx = (b.lng - p.lng) * k, by = (b.lat - p.lat) * ky;
    var dx = bx - ax, dy = by - ay, l2 = dx * dx + dy * dy;
    var t = l2 ? Math.max(0, Math.min(1, -(ax * dx + ay * dy) / l2)) : 0;
    var x = ax + t * dx, y = ay + t * dy;
    return Math.sqrt(x * x + y * y);
  }
  // Orden aproximado del viaje: desde Córdoba, siempre a la más cercana que falta.
  function ordenViaje(puntos) {
    var resto = puntos.slice(), act = CBA, out = [];
    while (resto.length) {
      var mi = 0;
      resto.forEach(function (p, i) { if (km(act, p) < km(act, resto[mi])) mi = i; });
      act = resto.splice(mi, 1)[0];
      out.push(act);
    }
    return out;
  }

  function pintarMapa() {
    var rec = parseInt($("#ps_mapa_rec").val(), 10) || 0;
    var maxEnv = Math.max.apply(null, [1].concat(M.datos.localidades.map(function (l) { return l.envios; })));
    Object.keys(M.marcas).forEach(function (k) { M.marcas[k].setMap(null); });
    M.marcas = {};
    if (M.linea) { M.linea.setMap(null); M.linea = null; }
    var delRec = [];
    M.datos.localidades.forEach(function (l) {
      var esDelRec = rec && l.recorridos.indexOf(rec) >= 0;
      if (esDelRec) delRec.push(l);
      var color = esDelRec ? "#0acf97" : l.recorridos.length ? "#727cf5" : l.envios ? "#fa5c7c" : "#adb5bd";
      var m = new google.maps.Marker({
        map: M.mapa, position: { lat: l.lat, lng: l.lng }, title: l.nombre + (l.envios ? " · " + l.envios + " envíos" : ""), zIndex: esDelRec ? 3 : l.envios ? 2 : 1,
        icon: { path: google.maps.SymbolPath.CIRCLE, scale: 4 + 10 * Math.sqrt(l.envios / maxEnv), fillColor: color, fillOpacity: .85, strokeColor: "#fff", strokeWeight: 1 }
      });
      m.addListener("click", function () { infoLocalidad(l, m); });
      M.marcas[l.id] = m;
    });
    var cerca = [];
    if (rec && delRec.length) {
      var viaje = [CBA].concat(ordenViaje(delRec));
      M.linea = new google.maps.Polyline({ map: M.mapa, path: viaje, strokeColor: "#0acf97", strokeOpacity: .8, strokeWeight: 3 });
      var lim = parseFloat($("#ps_mapa_km").val()) || 20;
      M.datos.localidades.forEach(function (l) {
        if (l.recorridos.indexOf(rec) >= 0) return;
        var d = Infinity;
        for (var i = 1; i < viaje.length; i++) d = Math.min(d, kmTramo(l, viaje[i - 1], viaje[i]));
        if (d <= lim) cerca.push({ l: l, d: d });
      });
      cerca.sort(function (a, b) { return (b.l.envios - a.l.envios) || (a.d - b.d); });
      var b = new google.maps.LatLngBounds();
      viaje.forEach(function (p) { b.extend(p); });
      M.mapa.fitBounds(b);
    }
    $("#ps_mapa_cerca").html(!rec ? "Elegí un recorrido." : !delRec.length ? "Este recorrido todavía no tiene localidades del interior." : !cerca.length ? "Ninguna localidad a esa distancia del viaje." :
      cerca.map(function (c) {
        var col = c.l.recorridos.length ? "#727cf5" : c.l.envios ? "#fa5c7c" : "#adb5bd";
        return '<div class="d-flex align-items-center gap-1 py-1 border-bottom"><span class="ps-punto" style="background:' + col + '"></span><a href="#" class="ps-mapa-ver me-auto" data-id="' + c.l.id + '">' + esc(c.l.nombre) + "</a>" +
          '<span class="text-muted">' + Math.round(c.d) + " km · " + c.l.envios + ' env.</span><button class="btn btn-sm btn-link p-0 ps-mapa-agregar" data-id="' + c.l.id + '" title="Agregar al recorrido"><i class="mdi mdi-plus-circle"></i></button></div>';
      }).join(""));
  }

  function nombreRec(n) { var p = D.plan.filter(function (x) { return x.numero === n; })[0]; return n + (p ? " " + p.nombre : ""); }

  function infoLocalidad(l, m) {
    var rec = parseInt($("#ps_mapa_rec").val(), 10) || 0;
    var html = '<div style="min-width:200px"><b>' + esc(l.nombre) + "</b><div class=\"small\">" + l.envios + " envíos en 8 semanas</div>" +
      '<div class="small mt-1">' + (l.recorridos.length ? "La pisan: " + l.recorridos.map(function (n) { return esc(nombreRec(n)); }).join(", ") : '<span class="text-danger">Ningún recorrido la pisa</span>') + "</div>";
    if (rec) html += l.recorridos.indexOf(rec) >= 0
      ? '<button class="btn btn-sm btn-outline-danger mt-2 ps-mapa-quitar" data-id="' + l.id + '">Sacar de ' + esc(nombreRec(rec)) + "</button>"
      : '<button class="btn btn-sm btn-primary mt-2 ps-mapa-agregar" data-id="' + l.id + '">Agregar a ' + esc(nombreRec(rec)) + "</button>";
    M.info.setContent(html + "</div>");
    M.info.open({ map: M.mapa, anchor: m });
  }

  function cambiarEnMapa(id, quitar) {
    var rec = parseInt($("#ps_mapa_rec").val(), 10) || 0;
    if (!rec) return;
    post({ accion: "localidad", recorrido: rec, idLocalidad: id, quitar: quitar ? 1 : 0 }).then(function () {
      var l = M.datos.localidades.filter(function (x) { return x.id === id; })[0];
      if (l) {
        if (quitar) l.recorridos = l.recorridos.filter(function (n) { return n !== rec; });
        else if (l.recorridos.indexOf(rec) < 0) l.recorridos.push(rec);
      }
      M.info.close();
      pintarMapa();
      recarga();
    });
  }
  $(document).on("click", ".ps-mapa-agregar", function (ev) { ev.preventDefault(); cambiarEnMapa(parseInt($(this).data("id"), 10), false); });
  $(document).on("click", ".ps-mapa-quitar", function (ev) { ev.preventDefault(); cambiarEnMapa(parseInt($(this).data("id"), 10), true); });
  $(document).on("click", ".ps-mapa-ver", function (ev) {
    ev.preventDefault();
    var id = parseInt($(this).data("id"), 10), m = M.marcas[id], l = M.datos.localidades.filter(function (x) { return x.id === id; })[0];
    if (m && l) { M.mapa.panTo(m.getPosition()); infoLocalidad(l, m); }
  });
  $("#ps_mapa_rec").on("change", function () { if (M.mapa) pintarMapa(); });
  $("#ps_mapa_km").on("change", function () { if (M.mapa) pintarMapa(); });

  // Probar: arranca con ahora
  var ahora = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().substr(0, 16);
  $("#ps_probar [name=alta]").val(ahora);
  recarga();
})();
