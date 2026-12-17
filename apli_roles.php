<?php
include ("conexion.php");

$cod_usu = isset($_REQUEST['rol']) ? (int) $_REQUEST['rol'] : 0;
$id_usuario_sesion = isset($_SESSION['id']) ? (int) $_SESSION['id'] : 0;
$es_administrador = ransaIsAdministrator($dbmy, $id_usuario_sesion);
if ($es_administrador === true && empty($_SESSION['csrf_aplicaciones'])) $_SESSION['csrf_aplicaciones'] = bin2hex(random_bytes(32));

?>

<form name="form" id="form" class="ransa-association-form" data-ransa-association="user-role" action="" method="post" onsubmit="return false;">
<input type="hidden" name="op" id="op">
<?php if ($es_administrador === true): ?><input type="hidden" id="csrf_aplicaciones" value="<?php echo htmlspecialchars($_SESSION['csrf_aplicaciones'], ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?>
<section class="ransa-association" aria-labelledby="ransa-association-title">
<header class="ransa-association__header">
	<h2 class="ransa-association__title" id="ransa-association-title">Asociación de usuarios a roles</h2>
	<?php if ($es_administrador === true): ?>
	<a href="#" class="btn btn-primary" data-app-url="usuarios.php">Crear usuario</a>
	<?php endif; ?>
</header>

<div class="ransa-association__filters tw-grid tw-grid-cols-1 tw-gap-4">
	<div class="ransa-association__field">
		<label for="rol"><?php echo htmlentities('Seleccione el usuario');?></label>
		<select name="rol" id="rol" required class="form-control">
		<option value="">-Seleccione-</option>
	<?php
	$query="select * from usuarios where estado=1 order by nombre";
	$equery=$dbmy->Execute($query);
	$fquery=$equery->RecordCount();
	for ($i=0;$i<$fquery;$i++){
	
		$codigo=$equery->fields['id'];
		$nombre=$equery->fields['nombre'];
		$datos=$nombre;
	
		if($cod_usu==$codigo)
		{
			echo "
			<option value='$codigo' selected>".utf8_encode($datos)."</option>
			";
		}
		else
		{
			echo "
			<option value='$codigo'>".utf8_encode($datos)."</option>
			";
		}
		
		
		$equery->MoveNext();
	}
	?>
	</select>
	</div>
	<button type="submit" name="bt1" id="bt1" value="Consultar" title="Consultar roles del usuario" onclick="consultar();" class="btn btn-primary color_botton1">
		<i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Consultar
	</button>
</div>


<?php
if ($cod_usu > 0)
{
?>
	<div class="ransa-association__search">
		<label class="visually-hidden" for="myInput">Buscar rol</label>
		<input type="search" id="myInput" onkeyup="myFunction()" placeholder="Buscar rol…" class="form-control">
	</div>

	<div class="table-responsive ransa-table-scroll">
	<table id="myTable" class="table table-hover align-middle mb-0">
		<thead>
			<tr>
				<th scope="col">#</th>
				<th scope="col">Nombre del rol</th>
				<th scope="col">Asignado</th>
			</tr>
		</thead>
		<tbody>

	<?php

	$q1="select id,nombre from rol order by nombre ";
	$eq1=$dbmy->Execute($q1);
	$fq1=$eq1->RecordCount();
	$j = 0;

	for ($i=0;$i<$fq1;$i++){
		
		$j=$i+1;	
		$codigo_b=$eq1->fields['id'];
		$nombre_b=$eq1->fields['nombre'];
		
		$q="select * from rol_usuarios  where cod_rol=$codigo_b and cod_usuario=$cod_usu";
		$eq=$dbmy->Execute($q);
		$fq=$eq->RecordCount();
	?>
	<tr class="active">
		<td ><?php  echo $j;?></td>
		<td  ><?php echo $nombre_b;?></td>
		<?php
		if($fq==0)
		{
		?>
			<td >
			<input type='checkbox' name='ck<?php echo $j;?>' id='ck<?php echo $j;?>' value='<?php echo $codigo_b;?>' onclick="actualizar('ck<?php echo $j;?>',<?php echo $cod_usu;?>,<?php echo $codigo_b;?>);">
			</td>
		<?php
		}
		else
		{
		?>
			<td >
			<input type='checkbox' name='ck<?php echo $j;?>' id='ck<?php echo $j;?>' value='<?php echo $codigo_b;?>' onclick="actualizar('ck<?php echo $j;?>',<?php echo $cod_usu;?>,<?php echo $codigo_b;?>);" checked>
			</td>
		<?php
		}
		?>	
	</tr>
	
	<?php	
		$eq1->MoveNext();
	}	
	?>
		</tbody>
		<tfoot>
			<tr>
				<td colspan="3" class="text-end"><?php echo $j.' Registros existentes'?></td>
			</tr>
		</tfoot>
	</table>
	</div>

	<?php if ($es_administrador === true): ?>
	<section class="ransa-association mt-4" aria-labelledby="ransa-user-apps-title">
		<header class="ransa-association__header">
			<h2 class="ransa-association__title" id="ransa-user-apps-title">Aplicaciones efectivas del usuario</h2>
			<p class="text-muted mb-0">Los permisos del rol se heredan; las excepciones solo afectan a este usuario.</p>
		</header>
		<div class="table-responsive ransa-table-scroll">
		<table class="table table-hover align-middle mb-0">
			<thead><tr><th>#</th><th>Aplicación</th><th>Origen</th><th>Acceso</th><th></th></tr></thead>
			<tbody>
	<?php
		$q_apps = "select a.id, a.nombre,
			exists (select 1 from rol_usuarios ru inner join rol_aplicaciones ra on ra.cod_rol=ru.cod_rol where ru.cod_usuario=$cod_usu and ra.cod_aplicacion=a.id) as heredada,
			(select ua.permitido from usuario_aplicaciones ua where ua.cod_usuario=$cod_usu and ua.cod_aplicacion=a.id limit 1) as permiso_personal
			from aplicaciones a order by a.nombre";
		$apps = $dbmy->Execute($q_apps);
		$app_index = 0;
		if (!$apps) {
			echo '<tr><td colspan="5" class="text-danger">No se pudieron cargar las aplicaciones.</td></tr>';
		} else {
			for ($i = 0, $count = $apps->RecordCount(); $i < $count; $i++, $apps->MoveNext()) {
				$app_index++;
				$app_id = (int) $apps->fields['id'];
				$app_name = htmlspecialchars($apps->fields['nombre'], ENT_QUOTES, 'UTF-8');
				$inherited = (int) $apps->fields['heredada'] === 1;
				$override = $apps->fields['permiso_personal'];
				$allowed = $override === null ? $inherited : (int) $override === 1;
				$source = $override === null ? ($inherited ? 'Heredada' : 'Sin permiso') : ($allowed ? 'Excepción: permitido' : 'Excepción: bloqueado');
	?>
				<tr>
					<td><?php echo $app_index; ?></td><td><?php echo $app_name; ?></td><td><?php echo $source; ?></td>
					<td><input type="checkbox" id="user-app-<?php echo $app_id; ?>" aria-label="Permitir <?php echo $app_name; ?>"
						onclick="actualizarAplicacionUsuario('user-app-<?php echo $app_id; ?>', <?php echo $cod_usu; ?>, <?php echo $app_id; ?>, <?php echo $inherited ? 1 : 0; ?>);" <?php echo $allowed ? 'checked' : ''; ?>></td>
					<td><?php if ($override !== null): ?><button type="button" class="btn btn-sm btn-outline-secondary" onclick="restablecerAplicacionUsuario(<?php echo $cod_usu; ?>, <?php echo $app_id; ?>);">Heredar del rol</button><?php endif; ?></td>
				</tr>
	<?php
			}
		}
	?>
			</tbody>
			<tfoot><tr><td colspan="5" class="text-end"><?php echo $app_index; ?> aplicaciones</td></tr></tfoot>
		</table>
		</div>
	</section>
	<?php endif; ?>
<?php
}
?>	
	
</section>
</form>


