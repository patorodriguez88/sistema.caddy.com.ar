<?php require_once __DIR__ . '/../Conexion/sesion.php'; iniciarSesionSistema(); // antes de cualquier HTML ?>
<!DOCTYPE html>
<html lang="es" data-layout="topnav">
<head>
    <meta charset="utf-8" />
    <title>Caddy TMS | Indicadores</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="/SistemaTriangular/images/favicon/favicon-32x32.png" sizes="32x32">
    <script src="../hyper/dist/assets/js/hyper-config.js"></script>
    <link href="../hyper/dist/assets/css/vendor.min.css" rel="stylesheet" type="text/css" />
    <link href="../hyper/dist/assets/css/app.min.css" rel="stylesheet" type="text/css" id="app-style" />
    <link href="../hyper/dist/assets/css/mdi/css/materialdesignicons.min.css" rel="stylesheet" type="text/css" />
    <style>
        /* Tablero de indicadores: una fila por sigla, una columna por período, con semáforo. */
        .kpi-tabla { width: 100%; border-collapse: separate; border-spacing: 0; font-size: .86rem; }
        .kpi-tabla th { font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; color: var(--ct-secondary-color); font-weight: 600; padding: 8px 10px; border-bottom: 1px solid var(--ct-border-color); white-space: nowrap; text-align: right; }
        .kpi-tabla th.izq, .kpi-tabla td.izq { text-align: left; }
        .kpi-tabla td { padding: 6px 10px; border-bottom: 1px solid var(--ct-border-color); text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .kpi-tabla tr.grupo td { background: var(--ct-tertiary-bg, #f6f7fb); font-weight: 700; text-align: left; font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; color: var(--ct-secondary-color); }
        .kpi-sigla { display: inline-block; min-width: 46px; font-weight: 800; padding: 2px 8px; border-radius: 6px; background: rgba(114, 124, 245, .12); color: #727cf5; text-align: center; cursor: help; }
        .kpi-nombre { color: var(--ct-body-color); margin-left: 6px; }
        .kpi-val { display: inline-block; min-width: 64px; padding: 3px 8px; border-radius: 6px; font-weight: 600; }
        .kpi-verde { background: rgba(10, 207, 151, .16); color: #08a77a; }
        .kpi-amarillo { background: rgba(255, 188, 0, .18); color: #b98300; }
        .kpi-rojo { background: rgba(250, 92, 124, .16); color: #d93b5c; }
        .kpi-encurso { opacity: .55; }
        th.kpi-encurso::after { content: " · en curso"; text-transform: none; letter-spacing: 0; }
        .kpi-pend { display: inline-flex; gap: 6px; align-items: center; padding: 6px 10px; border: 1px dashed var(--ct-border-color); border-radius: 10px; margin: 0 8px 8px 0; font-size: .84rem; }
        .kpi-modo .btn { border-radius: 999px; }
        .kpi-sigla-chica { font-size: .72rem; font-weight: 800; padding: 1px 7px; border-radius: 6px; background: rgba(114, 124, 245, .12); color: #727cf5; vertical-align: middle; }
    </style>
</head>
<body>
    <div class="wrapper">
        <?php include "../Menu/head.html"; ?>
        <?php include "../Menu/topnav.html"; ?>
        <div class="content-page">
            <div class="content">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-12">
                            <div class="page-title-box d-flex flex-wrap align-items-center gap-2">
                                <h4 class="page-title me-auto">Indicadores <small class="text-muted fw-normal" id="kpi_calculado"></small></h4>
                                <div class="btn-group kpi-modo" role="group" aria-label="Período">
                                    <button type="button" class="btn btn-sm btn-primary" data-tipo="mes">Mensual</button>
                                    <button type="button" class="btn btn-sm btn-light" data-tipo="semana">Semanal</button>
                                </div>
                                <button type="button" class="btn btn-sm btn-light" id="kpi_refrescar" title="Recalcular ahora"><i class="mdi mdi-refresh"></i></button>
                            </div>
                        </div>
                    </div>

                    <div class="card"><div class="card-body">
                        <p class="text-muted mb-3">Calculados con los datos del sistema. Pasá el mouse por cada sigla para ver qué mide, cómo se calcula y su objetivo. Verde, amarillo y rojo según los límites del catálogo<span id="kpi_editar_ayuda"></span>.</p>
                        <div class="table-responsive" id="kpi_empresa"><div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm"></span> Calculando…</div></div>
                    </div></div>

                    <div class="card"><div class="card-body">
                        <h5 class="mb-1"><i class="mdi mdi-routes"></i> Entregas a tiempo por ruta <span class="kpi-sigla-chica">OTD</span></h5>
                        <p class="text-muted mb-3">Entregas hasta la fecha prometida sobre entregas con fecha prometida, por recorrido. Hoy solo los envíos Flex traen fecha prometida, por eso casi todas las rutas de la lista son Flex: el resto se suma en la Etapa 2. Recorridos con al menos 20 entregas medibles en el rango.</p>
                        <div class="table-responsive" id="kpi_rutas"></div>
                    </div></div>

                    <div class="card"><div class="card-body">
                        <h5 class="mb-1"><i class="mdi mdi-account-alert-outline"></i> Entregas fallidas por repartidor <span class="kpi-sigla-chica">FDR</span></h5>
                        <p class="text-muted mb-3">Visitas no concretadas sobre visitas de cada repartidor (propios y externos), en sus órdenes. Solo los que tuvieron al menos 20 visitas en el rango. Pasá el mouse por un valor para ver la base.</p>
                        <div class="table-responsive" id="kpi_repartidores"></div>
                    </div></div>

                    <div class="card"><div class="card-body">
                        <h5 class="mb-1"><i class="mdi mdi-truck-delivery-outline"></i> Transportistas externos</h5>
                        <p class="text-muted mb-3">Cumplimiento, incidencias y costo de cada transportista en el último período cerrado (<span id="kpi_ext_periodo">—</span>). Sirve para la liquidación semanal y para comparar proveedores.</p>
                        <div class="table-responsive" id="kpi_externos"></div>
                    </div></div>

                    <div class="card"><div class="card-body">
                        <h5 class="mb-1"><i class="mdi mdi-progress-clock"></i> Próximamente</h5>
                        <p class="text-muted mb-2">Indicadores definidos que todavía no se pueden calcular: falta registrar el dato (Etapa 2) o son del depósito de WePoint (Etapa 3).</p>
                        <div id="kpi_pendientes"></div>
                    </div></div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="kpi_modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog"><form class="modal-content" id="kpi_form">
            <div class="modal-header"><h5 class="modal-title" id="kpi_modal_titulo">Objetivo</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <input type="hidden" name="sigla">
                <label class="form-label">Objetivo (texto que se muestra)</label>
                <input class="form-control mb-2" name="objetivo" maxlength="40" placeholder="≥ 95%">
                <div class="row g-2">
                    <div class="col"><label class="form-label">Verde desde</label><input class="form-control" name="verde" inputmode="decimal"></div>
                    <div class="col"><label class="form-label">Amarillo desde</label><input class="form-control" name="amarillo" inputmode="decimal"></div>
                </div>
                <div class="form-text mb-2" id="kpi_modal_sentido"></div>
                <label class="form-label">Dueño</label>
                <input class="form-control" name="duenio" maxlength="80">
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Guardar</button></div>
        </form></div>
    </div>

    <script src="../hyper/dist/assets/js/vendor.min.js"></script>
    <script src="../hyper/dist/assets/js/app.js"></script>
    <script src="../Menu/js/funciones.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="js/indicadores.js?v=<?php echo @filemtime(__DIR__ . '/js/indicadores.js') ?: time(); ?>"></script>
</body>
</html>
