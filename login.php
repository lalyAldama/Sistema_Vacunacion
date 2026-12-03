<?php
require_once __DIR__ . "/config/seguridad.php";
require_once __DIR__ . "/config/conexion_unidad.php";
require_once __DIR__ . "/usuarios/enfermeros_funciones.php";

// Las cuentas de coordinación se autentican en la base central; el personal, en la base de su unidad.
$mensaje = isset($_GET["sesion"]) && $_GET["sesion"] === "expirada"
    ? "Tu sesión expiró. Inicia sesión nuevamente."
    : "";
if (($_GET["sesion"] ?? "") === "desactivada") {
    $mensaje = "La cuenta ya no está activa. Consulta con el personal de tu unidad.";
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    define("CENTRAL_CONNECTION_OPTIONAL", true);
    require_once __DIR__ . "/config/conexion_bd_central.php";
    $conexionCentral = $conexionCentralDisponible ? $conexion : null;
    if (!$conexionCentral) {
        error_log("No se pudo conectar a la base central durante el inicio de sesión.");
    }

    $nombre_usuario = is_string($_POST["nombre_usuario"] ?? null)
        ? trim($_POST["nombre_usuario"])
        : "";
    $contrasena = is_string($_POST["contrasena"] ?? null)
        ? $_POST["contrasena"]
        : "";

    $sql = "SELECT
            u.id_usuario,
            u.nombre_usuario,
            u.contrasena,
            u.nombre,
            u.id_rol,
            r.nombre_rol
            FROM USUARIO u
            INNER JOIN ROL r
                ON u.id_rol = r.id_rol
            WHERE u.nombre_usuario = ?";

    $autenticarEnBase = static function (
        mysqli $conexionAutenticacion,
        string $nombreUsuario
    ) use ($sql) {
        // La misma consulta parametrizada se usa para comprobar las credenciales en cualquiera de las bases.
        $stmt = $conexionAutenticacion->prepare($sql);
        if (!$stmt) {
            http_response_code(500);
            exit("No fue posible validar las credenciales.");
        }
        $stmt->bind_param("s", $nombreUsuario);
        if (!$stmt->execute()) {
            http_response_code(500);
            exit("No fue posible validar las credenciales.");
        }
        $resultado = $stmt->get_result();
        $usuario = $resultado->fetch_assoc();
        $stmt->close();
        return $usuario ?: null;
    };

    $usuarioCentral = $nombre_usuario === "" || !$conexionCentral
        ? null
        : $autenticarEnBase($conexionCentral, $nombre_usuario);
    $rolCentralEsCoordinador = $usuarioCentral
        && in_array($usuarioCentral["nombre_rol"], ["Administrador", "Supervisor"], true);

    if ($rolCentralEsCoordinador) {
        if (password_verify($contrasena, $usuarioCentral["contrasena"])) {
            $usuario = $usuarioCentral;
        } else {
            $usuario = null;
        }
    } else {
        try {
            $conexionLocal = conexionAbrirUnidad();
            enfermerosAsegurarTabla($conexionLocal);
            $usuarioLocal = $nombre_usuario === ""
                ? null
                : $autenticarEnBase($conexionLocal, $nombre_usuario);
            $rolLocalEsPersonal = $usuarioLocal
                && in_array($usuarioLocal["nombre_rol"], ["Personal de unidad", "Administrador_unidad"], true);
            $usuario = $rolLocalEsPersonal
                && password_verify($contrasena, $usuarioLocal["contrasena"])
                && enfermerosCuentaActiva($conexionLocal, (int)$usuarioLocal["id_usuario"], $usuarioLocal["nombre_rol"])
                    ? $usuarioLocal
                    : null;
        } catch (mysqli_sql_exception | RuntimeException $error) {
            error_log("No se pudo acceder a la base de unidad durante el inicio de sesión: " . $error->getMessage());
            http_response_code(503);
            exit("No fue posible consultar la base de datos de la unidad. Contacta al administrador del sistema.");
        }
    }

    if ($usuario) {
        session_regenerate_id(true);
        $_SESSION["id_usuario"] = $usuario["id_usuario"];
        $_SESSION["nombre_usuario"] = $usuario["nombre_usuario"];
        $_SESSION["nombre"] = $usuario["nombre"];
        $_SESSION["id_rol"] = $usuario["id_rol"];
        $_SESSION["nombre_rol"] = $usuario["nombre_rol"];
        $_SESSION["ultima_actividad"] = time();

        header("Location: menu.php");
        exit();
    } else {
        if (!$conexionCentral) {
            http_response_code(503);
            $mensaje = "No fue posible consultar la base central. Inténtalo más tarde o contacta al administrador del sistema.";
        } else {
            $mensaje = "Usuario o contraseña incorrectos.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar sesión | VacuWeb</title>

    <link rel="stylesheet" href="css/login.css">
</head>

<body class="login-body">

    <main class="login-contenedor">

        <header class="login-encabezado">
            <div class="login-logo">
                <svg viewBox="0 0 48 48" aria-hidden="true" focusable="false">
                    <path d="m31 6 11 11M27 10l11 11M34 14 17 31" />
                    <path d="m23 25 7 7-7 7-7-7 7-7Z" />
                    <path d="m16 32-8 8m5-2 3 3m-6-6 3 3M32 6l10 10M19 29l4 4m0-8 4 4" />
                </svg>
            </div>

            <h1>VacuWeb</h1>
            <p>DISTRITO III</p>

            <div class="login-linea"></div>
        </header>

        <section class="login-panel">

            <div class="login-introduccion">

                <h2>¡Bienvenido!</h2>

                <p>
                    Ingresa tus credenciales para continuar.
                </p>
            </div>

            <?php if ($mensaje != "") { ?>
                <div class="login-error" role="alert">
                    <span aria-hidden="true">!</span>
                    <p>
                        <?php
                        echo htmlspecialchars(
                            $mensaje,
                            ENT_QUOTES,
                            "UTF-8"
                        );
                        ?>
                    </p>
                </div>
            <?php } ?>

            <form method="POST" action="login.php" class="login-formulario">

                <div class="login-campo">
                    <label for="nombre_usuario">
                        Nombre de usuario
                    </label>

                    <input
                        type="text"
                        id="nombre_usuario"
                        name="nombre_usuario"
                        placeholder="Escribe tu usuario"
                        autocomplete="username"
                        required
                    >
                </div>

                <div class="login-campo">
                    <label for="contrasena">
                        Contraseña
                    </label>

                    <input
                        type="password"
                        id="contrasena"
                        name="contrasena"
                        placeholder="Escribe tu contraseña"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit" class="login-boton">
                    Iniciar sesión
                </button>

            </form>

            <div class="login-separador">
                <span></span>
                <span class="login-separador-icono">✚</span>
                <span></span>
            </div>

        </section>

        <footer class="login-footer">
            Sistema de Vacunación
            <span>·</span>
            Jurisdicción Sanitaria
        </footer>

    </main>

</body>
</html>
