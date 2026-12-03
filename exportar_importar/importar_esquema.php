<?php
// Importa en la unidad un esquema y su configuración exportados desde la sede.
require_once __DIR__ . "/../config/seguridad.php";

if (!isset($_SESSION["id_usuario"])) {
    header("Location: ../login.php");
    exit;
}
if (!in_array($_SESSION["nombre_rol"] ?? "", ["Personal de unidad", "Administrador_unidad"], true)) {
    http_response_code(403);
    exit("Esta función está disponible únicamente para el personal de unidad.");
}

require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/../config/unidad_contexto.php";
require_once __DIR__ . "/esquemas_funciones.php";

$unidad = unidadObtenerContexto($conexion);
$idUnidad = $unidad["id_unidad"];
$token = hash_hmac("sha256", "importar_esquema|" . $idUnidad, $_SESSION["form_guard_secret"]);
$error = "";
$exito = "";

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $transaccion = false;
    try {
        $recibido = $_POST["token"] ?? null;
        $contrasena = $_POST["contrasena"] ?? null;
        $archivo = $_FILES["paquete"] ?? null;
        if (!is_string($recibido) || !hash_equals($token, $recibido)) {
            throw new RuntimeException("La solicitud venció. Recarga la página.");
        }
        if (!is_string($contrasena) || strlen($contrasena) < 14 || strlen($contrasena) > 128) {
            throw new RuntimeException("La contraseña debe tener entre 14 y 128 caracteres.");
        }
        if (!is_array($archivo) || ($archivo["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_string($archivo["tmp_name"] ?? null) || !is_uploaded_file($archivo["tmp_name"])
            || !is_string($archivo["name"] ?? null)
            || strtolower(pathinfo($archivo["name"], PATHINFO_EXTENSION)) !== "json"
            || (int)($archivo["size"] ?? 0) < 1 || (int)$archivo["size"] > 5 * 1024 * 1024) {
            throw new RuntimeException("Selecciona un archivo de esquema .json de hasta 5 MB.");
        }
        $contenido = file_get_contents($archivo["tmp_name"]);
        if ($contenido === false) {
            throw new RuntimeException("No se pudo leer el archivo.");
        }
        $sobre = json_decode($contenido, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($sobre)) {
            throw new RuntimeException("El archivo no contiene un paquete válido.");
        }
        $paquete = importacionDescifrarSobre($sobre, $contrasena, "sistema-vacunacion-esquema:v1", 10 * 1024 * 1024);
        $tablas = ["ESQUEMA", "CENSO", "BIOLOGICO", "DOSIS", "ESQUEMA_BIOLOGICO",
            "ESQUEMA_BIOLOGICO_DOSIS", "CENSO_CONFIGURACION", "PRESENTACION", "PACIENTE_CENSO"];
        $marcadores = implode(", ", array_fill(0, count($tablas), "?"));
        $stmt = importacionConsultar(
            $conexion,
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (" . $marcadores . ")",
            str_repeat("s", count($tablas)),
            $tablas
        );
        $motores = [];
        $resultado = $stmt->get_result();
        while ($fila = $resultado->fetch_assoc()) {
            $motores[strtoupper($fila["TABLE_NAME"])] = strtoupper((string)$fila["ENGINE"]);
        }
        $stmt->close();
        foreach ($tablas as $tabla) {
            if (($motores[$tabla] ?? "") !== "INNODB") {
                throw new RuntimeException("La tabla " . $tabla . " no está disponible con soporte transaccional. No se importó el esquema.");
            }
        }
        if (!$conexion->begin_transaction()) {
            throw new RuntimeException("No se pudo iniciar la importación.");
        }
        $transaccion = true;
        $cantidad = esquemasAplicarPaquete($conexion, $paquete, $idUnidad);
        if (!$conexion->commit()) {
            throw new RuntimeException("No se pudo confirmar la importación.");
        }
        $transaccion = false;
        $exito = "Esquema importado. Se reasignaron " . $cantidad . " pacientes según las reglas del censo.";
    } catch (Throwable $e) {
        if ($transaccion) {
            $conexion->rollback();
        }
        $error = $e->getMessage();
    }
}
$escapar = static fn($valor): string => htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Importar esquema nuevo</title>
    <link rel="stylesheet" href="../css/tema_reportes.css">
    <style>
        :root { font-family: Arial, sans-serif; color: #233843; background: #f2f8fa; }
        body { margin: 0; padding: 20px; }
        main { max-width: 760px; margin: 24px auto; padding: 24px; background: white; border-radius: 12px; }
        form, label { display: grid; gap: 10px; }
        form { margin-top: 20px; }
        input, button { font: inherit; padding: 10px; }
        button { background: #347f91; color: white; border: 0; border-radius: 6px; cursor: pointer; }
        .error { color: #a32020; } .exito { color: #176232; }
    </style>
</head>
<body><main>
    <h1>Importar esquema nuevo</h1>
    <p>Unidad: <strong><?php echo $escapar($unidad["nombre_unidad"]); ?></strong></p>
    <p>Selecciona el archivo cifrado enviado por la sede. Se agregarán los biológicos y
        presentaciones incluidos que aún no existan, siempre que no haya conflictos.
        No se modifican los esquemas existentes.
        Los pacientes se asignarán según las reglas del nuevo censo.</p>
    <?php if ($error !== ""): ?><p class="error" role="alert"><?php echo $escapar($error); ?></p><?php endif; ?>
    <?php if ($exito !== ""): ?><p class="exito" role="status"><?php echo $escapar($exito); ?></p><?php endif; ?>
    <form method="post" enctype="multipart/form-data" autocomplete="off">
        <input type="hidden" name="token" value="<?php echo $escapar($token); ?>">
        <label>Archivo de esquema <input type="file" name="paquete" accept=".json,application/json" required></label>
        <label>Contraseña <input type="password" name="contrasena" minlength="14" maxlength="128" required></label>
        <button type="submit">Importar esquema</button>
    </form>
</main></body></html>
