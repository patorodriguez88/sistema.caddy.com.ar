// Datos → Variables (Procesos/php/variables.php): ver y editar los parámetros generales.

function varEsc(t) {
  return $("<div>").text(t == null ? "" : String(t)).html();
}

function varNum(n) {
  return parseFloat(n || 0).toLocaleString("es-AR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

var variables = {};

function cargarVariables() {
  $.post("Procesos/php/variables.php", { accion: "listar" }, null, "json")
    .done(function (r) {
      var $tb = $("#tabla_variables tbody").empty();
      if (!r.ok) {
        $tb.append('<tr><td colspan="5" class="text-danger">' + varEsc(r.error) + "</td></tr>");
        return;
      }
      variables = {};
      r.data.forEach(function (v) {
        variables[v.id] = v;
        $tb.append(
          "<tr>" +
            "<td><b>" + varEsc(v.Nombre) + "</b></td>" +
            '<td class="text-end font-monospace">' + varNum(v.Valor) + "</td>" +
            '<td class="text-muted">' + varEsc(v.Observaciones) + "</td>" +
            '<td class="small text-muted">' + varEsc(v.TimeStamp) + (v.Usuario ? "<br>" + varEsc(v.Usuario) : "") + "</td>" +
            '<td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary btn-editar-variable" data-id="' +
            parseInt(v.id, 10) + '" title="Editar"><i class="mdi mdi-pencil"></i></button></td>' +
          "</tr>",
        );
      });
    })
    .fail(function () {
      Swal.fire({ icon: "error", title: "Error", text: "No se pudieron cargar las variables." });
    });
}

$("#tabla_variables").on("click", ".btn-editar-variable", function () {
  var v = variables[$(this).data("id")];
  if (!v) return;
  $("#var_id").val(v.id);
  $("#var_valor").val(parseFloat(v.Valor));
  $("#var_obs").val(v.Observaciones || "");
  $("#modal_variable_titulo").text(v.Nombre);
  new bootstrap.Modal(document.getElementById("modal_variable")).show();
});

$("#btn_guardar_variable").on("click", function () {
  var $btn = $(this).prop("disabled", true);
  $.post(
    "Procesos/php/variables.php",
    { accion: "guardar", id: $("#var_id").val(), valor: $("#var_valor").val(), observaciones: $("#var_obs").val() },
    null,
    "json",
  )
    .done(function (r) {
      if (!r.ok) {
        Swal.fire({ icon: "warning", title: "No se guardó", text: r.error });
        return;
      }
      bootstrap.Modal.getInstance(document.getElementById("modal_variable")).hide();
      Swal.fire({ icon: "success", title: "Guardado", timer: 1200, showConfirmButton: false });
      cargarVariables();
    })
    .fail(function () {
      Swal.fire({ icon: "error", title: "Error", text: "No se pudo guardar." });
    })
    .always(function () {
      $btn.prop("disabled", false);
    });
});

$(cargarVariables);
