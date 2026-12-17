<?php
session_start();

error_reporting(E_ALL);

include ("conexion_sin.php");

$us = isset($_REQUEST['us']) ? trim($_REQUEST['us']) : '';
$pa = isset($_REQUEST['pa']) ? trim($_REQUEST['pa']) : '';

$q = "select * from usuarios where usuario=" . $dbmy->qstr($us);
$eq = $dbmy->Execute($q);

$clave_db = $eq && $eq->RecordCount() > 0 ? (string) $eq->fields['clave'] : '';
$clave_valida = $clave_db !== '' && (password_verify($pa, $clave_db) || hash_equals($clave_db, $pa));

if ($clave_valida)
{
	$codigo = $eq->fields['id'];
	$nombre = $eq->fields['nombre'];
	$nit = $eq->fields['nit'];
	$email = $eq->fields['email'];
	
	$_SESSION["id"] = $codigo;
	$_SESSION["nombre"] = $nombre;
	$_SESSION["nit"] = $nit;
	$_SESSION["email"] = $email;
	
	$_SESSION["autentificado"] = "SI";
	$_SESSION["ultimoAcceso"] = date("Y-n-j H:i:s");

	if (!password_verify($pa, $clave_db)) {
		$hash = password_hash($pa, PASSWORD_DEFAULT);
		if ($hash !== false && !$dbmy->Execute("update usuarios set clave=" . $dbmy->qstr($hash) . " where id=" . (int) $codigo)) {
			error_log('No se pudo actualizar el hash de contraseña del usuario ' . (int) $codigo);
		}
	}
	
	header('Location: contexto.php');
	exit;
}
else
{
	header('Location: login.html?status=error');
	exit;
}
?>