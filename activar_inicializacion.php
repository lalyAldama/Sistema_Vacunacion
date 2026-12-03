<?php
// Genera una autorización temporal para habilitar la inicialización desde localhost.
if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("Esta herramienta solo se puede ejecutar desde la computadora del servidor.");
}
require_once __DIR__ . "/config/inicializacion_funciones.php";

$archivo = @fopen(inicializacionRutaAutorizacion(), "c+");
if ($archivo === false || !flock($archivo, LOCK_EX)) {
    fwrite(STDERR, "No se pudo habilitar la inicialización.\n");
    exit(1);
}
$codigo = bin2hex(random_bytes(16));
$contenido = json_encode(["hash" => hash("sha256", $codigo), "vence" => time() + 1800], JSON_THROW_ON_ERROR);
rewind($archivo);
if (!ftruncate($archivo, 0) || fwrite($archivo, $contenido) !== strlen($contenido) || !fflush($archivo)) {
    flock($archivo, LOCK_UN);
    fclose($archivo);
    fwrite(STDERR, "No se pudo guardar la autorización temporal.\n");
    exit(1);
}
flock($archivo, LOCK_UN);
fclose($archivo);
echo "Código de inicialización (válido 30 minutos): ", $codigo, PHP_EOL;
echo "Abre inicializar.php desde localhost en esta computadora.", PHP_EOL;
