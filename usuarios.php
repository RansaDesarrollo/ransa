<?php
include ("conexion.php");

$administrador = ransaIsAdministrator($dbmy, $_SESSION['id']);
if ($administrador !== true) {
	$message = $administrador === null
		? 'No se pudo verificar el rol Administrador.'
		: 'Solo un usuario con el rol Administrador puede crear usuarios.';
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '"></div>';
	exit;
}

if (empty($_SESSION['csrf_usuario'])) $_SESSION['csrf_usuario'] = bin2hex(random_bytes(32));
$roles = $dbmy->Execute("select id, nombre from rol order by nombre");
if (!$roles) {
	echo '<div data-ransa-server-response data-ransa-type="error" data-ransa-message="No se pudieron cargar los roles."></div>';
	exit;
}
?>
<section class="m-card" aria-labelledby="create-user-title">
	<header class="m-card__header">
		<h2 class="m-card__title" id="create-user-title">Crear usuario</h2>
		<p class="m-card__subtitle">Registre los datos básicos y asigne un rol si corresponde.</p>
	</header>
	<form id="user-create-form" class="ransa-association-form" onsubmit="return false;">
		<input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_usuario'], ENT_QUOTES, 'UTF-8'); ?>">
		<div class="row g-3">
			<div class="col-md-6">
				<label class="form-label" for="nombre">Nombre completo</label>
				<input class="form-control" id="nombre" maxlength="200" required>
			</div>
			<div class="col-md-6">
				<label class="form-label" for="usuario">Usuario de acceso</label>
				<input class="form-control" id="usuario" maxlength="200" autocomplete="username" required>
			</div>
			<div class="col-md-6">
				<label class="form-label" for="tipo_identificacion">Tipo de identificación</label>
				<input class="form-control" id="tipo_identificacion" maxlength="500" required>
			</div>
			<div class="col-md-6">
				<label class="form-label" for="nit">Número de identificación</label>
				<input class="form-control" id="nit" maxlength="500" required>
			</div>
			<div class="col-md-6">
				<label class="form-label" for="email">Correo electrónico</label>
				<input class="form-control" type="email" id="email" maxlength="500">
			</div>
			<div class="col-md-6">
				<label class="form-label" for="clave">Contraseña inicial</label>
				<input class="form-control" type="password" id="clave" minlength="4" maxlength="72" autocomplete="new-password" required>
			</div>
			<div class="col-md-6">
				<label class="form-label" for="rol">Rol inicial</label>
				<select class="form-control" id="rol">
					<option value="0">Sin rol</option>
					<?php for ($i = 0, $count = $roles->RecordCount(); $i < $count; $i++): ?>
					<option value="<?php echo (int) $roles->fields['id']; ?>"><?php echo htmlspecialchars($roles->fields['nombre'], ENT_QUOTES, 'UTF-8'); ?></option>
					<?php $roles->MoveNext(); endfor; ?>
				</select>
			</div>
		</div>
		<div class="mt-4 d-flex gap-2">
			<button type="button" class="btn btn-primary" onclick="crearUsuario();">Crear usuario</button>
			<a href="#" class="btn btn-outline-secondary" data-app-url="apli_roles.php">Cancelar</a>
		</div>
	</form>
</section>
