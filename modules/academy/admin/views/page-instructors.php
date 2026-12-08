<?php
/**
 * Vista: Instructores — Academia LMS
 * Directorio unificado de docentes, estado/aprobación y porcentajes de comisión.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Aura_Academy_Roles' ) && ! Aura_Academy_Roles::can_manage_instructors() && ! Aura_Academy_Roles::can_view() ) {
	wp_die( esc_html__( 'No tienes permisos para gestionar instructores.', 'aura-suite' ) );
}

$can_manage    = current_user_can( 'aura_academy_manage_instructors' ) || current_user_can( 'manage_options' );
$dashboard_url = admin_url( 'admin.php?page=aura-academy' );

$header_actions = array();
if ( $can_manage ) {
	$header_actions[] = array(
		'label' => __( 'Promover / Configurar Instructor', 'aura-suite' ),
		'url'   => '#',
		'icon'  => 'dashicons-plus-alt2',
		'class' => 'btn btn-indigo btn-shimmer btn-lift',
		'attr'  => 'id="aura-aca-btn-new-instructor"',
	);
}
$header_actions[] = array(
	'label' => __( 'Dashboard', 'aura-suite' ),
	'url'   => $dashboard_url,
	'icon'  => 'dashicons-dashboard',
	'class' => 'btn btn-glass btn-lift',
);
?>
<div class="aura-app-wrapper aura-academy-instructors-page">
<div class="wrap aura-app-context aura-academy-instructors" id="aura-aca-instructors-page">

	<?php
	if ( class_exists( 'Aura_UI' ) ) {
		Aura_UI::render_page_header(
			array(
				'title'    => __( 'Instructores y Docentes', 'aura-suite' ),
				'subtitle' => __( 'Directorio unificado de docentes (roles académicos, capacidades LMS/Calendario y ficha Estudiantes), aprobación y comisiones.', 'aura-suite' ),
				'icon'     => 'dashicons-businessperson',
				'variant'  => 'glass',
				'badges'   => array(
					array(
						'label'   => __( 'Directorio Unificado', 'aura-suite' ),
						'variant' => 'indigo',
						'tooltip' => __( 'Centraliza instructores de WordPress, Calendario y Estudiantes sin duplicar registros.', 'aura-suite' ),
					),
				),
				'actions'  => $header_actions,
			)
		);
	}
	?>

	<div class="aura-glass-card aura-filters-card aura-aca-filters-bar">
		<div class="aura-aca-filters-grid">
			<div class="input-group">
				<span class="input-group-text">🔍</span>
				<input type="search" id="aca-inst-search" class="form-control" placeholder="<?php esc_attr_e( 'Buscar docente por nombre o correo…', 'aura-suite' ); ?>">
			</div>
			<div class="input-group">
				<span class="input-group-text">🚦</span>
				<select id="aca-inst-filter-status" class="form-select">
					<option value=""><?php esc_html_e( 'Todos los estados', 'aura-suite' ); ?></option>
					<option value="approved"><?php esc_html_e( 'Aprobado', 'aura-suite' ); ?></option>
					<option value="pending"><?php esc_html_e( 'Pendiente', 'aura-suite' ); ?></option>
					<option value="suspended"><?php esc_html_e( 'Suspendido', 'aura-suite' ); ?></option>
				</select>
			</div>
		</div>
		<div class="aura-aca-filters-actions">
			<button type="button" id="aca-inst-filter-apply" class="btn btn-primary btn-shimmer">
				<span class="dashicons dashicons-search"></span>
				<span><?php esc_html_e( 'Filtrar', 'aura-suite' ); ?></span>
			</button>
			<button type="button" id="aca-inst-filter-clear" class="btn btn-secondary">
				<span><?php esc_html_e( 'Limpiar', 'aura-suite' ); ?></span>
			</button>
		</div>
	</div>

	<div class="aura-glass-card aura-aca-table-card">
		<div class="aura-dt-wrapper">
			<table id="aura-aca-instructors-table" class="aura-table aura-aca-table table-row-hover-lift widefat display responsive nowrap" style="width:100%;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Instructor', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Origen / Perfil', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Cursos', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Comisión', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Estado', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Acciones', 'aura-suite' ); ?></th>
					</tr>
				</thead>
				<tbody></tbody>
			</table>
		</div>
	</div>

</div>
</div>

<!-- ══ Modal: Editar / Promover Instructor ════════════════════════════════ -->
<div id="aura-aca-instructor-modal" class="aura-aca-modal" style="display:none;" aria-hidden="true">
	<div class="aura-aca-modal-overlay" data-close-modal="aura-aca-instructor-modal"></div>
	<div class="aura-aca-modal-content" role="dialog" aria-modal="true" aria-labelledby="aura-aca-instructor-modal-title">
		<div class="aura-aca-modal-header">
			<h2 id="aura-aca-instructor-modal-title">
				<span class="dashicons dashicons-businessperson"></span>
				<span><?php esc_html_e( 'Configurar Instructor', 'aura-suite' ); ?></span>
			</h2>
			<button type="button" class="aura-aca-modal-close" data-close-modal="aura-aca-instructor-modal" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>
		<form id="aura-aca-instructor-form" autocomplete="off">
			<div class="aura-aca-modal-body">
				<div class="aura-aca-form-field">
					<label for="aca-inst-user-search"><?php esc_html_e( 'Buscar usuario WordPress', 'aura-suite' ); ?></label>
					<input type="search" id="aca-inst-user-search" class="form-control" placeholder="<?php esc_attr_e( 'Nombre o correo…', 'aura-suite' ); ?>">
				</div>
				<div class="aura-aca-form-field">
					<label for="aca-inst-user-id"><?php esc_html_e( 'Usuario WordPress', 'aura-suite' ); ?> <span class="aura-aca-required">*</span></label>
					<select id="aca-inst-user-id" class="form-select" required></select>
				</div>
				<div class="aura-aca-form-grid">
					<div class="aura-aca-form-field">
						<label for="aca-inst-status"><?php esc_html_e( 'Estado de Aprobación', 'aura-suite' ); ?></label>
						<select id="aca-inst-status" class="form-select">
							<option value="approved"><?php esc_html_e( 'Aprobado (Activo)', 'aura-suite' ); ?></option>
							<option value="pending"><?php esc_html_e( 'Pendiente de revisión', 'aura-suite' ); ?></option>
							<option value="suspended"><?php esc_html_e( 'Suspendido', 'aura-suite' ); ?></option>
						</select>
					</div>
					<div class="aura-aca-form-field">
						<label for="aca-inst-commission-pct"><?php esc_html_e( 'Comisión (%)', 'aura-suite' ); ?></label>
						<input type="number" id="aca-inst-commission-pct" class="form-control" min="0" max="100" step="0.5" placeholder="<?php esc_attr_e( 'Ej. 70', 'aura-suite' ); ?>">
					</div>
				</div>
				<p class="aura-aca-field-hint" style="margin:0;"><?php esc_html_e( 'Al aprobar un instructor se le conceden las capacidades docentes básicas de Academia LMS y recibe notificación por correo.', 'aura-suite' ); ?></p>
			</div>
			<div class="aura-aca-modal-footer">
				<button type="button" class="btn btn-secondary" data-close-modal="aura-aca-instructor-modal"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
				<button type="submit" class="btn btn-indigo btn-shimmer">
					<span class="dashicons dashicons-yes-alt"></span>
					<span><?php esc_html_e( 'Guardar Instructor', 'aura-suite' ); ?></span>
				</button>
			</div>
		</form>
	</div>
</div>
