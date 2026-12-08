<?php
/**
 * Vista: Alumnos y Matrículas — Academia LMS
 * Gestión de alumnos inscritos, barra de progreso %, aprobación de órdenes offline,
 * matrícula individual/masiva, importación CSV y reseteo de progreso.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Aura_Academy_Roles' ) && ! Aura_Academy_Roles::can_manage_students() && ! Aura_Academy_Roles::can_view() ) {
	wp_die( esc_html__( 'No tienes permisos para gestionar alumnos y matrículas.', 'aura-suite' ) );
}

$can_manage    = current_user_can( 'aura_academy_manage_students' ) || current_user_can( 'manage_options' );
$dashboard_url = admin_url( 'admin.php?page=aura-academy' );

$header_actions = array();
if ( $can_manage ) {
	$header_actions[] = array(
		'label' => __( 'Matricular Alumno(s)', 'aura-suite' ),
		'url'   => '#',
		'icon'  => 'dashicons-plus-alt2',
		'class' => 'btn btn-indigo btn-shimmer btn-lift',
		'attr'  => 'id="aura-aca-btn-new-enroll"',
	);
	$header_actions[] = array(
		'label' => __( 'Importar CSV', 'aura-suite' ),
		'url'   => '#',
		'icon'  => 'dashicons-upload',
		'class' => 'btn btn-emerald btn-lift',
		'attr'  => 'id="aura-aca-btn-csv-enroll"',
	);
}
$header_actions[] = array(
	'label' => __( 'Dashboard', 'aura-suite' ),
	'url'   => $dashboard_url,
	'icon'  => 'dashicons-dashboard',
	'class' => 'btn btn-glass btn-lift',
);
?>
<div class="aura-app-wrapper aura-academy-enrollments-page">
<div class="wrap aura-app-context aura-academy-enrollments" id="aura-aca-enrollments-page">

	<?php
	if ( class_exists( 'Aura_UI' ) ) {
		Aura_UI::render_page_header(
			array(
				'title'    => __( 'Alumnos y Matrículas', 'aura-suite' ),
				'subtitle' => __( 'Administra inscripciones activas, progreso de aprendizaje, matrículas masivas CSV, reseteo de avance y aprobación de órdenes offline.', 'aura-suite' ),
				'icon'     => 'dashicons-groups',
				'variant'  => 'glass',
				'badges'   => array(
					array(
						'label'   => __( 'Control Académico', 'aura-suite' ),
						'variant' => 'emerald',
						'tooltip' => __( 'Sincronización automática con Finanzas AURA al aprobar órdenes offline.', 'aura-suite' ),
					),
				),
				'actions'  => $header_actions,
			)
		);
	}
	?>

	<!-- Pestañas principales: Matrículas vs Órdenes Offline -->
	<div class="aura-glass-card aura-aca-tab-bar" role="tablist">
		<button type="button" class="aura-aca-tab-btn is-active" data-enroll-tab="enrollments" role="tab" aria-selected="true">
			<span class="dashicons dashicons-welcome-learn-more"></span>
			<span><?php esc_html_e( 'Alumnos Inscritos', 'aura-suite' ); ?></span>
		</button>
		<button type="button" class="aura-aca-tab-btn" data-enroll-tab="orders" role="tab" aria-selected="false">
			<span class="dashicons dashicons-money-alt"></span>
			<span><?php esc_html_e( 'Órdenes Offline / Pagos', 'aura-suite' ); ?></span>
			<span id="aca-pending-orders-badge" class="badge badge-amber" style="display:none;">0</span>
		</button>
	</div>

	<!-- PANEL 1: Matrículas -->
	<div id="aca-panel-enrollments">
		<div class="aura-glass-card aura-filters-card aura-aca-filters-bar">
			<div class="aura-aca-filters-grid">
				<div class="input-group">
					<span class="input-group-text">🔍</span>
					<input type="search" id="aca-enroll-search" class="form-control" placeholder="<?php esc_attr_e( 'Nombre, correo o usuario…', 'aura-suite' ); ?>">
				</div>
				<div class="input-group">
					<span class="input-group-text">📚</span>
					<select id="aca-enroll-filter-course" class="form-select">
						<option value="0"><?php esc_html_e( 'Todos los cursos', 'aura-suite' ); ?></option>
					</select>
				</div>
				<div class="input-group">
					<span class="input-group-text">🚦</span>
					<select id="aca-enroll-filter-status" class="form-select">
						<option value=""><?php esc_html_e( 'Todos los estados', 'aura-suite' ); ?></option>
						<option value="active"><?php esc_html_e( 'Activa', 'aura-suite' ); ?></option>
						<option value="completed"><?php esc_html_e( 'Completada', 'aura-suite' ); ?></option>
						<option value="pending"><?php esc_html_e( 'Pendiente', 'aura-suite' ); ?></option>
						<option value="expired"><?php esc_html_e( 'Expirada', 'aura-suite' ); ?></option>
						<option value="cancelled"><?php esc_html_e( 'Cancelada', 'aura-suite' ); ?></option>
					</select>
				</div>
			</div>
			<div class="aura-aca-filters-actions">
				<button type="button" id="aca-enroll-filter-apply" class="btn btn-primary btn-shimmer">
					<span class="dashicons dashicons-search"></span>
					<span><?php esc_html_e( 'Filtrar', 'aura-suite' ); ?></span>
				</button>
				<button type="button" id="aca-enroll-filter-clear" class="btn btn-secondary">
					<span><?php esc_html_e( 'Limpiar', 'aura-suite' ); ?></span>
				</button>
			</div>
		</div>

		<div class="aura-glass-card aura-aca-table-card">
			<div class="aura-dt-wrapper">
				<table id="aura-aca-enrollments-table" class="aura-table aura-aca-table table-row-hover-lift widefat display responsive nowrap" style="width:100%;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Alumno', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Curso', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Origen', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Progreso', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Estado', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Matriculado', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Acciones', 'aura-suite' ); ?></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
			</div>
		</div>
	</div>

	<!-- PANEL 2: Órdenes Offline -->
	<div id="aca-panel-orders" style="display:none;">
		<div class="aura-glass-card aura-filters-card aura-aca-filters-bar">
			<div class="aura-aca-filters-grid">
				<div class="input-group">
					<span class="input-group-text">🚦</span>
					<select id="aca-orders-filter-status" class="form-select">
						<option value=""><?php esc_html_e( 'Todos los estados', 'aura-suite' ); ?></option>
						<option value="pending" selected><?php esc_html_e( 'Pendientes de aprobación', 'aura-suite' ); ?></option>
						<option value="paid"><?php esc_html_e( 'Pagadas', 'aura-suite' ); ?></option>
						<option value="cancelled"><?php esc_html_e( 'Canceladas', 'aura-suite' ); ?></option>
						<option value="refunded"><?php esc_html_e( 'Reembolsadas', 'aura-suite' ); ?></option>
					</select>
				</div>
			</div>
			<div class="aura-aca-filters-actions">
				<button type="button" id="aca-orders-filter-apply" class="btn btn-primary btn-shimmer">
					<span class="dashicons dashicons-search"></span>
					<span><?php esc_html_e( 'Actualizar Órdenes', 'aura-suite' ); ?></span>
				</button>
			</div>
		</div>

		<div class="aura-glass-card aura-aca-table-card">
			<div class="aura-dt-wrapper">
				<table id="aura-aca-orders-table" class="aura-table aura-aca-table table-row-hover-lift widefat display responsive nowrap" style="width:100%;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Orden #', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Alumno', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Curso', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Monto', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Método / Ref.', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Estado', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Fecha', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Acciones', 'aura-suite' ); ?></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
			</div>
		</div>
	</div>

</div>
</div>

<!-- ══ Modal: Matrícula Individual / Masiva ════════════════════════════════ -->
<div id="aura-aca-enroll-modal" class="aura-aca-modal" style="display:none;" aria-hidden="true">
	<div class="aura-aca-modal-overlay" data-close-modal="aura-aca-enroll-modal"></div>
	<div class="aura-aca-modal-content" role="dialog" aria-modal="true" aria-labelledby="aura-aca-enroll-modal-title">
		<div class="aura-aca-modal-header">
			<h2 id="aura-aca-enroll-modal-title">
				<span class="dashicons dashicons-admin-users"></span>
				<span><?php esc_html_e( 'Matricular Alumno(s)', 'aura-suite' ); ?></span>
			</h2>
			<button type="button" class="aura-aca-modal-close" data-close-modal="aura-aca-enroll-modal" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>
		<form id="aura-aca-enroll-form" autocomplete="off">
			<div class="aura-aca-modal-body">
				<div class="aura-aca-form-field">
					<label for="aca-enroll-course-id"><?php esc_html_e( 'Curso destino', 'aura-suite' ); ?> <span class="aura-aca-required">*</span></label>
					<select id="aca-enroll-course-id" class="form-select" required></select>
				</div>

				<div class="aura-aca-form-field">
					<label for="aca-enroll-user-search"><?php esc_html_e( 'Buscar usuarios WP / Alumnos', 'aura-suite' ); ?></label>
					<input type="search" id="aca-enroll-user-search" class="form-control" placeholder="<?php esc_attr_e( 'Escribe nombre o correo para filtrar…', 'aura-suite' ); ?>">
				</div>

				<div class="aura-aca-form-field">
					<label><?php esc_html_e( 'Seleccionar uno o varios alumnos', 'aura-suite' ); ?> <span class="aura-aca-required">*</span></label>
					<div id="aca-enroll-users-checklist" class="aura-aca-checklist">
						<span class="aura-aca-field-hint"><?php esc_html_e( 'Cargando usuarios…', 'aura-suite' ); ?></span>
					</div>
				</div>

				<div class="aura-aca-form-grid">
					<div class="aura-aca-form-field">
						<label for="aca-enroll-status"><?php esc_html_e( 'Estado inicial', 'aura-suite' ); ?></label>
						<select id="aca-enroll-status" class="form-select">
							<option value="active"><?php esc_html_e( 'Activa', 'aura-suite' ); ?></option>
							<option value="pending"><?php esc_html_e( 'Pendiente', 'aura-suite' ); ?></option>
						</select>
					</div>
					<div class="aura-aca-form-field">
						<label for="aca-enroll-expires-at"><?php esc_html_e( 'Fecha de expiración (opcional)', 'aura-suite' ); ?></label>
						<input type="date" id="aca-enroll-expires-at" class="form-control">
					</div>
				</div>
			</div>
			<div class="aura-aca-modal-footer">
				<button type="button" class="btn btn-secondary" data-close-modal="aura-aca-enroll-modal"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
				<button type="submit" class="btn btn-indigo btn-shimmer">
					<span class="dashicons dashicons-yes-alt"></span>
					<span><?php esc_html_e( 'Confirmar Matrícula', 'aura-suite' ); ?></span>
				</button>
			</div>
		</form>
	</div>
</div>

<!-- ══ Modal: Importación Masiva CSV ══════════════════════════════════════ -->
<div id="aura-aca-csv-modal" class="aura-aca-modal" style="display:none;" aria-hidden="true">
	<div class="aura-aca-modal-overlay" data-close-modal="aura-aca-csv-modal"></div>
	<div class="aura-aca-modal-content" role="dialog" aria-modal="true" aria-labelledby="aura-aca-csv-modal-title">
		<div class="aura-aca-modal-header">
			<h2 id="aura-aca-csv-modal-title">
				<span class="dashicons dashicons-upload"></span>
				<span><?php esc_html_e( 'Importación Masiva por CSV', 'aura-suite' ); ?></span>
			</h2>
			<button type="button" class="aura-aca-modal-close" data-close-modal="aura-aca-csv-modal" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>
		<form id="aura-aca-csv-form" autocomplete="off">
			<div class="aura-aca-modal-body">
				<div class="aura-aca-form-field">
					<label for="aca-csv-course-id"><?php esc_html_e( 'Curso destino', 'aura-suite' ); ?> <span class="aura-aca-required">*</span></label>
					<select id="aca-csv-course-id" class="form-select" required></select>
				</div>

				<div class="aura-aca-form-field">
					<label><?php esc_html_e( 'Archivo CSV (columnas: email, first_name, last_name)', 'aura-suite' ); ?></label>
					<label class="aura-aca-dropzone" for="aca-csv-file">
						<span class="dashicons dashicons-media-spreadsheet" style="font-size:30px;width:30px;height:30px;"></span>
						<div style="margin-top:6px;font-weight:700;" id="aca-csv-file-label"><?php esc_html_e( 'Haz clic para seleccionar archivo .csv', 'aura-suite' ); ?></div>
						<small><?php esc_html_e( 'Si el correo no existe en WordPress, se creará automáticamente con rol academic_student.', 'aura-suite' ); ?></small>
						<input type="file" id="aca-csv-file" accept=".csv,text/csv" style="display:none;">
					</label>
				</div>

				<div class="aura-aca-form-field">
					<label for="aca-csv-paste"><?php esc_html_e( 'O pega las líneas CSV directamente:', 'aura-suite' ); ?></label>
					<textarea id="aca-csv-paste" class="form-control" rows="5" placeholder="email,first_name,last_name&#10;ana@ejemplo.com,Ana,Pérez&#10;luis@ejemplo.com,Luis,Gómez"></textarea>
				</div>

				<div id="aca-csv-result" class="alert-card alert-info" style="display:none;"></div>
			</div>
			<div class="aura-aca-modal-footer">
				<button type="button" id="aca-csv-download-sample" class="btn btn-glass btn-sm" style="margin-right:auto;">
					<span class="dashicons dashicons-download"></span>
					<span><?php esc_html_e( 'Plantilla CSV', 'aura-suite' ); ?></span>
				</button>
				<button type="button" class="btn btn-secondary" data-close-modal="aura-aca-csv-modal"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
				<button type="submit" class="btn btn-emerald btn-shimmer">
					<span class="dashicons dashicons-upload"></span>
					<span><?php esc_html_e( 'Procesar CSV', 'aura-suite' ); ?></span>
				</button>
			</div>
		</form>
	</div>
</div>
