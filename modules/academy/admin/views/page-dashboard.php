<?php
/**
 * Vista: Dashboard — Academia LMS
 * KPIs con Aura_UI::render_stats_grid, gráficas Chart.js reactivas al tema oscuro
 * y tabla de matrículas y actividad reciente.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Aura_Academy_Roles' ) && ! Aura_Academy_Roles::can_view() ) {
	wp_die( esc_html__( 'No tienes permisos para acceder al Dashboard de Academia LMS.', 'aura-suite' ) );
}

global $wpdb;
$can_view_all = current_user_can( 'manage_options' ) || current_user_can( 'aura_academy_settings' );
$t_areas      = $wpdb->prefix . 'aura_areas';
$areas        = array();
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_areas ) ) === $t_areas ) {
	$areas = $wpdb->get_results(
		"SELECT id, name FROM `{$t_areas}` WHERE status = 'active' ORDER BY name ASC"
	) ?: array();
}

$courses_url     = admin_url( 'admin.php?page=aura-academy-courses' );
$enrollments_url = admin_url( 'admin.php?page=aura-academy-enrollments' );
$reports_url     = admin_url( 'admin.php?page=aura-academy-reports' );

$header_actions = array();
if ( current_user_can( 'aura_academy_manage_courses' ) || current_user_can( 'manage_options' ) ) {
	$header_actions[] = array(
		'label' => __( 'Cursos y Currículum', 'aura-suite' ),
		'url'   => $courses_url,
		'icon'  => 'dashicons-welcome-learn-more',
		'class' => 'btn btn-indigo btn-shimmer btn-lift',
	);
}
if ( current_user_can( 'aura_academy_manage_students' ) || current_user_can( 'manage_options' ) ) {
	$header_actions[] = array(
		'label' => __( 'Alumnos y Matrículas', 'aura-suite' ),
		'url'   => $enrollments_url,
		'icon'  => 'dashicons-groups',
		'class' => 'btn btn-glass btn-lift',
	);
}
if ( current_user_can( 'aura_academy_reports' ) || current_user_can( 'manage_options' ) ) {
	$header_actions[] = array(
		'label' => __( 'Reportes', 'aura-suite' ),
		'url'   => $reports_url,
		'icon'  => 'dashicons-chart-bar',
		'class' => 'btn btn-glass btn-lift',
	);
}

$kpis = array(
	array(
		'id'      => 'kpi-courses-published',
		'label'   => __( 'Cursos Activos', 'aura-suite' ),
		'value'   => '—',
		'icon'    => 'dashicons-book-alt',
		'variant' => 'capital',
		'tooltip' => __( 'Total de cursos publicados y disponibles en la Academia.', 'aura-suite' ),
	),
	array(
		'id'      => 'kpi-active-enrollments',
		'label'   => __( 'Matrículas Activas', 'aura-suite' ),
		'value'   => '—',
		'icon'    => 'dashicons-groups',
		'variant' => 'count',
		'tooltip' => __( 'Alumnos actualmente cursando o matriculados en el período.', 'aura-suite' ),
	),
	array(
		'id'      => 'kpi-completion-rate',
		'label'   => __( 'Tasa Finalización', 'aura-suite' ),
		'value'   => '—',
		'icon'    => 'dashicons-awards',
		'variant' => 'income',
		'tooltip' => __( 'Porcentaje promedio de avance y cursos completados al 100%.', 'aura-suite' ),
	),
	array(
		'id'      => 'kpi-certificates-issued',
		'label'   => __( 'Certificados Emitidos', 'aura-suite' ),
		'value'   => '—',
		'icon'    => 'dashicons-media-document',
		'variant' => 'balance',
		'tooltip' => __( 'Certificados oficiales emitidos con QR verificable al completar cursos.', 'aura-suite' ),
	),
	array(
		'id'      => 'kpi-revenue-period',
		'label'   => __( 'Ingresos del Período', 'aura-suite' ),
		'value'   => '—',
		'icon'    => 'dashicons-money-alt',
		'variant' => 'income',
		'tooltip' => __( 'Suma de órdenes pagadas/aprobadas en el rango seleccionado.', 'aura-suite' ),
	),
	array(
		'id'      => 'kpi-pending-orders',
		'label'   => __( 'Órdenes Pendientes', 'aura-suite' ),
		'value'   => '—',
		'icon'    => 'dashicons-clock',
		'variant' => 'pending',
		'tooltip' => __( 'Órdenes offline esperando validación y aprobación administrativa.', 'aura-suite' ),
	),
	array(
		'id'      => 'kpi-pending-grading',
		'label'   => __( 'Tareas / Quizzes Pendientes', 'aura-suite' ),
		'value'   => '—',
		'icon'    => 'dashicons-edit-page',
		'variant' => 'pending',
		'tooltip' => __( 'Entregas de tareas y preguntas abiertas pendientes de revisión docente.', 'aura-suite' ),
	),
	array(
		'id'      => 'kpi-unresolved-qna',
		'label'   => __( 'Q&A sin Resolver', 'aura-suite' ),
		'value'   => '—',
		'icon'    => 'dashicons-format-chat',
		'variant' => 'expense',
		'tooltip' => __( 'Consultas de alumnos en lecciones pendientes de respuesta.', 'aura-suite' ),
	),
);
?>
<div class="aura-app-wrapper aura-academy-dashboard-page">
<div class="wrap aura-app-context aura-academy-dashboard" id="aura-aca-dashboard-page">

	<?php
	if ( class_exists( 'Aura_UI' ) ) {
		Aura_UI::render_page_header(
			array(
				'title'    => __( 'Dashboard — Academia LMS', 'aura-suite' ),
				'subtitle' => __( 'Monitoreo integral de cursos, matrículas, progreso estudiantil, ingresos offline, evaluaciones y certificaciones.', 'aura-suite' ),
				'icon'     => 'dashicons-welcome-learn-more',
				'variant'  => 'wow-vip',
				'actions'  => $header_actions,
			)
		);
	}
	?>

	<!-- Barra de Controles -->
	<div class="aura-glass-card aura-aca-controls">
		<div class="aura-aca-period-group">
			<span class="aura-aca-controls-label">
				<span class="dashicons dashicons-calendar-alt"></span>
				<?php esc_html_e( 'Período:', 'aura-suite' ); ?>
				<span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Define el rango temporal de las métricas y gráficas de la Academia.', 'aura-suite' ); ?>">?</span>
			</span>
			<div class="aura-quick-date-chips">
				<button type="button" class="aura-chip-btn aura-aca-period-btn" data-period="7d"><?php esc_html_e( '7 días', 'aura-suite' ); ?></button>
				<button type="button" class="aura-chip-btn aura-aca-period-btn is-active" data-period="30d"><?php esc_html_e( '30 días', 'aura-suite' ); ?></button>
				<button type="button" class="aura-chip-btn aura-aca-period-btn" data-period="90d"><?php esc_html_e( '90 días', 'aura-suite' ); ?></button>
				<button type="button" class="aura-chip-btn aura-aca-period-btn" data-period="year"><?php esc_html_e( 'Este año', 'aura-suite' ); ?></button>
			</div>
		</div>

		<?php if ( $can_view_all && ! empty( $areas ) ) : ?>
		<div class="aura-aca-area-group">
			<div class="input-group" data-tooltip="<?php esc_attr_e( 'Filtrar métricas por área institucional', 'aura-suite' ); ?>">
				<span class="input-group-text">🗺️</span>
				<select id="aura-aca-dash-area" class="form-select">
					<option value="0"><?php esc_html_e( '— Todas las áreas —', 'aura-suite' ); ?></option>
					<?php foreach ( $areas as $area ) : ?>
					<option value="<?php echo esc_attr( $area->id ); ?>"><?php echo esc_html( $area->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<?php endif; ?>

		<div class="aura-aca-refresh-wrap">
			<span id="aura-aca-dash-updated" class="live-chip live-primary" style="display:none;">
				<span class="pulse-dot dot-indigo"></span>
				<span class="aura-aca-dash-updated-text"></span>
			</span>
			<button type="button" id="aura-aca-dash-refresh" class="btn btn-secondary btn-lift">
				<span class="dashicons dashicons-update"></span>
				<span><?php esc_html_e( 'Actualizar', 'aura-suite' ); ?></span>
			</button>
		</div>
	</div>

	<div id="aura-aca-dash-loader" class="aura-aca-loader" style="display:none;">
		<div class="loading-bar loading-bar-thin"></div>
		<span class="aura-aca-loader-text"><?php esc_html_e( 'Cargando métricas de Academia LMS…', 'aura-suite' ); ?></span>
	</div>

	<!-- KPIs -->
	<div class="aura-aca-section-title">
		<span class="dashicons dashicons-chart-area"></span>
		<span><?php esc_html_e( 'Indicadores Clave de Rendimiento', 'aura-suite' ); ?></span>
	</div>
	<?php
	if ( class_exists( 'Aura_UI' ) ) {
		Aura_UI::render_stats_grid( $kpis, array( 'columns' => 4 ) );
	}
	?>

	<!-- Gráficas Chart.js (Fila 1) -->
	<div class="aura-aca-charts-row aura-aca-charts-row--asymmetric">
		<div class="aura-glass-card aura-aca-chart-box glow-on-hover">
			<div class="aura-aca-chart-header">
				<span class="dashicons dashicons-chart-pie"></span>
				<h3>
					<?php esc_html_e( 'Estado de Matrículas', 'aura-suite' ); ?>
					<span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Distribución de matrículas activas, completadas, pendientes y expiradas.', 'aura-suite' ); ?>">?</span>
				</h3>
			</div>
			<div class="aura-aca-chart-wrap" id="wrap-aca-chart-enrollments-status">
				<canvas id="aca-chart-enrollments-status"></canvas>
			</div>
		</div>

		<div class="aura-glass-card aura-aca-chart-box glow-on-hover">
			<div class="aura-aca-chart-header">
				<span class="dashicons dashicons-chart-line"></span>
				<h3>
					<?php esc_html_e( 'Tendencia de Matrículas y Finalizaciones', 'aura-suite' ); ?>
					<span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Evolución de nuevas inscripciones y cursos finalizados en el período.', 'aura-suite' ); ?>">?</span>
				</h3>
			</div>
			<div class="aura-aca-chart-wrap" id="wrap-aca-chart-trend">
				<canvas id="aca-chart-trend"></canvas>
			</div>
		</div>
	</div>

	<!-- Gráficas Chart.js (Fila 2) -->
	<div class="aura-aca-charts-row">
		<div class="aura-glass-card aura-aca-chart-box glow-on-hover">
			<div class="aura-aca-chart-header">
				<span class="dashicons dashicons-chart-bar"></span>
				<h3>
					<?php esc_html_e( 'Top Cursos por Alumnos Inscritos', 'aura-suite' ); ?>
					<span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Cursos con mayor volumen de matrículas activas o completadas.', 'aura-suite' ); ?>">?</span>
				</h3>
			</div>
			<div class="aura-aca-chart-wrap" id="wrap-aca-chart-top-courses">
				<canvas id="aca-chart-top-courses"></canvas>
			</div>
		</div>

		<div class="aura-glass-card aura-aca-chart-box glow-on-hover">
			<div class="aura-aca-chart-header">
				<span class="dashicons dashicons-money-alt"></span>
				<h3>
					<?php esc_html_e( 'Ingresos por Período', 'aura-suite' ); ?>
					<span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Recaudación de órdenes aprobadas dentro del período seleccionado.', 'aura-suite' ); ?>">?</span>
				</h3>
			</div>
			<div class="aura-aca-chart-wrap" id="wrap-aca-chart-revenue">
				<canvas id="aca-chart-revenue"></canvas>
			</div>
		</div>
	</div>

	<!-- Tabla de Matrículas y Actividad Reciente -->
	<div class="aura-glass-card aura-aca-table-card">
		<div class="aura-aca-table-header">
			<h2>
				<span class="dashicons dashicons-clock"></span>
				<?php esc_html_e( 'Matrículas y Actividad Reciente', 'aura-suite' ); ?>
			</h2>
			<a href="<?php echo esc_url( $enrollments_url ); ?>" class="btn btn-glass btn-sm btn-lift">
				<span><?php esc_html_e( 'Ver todas las matrículas →', 'aura-suite' ); ?></span>
			</a>
		</div>
		<div class="aura-dt-wrapper">
			<table id="aura-aca-dash-recent-table" class="aura-table aura-aca-table table-row-hover-lift widefat display responsive nowrap" style="width:100%;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Alumno', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Curso', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Origen', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Progreso', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Estado', 'aura-suite' ); ?></th>
						<th><?php esc_html_e( 'Fecha', 'aura-suite' ); ?></th>
					</tr>
				</thead>
				<tbody></tbody>
			</table>
		</div>
	</div>

</div>
</div>
