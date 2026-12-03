<?php
// Comprueba el resultado del inicio de sesión bajo distintos fallos de conexión entre bases.
if (PHP_SAPI !== "cli") {
    exit(2);
}

$casos = [
    ["central-sin-local", "Administrador", true, 302],
    ["central-sin-local", "Supervisor", true, 302],
    ["central-incorrecta-sin-local", "Administrador", false, 200],
    ["unidad-sin-central", "Personal de unidad", true, 302],
    ["unidad-sin-central", "Administrador_unidad", true, 302],
    ["desactivada-sin-central", "Personal de unidad", false, 503],
    ["sin-local", "Personal de unidad", false, 503],
    ["sin-bases", "Personal de unidad", false, 503]
];
$fallos = 0;
foreach ($casos as [$caso, $rol, $sesion, $status]) {
    $proceso = proc_open([PHP_BINARY, "-n", __DIR__ . "/enfermeros_login.php", $caso, $rol], [
        0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]
    ], $pipes);
    if (!is_resource($proceso)) {
        fwrite(STDERR, "No se pudo iniciar la prueba de acceso.\n");
        exit(2);
    }
    fclose($pipes[0]);
    $salida = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $errores = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $codigo = proc_close($proceso);
    $posicion = strpos($salida, "RESULTADO_LOGIN:");
    if ($codigo !== 0 || $posicion === false) {
        fwrite(STDERR, "Falló el entorno de $caso: $errores\n");
        exit(2);
    }
    $resultado = json_decode(substr($salida, $posicion + strlen("RESULTADO_LOGIN:")), true, 512, JSON_THROW_ON_ERROR);
    if (
        $resultado["sesion"] !== $sesion
        || $resultado["status"] !== $status
        || ($sesion && $resultado["rol"] !== $rol)
    ) {
        $fallos++;
        echo "FALLO: $caso ($rol)\n";
    }
}
echo "Pruebas de conexiones de inicio de sesión: " . count($casos) . "; fallos: $fallos.\n";
exit($fallos ? 1 : 0);
