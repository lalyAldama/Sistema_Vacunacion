<?php
// Ejecuta escenarios aislados de alta, edición, activación y permisos de las cuentas de unidad.
if (isset($argv[1])) {
    $_SERVER["REQUEST_METHOD"] = "GET";
    $_SERVER["SCRIPT_NAME"] = "/usuarios/editar_enfermero.php";
    require_once __DIR__ . "/../config/seguridad.php";
    $_SESSION["id_usuario"] = 1;
    $_SESSION["nombre_rol"] = "Administrador_unidad";
    require_once __DIR__ . "/../config/conexion.php";
    require_once __DIR__ . "/../usuarios/enfermeros_funciones.php";
    $conexion->query("CREATE TEMPORARY TABLE ROL (id_rol INT PRIMARY KEY, nombre_rol VARCHAR(50)) ENGINE=InnoDB");
    $conexion->query("CREATE TEMPORARY TABLE UNIDAD (id_unidad INT PRIMARY KEY, nombre_unidad VARCHAR(50)) ENGINE=InnoDB");
    $conexion->query("CREATE TEMPORARY TABLE USUARIO (id_usuario INT PRIMARY KEY, nombre_usuario VARCHAR(50) UNIQUE, contrasena VARCHAR(255), nombre VARCHAR(100), ap_pat VARCHAR(50), ap_mat VARCHAR(50), id_rol INT, id_unidad INT) ENGINE=InnoDB");
    $conexion->query("CREATE TEMPORARY TABLE USUARIO_DESACTIVADO (id_usuario INT PRIMARY KEY) ENGINE=InnoDB");
    $conexion->query("CREATE TEMPORARY TABLE APLICACION_VACUNA (id_aplicacion_vacuna INT PRIMARY KEY, id_usuario INT) ENGINE=InnoDB");
    $conexion->query("INSERT INTO ROL VALUES (1,'Personal de unidad'),(2,'Administrador_unidad')");
    $conexion->query("INSERT INTO UNIDAD VALUES (1,'Unidad ficticia'),(2,'Otra unidad')");
    $conexion->query("INSERT INTO USUARIO VALUES (1,'prueba_actor_xyz','original','Actor','Falso','Prueba',2,1),(2,'prueba_objetivo_xyz','original','Objetivo','Falso','Prueba',1,1),(3,'prueba_otra_xyz','original','Otro','Falso','Prueba',1,2)");
    $conexion->query("INSERT INTO APLICACION_VACUNA VALUES (1,2)");
    $caso = $argv[1];
    $rolesNoPermitidos = [
        "personal" => "Personal de unidad",
        "administrador" => "Administrador",
        "supervisor" => "Supervisor"
    ];
    $rolCaso = str_replace("alta-", "", $caso);
    if (isset($rolesNoPermitidos[$rolCaso])) {
        $_SESSION["nombre_rol"] = $rolesNoPermitidos[$rolCaso];
    }
    if ($caso === "reactivar") {
        $conexion->query("INSERT INTO USUARIO_DESACTIVADO VALUES (2)");
    }
    $id = $caso === "otra-unidad" ? 3 : ($caso === "propia" ? 1 : 2);
    $_GET["id"] = (string)$id;
    $_SERVER["REQUEST_METHOD"] = "POST";
    $_POST = [
        "token" => hash_hmac("sha256", "editar_enfermero|1|" . $id, $_SESSION["form_guard_secret"]),
        "accion" => in_array($caso, ["desactivar", "reactivar", "propia"], true)
            ? ($caso === "reactivar" ? "reactivar" : "desactivar") : "editar",
        "nombre_usuario" => $caso === "duplicado" ? "prueba_actor_xyz" : "prueba_editado_xyz",
        "nombre" => "Nuevo", "ap_pat" => "Falso", "ap_mat" => "Prueba",
        "contrasena" => $caso === "contrasena" ? "clave-ficticia-123" : ""
    ];
    if ($caso === "token") {
        $_POST["token"] = "incorrecto";
    }
    ob_start();
    register_shutdown_function(static function () use ($conexion): void {
        $pagina = ob_get_clean();
        $datos = $conexion->query("SELECT nombre_usuario,nombre,contrasena FROM USUARIO WHERE id_usuario=2")->fetch_assoc();
        $desactivados = (int)$conexion->query("SELECT COUNT(*) AS n FROM USUARIO_DESACTIVADO")->fetch_assoc()["n"];
        echo json_encode([
            "pagina" => base64_encode($pagina),
            "usuario" => $datos["nombre_usuario"],
            "nombre" => $datos["nombre"],
            "contrasena_original" => $datos["contrasena"] === "original",
            "contrasena_nueva" => password_verify("clave-ficticia-123", $datos["contrasena"]),
            "desactivados" => $desactivados,
            "aplicaciones" => (int)$conexion->query("SELECT COUNT(*) n FROM APLICACION_VACUNA WHERE id_usuario=2")->fetch_assoc()["n"],
            "activa" => enfermerosCuentaActiva($conexion, 2)
        ], JSON_THROW_ON_ERROR);
    });
    require __DIR__ . (str_starts_with($caso, "alta-")
        ? "/../usuarios/agregar_enfermero.php" : "/../usuarios/editar_enfermero.php");
    exit;
}

/** Detiene el caso de prueba cuando una condición esperada no se cumple. */
function verificarEnfermeros(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException($mensaje);
    }
}
foreach (["editar", "contrasena", "duplicado", "desactivar", "reactivar", "propia", "otra-unidad", "token",
    "personal", "administrador", "supervisor", "alta-personal", "alta-administrador", "alta-supervisor"] as $caso) {
    $proceso = proc_open([PHP_BINARY, "-d", "display_startup_errors=0", "-d", "display_errors=0", __FILE__, $caso], [
        0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]
    ], $tuberias);
    verificarEnfermeros(is_resource($proceso), "No se pudo iniciar el caso " . $caso);
    fclose($tuberias[0]);
    $salida = stream_get_contents($tuberias[1]);
    $errores = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    verificarEnfermeros(proc_close($proceso) === 0, "Falló el caso " . $caso . ": " . $errores);
    $resultado = json_decode($salida, true, 512, JSON_THROW_ON_ERROR);
    $resultado["pagina"] = base64_decode($resultado["pagina"], true);
    verificarEnfermeros($resultado["aplicaciones"] === 1, "No se conservó el historial: " . $caso);
    if ($caso === "editar" || $caso === "contrasena") {
        verificarEnfermeros($resultado["usuario"] === "prueba_editado_xyz" && $resultado["nombre"] === "Nuevo", "No se editó la cuenta.");
        verificarEnfermeros($caso === "editar" ? $resultado["contrasena_original"] : $resultado["contrasena_nueva"], "Contraseña incorrecta.");
    } elseif ($caso === "desactivar") {
        verificarEnfermeros($resultado["desactivados"] === 1 && !$resultado["activa"], "No se desactivó la cuenta.");
    } elseif ($caso === "reactivar") {
        verificarEnfermeros($resultado["desactivados"] === 0 && $resultado["activa"], "No se reactivó la cuenta.");
    } else {
        verificarEnfermeros($resultado["usuario"] === "prueba_objetivo_xyz" && $resultado["desactivados"] === 0, "Se modificó una cuenta indebidamente: " . $caso);
        $mensajes = ["duplicado" => "ya está registrado", "propia" => "no pertenece",
            "otra-unidad" => "no pertenece", "token" => "solicitud venció"];
        $mensajeEsperado = $mensajes[$caso] ?? "únicamente para el administrador de unidad";
        verificarEnfermeros(str_contains($resultado["pagina"], $mensajeEsperado), "No se mostró el rechazo esperado: " . $caso);
    }
}
foreach (["Personal de unidad", "Administrador_unidad"] as $rolSesion) {
foreach (["activa", "desactivada", "error", "rol-cambiado"] as $caso) {
    $proceso = proc_open([PHP_BINARY, "-n", __DIR__ . "/enfermeros_sesion.php", $caso, $rolSesion], [
        0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]
    ], $tuberias);
    verificarEnfermeros(is_resource($proceso), "No se pudo iniciar la prueba de sesión.");
    fclose($tuberias[0]);
    $salida = stream_get_contents($tuberias[1]);
    $errores = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    verificarEnfermeros(proc_close($proceso) === 0, "Falló la sesión " . $caso . ": " . $errores);
    $inicioJson = strpos($salida, '{"continuo"');
    verificarEnfermeros($inicioJson !== false, "Falta el resultado de la sesión " . $caso);
    $resultado = json_decode(substr($salida, $inicioJson), true, 512, JSON_THROW_ON_ERROR);
    verificarEnfermeros($resultado["continuo"] === ($caso === "activa"), "La sesión no se bloqueó correctamente: " . $caso);
    if ($caso === "desactivada") {
        verificarEnfermeros(!$resultado["sesion"], "No se cerró la sesión desactivada.");
    }
    if ($caso === "error") {
        verificarEnfermeros($resultado["codigo"] === 503, "No se notificó el fallo de base de datos.");
    }
}
}
foreach (["Personal de unidad", "Administrador_unidad"] as $rolLogin) {
foreach (["activa", "desactivada", "incorrecta"] as $caso) {
    $proceso = proc_open([PHP_BINARY, "-n", __DIR__ . "/enfermeros_login.php", $caso, $rolLogin], [
        0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]
    ], $tuberias);
    verificarEnfermeros(is_resource($proceso), "No se pudo iniciar la prueba de acceso.");
    fclose($tuberias[0]);
    $salida = stream_get_contents($tuberias[1]);
    $errores = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    verificarEnfermeros(proc_close($proceso) === 0, "Falló el acceso " . $caso . ": " . $errores);
    $marca = "RESULTADO_LOGIN:";
    $posicion = strpos($salida, $marca);
    verificarEnfermeros($posicion !== false, "Falta el resultado del acceso " . $caso);
    $resultado = json_decode(substr($salida, $posicion + strlen($marca)), true, 512, JSON_THROW_ON_ERROR);
    verificarEnfermeros($resultado["sesion"] === ($caso === "activa"), "Acceso incorrecto: " . $caso);
}
}
foreach (["Personal de unidad", "Administrador_unidad"] as $rolMenu) {
    $proceso = proc_open([PHP_BINARY, "-n", __DIR__ . "/enfermeros_menu.php", $rolMenu], [
        0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]
    ], $tuberias);
    verificarEnfermeros(is_resource($proceso), "No se pudo iniciar la prueba del menú.");
    fclose($tuberias[0]);
    $pagina = stream_get_contents($tuberias[1]);
    $errores = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    verificarEnfermeros(proc_close($proceso) === 0, "Falló el menú: " . $errores);
    verificarEnfermeros(str_contains($pagina, "usuarios/agregar_enfermero.php") === ($rolMenu === "Administrador_unidad"),
        "El acceso de enfermeros aparece en el rol equivocado.");
    foreach (["censo/index.php", "vacunacion/index.php", "exportar_importar/index.php",
        "exportar_importar/importar_correcciones.php", "exportar_importar/importar_esquema.php"] as $modulo) {
        verificarEnfermeros(str_contains($pagina, $modulo), "Falta el módulo " . $modulo . " para " . $rolMenu);
    }
}
foreach (["guardar", "guardar-sin-unidad", "editar", "eliminar"] as $casoSede) {
    $proceso = proc_open([PHP_BINARY, "-n", __DIR__ . "/enfermeros_sede.php", $casoSede], [
        0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]
    ], $tuberias);
    verificarEnfermeros(is_resource($proceso), "No se pudo iniciar la prueba de sede.");
    fclose($tuberias[0]);
    $salida = stream_get_contents($tuberias[1]);
    $errores = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    verificarEnfermeros(proc_close($proceso) === 0, "Falló la prueba de sede: " . $errores);
    $marca = "RESULTADO_SEDE:";
    $posicion = strpos($salida, $marca);
    verificarEnfermeros($posicion !== false, "Falta el resultado de sede.");
    $resultado = json_decode(substr($salida, $posicion + strlen($marca)), true, 512, JSON_THROW_ON_ERROR);
    if ($casoSede === "guardar-sin-unidad") {
        verificarEnfermeros($resultado["escrituras"] === 1 && $resultado["codigo"] === 302,
            "La sede no pudo crear un supervisor sin base local.");
    } elseif ($casoSede === "guardar") {
        verificarEnfermeros($resultado["escrituras"] === 0, "La sede pudo modificar enfermeros.");
        verificarEnfermeros($resultado["roles_filtrados"] && str_contains($salida, "Revisa los datos"),
            "La sede no rechazó el alta de personal.");
    } else {
        verificarEnfermeros($resultado["escrituras"] === 0, "La sede pudo modificar enfermeros.");
        verificarEnfermeros($resultado["codigo"] === 403, "La sede pudo acceder al usuario de unidad.");
    }
}
echo "Correcto: edición, contraseña, duplicados, desactivación, reactivación y permisos.\n";
