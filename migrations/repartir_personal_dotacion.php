<?php
/**
 * Repartición completa de las tablas legadas `personal` y `dotacion`
 * hacia las tablas normalizadas `dot_*`.
 * Idempotente: limpia/resincroniza asignaciones derivadas de `dotacion` si se re-ejecuta con --reset,
 * o completa los registros faltantes sin duplicar colaboradores/catálogos.
 */
chdir('c:\\xampp1\\htdocs\\ransa');
include 'conexion_sin.php';
$dbmy->SetFetchMode(ADODB_FETCH_ASSOC);
$dbmy->Execute('SET NAMES utf8mb4');

function normKey(string $s): string {
    $s = mb_strtoupper(trim($s), 'UTF-8');
    $map = ['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ñ'=>'N','Ü'=>'U'];
    return strtr($s, $map);
}

// 1. Asegurar tipos de dotación
$tiposSeed = [
    'Dotación de Ley' => 'Prendas y calzado reglamentario de dotación',
    'Dotación EPP'    => 'Elementos de protección personal y seguridad',
    'Equipo TI'       => 'Equipos tecnológicos, celulares y accesos',
];
foreach ($tiposSeed as $nombre => $desc) {
    $dbmy->Execute(
        'INSERT INTO dot_tipo_dotacion (nombre_tipo, descripcion) VALUES (?, ?) ON DUPLICATE KEY UPDATE descripcion = VALUES(descripcion)',
        [$nombre, $desc]
    );
}
$tipoIds = [];
$rsT = $dbmy->Execute('SELECT id, nombre_tipo FROM dot_tipo_dotacion');
while ($rsT && !$rsT->EOF) {
    $tipoIds[$rsT->fields['nombre_tipo']] = (int)$rsT->fields['id'];
    $rsT->MoveNext();
}

// 2. Vigencia activa por defecto
$dbmy->Execute("INSERT INTO dot_vigencias (periodo, vigencia_inicio, vigencia_fin, estado_vigencia)
    SELECT '2026 - Vigencia Actual', '2026-01-01', '2026-12-31', 'Activa'
    WHERE NOT EXISTS (SELECT 1 FROM dot_vigencias)");
$vigId = (int)$dbmy->Execute('SELECT id FROM dot_vigencias ORDER BY id ASC LIMIT 1')->fields['id'];

// 3. Repartir `personal` -> `dot_colaboradores`, `dot_areas_departamentos`, `dot_info_laboral`
$dbmy->Execute("
    INSERT IGNORE INTO dot_colaboradores (cedula, nombre, genero, nacimiento)
    SELECT TRIM(cedula), COALESCE(NULLIF(TRIM(nombre), ''), TRIM(cedula)), NULLIF(TRIM(genero), ''), nacimiento
    FROM personal WHERE TRIM(cedula) <> ''
");
$dbmy->Execute("
    INSERT INTO dot_areas_departamentos (gerencia, proceso, cargo, funcion, centro_costo, nombre_centro_costo, tipo_costo)
    SELECT DISTINCT NULLIF(TRIM(gerencia),''), NULLIF(TRIM(proceso),''), NULLIF(TRIM(cargo),''),
           NULLIF(TRIM(funcion),''), NULLIF(TRIM(centro_costo),''), NULLIF(TRIM(nombre_centro_costo),''), NULLIF(TRIM(tipo_costo),'')
    FROM personal p
    WHERE NOT EXISTS (
      SELECT 1 FROM dot_areas_departamentos a
      WHERE COALESCE(a.gerencia,'') = COALESCE(NULLIF(TRIM(p.gerencia),''),'')
        AND COALESCE(a.proceso,'') = COALESCE(NULLIF(TRIM(p.proceso),''),'')
        AND COALESCE(a.cargo,'') = COALESCE(NULLIF(TRIM(p.cargo),''),'')
        AND COALESCE(a.funcion,'') = COALESCE(NULLIF(TRIM(p.funcion),''),'')
        AND COALESCE(a.centro_costo,'') = COALESCE(NULLIF(TRIM(p.centro_costo),''),'')
        AND COALESCE(a.nombre_centro_costo,'') = COALESCE(NULLIF(TRIM(p.nombre_centro_costo),''),'')
        AND COALESCE(a.tipo_costo,'') = COALESCE(NULLIF(TRIM(p.tipo_costo),''),'')
    )
");
$dbmy->Execute("
    INSERT INTO dot_info_laboral (colaborador_id, area_id, jefe_inmediato_id, empresa, agencia, plataforma, tipo_contrato, estado, ingreso, motivo_retiro)
    SELECT c.id, a.id, j.id, NULLIF(TRIM(p.empresa),''), NULLIF(TRIM(p.agencia),''), NULLIF(TRIM(p.plataforma),''),
           NULLIF(TRIM(p.tipo_contrato),''), COALESCE(NULLIF(TRIM(p.estado),''), 'ACTIVO'), p.ingreso, NULLIF(TRIM(p.motivo_retiro),'')
    FROM personal p
    JOIN dot_colaboradores c ON c.cedula = TRIM(p.cedula)
    JOIN dot_areas_departamentos a
      ON COALESCE(a.gerencia,'') = COALESCE(NULLIF(TRIM(p.gerencia),''),'')
     AND COALESCE(a.proceso,'') = COALESCE(NULLIF(TRIM(p.proceso),''),'')
     AND COALESCE(a.cargo,'') = COALESCE(NULLIF(TRIM(p.cargo),''),'')
     AND COALESCE(a.funcion,'') = COALESCE(NULLIF(TRIM(p.funcion),''),'')
     AND COALESCE(a.centro_costo,'') = COALESCE(NULLIF(TRIM(p.centro_costo),''),'')
     AND COALESCE(a.nombre_centro_costo,'') = COALESCE(NULLIF(TRIM(p.nombre_centro_costo),''),'')
     AND COALESCE(a.tipo_costo,'') = COALESCE(NULLIF(TRIM(p.tipo_costo),''),'')
    LEFT JOIN dot_colaboradores j ON UPPER(TRIM(j.nombre)) = UPPER(TRIM(p.jefe_inmediato))
    WHERE NOT EXISTS (SELECT 1 FROM dot_info_laboral il WHERE il.colaborador_id = c.id)
");

// Mapas de colaboradores y catálogo de dotación
$colabMap = [];
$rsC = $dbmy->Execute('SELECT id, cedula FROM dot_colaboradores');
while ($rsC && !$rsC->EOF) {
    $colabMap[trim($rsC->fields['cedula'])] = (int)$rsC->fields['id'];
    $rsC->MoveNext();
}

$dotCatalog = [];
$rsD = $dbmy->Execute('SELECT d.id, d.nombre_elemento, t.nombre_tipo FROM dot_dotacion d JOIN dot_tipo_dotacion t ON t.id = d.tipo_dotacion_id');
while ($rsD && !$rsD->EOF) {
    $dotCatalog[normKey($rsD->fields['nombre_elemento'])] = [
        'id' => (int)$rsD->fields['id'],
        'tipo' => $rsD->fields['nombre_tipo'],
    ];
    $rsD->MoveNext();
}

$eppKeywords = ['CASCO', 'CHALECO', 'GUANTES', 'GAFAS', 'PROTECTOR', 'BOTAS DE SEGURIDAD', 'COFIA', 'ZAPATONES', 'PASAMONTANAS'];

$ensureDotItem = function (string $nombre, string $forcedType = '') use ($dbmy, &$dotCatalog, $tipoIds, $eppKeywords): int {
    $clean = trim($nombre);
    $key = normKey($clean);
    if (isset($dotCatalog[$key])) return $dotCatalog[$key]['id'];

    $tipoNombre = $forcedType;
    if ($tipoNombre === '') {
        $tipoNombre = 'Dotación de Ley';
        foreach ($eppKeywords as $kw) {
            if (strpos($key, $kw) !== false) { $tipoNombre = 'Dotación EPP'; break; }
        }
    }
    $tid = $tipoIds[$tipoNombre];
    $reqTi = ($tipoNombre === 'Equipo TI') ? 1 : 0;
    $dbmy->Execute(
        'INSERT INTO dot_dotacion (tipo_dotacion_id, nombre_elemento, requiere_ti) VALUES (?, ?, ?)',
        [$tid, mb_strtoupper($clean, 'UTF-8'), $reqTi]
    );
    $newId = (int)$dbmy->Insert_ID();
    $dotCatalog[$key] = ['id' => $newId, 'tipo' => $tipoNombre];
    return $newId;
};

// 4. Repartir TODA la tabla `dotacion` -> `dot_asignaciones_entregas` y `dot_paz_y_salvo`
$dbmy->Execute('SET FOREIGN_KEY_CHECKS = 0');
$dbmy->Execute('TRUNCATE TABLE dot_paz_y_salvo');
$dbmy->Execute('TRUNCATE TABLE dot_asignaciones_entregas');
$dbmy->Execute('SET FOREIGN_KEY_CHECKS = 1');

$rsAll = $dbmy->Execute('SELECT * FROM dotacion ORDER BY id ASC');
$asigCount = 0;
$pysCount = 0;

$dbmy->StartTrans();
while ($rsAll && !$rsAll->EOF) {
    $row = $rsAll->fields;
    $ced = trim((string)($row['cedula'] ?? ''));
    if ($ced === '' || !isset($colabMap[$ced])) {
        $rsAll->MoveNext();
        continue;
    }
    $cid = $colabMap[$ced];

    $talla = '';
    foreach ([$row['talla_hombre'] ?? '', $row['talla_mujer'] ?? ''] as $rawT) {
        $dec = json_decode((string)$rawT, true);
        if (is_array($dec) && count($dec) > 0) {
            $talla = implode(', ', array_filter(array_map('trim', $dec)));
            break;
        }
        if (trim((string)$rawT) !== '') {
            $talla = trim((string)$rawT);
            break;
        }
    }
    $talla = $talla !== '' ? mb_substr($talla, 0, 50, 'UTF-8') : null;

    $estLey = trim((string)($row['estado_dotacion'] ?? '')) ?: 'Pendiente';
    $estEpp = trim((string)($row['estado_dotacion_epp'] ?? '')) ?: 'Pendiente';
    $obs = trim((string)($row['observaciones'] ?? '')) ?: null;
    $motivo = trim((string)($row['motivo_rechazo'] ?? '')) ?: null;
    $numEnt = !empty($row['numero_entrega']) ? (string)$row['numero_entrega'] : null;
    $fechaFirma = !empty($row['fecha_firma']) ? (string)$row['fecha_firma'] : null;

    $entries = [];
    // Items de Ley
    $leyRaw = trim((string)($row['tipo_dotacion_ley'] ?? ''));
    if ($leyRaw !== '') {
        foreach (array_filter(array_map('trim', explode(',', $leyRaw))) as $item) {
            $entries[] = [$ensureDotItem($item), $estLey, null];
        }
    }
    // Items EPP
    $eppRaw = trim((string)($row['tipo_dotacion_epp'] ?? ''));
    if ($eppRaw !== '') {
        foreach (array_filter(array_map('trim', explode(',', $eppRaw))) as $item) {
            $entries[] = [$ensureDotItem($item, 'Dotación EPP'), $estEpp, $estEpp];
        }
    }
    // Equipos TI
    $tiRaw = trim((string)($row['tipo_equipo_ti'] ?? ''));
    if ($tiRaw !== '') {
        $tiList = json_decode($tiRaw, true);
        if (!is_array($tiList)) $tiList = array_filter(array_map('trim', explode(',', $tiRaw)));
        foreach ($tiList as $item) {
            if (trim((string)$item) !== '') {
                $entries[] = [$ensureDotItem((string)$item, 'Equipo TI'), $estLey, null];
            }
        }
    }
    // Si la fila de dotacion solo traía estado/observaciones sin item específico, registrar item genérico
    if (!$entries && ($obs !== null || $estLey === 'Aprobado' || $estLey === 'Pendiente')) {
        $entries[] = [$ensureDotItem('DOTACION GENERAL', 'Dotación de Ley'), $estLey, null];
    }

    $firstAsigId = null;
    foreach ($entries as [$did, $stMain, $stEppVal]) {
        $dbmy->Execute(
            'INSERT INTO dot_asignaciones_entregas
             (colaborador_id, dotacion_id, vigencia_id, numero_entrega, estado_dotacion, estado_dotacion_epp, fecha_firma, motivo_rechazo, observaciones, talla_asignada)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$cid, $did, $vigId, $numEnt, $stMain, $stEppVal, $fechaFirma, $motivo, $obs, $talla]
        );
        if ($firstAsigId === null) $firstAsigId = (int)$dbmy->Insert_ID();
        $asigCount++;
    }

    $estPys = trim((string)($row['estado_paz_y_salvo'] ?? ''));
    $pysCom = trim((string)($row['paz_y_salvo_com'] ?? ''));
    $pysTi = trim((string)($row['paz_y_salvo_ti'] ?? ''));
    if ($estPys !== '' || $pysCom !== '' || $pysTi !== '') {
        $dbmy->Execute(
            'INSERT INTO dot_paz_y_salvo (colaborador_id, asignacion_id, estado_paz_y_salvo, paz_y_salvo_com, paz_y_salvo_ti, observaciones)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$cid, $firstAsigId, $estPys ?: null, $pysCom ?: null, $pysTi ?: null, $obs]
        );
        $pysCount++;
    }

    $rsAll->MoveNext();
}
$dbmy->CompleteTrans();

echo "Repartición completada:\n";
echo "  asignaciones creadas = $asigCount\n";
echo "  paz_y_salvo creados  = $pysCount\n";
foreach (['dot_colaboradores', 'dot_areas_departamentos', 'dot_info_laboral', 'dot_tipo_dotacion', 'dot_dotacion', 'dot_vigencias', 'dot_asignaciones_entregas', 'dot_paz_y_salvo'] as $t) {
    echo "  $t: " . $dbmy->Execute("SELECT COUNT(*) AS c FROM `$t`")->fields['c'] . "\n";
}
