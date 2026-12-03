<?php

/** Permite que las aplicaciones sin lote se guarden como antecedentes no asociados a inventario. */
function asegurarLoteOpcionalAntecedentes(mysqli $conexion): void
{
    $resultado = $conexion->query(
        "SELECT IS_NULLABLE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'APLICACION_VACUNA' AND COLUMN_NAME = 'id_lote'"
    );
    if (!$resultado) {
        throw new RuntimeException("No se pudo verificar el almacenamiento de antecedentes: " . $conexion->error);
    }
    $columna = $resultado->fetch_assoc();
    $resultado->free();
    if (!$columna) {
        throw new RuntimeException("No se encontró la columna de lote de las aplicaciones.");
    }
    if ($columna["IS_NULLABLE"] === "NO" && !$conexion->query(
        "ALTER TABLE APLICACION_VACUNA MODIFY id_lote INT NULL"
    )) {
        throw new RuntimeException("No se pudo habilitar el registro de antecedentes: " . $conexion->error);
    }
}
