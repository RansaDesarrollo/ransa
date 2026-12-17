<?php

include ("conexion.php");

$clave_actual = isset($_REQUEST['clave_actual']) ? (string) $_REQUEST['clave_actual'] : '';
$clave_nueva = isset($_REQUEST['clave_nueva']) ? (string) $_REQUEST['clave_nueva'] : '';
$id = (int) $_SESSION["id"];

if ($clave_actual === '' || strlen($clave_nueva) < 4 || strlen($clave_nueva) > 72) {
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="La contraseña nueva debe tener entre 4 y 72 bytes."></div>';
	exit;
}

// Verificar contraseña actual
$q = "select * from usuarios where id=$id";
$eq = $dbmy->Execute($q);

if(!$eq || $eq->RecordCount() == 0)
{
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="ERROR: NO SE ENCONTRÓ EL USUARIO, POR FAVOR COMUNIQUE AL ADMINISTRADOR DEL SISTEMA"></div>';
	die();
	exit();
}

$clave_db = $eq->fields['clave'];

if (!password_verify($clave_actual, $clave_db) && !hash_equals((string) $clave_db, $clave_actual))
{
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="La contraseña actual no es correcta." data-ransa-reload="cambio.php" data-ransa-params="{}"></div>';
	die();
	exit();
}

// Actualizar contraseña
$hash = password_hash($clave_nueva, PASSWORD_DEFAULT);
if ($hash === false) {
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="No se pudo proteger la contraseña."></div>';
	exit;
}

$dbmy->beginTrans();
$q = "update usuarios set clave=" . $dbmy->qstr($hash) . " where id=$id";

if(!$eq = $dbmy->Execute($q))
{
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="ERROR AL ACTUALIZAR LA CONTRASEÑA, POR FAVOR COMUNIQUE AL ADMINISTRADOR DEL SISTEMA"></div>';
	$dbmy->RollbackTrans();
	die();
	exit();
}
$dbmy->CommitTrans();

echo '<div data-ransa-server-response data-ransa-type="success" data-ransa-message="Contraseña actualizada exitosamente." data-ransa-reload="cambio.php" data-ransa-params="{}"></div>';
?>
