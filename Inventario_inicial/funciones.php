<?php

/** Prepara el registro de estado y fecha de corte del inventario inicial de cada unidad. */
function inventarioInicialCrearCabecera(mysqli $conexion): void
{
    if (!$conexion->query(
        "CREATE TABLE IF NOT EXISTS INVENTARIO_INICIAL (
            id_unidad INT NOT NULL PRIMARY KEY,
            fecha_corte DATE DEFAULT NULL,
            confirmado_en DATETIME DEFAULT NULL,
            id_usuario INT DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    )) {
        throw new RuntimeException("No se pudo preparar el inventario inicial: " . $conexion->error);
    }
}

/** Prepara las tablas que guardan las existencias iniciales de biológicos y jeringas. */
function inventarioInicialCrearDetalles(mysqli $conexion): void
{
    inventarioInicialCrearCabecera($conexion);
    if (!$conexion->query(
        "CREATE TABLE IF NOT EXISTS INVENTARIO_INICIAL_LOTE (
            id_unidad INT NOT NULL,
            id_lote INT NOT NULL,
            frascos_completos INT NOT NULL,
            dosis_abiertas INT NOT NULL,
            PRIMARY KEY (id_unidad, id_lote)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    )) {
        throw new RuntimeException("No se pudieron preparar los lotes iniciales: " . $conexion->error);
    }
    if (!$conexion->query(
        "CREATE TABLE IF NOT EXISTS INVENTARIO_INICIAL_JERINGA (
            id_unidad INT NOT NULL,
            id_jeringa INT NOT NULL,
            cantidad INT NOT NULL,
            PRIMARY KEY (id_unidad, id_jeringa)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    )) {
        throw new RuntimeException("No se pudieron preparar las jeringas iniciales: " . $conexion->error);
    }
}

/**
 * Exige que el inventario inicial esté confirmado y que la fecha consultada sea posterior al corte.
 */
function inventarioInicialExigirConfirmado(mysqli $conexion, int $idUnidad, $fecha = null): void
{
    $stmt = $conexion->prepare(
        "SELECT confirmado_en, fecha_corte FROM INVENTARIO_INICIAL WHERE id_unidad = ?"
    );
    if (!$stmt) {
        throw new RuntimeException("No se pudo consultar el inventario inicial: " . $conexion->error);
    }
    $stmt->bind_param("i", $idUnidad);
    if (!$stmt->execute()) {
        throw new RuntimeException("No se pudo consultar el inventario inicial: " . $stmt->error);
    }
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($fila && $fila["confirmado_en"] === null) {
        http_response_code(403);
        exit("Primero confirma el inventario inicial desde la cuenta de administrador de la unidad.");
    }
    if ($fecha !== null && !is_string($fecha)) {
        http_response_code(400);
        exit("La fecha del movimiento no es válida.");
    }
    if ($fila && $fecha !== null && $fecha <= $fila["fecha_corte"]) {
        http_response_code(400);
        exit("La fecha debe ser posterior al corte del inventario inicial.");
    }
}
