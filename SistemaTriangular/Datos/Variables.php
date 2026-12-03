<?php require_once __DIR__ . '/../Conexion/sesion.php'; iniciarSesionSistema(); // antes de cualquier HTML: después PHP no deja abrir la sesión ?>
<!DOCTYPE html>
<html lang="es" data-layout="topnav">

<head>
    <meta charset="utf-8" />
    <title>Sistema Caddy | Variables</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta content="Parametros generales del sistema" name="description" />
    <meta content="Coderthemes" name="author" />

    <link rel="icon" type="image/png" href="/SistemaTriangular/images/favicon/favicon-32x32.png" sizes="32x32">
    <link rel="shortcut icon" href="/SistemaTriangular/images/favicon/favicon.ico">

    <!-- Datatables css -->
    <link href="../hyper/dist/assets/vendor/datatables/responsive.bootstrap5.min.css" rel="stylesheet" type="text/css">

    <!-- Theme Config Js -->
    <script src="../hyper/dist/assets/js/hyper-config.js"></script>

    <link href="../hyper/dist/assets/css/vendor.min.css" rel="stylesheet" type="text/css" />
    <link href="../hyper/dist/assets/css/app.min.css" rel="stylesheet" type="text/css" id="app-style" />
    <link href="../hyper/dist/assets/css/unicons/css/unicons.css" rel="stylesheet" type="text/css" />
    <link href="../hyper/dist/assets/css/mdi/css/materialdesignicons.min.css" rel="stylesheet" type="text/css" />

    <style>
        #tabla_variables td { vertical-align: middle; }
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
                            <div class="page-title-box">
                                <div class="page-title-right">
                                    <ol class="breadcrumb m-0">
                                        <li class="breadcrumb-item"><a href="javascript: void(0);">Datos</a></li>
                                        <li class="breadcrumb-item active">Variables</li>
                                    </ol>
                                </div>
                                <h4 class="page-title">Variables del sistema</h4>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-12">
                            <div class="card">
                                <div class="card-body">
                                    <p class="text-muted mb-3">Parámetros generales que usa el sistema en sus cálculos. Cambiar un valor impacta al instante en todas las pantallas que lo usan.</p>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover mb-0" id="tabla_variables" style="font-size:13px">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Variable</th>
                                                    <th class="text-end" style="width:160px">Valor</th>
                                                    <th>Para qué se usa</th>
                                                    <th style="width:170px">Último cambio</th>
                                                    <th style="width:60px"></th>
                                                </tr>
                                            </thead>
                                            <tbody></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modal_variable" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal_variable_titulo">Editar variable</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="var_id">
                    <label class="form-label" for="var_valor">Valor</label>
                    <input type="number" step="0.01" min="0" class="form-control" id="var_valor">
                    <label class="form-label mt-3" for="var_obs">Para qué se usa</label>
                    <textarea class="form-control" id="var_obs" rows="3" maxlength="500"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-success" id="btn_guardar_variable"><i class="mdi mdi-content-save"></i> Guardar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="../hyper/dist/assets/js/vendor.min.js"></script>
    <script src="../hyper/dist/assets/js/app.js"></script>
    <script src="../Menu/js/funciones.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php
    $verJs = function ($ruta) {
        $abs = __DIR__ . '/' . $ruta;
        return $ruta . '?v=' . (file_exists($abs) ? filemtime($abs) : time());
    };
    ?>
    <script src="<?php echo $verJs('Procesos/js/variables.js'); ?>"></script>
</body>

</html>
