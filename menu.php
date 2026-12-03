
<?php
require_once __DIR__ . "/config/seguridad.php";

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit();
}

$rol = $_SESSION["nombre_rol"] ?? "";
$nombre = $_SESSION["nombre"] ?? "Usuario";
$esRolCoordinador = in_array($rol, ["Administrador", "Supervisor"], true);
$unidadesDisponibles = [];
$unidadSeleccionada = null;
$esSede = false;
$busquedaGlobal = "";
$resultadosBusquedaGlobal = [];
$hayMasResultadosBusquedaGlobal = false;
if ($esRolCoordinador) {
    if (isset($_GET["seleccionar_unidad"])) {
        unset($_SESSION["id_unidad_seleccionada"]);
    } elseif (isset($_GET["unidad"])) {
        $idUnidadSolicitada = filter_var($_GET["unidad"], FILTER_VALIDATE_INT);
        if ($idUnidadSolicitada === false || $idUnidadSolicitada < 1) {
            http_response_code(400);
            exit("La unidad seleccionada no es válida.");
        }
        require_once __DIR__ . "/config/conexion.php";
        $stmtUnidadElegida = $conexion->prepare(
            "SELECT id_unidad FROM UNIDAD WHERE id_unidad = ? LIMIT 1"
        );
        if (!$stmtUnidadElegida) {
            http_response_code(500);
            exit("No se pudo validar la unidad seleccionada: " . $conexion->error);
        }
        $stmtUnidadElegida->bind_param("i", $idUnidadSolicitada);
        if (!$stmtUnidadElegida->execute()) {
            http_response_code(500);
            exit("No se pudo validar la unidad seleccionada: " . $stmtUnidadElegida->error);
        }
        $unidadExiste = $stmtUnidadElegida->get_result()->fetch_assoc() !== null;
        $stmtUnidadElegida->close();
        if (!$unidadExiste) {
            http_response_code(404);
            exit("La unidad seleccionada no existe.");
        }
        $idCensoSolicitado = null;
        if (isset($_GET["censo"])) {
            $idCensoSolicitado = filter_var($_GET["censo"], FILTER_VALIDATE_INT);
            if ($idCensoSolicitado === false || $idCensoSolicitado < 1) {
                http_response_code(400);
                exit("El censo solicitado no es válido.");
            }
            $stmtCensoUnidad = $conexion->prepare(
                "SELECT id_censo
                 FROM PACIENTE_CENSO
                 WHERE id_censo = ? AND id_unidad = ?
                 LIMIT 1"
            );
            if (!$stmtCensoUnidad) {
                http_response_code(500);
                exit("No se pudo validar el censo solicitado: " . $conexion->error);
            }
            $stmtCensoUnidad->bind_param("ii", $idCensoSolicitado, $idUnidadSolicitada);
            if (!$stmtCensoUnidad->execute()) {
                http_response_code(500);
                exit("No se pudo validar el censo solicitado: " . $stmtCensoUnidad->error);
            }
            $censoDisponible = $stmtCensoUnidad->get_result()->fetch_assoc() !== null;
            $stmtCensoUnidad->close();
            if (!$censoDisponible) {
                http_response_code(404);
                exit("El censo no contiene pacientes de la unidad seleccionada.");
            }
        }
        $_SESSION["id_unidad_seleccionada"] = $idUnidadSolicitada;
        if ($idCensoSolicitado !== null) {
            header("Location: censo/index.php?censo=" . (int)$idCensoSolicitado);
        } else {
            header("Location: menu.php");
        }
        exit();
    }

    if (!empty($_SESSION["id_unidad_seleccionada"])) {
        require_once __DIR__ . "/config/conexion.php";
        $idUnidadActual = (int)$_SESSION["id_unidad_seleccionada"];
        $stmtUnidadActual = $conexion->prepare(
            "SELECT id_unidad, nombre_unidad FROM UNIDAD WHERE id_unidad = ? LIMIT 1"
        );
        if (!$stmtUnidadActual) {
            http_response_code(500);
            exit("No se pudo consultar la unidad seleccionada: " . $conexion->error);
        }
        $stmtUnidadActual->bind_param("i", $idUnidadActual);
        if (!$stmtUnidadActual->execute()) {
            http_response_code(500);
            exit("No se pudo consultar la unidad seleccionada: " . $stmtUnidadActual->error);
        }
        $unidadSeleccionada = $stmtUnidadActual->get_result()->fetch_assoc();
        $stmtUnidadActual->close();
        if (!$unidadSeleccionada) {
            unset($_SESSION["id_unidad_seleccionada"]);
        }
    }

    if (!$unidadSeleccionada) {
        require_once __DIR__ . "/config/conexion.php";
        $existeInicializacion = $conexion->query("SHOW TABLES LIKE 'INICIALIZACION_SISTEMA'");
        if ($existeInicializacion && $existeInicializacion->num_rows > 0) {
            $filaTipo = $conexion->query("SELECT tipo FROM INICIALIZACION_SISTEMA WHERE id = 1")->fetch_assoc();
            $esSede = ($filaTipo["tipo"] ?? "") === "sede";
        }
        if ($existeInicializacion) {
            $existeInicializacion->free();
        }
        // En una instalación de sede, la unidad 1 es la propia sede y no es una unidad de vacunación.
        $resultadoUnidades = $conexion->query(
            "SELECT id_unidad, nombre_unidad FROM UNIDAD"
            . ($esSede ? " WHERE id_unidad <> 1" : "")
            . " ORDER BY nombre_unidad"
        );
        if (!$resultadoUnidades) {
            http_response_code(500);
            exit("No se pudo cargar el listado de unidades: " . $conexion->error);
        }
        $unidadesDisponibles = $resultadoUnidades->fetch_all(MYSQLI_ASSOC);
        $resultadoUnidades->free();

        if ($esSede && isset($_GET["buscar_paciente"])) {
            if (
                !is_string($_GET["buscar_paciente"])
                || mb_strlen($_GET["buscar_paciente"], "UTF-8") > 150
            ) {
                http_response_code(400);
                exit("La búsqueda debe ser texto de hasta 150 caracteres.");
            }
            $busquedaGlobal = trim($_GET["buscar_paciente"]);
            if ($busquedaGlobal !== "") {
                $palabras = preg_split('/\s+/u', $busquedaGlobal, -1, PREG_SPLIT_NO_EMPTY);
                if ($palabras === false || count($palabras) === 0) {
                    http_response_code(400);
                    exit("El texto de búsqueda no es válido.");
                }

                $condicionesBusqueda = [];
                $parametrosBusqueda = [];
                foreach ($palabras as $palabra) {
                    $condicionesBusqueda[] = "(p.nombres LIKE ? OR p.ap_pat LIKE ? OR p.ap_mat LIKE ?)";
                    $terminoBusqueda = "%" . $palabra . "%";
                    array_push(
                        $parametrosBusqueda,
                        $terminoBusqueda,
                        $terminoBusqueda,
                        $terminoBusqueda
                    );
                }

                $sqlBusqueda = "
                    SELECT
                        pc.id_unidad,
                        pc.id_censo,
                        u.nombre_unidad,
                        c.nombre_censo,
                        p.nombres,
                        p.ap_pat,
                        p.ap_mat
                    FROM PACIENTE_CENSO pc
                    INNER JOIN PACIENTE p
                        ON p.id_paciente = pc.id_paciente
                    INNER JOIN CENSO c
                        ON c.id_censo = pc.id_censo
                    INNER JOIN UNIDAD u
                        ON u.id_unidad = pc.id_unidad
                    WHERE pc.id_unidad <> 1
                      AND " . implode(" AND ", $condicionesBusqueda) . "
                    ORDER BY
                        u.nombre_unidad,
                        c.nombre_censo,
                        p.ap_pat,
                        p.ap_mat,
                        p.nombres
                    LIMIT 51
                ";
                $stmtBusqueda = $conexion->prepare($sqlBusqueda);
                if (!$stmtBusqueda) {
                    http_response_code(500);
                    exit("No se pudo preparar la búsqueda de pacientes: " . $conexion->error);
                }
                $tiposBusqueda = str_repeat("s", count($parametrosBusqueda));
                if (!$stmtBusqueda->bind_param($tiposBusqueda, ...$parametrosBusqueda)) {
                    http_response_code(500);
                    exit("No se pudieron preparar los términos de búsqueda: " . $stmtBusqueda->error);
                }
                if (!$stmtBusqueda->execute()) {
                    http_response_code(500);
                    exit("No se pudo realizar la búsqueda de pacientes: " . $stmtBusqueda->error);
                }
                $resultadosBusquedaGlobal = $stmtBusqueda->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmtBusqueda->close();

                $hayMasResultadosBusquedaGlobal = count($resultadosBusquedaGlobal) > 50;
                if ($hayMasResultadosBusquedaGlobal) {
                    $resultadosBusquedaGlobal = array_slice($resultadosBusquedaGlobal, 0, 50);
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menú principal</title>
    <link rel="stylesheet" href="css/menu.css">
</head>

<body class="menu-body">

    <main class="menu-contenedor">

        <?php if ($rol === "Administrador") { ?>
            <details class="menu-admin-config">
                <summary aria-label="Abrir acciones de administrador" title="Acciones de administrador">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z"></path>
                        <path d="m19.4 15 .1.1a1.5 1.5 0 1 1-2.1 2.1l-.1-.1a1.5 1.5 0 0 0-2.6 1.1v.2a1.5 1.5 0 1 1-3 0v-.2a1.5 1.5 0 0 0-2.6-1.1l-.1.1a1.5 1.5 0 1 1-2.1-2.1l.1-.1a1.5 1.5 0 0 0-1.1-2.6h-.2a1.5 1.5 0 1 1 0-3h.2a1.5 1.5 0 0 0 1.1-2.6l-.1-.1a1.5 1.5 0 1 1 2.1-2.1l.1.1a1.5 1.5 0 0 0 2.6-1.1v-.2a1.5 1.5 0 1 1 3 0v.2a1.5 1.5 0 0 0 2.6 1.1l.1-.1a1.5 1.5 0 1 1 2.1 2.1l-.1.1a1.5 1.5 0 0 0 1.1 2.6h.2a1.5 1.5 0 1 1 0 3h-.2a1.5 1.5 0 0 0-1.1 2.6Z"></path>
                    </svg>
                </summary>
                <?php require __DIR__ . "/menu_admin.php"; ?>
            </details>
        <?php } elseif ($rol === "Administrador_unidad") { ?>
            <details class="menu-admin-config">
                <summary aria-label="Abrir acciones de administrador de unidad" title="Acciones de administrador de unidad">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z"></path>
                        <path d="m19.4 15 .1.1a1.5 1.5 0 1 1-2.1 2.1l-.1-.1a1.5 1.5 0 0 0-2.6 1.1v.2a1.5 1.5 0 1 1-3 0v-.2a1.5 1.5 0 0 0-2.6-1.1l-.1.1a1.5 1.5 0 1 1-2.1-2.1l.1-.1a1.5 1.5 0 0 0-1.1-2.6h-.2a1.5 1.5 0 1 1 0-3h.2a1.5 1.5 0 0 0 1.1-2.6l-.1-.1a1.5 1.5 0 1 1 2.1-2.1l.1.1a1.5 1.5 0 0 0 2.6-1.1v-.2a1.5 1.5 0 1 1 3 0v.2a1.5 1.5 0 0 0 2.6 1.1l.1-.1a1.5 1.5 0 1 1 2.1 2.1l-.1.1a1.5 1.5 0 0 0 1.1 2.6h.2a1.5 1.5 0 1 1 0 3h-.2a1.5 1.5 0 0 0-1.1 2.6Z"></path>
                    </svg>
                </summary>
                <section class="menu-admin-panel" aria-label="Acciones de administrador de unidad">
                    <div class="menu-admin-encabezado">
                        <span>ADMINISTRADOR DE UNIDAD</span>
                        <h2>Acciones</h2>
                    </div>
                    <a class="menu-admin-enlace" href="Inventario_inicial/index.php">
                        <span><strong>Inventario inicial</strong><small>Registrar existencias al comenzar</small></span>
                        <span class="menu-admin-enlace-flecha" aria-hidden="true">›</span>
                    </a>
                    <a class="menu-admin-enlace menu-admin-usuarios" href="usuarios/agregar_enfermero.php">
                        <span class="menu-admin-enlace-icono" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <circle cx="9" cy="8" r="3"></circle>
                                <path d="M3.5 20v-1.5a5.5 5.5 0 0 1 11 0V20zM18 8v6M15 11h6"></path>
                            </svg>
                        </span>
                        <span>
                            <strong>Administrar enfermeros</strong>
                            <small>Crear, editar o desactivar cuentas de esta unidad</small>
                        </span>
                        <span class="menu-admin-enlace-flecha" aria-hidden="true">›</span>
                    </a>
                    <a class="menu-admin-enlace menu-admin-usuarios" href="exportar_importar/respaldo.php">
                        <span class="menu-admin-enlace-icono" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M12 3v12m-4-4 4 4 4-4M4 17v3h16v-3"></path>
                            </svg>
                        </span>
                        <span><strong>Respaldar base de datos</strong><small>Descargar respaldo de esta unidad</small></span>
                        <span class="menu-admin-enlace-flecha" aria-hidden="true">›</span>
                    </a>
                </section>
            </details>
        <?php } ?>

        <header class="menu-encabezado">

            <div class="menu-titulos">
                <h1 class="menu-subtitulo">Vacunación</h1>
                <h2 class="menu-subtitulo2">DISTRITO III PARRAL</h2>
            </div>
        </header>

        <section class="menu-bienvenida">
            <span class="menu-etiqueta">PANEL PRINCIPAL</span>

            <h2>¡Bienvenido!</h2>

            <p>
                Hola,
                <strong>
                    <?php echo htmlspecialchars($nombre, ENT_QUOTES, "UTF-8"); ?>
                </strong>.
                ¿Qué deseas realizar hoy?
            </p>

            <?php if ($rol === "Administrador") { ?>
                <span class="menu-rol">Administrador</span>
            <?php } elseif ($rol === "Personal de unidad") { ?>
                <span class="menu-rol">Personal de unidad</span>
            <?php } elseif ($rol === "Administrador_unidad") { ?>
                <span class="menu-rol">Administrador de unidad</span>
            <?php } elseif ($rol === "Supervisor") { ?>
                <span class="menu-rol">Supervisor</span>
            <?php } ?>
            <?php if ($unidadSeleccionada) { ?>
                <p class="menu-unidad-activa">
                    Unidad seleccionada:
                    <strong><?php echo htmlspecialchars($unidadSeleccionada["nombre_unidad"], ENT_QUOTES, "UTF-8"); ?></strong>
                    <a href="menu.php?seleccionar_unidad=1">Cambiar unidad</a>
                </p>
            <?php } ?>
        </section>

        <?php if ($esSede && $esRolCoordinador && !$unidadSeleccionada) { ?>
            <section class="menu-busqueda-global" aria-labelledby="titulo-busqueda-global">
                <h2 id="titulo-busqueda-global">Buscar paciente en todas las unidades</h2>
                <p>Escribe uno o varios nombres o apellidos para encontrar su censo.</p>
                <form class="menu-busqueda-formulario" method="get" action="menu.php" role="search">
                    <label for="buscar-paciente-global">
                        Nombre o apellido
                        <input
                            id="buscar-paciente-global"
                            type="search"
                            name="buscar_paciente"
                            value="<?php echo htmlspecialchars($busquedaGlobal, ENT_QUOTES, "UTF-8"); ?>"
                            maxlength="150"
                            autocomplete="off"
                        >
                    </label>
                    <button type="submit">Buscar</button>
                </form>

                <?php if ($busquedaGlobal !== "") { ?>
                    <?php if (!$resultadosBusquedaGlobal) { ?>
                        <p class="menu-busqueda-mensaje" role="status">No se encontraron pacientes con ese nombre.</p>
                    <?php } else { ?>
                        <p class="menu-busqueda-mensaje" role="status">
                            <?php if ($hayMasResultadosBusquedaGlobal) { ?>
                                Se encontraron más de 50 coincidencias. Se muestran las primeras 50; agrega un apellido para precisar la búsqueda.
                            <?php } else { ?>
                                <?php echo count($resultadosBusquedaGlobal); ?> coincidencias encontradas.
                            <?php } ?>
                        </p>
                        <div class="menu-busqueda-resultados" aria-live="polite">
                            <?php foreach ($resultadosBusquedaGlobal as $resultadoBusqueda) { ?>
                                <?php
                                $nombrePacienteEncontrado = trim(
                                    $resultadoBusqueda["nombres"] . " "
                                    . $resultadoBusqueda["ap_pat"] . " "
                                    . $resultadoBusqueda["ap_mat"]
                                );
                                ?>
                                <article class="menu-busqueda-resultado">
                                    <div>
                                        <strong><?php echo htmlspecialchars($nombrePacienteEncontrado, ENT_QUOTES, "UTF-8"); ?></strong>
                                        <small>
                                            Unidad: <?php echo htmlspecialchars($resultadoBusqueda["nombre_unidad"], ENT_QUOTES, "UTF-8"); ?>
                                            · Censo: <?php echo htmlspecialchars($resultadoBusqueda["nombre_censo"], ENT_QUOTES, "UTF-8"); ?>
                                        </small>
                                    </div>
                                    <a
                                        href="menu.php?unidad=<?php echo (int)$resultadoBusqueda["id_unidad"]; ?>&amp;censo=<?php echo (int)$resultadoBusqueda["id_censo"]; ?>"
                                    >Abrir censo completo</a>
                                </article>
                            <?php } ?>
                        </div>
                    <?php } ?>
                <?php } ?>
            </section>
        <?php } ?>

        <section class="menu-modulos">

            <?php if ($esRolCoordinador && !$unidadSeleccionada) { ?>
                <div class="menu-mensaje">
                    <h3>Selecciona una unidad</h3>
                    <p>Elige la unidad que deseas consultar<?php echo $rol === "Supervisor" ? " o administrar" : ""; ?>.</p>
                </div>
                <?php foreach ($unidadesDisponibles as $unidadDisponible) { ?>
                    <a class="menu-tarjeta menu-tarjeta-unidad turquesa"
                       href="menu.php?unidad=<?php echo (int)$unidadDisponible["id_unidad"]; ?>">
                        <span class="menu-icono" aria-hidden="true">⌂</span>
                        <span class="menu-texto">
                            <strong><?php echo htmlspecialchars($unidadDisponible["nombre_unidad"], ENT_QUOTES, "UTF-8"); ?></strong>
                            <small>Unidad <?php echo (int)$unidadDisponible["id_unidad"]; ?></small>
                        </span>
                        <span class="menu-flecha" aria-hidden="true">›</span>
                    </a>
                <?php } ?>
            <?php } elseif (in_array($rol, ["Administrador", "Supervisor", "Personal de unidad", "Administrador_unidad"], true)) { ?>

                <a class="menu-tarjeta verde" href="censo/index.php">
                    <span class="menu-icono"><img src="iconos_menu/01_censo_nominal.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Censo nominal</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>

                <a class="menu-tarjeta azul" href="movimiento_biologicos/index.php">
                    <span class="menu-icono"><img src="iconos_menu/02_movimiento_biologicos_jeringas.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Movimiento de biológicos y jeringas</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>

                <?php if (in_array($rol, ["Personal de unidad", "Administrador_unidad"], true)) { ?>
                <a class="menu-tarjeta rojo" href="vacunacion/index.php">
                    <span class="menu-icono"><img src="iconos_menu/03_aplicacion_vacunas.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Aplicación de vacunas</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>
                <?php } ?>

                  <a class="menu-tarjeta morado" href="paloteo/paloteo_general.php">
                    <span class="menu-icono"><img src="iconos_menu/04_paloteo.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Paloteo</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>


                  <a class="menu-tarjeta morado" href="paloteo/paloteo_influenza.php">
                    <span class="menu-icono"><img src="iconos_menu/05_paloteo_influenza.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Paloteo de influenza</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>

                <a class="menu-tarjeta morado" href="paloteo/paloteo_covid.php">
                    <span class="menu-icono"><img src="iconos_menu/06_paloteo_covid19.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Paloteo de COVID-19</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>
                                  <a class="menu-tarjeta morado" href="Informes/mensual_general.php">
                      <span class="menu-icono"><img src="iconos_menu/07_informes_mensuales.png" alt=""></span>
                      <span class="menu-texto">
                          <strong>Informes mensuales</strong>
                      </span>
                      <span class="menu-flecha">›</span>
                  </a>

                <a class="menu-tarjeta verde" href="Informes/anual.php">
                    <span class="menu-icono"><img src="iconos_menu/08_informe_anual.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Informe anual</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>

                <a class="menu-tarjeta turquesa" href="bitacora/index.php">
                    <span class="menu-icono"><img src="iconos_menu/12_bitacora.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Bitacora de aplicaciones</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>

                <?php if (in_array($rol, ["Personal de unidad", "Administrador_unidad"], true)) { ?>
                <a class="menu-tarjeta turquesa" href="exportar_importar/index.php">
                    <span class="menu-icono"><img src="iconos_menu/10_exportar_informacion.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Exportar información</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>

                <a class="menu-tarjeta verde" href="exportar_importar/importar_correcciones.php">
                    <span class="menu-icono"><img src="iconos_menu/11_actualizar_informacion.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Actualizar información</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>

                <a class="menu-tarjeta turquesa" href="exportar_importar/importar_esquema.php">
                    <span class="menu-icono"><img src="iconos_menu/11_actualizar_informacion.png" alt=""></span>
                    <span class="menu-texto"><strong>Importar esquema nuevo</strong></span>
                    <span class="menu-flecha">›</span>
                </a>

                <?php } elseif ($rol === "Supervisor") { ?>
                <a class="menu-tarjeta verde" href="exportar_importar/index.php">
                    <span class="menu-icono"><img src="iconos_menu/11_actualizar_informacion.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Importar información</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>

                <a class="menu-tarjeta naranja" href="exportar_importar/exportar_correcciones.php">
                    <span class="menu-icono"><img src="iconos_menu/10_exportar_informacion.png" alt=""></span>
                    <span class="menu-texto">
                        <strong>Exportar correcciones</strong>
                    </span>
                    <span class="menu-flecha">›</span>
                </a>
                <?php } ?>

            <?php } else { ?>

                <div class="menu-mensaje">
                    <h3>Rol sin opciones configuradas</h3>
                    <p>Consulta con el administrador del sistema.</p>
                </div>

            <?php } ?>

        </section>

        <footer class="menu-pie">
            <span>Sistema de Vacunación</span>

            <a class="menu-salir" href="logout.php">
                Cerrar sesión <span>↗</span>
            </a>
        </footer>

    </main>

</body>
</html>
