<?php
require_once __DIR__ . "/../config/seguridad.php";

if (empty($_SESSION["id_usuario"])) {
    header("Location: ../login.php");
    exit();
}
if (($_SESSION["nombre_rol"] ?? "") !== "Administrador_unidad") {
    http_response_code(403);
    exit("Solo el administrador de la unidad puede registrar el inventario inicial.");
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/../config/unidad_contexto.php";
require_once __DIR__ . "/funciones.php";
$contexto = unidadObtenerContexto($conexion);
$idUnidad = $contexto["id_unidad"];

// Captura y confirma el saldo de apertura de biológicos y jeringas antes de registrar movimientos.
inventarioInicialCrearDetalles($conexion);

$stmt = $conexion->prepare("SELECT fecha_corte, confirmado_en FROM INVENTARIO_INICIAL WHERE id_unidad = ?");
$stmt->bind_param("i", $idUnidad);
$stmt->execute();
$estado = $stmt->get_result()->fetch_assoc();
$stmt->close();

$presentaciones = $conexion->query(
    "SELECT p.id_presentacion, p.nombre_presentacion, p.dosis_por_frasco, b.nombre_biologico
     FROM PRESENTACION p JOIN BIOLOGICO b ON b.id_biologico = p.id_biologico
     ORDER BY b.nombre_biologico, p.nombre_presentacion"
)->fetch_all(MYSQLI_ASSOC);
$jeringas = $conexion->query("SELECT id_jeringa, tipo FROM JERINGA ORDER BY tipo")->fetch_all(MYSQLI_ASSOC);
$catalogoPresentaciones = [];
foreach ($presentaciones as $presentacion) {
    $catalogoPresentaciones[(int)$presentacion["id_presentacion"]] = $presentacion;
}
$catalogoJeringas = [];
foreach ($jeringas as $jeringa) {
    $catalogoJeringas[(int)$jeringa["id_jeringa"]] = true;
}

$error = "";
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    try {
        if (!$estado || $estado["confirmado_en"] !== null) {
            throw new InvalidArgumentException("Esta unidad no tiene un inventario inicial pendiente.");
        }
        $mes = $_POST["mes_inicio"] ?? "";
        $hoy = new DateTimeImmutable("today", new DateTimeZone("America/Mexico_City"));
        if (!is_string($mes) || !preg_match('/^(\d{4})-(\d{2})$/D', $mes, $partes)
            || !checkdate((int)$partes[2], 1, (int)$partes[1])
            || $mes > $hoy->format("Y-m")) {
            throw new InvalidArgumentException("Elige un mes de inicio válido que no sea futuro.");
        }
        $inicio = DateTimeImmutable::createFromFormat("!Y-m-d", $mes . "-01");
        $fechaCorte = $inicio->modify("-1 day")->format("Y-m-d");
        $filas = $_POST["lotes"] ?? [];
        $cantidades = $_POST["jeringas"] ?? [];
        if (!is_array($filas) || count($filas) > 500 || !is_array($cantidades)) {
            throw new InvalidArgumentException("Los datos del inventario no son válidos.");
        }
        $lotesValidados = [];
        $clavesLote = [];
        foreach ($filas as $fila) {
            if (!is_array($fila)) {
                throw new InvalidArgumentException("Los datos de un lote no son válidos.");
            }
            $idPresentacion = filter_var($fila["presentacion"] ?? null, FILTER_VALIDATE_INT);
            $numero = trim((string)($fila["numero"] ?? ""));
            $caducidad = (string)($fila["caducidad"] ?? "");
            $frascos = filter_var($fila["frascos"] ?? null, FILTER_VALIDATE_INT);
            $dosis = filter_var($fila["dosis"] ?? null, FILTER_VALIDATE_INT);
            if (!isset($catalogoPresentaciones[$idPresentacion]) || $numero === ""
                || mb_strlen($numero, "UTF-8") > 50 || $frascos === false || $frascos < 0
                || $dosis === false || $dosis < 0 || ($frascos === 0 && $dosis === 0)) {
                throw new InvalidArgumentException("Revisa la presentación, lote y cantidades de cada biológico.");
            }
            $caducidadValidada = DateTimeImmutable::createFromFormat("!Y-m-d", $caducidad);
            if (!$caducidadValidada || $caducidadValidada->format("Y-m-d") !== $caducidad
                || $caducidad < $mes . "-01") {
                throw new InvalidArgumentException("La caducidad debe ser válida y no anterior al inicio del sistema.");
            }
            $dosisPorFrasco = (int)$catalogoPresentaciones[$idPresentacion]["dosis_por_frasco"];
            if ($dosisPorFrasco < 1 || $frascos > 2147483647 || $dosis > 2147483647
                || $frascos > intdiv(2147483647 - $dosis, $dosisPorFrasco)) {
                throw new InvalidArgumentException("La cantidad de dosis del lote no es válida.");
            }
            $clave = $idPresentacion . "|" . mb_strtolower($numero, "UTF-8");
            if (isset($clavesLote[$clave])) {
                throw new InvalidArgumentException("No registres dos veces el mismo lote y presentación.");
            }
            $clavesLote[$clave] = true;
            $lotesValidados[] = [$idPresentacion, $numero, $caducidad, $frascos, $dosis];
        }
        $jeringasValidadas = [];
        foreach ($cantidades as $idJeringa => $cantidad) {
            $idJeringa = filter_var($idJeringa, FILTER_VALIDATE_INT);
            $cantidad = filter_var($cantidad, FILTER_VALIDATE_INT);
            if (!$idJeringa || !isset($catalogoJeringas[$idJeringa])
                || $cantidad === false || $cantidad < 0 || $cantidad > 2147483647) {
                throw new InvalidArgumentException("Revisa las cantidades de jeringas.");
            }
            if ($cantidad > 0) $jeringasValidadas[$idJeringa] = $cantidad;
        }
        if (($_POST["confirmar"] ?? "") !== "1") {
            throw new InvalidArgumentException("Confirma que revisaste el inventario; no podrá editarse después.");
        }

        $conexion->begin_transaction();
        try {
            $stmt = $conexion->prepare("SELECT confirmado_en FROM INVENTARIO_INICIAL WHERE id_unidad = ? FOR UPDATE");
            $stmt->bind_param("i", $idUnidad);
            $stmt->execute();
            $actual = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$actual || $actual["confirmado_en"] !== null) {
                throw new RuntimeException("El inventario ya fue confirmado o no está pendiente.");
            }
            foreach (["MOVIMIENTO_BIOLOGICO", "MOVIMIENTO_JERINGA", "APLICACION_VACUNA", "APLICACION_VPH_ANONIMA"] as $tabla) {
                $filtroLote = $tabla === "APLICACION_VACUNA" ? " AND id_lote IS NOT NULL" : "";
                $stmt = $conexion->prepare("SELECT 1 FROM $tabla WHERE id_unidad = ?$filtroLote LIMIT 1");
                $stmt->bind_param("i", $idUnidad);
                $stmt->execute();
                $hayMovimientos = $stmt->get_result()->fetch_assoc() !== null;
                $stmt->close();
                if ($hayMovimientos) {
                    throw new RuntimeException("La unidad ya tiene movimientos. No se puede confirmar el inventario sin revisar esos datos.");
                }
            }
            $stmtLote = $conexion->prepare("INSERT INTO LOTE (id_presentacion, numero_lote, fecha_caducidad) VALUES (?, ?, ?)");
            $stmtInicial = $conexion->prepare(
                "INSERT INTO INVENTARIO_INICIAL_LOTE (id_unidad, id_lote, frascos_completos, dosis_abiertas) VALUES (?, ?, ?, ?)"
            );
            foreach ($lotesValidados as [$idPresentacion, $numero, $caducidad, $frascos, $dosis]) {
                $stmtLote->bind_param("iss", $idPresentacion, $numero, $caducidad);
                $stmtLote->execute();
                $idLote = (int)$conexion->insert_id;
                $stmtInicial->bind_param("iiii", $idUnidad, $idLote, $frascos, $dosis);
                $stmtInicial->execute();
            }
            $stmtLote->close();
            $stmtInicial->close();
            $stmtJeringa = $conexion->prepare(
                "INSERT INTO INVENTARIO_INICIAL_JERINGA (id_unidad, id_jeringa, cantidad) VALUES (?, ?, ?)"
            );
            foreach ($jeringasValidadas as $idJeringa => $cantidad) {
                $stmtJeringa->bind_param("iii", $idUnidad, $idJeringa, $cantidad);
                $stmtJeringa->execute();
            }
            $stmtJeringa->close();
            $usuario = (int)$_SESSION["id_usuario"];
            $stmt = $conexion->prepare(
                "UPDATE INVENTARIO_INICIAL SET fecha_corte = ?, confirmado_en = NOW(), id_usuario = ? WHERE id_unidad = ?"
            );
            $stmt->bind_param("sii", $fechaCorte, $usuario, $idUnidad);
            $stmt->execute();
            $stmt->close();
            $conexion->commit();
            header("Location: index.php");
            exit();
        } catch (Throwable $e) {
            $conexion->rollback();
            throw $e;
        }
    } catch (InvalidArgumentException $e) {
        http_response_code(400);
        $error = $e->getMessage();
    } catch (mysqli_sql_exception $e) {
        error_log("Error al guardar el inventario inicial: " . $e->getMessage());
        http_response_code(500);
        $error = "No se pudo guardar el inventario. Revisa la base de datos e inténtalo nuevamente.";
    } catch (RuntimeException $e) {
        http_response_code(409);
        $error = $e->getMessage();
    }
}
$h = static fn($valor): string => htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inventario inicial</title>
    <link rel="stylesheet" href="../css/estilos.css">
    <link rel="stylesheet" href="../css/gestion_admin.css">
</head>
<body class="gestion-admin">
<main class="gestion-contenedor">
    <h1>Inventario inicial</h1>
    <p>Unidad: <?php echo $h($contexto["nombre_unidad"]); ?></p>
    <?php if (!$estado): ?>
        <p>Esta unidad no tiene una captura inicial pendiente.</p>
    <?php elseif ($estado["confirmado_en"] !== null): ?>
        <p>El inventario inicial ya fue confirmado con corte al <?php echo $h($estado["fecha_corte"]); ?>.</p>
    <?php else: ?>
        <p>Registra las existencias físicas al cierre del mes anterior al inicio. No incluyas dosis que no estén disponibles para su uso.</p>
        <p>Al confirmar, no podrás editar este inventario. Si no hay existencias, puedes confirmar sin agregar lotes.</p>
        <?php if ($error !== ""): ?><p role="alert"><?php echo $h($error); ?></p><?php endif; ?>
        <form method="post" class="gestion-formulario">
            <label for="mes_inicio">Mes en que comienza a operar el sistema</label>
            <input id="mes_inicio" type="month" name="mes_inicio" max="<?php echo $h(date("Y-m")); ?>" required>
            <h2>Biológicos</h2>
            <div id="lotes"></div>
            <button type="button" id="agregar-lote">Agregar lote</button>
            <h2>Jeringas</h2>
            <?php foreach ($jeringas as $jeringa): ?>
                <label for="jeringa-<?php echo (int)$jeringa["id_jeringa"]; ?>"><?php echo $h($jeringa["tipo"]); ?></label>
                <input id="jeringa-<?php echo (int)$jeringa["id_jeringa"]; ?>" type="number" min="0" max="2147483647" step="1" name="jeringas[<?php echo (int)$jeringa["id_jeringa"]; ?>]" value="0" required>
            <?php endforeach; ?>
            <label><input type="checkbox" name="confirmar" value="1" required> Revisé las cantidades y confirmo el inventario.</label>
            <button type="submit">Confirmar inventario inicial</button>
        </form>
        <template id="plantilla-lote">
            <fieldset>
                <legend>Lote</legend>
                <label>Biológico y presentación
                    <select data-campo="presentacion" required>
                        <option value="">Selecciona</option>
                        <?php foreach ($presentaciones as $presentacion): ?>
                            <option value="<?php echo (int)$presentacion["id_presentacion"]; ?>"><?php echo $h($presentacion["nombre_biologico"] . " - " . $presentacion["nombre_presentacion"] . " (" . $presentacion["dosis_por_frasco"] . " dosis por frasco)"); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Número de lote <input data-campo="numero" maxlength="50" required></label>
                <label>Caducidad <input type="date" data-campo="caducidad" required></label>
                <label>Frascos completos <input type="number" data-campo="frascos" min="0" max="2147483647" step="1" value="0" required></label>
                <label>Dosis disponibles en frascos abiertos <input type="number" data-campo="dosis" min="0" max="2147483647" step="1" value="0" required></label>
                <button type="button" data-quitar>Quitar lote</button>
            </fieldset>
        </template>
        <script>
        (function () {
            let indice = 0;
            document.getElementById("agregar-lote").addEventListener("click", function () {
                const lote = document.getElementById("plantilla-lote").content.cloneNode(true);
                lote.querySelectorAll("[data-campo]").forEach(function (campo) {
                    campo.name = "lotes[" + indice + "][" + campo.dataset.campo + "]";
                });
                lote.querySelector("[data-quitar]").addEventListener("click", function () {
                    this.closest("fieldset").remove();
                });
                document.getElementById("lotes").appendChild(lote);
                indice++;
            });
        })();
        </script>
    <?php endif; ?>
    <p><a href="../menu.php">Volver al menú</a></p>
</main>
</body>
</html>
