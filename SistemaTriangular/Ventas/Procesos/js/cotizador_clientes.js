// Cotizador de Envíos → campo Cliente: buscador de clientes de la base.
// Elegir uno completa el nombre y su número (cot_idcliente: la cotización queda vinculada al cliente, y así la
// ven el CRM y la ficha). Si no está, se usa el texto escrito como cliente nuevo (sin número).
(function () {
  var API = "Procesos/php/cotizador_envios.php";
  var $in = document.getElementById("cot_cliente");
  var $id = document.getElementById("cot_idcliente");
  var $sug = document.getElementById("cot_cliente_sug");
  var $info = document.getElementById("cot_cliente_info");
  if (!$in || !$id || !$sug) return;
  var t = null, pedido = 0, elegido = "";

  function esc(s) { var d = document.createElement("div"); d.textContent = s == null ? "" : String(s); return d.innerHTML; }

  function mostrarInfo() {
    var nombre = $in.value.trim();
    if ($id.value && nombre === elegido) {
      $info.innerHTML = '<span class="badge bg-success-lighten text-success"><i class="mdi mdi-check-circle"></i> Cliente existente #' + esc($id.value) +
        '</span> <a href="#" id="cot_cliente_quitar" class="text-muted ms-1">cambiar</a>';
    } else if (nombre) {
      $info.innerHTML = '<span class="badge bg-info-lighten text-info"><i class="mdi mdi-account-plus-outline"></i> Cliente nuevo</span>' +
        ' <span class="text-muted">(no está en la base: la cotización queda a este nombre)</span>';
    } else {
      $info.innerHTML = "";
    }
  }

  function cerrar() { $sug.classList.add("d-none"); $sug.innerHTML = ""; }

  function elegir(c) {
    $in.value = c.nombre;
    $id.value = c.id;
    elegido = c.nombre;
    cerrar();
    mostrarInfo();
  }

  function buscar() {
    var q = $in.value.trim();
    if (q.length < 2) { cerrar(); return; }
    var n = ++pedido;
    fetch(API, { method: "POST", headers: { "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8" },
                 body: new URLSearchParams({ action: "clientes", q: q }) })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (n !== pedido) return; // llegó una respuesta vieja
        var lista = (r && r.clientes) || [];
        $sug.innerHTML = lista.map(function (c, i) {
          return '<button type="button" class="list-group-item list-group-item-action py-1" data-i="' + i + '">' +
            "<b>" + esc(c.nombre) + '</b> <small class="text-muted">#' + c.id + (c.cuit ? " · " + esc(c.cuit) : "") +
            (c.ciudad ? " · " + esc(c.ciudad) : "") + "</small></button>";
        }).join("") +
          '<div class="list-group-item py-1 small text-muted"><i class="mdi mdi-account-plus-outline"></i> ¿No está? Seguí escribiendo y queda como <b>cliente nuevo</b>.</div>';
        $sug.classList.remove("d-none");
        $sug.querySelectorAll("[data-i]").forEach(function (b) {
          b.addEventListener("mousedown", function (e) { e.preventDefault(); elegir(lista[+b.dataset.i]); });
        });
      })
      .catch(cerrar);
  }

  $in.addEventListener("input", function () {
    if ($in.value.trim() !== elegido) { $id.value = ""; elegido = ""; } // cambió el texto: ya no es ese cliente
    mostrarInfo();
    clearTimeout(t);
    t = setTimeout(buscar, 250);
  });
  $in.addEventListener("blur", function () { setTimeout(cerrar, 150); });
  $in.addEventListener("keydown", function (e) { if (e.key === "Escape") cerrar(); });
  $info.addEventListener("click", function (e) {
    if (e.target && e.target.id === "cot_cliente_quitar") {
      e.preventDefault();
      $in.value = ""; $id.value = ""; elegido = "";
      mostrarInfo();
      $in.focus();
    }
  });

  // Al abrir una cotización guardada, el cotizador completa nombre e id: reflejarlo en la marca
  setInterval(function () {
    if ($id.value && elegido !== $in.value.trim() && document.activeElement !== $in) { elegido = $in.value.trim(); mostrarInfo(); }
  }, 800);
})();
