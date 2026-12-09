// Ficha del cliente → Integraciones → Claves de integración (Procesos/php/integraciones.php).
// La clave se muestra una sola vez, al generarla; después solo se ve su prefijo.

function claveIntEsc(texto) {
  return $("<div>").text(texto == null ? "" : String(texto)).html();
}

function cargarClavesIntegracion(clienteId) {
  cargarEstadoTiendaNube(clienteId);
  cargarResumenCrm(clienteId);
  // La puerta "CRM" de la barra de arriba lleva a este cliente en el CRM (Menu/head.html)
  window.caddyCrmDestino = function () { return "/cliente.php?id=" + parseInt(clienteId, 10); };
  if (typeof cargarServicioCliente === "function") cargarServicioCliente(clienteId);
  $("#btn_crear_clave_integracion").data("cliente-id", clienteId).show();
  $.ajax({
    data: { ListarClavesIntegracion: 1, id: clienteId },
    url: "Procesos/php/integraciones.php",
    type: "post",
    dataType: "json",
    success: function (json) {
      renderClavesIntegracion(json && Array.isArray(json.data) ? json.data : []);
    },
    error: function () {
      $("#claves_integracion_lista").html(
        '<div class="text-danger" style="font-size:13px">No se pudieron cargar las claves.</div>',
      );
    },
  });
}

function renderClavesIntegracion(lista) {
  var $lista = $("#claves_integracion_lista").empty();

  if (lista.length === 0) {
    $lista.append(
      '<div class="text-muted" style="font-size:13px">Este cliente no tiene claves de integración.</div>',
    );
    return;
  }

  lista.forEach(function (c) {
    var activa = c.Estado === "Activo";
    var badge = activa
      ? '<span class="badge bg-success">Activa</span>'
      : '<span class="badge bg-secondary">Revocada</span>';
    var detalle =
      "Generada el " + claveIntEsc(c.Fecha) + " por " + claveIntEsc(c.CreadoPor || "—") +
      " · autorizó " + claveIntEsc(c.AutorizadoPor || "—") +
      "<br>" +
      (c.UltimoUso ? "Último uso: " + claveIntEsc(c.UltimoUso) : "Todavía no se usó") +
      (activa ? "" : " · revocada el " + claveIntEsc(c.FechaRevocado) + " por " + claveIntEsc(c.RevocadoPor || "—"));

    $lista.append(
      '<div class="border rounded p-2 mb-2" data-token-id="' + parseInt(c.TokenId, 10) + '">' +
        '<div class="d-flex justify-content-between align-items-center">' +
          "<div><b>" + claveIntEsc(c.Nombre) + "</b> " + badge +
          ' <code class="ms-1">' + claveIntEsc(c.Prefijo) + "…</code></div>" +
          (activa
            ? '<button type="button" class="btn btn-sm btn-outline-danger btn-revocar-clave-integracion">Revocar</button>'
            : "") +
        "</div>" +
        '<small class="text-muted d-block mt-1">' + detalle + "</small>" +
      "</div>",
    );
  });
}

$("#btn_crear_clave_integracion").click(function () {
  var clienteId = $(this).data("cliente-id");

  Swal.fire({
    title: "Generar clave de integración",
    html:
      '<div class="text-start">' +
      '<label class="form-label mt-2" for="swal_clave_nombre">Para qué es</label>' +
      '<input id="swal_clave_nombre" class="form-control" maxlength="60" value="WePoint">' +
      '<label class="form-label mt-3" for="swal_clave_autorizo">Quién del cliente lo pidió o autorizó</label>' +
      '<input id="swal_clave_autorizo" class="form-control" maxlength="120" placeholder="Nombre y medio (mail, WhatsApp, contrato…)">' +
      '<small class="text-muted d-block mt-2">Con esta clave el otro sistema crea envíos que se le facturan al cliente.</small>' +
      "</div>",
    showCancelButton: true,
    confirmButtonText: "Generar",
    cancelButtonText: "Cancelar",
    focusConfirm: false,
    preConfirm: function () {
      var nombre = $("#swal_clave_nombre").val().trim();
      var autorizo = $("#swal_clave_autorizo").val().trim();
      if (!nombre) return Swal.showValidationMessage("Poné para qué es la clave.");
      if (!autorizo) return Swal.showValidationMessage("Poné quién del cliente lo autorizó.");
      return { nombre: nombre, autorizado_por: autorizo };
    },
  }).then(function (r) {
    if (!r.isConfirmed) return;
    $.ajax({
      data: { CrearClaveIntegracion: 1, id: clienteId, nombre: r.value.nombre, autorizado_por: r.value.autorizado_por },
      url: "Procesos/php/integraciones.php",
      type: "post",
      dataType: "json",
      success: function (json) {
        if (json.success != 1) {
          toast("error", "Error", json.error || "No se pudo generar la clave.");
          return;
        }
        cargarClavesIntegracion(clienteId);
        mostrarClaveNueva(json.clave);
      },
      error: function () {
        toast("error", "Error", "No se pudo generar la clave.");
      },
    });
  });
});

function mostrarClaveNueva(clave) {
  Swal.fire({
    icon: "success",
    title: "Clave generada",
    html:
      '<p class="mb-2">Copiala ahora: <b>no se vuelve a mostrar</b>. Pegala en el otro sistema (WePoint → Integraciones → Caddy).</p>' +
      '<div class="input-group">' +
      '<input id="swal_clave_nueva" class="form-control font-monospace" readonly value="' + claveIntEsc(clave) + '">' +
      '<button id="swal_clave_copiar" class="btn btn-primary" type="button"><i class="mdi mdi-content-copy"></i> Copiar</button>' +
      "</div>" +
      '<small class="text-muted d-block mt-2">No la mandes por mail ni la dejes en chats.</small>',
    confirmButtonText: "Ya la copié",
    allowOutsideClick: false,
    didOpen: function () {
      $("#swal_clave_copiar").on("click", function () {
        var input = document.getElementById("swal_clave_nueva");
        input.select();
        (navigator.clipboard ? navigator.clipboard.writeText(clave) : Promise.reject())
          .catch(function () { document.execCommand("copy"); })
          .finally(function () { $("#swal_clave_copiar").html('<i class="mdi mdi-check"></i> Copiada'); });
      });
    },
  });
}

$("#claves_integracion_lista").on("click", ".btn-revocar-clave-integracion", function () {
  var tokenId = $(this).closest("[data-token-id]").data("token-id");
  var clienteId = $("#btn_crear_clave_integracion").data("cliente-id");

  Swal.fire({
    icon: "warning",
    title: "¿Revocar la clave?",
    text: "El sistema que la usa deja de poder crear envíos de este cliente al instante. No se puede deshacer: si hace falta, se genera otra.",
    showCancelButton: true,
    confirmButtonText: "Revocar",
    cancelButtonText: "Cancelar",
    confirmButtonColor: "#d33",
  }).then(function (r) {
    if (!r.isConfirmed) return;
    $.ajax({
      data: { RevocarClaveIntegracion: 1, id: clienteId, token_id: tokenId },
      url: "Procesos/php/integraciones.php",
      type: "post",
      dataType: "json",
      success: function (json) {
        if (json.success == 1) {
          toast("success", "Listo", "Clave revocada.");
        } else {
          toast("error", "Error", json.error || "No se pudo revocar.");
        }
        cargarClavesIntegracion(clienteId);
      },
      error: function () {
        toast("error", "Error", "No se pudo revocar.");
      },
    });
  });
});

// ── Tienda Nube: estado de la app en la tienda del cliente (solo lectura) ──────────────
function fechaCorta(f) {
  if (!f) return "nunca";
  var p = String(f).slice(0, 10).split("-");
  return p.length === 3 ? p[2] + "/" + p[1] + "/" + p[0] : f;
}

function cargarEstadoTiendaNube(clienteId) {
  var $box = $("#tiendanube_estado").html('<div class="text-muted" style="font-size:13px">Cargando...</div>');
  $.ajax({
    data: { EstadoTiendaNube: 1, id: clienteId },
    url: "Procesos/php/integraciones.php",
    type: "post",
    dataType: "json",
    success: function (r) {
      if (!r || r.estado === "no_conectada") {
        $box.html('<span class="badge bg-secondary">No conectada</span> <small class="text-muted ms-1">Este cliente no instaló la app de Caddy en Tienda Nube.</small>');
        return;
      }
      var badges = {
        conectada: '<span class="badge bg-success">Conectada</span>',
        sin_carrier: '<span class="badge bg-warning text-dark">Conectada sin medio de envío</span>',
        desinstalada: '<span class="badge bg-danger">Desinstalada</span>',
      };
      var ayuda = {
        conectada: "",
        sin_carrier: '<div class="text-warning mt-1" style="font-size:12px">Tiene la app instalada pero falta el medio de envío "Caddy" en la tienda: el checkout no nos cotiza. El cliente lo vuelve a crear desde plataforma.caddy.com.ar → Integraciones → Tienda Nube → "Conectar con Tienda Nube".</div>',
        desinstalada: '<div class="text-danger mt-1" style="font-size:12px">El cliente desinstaló la app de Caddy en su Tienda Nube. Para volver a integrarse tiene que entrar a plataforma.caddy.com.ar con su usuario → Integraciones → Tienda Nube → "Conectar con Tienda Nube" y autorizar (en la tienda de apps de Tienda Nube no aparece: la app todavía no está homologada).</div>',
      };
      $box.html(
        (badges[r.estado] || "") +
          ' <small class="text-muted ms-1">Tienda ' + claveIntEsc(r.tienda) +
          (r.carrier ? " · medio de envío " + claveIntEsc(r.carrier) : "") +
          (r.conectada_desde ? " · conectada el " + fechaCorta(r.conectada_desde) : "") +
          "</small>" +
          '<div class="mt-1" style="font-size:12px">Última cotización en su checkout: <b>' + fechaCorta(r.ultima_cotizacion) +
          "</b> (" + r.cotizaciones_30d + " en 30 días) · Último pedido recibido: <b>" + fechaCorta(r.ultimo_pedido) +
          "</b> (" + r.pedidos_30d + " en 30 días)</div>" +
          (ayuda[r.estado] || ""),
      );
    },
    error: function () {
      $box.html('<div class="text-danger" style="font-size:13px">No se pudo consultar el estado de Tienda Nube.</div>');
    },
  });
}

// ── Caddy CRM: resumen del cliente en el Tablero de la ficha ──────────────────────────
function cargarResumenCrm(clienteId) {
  var $b = $("#crm_bloque").hide();
  $.ajax({
    data: { id: clienteId },
    url: "Procesos/php/crm_resumen.php",
    type: "post",
    dataType: "json",
    success: function (r) {
      if (!r || !r.crm) return; // CRM no disponible en este servidor: no se muestra nada
      var niveles = {
        verde: ["#e3f9f1", "#08a77a", "Saludable"], amarillo: ["#fff5dd", "#b98300", "Atención"],
        rojo: ["#ffe9ee", "#d93b5c", "En riesgo"], inactivo: ["#f1f3f7", "#6c757d", "Inactivo"],
      };
      var n = niveles[r.nivel] || niveles.inactivo;
      $("#crm_salud").html('<span class="badge rounded-pill" style="background:' + n[0] + ";color:" + n[1] + '" title="' + claveIntEsc(r.motivo || "") + '">● ' + n[2] + (r.score !== null ? " · " + r.score : "") + "</span>");
      $("#crm_resp").text(r.responsable || "Sin asignar");
      $("#crm_ultimo").html(r.ultimo
        ? "Último contacto: <b>" + claveIntEsc(r.ultimo.fecha) + "</b> · " + claveIntEsc(r.ultimo.quien) + ' <span class="fst-italic">“' + claveIntEsc(r.ultimo.nota) + "”</span>"
        : (r.motivo ? '<span class="text-danger">' + claveIntEsc(r.motivo) + "</span>" : "Sin contactos registrados en el CRM"));
      $("#crm_ops").html(r.oportunidades ? '<i class="mdi mdi-briefcase-outline"></i> ' + r.oportunidades + " oportunidad(es) abierta(s)" : "");
      $("#crm_abrir").attr("href", "/SistemaTriangular/crm_pase.php?volver=" + encodeURIComponent("/cliente.php?id=" + parseInt(clienteId, 10)));
      $b.show();
    },
  });
}
