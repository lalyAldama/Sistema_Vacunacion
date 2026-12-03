<?php
// Genera y descarga el respaldo permitido para el rol autenticado.
require_once __DIR__ . "/../config/seguridad.php";

if (empty($_SESSION["id_usuario"])) {
    header("Location: ../login.php");
    exit();
}

require_once __DIR__ . "/respaldo_funciones.php";
try {
    $tipoBase = respaldoBaseParaRol((string)($_SESSION["nombre_rol"] ?? ""));
} catch (InvalidArgumentException $error) {
    http_response_code(403);
    exit($error->getMessage());
}

$token = hash_hmac("sha256", "respaldo|" . $tipoBase, $_SESSION["form_guard_secret"]);
$errorFormulario = "";
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $recibido = $_POST["token"] ?? null;
    if (!is_string($recibido) || !hash_equals($token, $recibido)) {
        http_response_code(400);
        $errorFormulario = "La solicitud venció. Recarga la página e inténtalo de nuevo.";
    } else {
        try {
            if ($tipoBase === "central") {
                require __DIR__ . "/../config/conexion_bd_central.php";
                $datosConexion = [
                    "servidor" => $servidor,
                    "usuario" => $usuario,
                    "contrasena" => $contrasena,
                    "base_datos" => $base_datos
                ];
            } else {
                require_once __DIR__ . "/../config/conexion_unidad.php";
                $conexion = conexionAbrirUnidad($datosConexion);
            }
            $raizXampp = dirname((string)($_SERVER["DOCUMENT_ROOT"] ?? ""));
            $ejecutable = respaldoBuscarEjecutable("mysqldump", $raizXampp, $conexion->server_info);
            $respaldo = respaldoGenerar($conexion, $datosConexion, $ejecutable);
            $conexion->close();
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header("Content-Type: application/sql");
            header("Content-Disposition: attachment; filename=\"respaldo_" . $tipoBase . "_" . date("Y-m-d_H-i-s") . ".sql\"");
            header("Content-Length: " . $respaldo["tamano"]);
            header("Cache-Control: no-store, private");
            header("X-Content-Type-Options: nosniff");
            fpassthru($respaldo["archivo"]);
            fclose($respaldo["archivo"]);
            exit();
        } catch (Throwable $error) {
            error_log("Error al preparar el respaldo: " . $error->getMessage());
            http_response_code(500);
            $errorFormulario = "No fue posible generar el respaldo. Revisa el cliente de MySQL o MariaDB y los permisos de la base de datos.";
        }
    }
}
$escapar = static fn($valor): string => htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Respaldar base de datos</title>
    <link rel="stylesheet" href="../css/estilos.css">
    <link rel="stylesheet" href="../css/gestion_admin.css">
</head>
<body class="gestion-admin">
<main class="gestion-contenedor">
    <header class="gestion-encabezado">
        <div class="gestion-encabezado-texto">
            <span class="gestion-etiqueta">ADMINISTRACIÓN</span>
            <h1>Respaldar base de datos</h1>
            <p>Base <?php echo $tipoBase === "central" ? "central de la sede" : "local de la unidad"; ?></p>
        </div>
    </header>
    <?php if ($errorFormulario !== ""): ?>
        <div class="configuracion-alerta error" role="alert"><?php echo $escapar($errorFormulario); ?></div>
    <?php endif; ?>
    <form class="gestion-formulario" method="post">
        <input type="hidden" name="token" value="<?php echo $escapar($token); ?>">
        <p>Descarga un respaldo completo de la base de datos. Realiza este proceso una vez al mes.</p>
        <p>El archivo no está cifrado y puede contener información de salud y cuentas. Durante su generación se crea una copia temporal en el servidor que se elimina al finalizar. Guárdalo en un lugar seguro, fuera de la carpeta pública del servidor.</p>
        <p>Evita modificar la estructura de la base mientras se genera el respaldo. Restaurarlo puede reemplazar datos existentes.</p>
        <button type="submit">Descargar respaldo SQL</button>
        <a class="btn gestion-btn-secundario" href="../menu.php">Volver al menú</a>
    </form>
</main>
</body>
</html>
