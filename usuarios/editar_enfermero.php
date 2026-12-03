<?php
require_once __DIR__ . "/../config/seguridad.php";

if (!isset($_SESSION["id_usuario"])) {
    header("Location: ../login.php");
    exit;
}
if (($_SESSION["nombre_rol"] ?? "") !== "Administrador_unidad") {
    http_response_code(403);
    exit("Esta función está disponible únicamente para el administrador de unidad.");
}
require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/../config/unidad_contexto.php";

// Limita las acciones a cuentas de personal asignadas a la unidad de la sesión.
$conexionUnidad = $conexion;
$unidad = unidadObtenerContexto($conexionUnidad);
$idUnidad = (int)$unidad["id_unidad"];
if (!defined("CENTRAL_CONNECTION_OPTIONAL")) {
    define("CENTRAL_CONNECTION_OPTIONAL", true);
}
require_once __DIR__ . "/../config/conexion_bd_central.php";
$conexionCentral = $conexionCentralDisponible ? $conexion : null;
if (!$conexionCentral) {
    error_log("No se pudo consultar la base central al editar personal de unidad.");
}
$idUsuario = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT);
if ($idUsuario === false || $idUsuario < 1) {
    http_response_code(400);
    exit("La cuenta indicada no es válida.");
}

$stmt = $conexionUnidad->prepare(
    "SELECT u.id_usuario, u.nombre_usuario, u.nombre, u.ap_pat, u.ap_mat,
            (d.id_usuario IS NULL) AS activo
     FROM USUARIO u INNER JOIN ROL r ON r.id_rol = u.id_rol
     LEFT JOIN USUARIO_DESACTIVADO d ON d.id_usuario = u.id_usuario
     WHERE u.id_usuario = ? AND u.id_unidad = ? AND r.nombre_rol = 'Personal de unidad'"
);
if (!$stmt) {
    die("No se pudo consultar la cuenta: " . $conexionUnidad->error);
}
$stmt->bind_param("ii", $idUsuario, $idUnidad);
if (!$stmt->execute()) {
    die("No se pudo consultar la cuenta: " . $stmt->error);
}
$enfermero = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$enfermero) {
    http_response_code(404);
    exit("La cuenta no pertenece a esta unidad o no existe.");
}

$token = hash_hmac("sha256", "editar_enfermero|" . $idUnidad . "|" . $idUsuario, $_SESSION["form_guard_secret"]);
$error = "";
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $recibido = $_POST["token"] ?? null;
    if (!is_string($recibido) || !hash_equals($token, $recibido)) {
        http_response_code(400);
        exit("La solicitud venció. Recarga la página.");
    }
    $accion = $_POST["accion"] ?? "";
    if ($accion === "desactivar" || $accion === "reactivar") {
        if ($accion === "desactivar" && $idUsuario === (int)$_SESSION["id_usuario"]) {
            $error = "No puedes desactivar tu propia cuenta.";
        } elseif ($accion === "desactivar") {
            $stmt = $conexionUnidad->prepare(
                "INSERT INTO USUARIO_DESACTIVADO (id_usuario)
                 SELECT u.id_usuario FROM USUARIO u INNER JOIN ROL r ON r.id_rol = u.id_rol
                 WHERE u.id_usuario = ? AND u.id_unidad = ? AND r.nombre_rol = 'Personal de unidad'"
            );
        } else {
            $stmt = $conexionUnidad->prepare(
                "DELETE d FROM USUARIO_DESACTIVADO d
                 INNER JOIN USUARIO u ON u.id_usuario = d.id_usuario
                 INNER JOIN ROL r ON r.id_rol = u.id_rol
                 WHERE u.id_usuario = ? AND u.id_unidad = ? AND r.nombre_rol = 'Personal de unidad'"
            );
        }
        if ($error === "") {
            if (!$stmt) {
                die("No se pudo preparar el cambio de estado: " . $conexionUnidad->error);
            }
            $stmt->bind_param("ii", $idUsuario, $idUnidad);
            try {
                if (!$stmt->execute()) {
                    $error = "No se pudo cambiar el estado de la cuenta: " . $stmt->error;
                } elseif ($stmt->affected_rows !== 1) {
                    $error = "La cuenta ya cambió o no pertenece a esta unidad. Recarga la página.";
                } else {
                    $stmt->close();
                    header("Location: agregar_enfermero.php?actualizado=1");
                    exit;
                }
            } catch (mysqli_sql_exception $e) {
                if ((int)$e->getCode() === 1062) {
                    $error = "La cuenta ya está desactivada. Recarga la página.";
                } else {
                    throw $e;
                }
            }
            $stmt->close();
        }
    } elseif ($accion === "editar") {
        $nombreUsuario = is_string($_POST["nombre_usuario"] ?? null) ? trim($_POST["nombre_usuario"]) : "";
        $nombre = is_string($_POST["nombre"] ?? null) ? trim($_POST["nombre"]) : "";
        $apPat = is_string($_POST["ap_pat"] ?? null) ? trim($_POST["ap_pat"]) : "";
        $apMat = is_string($_POST["ap_mat"] ?? null) ? trim($_POST["ap_mat"]) : "";
        $contrasenaNueva = $_POST["contrasena"] ?? "";
        if ($nombreUsuario === "" || strlen($nombreUsuario) > 50
            || $nombre === "" || mb_strlen($nombre, "UTF-8") > 100
            || $apPat === "" || mb_strlen($apPat, "UTF-8") > 50
            || $apMat === "" || mb_strlen($apMat, "UTF-8") > 50
            || !is_string($contrasenaNueva)
            || ($contrasenaNueva !== "" && (strlen($contrasenaNueva) < 8 || strlen($contrasenaNueva) > 4096))) {
            $error = "Revisa los datos. Si cambias la contraseña, debe tener al menos 8 caracteres.";
        }
        $enfermero = array_merge($enfermero, [
            "nombre_usuario" => $nombreUsuario, "nombre" => $nombre, "ap_pat" => $apPat, "ap_mat" => $apMat
        ]);
        if ($error === "") {
            foreach (array_filter([$conexionUnidad, $conexionCentral]) as $base) {
                $sql = $base === $conexionUnidad
                    ? "SELECT 1 FROM USUARIO WHERE nombre_usuario = ? AND id_usuario <> ? LIMIT 1"
                    : "SELECT 1 FROM USUARIO WHERE nombre_usuario = ? LIMIT 1";
                $stmt = $base->prepare($sql);
                if (!$stmt) {
                    die("No se pudo validar el nombre de usuario: " . $base->error);
                }
                if ($base === $conexionUnidad) {
                    $stmt->bind_param("si", $nombreUsuario, $idUsuario);
                } else {
                    $stmt->bind_param("s", $nombreUsuario);
                }
                if (!$stmt->execute()) {
                    die("No se pudo validar el nombre de usuario: " . $stmt->error);
                }
                $duplicado = $stmt->get_result()->num_rows > 0;
                $stmt->close();
                if ($duplicado) {
                    $error = "Ese nombre de usuario ya está registrado.";
                    break;
                }
            }
        }
        if ($error === "") {
            $sql = "UPDATE USUARIO u INNER JOIN ROL r ON r.id_rol = u.id_rol
                    SET u.nombre_usuario = ?, u.nombre = ?, u.ap_pat = ?, u.ap_mat = ?"
                . ($contrasenaNueva !== "" ? ", u.contrasena = ?" : "")
                . " WHERE u.id_usuario = ? AND u.id_unidad = ? AND r.nombre_rol = 'Personal de unidad'";
            $stmt = $conexionUnidad->prepare($sql);
            if (!$stmt) {
                die("No se pudo preparar la actualización: " . $conexionUnidad->error);
            }
            if ($contrasenaNueva !== "") {
                $hash = password_hash($contrasenaNueva, PASSWORD_DEFAULT);
                $stmt->bind_param("sssssii", $nombreUsuario, $nombre, $apPat, $apMat, $hash, $idUsuario, $idUnidad);
            } else {
                $stmt->bind_param("ssssii", $nombreUsuario, $nombre, $apPat, $apMat, $idUsuario, $idUnidad);
            }
            if (!$stmt->execute()) {
                $error = "No se pudo actualizar la cuenta: " . $stmt->error;
                $stmt->close();
            } else {
                $afectados = $stmt->affected_rows;
                $stmt->close();
                if ($afectados === 0) {
                    $stmt = $conexionUnidad->prepare(
                        "SELECT 1 FROM USUARIO u INNER JOIN ROL r ON r.id_rol = u.id_rol
                         WHERE u.id_usuario = ? AND u.id_unidad = ? AND r.nombre_rol = 'Personal de unidad'"
                    );
                    if (!$stmt) {
                        die("No se pudo comprobar la cuenta: " . $conexionUnidad->error);
                    }
                    $stmt->bind_param("ii", $idUsuario, $idUnidad);
                    if (!$stmt->execute()) {
                        die("No se pudo comprobar la cuenta: " . $stmt->error);
                    }
                    $existe = $stmt->get_result()->num_rows === 1;
                    $stmt->close();
                    if (!$existe) {
                        $error = "La cuenta ya no pertenece a esta unidad.";
                    }
                }
                if ($error === "") {
                    if ($idUsuario === (int)$_SESSION["id_usuario"]) {
                        $_SESSION["nombre_usuario"] = $nombreUsuario;
                        $_SESSION["nombre"] = $nombre;
                    }
                    header("Location: agregar_enfermero.php?actualizado=1");
                    exit;
                }
            }
        }
    } else {
        http_response_code(400);
        $error = "La acción solicitada no es válida.";
    }
}
$escapar = static fn($valor): string => htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrar enfermero</title>
    <link rel="stylesheet" href="../css/estilos.css"><link rel="stylesheet" href="../css/gestion_admin.css">
</head>
<body class="gestion-admin">
<main class="gestion-contenedor">
    <header class="gestion-encabezado">
        <div class="gestion-encabezado-texto">
            <span class="gestion-etiqueta">ADMINISTRADOR DE UNIDAD</span>
            <h1>Administrar enfermero</h1>
            <p>Unidad: <?php echo $escapar($unidad["nombre_unidad"]); ?>. Estado: <?php echo (int)$enfermero["activo"] === 1 ? "Activa" : "Desactivada"; ?>.</p>
        </div>
        <a class="gestion-volver" href="agregar_enfermero.php">Volver a enfermeros</a>
    </header>
    <?php if ($error !== ""): ?><p class="gestion-mensaje-error" role="alert"><?php echo $escapar($error); ?></p><?php endif; ?>
    <?php if (!$conexionCentral): ?><p class="configuracion-alerta">La base central no está disponible en este equipo; no se pueden comprobar nombres de usuario de esa base.</p><?php endif; ?>
    <form class="gestion-formulario" method="post">
        <input type="hidden" name="token" value="<?php echo $escapar($token); ?>">
        <input type="hidden" name="accion" value="editar">
        <label for="nombre_usuario">Nombre de usuario</label>
        <input id="nombre_usuario" name="nombre_usuario" maxlength="50" value="<?php echo $escapar($enfermero["nombre_usuario"]); ?>" required>
        <label for="nombre">Nombre</label>
        <input id="nombre" name="nombre" maxlength="100" value="<?php echo $escapar($enfermero["nombre"]); ?>" required>
        <label for="ap_pat">Apellido paterno</label>
        <input id="ap_pat" name="ap_pat" maxlength="50" value="<?php echo $escapar($enfermero["ap_pat"]); ?>" required>
        <label for="ap_mat">Apellido materno</label>
        <input id="ap_mat" name="ap_mat" maxlength="50" value="<?php echo $escapar($enfermero["ap_mat"]); ?>" required>
        <label for="contrasena">Nueva contraseña (opcional)</label>
        <input id="contrasena" name="contrasena" type="password" minlength="8" maxlength="4096" autocomplete="new-password">
        <button type="submit">Guardar cambios</button>
    </form>
    <?php if ((int)$enfermero["activo"] !== 1 || $idUsuario !== (int)$_SESSION["id_usuario"]): ?>
    <form class="gestion-formulario" method="post" onsubmit="return confirm('¿Confirmas el cambio de estado de esta cuenta?');">
        <input type="hidden" name="token" value="<?php echo $escapar($token); ?>">
        <input type="hidden" name="accion" value="<?php echo (int)$enfermero["activo"] === 1 ? "desactivar" : "reactivar"; ?>">
        <p>Desactivar impide el acceso y conserva el historial de la cuenta.</p>
        <button type="submit"><?php echo (int)$enfermero["activo"] === 1 ? "Desactivar cuenta" : "Reactivar cuenta"; ?></button>
    </form>
    <?php endif; ?>
</main>
</body>
</html>
