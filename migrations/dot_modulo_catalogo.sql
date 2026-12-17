-- Migración e inicialización de catálogos para el módulo de Dotación (tablas Dot_*)
-- Idempotente: puede ejecutarse múltiples veces sin duplicar registros.

-- 1. Columna opcional para guardar la talla asignada en cada entrega (Paso 4 y Acta Paso 5)
SET @col_talla_exists = (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'dot_asignaciones_entregas'
    AND COLUMN_NAME = 'talla_asignada'
);

SET @sql_add_talla = IF(
  @col_talla_exists = 0,
  'ALTER TABLE `dot_asignaciones_entregas` ADD COLUMN `talla_asignada` VARCHAR(50) NULL AFTER `observaciones`',
  'SELECT 1'
);
PREPARE stmt_add_talla FROM @sql_add_talla;
EXECUTE stmt_add_talla;
DEALLOCATE PREPARE stmt_add_talla;

-- 2. Catálogo de tipos de dotación
INSERT INTO `dot_tipo_dotacion` (`nombre_tipo`, `descripcion`)
VALUES
  ('Dotación de Ley', 'Prendas y calzado reglamentario de dotación'),
  ('Dotación EPP', 'Elementos de protección personal y seguridad'),
  ('Equipo TI', 'Equipos tecnológicos, celulares y accesos')
ON DUPLICATE KEY UPDATE `descripcion` = VALUES(`descripcion`);

-- 3. Vigencia activa por defecto
INSERT INTO `dot_vigencias` (`periodo`, `vigencia_inicio`, `vigencia_fin`, `estado_vigencia`)
SELECT '2026 - Vigencia Actual', '2026-01-01', '2026-12-31', 'Activa'
WHERE NOT EXISTS (
  SELECT 1 FROM `dot_vigencias` WHERE `periodo` = '2026 - Vigencia Actual'
);

-- 3.1 Vigencias de dotación para 2026 y 2027
INSERT INTO `dot_vigencias` (`periodo`, `vigencia_inicio`, `vigencia_fin`, `estado_vigencia`)
SELECT nuevas.`periodo`, nuevas.`vigencia_inicio`, nuevas.`vigencia_fin`, nuevas.`estado_vigencia`
FROM (
  SELECT '2027 - Dotación de Ley 1' AS `periodo`, '2027-01-01' AS `vigencia_inicio`, '2027-12-31' AS `vigencia_fin`, 'Activa' AS `estado_vigencia`
  UNION ALL SELECT '2027 - Dotación de Ley 2', '2027-01-01', '2027-12-31', 'Activa'
  UNION ALL SELECT '2027 - Dotación de Ley 3', '2027-01-01', '2027-12-31', 'Activa'
  UNION ALL SELECT '2027 - Ingreso', '2027-01-01', '2027-12-31', 'Activa'
  UNION ALL SELECT '2027 - Cambio', '2027-01-01', '2027-12-31', 'Activa'
  UNION ALL SELECT '2026 - Dotación de Ley 3', '2026-01-01', '2026-12-31', 'Activa'
  UNION ALL SELECT '2026 - Ingreso', '2026-01-01', '2026-12-31', 'Activa'
  UNION ALL SELECT '2026 - Cambio', '2026-01-01', '2026-12-31', 'Activa'
) AS nuevas
WHERE NOT EXISTS (
  SELECT 1 FROM `dot_vigencias` existentes WHERE existentes.`periodo` = nuevas.`periodo`
);

-- 4. Catálogo de elementos de dotación (dot_dotacion)
SET @tipo_ley_id = (SELECT `id` FROM `dot_tipo_dotacion` WHERE `nombre_tipo` = 'Dotación de Ley' LIMIT 1);
SET @tipo_epp_id = (SELECT `id` FROM `dot_tipo_dotacion` WHERE `nombre_tipo` = 'Dotación EPP' LIMIT 1);
SET @tipo_ti_id  = (SELECT `id` FROM `dot_tipo_dotacion` WHERE `nombre_tipo` = 'Equipo TI' LIMIT 1);

INSERT INTO `dot_dotacion` (`tipo_dotacion_id`, `nombre_elemento`, `talla_hombre`, `talla_mujer`, `requiere_ti`)
SELECT @tipo_ley_id, item.nombre, 'S/M/L/XL/XXL', 'S/M/L', 0
FROM (
  SELECT 'BATA ANTIFLUIDOS' AS nombre
  UNION ALL SELECT 'BATA POLIESTER'
  UNION ALL SELECT 'BONO DE DOTACIÓN'
  UNION ALL SELECT 'BOTAS'
  UNION ALL SELECT 'CAMISA ADMS MC'
  UNION ALL SELECT 'CAMISA ADMS ML'
  UNION ALL SELECT 'CAMISETA GRIS MC'
  UNION ALL SELECT 'CHANCHON TIPO PILOTO'
  UNION ALL SELECT 'CHAQUETA'
  UNION ALL SELECT 'CHAQUETA TERMICA'
  UNION ALL SELECT 'CHAQUETA TERMICA AZUL CLARO CALIDAD'
  UNION ALL SELECT 'COFIA'
  UNION ALL SELECT 'JEAN'
  UNION ALL SELECT 'MEDIAS'
  UNION ALL SELECT 'OVEROL PILOTO NEGRO'
  UNION ALL SELECT 'PANTALON'
  UNION ALL SELECT 'PANTALON TERMICO'
  UNION ALL SELECT 'PASAMONTAÑAS'
  UNION ALL SELECT 'PIJAMA GRUESA'
  UNION ALL SELECT 'POLO BEIGE MC'
  UNION ALL SELECT 'POLO BEIGE ML'
  UNION ALL SELECT 'POLO VERDE MC'
  UNION ALL SELECT 'POLO VERDE ML'
  UNION ALL SELECT 'ZAPATONES'
) AS item
WHERE @tipo_ley_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM `dot_dotacion` d
    WHERE d.`tipo_dotacion_id` = @tipo_ley_id AND UPPER(d.`nombre_elemento`) = UPPER(item.nombre)
  );

INSERT INTO `dot_dotacion` (`tipo_dotacion_id`, `nombre_elemento`, `talla_hombre`, `talla_mujer`, `requiere_ti`)
SELECT @tipo_epp_id, item.nombre, 'Única / 38-44', 'Única / 35-39', 0
FROM (
  SELECT 'CASCO' AS nombre
  UNION ALL SELECT 'CHALECO'
  UNION ALL SELECT 'GUANTES'
  UNION ALL SELECT 'GUANTES AZULES TERMICOS'
  UNION ALL SELECT 'GUANTES FLECCE'
  UNION ALL SELECT 'GUANTES NITRILO'
  UNION ALL SELECT 'GAFAS DE SEGURIDAD'
  UNION ALL SELECT 'PROTECTOR AUDITIVO'
  UNION ALL SELECT 'BOTAS DE SEGURIDAD'
) AS item
WHERE @tipo_epp_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM `dot_dotacion` d
    WHERE d.`tipo_dotacion_id` = @tipo_epp_id AND UPPER(d.`nombre_elemento`) = UPPER(item.nombre)
  );

INSERT INTO `dot_dotacion` (`tipo_dotacion_id`, `nombre_elemento`, `talla_hombre`, `talla_mujer`, `requiere_ti`)
SELECT @tipo_ti_id, item.nombre, NULL, NULL, 1
FROM (
  SELECT 'All In One' AS nombre
  UNION ALL SELECT 'Celular'
  UNION ALL SELECT 'Laptop'
  UNION ALL SELECT 'SAP'
) AS item
WHERE @tipo_ti_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM `dot_dotacion` d
    WHERE d.`tipo_dotacion_id` = @tipo_ti_id AND UPPER(d.`nombre_elemento`) = UPPER(item.nombre)
  );

-- 5. Áreas / Departamentos desde personal existente
INSERT INTO `dot_areas_departamentos` (`gerencia`, `proceso`, `cargo`, `funcion`, `centro_costo`, `nombre_centro_costo`, `tipo_costo`)
SELECT DISTINCT
  NULLIF(TRIM(p.`gerencia`), ''),
  NULLIF(TRIM(p.`proceso`), ''),
  NULLIF(TRIM(p.`cargo`), ''),
  NULLIF(TRIM(p.`funcion`), ''),
  NULLIF(TRIM(p.`centro_costo`), ''),
  NULLIF(TRIM(p.`nombre_centro_costo`), ''),
  NULLIF(TRIM(p.`tipo_costo`), '')
FROM `personal` p
WHERE NOT EXISTS (
  SELECT 1 FROM `dot_areas_departamentos` a
  WHERE COALESCE(a.`gerencia`, '') = COALESCE(NULLIF(TRIM(p.`gerencia`), ''), '')
    AND COALESCE(a.`proceso`, '') = COALESCE(NULLIF(TRIM(p.`proceso`), ''), '')
    AND COALESCE(a.`cargo`, '') = COALESCE(NULLIF(TRIM(p.`cargo`), ''), '')
    AND COALESCE(a.`funcion`, '') = COALESCE(NULLIF(TRIM(p.`funcion`), ''), '')
    AND COALESCE(a.`centro_costo`, '') = COALESCE(NULLIF(TRIM(p.`centro_costo`), ''), '')
    AND COALESCE(a.`nombre_centro_costo`, '') = COALESCE(NULLIF(TRIM(p.`nombre_centro_costo`), ''), '')
    AND COALESCE(a.`tipo_costo`, '') = COALESCE(NULLIF(TRIM(p.`tipo_costo`), ''), '')
);

-- 6. Colaboradores desde personal existente
INSERT IGNORE INTO `dot_colaboradores` (`cedula`, `nombre`, `genero`, `nacimiento`)
SELECT
  TRIM(p.`cedula`),
  COALESCE(NULLIF(TRIM(p.`nombre`), ''), TRIM(p.`cedula`)),
  NULLIF(TRIM(p.`genero`), ''),
  p.`nacimiento`
FROM `personal` p
WHERE TRIM(p.`cedula`) <> '';

-- 7. Información laboral desde personal existente
INSERT INTO `dot_info_laboral` (
  `colaborador_id`, `area_id`, `jefe_inmediato_id`,
  `empresa`, `agencia`, `plataforma`, `tipo_contrato`, `estado`, `ingreso`, `motivo_retiro`
)
SELECT
  c.`id`,
  a.`id`,
  jefe.`id`,
  NULLIF(TRIM(p.`empresa`), ''),
  NULLIF(TRIM(p.`agencia`), ''),
  NULLIF(TRIM(p.`plataforma`), ''),
  NULLIF(TRIM(p.`tipo_contrato`), ''),
  COALESCE(NULLIF(TRIM(p.`estado`), ''), 'ACTIVO'),
  p.`ingreso`,
  NULLIF(TRIM(p.`motivo_retiro`), '')
FROM `personal` p
INNER JOIN `dot_colaboradores` c ON c.`cedula` = TRIM(p.`cedula`)
INNER JOIN `dot_areas_departamentos` a
  ON COALESCE(a.`gerencia`, '') = COALESCE(NULLIF(TRIM(p.`gerencia`), ''), '')
 AND COALESCE(a.`proceso`, '') = COALESCE(NULLIF(TRIM(p.`proceso`), ''), '')
 AND COALESCE(a.`cargo`, '') = COALESCE(NULLIF(TRIM(p.`cargo`), ''), '')
 AND COALESCE(a.`funcion`, '') = COALESCE(NULLIF(TRIM(p.`funcion`), ''), '')
 AND COALESCE(a.`centro_costo`, '') = COALESCE(NULLIF(TRIM(p.`centro_costo`), ''), '')
 AND COALESCE(a.`nombre_centro_costo`, '') = COALESCE(NULLIF(TRIM(p.`nombre_centro_costo`), ''), '')
 AND COALESCE(a.`tipo_costo`, '') = COALESCE(NULLIF(TRIM(p.`tipo_costo`), ''), '')
LEFT JOIN `dot_colaboradores` jefe
  ON UPPER(TRIM(jefe.`nombre`)) = UPPER(TRIM(p.`jefe_inmediato`))
WHERE NOT EXISTS (
  SELECT 1 FROM `dot_info_laboral` il WHERE il.`colaborador_id` = c.`id`
);
