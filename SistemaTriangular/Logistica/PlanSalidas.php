<?php require_once __DIR__ . '/../Conexion/sesion.php'; iniciarSesionSistema(); // antes de cualquier HTML
if (is_file(__DIR__ . '/../Conexion/google_config.php')) require_once __DIR__ . '/../Conexion/google_config.php'; ?>
<!DOCTYPE html>
<html lang="es" data-layout="topnav">
<head>
    <meta charset="utf-8" />
    <title>Caddy TMS | Plan de Salidas</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="/SistemaTriangular/images/favicon/favicon-32x32.png" sizes="32x32">
    <script src="../hyper/dist/assets/js/hyper-config.js"></script>
    <link href="../hyper/dist/assets/css/vendor.min.css" rel="stylesheet" type="text/css" />
    <link href="../hyper/dist/assets/css/app.min.css" rel="stylesheet" type="text/css" id="app-style" />
    <link href="../hyper/dist/assets/css/mdi/css/materialdesignicons.min.css" rel="stylesheet" type="text/css" />
    <style>
        /* Calendario: una fila por recorrido, una columna por día de la semana que se está mirando (con fecha). */
        .ps-tabla { width: 100%; border-collapse: separate; border-spacing: 0; font-size: .8rem; }
        .ps-tabla th { font-size: .68rem; text-transform: uppercase; letter-spacing: .03em; color: var(--ct-secondary-color); font-weight: 600; padding: 5px 3px; border-bottom: 1px solid var(--ct-border-color); text-align: center; white-space: nowrap; }
        .ps-tabla th small { display: block; text-transform: none; font-weight: 400; letter-spacing: 0; }
        .ps-tabla th.izq, .ps-tabla td.izq { text-align: left; }
        .ps-tabla td { padding: 3px; border-bottom: 1px solid var(--ct-border-color); text-align: center; vertical-align: middle; }
        .ps-rec { max-width: 230px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ps-dia { display: inline-flex; flex-direction: column; align-items: center; min-width: 50px; padding: 2px 3px; border-radius: 6px; cursor: pointer; border: 1px dashed transparent; line-height: 1.15; }
        .ps-dia:hover { border-color: var(--ct-border-color); }
        .ps-dia.on { background: rgba(114, 124, 245, .12); color: #727cf5; font-weight: 600; }
        .ps-dia.off { color: var(--ct-secondary-color); opacity: .45; }
        .ps-dia.nosale { background: rgba(250, 92, 124, .10); color: #d93b5c; text-decoration: line-through; }
        .ps-dia.extra { background: rgba(255, 188, 0, .18); color: #b98300; font-weight: 600; }
        .ps-sem { font-size: .62rem; color: var(--ct-secondary-color); font-weight: 400; text-decoration: none; }
        .ps-feriado { background: repeating-linear-gradient(135deg, rgba(250, 92, 124, .06) 0 6px, transparent 6px 12px); }
        th.ps-feriado { color: #d93b5c; }
        .ps-hoy { box-shadow: inset 0 2px 0 #727cf5; }
        .ps-locs { font-size: .74rem; color: var(--ct-secondary-color); max-width: 300px; }
        .ps-loc { display: inline-block; padding: 1px 7px; margin: 1px; border-radius: 10px; background: var(--ct-tertiary-bg, #f1f3fa); color: var(--ct-body-color); font-size: .76rem; }
        .ps-filtro { max-width: 200px; }
        #ps_mapa { position: absolute; inset: 0; }
        .ps-mapa-wrap { position: relative; height: calc(100vh - 120px); }
        .ps-panel { height: calc(100vh - 120px); overflow-y: auto; }
        .ps-punto { display: inline-block; width: 11px; height: 11px; border-radius: 50%; vertical-align: middle; margin-right: 4px; }
    </style>
</head>
<body>
    <div class="wrapper">
        <?php include "../Menu/head.html"; ?>
        <?php include "../Menu/topnav.html"; ?>
        <div class="content-page">
            <div class="content">
                <div class="container-fluid">
                    <div class="row"><div class="col-12">
                        <div class="page-title-box d-flex flex-wrap align-items-center gap-2">
                            <h4 class="page-title me-auto">Plan de Salidas</h4>
                            <button type="button" class="btn btn-sm btn-light" id="ps_precargar" title="Arma el plan con las salidas y entregas reales de las últimas 8 semanas. No toca lo cargado a mano."><i class="mdi mdi-database-import-outline"></i> Precargar desde lo real</button>
                        </div>
                    </div></div>

                    <div class="row">
                        <div class="col-xl-8">
                            <div class="card"><div class="card-body">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                    <ul class="nav nav-pills me-auto" id="ps_tabs">
                                        <li class="nav-item"><a href="#" class="nav-link py-1 active" data-zona="interior"><i class="mdi mdi-map-marker-distance"></i> Interior <span class="badge bg-light text-dark" id="ps_n_interior"></span></a></li>
                                        <li class="nav-item"><a href="#" class="nav-link py-1" data-zona="capital"><i class="mdi mdi-city-variant-outline"></i> Córdoba Capital <span class="badge bg-light text-dark" id="ps_n_capital"></span></a></li>
                                    </ul>
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="ps_ver_mapa"><i class="mdi mdi-map-outline"></i> Mapa</button>
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-light" id="ps_sem_ant" title="Semana anterior"><i class="mdi mdi-chevron-left"></i></button>
                                        <button type="button" class="btn btn-light" id="ps_sem_hoy" title="Esta semana"><span id="ps_semana"></span></button>
                                        <button type="button" class="btn btn-light" id="ps_sem_sig" title="Semana siguiente"><i class="mdi mdi-chevron-right"></i></button>
                                    </div>
                                    <input type="search" class="form-control form-control-sm ps-filtro" id="ps_filtro" placeholder="Buscar recorrido o localidad">
                                    <select class="form-select form-select-sm" id="ps_agregar" style="max-width:190px"><option value="">+ Recorrido…</option></select>
                                </div>
                                <div class="table-responsive" id="ps_plan"><div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm"></span> Cargando…</div></div>
                                <div class="text-muted small mt-2">Tocá un día para prenderlo, apagarlo o cambiar la hora: es el plan de todas las semanas. Los feriados y excepciones se ven en la semana que corresponde (‹ ›). En gris, en cuántas de las últimas 8 semanas salió de verdad ese día.</div>
                            </div></div>
                        </div>

                        <div class="col-xl-4">
                            <div class="card"><div class="card-body">
                                <h5 class="mb-2"><i class="mdi mdi-calendar-check-outline"></i> Probar fecha prometida</h5>
                                <form id="ps_probar" class="row g-2">
                                    <div class="col-7"><label class="form-label small mb-0">Alta del envío</label><input type="datetime-local" class="form-control form-control-sm" name="alta" required></div>
                                    <div class="col-5"><label class="form-label small mb-0">Tipo</label><select class="form-select form-select-sm" name="flex"><option value="0">Simple</option><option value="1">Flex</option></select></div>
                                    <div class="col-12"><label class="form-label small mb-0">Localidad de destino</label><input class="form-control form-control-sm" name="localidad" list="ps_localidades_dl" placeholder="Córdoba, Villa María…"></div>
                                    <div class="col-12"><button class="btn btn-sm btn-primary w-100">Calcular</button></div>
                                </form>
                                <datalist id="ps_localidades_dl"></datalist>
                                <div id="ps_probar_res" class="mt-2"></div>
                            </div></div>

                            <div class="card"><div class="card-body">
                                <h5 class="mb-2"><i class="mdi mdi-calendar-alert"></i> Feriados y excepciones</h5>
                                <form id="ps_exc" class="row g-2 mb-2">
                                    <div class="col-6"><input type="date" class="form-control form-control-sm" name="fecha" required></div>
                                    <div class="col-6"><select class="form-select form-select-sm" name="tipo"><option value="feriado">Feriado (no sale nadie)</option><option value="no_sale">Un recorrido no sale</option><option value="sale">Salida extra</option></select></div>
                                    <div class="col-8 ps-exc-rec d-none"><select class="form-select form-select-sm" name="recorrido"></select></div>
                                    <div class="col-4 ps-exc-hora d-none"><input type="time" class="form-control form-control-sm" name="hora"></div>
                                    <div class="col-9"><input class="form-control form-control-sm" name="nota" maxlength="150" placeholder="Nota (opcional)"></div>
                                    <div class="col-3"><button class="btn btn-sm btn-light w-100">Agregar</button></div>
                                </form>
                                <div id="ps_exc_lista"></div>
                            </div></div>

                            <div class="card"><div class="card-body">
                                <h5 class="mb-2"><i class="mdi mdi-tune-variant"></i> Reglas</h5>
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input ps-cfg" type="checkbox" id="cfg_sabado_habil" data-clave="sabado_habil">
                                    <label class="form-check-label" for="cfg_sabado_habil">El sábado es día de entrega <small class="text-muted d-block">Apagado: lo que se promete "al día siguiente" un viernes salta al lunes. Las salidas al interior planificadas para el sábado valen igual.</small></label>
                                </div>
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input ps-cfg" type="checkbox" id="cfg_interior_mismo_dia" data-clave="interior_mismo_dia">
                                    <label class="form-check-label" for="cfg_interior_mismo_dia">Interior: vale la salida del mismo día del alta <small class="text-muted d-block">Apagado: se toma la próxima salida desde el día siguiente.</small></label>
                                </div>
                                <div class="row g-2">
                                    <div class="col-6"><label class="form-label small mb-0">Corte Flex</label><input type="time" class="form-control form-control-sm ps-cfg" data-clave="corte_flex" id="cfg_corte_flex"></div>
                                    <div class="col-6"><label class="form-label small mb-0">Tope sin salida (horas)</label><input type="number" min="24" max="240" class="form-control form-control-sm ps-cfg" data-clave="tope_horas" id="cfg_tope_horas"></div>
                                </div>
                                <div class="text-muted small mt-2">Flex: antes del corte, el mismo día; después, el día hábil siguiente. Córdoba Capital: el día hábil siguiente. Interior: la próxima salida que pisa la localidad. Nunca se promete en domingo ni en feriado.</div>
                            </div></div>
                        </div>
                    </div>

                    <div class="card"><div class="card-body">
                        <h5 class="mb-1"><i class="mdi mdi-map-marker-question-outline"></i> Nombres de localidad que no reconocemos</h5>
                        <p class="text-muted small mb-2">Así llegan escritas en los envíos del interior y no coinciden con ninguna localidad de Logística → Localidades, así que sus envíos se prometen con el tope de horas. Si un nombre es siempre el mismo lugar, tildalo y <b>vinculalo</b> a una localidad (existente o nueva): desde ahí se reconoce solo. Si es un departamento o un código que mezcla lugares ("Colón", "Punilla"), tocá <b>Ver envíos</b> y asigná la localidad de cada uno; el sistema sugiere la que aparece en el domicilio.</p>
                        <div id="ps_sin_localidad" class="text-muted small">Calculando…</div>
                    </div></div>

                    <div class="card"><div class="card-body">
                        <h5 class="mb-1"><i class="mdi mdi-map-marker-alert-outline"></i> Localidades del interior sin salida planificada</h5>
                        <p class="text-muted small mb-2">Existen en Localidades y recibieron envíos en las últimas 8 semanas, pero ningún recorrido del plan las pisa. Tocá una para asignarla a un recorrido, o abrí el <a href="#" class="ps-abrir-mapa">mapa</a> para ver qué viaje les queda cerca.</p>
                        <div id="ps_cobertura" class="text-muted small">Calculando…</div>
                    </div></div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="ps_modal_dia" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-sm"><form class="modal-content" id="ps_form_dia">
            <div class="modal-header"><h5 class="modal-title" id="ps_dia_titulo">Salida</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <input type="hidden" name="recorrido"><input type="hidden" name="dia">
                <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="activo" id="ps_dia_activo" value="1"><label class="form-check-label" for="ps_dia_activo">Sale este día todas las semanas</label></div>
                <label class="form-label">Hora de salida</label>
                <input type="time" class="form-control" name="hora">
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Guardar</button></div>
        </form></div>
    </div>

    <div class="modal fade" id="ps_modal_loc" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog"><div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="ps_loc_titulo">Localidades</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <div class="input-group input-group-sm mb-2">
                    <input class="form-control" id="ps_loc_nueva" list="ps_localidades_dl" placeholder="Escribí la localidad">
                    <button class="btn btn-primary" type="button" id="ps_loc_agregar">Agregar</button>
                </div>
                <div id="ps_loc_lista"></div>
                <div class="text-muted small mt-2">El número es la cantidad de envíos que este recorrido entregó en esa localidad en las últimas 8 semanas (precarga).</div>
            </div>
        </div></div>
    </div>

    <div class="modal fade" id="ps_modal_asignar" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-sm"><form class="modal-content" id="ps_form_asignar">
            <div class="modal-header"><h5 class="modal-title" id="ps_asignar_titulo">Asignar</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <input type="hidden" name="idLocalidad">
                <label class="form-label">¿Qué recorrido la pisa?</label>
                <select class="form-select" name="recorrido" required></select>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Asignar</button></div>
        </form></div>
    </div>

    <div class="modal fade" id="ps_modal_vincular" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog"><form class="modal-content" id="ps_form_vincular">
            <div class="modal-header"><h5 class="modal-title">Vincular nombres a una localidad</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <div class="mb-2 small">Nombres elegidos: <div id="ps_vinc_nombres" class="mt-1"></div></div>
                <div class="form-check"><input class="form-check-input" type="radio" name="modo" id="ps_vinc_existente" value="existente" checked><label class="form-check-label" for="ps_vinc_existente">Son una localidad que ya existe</label></div>
                <input class="form-control form-control-sm my-1 ps-vinc-existente" name="existente" list="ps_localidades_dl" placeholder="Escribí la localidad (ej. Ischilín)">
                <div class="form-check mt-2"><input class="form-check-input" type="radio" name="modo" id="ps_vinc_nueva" value="nueva"><label class="form-check-label" for="ps_vinc_nueva">Es una localidad nueva: crearla en Logística → Localidades</label></div>
                <div class="row g-2 my-1 ps-vinc-nueva d-none">
                    <div class="col-8"><input class="form-control form-control-sm" name="nueva" maxlength="50" placeholder="Nombre correcto"></div>
                    <div class="col-4"><input class="form-control form-control-sm" name="cp" maxlength="10" placeholder="CP"></div>
                </div>
                <div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="corregir" id="ps_vinc_corregir" value="1" checked><label class="form-check-label" for="ps_vinc_corregir">Corregir también el nombre en los envíos ya cargados <small class="text-muted d-block">Reemplaza esos textos por el nombre de la localidad en todos los envíos que lo tengan escrito exactamente así.</small></label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Vincular</button></div>
        </form></div>
    </div>

    <div class="modal fade" id="ps_modal_envios" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable"><form class="modal-content" id="ps_form_envios">
            <div class="modal-header"><h5 class="modal-title" id="ps_envios_titulo">Envíos</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <p class="text-muted small mb-2">Cada envío puede ser de una localidad distinta. La sugerida sale del domicilio; revisala, cambiala si hace falta y guardá. Se corrige la localidad de cada envío; no se crea ningún vínculo para el nombre.</p>
                <div class="d-flex gap-2 mb-2">
                    <input class="form-control form-control-sm" id="ps_env_todos" list="ps_localidades_dl" placeholder="Poner la misma localidad a los tildados…" style="max-width:320px">
                    <button type="button" class="btn btn-sm btn-light" id="ps_env_aplicar">Aplicar a los tildados</button>
                </div>
                <div class="table-responsive"><table class="table table-sm small mb-0"><thead><tr class="text-muted"><th style="width:28px"><input type="checkbox" class="form-check-input" id="ps_env_tildar"></th><th>Fecha</th><th>Código</th><th>Remitente</th><th>Destinatario</th><th>Domicilio</th><th style="min-width:200px">Localidad</th></tr></thead><tbody id="ps_env_lista"></tbody></table></div>
            </div>
            <div class="modal-footer"><span class="text-muted small me-auto" id="ps_env_resumen"></span><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Guardar localidades</button></div>
        </form></div>
    </div>

    <div class="modal fade" id="ps_modal_mapa" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen"><div class="modal-content">
            <div class="modal-header py-2"><h5 class="modal-title"><i class="mdi mdi-map-outline"></i> Mapa del interior</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body p-0"><div class="row g-0">
                <div class="col-lg-9"><div class="ps-mapa-wrap"><div id="ps_mapa"></div></div></div>
                <div class="col-lg-3 border-start"><div class="ps-panel p-3">
                    <div id="ps_mapa_estado" class="small text-muted mb-2"></div>
                    <label class="form-label small mb-0">Recorrido</label>
                    <select class="form-select form-select-sm mb-2" id="ps_mapa_rec"><option value="">Todos</option></select>
                    <div class="small mb-2">
                        <div><span class="ps-punto" style="background:#0acf97"></span>Las que pisa el recorrido elegido</div>
                        <div><span class="ps-punto" style="background:#727cf5"></span>Con salida planificada</div>
                        <div><span class="ps-punto" style="background:#fa5c7c"></span>Con envíos y sin salida</div>
                        <div><span class="ps-punto" style="background:#adb5bd"></span>Sin envíos ni salida</div>
                        <div class="text-muted mt-1">El tamaño es la cantidad de envíos de las últimas 8 semanas. Tocá un punto para agregarlo o sacarlo del recorrido elegido.</div>
                    </div>
                    <div class="d-flex align-items-center gap-2 mb-1"><b class="small me-auto">Le quedan cerca y no las pisa</b><input type="number" class="form-control form-control-sm" id="ps_mapa_km" value="20" min="2" max="100" style="width:70px"><small>km</small></div>
                    <div id="ps_mapa_cerca" class="small text-muted">Elegí un recorrido.</div>
                </div></div>
            </div></div>
        </div></div>
    </div>

    <script>window.PS_MAPS_KEY = <?php echo json_encode(defined('GOOGLE_API_KEY_BROWSER') ? GOOGLE_API_KEY_BROWSER : ''); ?>;</script>
    <script src="../hyper/dist/assets/js/vendor.min.js"></script>
    <script src="../hyper/dist/assets/js/app.js"></script>
    <script src="../Menu/js/funciones.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="Proceso/js/plan_salidas.js?v=<?php echo @filemtime(__DIR__ . '/Proceso/js/plan_salidas.js') ?: time(); ?>"></script>
</body>
</html>
