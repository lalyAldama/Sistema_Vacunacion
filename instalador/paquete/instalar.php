<?php
// Restringe el instalador al equipo local y prepara las bases y credenciales iniciales.
if (!in_array($_SERVER["REMOTE_ADDR"] ?? "", ["127.0.0.1", "::1"], true)
    || !preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(?::\d+)?$/i', $_SERVER["HTTP_HOST"] ?? "")) {
    http_response_code(403);
    exit("La instalacion solo esta disponible desde esta computadora.");
}
ini_set("session.use_strict_mode", "1");
session_set_cookie_params(["httponly" => true, "samesite" => "Strict"]);
session_start();
require_once __DIR__ . "/config/conexion_instalacion.php";
require_once __DIR__ . "/preparacion_funciones.php";
if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit("Se necesita PHP 8.1 o superior en XAMPP.");
}
foreach (["mysqli", "mbstring", "zip", "dom", "calendar"] as $extension) {
    if (!extension_loaded($extension)) {
        http_response_code(500);
        exit("Falta la extension de PHP: " . htmlspecialchars($extension, ENT_QUOTES, "UTF-8"));
    }
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$configuracion = conexionRutaConfiguracion();
if (file_exists($configuracion)) {
    http_response_code(403);
    exit("El sistema ya esta configurado. No se modifico ninguna base.");
}
if (!isset($_SESSION["token_instalacion"])) {
    $_SESSION["token_instalacion"] = bin2hex(random_bytes(32));
}
$error = "";
$exito = false;
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $archivo = null;
    try {
        $token = $_POST["token"] ?? "";
        $codigo = $_POST["codigo"] ?? "";
        if (!is_string($token) || !hash_equals($_SESSION["token_instalacion"], $token)) {
            throw new InvalidArgumentException("La solicitud vencio. Recarga la pagina.");
        }
        if (!is_string($codigo) || !preg_match('/^[0-9a-f]{32}$/D', $codigo)) {
            throw new InvalidArgumentException("El codigo de instalacion no es valido.");
        }
        $archivo = @fopen(inicializacionRutaAutorizacion(), "r+");
        if (!$archivo || !flock($archivo, LOCK_EX)) {
            throw new InvalidArgumentException("Primero habilita la instalacion con la ventana de activacion.");
        }
        $autorizacion = json_decode(stream_get_contents($archivo), true);
        if (!is_array($autorizacion) || !isset($autorizacion["hash"], $autorizacion["vence"])
            || !is_string($autorizacion["hash"]) || $autorizacion["vence"] < time()
            || !hash_equals($autorizacion["hash"], hash("sha256", $codigo))) {
            throw new InvalidArgumentException("El codigo es incorrecto, ya se uso o vencio.");
        }
        $tipo = $_POST["tipo"] ?? "";
        $usuarioMysql = $_POST["mysql_usuario"] ?? null;
        $contrasenaMysql = $_POST["mysql_contrasena"] ?? null;
        if (!is_string($tipo) || !is_string($usuarioMysql) || !is_string($contrasenaMysql)) {
            throw new InvalidArgumentException("Completa los datos de instalacion.");
        }
        if (trim($usuarioMysql) === "") {
            throw new InvalidArgumentException("Indica un usuario de MySQL local.");
        }
        inicializacionVerificarDatos($_POST);
        $credenciales = [
            "servidor" => "localhost",
            "usuario" => trim($usuarioMysql),
            "contrasena" => $contrasenaMysql
        ];
        $conexion = new mysqli(
            $credenciales["servidor"],
            $credenciales["usuario"],
            $credenciales["contrasena"]
        );
        $conexion->set_charset("utf8mb4");
        try {
            preparacionEjecutar(
                $conexion,
                $tipo,
                $_POST,
                ["unidad" => "bd_unidad_vacunacion", "central" => "bd_central_vacunacion"],
                __DIR__ . "/instalador_datos",
                $configuracion
            );
        } finally {
            $conexion->close();
        }
        rewind($archivo);
        if (!ftruncate($archivo, 0) || !fflush($archivo)) {
            error_log("No se pudo invalidar el codigo de instalacion.");
        }
        $exito = true;
    } catch (mysqli_sql_exception $e) {
        error_log("Error de base de datos durante la instalacion: " . $e->getMessage());
        $error = "No se pudo completar la instalacion. Revisa MySQL, sus permisos y el registro de errores de PHP. "
            . "Si el error ocurrio despues de crear las bases, estas pueden estar incompletas; no las elimines sin revisar.";
        http_response_code(500);
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        http_response_code(400);
    } catch (RuntimeException $e) {
        $error = $e->getMessage() . " Si el error ocurrio despues de crear las bases, estas pueden estar incompletas; no las elimines sin revisar.";
        http_response_code(400);
    } catch (Throwable $e) {
        error_log("Error durante la instalacion: " . $e->getMessage());
        $error = "No se pudo completar la instalacion. Revisa MySQL, sus permisos y el registro de errores de PHP. "
            . "Si el error ocurrio despues de crear las bases, estas pueden estar incompletas; no las elimines sin revisar.";
        http_response_code(500);
    } finally {
        if (is_resource($archivo)) {
            flock($archivo, LOCK_UN);
            fclose($archivo);
        }
    }
}
$h = static fn($valor): string => htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instalar Sistema de Vacunación</title>
    <link rel="stylesheet" href="css/estilos.css">
    <link rel="stylesheet" href="css/gestion_admin.css">
</head>
<body class="gestion-admin">
<main class="gestion-contenedor">
    <header class="gestion-encabezado">
        <div class="gestion-encabezado-texto">
            <h1>Instalar Sistema de Vacunación</h1>
            <p>Preparación inicial de esta computadora.</p>
        </div>
    </header>
    <?php if ($exito): ?>
        <p role="status">Instalación completada. Ya puedes iniciar sesión.</p>
        <a class="btn" href="login.php">Iniciar sesión</a>
    <?php else: ?>
        <?php if ($error !== ""): ?><p role="alert"><?php echo $h($error); ?></p><?php endif; ?>
        <p>Inicia Apache y MySQL en XAMPP. Introduce el código que aparece en la ventana de activación.</p>
        <p>Se crearán dos bases nuevas. Si alguna ya existe, el proceso se detendrá sin modificarla.</p>
        <p>El usuario de MySQL debe poder crear bases y usuarios y conceder permisos. Se creará una cuenta exclusiva para el sistema; su contraseña se guardará fuera de la carpeta pública de XAMPP. Protege esa carpeta frente a otros usuarios del equipo.</p>
        <form class="gestion-formulario" method="post" autocomplete="off">
            <input type="hidden" name="token" value="<?php echo $h($_SESSION["token_instalacion"]); ?>">
            <label for="codigo">Código de activación</label>
            <input id="codigo" name="codigo" required minlength="32" maxlength="32">
            <label for="tipo">Tipo de instalación</label>
            <select id="tipo" name="tipo" required>
                <option value="">Selecciona</option>
                <option value="sede">Sede central</option>
                <option value="unidad">Unidad de salud</option>
            </select>
            <label for="mysql_usuario">Usuario de MySQL</label>
            <input id="mysql_usuario" name="mysql_usuario" required maxlength="128" autocomplete="off">
            <label for="mysql_contrasena">Contraseña de MySQL (déjala vacía si no tiene)</label>
            <input id="mysql_contrasena" name="mysql_contrasena" type="password" autocomplete="new-password">
            <label for="unidad">Nombre de la sede o unidad</label>
            <input id="unidad" name="unidad" maxlength="150" required>
            <label for="usuario">Usuario administrador del sistema</label>
            <input id="usuario" name="usuario" maxlength="50" required>
            <label for="nombre">Nombre</label>
            <input id="nombre" name="nombre" maxlength="100" required>
            <label for="ap_pat">Apellido paterno</label>
            <input id="ap_pat" name="ap_pat" maxlength="50" required>
            <label for="ap_mat">Apellido materno</label>
            <input id="ap_mat" name="ap_mat" maxlength="50" required>
            <label for="contrasena">Contraseña del administrador (8 a 72 bytes)</label>
            <input id="contrasena" name="contrasena" type="password" minlength="8" maxlength="72" required autocomplete="new-password">
            <label for="confirmacion">Confirma la contraseña</label>
            <input id="confirmacion" name="confirmacion" type="password" minlength="8" maxlength="72" required autocomplete="new-password">
            <button type="submit">Crear instalación</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
