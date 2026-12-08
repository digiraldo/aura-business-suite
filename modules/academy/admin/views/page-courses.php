<?php
/**
 * Vista: Cursos y Currículum — Academia LMS
 * Tabla de cursos + Modal completo de edición (Datos, Acceso/Vínculos,
 * Co-instructores/Prerrequisitos, Content Drip) y Constructor de Currículum + Quizzes.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Aura_Academy_Roles' ) && ! Aura_Academy_Roles::can_manage_courses() && ! Aura_Academy_Roles::can_view() ) {
	wp_die( esc_html__( 'No tienes permisos para gestionar cursos.', 'aura-suite' ) );
}

global $wpdb;

$areas = array();
$t_areas = $wpdb->prefix . 'aura_areas';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_areas ) ) === $t_areas ) {
	$areas = $wpdb->get_results( "SELECT id, name FROM `{$t_areas}` WHERE status = 'active' ORDER BY name ASC" ) ?: array();
}

$cert_templates = array();
$t_cert_tpl = $wpdb->prefix . 'aura_certificate_templates';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_cert_tpl ) ) === $t_cert_tpl ) {
	$cert_templates = $wpdb->get_results( "SELECT id, name, is_default FROM `{$t_cert_tpl}` WHERE is_active = 1 ORDER BY is_default DESC, name ASC" ) ?: array();
}

$student_courses = array();
$t_stu_courses = $wpdb->prefix . 'aura_student_courses';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_stu_courses ) ) === $t_stu_courses ) {
	$student_courses = $wpdb->get_results( "SELECT id, name FROM `{$t_stu_courses}` WHERE status = 'active' ORDER BY name ASC" ) ?: array();
}

$cal_programs = array();
$t_cal_prog = $wpdb->prefix . 'aura_cal_programs';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_cal_prog ) ) === $t_cal_prog ) {
	$cal_programs = $wpdb->get_results( "SELECT id, code, name FROM `{$t_cal_prog}` WHERE deleted_at IS NULL ORDER BY name ASC" ) ?: array();
}

$default_currency = sanitize_text_field( (string) get_option( 'aura_academy_default_currency', get_option( 'aura_currency', 'USD' ) ) );
$can_manage       = current_user_can( 'aura_academy_manage_courses' ) || current_user_can( 'manage_options' );
$dashboard_url    = admin_url( 'admin.php?page=aura-academy' );

$header_actions = array();
if ( $can_manage ) {
	$header_actions[] = array(
		'label' => __( 'Nuevo Curso', 'aura-suite' ),
		'url'   => '#',
		'icon'  => 'dashicons-plus-alt2',
		'class' => 'btn btn-indigo btn-shimmer btn-lift',
		'attr'  => 'id="aura-aca-btn-new-course"',
	);
}
$header_actions[] = array(
	'label' => __( 'Dashboard', 'aura-suite' ),
	'url'   => $dashboard_url,
	'icon'  => 'dashicons-dashboard',
	'class' => 'btn btn-glass btn-lift',
);
?>
<div class="aura-app-wrapper aura-academy-courses-page">
<div class="wrap aura-app-context aura-academy-courses" id="aura-aca-courses-page">

	<?php
	if ( class_exists( 'Aura_UI' ) ) {
		Aura_UI::render_page_header(
			array(
				'title'    => __( 'Cursos y Currículum', 'aura-suite' ),
				'subtitle' => __( 'Crea y estructura cursos, lecciones multimedia, evaluaciones interactivas, tareas, prerrequisitos y liberación progresiva (Content Drip).', 'aura-suite' ),
				'icon'     => 'dashicons-book-alt',
				'variant'  => 'glass',
				'badges'   => array(
					array(
						'label'   => __( 'Builder LMS', 'aura-suite' ),
						'variant' => 'indigo',
						'tooltip' => __( 'Soporta vídeo HTML5/YouTube/Vimeo, quizzes de 8 tipos, tareas en Google Drive y certificados automáticos.', 'aura-suite' ),
					),
				),
				'actions'  => $header_actions,
			)
		);
	}
	?>

	<!-- Filtros -->
	<div class="aura-glass-card aura-filters-card aura-aca-filters-bar">
		<div class="aura-aca-filters-grid">
			<div class="input-group" data-tooltip="<?php esc_attr_e( 'Buscar por título, categoría o slug', 'aura-suite' ); ?>">
				<span class="input-group-text">🔍</span>
				<input type="search" id="aura-aca-courses-search" class="form-control" placeholder="<?php esc_attr_e( 'Título, categoría, slug…', 'aura-suite' ); ?>">
			</div>

			<div class="input-group" data-tooltip="<?php esc_attr_e( 'Filtrar por estado de publicación', 'aura-suite' ); ?>">
				<span class="input-group-text">🚦</span>
				<select id="aura-aca-courses-status" class="form-select">
					<option value=""><?php esc_html_e( 'Todos los estados', 'aura-suite' ); ?></option>
					<option value="published"><?php esc_html_e( 'Publicado', 'aura-suite' ); ?></option>
					<option value="draft"><?php esc_html_e( 'Borrador', 'aura-suite' ); ?></option>
					<option value="scheduled"><?php esc_html_e( 'Programado', 'aura-suite' ); ?></option>
					<option value="archived"><?php esc_html_e( 'Archivado', 'aura-suite' ); ?></option>
				</select>
			</div>

			<div class="input-group" data-tooltip="<?php esc_attr_e( 'Filtrar por modalidad de acceso', 'aura-suite' ); ?>">
				<span class="input-group-text">🔐</span>
				<select id="aura-aca-courses-access" class="form-select">
					<option value=""><?php esc_html_e( 'Todos los accesos', 'aura-suite' ); ?></option>
					<option value="open"><?php esc_html_e( 'Abierto (Público)', 'aura-suite' ); ?></option>
					<option value="free_enroll"><?php esc_html_e( 'Gratis con matrícula', 'aura-suite' ); ?></option>
					<option value="paid"><?php esc_html_e( 'De pago (Stripe / Orden)', 'aura-suite' ); ?></option>
					<option value="approval"><?php esc_html_e( 'Requiere aprobación', 'aura-suite' ); ?></option>
				</select>
			</div>

			<?php if ( ! empty( $areas ) ) : ?>
			<div class="input-group" data-tooltip="<?php esc_attr_e( 'Filtrar por área institucional', 'aura-suite' ); ?>">
				<span class="input-group-text">🗺️</span>
				<select id="aura-aca-courses-area" class="form-select">
					<option value="0"><?php esc_html_e( 'Todas las áreas', 'aura-suite' ); ?></option>
					<?php foreach ( $areas as $area ) : ?>
					<option value="<?php echo esc_attr( $area->id ); ?>"><?php echo esc_html( $area->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php endif; ?>
		</div>

		<div class="aura-aca-filters-actions">
			<button type="button" id="aura-aca-courses-filter-apply" class="btn btn-primary btn-shimmer">
				<span class="dashicons dashicons-search"></span>
				<span><?php esc_html_e( 'Filtrar', 'aura-suite' ); ?></span>
			</button>
			<button type="button" id="aura-aca-courses-filter-clear" class="btn btn-secondary">
				<span><?php esc_html_e( 'Limpiar', 'aura-suite' ); ?></span>
			</button>
		</div>
	</div>

	<!-- Tabla de Cursos -->
	<div class="aura-glass-card aura-aca-table-card">
		<div class="aura-dt-wrapper">
			<table id="aura-aca-courses-table" class="aura-table aura-aca-table table-row-hover-lift widefat display responsive nowrap" style="width:100%;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Curso', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Instructor', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Acceso / Precio', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Currículum', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Inscritos / Cupo', 'aura-suite' ); ?></th>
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

<!-- ══ Modal: Crear / Editar Curso ═════════════════════════════════════════ -->
<div id="aura-aca-course-modal" class="aura-aca-modal" style="display:none;" aria-hidden="true">
	<div class="aura-aca-modal-overlay" data-close-modal="aura-aca-course-modal"></div>
	<div class="aura-aca-modal-content aura-aca-modal-lg" role="dialog" aria-modal="true" aria-labelledby="aura-aca-course-modal-title">
		<div class="aura-aca-modal-header">
			<h2 id="aura-aca-course-modal-title">
				<span class="dashicons dashicons-welcome-learn-more"></span>
				<span><?php esc_html_e( 'Nuevo Curso', 'aura-suite' ); ?></span>
			</h2>
			<button type="button" class="aura-aca-modal-close" data-close-modal="aura-aca-course-modal" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>

		<div class="aura-aca-modal-tabs" role="tablist">
			<button type="button" class="aura-aca-modal-tab is-active" data-course-tab="general">
				<span class="dashicons dashicons-edit"></span>
				<?php esc_html_e( 'Datos Generales', 'aura-suite' ); ?>
			</button>
			<button type="button" class="aura-aca-modal-tab" data-course-tab="access">
				<span class="dashicons dashicons-money-alt"></span>
				<?php esc_html_e( 'Acceso, Precio y Vínculos', 'aura-suite' ); ?>
			</button>
			<button type="button" class="aura-aca-modal-tab" data-course-tab="team">
				<span class="dashicons dashicons-businessperson"></span>
				<?php esc_html_e( 'Instructores y Prerrequisitos', 'aura-suite' ); ?>
			</button>
			<button type="button" class="aura-aca-modal-tab" data-course-tab="drip">
				<span class="dashicons dashicons-lock"></span>
				<?php esc_html_e( 'Content Drip', 'aura-suite' ); ?>
			</button>
		</div>

		<form id="aura-aca-course-form" autocomplete="off">
			<input type="hidden" id="aca-course-id" value="">
			<div class="aura-aca-modal-body">

				<!-- TAB 1: Datos Generales -->
				<div class="aura-aca-course-panel" data-course-panel="general">
					<div class="aura-aca-form-grid">
						<div class="aura-aca-form-field">
							<label for="aca-course-title"><?php esc_html_e( 'Título del Curso', 'aura-suite' ); ?> <span class="aura-aca-required">*</span></label>
							<input type="text" id="aca-course-title" class="form-control" required maxlength="255" placeholder="<?php esc_attr_e( 'Ej. Fundamentos de Liderazgo Institucional', 'aura-suite' ); ?>">
						</div>
						<div class="aura-aca-form-field">
							<label for="aca-course-slug"><?php esc_html_e( 'Slug (URL amigable)', 'aura-suite' ); ?></label>
							<input type="text" id="aca-course-slug" class="form-control" maxlength="200" placeholder="<?php esc_attr_e( 'Se genera automáticamente si queda vacío', 'aura-suite' ); ?>">
						</div>
					</div>

					<div class="aura-aca-form-field">
						<label for="aca-course-subtitle"><?php esc_html_e( 'Subtítulo breve', 'aura-suite' ); ?></label>
						<input type="text" id="aca-course-subtitle" class="form-control" maxlength="300" placeholder="<?php esc_attr_e( 'Resumen atractivo visible en el catálogo y ficha del curso', 'aura-suite' ); ?>">
					</div>

					<div class="aura-aca-form-field">
						<label for="aca-course-description"><?php esc_html_e( 'Descripción completa', 'aura-suite' ); ?></label>
						<textarea id="aca-course-description" class="form-control" rows="4" placeholder="<?php esc_attr_e( 'Objetivos de aprendizaje, alcance y metodología…', 'aura-suite' ); ?>"></textarea>
					</div>

					<div class="aura-aca-form-grid aura-aca-form-grid--3">
						<div class="aura-aca-form-field">
							<label for="aca-course-category"><?php esc_html_e( 'Categoría', 'aura-suite' ); ?></label>
							<input type="text" id="aca-course-category" class="form-control" maxlength="120" placeholder="<?php esc_attr_e( 'Ej. Teología, Finanzas, TI', 'aura-suite' ); ?>">
						</div>
						<div class="aura-aca-form-field">
							<label for="aca-course-level"><?php esc_html_e( 'Nivel', 'aura-suite' ); ?></label>
							<select id="aca-course-level" class="form-select">
								<option value="all"><?php esc_html_e( 'Todos los niveles', 'aura-suite' ); ?></option>
								<option value="beginner"><?php esc_html_e( 'Principiante', 'aura-suite' ); ?></option>
								<option value="intermediate"><?php esc_html_e( 'Intermedio', 'aura-suite' ); ?></option>
								<option value="advanced"><?php esc_html_e( 'Avanzado', 'aura-suite' ); ?></option>
							</select>
						</div>
						<div class="aura-aca-form-field">
							<label for="aca-course-language"><?php esc_html_e( 'Idioma', 'aura-suite' ); ?></label>
							<select id="aca-course-language" class="form-select">
								<option value="es"><?php esc_html_e( 'Español', 'aura-suite' ); ?></option>
								<option value="en"><?php esc_html_e( 'Inglés', 'aura-suite' ); ?></option>
								<option value="pt"><?php esc_html_e( 'Portugués', 'aura-suite' ); ?></option>
							</select>
						</div>
					</div>

					<div class="aura-aca-form-grid aura-aca-form-grid--3">
						<div class="aura-aca-form-field">
							<label for="aca-course-area"><?php esc_html_e( 'Área Institucional', 'aura-suite' ); ?></label>
							<select id="aca-course-area" class="form-select">
								<option value=""><?php esc_html_e( '— Global / Todas —', 'aura-suite' ); ?></option>
								<?php foreach ( $areas as $area ) : ?>
								<option value="<?php echo esc_attr( $area->id ); ?>"><?php echo esc_html( $area->name ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="aura-aca-form-field">
							<label for="aca-course-status"><?php esc_html_e( 'Estado', 'aura-suite' ); ?></label>
							<select id="aca-course-status" class="form-select">
								<option value="draft"><?php esc_html_e( 'Borrador', 'aura-suite' ); ?></option>
								<option value="published"><?php esc_html_e( 'Publicado', 'aura-suite' ); ?></option>
								<option value="scheduled"><?php esc_html_e( 'Programado', 'aura-suite' ); ?></option>
								<option value="archived"><?php esc_html_e( 'Archivado', 'aura-suite' ); ?></option>
							</select>
						</div>
						<div class="aura-aca-form-field" id="aca-course-scheduled-wrap" style="display:none;">
							<label for="aca-course-scheduled-at"><?php esc_html_e( 'Fecha de publicación', 'aura-suite' ); ?></label>
							<input type="datetime-local" id="aca-course-scheduled-at" class="form-control">
						</div>
					</div>

					<div class="aura-aca-form-grid aura-aca-form-grid--3">
						<div class="aura-aca-form-field">
							<label for="aca-course-completion-mode" class="aura-aca-label-flex">
								<span><?php esc_html_e( 'Modo de Finalización', 'aura-suite' ); ?></span>
								<span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Estricto requiere aprobar todos los quizzes/tareas obligatorias; Flexible evalúa lecciones completadas.', 'aura-suite' ); ?>">?</span>
							</label>
							<select id="aca-course-completion-mode" class="form-select">
								<option value="flexible"><?php esc_html_e( 'Flexible', 'aura-suite' ); ?></option>
								<option value="strict"><?php esc_html_e( 'Estricto (Requiere evaluaciones)', 'aura-suite' ); ?></option>
							</select>
						</div>
						<div class="aura-aca-form-field">
							<label for="aca-course-cert-template"><?php esc_html_e( 'Plantilla de Certificado', 'aura-suite' ); ?></label>
							<select id="aca-course-cert-template" class="form-select">
								<option value=""><?php esc_html_e( '— Sin certificado automático —', 'aura-suite' ); ?></option>
								<?php foreach ( $cert_templates as $tpl ) : ?>
								<option value="<?php echo esc_attr( $tpl->id ); ?>">
									<?php echo esc_html( $tpl->name . ( ! empty( $tpl->is_default ) ? ' (' . __( 'Predeterminada', 'aura-suite' ) . ')' : '' ) ); ?>
								</option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="aura-aca-form-field">
							<label><?php esc_html_e( 'Autocompletar al 100%', 'aura-suite' ); ?></label>
							<label class="aura-aca-toggle" style="margin-top:6px;">
								<input type="checkbox" id="aca-course-autocomplete" checked>
								<span class="aura-aca-toggle__track"></span>
								<span><?php esc_html_e( 'Emitir certificado automático al llegar a 100%', 'aura-suite' ); ?></span>
							</label>
						</div>
					</div>

					<div class="aura-aca-form-section">
						<h4 class="aura-aca-form-section-title">
							<span class="dashicons dashicons-format-image"></span>
							<?php esc_html_e( 'Portada del Curso', 'aura-suite' ); ?>
						</h4>
						<div class="aura-aca-media-picker">
							<div class="aura-aca-media-preview" id="aca-course-cover-preview">
								<span class="dashicons dashicons-format-image"></span>
							</div>
							<div style="flex:1 1 260px;">
								<input type="hidden" id="aca-course-thumbnail-id" value="0">
								<input type="url" id="aca-course-cover-url" class="form-control" placeholder="<?php esc_attr_e( 'https://… o selecciona desde la Biblioteca de Medios', 'aura-suite' ); ?>" style="margin-bottom:8px;">
								<div style="display:flex;gap:8px;flex-wrap:wrap;">
									<button type="button" id="aca-course-pick-media" class="btn btn-secondary btn-sm">
										<span class="dashicons dashicons-admin-media"></span>
										<span><?php esc_html_e( 'Elegir imagen', 'aura-suite' ); ?></span>
									</button>
									<button type="button" id="aca-course-clear-media" class="btn btn-glass btn-sm">
										<span><?php esc_html_e( 'Quitar', 'aura-suite' ); ?></span>
									</button>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- TAB 2: Acceso, Precio, Cupo y Vínculos -->
				<div class="aura-aca-course-panel" data-course-panel="access" style="display:none;">
					<div class="aura-aca-form-grid aura-aca-form-grid--3">
						<div class="aura-aca-form-field">
							<label for="aca-course-access-mode"><?php esc_html_e( 'Modo de Acceso', 'aura-suite' ); ?></label>
							<select id="aca-course-access-mode" class="form-select">
								<option value="free_enroll"><?php esc_html_e( 'Gratis (Requiere matrícula)', 'aura-suite' ); ?></option>
								<option value="open"><?php esc_html_e( 'Abierto (Sin matrícula previa)', 'aura-suite' ); ?></option>
								<option value="paid"><?php esc_html_e( 'De Pago (Stripe / Orden)', 'aura-suite' ); ?></option>
								<option value="approval"><?php esc_html_e( 'Requiere Aprobación', 'aura-suite' ); ?></option>
							</select>
						</div>
						<div class="aura-aca-form-field">
							<label for="aca-course-capacity"><?php esc_html_e( 'Cupo Máximo (0 = ilimitado)', 'aura-suite' ); ?></label>
							<input type="number" id="aca-course-capacity" class="form-control" min="0" step="1" value="0">
						</div>
						<div class="aura-aca-form-field">
							<label for="aca-course-currency"><?php esc_html_e( 'Moneda', 'aura-suite' ); ?></label>
							<input type="text" id="aca-course-currency" class="form-control" maxlength="10" value="<?php echo esc_attr( $default_currency ); ?>">
						</div>
					</div>

					<div class="aura-aca-form-grid" id="aca-course-pricing-row">
						<div class="aura-aca-form-field">
							<label for="aca-course-price"><?php esc_html_e( 'Precio Regular', 'aura-suite' ); ?></label>
							<input type="number" id="aca-course-price" class="form-control" min="0" step="0.01" value="0.00">
						</div>
						<div class="aura-aca-form-field">
							<label for="aca-course-sale-price"><?php esc_html_e( 'Precio Oferta (opcional)', 'aura-suite' ); ?></label>
							<input type="number" id="aca-course-sale-price" class="form-control" min="0" step="0.01" placeholder="<?php esc_attr_e( 'Dejar vacío si no aplica', 'aura-suite' ); ?>">
						</div>
					</div>

					<div class="aura-aca-form-section">
						<h4 class="aura-aca-form-section-title">
							<span class="dashicons dashicons-admin-links"></span>
							<?php esc_html_e( 'Vinculación Opcional con Módulos AURA (Modo Híbrido)', 'aura-suite' ); ?>
						</h4>
						<div class="aura-aca-form-grid">
							<div class="aura-aca-form-field">
								<label for="aca-course-linked-student"><?php esc_html_e( 'Curso en Módulo Estudiantes', 'aura-suite' ); ?></label>
								<select id="aca-course-linked-student" class="form-select">
									<option value=""><?php esc_html_e( '— Ninguno (Curso LMS independiente) —', 'aura-suite' ); ?></option>
									<?php foreach ( $student_courses as $sc ) : ?>
									<option value="<?php echo esc_attr( $sc->id ); ?>"><?php echo esc_html( $sc->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="aura-aca-form-field">
								<label for="aca-course-linked-cal"><?php esc_html_e( 'Programa en Módulo Calendario', 'aura-suite' ); ?></label>
								<select id="aca-course-linked-cal" class="form-select">
									<option value=""><?php esc_html_e( '— Ninguno —', 'aura-suite' ); ?></option>
									<?php foreach ( $cal_programs as $cp ) : ?>
									<option value="<?php echo esc_attr( $cp->id ); ?>">
										<?php echo esc_html( ( $cp->code ? '[' . $cp->code . '] ' : '' ) . $cp->name ); ?>
									</option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>
					</div>
				</div>

				<!-- TAB 3: Instructores y Prerrequisitos -->
				<div class="aura-aca-course-panel" data-course-panel="team" style="display:none;">
					<div class="aura-aca-form-field">
						<label for="aca-course-primary-instructor"><?php esc_html_e( 'Instructor Principal', 'aura-suite' ); ?></label>
						<select id="aca-course-primary-instructor" class="form-select">
							<option value="0"><?php esc_html_e( '— Seleccionar instructor —', 'aura-suite' ); ?></option>
						</select>
					</div>

					<div class="aura-aca-form-section">
						<h4 class="aura-aca-form-section-title">
							<span class="dashicons dashicons-groups"></span>
							<?php esc_html_e( 'Co-instructores y Comisiones', 'aura-suite' ); ?>
						</h4>
						<div id="aca-course-coinstructors-list" class="aura-aca-checklist">
							<span class="aura-aca-field-hint"><?php esc_html_e( 'Cargando instructores disponibles…', 'aura-suite' ); ?></span>
						</div>
					</div>

					<div class="aura-aca-form-section">
						<h4 class="aura-aca-form-section-title">
							<span class="dashicons dashicons-networking"></span>
							<?php esc_html_e( 'Cursos Prerrequisito', 'aura-suite' ); ?>
						</h4>
						<p class="aura-aca-field-hint" style="margin-top:0;"><?php esc_html_e( 'El estudiante deberá completar los cursos marcados antes de acceder a este curso.', 'aura-suite' ); ?></p>
						<div id="aca-course-prereqs-list" class="aura-aca-checklist">
							<span class="aura-aca-field-hint"><?php esc_html_e( 'Cargando catálogo de cursos…', 'aura-suite' ); ?></span>
						</div>
					</div>
				</div>

				<!-- TAB 4: Content Drip -->
				<div class="aura-aca-course-panel" data-course-panel="drip" style="display:none;">
					<div class="aura-aca-form-field">
						<label class="aura-aca-toggle">
							<input type="checkbox" id="aca-course-drip-enabled">
							<span class="aura-aca-toggle__track"></span>
							<span><strong><?php esc_html_e( 'Activar Content Drip (Liberación Progresiva)', 'aura-suite' ); ?></strong></span>
						</label>
					</div>

					<div id="aca-course-drip-options" style="display:none;">
						<div class="aura-aca-form-field">
							<label for="aca-course-drip-type"><?php esc_html_e( 'Estrategia de Liberación', 'aura-suite' ); ?></label>
							<select id="aca-course-drip-type" class="form-select">
								<option value="none"><?php esc_html_e( 'Sin restricción (Todo disponible)', 'aura-suite' ); ?></option>
								<option value="unlock_sequentially"><?php esc_html_e( 'Secuencial (Desbloquear al completar la lección anterior)', 'aura-suite' ); ?></option>
								<option value="specific_days"><?php esc_html_e( 'Por días tras la matrícula (Configurable en cada sección/lección)', 'aura-suite' ); ?></option>
								<option value="unlock_by_date"><?php esc_html_e( 'Por fecha fija de calendario (Configurable en cada sección/lección)', 'aura-suite' ); ?></option>
								<option value="after_finishing_prerequisites"><?php esc_html_e( 'Al completar cursos prerrequisito', 'aura-suite' ); ?></option>
							</select>
						</div>
						<div class="alert-card alert-info">
							<span><?php esc_html_e( 'Consejo: Si eliges "Por días" o "Por fecha fija", define la fecha o número de días en cada sección o lección dentro del Constructor de Currículum.', 'aura-suite' ); ?></span>
						</div>
					</div>
				</div>

			</div>
			<div class="aura-aca-modal-footer">
				<button type="button" class="btn btn-secondary" data-close-modal="aura-aca-course-modal"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
				<button type="submit" id="aca-course-save-btn" class="btn btn-indigo btn-shimmer">
					<span class="dashicons dashicons-yes-alt"></span>
					<span><?php esc_html_e( 'Guardar Curso', 'aura-suite' ); ?></span>
				</button>
			</div>
		</form>
	</div>
</div>

<!-- ══ Modal: Constructor de Currículum (Secciones → Ítems) ═══════════════ -->
<div id="aura-aca-curriculum-modal" class="aura-aca-modal" style="display:none;" aria-hidden="true">
	<div class="aura-aca-modal-overlay" data-close-modal="aura-aca-curriculum-modal"></div>
	<div class="aura-aca-modal-content aura-aca-modal-xl" role="dialog" aria-modal="true" aria-labelledby="aura-aca-curriculum-title">
		<div class="aura-aca-modal-header">
			<h2 id="aura-aca-curriculum-title">
				<span class="dashicons dashicons-list-view"></span>
				<span><?php esc_html_e( 'Constructor de Currículum', 'aura-suite' ); ?></span>
			</h2>
			<button type="button" class="aura-aca-modal-close" data-close-modal="aura-aca-curriculum-modal" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>

		<div class="aura-aca-modal-body">
			<input type="hidden" id="aca-builder-course-id" value="">
			<div class="aura-aca-builder-toolbar">
				<div>
					<strong id="aca-builder-course-name" style="font-size:15px;"></strong>
					<div class="aura-aca-field-hint"><?php esc_html_e( 'Arrastra las secciones o lecciones para reordenarlas.', 'aura-suite' ); ?></div>
				</div>
				<button type="button" id="aca-builder-add-section" class="btn btn-indigo btn-shimmer btn-sm">
					<span class="dashicons dashicons-plus-alt2"></span>
					<span><?php esc_html_e( 'Nueva Sección', 'aura-suite' ); ?></span>
				</button>
			</div>

			<div id="aca-sections-container" class="aura-aca-sections-list"></div>
		</div>

		<div class="aura-aca-modal-footer">
			<button type="button" class="btn btn-secondary" data-close-modal="aura-aca-curriculum-modal"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
		</div>
	</div>
</div>

<!-- ══ Modal: Crear / Editar Sección ══════════════════════════════════════ -->
<div id="aura-aca-section-modal" class="aura-aca-modal" style="display:none;" aria-hidden="true">
	<div class="aura-aca-modal-overlay" data-close-modal="aura-aca-section-modal"></div>
	<div class="aura-aca-modal-content" role="dialog" aria-modal="true" aria-labelledby="aura-aca-section-modal-title">
		<div class="aura-aca-modal-header">
			<h2 id="aura-aca-section-modal-title"><?php esc_html_e( 'Sección del Curso', 'aura-suite' ); ?></h2>
			<button type="button" class="aura-aca-modal-close" data-close-modal="aura-aca-section-modal" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>
		<form id="aura-aca-section-form" autocomplete="off">
			<input type="hidden" id="aca-section-id" value="">
			<input type="hidden" id="aca-section-course-id" value="">
			<div class="aura-aca-modal-body">
				<div class="aura-aca-form-field">
					<label for="aca-section-title"><?php esc_html_e( 'Título de la Sección', 'aura-suite' ); ?> <span class="aura-aca-required">*</span></label>
					<input type="text" id="aca-section-title" class="form-control" required maxlength="255" placeholder="<?php esc_attr_e( 'Ej. Módulo 1: Introducción', 'aura-suite' ); ?>">
				</div>
				<div class="aura-aca-form-field">
					<label for="aca-section-summary"><?php esc_html_e( 'Resumen', 'aura-suite' ); ?></label>
					<textarea id="aca-section-summary" class="form-control" rows="3"></textarea>
				</div>
				<div class="aura-aca-form-grid">
					<div class="aura-aca-form-field">
						<label for="aca-section-drip-days"><?php esc_html_e( 'Drip: Días tras matrícula', 'aura-suite' ); ?></label>
						<input type="number" id="aca-section-drip-days" class="form-control" min="0" step="1" placeholder="0">
					</div>
					<div class="aura-aca-form-field">
						<label for="aca-section-drip-date"><?php esc_html_e( 'Drip: Fecha fija de apertura', 'aura-suite' ); ?></label>
						<input type="date" id="aca-section-drip-date" class="form-control">
					</div>
				</div>
			</div>
			<div class="aura-aca-modal-footer">
				<button type="button" class="btn btn-secondary" data-close-modal="aura-aca-section-modal"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
				<button type="submit" class="btn btn-indigo btn-shimmer"><?php esc_html_e( 'Guardar Sección', 'aura-suite' ); ?></button>
			</div>
		</form>
	</div>
</div>

<!-- ══ Modal: Crear / Editar Lección / Vídeo / Quiz / Tarea ═══════════════ -->
<div id="aura-aca-lesson-modal" class="aura-aca-modal" style="display:none;" aria-hidden="true">
	<div class="aura-aca-modal-overlay" data-close-modal="aura-aca-lesson-modal"></div>
	<div class="aura-aca-modal-content aura-aca-modal-lg" role="dialog" aria-modal="true" aria-labelledby="aura-aca-lesson-modal-title">
		<div class="aura-aca-modal-header">
			<h2 id="aura-aca-lesson-modal-title"><?php esc_html_e( 'Ítem del Currículum', 'aura-suite' ); ?></h2>
			<button type="button" class="aura-aca-modal-close" data-close-modal="aura-aca-lesson-modal" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>
		<form id="aura-aca-lesson-form" autocomplete="off">
			<input type="hidden" id="aca-lesson-id" value="">
			<input type="hidden" id="aca-lesson-course-id" value="">
			<input type="hidden" id="aca-lesson-section-id" value="">
			<div class="aura-aca-modal-body">
				<div class="aura-aca-form-grid aura-aca-form-grid--3">
					<div class="aura-aca-form-field">
						<label for="aca-lesson-type"><?php esc_html_e( 'Tipo de Ítem', 'aura-suite' ); ?></label>
						<select id="aca-lesson-type" class="form-select">
							<option value="lesson"><?php esc_html_e( 'Lección (Texto / Multimedia)', 'aura-suite' ); ?></option>
							<option value="video"><?php esc_html_e( 'Vídeo', 'aura-suite' ); ?></option>
							<option value="quiz"><?php esc_html_e( 'Quiz / Examen', 'aura-suite' ); ?></option>
							<option value="assignment"><?php esc_html_e( 'Tarea / Entrega', 'aura-suite' ); ?></option>
							<option value="live_link"><?php esc_html_e( 'Clase en Vivo (Enlace)', 'aura-suite' ); ?></option>
						</select>
					</div>
					<div class="aura-aca-form-field">
						<label for="aca-lesson-duration"><?php esc_html_e( 'Duración (minutos)', 'aura-suite' ); ?></label>
						<input type="number" id="aca-lesson-duration" class="form-control" min="0" step="1" value="10">
					</div>
					<div class="aura-aca-form-field">
						<label for="aca-lesson-status"><?php esc_html_e( 'Estado', 'aura-suite' ); ?></label>
						<select id="aca-lesson-status" class="form-select">
							<option value="published"><?php esc_html_e( 'Publicado', 'aura-suite' ); ?></option>
							<option value="draft"><?php esc_html_e( 'Borrador', 'aura-suite' ); ?></option>
						</select>
					</div>
				</div>

				<div class="aura-aca-form-field">
					<label for="aca-lesson-title"><?php esc_html_e( 'Título', 'aura-suite' ); ?> <span class="aura-aca-required">*</span></label>
					<input type="text" id="aca-lesson-title" class="form-control" required maxlength="255">
				</div>

				<div class="aura-aca-form-grid" id="aca-lesson-video-row">
					<div class="aura-aca-form-field">
						<label for="aca-lesson-video-provider"><?php esc_html_e( 'Proveedor de Vídeo / Fuente', 'aura-suite' ); ?></label>
						<select id="aca-lesson-video-provider" class="form-select">
							<option value="youtube">YouTube</option>
							<option value="vimeo">Vimeo</option>
							<option value="html5"><?php esc_html_e( 'HTML5 MP4 / WebM', 'aura-suite' ); ?></option>
							<option value="external"><?php esc_html_e( 'Externo / Zoom / Meet / H5P iframe', 'aura-suite' ); ?></option>
						</select>
					</div>
					<div class="aura-aca-form-field">
						<label for="aca-lesson-video-url"><?php esc_html_e( 'URL del Vídeo o Sala en Vivo', 'aura-suite' ); ?></label>
						<input type="url" id="aca-lesson-video-url" class="form-control" maxlength="500" placeholder="https://…">
					</div>
				</div>

				<div class="aura-aca-form-field">
					<label for="aca-lesson-content"><?php esc_html_e( 'Contenido / Instrucciones (HTML permitido)', 'aura-suite' ); ?></label>
					<textarea id="aca-lesson-content" class="form-control" rows="5"></textarea>
				</div>

				<div class="aura-aca-form-field">
					<label for="aca-lesson-attachments"><?php esc_html_e( 'Adjuntos / Recursos descargables (una URL por línea)', 'aura-suite' ); ?></label>
					<textarea id="aca-lesson-attachments" class="form-control" rows="2" placeholder="https://…/guia.pdf"></textarea>
				</div>

				<div class="aura-aca-form-grid aura-aca-form-grid--3">
					<div class="aura-aca-form-field">
						<label class="aura-aca-toggle" style="margin-top:22px;">
							<input type="checkbox" id="aca-lesson-preview">
							<span class="aura-aca-toggle__track"></span>
							<span><?php esc_html_e( 'Vista previa gratuita (Preview)', 'aura-suite' ); ?></span>
						</label>
					</div>
					<div class="aura-aca-form-field">
						<label for="aca-lesson-drip-days"><?php esc_html_e( 'Drip: Días tras matrícula', 'aura-suite' ); ?></label>
						<input type="number" id="aca-lesson-drip-days" class="form-control" min="0" step="1" placeholder="0">
					</div>
					<div class="aura-aca-form-field">
						<label for="aca-lesson-drip-date"><?php esc_html_e( 'Drip: Fecha fija', 'aura-suite' ); ?></label>
						<input type="date" id="aca-lesson-drip-date" class="form-control">
					</div>
				</div>
			</div>
			<div class="aura-aca-modal-footer">
				<button type="button" id="aca-lesson-open-quiz-btn" class="btn btn-glass" style="margin-right:auto;display:none;">
					<span class="dashicons dashicons-editor-help"></span>
					<span><?php esc_html_e( 'Configurar Preguntas del Quiz', 'aura-suite' ); ?></span>
				</button>
				<button type="button" class="btn btn-secondary" data-close-modal="aura-aca-lesson-modal"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
				<button type="submit" class="btn btn-indigo btn-shimmer"><?php esc_html_e( 'Guardar Ítem', 'aura-suite' ); ?></button>
			</div>
		</form>
	</div>
</div>

<!-- ══ Modal: Constructor de Quiz ═════════════════════════════════════════ -->
<div id="aura-aca-quiz-modal" class="aura-aca-modal" style="display:none;" aria-hidden="true">
	<div class="aura-aca-modal-overlay" data-close-modal="aura-aca-quiz-modal"></div>
	<div class="aura-aca-modal-content aura-aca-modal-lg" role="dialog" aria-modal="true" aria-labelledby="aura-aca-quiz-modal-title">
		<div class="aura-aca-modal-header">
			<h2 id="aura-aca-quiz-modal-title">
				<span class="dashicons dashicons-editor-help"></span>
				<span><?php esc_html_e( 'Constructor de Quiz', 'aura-suite' ); ?></span>
			</h2>
			<button type="button" class="aura-aca-modal-close" data-close-modal="aura-aca-quiz-modal" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>
		<form id="aura-aca-quiz-form" autocomplete="off">
			<input type="hidden" id="aca-quiz-id" value="">
			<input type="hidden" id="aca-quiz-lesson-id" value="">
			<input type="hidden" id="aca-quiz-course-id" value="">
			<div class="aura-aca-modal-body">
				<div class="aura-aca-form-grid">
					<div class="aura-aca-form-field">
						<label for="aca-quiz-title"><?php esc_html_e( 'Título del Quiz', 'aura-suite' ); ?> <span class="aura-aca-required">*</span></label>
						<input type="text" id="aca-quiz-title" class="form-control" required>
					</div>
					<div class="aura-aca-form-field">
						<label for="aca-quiz-passing-grade"><?php esc_html_e( 'Nota mínima para aprobar (%)', 'aura-suite' ); ?></label>
						<input type="number" id="aca-quiz-passing-grade" class="form-control" min="0" max="100" step="1" value="70">
					</div>
				</div>

				<div class="aura-aca-form-grid aura-aca-form-grid--3">
					<div class="aura-aca-form-field">
						<label for="aca-quiz-time-limit"><?php esc_html_e( 'Límite de tiempo (min, 0=sin límite)', 'aura-suite' ); ?></label>
						<input type="number" id="aca-quiz-time-limit" class="form-control" min="0" step="1" value="0">
					</div>
					<div class="aura-aca-form-field">
						<label for="aca-quiz-attempts"><?php esc_html_e( 'Intentos permitidos (0=ilimitados)', 'aura-suite' ); ?></label>
						<input type="number" id="aca-quiz-attempts" class="form-control" min="0" step="1" value="3">
					</div>
					<div class="aura-aca-form-field">
						<label class="aura-aca-toggle" style="margin-top:24px;">
							<input type="checkbox" id="aca-quiz-randomize">
							<span class="aura-aca-toggle__track"></span>
							<span><?php esc_html_e( 'Aleatorizar preguntas', 'aura-suite' ); ?></span>
						</label>
					</div>
				</div>

				<div class="aura-aca-form-section">
					<div class="aura-aca-builder-toolbar" style="margin-bottom:10px;">
						<h4 class="aura-aca-form-section-title" style="margin:0;"><?php esc_html_e( 'Preguntas del Quiz', 'aura-suite' ); ?></h4>
						<button type="button" id="aca-quiz-add-question" class="btn btn-primary btn-sm">
							<span class="dashicons dashicons-plus-alt2"></span>
							<span><?php esc_html_e( 'Agregar Pregunta', 'aura-suite' ); ?></span>
						</button>
					</div>
					<div id="aca-quiz-questions-container"></div>
				</div>
			</div>
			<div class="aura-aca-modal-footer">
				<button type="button" class="btn btn-secondary" data-close-modal="aura-aca-quiz-modal"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
				<button type="submit" class="btn btn-indigo btn-shimmer"><?php esc_html_e( 'Guardar Quiz y Preguntas', 'aura-suite' ); ?></button>
			</div>
		</form>
	</div>
</div>
