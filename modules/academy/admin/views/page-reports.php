<?php
/**
 * Vista: Reportes — Academia LMS
 * Selector de reportes + filtros + previsualización DataTables + descarga CSV/PDF.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Aura_Academy_Roles' ) && ! Aura_Academy_Roles::can_reports() ) {
	wp_die( esc_html__( 'No tienes permisos para acceder a los reportes de Academia LMS.', 'aura-suite' ) );
}

global $wpdb;
$areas = array();
$t_areas = $wpdb->prefix . 'aura_areas';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_areas ) ) === $t_areas ) {
	$areas = $wpdb->get_results( "SELECT id, name FROM `{$t_areas}` WHERE status = 'active' ORDER BY name ASC" ) ?: array();
}

$courses = array();
$t_courses = $wpdb->prefix . 'aura_academy_courses';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_courses ) ) === $t_courses ) {
	$courses = $wpdb->get_results( "SELECT id, title FROM `{$t_courses}` WHERE active = 1 ORDER BY title ASC" ) ?: array();
}

$report_types = array(
	'courses'     => array( 'label' => __( 'Cursos y Desempeño', 'aura-suite' ),      'icon' => 'dashicons-book-alt' ),
	'enrollments' => array( 'label' => __( 'Alumnos y Progreso', 'aura-suite' ),      'icon' => 'dashicons-groups' ),
	'revenue'     => array( 'label' => __( 'Ingresos y Órdenes', 'aura-suite' ),      'icon' => 'dashicons-money-alt' ),
	'evaluations' => array( 'label' => __( 'Quizzes y Tareas', 'aura-suite' ),        'icon' => 'dashicons-awards' ),
);

$dashboard_url = admin_url( 'admin.php?page=aura-academy' );
?>
<div class="aura-app-wrapper aura-academy-reports-page">
<div class="wrap aura-app-context aura-academy-reports" id="aura-aca-reports-page">

	<?php
	if ( class_exists( 'Aura_UI' ) ) {
		Aura_UI::render_page_header(
			array(
				'title'    => __( 'Reportes de Academia LMS', 'aura-suite' ),
				'subtitle' => __( 'Previsualiza en DataTables y exporta a CSV (UTF-8) o PDF institucional sobre cursos, avance estudiantil, ingresos y evaluaciones.', 'aura-suite' ),
				'icon'     => 'dashicons-chart-bar',
				'variant'  => 'glass',
				'badges'   => array(
					array(
						'label'   => __( 'CSV & PDF Listo', 'aura-suite' ),
						'variant' => 'indigo',
					),
				),
				'actions'  => array(
					array(
						'label' => __( 'Dashboard', 'aura-suite' ),
						'url'   => $dashboard_url,
						'icon'  => 'dashicons-dashboard',
						'class' => 'btn btn-glass btn-lift',
					),
				),
			)
		);
	}
	?>

	<!-- Selector de tipo de reporte -->
	<div class="aura-glass-card aura-aca-tab-bar" role="tablist" aria-label="<?php esc_attr_e( 'Tipos de reporte', 'aura-suite' ); ?>">
		<?php
		$first = true;
		foreach ( $report_types as $key => $info ) :
			?>
			<button type="button"
				class="aura-aca-tab-btn aura-aca-rep-type-btn<?php echo $first ? ' is-active' : ''; ?>"
				data-type="<?php echo esc_attr( $key ); ?>"
				role="tab"
				aria-selected="<?php echo $first ? 'true' : 'false'; ?>">
				<span class="dashicons <?php echo esc_attr( $info['icon'] ); ?>"></span>
				<span><?php echo esc_html( $info['label'] ); ?></span>
			</button>
			<?php
			$first = false;
		endforeach;
		?>
	</div>

	<!-- Filtros -->
	<div class="aura-glass-card aura-filters-card aura-aca-filters-bar" style="flex-direction:column;align-items:stretch;">
		<div class="aura-aca-filters-grid">
			<div class="aura-aca-form-field" style="margin:0;">
				<label for="aca-rep-period"><?php esc_html_e( 'Período', 'aura-suite' ); ?></label>
				<div class="input-group">
					<span class="input-group-text">📅</span>
					<select id="aca-rep-period" class="form-select">
						<option value="7d"><?php esc_html_e( 'Últimos 7 días', 'aura-suite' ); ?></option>
						<option value="30d" selected><?php esc_html_e( 'Últimos 30 días', 'aura-suite' ); ?></option>
						<option value="90d"><?php esc_html_e( 'Últimos 90 días', 'aura-suite' ); ?></option>
						<option value="year"><?php esc_html_e( 'Este año', 'aura-suite' ); ?></option>
						<option value="all"><?php esc_html_e( 'Histórico completo', 'aura-suite' ); ?></option>
						<option value="custom"><?php esc_html_e( 'Personalizado…', 'aura-suite' ); ?></option>
					</select>
				</div>
			</div>

			<div class="aura-aca-form-field aca-rep-custom-date" style="margin:0;display:none;">
				<label for="aca-rep-date-from"><?php esc_html_e( 'Desde', 'aura-suite' ); ?></label>
				<input type="date" id="aca-rep-date-from" class="form-control">
			</div>

			<div class="aura-aca-form-field aca-rep-custom-date" style="margin:0;display:none;">
				<label for="aca-rep-date-to"><?php esc_html_e( 'Hasta', 'aura-suite' ); ?></label>
				<input type="date" id="aca-rep-date-to" class="form-control">
			</div>

			<div class="aura-aca-form-field" style="margin:0;">
				<label for="aca-rep-course"><?php esc_html_e( 'Curso', 'aura-suite' ); ?></label>
				<div class="input-group">
					<span class="input-group-text">📚</span>
					<select id="aca-rep-course" class="form-select">
						<option value="0"><?php esc_html_e( 'Todos los cursos', 'aura-suite' ); ?></option>
						<?php foreach ( $courses as $c ) : ?>
						<option value="<?php echo esc_attr( $c->id ); ?>"><?php echo esc_html( $c->title ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<?php if ( ! empty( $areas ) ) : ?>
			<div class="aura-aca-form-field" style="margin:0;">
				<label for="aca-rep-area"><?php esc_html_e( 'Área', 'aura-suite' ); ?></label>
				<div class="input-group">
					<span class="input-group-text">🗺️</span>
					<select id="aca-rep-area" class="form-select">
						<option value="0"><?php esc_html_e( 'Todas las áreas', 'aura-suite' ); ?></option>
						<?php foreach ( $areas as $area ) : ?>
						<option value="<?php echo esc_attr( $area->id ); ?>"><?php echo esc_html( $area->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
			<?php endif; ?>
		</div>

		<div class="aura-aca-rep-actions">
			<button type="button" id="aca-rep-preview-btn" class="btn btn-indigo btn-shimmer">
				<span class="dashicons dashicons-visibility"></span>
				<span><?php esc_html_e( 'Vista Previa', 'aura-suite' ); ?></span>
			</button>
			<button type="button" id="aca-rep-csv-btn" class="btn btn-emerald btn-lift" disabled>
				<span class="dashicons dashicons-download"></span>
				<span><?php esc_html_e( 'Descargar CSV', 'aura-suite' ); ?></span>
			</button>
			<button type="button" id="aca-rep-pdf-btn" class="btn btn-rose btn-lift" disabled>
				<span class="dashicons dashicons-pdf"></span>
				<span><?php esc_html_e( 'Descargar PDF', 'aura-suite' ); ?></span>
			</button>
			<span class="spinner" id="aca-rep-spinner" style="float:none;"></span>
		</div>
	</div>

	<div id="aca-rep-totals" class="aura-aca-rep-totals" style="display:none;"></div>

	<div id="aca-rep-preview-card" class="aura-glass-card aura-aca-table-card" style="display:none;">
		<div class="aura-aca-table-header">
			<h2 id="aca-rep-preview-title"><?php esc_html_e( 'Resultados del Reporte', 'aura-suite' ); ?></h2>
			<span id="aca-rep-row-count" class="badge badge-indigo"></span>
		</div>
		<div class="aura-dt-wrapper">
			<table id="aura-aca-reports-table" class="aura-table aura-aca-table table-row-hover-lift widefat display responsive nowrap" style="width:100%;">
				<thead><tr id="aca-rep-thead"></tr></thead>
				<tbody id="aca-rep-tbody"></tbody>
			</table>
		</div>
		<div id="aca-rep-empty" class="empty-card" style="display:none;">
			<div class="empty-icon">📊</div>
			<p><?php esc_html_e( 'No se encontraron registros para los filtros seleccionados.', 'aura-suite' ); ?></p>
		</div>
	</div>

</div>
</div>
