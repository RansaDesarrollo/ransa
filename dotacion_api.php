<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/conexion.php';

$dbmy->SetFetchMode(ADODB_FETCH_ASSOC);
$dbmy->Execute('SET NAMES utf8mb4');

function res(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function fail(int $code, string $msg): void { res($code, ['ok' => false, 'message' => $msg]); }
function txt(array $s, string $k, int $max): ?string {
    if (!isset($s[$k]) || $s[$k] === '') return null;
    if (!is_scalar($s[$k])) fail(422, "Formato inválido en $k.");
    $v = trim((string)$s[$k]);
    if (mb_strlen($v, 'UTF-8') > $max) fail(422, "Longitud excedida en $k.");
    return $v === '' ? null : $v;
}
function fecha(array $s, string $k): ?string {
    $v = txt($s, $k, 10);
    if ($v === null) return null;
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : fail(422, "Fecha inválida en $k.");
}
function q($db, string $sql, array $p = []) {
    $r = $p ? $db->Execute($sql, $p) : $db->Execute($sql);
    if ($r === false) throw new RuntimeException('Error en consulta.');
    return $r;
}
function rows($db, string $sql, array $p = []): array { return q($db, $sql, $p)->GetRows(); }
function colList($db, string $sql, array $base = []): array {
    foreach (rows($db, $sql) as $r) {
        $v = trim((string)current($r));
        if ($v !== '' && !in_array($v, $base, true)) $base[] = $v;
    }
    sort($base, SORT_NATURAL | SORT_FLAG_CASE);
    return array_values($base);
}
function buildActa($db, int $cid): array {
    $c = q($db, 'SELECT id, cedula, nombre FROM dot_colaboradores WHERE id=?', [$cid]);
    if ($c->EOF) fail(404, 'Colaborador no encontrado.');
    $items = rows($db, "SELECT ae.id, ae.numero_entrega, ae.firma, ae.fecha_firma, ae.observaciones, ae.talla_asignada AS talla, dd.nombre_elemento, dd.requiere_ti, td.nombre_tipo FROM dot_asignaciones_entregas ae JOIN dot_dotacion dd ON dd.id=ae.dotacion_id JOIN dot_tipo_dotacion td ON td.id=dd.tipo_dotacion_id WHERE ae.colaborador_id=? AND ae.estado_dotacion='Aprobado' ORDER BY td.id, ae.id", [$cid]);
    $ley = $epp = $tallas = [];
    $firmaUrl = $fechaFirma = $num = null;
    foreach ($items as $r) {
        if (!empty($r['talla']) && !in_array($r['talla'], $tallas, true)) $tallas[] = $r['talla'];
        if ($r['nombre_tipo'] === 'Dotación EPP' || $r['nombre_tipo'] === 'Equipo TI' || (int)$r['requiere_ti'] === 1) $epp[] = $r; else $ley[] = $r;
        if (!empty($r['firma'])) $firmaUrl = $r['firma'];
        if (!empty($r['fecha_firma'])) $fechaFirma = $r['fecha_firma'];
        if (!empty($r['numero_entrega'])) $num = $r['numero_entrega'];
    }
    return ['colaborador' => $c->fields, 'tallas_resumen' => $tallas ? implode(', ', $tallas) : 'Sin especificar', 'dotacion_ley' => $ley, 'dotacion_epp' => $epp, 'firma_url' => $firmaUrl, 'fecha_firma' => $fechaFirma, 'numero_entrega' => $num];
}

$_SESSION['colaboradores_dotacion_csrf'] ??= bin2hex(random_bytes(32));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        $act = $_GET['accion'] ?? 'bootstrap';
        if ($act === 'bootstrap') {
            res(200, ['ok' => true, 'csrf_token' => $_SESSION['colaboradores_dotacion_csrf'], 'catalogos' => [
                'generos' => colList($dbmy, 'SELECT DISTINCT genero FROM dot_colaboradores WHERE genero IS NOT NULL', ['FEMENINO', 'MASCULINO']),
                'cargos' => colList($dbmy, 'SELECT DISTINCT cargo FROM dot_areas_departamentos WHERE cargo IS NOT NULL'),
                'gerencias' => colList($dbmy, 'SELECT DISTINCT gerencia FROM dot_areas_departamentos WHERE gerencia IS NOT NULL'),
                'procesos' => colList($dbmy, 'SELECT DISTINCT proceso FROM dot_areas_departamentos WHERE proceso IS NOT NULL'),
                'centros_costo' => colList($dbmy, 'SELECT DISTINCT centro_costo FROM dot_areas_departamentos WHERE centro_costo IS NOT NULL'),
                'centros_costo_detalle' => rows($dbmy, "SELECT DISTINCT centro_costo, nombre_centro_costo, tipo_costo FROM dot_areas_departamentos WHERE centro_costo IS NOT NULL AND TRIM(centro_costo) <> '' ORDER BY centro_costo"),
                'nombres_centro_costo' => colList($dbmy, 'SELECT DISTINCT nombre_centro_costo FROM dot_areas_departamentos WHERE nombre_centro_costo IS NOT NULL'),
                'tipos_costo' => colList($dbmy, 'SELECT DISTINCT tipo_costo FROM dot_areas_departamentos WHERE tipo_costo IS NOT NULL'),
                'empresas' => colList($dbmy, 'SELECT DISTINCT empresa FROM dot_info_laboral WHERE empresa IS NOT NULL', ['RANSA', 'CARGO', 'WCARGO']),
                'agencias' => colList($dbmy, 'SELECT DISTINCT agencia FROM dot_info_laboral WHERE agencia IS NOT NULL'),
                'plataformas' => colList($dbmy, 'SELECT DISTINCT plataforma FROM dot_info_laboral WHERE plataforma IS NOT NULL', ['FRIO', 'SECO']),
                'tipos_contrato' => [
                    ['value' => 'TEMPORAL', 'label' => 'Temporal'],
                    ['value' => 'DIRECTO', 'label' => 'Directo'],
                ],
                'estados' => colList($dbmy, 'SELECT DISTINCT estado FROM dot_info_laboral WHERE estado IS NOT NULL', ['ACTIVO', 'RETIRADO']),
                'tipos_dotacion' => rows($dbmy, 'SELECT id, nombre_tipo FROM dot_tipo_dotacion ORDER BY id'),
                'elementos_dotacion' => rows($dbmy, 'SELECT d.id, d.tipo_dotacion_id, t.nombre_tipo, d.nombre_elemento FROM dot_dotacion d JOIN dot_tipo_dotacion t ON t.id=d.tipo_dotacion_id ORDER BY t.id, d.nombre_elemento'),
                'vigencias' => rows($dbmy, 'SELECT id, periodo, estado_vigencia FROM dot_vigencias ORDER BY id DESC'),
                'colaboradores' => rows($dbmy, 'SELECT id, cedula, nombre, genero, nacimiento FROM dot_colaboradores ORDER BY nombre'),
                'tallas' => ['S', 'M', 'L', 'XL', 'XXL', '28', '30', '32', '34', '35', '36', '37', '38', '39', '40', '41', '42', '43', '44', 'Única'],
            ]]);
        }
        if ($act === 'colaborador') {
            $id = (int)($_GET['id'] ?? 0); $ced = trim((string)($_GET['cedula'] ?? ''));
            if ($id <= 0 && $ced === '') fail(400, 'Indica un colaborador.');
            $rs = q($dbmy, $id > 0 ? 'SELECT * FROM dot_colaboradores WHERE id=?' : 'SELECT * FROM dot_colaboradores WHERE cedula=?', [$id > 0 ? $id : $ced]);
            if ($rs->EOF) fail(404, 'Colaborador no encontrado.');
            $lab = q($dbmy, 'SELECT il.*, ad.gerencia, ad.proceso, ad.cargo, ad.funcion, ad.centro_costo, ad.nombre_centro_costo, ad.tipo_costo FROM dot_info_laboral il JOIN dot_areas_departamentos ad ON ad.id=il.area_id WHERE il.colaborador_id=? ORDER BY il.id DESC LIMIT 1', [(int)$rs->fields['id']]);
            res(200, ['ok' => true, 'colaborador' => $rs->fields, 'info_laboral' => $lab->EOF ? null : $lab->fields]);
        }
        if ($act === 'aprobaciones') {
            $qTxt = trim((string)($_GET['q'] ?? '')); $est = trim((string)($_GET['estado'] ?? ''));
            $w = []; $p = [];
            if ($qTxt !== '') {
                $w[] = '(c.cedula LIKE ? OR c.nombre LIKE ? OR EXISTS (SELECT 1 FROM dot_asignaciones_entregas ae_match JOIN dot_dotacion dd_match ON dd_match.id=ae_match.dotacion_id WHERE ae_match.colaborador_id=ae.colaborador_id AND COALESCE(ae_match.vigencia_id,0)=COALESCE(ae.vigencia_id,0) AND dd_match.nombre_elemento LIKE ?))';
                array_push($p, "%$qTxt%", "%$qTxt%", "%$qTxt%");
            }
            if ($est !== '' && strcasecmp($est, 'Todos') !== 0) {
                $w[] = 'EXISTS (SELECT 1 FROM dot_asignaciones_entregas ae_match WHERE ae_match.colaborador_id=ae.colaborador_id AND COALESCE(ae_match.vigencia_id,0)=COALESCE(ae.vigencia_id,0) AND ae_match.estado_dotacion=?)';
                $p[] = $est;
            }
            $wSql = $w ? 'WHERE ' . implode(' AND ', $w) : '';
            $counts = rows($dbmy, "SELECT COUNT(DISTINCT CASE WHEN estado_dotacion='Pendiente' THEN CONCAT(colaborador_id, '-', COALESCE(vigencia_id,0)) END) AS pendientes, COUNT(DISTINCT CASE WHEN estado_dotacion='Aprobado' THEN CONCAT(colaborador_id, '-', COALESCE(vigencia_id,0)) END) AS aprobadas, COUNT(DISTINCT CASE WHEN estado_dotacion='Rechazado' THEN CONCAT(colaborador_id, '-', COALESCE(vigencia_id,0)) END) AS rechazadas FROM dot_asignaciones_entregas")[0];
            $kpis = ['Pendiente' => (int)$counts['pendientes'], 'Aprobado' => (int)$counts['aprobadas'], 'Rechazado' => (int)$counts['rechazadas']];
            $list = rows($dbmy, "SELECT ae.id, ae.vigencia_id, v.periodo, ae.colaborador_id, ae.estado_dotacion, ae.motivo_rechazo, ae.observaciones, ae.talla_asignada, c.cedula, c.nombre, COALESCE(ad.nombre_centro_costo, ad.centro_costo, 'Sin asignar') AS centro_costo, dd.nombre_elemento, td.nombre_tipo FROM dot_asignaciones_entregas ae JOIN dot_colaboradores c ON c.id=ae.colaborador_id LEFT JOIN dot_vigencias v ON v.id=ae.vigencia_id LEFT JOIN dot_info_laboral il ON il.id=(SELECT MAX(id) FROM dot_info_laboral WHERE colaborador_id=c.id) LEFT JOIN dot_areas_departamentos ad ON ad.id=il.area_id JOIN dot_dotacion dd ON dd.id=ae.dotacion_id JOIN dot_tipo_dotacion td ON td.id=dd.tipo_dotacion_id $wSql ORDER BY CASE ae.estado_dotacion WHEN 'Pendiente' THEN 0 WHEN 'Aprobado' THEN 1 ELSE 2 END, ae.id DESC LIMIT 150", $p);
            $solicitudes = [];
            foreach ($list as $item) {
                $key = $item['colaborador_id'] . '-' . ($item['vigencia_id'] ?? 0);
                if (!isset($solicitudes[$key])) {
                    $solicitudes[$key] = [
                        'ids' => [],
                        'colaborador_id' => $item['colaborador_id'],
                        'nombre' => $item['nombre'],
                        'cedula' => $item['cedula'],
                        'centro_costo' => $item['centro_costo'],
                        'periodo' => $item['periodo'],
                        'estado_dotacion' => $item['estado_dotacion'],
                        'observaciones' => $item['observaciones'],
                        'motivo_rechazo' => $item['motivo_rechazo'],
                        'items' => [],
                    ];
                }
                $solicitudes[$key]['ids'][] = $item['id'];
                $solicitudes[$key]['items'][] = [
                    'id' => $item['id'],
                    'nombre_elemento' => $item['nombre_elemento'],
                    'nombre_tipo' => $item['nombre_tipo'],
                    'estado_dotacion' => $item['estado_dotacion'],
                    'talla_asignada' => $item['talla_asignada'],
                ];
                if ($solicitudes[$key]['estado_dotacion'] !== $item['estado_dotacion']) {
                    $solicitudes[$key]['estado_dotacion'] = 'Mixta';
                }
                if (!$solicitudes[$key]['observaciones'] && $item['observaciones']) {
                    $solicitudes[$key]['observaciones'] = $item['observaciones'];
                }
                if (!$solicitudes[$key]['motivo_rechazo'] && $item['motivo_rechazo']) {
                    $solicitudes[$key]['motivo_rechazo'] = $item['motivo_rechazo'];
                }
            }
            res(200, ['ok' => true, 'kpis' => $kpis, 'solicitudes' => array_values($solicitudes)]);
        }
        if ($act === 'acta') {
            $cid = (int)($_GET['colaborador_id'] ?? 0);
            res(200, ['ok' => true, 'acta' => $cid > 0 ? buildActa($dbmy, $cid) : fail(400, 'Selecciona un colaborador.')]);
        }
        fail(400, 'Acción GET no válida.');
    }

    if ($method !== 'POST') fail(405, 'Método no permitido.');
    if (!hash_equals($_SESSION['colaboradores_dotacion_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) fail(403, 'Sesión expirada.');
    $p = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($p)) fail(400, 'JSON inválido.');
    $act = (string)($p['accion'] ?? '');

    if ($act === 'guardar_personal') {
        $id = (int)($p['id'] ?? 0); $ced = txt($p, 'cedula', 20); $nom = txt($p, 'nombre', 150);
        if (!$ced || !$nom) fail(422, 'Nombre y cédula son obligatorios.');
        $gen = txt($p, 'genero', 20); $nac = fecha($p, 'nacimiento');
        if ($id > 0) {
            if (!q($dbmy, 'SELECT id FROM dot_colaboradores WHERE cedula=? AND id<>?', [$ced, $id])->EOF) fail(422, 'Cédula duplicada.');
            q($dbmy, 'UPDATE dot_colaboradores SET cedula=?, nombre=?, genero=?, nacimiento=? WHERE id=?', [$ced, $nom, $gen, $nac, $id]);
        } else {
            q($dbmy, 'INSERT INTO dot_colaboradores (cedula, nombre, genero, nacimiento) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE nombre=VALUES(nombre), genero=COALESCE(VALUES(genero),genero), nacimiento=COALESCE(VALUES(nacimiento),nacimiento)', [$ced, $nom, $gen, $nac]);
        }
        res(200, ['ok' => true, 'message' => 'Personal guardado correctamente.', 'colaborador' => q($dbmy, 'SELECT id, cedula, nombre, genero, nacimiento FROM dot_colaboradores WHERE cedula=?', [$ced])->fields]);
    }

    if ($act === 'guardar_laboral') {
        $cid = (int)($p['colaborador_id'] ?? 0);
        if ($cid <= 0 || q($dbmy, 'SELECT id FROM dot_colaboradores WHERE id=?', [$cid])->EOF) fail(422, 'Selecciona un colaborador válido.');
        $av = [txt($p, 'gerencia', 100), txt($p, 'proceso', 100), txt($p, 'cargo', 100), txt($p, 'funcion', 500), txt($p, 'centro_costo', 50), txt($p, 'nombre_centro_costo', 150), txt($p, 'tipo_costo', 50)];
        $jefe = !empty($p['jefe_inmediato_id']) && (int)$p['jefe_inmediato_id'] !== $cid ? (int)$p['jefe_inmediato_id'] : null;
        $tipoContrato = txt($p, 'tipo_contrato', 80);
        if ($tipoContrato !== null) {
            $tipoContrato = strtoupper($tipoContrato);
            if (!in_array($tipoContrato, ['TEMPORAL', 'DIRECTO'], true)) fail(422, 'El tipo de contrato debe ser Temporal o Directo.');
        }
        $dbmy->StartTrans();
        $aRs = q($dbmy, "SELECT id FROM dot_areas_departamentos WHERE COALESCE(gerencia,'')=COALESCE(?,'') AND COALESCE(proceso,'')=COALESCE(?,'') AND COALESCE(cargo,'')=COALESCE(?,'') AND COALESCE(funcion,'')=COALESCE(?,'') AND COALESCE(centro_costo,'')=COALESCE(?,'') AND COALESCE(nombre_centro_costo,'')=COALESCE(?,'') AND COALESCE(tipo_costo,'')=COALESCE(?,'') LIMIT 1", $av);
        $areaId = $aRs->EOF ? (q($dbmy, 'INSERT INTO dot_areas_departamentos (gerencia,proceso,cargo,funcion,centro_costo,nombre_centro_costo,tipo_costo) VALUES (?,?,?,?,?,?,?)', $av) ? (int)$dbmy->Insert_ID() : 0) : (int)$aRs->fields['id'];
        $lv = [$areaId, $jefe, txt($p, 'empresa', 100), txt($p, 'agencia', 100), txt($p, 'plataforma', 100), $tipoContrato, txt($p, 'estado', 50) ?? 'ACTIVO', fecha($p, 'ingreso'), txt($p, 'motivo_retiro', 255)];
        $lRs = q($dbmy, 'SELECT id FROM dot_info_laboral WHERE colaborador_id=? ORDER BY id DESC LIMIT 1', [$cid]);
        $lRs->EOF
            ? q($dbmy, 'INSERT INTO dot_info_laboral (colaborador_id,area_id,jefe_inmediato_id,empresa,agencia,plataforma,tipo_contrato,estado,ingreso,motivo_retiro) VALUES (?,?,?,?,?,?,?,?,?,?)', array_merge([$cid], $lv))
            : q($dbmy, 'UPDATE dot_info_laboral SET area_id=?,jefe_inmediato_id=?,empresa=?,agencia=?,plataforma=?,tipo_contrato=?,estado=?,ingreso=?,motivo_retiro=? WHERE id=?', array_merge($lv, [(int)$lRs->fields['id']]));
        if (!$dbmy->CompleteTrans()) fail(500, 'No se pudo guardar la información laboral.');
        res(200, ['ok' => true, 'message' => 'Información laboral guardada.', 'area_id' => $areaId]);
    }

    if ($act === 'guardar_solicitud') {
        $cid = (int)($p['colaborador_id'] ?? 0); $vid = (int)($p['vigencia_id'] ?? 0); $items = $p['items'] ?? [];
        if ($cid <= 0 || $vid <= 0 || !is_array($items) || !$items) fail(422, 'Faltan datos para la solicitud.');
        $obsGral = txt($p, 'observaciones', 1000);
        $dbmy->StartTrans();
        foreach ($items as $it) {
            $did = (int)($it['dotacion_id'] ?? 0);
            $dRs = q($dbmy, 'SELECT td.nombre_tipo FROM dot_dotacion dd JOIN dot_tipo_dotacion td ON td.id=dd.tipo_dotacion_id WHERE dd.id=?', [$did]);
            if ($dRs->EOF) fail(422, 'Elemento inválido.');
            $esEpp = ($dRs->fields['nombre_tipo'] === 'Dotación EPP');
            q($dbmy, 'INSERT INTO dot_asignaciones_entregas (colaborador_id,dotacion_id,vigencia_id,estado_dotacion,estado_dotacion_epp,observaciones,talla_asignada) VALUES (?,?,?,?,?,?,?)', [$cid, $did, $vid, 'Pendiente', $esEpp ? 'Pendiente' : null, trim((string)($it['observaciones'] ?? '')) ?: $obsGral, trim((string)($it['talla_asignada'] ?? '')) ?: null]);
        }
        if (!$dbmy->CompleteTrans()) fail(500, 'Error al registrar solicitud.');
        res(201, ['ok' => true, 'message' => 'Solicitud registrada con ' . count($items) . ' elemento(s).', 'creados' => count($items)]);
    }

    if ($act === 'resolver_aprobacion') {
        $est = txt($p, 'estado_dotacion', 50); $mot = txt($p, 'motivo_rechazo', 255);
        $rawIds = $p['ids'] ?? (isset($p['id']) ? [$p['id']] : []);
        if (!is_array($rawIds) || !$rawIds || count($rawIds) > 150 || !in_array($est, ['Aprobado', 'Rechazado', 'Pendiente'], true)) fail(422, 'Datos inválidos.');
        $ids = [];
        foreach ($rawIds as $rawId) {
            if (!is_scalar($rawId) || (int)$rawId <= 0) fail(422, 'Asignación inválida.');
            $ids[] = (int)$rawId;
        }
        $ids = array_values(array_unique($ids));
        if ($est === 'Rechazado' && $mot === null) fail(422, 'Indica el motivo de rechazo.');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $items = rows($dbmy, "SELECT ae.id, ae.colaborador_id, ae.vigencia_id, td.nombre_tipo FROM dot_asignaciones_entregas ae JOIN dot_dotacion dd ON dd.id=ae.dotacion_id JOIN dot_tipo_dotacion td ON td.id=dd.tipo_dotacion_id WHERE ae.id IN ($placeholders)", $ids);
        if (count($items) !== count($ids)) fail(404, 'Solicitud o asignación no encontrada.');
        foreach ($items as $item) {
            if ($item['colaborador_id'] != $items[0]['colaborador_id'] || $item['vigencia_id'] != $items[0]['vigencia_id']) fail(422, 'Los elementos deben pertenecer a la misma solicitud.');
        }
        $tallas = is_array($p['tallas'] ?? null) ? $p['tallas'] : [];
        $dbmy->StartTrans();
        foreach ($items as $item) {
            $itemId = (int)$item['id'];
            $talla = txt(['talla' => $tallas[(string)$itemId] ?? $p['talla_asignada'] ?? ''], 'talla', 50);
            q($dbmy, 'UPDATE dot_asignaciones_entregas SET estado_dotacion=?, estado_dotacion_epp=?, talla_asignada=?, observaciones=?, motivo_rechazo=? WHERE id=?',
                [$est, ($item['nombre_tipo'] === 'Dotación EPP') ? $est : null, $talla, txt($p, 'observaciones', 1000), $est === 'Aprobado' ? null : $mot, $itemId]);
        }
        if (!$dbmy->CompleteTrans()) fail(500, 'No se pudo resolver la solicitud.');
        res(200, ['ok' => true, 'message' => count($items) > 1
            ? ($est === 'Aprobado' ? 'Solicitud aprobada.' : 'Solicitud rechazada.')
            : ($est === 'Aprobado' ? 'Dotación aprobada.' : 'Dotación rechazada.')]);
    }

    if ($act === 'firmar_acta') {
        $cid = (int)($p['colaborador_id'] ?? 0); $fid = (int)($p['firma_id'] ?? 0);
        if ($cid <= 0 || $fid <= 0 || q($dbmy, 'SELECT id FROM firmas WHERE id=?', [$fid])->EOF) fail(422, 'Colaborador o firma inválida.');
        $aprob = rows($dbmy, "SELECT id, firma FROM dot_asignaciones_entregas WHERE colaborador_id=? AND estado_dotacion='Aprobado'", [$cid]);
        if (!$aprob) fail(422, 'No hay elementos aprobados para este colaborador.');
        $ids = array_column(array_filter($aprob, fn($x) => empty($x['firma'])) ?: $aprob, 'id');
        $cnt = (int)q($dbmy, 'SELECT COUNT(DISTINCT numero_entrega) AS n FROM dot_asignaciones_entregas WHERE colaborador_id=? AND numero_entrega IS NOT NULL', [$cid])->fields['n'];
        $num = 'ENT-' . str_pad((string)($cnt + 1), 4, '0', STR_PAD_LEFT);
        $fecha = (new DateTimeImmutable('now', new DateTimeZone('America/Bogota')))->format('Y-m-d H:i:s');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        q($dbmy, "UPDATE dot_asignaciones_entregas SET firma=?, fecha_firma=?, numero_entrega=COALESCE(numero_entrega,?) WHERE id IN ($ph)", array_merge(["guardar_firma.php?id=$fid", $fecha, $num], $ids));
        res(200, ['ok' => true, 'message' => "Acta firmada ($num).", 'acta' => buildActa($dbmy, $cid)]);
    }

    fail(400, 'Acción no reconocida.');
} catch (Throwable $e) {
    error_log('[dotacion_api] ' . $e->getMessage());
    fail(500, 'Error procesando la solicitud.');
}
