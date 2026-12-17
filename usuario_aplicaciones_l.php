<?php
include ("conexion.php");

$administrador = ransaIsAdministrator($dbmy, $_SESSION['id']);
if ($administrador !== true) {
	$message = $administrador === null
		? 'No se pudo verificar el rol Administrador.'
		: 'Solo un usuario con el rol Administrador puede cambiar aplicaciones por usuario.';
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '"></div>';
	exit;
}
if (empty($_SESSION['csrf_aplicaciones']) || !isset($_REQUEST['csrf_token']) ||
	!hash_equals($_SESSION['csrf_aplicaciones'], (string) $_REQUEST['csrf_token'])) {
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="La sesión del formulario venció. Vuelva a consultar el usuario."></div>';
	exit;
}

$op = isset($_REQUEST['op']) ? strtoupper(trim($_REQUEST['op'])) : '';
$user = isset($_REQUEST['cod_usuario']) ? (int) $_REQUEST['cod_usuario'] : 0;
$app = isset($_REQUEST['cod_aplicacion']) ? (int) $_REQUEST['cod_aplicacion'] : 0;
$allowed = isset($_REQUEST['permitido']) ? (string) $_REQUEST['permitido'] : '';
if (!in_array($op, array('S', 'D'), true) || $user <= 0 || $app <= 0 ||
	($op === 'S' && !in_array($allowed, array('0', '1'), true))) {
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="Los datos del permiso individual no son válidos."></div>';
	exit;
}

$dbmy->beginTrans();
$query = $op === 'S'
	? "insert into usuario_aplicaciones(cod_usuario,cod_aplicacion,permitido) values($user,$app,$allowed) on duplicate key update permitido=values(permitido)"
	: "delete from usuario_aplicaciones where cod_usuario=$user and cod_aplicacion=$app";
if (!$dbmy->Execute($query)) {
	$dbmy->RollbackTrans();
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="No se pudo actualizar el permiso de aplicación."></div>';
	exit;
}
$dbmy->CommitTrans();

$refresh = (int) $_SESSION['id'] === $user ? ' data-ransa-refresh-sidebar="true"' : '';
echo '<div data-ransa-server-response data-ransa-type="success" data-ransa-message="Aplicaciones del usuario actualizadas" data-ransa-reload="apli_roles.php" data-ransa-params="' .
	htmlspecialchars(json_encode(array('rol' => $user)), ENT_QUOTES, 'UTF-8') . '"' . $refresh . '></div>';
?>
