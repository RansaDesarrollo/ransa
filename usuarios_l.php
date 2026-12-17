<?php
include ("conexion.php");

function userError($message)
{
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '"></div>';
	exit;
}

$administrador = ransaIsAdministrator($dbmy, $_SESSION['id']);
if ($administrador !== true) {
	userError($administrador === null
		? 'No se pudo verificar el rol Administrador.'
		: 'Solo un usuario con el rol Administrador puede crear usuarios.');
}
if (empty($_SESSION['csrf_usuario']) || !isset($_REQUEST['csrf_token']) ||
	!hash_equals($_SESSION['csrf_usuario'], (string) $_REQUEST['csrf_token'])) {
	userError('La sesión del formulario venció. Vuelva a abrir el formulario.');
}

$usuario = isset($_REQUEST['usuario']) ? trim($_REQUEST['usuario']) : '';
$nombre = isset($_REQUEST['nombre']) ? trim($_REQUEST['nombre']) : '';
$clave = isset($_REQUEST['clave']) ? (string) $_REQUEST['clave'] : '';
$tipo = isset($_REQUEST['tipo_identificacion']) ? trim($_REQUEST['tipo_identificacion']) : '';
$nit = isset($_REQUEST['nit']) ? trim($_REQUEST['nit']) : '';
$email = isset($_REQUEST['email']) ? trim($_REQUEST['email']) : '';
$rol_raw = isset($_REQUEST['rol']) ? trim($_REQUEST['rol']) : '';
$rol = $rol_raw === '' ? 0 : filter_var($rol_raw, FILTER_VALIDATE_INT);

if (!$usuario || strlen($usuario) > 200 || !$nombre || strlen($nombre) > 200 ||
	!$tipo || strlen($tipo) > 500 || !$nit || strlen($nit) > 500 ||
	strlen($clave) < 4 || strlen($clave) > 72 ||
	($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 500)) ||
	$rol === false || $rol < 0) {
	userError('Revise los campos requeridos y sus longitudes.');
}

$existing = $dbmy->Execute("select id from usuarios where usuario=" . $dbmy->qstr($usuario) . " limit 1");
if (!$existing) userError('No se pudo validar el nombre de usuario.');
if ($existing->RecordCount() > 0) userError('Ese nombre de usuario ya existe.');
if ($rol > 0) {
	$role = $dbmy->Execute("select id from rol where id=$rol");
	if (!$role) userError('No se pudo validar el rol seleccionado.');
	if ($role->RecordCount() <= 0) userError('El rol seleccionado no existe.');
}

$hash = password_hash($clave, PASSWORD_DEFAULT);
if ($hash === false) userError('No se pudo proteger la contraseña.');

$dbmy->beginTrans();
$q = "insert into usuarios
	(usuario,nombre,clave,estado,tipo_identificacion,nit,ccn,fecha_nacimiento,dir_residencia,tel_residencia,celular,email,fecha_expedicion,cliente,asesor,asesor_telefono,asesor_correo)
	values (" . implode(',', array(
	$dbmy->qstr($usuario), $dbmy->qstr($nombre), $dbmy->qstr($hash), '1',
	$dbmy->qstr($tipo), $dbmy->qstr($nit), $dbmy->qstr(''), $dbmy->qstr(''),
	$dbmy->qstr(''), $dbmy->qstr(''), $dbmy->qstr(''), $dbmy->qstr($email),
	$dbmy->qstr(''), '0', $dbmy->qstr(''), $dbmy->qstr(''), $dbmy->qstr('')
)) . ")";

if (!$dbmy->Execute($q)) {
	$dbmy->RollbackTrans();
	userError('No se pudo crear el usuario.');
}
$id_usuario = (int) $dbmy->Insert_ID();
if ($id_usuario <= 0 || ($rol > 0 && !$dbmy->Execute("insert into rol_usuarios(cod_rol,cod_usuario) values($rol,$id_usuario)"))) {
	$dbmy->RollbackTrans();
	userError('No se pudo guardar el usuario con su rol inicial.');
}
$dbmy->CommitTrans();
unset($_SESSION['csrf_usuario']);

echo '<div data-ransa-server-response data-ransa-type="success" data-ransa-message="Usuario creado correctamente" data-ransa-reload="apli_roles.php" data-ransa-params="' .
	htmlspecialchars(json_encode(array('rol' => $id_usuario)), ENT_QUOTES, 'UTF-8') . '"></div>';
?>
