<?php

/** Crea la tabla que registra las cuentas del personal de unidad desactivadas. */
function enfermerosAsegurarTabla(mysqli $conexion): void
{
    $sql = "CREATE TABLE IF NOT EXISTS USUARIO_DESACTIVADO (
        id_usuario INT NOT NULL PRIMARY KEY,
        desactivado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_usuario_desactivado_usuario FOREIGN KEY (id_usuario)
            REFERENCES USUARIO (id_usuario) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    if (!$conexion->query($sql)) {
        throw new RuntimeException("No se pudo preparar el estado de las cuentas: " . $conexion->error);
    }
}

/**
 * Comprueba que la cuenta exista, tenga el rol indicado y no esté desactivada.
 */
function enfermerosCuentaActiva(mysqli $conexion, int $idUsuario, string $rol = "Personal de unidad"): bool
{
    if (!in_array($rol, ["Personal de unidad", "Administrador_unidad"], true)) {
        throw new InvalidArgumentException("El rol de la cuenta de unidad no es válido.");
    }
    $stmt = $conexion->prepare(
        "SELECT 1 FROM USUARIO u
         INNER JOIN ROL r ON r.id_rol = u.id_rol
         LEFT JOIN USUARIO_DESACTIVADO d ON d.id_usuario = u.id_usuario
         WHERE u.id_usuario = ? AND r.nombre_rol = ?
           AND d.id_usuario IS NULL LIMIT 1"
    );
    if (!$stmt) {
        throw new RuntimeException("No se pudo comprobar el estado de la cuenta: " . $conexion->error);
    }
    $stmt->bind_param("is", $idUsuario, $rol);
    if (!$stmt->execute()) {
        throw new RuntimeException("No se pudo comprobar el estado de la cuenta: " . $stmt->error);
    }
    $activa = $stmt->get_result()->num_rows === 1;
    $stmt->close();
    return $activa;
}
