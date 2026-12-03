<?php
// Inicializa una base local o central después de validar la autorización de un solo uso.
if (!in_array($_SERVER["REMOTE_ADDR"] ?? "", ["127.0.0.1", "::1"], true)) {
    http_response_code(403);
    exit("La inicialización solo está disponible desde la computadora del servidor.");
}
require_once __DIR__ . "/config/seguridad.php";
require_once __DIR__ . "/config/inicializacion_funciones.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";
$exito = false;
$tipo = $_POST["tipo"] ?? "";
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $token = $_POST["token"] ?? "";
    $codigo = $_POST["codigo"] ?? "";
    $archivo = null;
    try {
        if (!is_string($token) || !hash_equals(hash_hmac("sha256", "inicializar", $_SESSION["form_guard_secret"]), $token)) {
            throw new InvalidArgumentException("La solicitud venció. Recarga la página.");
        }
        if (!is_string($codigo) || !preg_match('/^[0-9a-f]{32}$/', $codigo)) {
            throw new InvalidArgumentException("El código de inicialización no es válido.");
        }
        $archivo = @fopen(inicializacionRutaAutorizacion(), "r+");
        if (!$archivo || !flock($archivo, LOCK_EX)) {
            throw new InvalidArgumentException("Primero habilita la inicialización desde PowerShell.");
        }
        $autorizacion = json_decode(stream_get_contents($archivo), true);
        if (!is_array($autorizacion) || !isset($autorizacion["hash"], $autorizacion["vence"])
            || !is_string($autorizacion["hash"]) || $autorizacion["vence"] < time()
            || !hash_equals($autorizacion["hash"], hash("sha256", $codigo))) {
            throw new InvalidArgumentException("El código es incorrecto, ya se usó o venció.");
        }
        if (!is_string($tipo) || !in_array($tipo, ["sede", "unidad"], true)) {
            throw new InvalidArgumentException("Selecciona sede o unidad.");
        }
        inicializacionVerificarDatos($_POST);
        if ($tipo === "sede") {
            require __DIR__ . "/config/conexion_bd_central.php";
        } else {
            require_once __DIR__ . "/config/conexion_unidad.php";
            $conexion = conexionAbrirUnidad();
        }
        inicializacionEjecutar($conexion, $tipo, $_POST);
        $conexion->close();
        rewind($archivo);
        if (!ftruncate($archivo, 0) || !fflush($archivo)) {
            error_log("No se pudo invalidar la autorización de inicialización; la base quedó bloqueada por su marcador.");
        }
        $exito = true;
    } catch (mysqli_sql_exception $e) {
        error_log("Error de base de datos al inicializar el sistema: " . $e->getMessage());
        $error = "No se pudo inicializar. Comprueba la conexión, estructura y permisos de la base.";
        http_response_code(500);
    } catch (InvalidArgumentException | RuntimeException $e) {
        $error = $e->getMessage();
        http_response_code(400);
    } catch (Throwable $e) {
        error_log("Error al inicializar el sistema: " . $e->getMessage());
        $error = "No se pudo inicializar. Comprueba la conexión, estructura y permisos de la base.";
        http_response_code(500);
    } finally {
        if (is_resource($archivo)) {
            flock($archivo, LOCK_UN);
            fclose($archivo);
        }
    }
}
$escapar = static fn($valor): string => htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
$token = hash_hmac("sha256", "inicializar", $_SESSION["form_guard_secret"]);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inicializar el sistema</title>
    <link rel="stylesheet" href="css/estilos.css">
    <link rel="stylesheet" href="css/gestion_admin.css">
</head>
<body class="gestion-admin">
<main class="gestion-contenedor">
    <header class="gestion-encabezado">
        <div class="gestion-encabezado-texto">
            <span class="gestion-etiqueta">PRIMERA INSTALACIÓN</span>
            <h1>Inicializar el sistema</h1>
            <p>Prepara una base de sede o una base de unidad en esta computadora.</p>
        </div>
    </header>
    <?php if ($exito): ?>
        <div class="configuracion-alerta exito" role="status">Inicialización completada. Ya puedes iniciar sesión.</div>
        <a class="btn" href="login.php">Iniciar sesión</a>
    <?php else: ?>
        <?php if ($error !== ""): ?><div class="configuracion-alerta error" role="alert"><?php echo $escapar($error); ?></div><?php endif; ?>
        <p>Importa primero la base preparada con sus tablas y catálogos. No se modificará una base que ya tenga usuarios o unidades.</p>
        <p>En PowerShell, ejecuta <code>C:\xampp\php\php.exe activar_inicializacion.php</code> desde la carpeta del proyecto y escribe el código recibido.</p>
        <form class="gestion-formulario" method="post" autocomplete="off">
            <input type="hidden" name="token" value="<?php echo $escapar($token); ?>">
            <label for="tipo">Tipo de instalación</label>
            <select id="tipo" name="tipo" required>
                <option value="">Selecciona</option>
                <option value="sede" <?php echo $tipo === "sede" ? "selected" : ""; ?>>Sede (base central)</option>
                <option value="unidad" <?php echo $tipo === "unidad" ? "selected" : ""; ?>>Unidad (base local)</option>
            </select>
            <label for="codigo">Código temporal</label>
            <input id="codigo" name="codigo" type="text" minlength="32" maxlength="32" required autocomplete="off">
            <label for="unidad">Nombre de la sede o unidad</label>
            <input id="unidad" name="unidad" type="text" maxlength="150" required>
            <label for="usuario">Nombre de usuario administrador</label>
            <input id="usuario" name="usuario" type="text" maxlength="50" required autocomplete="username">
            <label for="nombre">Nombre</label>
            <input id="nombre" name="nombre" type="text" maxlength="100" required>
            <label for="ap_pat">Apellido paterno</label>
            <input id="ap_pat" name="ap_pat" type="text" maxlength="50" required>
            <label for="ap_mat">Apellido materno</label>
            <input id="ap_mat" name="ap_mat" type="text" maxlength="50" required>
            <label for="contrasena">Contraseña (8 a 72 bytes)</label>
            <input id="contrasena" name="contrasena" type="password" minlength="8" maxlength="72" required autocomplete="new-password">
            <label for="confirmacion">Confirma la contraseña</label>
            <input id="confirmacion" name="confirmacion" type="password" minlength="8" maxlength="72" required autocomplete="new-password">
            <button type="submit">Inicializar</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
