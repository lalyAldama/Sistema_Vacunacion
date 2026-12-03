<?php
// Exporta el esquema y sus catálogos relacionados como un paquete protegido con contraseña.
require_once __DIR__ . "/../config/seguridad_administrador.php";
require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/importar_funciones.php";

$resultado = $conexion->query(
    "SELECT c.id_censo, c.nombre_censo, e.nombre_esquema
     FROM CENSO c INNER JOIN ESQUEMA e ON e.id_esquema = c.id_esquema
     INNER JOIN CENSO_CONFIGURACION cc ON cc.id_censo = c.id_censo
     ORDER BY c.nombre_censo"
);
if (!$resultado) {
    http_response_code(500);
    exit("No se pudieron consultar los esquemas: " . $conexion->error);
}
$censos = $resultado->fetch_all(MYSQLI_ASSOC);
$resultado->free();
$token = hash_hmac("sha256", "exportar_esquema", $_SESSION["form_guard_secret"]);
$error = "";

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $transaccion = false;
    try {
        $recibido = $_POST["token"] ?? "";
        $idCenso = filter_var($_POST["censo"] ?? null, FILTER_VALIDATE_INT);
        $contrasena = $_POST["contrasena"] ?? null;
        if (!is_string($recibido) || !hash_equals($token, $recibido)) {
            throw new RuntimeException("La solicitud venció. Recarga la página.");
        }
        if ($idCenso === false || $idCenso < 1
            || !is_string($contrasena) || strlen($contrasena) < 14 || strlen($contrasena) > 128
            || $contrasena !== ($_POST["confirmacion"] ?? null)
        ) {
            throw new RuntimeException("Selecciona un censo y una contraseña de 14 a 128 caracteres; ambas contraseñas deben coincidir.");
        }
        $consultas = [
            "ESQUEMA" => "SELECT e.id_esquema, e.nombre_esquema FROM ESQUEMA e JOIN CENSO c ON c.id_esquema=e.id_esquema WHERE c.id_censo=?",
            "CENSO" => "SELECT id_censo, nombre_censo, id_esquema FROM CENSO WHERE id_censo=?",
            "BIOLOGICO" => "SELECT id_biologico, nombre_biologico FROM BIOLOGICO ORDER BY id_biologico",
            "DOSIS" => "SELECT DISTINCT d.id_dosis, d.nombre_dosis FROM DOSIS d JOIN ESQUEMA_BIOLOGICO_DOSIS ebd ON ebd.id_dosis=d.id_dosis JOIN ESQUEMA_BIOLOGICO eb ON eb.id_esquema_biologico=ebd.id_esquema_biologico JOIN CENSO c ON c.id_esquema=eb.id_esquema WHERE c.id_censo=? ORDER BY d.id_dosis",
            "ESQUEMA_BIOLOGICO" => "SELECT eb.id_esquema_biologico, eb.id_esquema, eb.id_biologico FROM ESQUEMA_BIOLOGICO eb JOIN CENSO c ON c.id_esquema=eb.id_esquema WHERE c.id_censo=? ORDER BY eb.id_esquema_biologico",
            "ESQUEMA_BIOLOGICO_DOSIS" => "SELECT ebd.id_esquema_biologico_dosis, ebd.id_esquema_biologico, ebd.id_dosis FROM ESQUEMA_BIOLOGICO_DOSIS ebd JOIN ESQUEMA_BIOLOGICO eb ON eb.id_esquema_biologico=ebd.id_esquema_biologico JOIN CENSO c ON c.id_esquema=eb.id_esquema WHERE c.id_censo=? ORDER BY ebd.id_esquema_biologico_dosis",
            "CONFIGURACION" => "SELECT id_censo, edad_minima, edad_maxima, sexo, embarazo, poblacion_indigena_afromexicana, migrante, personal_salud, jornalero_agricola FROM CENSO_CONFIGURACION WHERE id_censo=?",
            "PRESENTACION" => "SELECT id_presentacion, id_biologico, nombre_presentacion, dosis_por_frasco, ml_por_dosis FROM PRESENTACION ORDER BY id_presentacion"
        ];
        if (!$conexion->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
            throw new RuntimeException("No se pudo iniciar la lectura del esquema.");
        }
        $transaccion = true;
        $datos = [];
        foreach ($consultas as $nombre => $sql) {
            $catalogoCompleto = in_array($nombre, ["BIOLOGICO", "PRESENTACION"], true);
            $stmt = importacionConsultar($conexion, $sql, $catalogoCompleto ? "" : "i", $catalogoCompleto ? [] : [$idCenso]);
            $datos[$nombre] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
        if (count($datos["ESQUEMA"]) !== 1 || count($datos["CENSO"]) !== 1
            || count($datos["CONFIGURACION"]) !== 1 || !$datos["ESQUEMA_BIOLOGICO_DOSIS"]) {
            throw new RuntimeException("El censo no tiene un esquema y configuración completos.");
        }
        if (!$conexion->commit()) {
            throw new RuntimeException("No se pudo finalizar la lectura del esquema.");
        }
        $transaccion = false;
        $configuracion = $datos["CONFIGURACION"];
        $presentaciones = $datos["PRESENTACION"];
        unset($datos["CONFIGURACION"], $datos["PRESENTACION"]);
        $json = json_encode([
            "formato" => "sistema-vacunacion-esquema", "version" => 1,
            "catalogos" => $datos, "configuracion" => $configuracion, "presentaciones" => $presentaciones
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $comprimido = gzencode($json, 6);
        if ($comprimido === false) {
            throw new RuntimeException("No se pudo comprimir el esquema.");
        }
        $sal = random_bytes(16);
        $iv = random_bytes(12);
        $clave = hash_pbkdf2("sha256", $contrasena, $sal, 310000, 32, true);
        $tag = "";
        $cifrado = openssl_encrypt($comprimido, "aes-256-gcm", $clave, OPENSSL_RAW_DATA, $iv, $tag, "sistema-vacunacion-esquema:v1", 16);
        if ($cifrado === false || strlen($tag) !== 16) {
            throw new RuntimeException("No se pudo cifrar el esquema.");
        }
        $sobre = json_encode([
            "formato" => "sistema-vacunacion-cifrado", "version" => 1,
            "cifrado" => "AES-256-GCM", "derivacion" => "PBKDF2-HMAC-SHA256",
            "iteraciones" => 310000, "sal" => base64_encode($sal), "iv" => base64_encode($iv),
            "tag" => base64_encode($tag), "datos" => base64_encode($cifrado)
        ], JSON_THROW_ON_ERROR);
        header("Content-Type: application/json; charset=utf-8");
        header("Content-Disposition: attachment; filename=\"esquema_" . $idCenso . ".json\"");
        header("Content-Length: " . strlen($sobre));
        header("Cache-Control: no-store, private");
        echo $sobre;
        exit;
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
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Enviar esquema a unidad</title><link rel="stylesheet" href="../css/estilos.css"></head>
<body><main class="panel">
    <h1>Enviar esquema a unidad</h1>
    <p>El archivo incluirá el esquema seleccionado y todos los biológicos y sus presentaciones.
        La unidad solo podrá importarlo si no hay conflictos con sus catálogos.</p>
    <?php if ($error !== ""): ?><p role="alert"><?php echo $escapar($error); ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="token" value="<?php echo $escapar($token); ?>">
        <label>Censo y esquema
            <select name="censo" required>
                <option value="">Selecciona</option>
                <?php foreach ($censos as $censo): ?>
                    <option value="<?php echo (int)$censo["id_censo"]; ?>"><?php echo $escapar($censo["nombre_censo"] . " — " . $censo["nombre_esquema"]); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Contraseña del archivo <input type="password" name="contrasena" minlength="14" maxlength="128" required></label>
        <label>Confirmar contraseña <input type="password" name="confirmacion" minlength="14" maxlength="128" required></label>
        <button type="submit">Descargar esquema</button>
        <a href="../censo/administrar.php">Volver a esquemas</a>
    </form>
</main></body></html>
