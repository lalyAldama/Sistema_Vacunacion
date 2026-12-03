SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;
CREATE TABLE `aplicacion_vacuna` (
  `id_aplicacion_vacuna` int NOT NULL AUTO_INCREMENT,
  `id_aplicacion_origen` int DEFAULT NULL,
  `id_unidad_origen` int DEFAULT NULL,
  `id_paciente` char(36) NOT NULL,
  `id_esquema_biologico_dosis` int NOT NULL,
  `id_lote` int NOT NULL,
  `id_unidad` int NOT NULL DEFAULT '1',
  `id_biologico_indicado` int DEFAULT NULL,
  `fecha_aplicacion` date NOT NULL,
  `clasificacion_vph` varchar(40) DEFAULT NULL,
  `clasificacion_hepatitis_b` varchar(30) DEFAULT NULL,
  `clasificacion_sr` varchar(24) DEFAULT NULL,
  `clasificacion_varicela_hepatitis_a` varchar(16) DEFAULT NULL,
  `sin_antecedente_dpt` tinyint(1) DEFAULT NULL,
  `dosis_cero` tinyint(1) NOT NULL,
  `observaciones` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id_aplicacion_vacuna`),
  UNIQUE KEY `UQ_APLICACION_ORIGEN` (`id_unidad_origen`,`id_aplicacion_origen`),
  KEY `FK_AV_PACIENTE` (`id_paciente`),
  KEY `FK_AV_EBD` (`id_esquema_biologico_dosis`),
  KEY `FK_AV_LOTE` (`id_lote`),
  KEY `FK_AV_BIOLOGICO_INDICADO` (`id_biologico_indicado`),
  KEY `FK_AV_UNIDAD` (`id_unidad`),
  CONSTRAINT `FK_AV_BIOLOGICO_INDICADO` FOREIGN KEY (`id_biologico_indicado`) REFERENCES `biologico` (`id_biologico`),
  CONSTRAINT `FK_AV_EBD` FOREIGN KEY (`id_esquema_biologico_dosis`) REFERENCES `esquema_biologico_dosis` (`id_esquema_biologico_dosis`),
  CONSTRAINT `FK_AV_LOTE` FOREIGN KEY (`id_lote`) REFERENCES `lote` (`id_lote`),
  CONSTRAINT `FK_AV_PACIENTE` FOREIGN KEY (`id_paciente`) REFERENCES `paciente` (`id_paciente`),
  CONSTRAINT `FK_AV_UNIDAD` FOREIGN KEY (`id_unidad`) REFERENCES `unidad` (`id_unidad`),
  CONSTRAINT `FK_AV_UNIDAD_ORIGEN` FOREIGN KEY (`id_unidad_origen`) REFERENCES `unidad` (`id_unidad`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `aplicacion_vph_anonima` (
  `id_aplicacion_vph_anonima` int NOT NULL AUTO_INCREMENT,
  `id_esquema_biologico_dosis` int NOT NULL,
  `id_lote` int NOT NULL,
  `id_unidad` int NOT NULL,
  `id_usuario` int NOT NULL,
  `fecha_aplicacion` date NOT NULL,
  `clasificacion_vph` varchar(40) NOT NULL,
  `es_migrante` tinyint(1) NOT NULL,
  `creado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_aplicacion_vph_anonima`),
  KEY `idx_vph_anonimo_periodo` (`id_unidad`,`fecha_aplicacion`),
  KEY `idx_vph_anonimo_lote` (`id_lote`,`id_unidad`,`fecha_aplicacion`),
  KEY `fk_vph_anonimo_esquema_dosis` (`id_esquema_biologico_dosis`),
  KEY `fk_vph_anonimo_usuario` (`id_usuario`),
  CONSTRAINT `fk_vph_anonimo_esquema_dosis` FOREIGN KEY (`id_esquema_biologico_dosis`) REFERENCES `esquema_biologico_dosis` (`id_esquema_biologico_dosis`),
  CONSTRAINT `fk_vph_anonimo_lote` FOREIGN KEY (`id_lote`) REFERENCES `lote` (`id_lote`),
  CONSTRAINT `fk_vph_anonimo_unidad` FOREIGN KEY (`id_unidad`) REFERENCES `unidad` (`id_unidad`),
  CONSTRAINT `fk_vph_anonimo_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuario` (`id_usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `biologico` (
  `id_biologico` int NOT NULL AUTO_INCREMENT,
  `nombre_biologico` varchar(100) NOT NULL,
  PRIMARY KEY (`id_biologico`),
  UNIQUE KEY `nombre_biologico` (`nombre_biologico`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `censo` (
  `id_censo` int NOT NULL AUTO_INCREMENT,
  `nombre_censo` varchar(100) NOT NULL,
  `id_esquema` int NOT NULL,
  PRIMARY KEY (`id_censo`),
  UNIQUE KEY `id_esquema` (`id_esquema`),
  CONSTRAINT `FK_CENSO_ESQUEMA` FOREIGN KEY (`id_esquema`) REFERENCES `esquema` (`id_esquema`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `censo_configuracion` (
  `id_censo` int NOT NULL,
  `edad_minima` smallint unsigned NOT NULL,
  `edad_maxima` smallint unsigned DEFAULT NULL,
  `sexo` char(1) DEFAULT NULL,
  `embarazo` tinyint(1) DEFAULT NULL,
  `poblacion_indigena_afromexicana` tinyint(1) DEFAULT NULL,
  `migrante` tinyint(1) DEFAULT NULL,
  `personal_salud` tinyint(1) DEFAULT NULL,
  `jornalero_agricola` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id_censo`),
  CONSTRAINT `FK_CENSO_CONFIGURACION_CENSO` FOREIGN KEY (`id_censo`) REFERENCES `censo` (`id_censo`) ON DELETE CASCADE,
  CONSTRAINT `CK_CENSO_CONFIGURACION_EDAD` CHECK (((`edad_maxima` is null) or (`edad_maxima` >= `edad_minima`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `censo_historial` (
  `id_historial` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tipo_reporte` varchar(20) NOT NULL,
  `id_censo` tinyint unsigned NOT NULL,
  `id_unidad` int NOT NULL DEFAULT '1',
  `fecha_captura` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `hash_contenido` char(64) NOT NULL,
  `contenido` longblob NOT NULL,
  PRIMARY KEY (`id_historial`),
  KEY `idx_censo_historial_fecha` (`id_unidad`,`tipo_reporte`,`id_censo`,`fecha_captura`),
  KEY `idx_censo_historial_expiracion` (`fecha_captura`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `comorbilidad` (
  `id_comorbilidad` int NOT NULL AUTO_INCREMENT,
  `nombre_comorbilidad` varchar(100) NOT NULL,
  PRIMARY KEY (`id_comorbilidad`),
  UNIQUE KEY `nombre_comorbilidad` (`nombre_comorbilidad`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `correccion_supervisor` (
  `id_cambio` char(36) NOT NULL,
  `id_secuencia` bigint unsigned NOT NULL AUTO_INCREMENT,
  `id_unidad` int NOT NULL,
  `tabla` varchar(40) NOT NULL,
  `datos` longtext NOT NULL,
  `id_usuario` int NOT NULL,
  `creado_en` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_cambio`),
  UNIQUE KEY `uq_correccion_supervisor_secuencia` (`id_secuencia`),
  KEY `idx_correccion_supervisor_unidad_fecha` (`id_unidad`,`creado_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `dosis` (
  `id_dosis` int NOT NULL AUTO_INCREMENT,
  `nombre_dosis` varchar(30) NOT NULL,
  PRIMARY KEY (`id_dosis`),
  UNIQUE KEY `nombre_dosis` (`nombre_dosis`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `esquema` (
  `id_esquema` int NOT NULL AUTO_INCREMENT,
  `nombre_esquema` varchar(100) NOT NULL,
  PRIMARY KEY (`id_esquema`),
  UNIQUE KEY `nombre_esquema` (`nombre_esquema`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `esquema_biologico` (
  `id_esquema_biologico` int NOT NULL AUTO_INCREMENT,
  `id_esquema` int NOT NULL,
  `id_biologico` int NOT NULL,
  PRIMARY KEY (`id_esquema_biologico`),
  UNIQUE KEY `UQ_ESQUEMA_BIOLOGICO` (`id_esquema`,`id_biologico`),
  KEY `FK_EB_BIOLOGICO` (`id_biologico`),
  CONSTRAINT `FK_EB_BIOLOGICO` FOREIGN KEY (`id_biologico`) REFERENCES `biologico` (`id_biologico`),
  CONSTRAINT `FK_EB_ESQUEMA` FOREIGN KEY (`id_esquema`) REFERENCES `esquema` (`id_esquema`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `esquema_biologico_dosis` (
  `id_esquema_biologico_dosis` int NOT NULL AUTO_INCREMENT,
  `id_esquema_biologico` int NOT NULL,
  `id_dosis` int NOT NULL,
  PRIMARY KEY (`id_esquema_biologico_dosis`),
  UNIQUE KEY `UQ_ESQUEMA_BIOLOGICO_DOSIS` (`id_esquema_biologico`,`id_dosis`),
  KEY `FK_EBD_DOSIS` (`id_dosis`),
  CONSTRAINT `FK_EBD_DOSIS` FOREIGN KEY (`id_dosis`) REFERENCES `dosis` (`id_dosis`),
  CONSTRAINT `FK_EBD_ESQUEMA_BIOLOGICO` FOREIGN KEY (`id_esquema_biologico`) REFERENCES `esquema_biologico` (`id_esquema_biologico`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `importacion_registro` (
  `uuid_instalacion` char(36) NOT NULL,
  `id_unidad_origen` int NOT NULL,
  `id_unidad_destino` int NOT NULL,
  `tabla` varchar(40) NOT NULL,
  `id_registro_origen` varchar(64) NOT NULL,
  `id_registro_destino` varchar(64) NOT NULL,
  `actualizado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`uuid_instalacion`,`id_unidad_origen`,`id_unidad_destino`,`tabla`,`id_registro_origen`),
  KEY `idx_importacion_destino` (`id_unidad_destino`,`tabla`,`id_registro_destino`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `informe_anual_encabezado` (
  `id_unidad` int NOT NULL,
  `clave` varchar(8) NOT NULL,
  `valor` varchar(150) NOT NULL,
  `id_usuario` int NOT NULL,
  `actualizado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_unidad`,`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `informe_anual_meta` (
  `id_unidad` int NOT NULL,
  `anio` smallint unsigned NOT NULL,
  `clave` varchar(40) NOT NULL,
  `meta` decimal(12,2) NOT NULL DEFAULT '0.00',
  `id_usuario` int NOT NULL,
  `actualizado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_unidad`,`anio`,`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `instalacion_sincronizacion` (
  `id_instalacion` tinyint unsigned NOT NULL,
  `uuid_instalacion` char(36) NOT NULL,
  `creada_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_instalacion`),
  UNIQUE KEY `uq_uuid_instalacion` (`uuid_instalacion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `jeringa` (
  `id_jeringa` int NOT NULL AUTO_INCREMENT,
  `tipo` varchar(50) NOT NULL,
  PRIMARY KEY (`id_jeringa`),
  UNIQUE KEY `tipo` (`tipo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `lote` (
  `id_lote` int NOT NULL AUTO_INCREMENT,
  `id_lote_origen` int DEFAULT NULL,
  `id_unidad_origen` int DEFAULT NULL,
  `id_presentacion` int NOT NULL,
  `numero_lote` varchar(50) NOT NULL,
  `fecha_caducidad` date NOT NULL,
  PRIMARY KEY (`id_lote`),
  UNIQUE KEY `UQ_LOTE_ORIGEN` (`id_unidad_origen`,`id_lote_origen`),
  KEY `FK_LOTE_PRESENTACION` (`id_presentacion`),
  CONSTRAINT `FK_LOTE_PRESENTACION` FOREIGN KEY (`id_presentacion`) REFERENCES `presentacion` (`id_presentacion`),
  CONSTRAINT `FK_LOTE_UNIDAD_ORIGEN` FOREIGN KEY (`id_unidad_origen`) REFERENCES `unidad` (`id_unidad`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `movimiento_biologico` (
  `id_movimiento` int NOT NULL AUTO_INCREMENT,
  `id_movimiento_origen` int DEFAULT NULL,
  `id_unidad_origen` int DEFAULT NULL,
  `id_unidad` int NOT NULL DEFAULT '1',
  `id_lote` int NOT NULL,
  `tipo_movimiento` varchar(15) NOT NULL,
  `cantidad_frascos` int NOT NULL,
  `cantidad_dosis` int NOT NULL,
  `fecha_movimiento` date NOT NULL,
  `necesidad` int NOT NULL,
  `observaciones` varchar(500) DEFAULT NULL,
  `id_unidad_receptora` int DEFAULT NULL,
  PRIMARY KEY (`id_movimiento`),
  UNIQUE KEY `UQ_MB_ORIGEN` (`id_unidad_origen`,`id_movimiento_origen`),
  KEY `FK_MB_LOTE` (`id_lote`),
  KEY `FK_MB_UNIDAD_RECEPTORA` (`id_unidad_receptora`),
  KEY `FK_MB_UNIDAD` (`id_unidad`),
  CONSTRAINT `FK_MB_LOTE` FOREIGN KEY (`id_lote`) REFERENCES `lote` (`id_lote`),
  CONSTRAINT `FK_MB_UNIDAD` FOREIGN KEY (`id_unidad`) REFERENCES `unidad` (`id_unidad`),
  CONSTRAINT `FK_MB_UNIDAD_ORIGEN` FOREIGN KEY (`id_unidad_origen`) REFERENCES `unidad` (`id_unidad`),
  CONSTRAINT `FK_MB_UNIDAD_RECEPTORA` FOREIGN KEY (`id_unidad_receptora`) REFERENCES `unidad` (`id_unidad`),
  CONSTRAINT `CK_MB_TIPO` CHECK ((`tipo_movimiento` in (_utf8mb4'Entrada',_utf8mb4'Desecho',_utf8mb4'Donación')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `movimiento_jeringa` (
  `id_movimiento_jeringa` int NOT NULL AUTO_INCREMENT,
  `id_movimiento_origen` int DEFAULT NULL,
  `id_unidad_origen` int DEFAULT NULL,
  `id_unidad` int NOT NULL DEFAULT '1',
  `id_jeringa` int NOT NULL,
  `tipo_movimiento` varchar(15) NOT NULL,
  `fecha_movimiento` date NOT NULL,
  `cantidad_jeringas` int NOT NULL,
  `necesidad` int NOT NULL,
  PRIMARY KEY (`id_movimiento_jeringa`),
  UNIQUE KEY `UQ_MJ_ORIGEN` (`id_unidad_origen`,`id_movimiento_origen`),
  KEY `FK_MJ_JERINGA` (`id_jeringa`),
  KEY `FK_MJ_UNIDAD` (`id_unidad`),
  CONSTRAINT `FK_MJ_JERINGA` FOREIGN KEY (`id_jeringa`) REFERENCES `jeringa` (`id_jeringa`),
  CONSTRAINT `FK_MJ_UNIDAD` FOREIGN KEY (`id_unidad`) REFERENCES `unidad` (`id_unidad`),
  CONSTRAINT `FK_MJ_UNIDAD_ORIGEN` FOREIGN KEY (`id_unidad_origen`) REFERENCES `unidad` (`id_unidad`),
  CONSTRAINT `CK_MJ_TIPO` CHECK ((`tipo_movimiento` in (_utf8mb4'Entrada',_utf8mb4'Uso',_utf8mb4'Desecho')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `paciente` (
  `id_paciente` char(36) NOT NULL DEFAULT (uuid()),
  `id_paciente_origen` char(36) DEFAULT NULL,
  `id_unidad_origen` int DEFAULT NULL,
  `ap_pat` varchar(50) NOT NULL,
  `ap_mat` varchar(50) NOT NULL,
  `nombres` varchar(100) NOT NULL,
  `fecha_nacimiento` date NOT NULL,
  `sexo` char(1) NOT NULL,
  `curp` char(18) DEFAULT NULL,
  `derechoabiencia` tinyint NOT NULL,
  `poblacion_indigena_afromexicana` tinyint(1) NOT NULL,
  `estatus_migratorio` varchar(15) NOT NULL,
  `calle` varchar(100) NOT NULL,
  `num` varchar(10) NOT NULL,
  `colonia` varchar(100) NOT NULL,
  `telefono_paciente` varchar(15) DEFAULT NULL,
  `embarazo` tinyint(1) NOT NULL,
  `fecha_ultima_menstruacion` date DEFAULT NULL,
  `personal_salud` tinyint(1) NOT NULL,
  `jornalero_agricola` tinyint(1) NOT NULL,
  `id_tutor` int DEFAULT NULL,
  `parentesco` varchar(30) NOT NULL,
  PRIMARY KEY (`id_paciente`),
  UNIQUE KEY `UQ_PACIENTE_ORIGEN` (`id_unidad_origen`,`id_paciente_origen`),
  KEY `FK_PACIENTE_TUTOR` (`id_tutor`),
  CONSTRAINT `FK_PACIENTE_TUTOR` FOREIGN KEY (`id_tutor`) REFERENCES `tutor` (`id_tutor`),
  CONSTRAINT `FK_PACIENTE_UNIDAD_ORIGEN` FOREIGN KEY (`id_unidad_origen`) REFERENCES `unidad` (`id_unidad`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `paciente_censo` (
  `id_paciente_censo` int NOT NULL AUTO_INCREMENT,
  `id_paciente` char(36) NOT NULL,
  `id_censo` int NOT NULL,
  `id_unidad` int NOT NULL DEFAULT '1',
  PRIMARY KEY (`id_paciente_censo`),
  UNIQUE KEY `UQ_PACIENTE_CENSO` (`id_paciente`,`id_censo`),
  KEY `FK_PCENSO_CENSO` (`id_censo`),
  KEY `idx_paciente_censo_unidad` (`id_unidad`),
  CONSTRAINT `FK_PACIENTE_CENSO_UNIDAD` FOREIGN KEY (`id_unidad`) REFERENCES `unidad` (`id_unidad`),
  CONSTRAINT `FK_PCENSO_CENSO` FOREIGN KEY (`id_censo`) REFERENCES `censo` (`id_censo`),
  CONSTRAINT `FK_PCENSO_PACIENTE` FOREIGN KEY (`id_paciente`) REFERENCES `paciente` (`id_paciente`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `paciente_comorbilidad` (
  `id_paciente_comorbilidad` int NOT NULL AUTO_INCREMENT,
  `id_paciente` char(36) NOT NULL,
  `id_comorbilidad` int NOT NULL,
  PRIMARY KEY (`id_paciente_comorbilidad`),
  UNIQUE KEY `UQ_PACIENTE_COMORBILIDAD` (`id_paciente`,`id_comorbilidad`),
  KEY `FK_PC_COMORBILIDAD` (`id_comorbilidad`),
  CONSTRAINT `FK_PC_COMORBILIDAD` FOREIGN KEY (`id_comorbilidad`) REFERENCES `comorbilidad` (`id_comorbilidad`),
  CONSTRAINT `FK_PC_PACIENTE` FOREIGN KEY (`id_paciente`) REFERENCES `paciente` (`id_paciente`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `paloteo_covid` (
  `id_paloteo` int NOT NULL AUTO_INCREMENT,
  `id_unidad` int NOT NULL,
  `anio` smallint unsigned NOT NULL,
  `mes` tinyint unsigned NOT NULL,
  `datos_json` longtext NOT NULL,
  `id_usuario` int NOT NULL,
  `actualizado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_paloteo`),
  UNIQUE KEY `uq_paloteo_covid_periodo` (`id_unidad`,`anio`,`mes`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `paloteo_general` (
  `id_paloteo` int NOT NULL AUTO_INCREMENT,
  `id_unidad` int NOT NULL,
  `anio` smallint unsigned NOT NULL,
  `mes` tinyint unsigned NOT NULL,
  `datos_json` longtext NOT NULL,
  `id_usuario` int NOT NULL,
  `actualizado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_paloteo`),
  UNIQUE KEY `uq_paloteo_general_periodo` (`id_unidad`,`anio`,`mes`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `paloteo_influenza` (
  `id_paloteo` int NOT NULL AUTO_INCREMENT,
  `id_unidad` int NOT NULL,
  `anio` smallint unsigned NOT NULL,
  `mes` tinyint unsigned NOT NULL,
  `datos_json` longtext NOT NULL,
  `id_usuario` int NOT NULL,
  `actualizado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_paloteo`),
  UNIQUE KEY `uq_paloteo_influenza_periodo` (`id_unidad`,`anio`,`mes`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `presentacion` (
  `id_presentacion` int NOT NULL AUTO_INCREMENT,
  `id_biologico` int NOT NULL,
  `nombre_presentacion` varchar(100) NOT NULL,
  `dosis_por_frasco` int NOT NULL,
  `ml_por_dosis` decimal(5,2) NOT NULL,
  PRIMARY KEY (`id_presentacion`),
  KEY `FK_PRESENTACION_BIOLOGICO` (`id_biologico`),
  CONSTRAINT `FK_PRESENTACION_BIOLOGICO` FOREIGN KEY (`id_biologico`) REFERENCES `biologico` (`id_biologico`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `rol` (
  `id_rol` int NOT NULL AUTO_INCREMENT,
  `nombre_rol` varchar(50) NOT NULL,
  PRIMARY KEY (`id_rol`),
  UNIQUE KEY `nombre_rol` (`nombre_rol`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `tutor` (
  `id_tutor` int NOT NULL AUTO_INCREMENT,
  `id_tutor_origen` int DEFAULT NULL,
  `id_unidad_origen` int DEFAULT NULL,
  `ap_pat` varchar(50) NOT NULL,
  `ap_mat` varchar(50) NOT NULL,
  `nombres` varchar(100) NOT NULL,
  `fecha_nacimiento` date NOT NULL,
  `telefono_tutor` varchar(15) NOT NULL,
  `sexo` char(1) NOT NULL,
  `curp` char(18) DEFAULT NULL,
  `calle_tutor` varchar(100) DEFAULT NULL,
  `num_tutor` varchar(10) DEFAULT NULL,
  `colonia_tutor` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id_tutor`),
  UNIQUE KEY `UQ_TUTOR_ORIGEN` (`id_unidad_origen`,`id_tutor_origen`),
  CONSTRAINT `FK_TUTOR_UNIDAD_ORIGEN` FOREIGN KEY (`id_unidad_origen`) REFERENCES `unidad` (`id_unidad`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `unidad` (
  `id_unidad` int NOT NULL AUTO_INCREMENT,
  `nombre_unidad` varchar(150) NOT NULL,
  `clues` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id_unidad`),
  UNIQUE KEY `clues` (`clues`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `usuario` (
  `id_usuario` int NOT NULL AUTO_INCREMENT,
  `nombre_usuario` varchar(50) NOT NULL,
  `contrasena` varchar(255) NOT NULL,
  `ap_pat` varchar(50) NOT NULL,
  `ap_mat` varchar(50) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `id_rol` int NOT NULL,
  `id_unidad` int DEFAULT NULL,
  PRIMARY KEY (`id_usuario`),
  UNIQUE KEY `nombre_usuario` (`nombre_usuario`),
  KEY `FK_USUARIO_ROL` (`id_rol`),
  KEY `FK_USUARIO_UNIDAD` (`id_unidad`),
  CONSTRAINT `FK_USUARIO_ROL` FOREIGN KEY (`id_rol`) REFERENCES `rol` (`id_rol`),
  CONSTRAINT `FK_USUARIO_UNIDAD` FOREIGN KEY (`id_unidad`) REFERENCES `unidad` (`id_unidad`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('2','Antihepatitis B');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('3','Antineumococica Conjugada (13)');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('14','Antineumococica Conjugada (20)');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('15','Antineumococica poliscarida (23)');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('5','Antirotavirus');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('1','BCG');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('16','COVID 19 Moderna');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('17','COVID 19 Pfizer');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('7','DPT');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('9','Hepatitis A');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('4','Hexavalente acelular');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('18','Influenza');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('11','SR');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('6','SRP');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('13','Td');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('12','Tdpa');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('8','Varicela');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('10','VPH');
INSERT INTO `biologico` (`id_biologico`,`nombre_biologico`) VALUES ('19','VSR');
INSERT INTO `censo` (`id_censo`,`nombre_censo`,`id_esquema`) VALUES ('1','Censo de 0-9 años','1');
INSERT INTO `censo` (`id_censo`,`nombre_censo`,`id_esquema`) VALUES ('2','Censo de 10-19 años','2');
INSERT INTO `censo` (`id_censo`,`nombre_censo`,`id_esquema`) VALUES ('3','Censo de adultos y embarazadas','3');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('13','Afecciones cardiacas');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('6','Cancer');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('4','Cardiopatias agudas o cronicas');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('2','Diabetes mellitus');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('10','Discapacidades');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('12','Enfermedad cardiovascular');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('5','Enfermedad pulmonar cronica');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('7','Enfermedades cardiacas o pulmonares congenitas u otros');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('11','Fibrosis quistica');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('16','Hipertensión arterial');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('9','Inmunosupresion adquirida por enfermedad o tratamiento');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('8','Insuficencia Renal');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('3','Obesidad Morbida');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('15','Otros grupos');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('14','Personas con transplante de organos solidos');
INSERT INTO `comorbilidad` (`id_comorbilidad`,`nombre_comorbilidad`) VALUES ('1','VIH/Sida');
INSERT INTO `dosis` (`id_dosis`,`nombre_dosis`) VALUES ('2','1ª');
INSERT INTO `dosis` (`id_dosis`,`nombre_dosis`) VALUES ('3','2ª');
INSERT INTO `dosis` (`id_dosis`,`nombre_dosis`) VALUES ('4','3ª');
INSERT INTO `dosis` (`id_dosis`,`nombre_dosis`) VALUES ('6','Adicional');
INSERT INTO `dosis` (`id_dosis`,`nombre_dosis`) VALUES ('7','Anual');
INSERT INTO `dosis` (`id_dosis`,`nombre_dosis`) VALUES ('5','Refuerzo');
INSERT INTO `dosis` (`id_dosis`,`nombre_dosis`) VALUES ('1','Unica');
INSERT INTO `esquema` (`id_esquema`,`nombre_esquema`) VALUES ('1','Esquema 0-9 años');
INSERT INTO `esquema` (`id_esquema`,`nombre_esquema`) VALUES ('2','Esquema 10-19 años');
INSERT INTO `esquema` (`id_esquema`,`nombre_esquema`) VALUES ('3','Esquema adultos y embarazadas');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('1','1','1');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('2','1','2');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('36','1','3');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('4','1','4');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('5','1','5');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('6','1','6');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('8','1','7');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('9','1','8');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('10','1','9');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('11','1','10');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('7','1','11');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('3','1','14');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('12','1','16');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('13','1','17');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('14','1','18');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('15','2','1');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('17','2','2');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('21','2','10');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('16','2','11');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('18','2','12');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('20','2','13');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('22','2','16');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('23','2','17');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('24','2','18');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('19','2','19');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('30','3','2');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('37','3','3');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('31','3','10');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('29','3','11');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('25','3','12');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('27','3','13');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('28','3','14');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('38','3','15');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('32','3','16');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('33','3','17');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('34','3','18');
INSERT INTO `esquema_biologico` (`id_esquema_biologico`,`id_esquema`,`id_biologico`) VALUES ('26','3','19');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('1','1','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('2','2','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('3','3','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('4','3','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('5','3','4');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('68','4','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('6','4','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('7','4','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('8','4','4');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('9','4','5');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('10','5','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('11','5','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('12','6','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('13','6','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('14','7','6');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('15','8','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('16','9','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('17','10','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('18','11','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('19','12','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('20','12','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('21','12','5');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('22','13','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('23','13','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('24','13','5');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('25','14','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('26','14','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('27','14','7');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('28','15','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('29','16','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('30','17','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('31','17','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('32','18','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('33','19','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('34','20','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('35','20','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('36','20','4');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('37','20','5');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('38','21','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('39','21','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('40','21','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('41','21','4');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('42','22','5');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('43','23','5');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('44','24','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('45','24','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('46','24','7');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('47','25','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('48','26','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('49','27','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('50','27','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('51','27','4');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('52','27','5');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('53','28','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('54','29','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('55','30','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('56','30','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('57','31','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('58','31','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('59','31','4');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('60','32','5');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('61','33','5');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('62','34','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('63','34','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('64','34','7');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('69','36','2');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('70','36','3');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('71','36','4');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('72','37','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('73','38','1');
INSERT INTO `esquema_biologico_dosis` (`id_esquema_biologico_dosis`,`id_esquema_biologico`,`id_dosis`) VALUES ('74','38','5');
INSERT INTO `jeringa` (`id_jeringa`,`tipo`) VALUES ('6','20x32');
INSERT INTO `jeringa` (`id_jeringa`,`tipo`) VALUES ('1','22x32');
INSERT INTO `jeringa` (`id_jeringa`,`tipo`) VALUES ('4','23x25');
INSERT INTO `jeringa` (`id_jeringa`,`tipo`) VALUES ('3','25x16');
INSERT INTO `jeringa` (`id_jeringa`,`tipo`) VALUES ('5','25x25');
INSERT INTO `jeringa` (`id_jeringa`,`tipo`) VALUES ('2','27x13');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('1','1','Presentacion BCG','10','0.10');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('2','2','Presentacion Hepatitis B pediatrica','20','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('3','2','Presentacion Hepatitis B adultos','10','1.00');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('4','3','Presentacion Neumococo conjugada (13)','1','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('5','4','Presentacion Hexavalente','1','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('6','5','Presentacion Antirotavirus','1','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('7','6','Presentacion SRP','1','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('8','7','Presentacion DPT','10','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('9','8','Presentacion varicela','1','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('10','9','Presentacion Hepatitis A','1','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('11','11','Presentacion SR','10','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('12','12','Presentacion Tdpa','1','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('13','13','Presentacion Td','10','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('14','14','Presentacion Neumococo Conjugada (20)','1','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('15','15','Presentacion Neumococo Poliscarida','1','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('16','16','Presentacion COVID moderna adultos','5','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('17','16','Presentacion COVID moderna pediatrica','10','0.25');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('18','17','Presentacion Pfizer','6','0.30');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('19','18','Presentacion  Influenza adultos','10','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('20','18','Presentatcion Influenza pediatrica','20','0.25');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('21','19','Presentacion VSR','1','0.50');
INSERT INTO `presentacion` (`id_presentacion`,`id_biologico`,`nombre_presentacion`,`dosis_por_frasco`,`ml_por_dosis`) VALUES ('22','10','Presentacion VPH','1','0.50');
INSERT INTO `rol` (`id_rol`,`nombre_rol`) VALUES ('4','Admin Unidad');
INSERT INTO `rol` (`id_rol`,`nombre_rol`) VALUES ('1','Administrador');
INSERT INTO `rol` (`id_rol`,`nombre_rol`) VALUES ('3','Personal de unidad');
INSERT INTO `rol` (`id_rol`,`nombre_rol`) VALUES ('2','Supervisor');
SET FOREIGN_KEY_CHECKS=1;
