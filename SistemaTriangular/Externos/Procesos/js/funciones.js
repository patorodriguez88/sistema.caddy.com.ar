var filtro = "";

$("#filtro_activos, #filtro_inactivos, #filtro_todos").click(function () {
  $(this).addClass("active").siblings().removeClass("active");
});
$("#filtro_activos").click(function () {
  filtro = "activo";
  actualizarTabla();
});
$("#filtro_inactivos").click(function () {
  filtro = "inactivo";
  actualizarTabla();
});
$("#filtro_todos").click(function () {
  filtro = "todos";
  actualizarTabla();
});
function restaurarFilaPrecio(row, $tdPrecio, $tdAccion) {
  let cobrarHTML = "";
  if (parseFloat(row.CobrarEnvio || 0) > 0) {
    cobrarHTML = `<div class="text-primary"><small>+ Cobranza: $${parseFloat(
      row.CobrarEnvio,
    ).toFixed(2)}</small></div>`;
  }

  $tdPrecio.html(`
    <span>$${parseFloat(row.Precio || 0).toFixed(2)}</span>
    ${cobrarHTML}
    ${row.ObservacionManual ? `<br><small class="text-muted">${row.ObservacionManual}</small>` : ""}
  `);

  let accionesHTML = "";

  if (parseInt(window.USUARIO_NIVEL || 0) === 1) {
    accionesHTML += `
    <i class="mdi mdi-chart-line analizar-servicio me-2"
       data-id="${row.CodigoSeguimiento}"
       style="cursor:pointer; color:#0dcaf0; font-size:18px;"
       title="Analizar venta / costo"></i>
  `;
  }

  accionesHTML += `
  <i class="mdi mdi-pencil editar-tarifa me-2" 
     data-id="${row.CodigoSeguimiento}" 
     style="cursor:pointer; color:goldenrod; font-size:18px;" 
     title="Editar tarifa"></i>
`;

  if (parseInt(row.Rendido) === 0) {
    accionesHTML += `
    <i class="mdi mdi-cash-remove no-pagar-tarifa me-2" 
       data-id="${row.CodigoSeguimiento}" 
       style="cursor:pointer; color:crimson; font-size:18px;" 
       title="Marcar como NO PAGAR"></i>

    <i class="mdi mdi-trash-can eliminar-renglon me-2" 
       data-id="${row.CodigoSeguimiento}" 
       style="cursor:pointer; color:red; font-size:18px;" 
       title="Eliminar de esta rendición"></i>
  `;
  }

  $tdAccion.html(accionesHTML);
}
// Función para actualizar la tabla con el filtro actualizado
function actualizarTabla() {
  var datatable_externos = $("#externos").DataTable();
  datatable_externos.ajax.reload(null, false);
}

$("#add-new-modal_cancel").click(function () {
  $("#new_externo")[0].reset();
  $("#form_multiple-two")[0].reset();
});

$("#form_multiple-two_cancel").click(function () {
  $("#new_externo")[0].reset();
  $("#form_multiple-two")[0].reset();
});

$(document).on("click", "#imprimir", function () {
  // PDF con el diseno del sistema (HdrPdfBase). Antes: window.open() que copiaba
  // el HTML del modal (sin membrete, sin paginado).
  const nroOrden = $("#report_id").text().trim();
  const idRep = $("#id_desempeno").val();
  if (!nroOrden || !idRep) {
    Swal.fire({ icon: "warning", title: "Faltan datos para el informe." });
    return;
  }
  window.open(
    "Informes/RendicionExternoPdf.php?NOrden=" +
      encodeURIComponent(nroOrden) +
      "&id=" +
      encodeURIComponent(idRep),
    "_blank",
  );
});
//MUESTRO LA TABLA
var datatable = $("#externos").DataTable({
  dom: "Bfrtip",
  buttons: buildDtButtons(["pageLength", "copy", "excel", "pdf"]),
  responsive: true,
  paging: true,
  searching: true,
  lengthMenu: [
    [10, 25, 50, -1],
    [10, 25, 50, "All"],
  ],
  ajax: {
    url: "Procesos/php/funciones.php",
    data: function (d) {
      d.Envios = 1;
      d.Filtro = filtro; // Aquí se incluye el valor de filtro en la solicitud AJAX
    },
    processing: true,
    type: "post",
  },
  columns: [
    { data: "id", responsivePriority: 6 },
    {
      data: "NombreCompleto",
      responsivePriority: 1,
      render: function (data, type, row) {
        return `<b>${row.NombreCompleto}</b><br><small class="text-muted">${row.Marca || ""} ${row.Modelo || ""} ${row.Dominio || ""}</small>`;
      },
    },
    {
      data: "Dni",
      responsivePriority: 7,
      render: function (data, type, row) {
        return `${row.Dni}`;
      },
    },
    {
      data: "Telefono",
      responsivePriority: 3,
      render: function (data, type, row) {
        return `<i class="mdi mdi-18px mdi-phone text-success"></i> <b>${row.Telefono}</b>`;
      },
    },
    {
      data: "FechaIngreso",
      responsivePriority: 8,

      render: function (data, type, row) {
        var Fecha = row.FechaIngreso.split("-").reverse().join(".");
        return `<b>${Fecha}</b>`;
      },
    },
    {
      data: "VencimientoLicencia",
      className: "table-action col-xs-3",
      responsivePriority: 4,
      render: function (data, type, row) {
        var FechaVencimientoLicencia = row.VencimientoLicencia.split("-")
          .reverse()
          .join(".");
        return `<b>${FechaVencimientoLicencia}</b>`;
      },
    },
    {
      data: "Observaciones",
      responsivePriority: 9,
      render: function (data, type, row) {
        return `<a style="font-size:8px">${row.Observaciones} </a>`;
      },
    },
    {
      data: "Inactivo",
      responsivePriority: 2,
      render: function (data, type, row) {
        switch (row.Inactivo) {
          case "0":
            var color = "success";
            var text = "Activo";
            break;

          case "1":
            var color = "danger";
            var text = "Inactivo";
            break;

          default:
            var color = "primary";
            break;
        }

        return `<span class="badge bg-${color} text-white">${text}</span>`;
      },
    },
    {
      data: "id",
      className: "table-action",
      responsivePriority: 1,
      render: function (data, type, row) {
        return (
          `<a id="${row.id}" onclick="modificar(this.id);" class="action-icon"> <i class="mdi mdi-account-edit text-success"></i></a> ` +
          `<a id="${row.NombreCompleto}" onclick="desempeno(this.id,${row.Usuario});" class="action-icon"> <i class="mdi mdi-text-box-search-outline text-success"></i></a>`
        );
      },
    },
  ],
});
datatable.buttons().container().appendTo("#externos_botones");
//DESEMPEÑO
function desempeno(a, b) {
  $("#desempeno_modal").modal("show");
  $("#kpi_externo").hide().empty();
  $("#desempeno_header").html("Listado de Ordenes de " + a);
  $("#id_desempeno").val(b);
  $("#name_desempeno").val(a);

  // Prefill: del 1ro del mes a hoy (rango tipico de liquidacion), solo si estan vacios.
  const hoy = new Date();
  const iso = (d) =>
    d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
  if (!$("#desempeno_desde").val()) {
    $("#desempeno_desde").val(iso(new Date(hoy.getFullYear(), hoy.getMonth(), 1)));
  }
  if (!$("#desempeno_hasta").val()) {
    $("#desempeno_hasta").val(iso(hoy));
  }
}

//BOTON PARA ABRIR EL MODAL DE AGREGAR EXTERNOS
$("#button_agregar_externo").click(function () {
  $("#NewTaskModalLabel").html("Agregar Nuevo Repartidor Externo");
  $("#button_continuar").css("display", "inline");
  $("#button_guardar").css("display", "none");
  $("#button_editar_vehiculo").css("display", "none");
  $("#crear_externo").css("display", "inline");
  $("#guardar_vehiculo_externo").css("display", "none");
  $("#alerta").css("display", "none");
});

function modificar(a) {
  $.ajax({
    data: {
      VerExterno: 1,
      id: a,
    },
    url: "Procesos/php/funciones.php",
    type: "post",
    beforeSend: function () {},
    success: function (respuesta) {
      var jsonData = JSON.parse(respuesta);
      $("#NewTaskModalLabel").html("Modificar Datos Repartidor Externo");
      $("#add-new-modal").modal("show");
      if (jsonData.data[0].Inactivo == 1) {
        $("#alerta").css("display", "block");
      } else {
        $("#alerta").css("display", "none");
      }
      $("#button_continuar").css("display", "none");
      $("#button_guardar").css("display", "inline");
      $("#button_editar_vehiculo").css("display", "inline");
      $("#button_volver").css("display", "none");
      $("#crear_externo").css("display", "none");
      $("#guardar_vehiculo_externo").css("display", "inline");
      $("#ext_usuario_app").val(jsonData.data[0].Usuario);
      $("#ext_pass_app").val(jsonData.data[0].PASSWORD);

      $("#ext_id").val(a);
      $("#ext_id_usuario").val(jsonData.data[0].IdUsuario); // id numérico (Usuario es el nombre de login)

      $("#ext_marca").val(jsonData.data[0].VehiculoMarca);
      $("#ext_modelo").val(jsonData.data[0].VehiculoModelo);
      $("#ext_dominio").val(jsonData.data[0].VehiculoDominio);
      $("#ext_ano").val(jsonData.data[0].VehiculoAno);
      $("#ext_color").val(jsonData.data[0].VehiculoColor);
      $("#ext_km").val(jsonData.data[0].VehiculoKilometros);
      $("#ext_motor").val(jsonData.data[0].VehiculoMotor);
      $("#ext_chasis").val(jsonData.data[0].VehiculoChasis);
      $("#ext_seguro").val(jsonData.data[0].VehiculoSeguro);
      $("#ext_poliza").val(jsonData.data[0].VehiculoPoliza);
      $("#ext_seguro_vencimiento").val(jsonData.data[0].VehiculoSeguroVencimiento);
      $("#ext_itv_oblea").val(jsonData.data[0].VehiculoItvOblea);
      $("#ext_itv_vencimiento").val(jsonData.data[0].VehiculoItvVencimiento);
      $("#ext_volumen").val(jsonData.data[0].VehiculoVolumen);
      $("#ext_peso").val(jsonData.data[0].VehiculoPeso);
      $("#ext_name").val(jsonData.data[0].NombreCompleto);
      $("#ext_dni").val(jsonData.data[0].Dni);
      $("#ext_domicilio").val(jsonData.data[0].Domicilio);
      $("#ext_city").val(jsonData.data[0].Localidad);
      $("#ext_state").val(jsonData.data[0].Provincia);

      var FechaNa = jsonData.data[0].FechaNacimiento.split("-");
      var FechaNac = FechaNa[1] + "/" + FechaNa[2] + "/" + FechaNa[0];

      var FechaIng = jsonData.data[0].FechaIngreso.split("-");
      var FechaIngreso = FechaIng[1] + "/" + FechaIng[2] + "/" + FechaIng[0];

      var FechaLic = jsonData.data[0].VencimientoLicencia.split("-");
      var FechaLicencia = FechaLic[1] + "/" + FechaLic[2] + "/" + FechaLic[0];

      $("#ext_nac").val(FechaNac);
      $("#ext_ing").val(FechaIngreso);
      $("#ext_licencia").val(FechaLicencia);
      $("#ext_gruposanguineo").val(jsonData.data[0].GrupoSanguineo);
      $("#ext_phone_emergency").val(jsonData.data[0].TelefonoEmergencia);
      $("#ext_obs").val(jsonData.data[0].Observaciones);
      $("#ext_cp").val(jsonData.data[0].CodigoPostal);
      $("#ext_telefono").val(jsonData.data[0].Telefono);
    },
  });
}

//BOTON PARA ABRIR LA PANTALLA DE VEHICULO DESDE EL MODAL DE EDICION
$("#button_editar_vehiculo").click(function () {
  $("#add-new-modal").modal("hide");
  $("#multiple-two").modal("show");
});

//BOTON GUARDAR VEHICULO (MODO EDICION DE UN EXTERNO EXISTENTE)
$("#guardar_vehiculo_externo").click(function () {
  $.ajax({
    data: {
      ModificarVehiculoExterno: 1,
      id_usuario: $("#ext_id_usuario").val(),
      marca: $("#ext_marca").val(),
      modelo: $("#ext_modelo").val(),
      dominio: $("#ext_dominio").val(),
      motor: $("#ext_motor").val(),
      chasis: $("#ext_chasis").val(),
      ano: $("#ext_ano").val(),
      color: $("#ext_color").val(),
      seguro: $("#ext_seguro").val(),
      seguro_vencimiento: $("#ext_seguro_vencimiento").val(),
      poliza: $("#ext_poliza").val(),
      km: $("#ext_km").val(),
      volumen: $("#ext_volumen").val(),
      peso: $("#ext_peso").val(),
      itv_oblea: $("#ext_itv_oblea").val(),
      itv_vencimiento: $("#ext_itv_vencimiento").val(),
    },
    url: "Procesos/php/funciones.php",
    type: "post",
    success: function (respuesta) {
      var jsonData = JSON.parse(respuesta);
      if (jsonData.success == 1) {
        toast("success", "Éxito !", jsonData.message);
        $("#multiple-two").modal("hide");
        var datatable = $("#externos").DataTable();
        datatable.ajax.reload();
      } else {
        alerta("error", "Error", jsonData.message);
      }
    },
    error: function (xhr) {
      alerta("error", "Error", "Error de conexión al servidor");
      console.error(xhr.responseText);
    },
  });
});

//BUTTON GUARDAR
$("#button_guardar").click(function () {
  var id = $("#ext_id").val();
  var nombre = $("#ext_name").val();
  var dni = $("#ext_dni").val();
  var domicilio = $("#ext_domicilio").val();
  var city = $("#ext_city").val();
  var state = $("#ext_state").val();
  var nac = $("#ext_nac").val();
  var ing = $("#ext_ing").val();
  var licencia = $("#ext_licencia").val();
  var gruposanguineo = $("#ext_gruposanguineo").val();
  var phone_emergency = $("#ext_phone_emergency").val();
  var obs = $("#ext_obs").val();
  var codigopostal = $("#ext_cp").val();
  var telefono = $("#ext_telefono").val();

  $.ajax({
    data: {
      ModificarExterno: 1,
      id_externo: id,
      nombre: nombre,
      dni: dni,
      domicilio: domicilio,
      city: city,
      state: state,
      nac: nac,
      ing: ing,
      licencia: licencia,
      gruposanguineo: gruposanguineo,
      phone_emergency: phone_emergency,
      codigopostal: codigopostal,
      obs: obs,
      telefono: telefono,
    },
    url: "Procesos/php/funciones.php",
    type: "post",
    beforeSend: function () {},
    success: function (respuesta) {
      var jsonData = JSON.parse(respuesta);
      if (jsonData.success == 1) {
        $("#add-new-modal").modal("hide");
        toast("success", "Exito !", "Registro Actualizado");
        var datatable = $("#externos").DataTable();
        datatable.ajax.reload();
      }
    },
  });
});

$("#crear_externo").click(function () {
  var nombre = $("#ext_name").val();
  var dni = $("#ext_dni").val();
  var domicilio = $("#ext_domicilio").val();
  var city = $("#ext_city").val();
  var state = $("#ext_state").val();
  var nac = $("#ext_nac").val();
  var ing = $("#ext_ing").val();
  var licencia = $("#ext_licencia").val();
  var gruposanguineo = $("#ext_gruposanguineo").val();
  var phone_emergency = $("#ext_phone_emergency").val();
  var obs = $("#ext_obs").val();
  var codigopostal = $("#ext_cp").val();
  var telefono = $("#ext_telefono").val();

  //DATOS VEHICULO
  var marca = $("#ext_marca").val();
  var modelo = $("#ext_modelo").val();
  var dominio = $("#ext_dominio").val();
  var motor = $("#ext_motor").val();
  var chasis = $("#ext_chasis").val();
  var ano = $("#ext_ano").val();
  var color = $("#ext_color").val();
  var seguro = $("#ext_seguro").val();
  var seguro_vencimiento = $("#ext_seguro_vencimiento").val();
  var poliza = $("#ext_poliza").val();
  var km = $("#ext_km").val();
  var volumen = $("#ext_volumen").val();
  var peso = $("#ext_peso").val();
  var vehiculo_obs = $("#vehiculo_obs").val();
  var itv_oblea = $("#ext_itv_oblea").val();
  var itv_vencimiento = $("#ext_itv_vencimiento").val();

  $.ajax({
    data: {
      Agregar_externo: 1,
      nombre: nombre,
      dni: dni,
      domicilio: domicilio,
      city: city,
      state: state,
      nac: nac,
      ing: ing,
      licencia: licencia,
      gruposanguineo: gruposanguineo,
      phone_emergency: phone_emergency,
      codigopostal: codigopostal,
      obs: obs,
      telefono: telefono,
      marca: marca,
      modelo: modelo,
      dominio: dominio,
      motor: motor,
      chasis: chasis,
      ano: ano,
      color: color,
      seguro: seguro,
      seguro_vencimiento: seguro_vencimiento,
      poliza: poliza,
      km: km,
      volumen: volumen,
      peso: peso,
      vehiculo_obs: vehiculo_obs,
      itv_oblea: itv_oblea,
      itv_vencimiento: itv_vencimiento,
    },
    url: "Procesos/php/funciones.php",
    type: "post",
    beforeSend: function () {},
    success: function (respuesta) {
      var jsonData = JSON.parse(respuesta);
      if (jsonData.vehiculo == 1) {
        var notificacion = "Externo y Vehiculo Cargado al sistema";
      } else {
        var notificacion = "Externo Cargado al sistema";
      }

      if (jsonData.success == 1) {
        toast("success", "Exito !", notificacion);
      } else {
        toast("error", "Error !", "Externo No Cargado al Sistema");
      }

      $("#multiple-two").modal("hide");
      $("#new_externo")[0].reset();
    },
  });
});

// Ejemplo de JavaScript inicial para deshabilitar el envío de formularios si hay campos no válidos
(function () {
  "use strict";

  // Obtener todos los formularios a los que queremos aplicar estilos de validación de Bootstrap personalizados
  var forms = document.querySelectorAll(".needs-validation");

  // Bucle sobre ellos y evitar el envío
  Array.prototype.slice.call(forms).forEach(function (form) {
    form.addEventListener(
      "submit",
      function (event) {
        if (!form.checkValidity()) {
          event.preventDefault();
          event.stopPropagation();
        } else {
          event.preventDefault();
          $("#multiple-two").modal("show");
          $("#add-new-modal").modal("hide");
        }

        form.classList.add("was-validated");
      },
      false,
    );
  });
})();

// Volver una orden controlada (sin facturar) a "No controlado".
$(document).on("click", ".btn-volver-no-controlado", function () {
  const orden = $(this).data("orden");
  Swal.fire({
    icon: "question",
    title: "Orden " + orden,
    text: "¿Volverla a No controlado? Se puede volver a controlar después; los precios quedan como estaban.",
    showCancelButton: true,
    confirmButtonText: "Sí, volver a No controlado",
    cancelButtonText: "Cancelar",
  }).then((r) => {
    if (!r.isConfirmed) return;
    $.post("Procesos/php/funciones.php", { VolverANoControlado: 1, NOrden: orden }, null, "json")
      .done((res) => {
        Swal.fire({ icon: res.success ? "success" : "error", title: res.success ? res.msg : res.error });
        if (res.success && $.fn.DataTable.isDataTable("#desempeno_tabla")) $("#desempeno_tabla").DataTable().ajax.reload(null, false);
      })
      .fail(() => Swal.fire({ icon: "error", title: "No se pudo conectar con el servidor." }));
  });
});

// Monto de la orden: el controlado (Costo_rendicion) o, si no se controló, el estimado.
function _montoFila(row) {
  return _num(row.Costo_rendicion) || Number(row.Estimado) || 0;
}

// Flotante que suma las filas marcadas con el mouse (pedido de Micaela, 29/10): aparece con la
// primera fila marcada y se va cuando no queda ninguna.
function _sumaSeleccion() {
  const $tabla = $("#desempeno_tabla");
  let filas = [];
  if ($.fn.DataTable.isDataTable($tabla)) {
    filas = $tabla.DataTable().rows(".fila-sumada").data().toArray();
  }
  let $box = $("#desempeno_suma");
  if (!filas.length) {
    $box.remove();
    return;
  }
  if (!$box.length) {
    $box = $('<div id="desempeno_suma"></div>').appendTo("body");
  }
  const total = filas.reduce((a, r) => a + _montoFila(r), 0);
  const estimadas = filas.filter((r) => !_num(r.Costo_rendicion)).length;
  $box.html(
    '<div class="d-flex justify-content-between align-items-center">' +
      "<span>" + filas.length + (filas.length === 1 ? " orden marcada" : " órdenes marcadas") + "</span>" +
      '<a href="javascript:void(0)" class="text-white ms-3" id="desempeno_suma_limpiar" title="Desmarcar todas"><i class="mdi mdi-close"></i></a>' +
      "</div>" +
      '<div class="monto">' + _pesosFacturar(total) + "</div>" +
      (estimadas ? '<small class="text-white-50">' + estimadas + " sin controlar (estimado)</small>" : ""),
  );
}

$(document).on("click", "#desempeno_tabla tbody tr", function (e) {
  // Los links, botones y checkboxes de la fila siguen haciendo lo suyo
  if ($(e.target).closest("a, button, input, label, .dtr-control").length) return;
  if (!$(this).find("td").length || $(this).find("td.dataTables_empty").length) return;
  $(this).toggleClass("fila-sumada");
  _sumaSeleccion();
});
$(document).on("click", "#desempeno_suma_limpiar", function () {
  if ($.fn.DataTable.isDataTable("#desempeno_tabla")) {
    // también las marcadas en otras páginas del listado
    $("#desempeno_tabla").DataTable().rows(".fila-sumada").nodes().to$().removeClass("fila-sumada");
  }
  _sumaSeleccion();
});
$(document).on("hidden.bs.modal", "#desempeno_modal", function () {
  $("#desempeno_suma").remove();
});

function _pesosFacturar(v) {
  return "$ " + Number(v).toLocaleString("es-AR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
// Debajo del listado: total de las órdenes controladas que todavía no se facturaron.
function _totalFacturar(filas) {
  const pendientes = filas.filter((r) => parseInt(r.Rendicion) === 0 && _num(r.Costo_rendicion) > 0);
  const total = pendientes.reduce((a, r) => a + _num(r.Costo_rendicion), 0);
  $("#desempeno_total_facturar").html(
    pendientes.length
      ? "Controladas sin facturar (" + pendientes.length + "): <b>" + _pesosFacturar(total) + "</b>"
      : "",
  );
}

$("#desempeno_button").click(function () {
  $("#desempeno_tabla").css("display", "table");
  if ($.fn.DataTable.isDataTable("#desempeno_tabla")) {
    $("#desempeno_tabla").DataTable().clear().destroy();
  }
  $("#desempeno_suma").remove();

  // inputs type=date -> ya vienen en YYYY-MM-DD (formato SQL)
  var Desde = $("#desempeno_desde").val();
  var Hasta = $("#desempeno_hasta").val();
  var id = $("#id_desempeno").val();
  if (!Desde || !Hasta) {
    Swal.fire({ icon: "warning", title: "Elegí las dos fechas." });
    return;
  }
  cargarKpiExterno(id, Desde, Hasta);

  var datatable = $("#desempeno_tabla").DataTable({
    paging: true,
    autoWidth: false,
    searching: true,
    ajax: {
      url: "Procesos/php/funciones.php",
      data: { Desempeno: 1, Desde: Desde, Hasta: Hasta, id: id },
      processing: true,
      type: "post",
    },
    initComplete: function (settings, json) {
      toggleBloqueFactura(json && json.data ? json.data : []);
    },
    drawCallback: function () {
      // Por si cambian filas visibles
      const filas = $("#desempeno_tabla")
        .DataTable()
        .rows({ filter: "applied" })
        .data()
        .toArray();
      toggleBloqueFactura(filas);
      // Total a facturar de todo el rango (también después de controlar o volver atrás una orden)
      _totalFacturar($("#desempeno_tabla").DataTable().rows().data().toArray());
      _sumaSeleccion(); // al recargar (controlar / volver atrás) las filas se rehacen
    },
    columns: [
      {
        data: "Fecha",
        render: function (data, type, row) {
          var Fecha = fechaDMYpunto(row.Fecha);
          return `<td><b> ${Fecha}</b></br></td>`;
        },
      },
      {
        data: "Recorrido",
        render: function (data, type, row) {
          return (
            `<td><b>Recorrido N ${row.Recorrido}</b></br>` +
            `<small class="text-muted">${row.Nombre}</small></td>`
          );
        },
      },
      { data: "NumerodeOrden" },
      { data: "Total" },
      {
        data: null,
        render: function (data, type, row) {
          if (row.Rendicion == 0) {
            if (row.Costo_rendicion != 0) {
              return (
                `<span class="badge bg-success">Controlado</span>` +
                ` <a href="javascript:void(0)" class="text-muted btn-volver-no-controlado" data-orden="${row.NumerodeOrden}" title="Volver a No controlado"><i class="mdi mdi-undo-variant"></i></a>`
              );
            } else {
              return `<span class="badge bg-danger">No Controlado</span>`;
            }
          } else {
            const comprobante =
              row.NumeroComprobante
                ? `<br><span class="text-muted d-inline-block text-truncate" style="font-size:9.5px;max-width:150px" title="${row.TipoComprobanteDescripcion || ""} ${row.NumeroComprobante}">
                     <i class="mdi mdi-receipt-text-outline"></i> ${row.NumeroComprobante}
                   </span>`
                : "";

            return `<span class="badge bg-primary">Facturado</span>${comprobante}`;
          }
        },
      },
      {
        data: "NumerodeOrden",
        render: function (data, type, row) {
          if (row.Costo_rendicion != 0) {
            var reporte_controlado = 1;
          } else {
            var reporte_controlado = 0;
          }
          return `<td class="table-action"><a id="${row.NumerodeOrden}" onclick="report(this.id,${id},'${row.Fecha}',${row.Recorrido},${reporte_controlado});" class="action-icon"> <i class="mdi mdi-text-box-search-outline text-success"></i></a>`;
        },
      },
      {
        // Monto a facturar (pedido de Micaela, tarea #22): el total de la rendición, que existe
        // recién al controlar la orden (Logistica.Costo_rendicion).
        data: "Costo_rendicion",
        className: "text-end",
        // Sin controlar se muestra el estimado (mismo cálculo que el informe; se confirma al controlar).
        render: function (data, type, row) {
          const monto = _montoFila(row);
          if (type !== "display") return monto;
          if (_num(row.Costo_rendicion)) return "<b>" + _pesosFacturar(monto) + "</b>";
          if (row.Estimado === null || row.Estimado === undefined) return '<span class="text-muted">—</span>';
          return '<span class="text-muted fst-italic" title="Estimado: se confirma al controlar la orden">' + _pesosFacturar(monto) + " <small>(est.)</small></span>";
        },
      },
      {
        data: "Rendicion",
        render: function (data, type, row) {
          const noRendido = row.Rendicion == 0; // comparación flexible
          const Controlado = row.Costo_rendicion != 0;
          const cobranza =
            row.CobrarEnvio !== undefined && row.CobrarEnvio !== null
              ? row.CobrarEnvio
              : 0;
          return noRendido && Controlado
            ? `<input type="checkbox" class="checkbox_factura" data-orden="${row.NumerodeOrden}" data-total="${row.Costo_rendicion}" data-cobranza="${cobranza}">`
            : "";
        },
      },
    ],
  });
  // helper
  function toggleBloqueFactura(registros) {
    // Hay algo facturable si existe al menos una fila con Rendicion == 0 y Costo_rendicion != 0
    const hayFacturable = registros.some(
      (r) => parseInt(r.Rendicion) === 0 && _num(r.Costo_rendicion) > 0,
    );

    if (hayFacturable) {
      $("#bloque_factura").removeClass("d-none");
      // Solo mostrar el formulario cuando haya check tildado (tu change handler ya lo hace)
      $("#formulario_factura").addClass("d-none");
      $("#importe_factura").val("");
    } else {
      $("#bloque_factura").addClass("d-none");
      $("#formulario_factura").addClass("d-none");
      $("#importe_factura").val("");
      // además destildamos cualquier resto
      $(".checkbox_factura").prop("checked", false);
    }
  }
});

function actualizarResumenDesempeno() {
  const tabla = $("#reporte_tabla").DataTable();
  const data = tabla.rows().data().toArray();

  let entregados = 0;
  let noEntregados = 0;

  data.forEach((row) => {
    if (
      parseInt(row.Entregado) === 1 ||
      row.Estado === "Entregado al Cliente"
    ) {
      entregados++;
    } else {
      noEntregados++;
    }
  });

  const total = entregados + noEntregados;
  const desempeno =
    total > 0 ? ((entregados / total) * 100).toFixed(2) : "0.00";

  $("#resumen_entregados").text(entregados);
  $("#resumen_no_entregados").text(noEntregados);
  $("#resumen_desempeno_valor").text(desempeno + "%");

  let color = "bg-danger";

  if (parseFloat(desempeno) >= 90) {
    color = "bg-success";
  } else if (parseFloat(desempeno) >= 75) {
    color = "bg-warning text-dark";
  }

  $("#badge_resumen_desempeno")
    .removeClass("bg-success bg-warning bg-danger bg-secondary text-dark")
    .addClass(color);
}

//TOTALES
function actualizarTotales() {
  const tabla = $("#reporte_tabla").DataTable();
  const data = tabla.rows().data().toArray();

  let totalServicios = data.length;
  let totalConIVA = 0;
  let totalCobranza = 0;

  const tarifasContadas = {}; // {1: 3, 2: 5, ...}

  data.forEach((row) => {
    const id = parseInt(row.TarifaID);
    const precio = parseFloat(row.Precio || 0);
    const cobrar = parseFloat(row.CobrarEnvio || 0);
    totalCobranza += cobrar;

    totalConIVA += precio;

    if (!tarifasContadas[id]) {
      tarifasContadas[id] = 1;
    } else {
      tarifasContadas[id]++;
    }
  });

  const subtotal = totalConIVA + totalCobranza;
  // const iva = totalConIVA + totalCobranza - subtotal;

  const formatoARS = new Intl.NumberFormat("es-AR", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

  // Construir HTML dinámico para desglose de tarifas
  let htmlTarifas = "";
  Object.keys(tarifasContadas)
    .sort((a, b) => a - b)
    .forEach((id) => {
      const nombre =
        data.find((r) => parseInt(r.TarifaID) === parseInt(id))?.NombreTarifa ||
        `Tarifa ${id}`;
      htmlTarifas += `<small class="text-muted d-block">${nombre}: ${tarifasContadas[id]}</small>`;
    });

  $("#total_servicios").html(`${totalServicios}<br>${htmlTarifas}`);
  $("#total_cobranza").html(`$ ${formatoARS.format(totalCobranza)}`);
  $("#total_servicios_pesos").html(`${formatoARS.format(totalConIVA)}`);
  $("#subtotal_precio").text(`$ ${formatoARS.format(subtotal)}`);
  // $("#iva_precio").text(`$ ${formatoARS.format(iva)}`);
  $("#total_final").text(
    `Total Rendición: $ ${formatoARS.format(totalConIVA + totalCobranza)}`,
  );
}
//FUNCION CUADRO RESUMEN

function construirResumenPorFecha() {
  const $thead = $("#tabla_resumen_fecha thead");
  $thead.empty(); // para asegurarse

  const tabla = $("#reporte_tabla").DataTable();
  const data = tabla.rows().data().toArray();

  const resumen = {}; // { fecha: {TarifaID: cantidad, ...} }
  const tarifasUsadas = new Set();
  const nombresTarifas = {};

  data.forEach((row) => {
    const tid = parseInt(row.TarifaID);
    if (!nombresTarifas[tid]) nombresTarifas[tid] = row.NombreTarifa;
  });

  data.forEach((row) => {
    const fecha = row.Fecha;
    const tarifa = parseInt(row.TarifaID);

    tarifasUsadas.add(tarifa);
    if (!resumen[fecha]) resumen[fecha] = {};
    if (!resumen[fecha][tarifa]) resumen[fecha][tarifa] = 1;
    else resumen[fecha][tarifa]++;
  });

  const columnasTarifa = Array.from(tarifasUsadas).sort((a, b) => a - b);

  // Construcción de encabezado
  $thead.html(
    "<tr><th>Fecha</th>" +
      columnasTarifa
        .map((t) => `<th>${nombresTarifas[t] || "Tarifa " + t}</th>`)
        .join("") +
      "</tr>",
  );
  // Cuerpo de tabla
  const $tbody = $("#tabla_resumen_fecha tbody");
  $tbody.empty();

  Object.keys(resumen)
    .sort()
    .forEach((fecha) => {
      const fila = resumen[fecha];
      let htmlFila = `<tr><td><b>${fecha
        .split("-")
        .reverse()
        .join("/")}</b></td>`;
      columnasTarifa.forEach((id) => {
        htmlFila += `<td>${fila[id] || 0}</td>`;
      });
      htmlFila += "</tr>";
      $tbody.append(htmlFila);
    });
}

function marcarDuplicados() {
  const codigos = {};
  $(".codigo-seguimiento").each(function (i, el) {
    const codigo = $(el).data("codigo");
    if (!codigos[codigo]) {
      codigos[codigo] = [];
    }
    codigos[codigo].push(el);
  });

  Object.values(codigos).forEach((elementos) => {
    if (elementos.length > 1) {
      elementos.forEach((el) => {
        $(el).append(" <span class='text-warning'>⚠️</span>");
      });
    }
  });
}
function formatearFechaDMY(fechaStr) {
  const s = String(fechaStr || "").slice(0, 10);
  if (!s || s === "0000-00-00" || s.startsWith("0000")) return "—";
  const partes = s.split("-");
  if (partes.length !== 3 || partes[0].length !== 4) return "—";
  return `${partes[2]}/${partes[1]}/${partes[0]}`;
}
// Igual pero con separador punto (para las celdas de fecha de las tablas).
function fechaDMYpunto(fechaStr) {
  const f = formatearFechaDMY(fechaStr);
  return f === "—" ? "—" : f.replace(/\//g, ".");
}
// report(): pinta el encabezado del informe YA (no depende del modal) y arma la
// tabla recien cuando el modal esta visible (dentro de un modal display:none
// DataTables no puede calcular anchos y tiraba error la 1ra vez).
function report(a, b, c, d, f) {
  // --- encabezado, sincronico ---
  $("#report_fechaS").html(formatearFechaDMY(c));
  if (f === 1) {
    $("#report_status").html("Controlado").removeClass("bg-danger").addClass("bg-success");
  } else {
    $("#report_status").html("No Controlado").removeClass("bg-success").addClass("bg-danger");
  }
  $("#reporte_header").html($("#desempeno_header").html());
  $("#report_name").html(
    ($("#name_desempeno").val() || "").replace(/(?:^|\s)\S/g, (ch) => ch.toUpperCase()),
  );
  $("#report_id").html(a);
  $("#report_fecha").html(c);
  $("#report_recorrido").html(d);

  // --- tabla, cuando el modal ya esta visible ---
  const $m = $("#full-width-modal");
  $m.off("shown.bs.modal.rep").one("shown.bs.modal.rep", function () {
    _reportBody(a, b, c, d, f);
  });
  if ($m.hasClass("show")) {
    $m.off("shown.bs.modal.rep");
    _reportBody(a, b, c, d, f);
  } else {
    $m.modal("show");
    // fallback: si por algun motivo shown.bs.modal no dispara
    setTimeout(function () {
      if (!$.fn.DataTable.isDataTable("#reporte_tabla")) {
        $m.off("shown.bs.modal.rep");
        _reportBody(a, b, c, d, f);
      }
    }, 600);
  }
}

function _reportBody(a, b, c, d, f) {
  if ($.fn.DataTable.isDataTable("#reporte_tabla")) {
    $("#reporte_tabla").DataTable().clear().destroy();
  }
  var datatable = $("#reporte_tabla").DataTable({
    paging: false,
    autoWidth: false,
    // pageLength: 17,
    searching: true,
    ajax: {
      url: "Procesos/php/funciones.php",
      data: { Reporte: 1, NOrden: a, id: b, controlado: f },
      processing: true,
      type: "post",
    },
    // drawCallback: function () {
    //   marcarDuplicados(); // <-- se asegura que se ejecute cada vez que se dibuje
    // },
    initComplete: function (settings, json) {
      if (json && json.error) {
        Swal.fire({ icon: "warning", title: "Informe", text: json.error });
      }
      actualizarTotales();
      construirResumenPorFecha();
      actualizarResumenDesempeno();

      const registros = json.data || [];
      const hayPendientes = registros.some(
        (row) => parseInt(row.Rendido) === 0,
      );

      if (!hayPendientes) {
        $("#generar_liquidacion").hide();
        $(".editar-tarifa").hide();
      } else {
        $("#generar_liquidacion").show();
      }
    },
    columns: [
      {
        data: "Fecha",
        render: function (data, type, row) {
          var Fecha = fechaDMYpunto(row.Fecha);
          return `<td><b> ${Fecha}</b></br></td>`;
        },
      },
      { data: "RazonSocial" },
      {
        data: "ClienteDestino",
        render: function (data, type, row) {
          return `<td><b> ${row.ClienteDestino}</b></br>${row.DomicilioDestino} ${row.LocalidadDestino}</td></td>`;
        },
      },
      {
        data: "CodigoSeguimiento",
        render: function (data, type, row, meta) {
          const codigo = (data || "").toUpperCase().replace(/\s+/g, "").trim();
          return `<span class="codigo-seguimiento" data-codigo="${codigo}">${codigo}</span>`;
        },
      },
      {
        data: "Estado",
        render: function (data, type, row) {
          if (row.Estado == "Entregado al Cliente") {
            var badge = `<span class="badge bg-success">Entregado al Cliente</span>`;
          } else if (row.Estado == "No se pudo entregar") {
            badge = `<span class="badge bg-danger text-white">No se Pudo entregar</span>`;
          } else {
            badge = `<span class="badge bg-warning text-white">${row.Estado}</span>`;
          }

          if (row.Rendido == 0) {
            return (
              badge +
              `<br>` +
              `<span class="badge border border-danger text-danger bg-white mt-1">No Liquidada</span>`
            );
          } else {
            return (
              badge +
              `<br>` +
              `<span class="badge border border-success text-success bg-white mt-1">Liquidada</span>`
            );
          }
        },
      },
      {
        data: "infoABM",
        render: function (data, type, row) {
          let badge = "";
          switch (parseInt(row.TarifaID)) {
            case 1:
              badge = `<span class="badge bg-success text-white">${row.NombreTarifa}</span>`;
              break;
            case 2:
              badge = `<span class="badge bg-warning text-white">${row.NombreTarifa}</span>`;
              break;
            case 3:
              badge = `<span class="badge bg-primary text-white">${row.NombreTarifa}</span>`;
              break;
            case 4:
              badge = `<span class="badge bg-danger text-white">${row.NombreTarifa}</span>`;
              break;
            default:
              badge = `<span class="badge bg-secondary text-white">Tarifa ${row.NombreTarifa}</span>`;
          }

          return `${badge}<br><small>${parseFloat(row.Kilometros).toFixed(
            2,
          )} km</small><br>${row.infoABM}`;
        },
      },
      {
        data: "Precio",
        className: "editable-precio text-center",
        render: function (data, type, row) {
          let precio = isNaN(parseFloat(data)) ? 0 : parseFloat(data);
          let obs = row.ObservacionManual ? row.ObservacionManual : "";
          let cobrar = isNaN(parseFloat(row.CobrarEnvio))
            ? 0
            : parseFloat(row.CobrarEnvio);

          let modificacionHTML = "";
          if (
            row.UsuarioModifico ||
            row.FechaModificacion ||
            row.PrecioAnterior
          ) {
            modificacionHTML = `
        <div class="mt-1">
          <span class="badge bg-warning text-dark">Modificado</span>
        </div>
        <small class="text-warning d-block">
          ${row.UsuarioModifico ? "Por: " + row.UsuarioModifico : ""}
          ${row.FechaModificacion ? "<br>Fecha: " + row.FechaModificacion : ""}
          ${
            row.PrecioAnterior &&
            parseFloat(row.PrecioAnterior) != parseFloat(row.Precio)
              ? "<br>Antes: $" + parseFloat(row.PrecioAnterior).toFixed(2)
              : ""
          }
        </small>
      `;
          }

          return `
      <span>$${precio.toFixed(2)}</span>
      ${
        cobrar > 0
          ? `<div class="text-primary"><small>+ Cobranza: $${cobrar.toFixed(2)}</small></div>`
          : ""
      }
      ${obs ? `<br><small class="text-muted">${obs}</small>` : ""}
      ${modificacionHTML}
    `;
        },
      },
      {
        data: null,
        className: "text-center accion-editar",
        render: function (data, type, row) {
          let html = "";

          if (parseInt(window.USUARIO_NIVEL || 0) === 1) {
            html += `
            <i class="mdi mdi-chart-line analizar-servicio me-2"
              data-id="${row.CodigoSeguimiento}"
              style="cursor:pointer; color:#0dcaf0; font-size:18px;"
              title="Analizar venta / costo"></i>
          `;
          }

          html += `
            <i class="mdi mdi-pencil editar-tarifa me-2" 
              data-id="${row.CodigoSeguimiento}" 
              style="cursor:pointer; color:goldenrod; font-size:18px;" 
              title="Editar tarifa"></i>
          `;

          // Solo permitir NO PAGAR y eliminar antes de generar la rendición
          if (parseInt(row.Rendido) === 0) {
            html += `
        <i class="mdi mdi-cash-remove no-pagar-tarifa me-2" 
          data-id="${row.CodigoSeguimiento}" 
          style="cursor:pointer; color:crimson; font-size:18px;" 
          title="Marcar como NO PAGAR"></i>

        <i class="mdi mdi-trash-can eliminar-renglon me-2" 
          data-id="${row.CodigoSeguimiento}" 
          style="cursor:pointer; color:red; font-size:18px;" 
          title="Eliminar de esta rendición"></i>
      `;
          }

          return html;
        },
      },
    ],
    drawCallback: function () {
      marcarDuplicados();
      actualizarResumenDesempeno();
      const tabla = $("#reporte_tabla").DataTable();

      tabla.rows().every(function () {
        const row = this.data();
        const $tr = $(this.node());

        if (row.UsuarioModifico && row.FechaModificacion) {
          $tr.addClass("table-warning");
        }
      });
    },
  });
}
//BOTON NO PAGAR
$("#reporte_tabla tbody").on("click", ".no-pagar-tarifa", function () {
  const tabla = $("#reporte_tabla").DataTable();
  const fila = tabla.row($(this).parents("tr"));
  const row = fila.data();

  const usuarioControl = $("#desempeno_header").text().trim(); // o cualquier otro lugar

  row.Precio = 0;
  row.ObservacionManual = `SIN TARIFA - ${usuarioControl}`;
  row.ModificadoManualmente = true;

  fila.node().classList.add("table-warning");
  fila.data(row).invalidate();

  actualizarTotales();
});

//ELEIMINAR PROVISORIAMENT SOLO EN EL FRONT
$("#reporte_tabla tbody").on("click", ".eliminar-renglon", function () {
  const tabla = $("#reporte_tabla").DataTable();
  const fila = tabla.row($(this).parents("tr"));
  const row = fila.data();

  Swal.fire({
    title: "¿Eliminar este envío?",
    html: `
    <b>Código:</b> ${row.CodigoSeguimiento}<br>
    <small class="text-muted">Este envío será excluido de la rendición actual pero no se eliminará de la base de datos.</small>
  `,
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "Sí, eliminar",
    cancelButtonText: "Cancelar",
  }).then((result) => {
    if (result.isConfirmed) {
      fila.remove().draw(); // elimina visualmente la fila
      actualizarTotales(); // recalcula totales abajo
      actualizarResumenDesempeno();
      marcarDuplicados();
      construirResumenPorFecha();
    }
  });
});

$("#reporte_tabla tbody").on(
  "click",
  ".editar-tarifa, .guardar-tarifa",
  function () {
    const tabla = $("#reporte_tabla").DataTable();
    const fila = tabla.row($(this).parents("tr"));
    const row = fila.data();
    const $tr = $(this).closest("tr");
    const $tdPrecio = $tr.find("td.editable-precio");
    const $tdAccion = $tr.find("td.accion-editar");

    if ($(this).hasClass("editar-tarifa")) {
      const obsActual = row.ObservacionManual || "";

      $tdPrecio.html(`
        <input type="number" class="form-control form-control-sm input-precio" 
               value="${parseFloat(row.Precio || 0).toFixed(2)}" 
               step="0.01" 
               style="width: 90px; font-size: 11px;" />
        <textarea class="form-control form-control-sm mt-1 input-observacion"
                  rows="1"
                  style="font-size:11px;"
                  placeholder="Observaciones...">${obsActual}</textarea>
      `);

      $tdAccion.html(`
        <i class="mdi mdi-content-save guardar-tarifa" 
           style="cursor:pointer; color:green; font-size:18px;"
           title="Guardar"></i>
      `);

      return;
    }

    if ($(this).hasClass("guardar-tarifa")) {
      const nuevoPrecio = parseFloat($tr.find(".input-precio").val());
      const nuevaObs = $tr.find(".input-observacion").val().trim();

      if (isNaN(nuevoPrecio)) {
        Swal.fire("Atención", "Ingresá un precio válido", "warning");
        return;
      }

      const precioOriginal = parseFloat(row.Precio || 0).toFixed(2);
      const precioNuevo = parseFloat(nuevoPrecio).toFixed(2);
      const obsOriginal = (row.ObservacionManual || "").trim();

      const hayCambio =
        precioOriginal !== precioNuevo || obsOriginal !== nuevaObs;

      if (!hayCambio) {
        restaurarFilaPrecio(row, $tdPrecio, $tdAccion);
        return;
      }

      row.Precio = parseFloat(precioNuevo);
      row.ObservacionManual = nuevaObs;
      row.ModificadoManualmente = true;

      console.log("row.idExternoRendicion:", row.idExternoRendicion);
      console.log("row completo:", row);

      // SI EXISTE EN EXTERNOS_RENDICION => GUARDAR EN BD
      if (parseInt(row.idExternoRendicion || 0) > 0) {
        $.ajax({
          url: "Procesos/php/funciones.php",
          type: "post",
          dataType: "json",
          data: {
            ModificarTarifaRendicion: 1,
            idExternoRendicion: row.idExternoRendicion,
            CodigoSeguimiento: row.CodigoSeguimiento,
            idRendicion: $("#report_id").text().trim(),
            TarifaID: row.TarifaID,
            Precio: row.Precio,
            Observacion: row.ObservacionManual,
          },
          beforeSend: function () {
            console.log("Enviando AJAX ModificarTarifaRendicion", {
              idExternoRendicion: row.idExternoRendicion,
              CodigoSeguimiento: row.CodigoSeguimiento,
              idRendicion: $("#report_id").text().trim(),
              TarifaID: row.TarifaID,
              Precio: row.Precio,
              Observacion: row.ObservacionManual,
            });
          },
          success: function (resp) {
            console.log("Respuesta AJAX:", resp);

            if (resp.success == 1) {
              fila.node().classList.add("table-warning");
              fila.data(row).invalidate();

              restaurarFilaPrecio(row, $tdPrecio, $tdAccion);
              actualizarTotales();
              construirResumenPorFecha();

              toast("success", "Tarifa actualizada", "La modificación se guardó correctamente.");
            } else {
              toast("error", "Error", resp.msg || "No se pudo guardar la modificación.");
            }
          },
          error: function (xhr, status, error) {
            console.log("Error AJAX:", xhr.responseText, status, error);

            toast("error", "Error", "Falló la comunicación con el servidor.");
          },
        });
      } else {
        fila.node().classList.add("table-warning");
        fila.data(row).invalidate();

        restaurarFilaPrecio(row, $tdPrecio, $tdAccion);
        actualizarTotales();
        construirResumenPorFecha();
      }
    }
  },
);

$("#generar_liquidacion").click(function () {
  var tabla = $("#reporte_tabla").DataTable();
  var datos = tabla.rows().data().toArray();
  var nrendicion = $("#report_id").html();
  var id_externo = $("#id_desempeno").val();
  var observaciones = $("#observaciones_rendicion").val().trim();
  var datosFinales = datos.map(function (row) {
    var input = $(`input[data-codigo='${row.CodigoSeguimiento}']`);

    if (input.length > 0) {
      row.Precio = parseFloat(input.val());
      row.ModificadoManualmente = true;
    }

    // ObservacionManual ya está en row porque se guardó en el click del ícono
    row.ObservacionManual = row.ObservacionManual || "";

    return row;
  });

  console.log(datosFinales);

  // Calculamos totales
  var totalServicios = datosFinales.length;
  var totalImporte = datosFinales.reduce(
    (acum, row) =>
      acum + (parseFloat(row.Precio || 0) + parseFloat(row.CobrarEnvio || 0)),
    0,
  );

  const formatoARS = new Intl.NumberFormat("es-AR", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

  // Confirmación visual
  Swal.fire({
    title: "¿Confirmar Rendición?",
    html: `
      <b>Se rendirán ${totalServicios} servicios</b><br>
      <b>Total:</b> $ ${formatoARS.format(totalImporte)}
    `,
    icon: "question",
    showCancelButton: true,
    confirmButtonText: "Confirmar",
    cancelButtonText: "Cancelar",
  }).then((result) => {
    if (result.isConfirmed) {
      $.ajax({
        url: "Procesos/php/funciones.php",
        method: "POST",
        contentType: "application/json",
        data: JSON.stringify({
          Rendicion: 1,
          rendicion: datosFinales,
          nrendicion: nrendicion,
          id_externo: id_externo,
          Observaciones: observaciones,
          Total_rendicion: totalImporte,
        }),
        success: function (r) {
          Swal.fire("Rendición generada", "", "success");
          $("#full-width-modal").modal("hide");
          var datatable = $("#desempeno_tabla").DataTable();
          datatable.ajax.reload();
        },
        error: function () {
          Swal.fire("Error", "No se pudo guardar la rendición", "error");
        },
      });
    }
  });
});
function monedaARS(v) {
  v = parseFloat(v || 0);
  return (
    "$ " +
    v.toLocaleString("es-AR", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })
  );
}

function porcentaje(v) {
  if (v === null || v === undefined || isNaN(v)) return "—";
  return (
    parseFloat(v).toLocaleString("es-AR", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    }) + "%"
  );
}

$("#reporte_tabla tbody").on("click", ".analizar-servicio", function () {
  const tabla = $("#reporte_tabla").DataTable();
  const fila = tabla.row($(this).parents("tr"));
  const row = fila.data();

  if (!row || !row.CodigoSeguimiento) {
    Swal.fire("Atención", "No se pudo identificar el servicio.", "warning");
    return;
  }

  $.ajax({
    url: "Procesos/php/funciones.php",
    type: "POST",
    dataType: "json",
    data: {
      AnalizarServicioRendicion: 1,
      CodigoSeguimiento: row.CodigoSeguimiento,
      idRendicion: $("#report_id").text().trim(),
    },
    success: function (resp) {
      if (!resp || resp.success != 1) {
        Swal.fire(
          "Error",
          resp.msg || "No se pudo analizar el servicio.",
          "error",
        );
        return;
      }

      const d = resp.data || {};
      const claseResultado =
        parseFloat(d.Resultado || 0) >= 0 ? "text-success" : "text-danger";

      Swal.fire({
        title: "Análisis del servicio",
        width: 760,
        html: `
          <div class="text-start" style="font-size:12px;">
            <div class="mb-2">
              <span class="badge bg-dark">${d.CodigoSeguimiento || "-"}</span>
              <span class="badge bg-secondary">${d.OrigenCobrado || "-"}</span>
              ${
                d.SurrenderNumbers
                  ? `<span class="badge bg-danger">C.O.D. Surrender ${d.SurrenderNumbers}</span>`
                  : ""
              }
            </div>

            <div class="border rounded p-2 mb-2">
              <div><strong>Cliente:</strong> ${d.RazonSocial || "-"}</div>
              <div><strong>Destino:</strong> ${d.ClienteDestino || "-"} - ${d.DomicilioDestino || ""} ${d.LocalidadDestino || ""}</div>
              <div><strong>Recorrido:</strong> ${d.Recorrido || "-"} | <strong>Orden:</strong> ${d.NumerodeOrden || "-"}</div>
              <div><strong>Fecha servicio:</strong> ${d.FechaServicio || "-"}</div>
            </div>

            <div class="row g-2">
              <div class="col-md-6">
                <div class="border rounded p-2 h-100">
                  <h6 class="mb-2">Venta / ingreso</h6>
                  <div class="d-flex justify-content-between">
                    <span>Venta neta facturable</span>
                    <strong>${monedaARS(d.VentaNetaFacturable)}</strong>
                  </div>
                  <div class="d-flex justify-content-between">
                    <span>C.O.D. no facturado</span>
                    <strong class="text-danger">${monedaARS(d.COD_NotInvoice)}</strong>
                  </div>
                  <hr class="my-1">
                  <div class="d-flex justify-content-between">
                    <span>Ingreso operativo</span>
                    <strong>${monedaARS(d.IngresoOperativo)}</strong>
                  </div>
                </div>
              </div>

              <div class="col-md-6">
                <div class="border rounded p-2 h-100">
                  <h6 class="mb-2">Costo externo</h6>
                  <div class="d-flex justify-content-between">
                    <span>Tarifa externa</span>
                    <strong>${monedaARS(d.PrecioPagado)}</strong>
                  </div>
                  <div class="d-flex justify-content-between">
                    <span>C.O.D. externo</span>
                    <strong class="text-info">${monedaARS(d.CobranzaIntegrada)}</strong>
                  </div>
                  <div><small class="text-muted">${d.NombreTarifa || ""} / ${d.TipoLiquidacion || ""}</small></div>
                  <hr class="my-1">
                  <div class="d-flex justify-content-between">
                    <span>Total costo</span>
                    <strong>${monedaARS(d.CostoExterno)}</strong>
                  </div>
                </div>
              </div>
            </div>

            <div class="border rounded p-2 mt-2">
              <div class="d-flex justify-content-between">
                <span><strong>Resultado</strong></span>
                <strong class="${claseResultado}">${monedaARS(d.Resultado)}</strong>
              </div>
              <div class="d-flex justify-content-between">
                <span><strong>Rentabilidad</strong></span>
                <strong class="${claseResultado}">${porcentaje(d.Rentabilidad)}</strong>
              </div>
            </div>
          </div>
        `,
        confirmButtonText: "Cerrar",
      });
    },
    error: function (xhr) {
      console.log(xhr.responseText);
      Swal.fire("Error", "Falló la comunicación con el servidor.", "error");
    },
  });
});
// Cargar tipos de comprobante
function cargarTiposComprobante() {
  $.post(
    "Procesos/php/funciones.php",
    { TiposComprobante: 1 },
    function (respuesta) {
      const tipos = JSON.parse(respuesta);
      const $select = $("#tipo_comprobante");
      $select.empty().append('<option value="">Seleccione...</option>');
      tipos.forEach((t) => {
        $select.append(`<option value="${t.Codigo}">${t.Descripcion}</option>`);
      });
    },
  );
}

function _num(v) {
  if (v === null || v === undefined) return 0;
  // Convert to string and remove currency/symbols except digits, dot, comma, minus
  let s = String(v)
    .trim()
    .replace(/[^0-9.,-]/g, "");
  if (s === "") return 0;

  const hasComma = s.indexOf(",") !== -1;
  const hasDot = s.indexOf(".") !== -1;

  // Decide decimal separator: if both exist, the rightmost of them is the decimal
  let decimalSep = null;
  if (hasComma && hasDot) {
    decimalSep = s.lastIndexOf(",") > s.lastIndexOf(".") ? "," : ".";
  } else if (hasComma) {
    decimalSep = ",";
  } else if (hasDot) {
    decimalSep = ".";
  }

  if (decimalSep) {
    // Remove thousands (the other separator), normalize decimal to '.'
    const thousands = decimalSep === "," ? /\./g : /,/g;
    s = s.replace(thousands, "");
    s = s.replace(decimalSep, ".");
  }

  // If only digits (posible centavos), keep heuristic: values >= 10000 are likely cents
  if (/^[0-9]+$/.test(s)) {
    let nInt = parseInt(s, 10);
    if (!isNaN(nInt) && nInt >= 10000) {
      return nInt / 100; // centavos -> pesos
    }
    return nInt;
  }

  const n = parseFloat(s);
  return isNaN(n) ? 0 : n;
}

$(document).on("change", ".checkbox_factura", function () {
  let total = 0;

  // Si los checkboxes están en la tabla de desempeño (listado de órdenes),
  // usamos el total por orden que viene en data-total (Costo_rendicion) y data-cobranza
  const $closestTable = $(this).closest("table");
  const tableId = $closestTable.attr("id");

  if (tableId === "desempeno_tabla") {
    $(".checkbox_factura:checked").each(function () {
      const t = _num($(this).data("total"));
      const c = _num($(this).data("cobranza"));
      total += t + c;
    });
  } else if (tableId === "reporte_tabla") {
    // Si los checkboxes estuvieran dentro del detalle (reporte_tabla),
    // sumamos Precio + CobrarEnvio de cada fila seleccionada
    const tabla = $("#reporte_tabla").DataTable();
    $(".checkbox_factura:checked").each(function () {
      const tr = $(this).closest("tr");
      const row = tabla.row(tr).data() || {};
      total += _num(row.Precio) + _num(row.CobrarEnvio);
    });
  } else {
    // Fallback: si no podemos determinar, sumamos por data-total
    $(".checkbox_factura:checked").each(function () {
      total += _num($(this).data("total"));
    });
  }

  if ($(".checkbox_factura:checked").length > 0) {
    $("#formulario_factura").removeClass("d-none");
    $("#importe_factura").val(total.toFixed(2));
  } else {
    $("#formulario_factura").addClass("d-none");
    $("#importe_factura").val("");
  }

  const seleccionados = $(".checkbox_factura:checked").length;
  if (seleccionados > 0) {
    $("#formulario_factura").removeClass("d-none");
    $("#importe_factura").val(total.toFixed(2));
    prellenarImportesFactura();
  } else {
    $("#formulario_factura").addClass("d-none");
    $("#importe_factura").val("");
  }
});

// Al abrir el modal de desempeño, de entrada oculto el bloque hasta que cargue la tabla
$("#desempeno_modal").on("show.bs.modal", function () {
  $("#bloque_factura").addClass("d-none");
  $("#formulario_factura").addClass("d-none");
  $("#importe_factura").val("");
});

// Llamamos a cargar tipos al mostrar el modal
$("#desempeno_modal").on("shown.bs.modal", function () {
  cargarTiposComprobante();
  cargarProveedoresExterno();
});

$("#confirmar_factura").click(function () {
  const ordenes = []; // acumulamos los checkboxes
  $(".checkbox_factura:checked").each(function () {
    ordenes.push($(this).data("orden"));
  });
  // Punto de venta: 5 dígitos como en la factura (ej. 00001). Antes el campo cortaba a 4 (Asana, Agustina 20/11).
  const pv = String($("#numero_control").val() || "").replace(/\D/g, "");
  const numeroControl = pv ? pv.padStart(5, "0") : "";
  const numeroFactura = $("#numero_factura").val().padStart(12, "0");
  const tipoComprobante = $("#tipo_comprobante").val();
  const importe = parseFloat($("#importe_factura").val());
  const fecha = $("#fecha_factura").val(); // formato yyyy-mm-dd

  if (!fecha) {
    Swal.fire("Falta la fecha", "Ingresá la fecha de la factura", "error");
    return;
  }
  if (ordenes.length === 0) {
    Swal.fire("Atención", "Seleccioná al menos una orden", "warning");
    return;
  }

  if (!numeroFactura || !numeroControl || !tipoComprobante) {
    Swal.fire("Faltan datos", "Completá todos los campos", "error");
    return;
  }

  const idProveedor = $("#proveedor_factura").val() || "";
  const imp = importesFactura();
  if (idProveedor && !(imp.total > 0)) {
    Swal.fire("Falta el importe", "Completá los importes de la factura.", "error");
    return;
  }

  // Enviar los datos por AJAX
  $.ajax({
    url: "Procesos/php/funciones.php",
    type: "POST",
    data: {
      ConfirmarFactura: 1,
      Ordenes: ordenes,
      NumeroControl: numeroControl,
      NumeroFactura: numeroFactura,
      TipoComprobante: tipoComprobante,
      Importe: importe,
      FechaControl: fecha,
      idProveedor: idProveedor,
      idUsuario: $("#id_desempeno").val(),
      Neto: imp.neto,
      Iva: imp.iva,
      Exento: imp.exento,
      Total: imp.total,
    },
    dataType: "json",
    success: function (resp) {
      if (!resp || resp.success != 1) {
        Swal.fire("No se registró la factura", (resp && resp.msg) || "Error al registrar", "error");
        return;
      }
      let texto = "Factura registrada en la liquidación.";
      const p = resp.proveedores;
      if (p && p.registrada) {
        texto += " También quedó cargada en Proveedores (asiento N° " + p.asiento + ").";
      } else if (p && p.aviso) {
        texto += " " + p.aviso;
      } else if (!p) {
        texto += " No se cargó en Proveedores (no elegiste proveedor).";
      }
      if (p && p.registrada && p.aviso) texto += " " + p.aviso;
      Swal.fire("Listo", texto, "success");
      $("#bloque_factura").addClass("d-none");
      $(".checkbox_factura").prop("checked", false);
      $("#formulario_factura").addClass("d-none");
    },
    error: function () {
      Swal.fire("Error", "No se pudo registrar la factura", "error");
    },
  });
});


/* ============================================================
   FACTURA DEL EXTERNO -> PROVEEDORES (21/11/2026, Asana Agustina)
   Al confirmar, la factura se registra también en Proveedores (cta. cte., IVA Compras
   y asiento). El proveedor que factura se sugiere (vínculo guardado o DNI en el CUIT)
   y se puede cambiar: no siempre es el mismo repartidor.
============================================================ */
function esTipoC() {
  const txt = $("#tipo_comprobante option:selected").text() || "";
  return /\sC$/.test(txt.trim());
}

function importesFactura() {
  const n = (id) => Math.round((parseFloat($(id).val()) || 0) * 100) / 100;
  const neto = esTipoC() ? 0 : n("#fact_neto");
  const iva = esTipoC() ? 0 : n("#fact_iva");
  const exento = n("#fact_exento");
  return { neto, iva, exento, total: Math.round((neto + iva + exento) * 100) / 100 };
}

function refrescarTotalFactura() {
  $("#fact_total").val(importesFactura().total.toFixed(2));
}

function ajustarCamposPorTipo() {
  const c = esTipoC();
  $(".fact-discrimina").toggle(!c);
  $(".fact-solo-c").toggle(c);
  refrescarTotalFactura();
}

function prellenarImportesFactura() {
  const total = parseFloat($("#importe_factura").val()) || 0;
  if (esTipoC()) {
    $("#fact_neto, #fact_iva").val("");
    $("#fact_exento").val(total.toFixed(2));
  } else {
    // Lo liquidado ya incluye IVA (las tarifas de externos son finales): el neto sale de
    // dividir por 1,21 y el IVA es la diferencia, así Neto + IVA da justo el total liquidado.
    // Antes se tomaba el total como neto y se le sumaba el 21% (caso Valverde, Asana 27/11).
    const neto = Math.round((total / 1.21) * 100) / 100;
    $("#fact_neto").val(neto.toFixed(2));
    $("#fact_iva").val((Math.round((total - neto) * 100) / 100).toFixed(2));
    $("#fact_exento").val("");
  }
  ajustarCamposPorTipo();
}

$(document).on("change", "#tipo_comprobante", prellenarImportesFactura);
$(document).on("input", "#fact_exento, #fact_iva", refrescarTotalFactura);
$(document).on("input", "#fact_neto", function () {
  $("#fact_iva").val(((parseFloat($(this).val()) || 0) * 0.21).toFixed(2));
  refrescarTotalFactura();
});

function cargarProveedoresExterno() {
  const $sel = $("#proveedor_factura");
  $sel.html('<option value="">Cargando...</option>');
  $("#proveedor_factura_ayuda").text("");
  $.post(
    "Procesos/php/funciones.php",
    { ProveedoresExterno: 1, idUsuario: $("#id_desempeno").val() },
    function (r) {
      let html = '<option value="">— No cargar en Proveedores —</option>';
      (r.proveedores || []).forEach(function (p) {
        const cuit = p.Cuit ? " (" + p.Cuit + ")" : "";
        html += `<option value="${p.id}">${$("<div>").text(p.RazonSocial + cuit).html()}</option>`;
      });
      $sel.html(html);
      if (r.sugerido) {
        $sel.val(String(r.sugerido.id));
        $("#proveedor_factura_ayuda").text(
          r.sugerido.origen === "vinculado"
            ? "Es el proveedor que usaste la última vez para este repartidor."
            : "Sugerido porque su CUIT tiene el DNI del repartidor. Cambialo si factura otra persona."
        );
      } else {
        $("#proveedor_factura_ayuda").text("No encontré el proveedor de este repartidor: elegilo de la lista.");
      }
    },
    "json"
  );
}

// Indicadores del transportista en el rango elegido: SC, IR, CPS y CPO (mismas fórmulas y semáforo que
// Home → Indicadores), comparados con el total de los externos. Cuentan los servicios ya informados.
function cargarKpiExterno(id, desde, hasta) {
  var $k = $("#kpi_externo").hide().empty();
  var esc = function (t) { return $("<div>").text(t == null ? "" : String(t)).html(); };
  var colores = { verde: ["rgba(10,207,151,.16)", "#08a77a"], amarillo: ["rgba(255,188,0,.18)", "#b98300"], rojo: ["rgba(250,92,124,.16)", "#d93b5c"] };
  var fmt = function (s, v) {
    if (v === null || v === undefined) return "—";
    return s === "CPS" || s === "CPO" ? "$ " + Math.round(v).toLocaleString("es-AR") : v.toLocaleString("es-AR", { maximumFractionDigits: 1 }) + "%";
  };
  var base = { SC: "servicios con resultado", IR: "servicios", CPS: "servicios", CPO: "envíos" };
  var nombres = { SC: "Cumplimiento", IR: "Incidencias", CPS: "Costo por servicio", CPO: "Costo por envío" };
  $.post("Procesos/php/kpi_externo.php", { id: id, Desde: desde, Hasta: hasta }, null, "json").done(function (r) {
    if (!r || !r.ok || !r.servicios) return;
    var cat = r.catalogo || {};
    var html = '<div class="row g-2">';
    ["SC", "IR", "CPS", "CPO"].forEach(function (s) {
      var d = r.externo[s], t = r.todos[s], k = cat[s] || {};
      var c = colores[d.color] || ["var(--ct-tertiary-bg, #f6f7fb)", "inherit"];
      var n = s === "SC" || s === "IR" ? Math.round(d.num / 100) + " de " + Math.round(d.den) : Math.round(d.den);
      var ayuda = (k.Formula || "") + (k.Objetivo ? " · Objetivo: " + k.Objetivo : "");
      html += '<div class="col-6 col-md-3"><div class="border rounded p-2 h-100" title="' + esc(ayuda) + '">' +
        '<div class="small text-muted"><b style="color:#727cf5">' + s + "</b> " + nombres[s] + (k.Objetivo ? " · obj. " + esc(k.Objetivo) : "") + "</div>" +
        '<div><span style="display:inline-block;padding:1px 8px;border-radius:6px;font-weight:700;font-size:1.05rem;background:' + c[0] + ";color:" + c[1] + '">' + fmt(s, d.valor) + "</span></div>" +
        '<div class="small text-muted">' + esc(n) + " " + base[s] + " · externos: " + fmt(s, t.valor) + "</div>" +
        "</div></div>";
    });
    html += '</div><div class="small text-muted mt-1">Sobre ' + r.servicios + " servicios ya informados de las órdenes del rango. " +
      "“Externos” = todos los transportistas externos juntos (" + r.transportistas + ") en el mismo rango, para comparar.</div>";
    $k.html(html).show();
  });
}

// Liquidaciones: facturas de los repartidores externos, por fecha de la factura (Procesos/php/liquidaciones.php).
$("#liquidaciones_modal").on("shown.bs.modal", function () {
  const iso = (d) => d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
  const hoy = new Date();
  if (!$("#liq_desde").val()) $("#liq_desde").val(iso(new Date(hoy.getFullYear(), hoy.getMonth() - 1, 1)));
  if (!$("#liq_hasta").val()) $("#liq_hasta").val(iso(hoy));
  if (!$.fn.DataTable.isDataTable("#liquidaciones_tabla")) cargarLiquidaciones();
});
$("#liq_buscar").on("click", cargarLiquidaciones);

function cargarLiquidaciones() {
  const pesos = (n) => "$ " + Number(n || 0).toLocaleString("es-AR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const esc = (t) => $("<div>").text(t == null ? "" : String(t)).html();
  if ($.fn.DataTable.isDataTable("#liquidaciones_tabla")) $("#liquidaciones_tabla").DataTable().clear().destroy();
  $("#liquidaciones_tabla").DataTable({
    autoWidth: false,
    order: [[0, "desc"]],
    pageLength: 25,
    ajax: { url: "Procesos/php/liquidaciones.php", type: "post", data: { Desde: $("#liq_desde").val(), Hasta: $("#liq_hasta").val() } },
    columns: [
      { data: "Fecha", render: (d, t) => (t === "display" && d ? d.split("-").reverse().join("/") : d) },
      { data: "Repartidor", render: (d) => esc(d) },
      { data: "Numero", render: (d, t, r) => esc((r.Tipo || "") + " " + d) },
      { data: "CantOrdenes", render: (d, t, r) => '<span title="' + esc(r.Ordenes) + '">' + d + " orden(es)</span>" },
      { data: "Servicios", className: "text-end" },
      { data: "Pagado", className: "text-end", render: (d, t) => (t === "display" ? pesos(d) : d) },
      { data: "Cobranza", className: "text-end", render: (d, t) => (t === "display" ? pesos(d) : d) },
      { data: null, className: "text-end", render: (d, t, r) => { const v = Number(r.Pagado) + Number(r.Cobranza); return t === "display" ? "<b>" + pesos(v) + "</b>" : v; } },
      { data: "Rendido", render: (d, t, r) => (parseInt(d, 10) === 1 ? '<span class="badge bg-success" title="' + esc(r.UsuarioRendido || "") + '">Rendida</span>' : '<span class="badge bg-warning text-dark">Pendiente</span>') },
    ],
    drawCallback: function () {
      const filas = this.api().rows().data().toArray();
      const total = filas.reduce((a, r) => a + Number(r.Pagado) + Number(r.Cobranza), 0);
      $("#liq_total").html(filas.length ? filas.length + " factura(s) · <b>" + pesos(total) + "</b>" : "");
    },
  });
}
