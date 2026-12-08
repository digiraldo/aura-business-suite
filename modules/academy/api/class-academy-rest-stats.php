<?php
/**
 * REST API — Dashboard KPIs, Gráficas Chart.js, Reportes CSV/PDF y Auditoría
 *
 * Endpoints bajo `/aura/v1/academy/`:
 *  - GET  /academy/stats
 *  - GET  /academy/stats/chart
 *  - GET  /academy/reports
 *  - POST /academy/reports/export-csv
 *  - POST /academy/reports/export-pdf
 *  - GET  /academy/audit
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy\API
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Rest_Stats {

	const NS = 'aura/v1';

	/**
	 * Registra el hook de REST API.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registra las rutas de analítica, reportes y auditoría.
	 */
	public static function register_routes(): void {
		$ns = self::NS;

		register_rest_route( $ns, '/academy/stats', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_stats' ),
			'permission_callback' => array( __CLASS__, 'can_view' ),
		) );

		register_rest_route( $ns, '/academy/stats/chart', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_chart' ),
			'permission_callback' => array( __CLASS__, 'can_view' ),
		) );

		register_rest_route( $ns, '/academy/reports', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_report_preview' ),
			'permission_callback' => array( __CLASS__, 'can_reports' ),
		) );

		register_rest_route( $ns, '/academy/reports/export-csv', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'export_csv' ),
			'permission_callback' => array( __CLASS__, 'can_reports' ),
		) );

		register_rest_route( $ns, '/academy/reports/export-pdf', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'export_pdf' ),
			'permission_callback' => array( __CLASS__, 'can_reports' ),
		) );

		register_rest_route( $ns, '/academy/audit', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_audit' ),
			'permission_callback' => array( __CLASS__, 'can_audit' ),
		) );
	}

	// ─────────────────────────────────────────────────────────────
	// PERMISSION CALLBACKS
	// ─────────────────────────────────────────────────────────────

	public static function can_view(): bool {
		return Aura_Academy_Roles::can_view();
	}

	public static function can_reports(): bool {
		return Aura_Academy_Roles::can_reports();
	}

	public static function can_audit(): bool {
		return Aura_Academy_Roles::can_settings();
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: KPIs Y GRÁFICAS DASHBOARD
	// ─────────────────────────────────────────────────────────────

	public static function get_stats( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$period  = sanitize_key( (string) ( $request->get_param( 'period' ) ?: '30d' ) );
		$area_id = absint( $request->get_param( 'area_id' ) );
		$range   = self::period_range( $period );

		$p         = $wpdb->prefix;
		$t_courses = $p . 'aura_academy_courses';
		$t_enroll  = $p . 'aura_academy_enrollments';
		$t_orders  = $p . 'aura_academy_orders';
		$t_sub     = $p . 'aura_academy_submissions';
		$t_att     = $p . 'aura_academy_quiz_attempts';
		$t_quizzes = $p . 'aura_academy_quizzes';
		$t_lessons = $p . 'aura_academy_lessons';
		$t_qna     = $p . 'aura_academy_qna';

		$scope_sql = self::course_scope_sql( $area_id );

		$courses_published = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM `{$t_courses}` c WHERE c.status = 'published' {$scope_sql}"
		);

		$active_enrollments = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM `{$t_enroll}` e
			 INNER JOIN `{$t_courses}` c ON c.id = e.course_id
			 WHERE e.status IN ('active','completed') AND e.enrolled_at BETWEEN %s AND %s {$scope_sql}",
			$range['from'],
			$range['to']
		) );

		$avg_progress = (float) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(AVG(e.progress_pct), 0) FROM `{$t_enroll}` e
			 INNER JOIN `{$t_courses}` c ON c.id = e.course_id
			 WHERE e.status IN ('active','completed') AND e.enrolled_at BETWEEN %s AND %s {$scope_sql}",
			$range['from'],
			$range['to']
		) );

		$certificates_issued = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM `{$t_enroll}` e
			 INNER JOIN `{$t_courses}` c ON c.id = e.course_id
			 WHERE e.certificate_id IS NOT NULL AND e.certificate_id > 0 AND e.completed_at BETWEEN %s AND %s {$scope_sql}",
			$range['from'],
			$range['to']
		) );

		$revenue_period = (float) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(o.amount), 0) FROM `{$t_orders}` o
			 INNER JOIN `{$t_courses}` c ON c.id = o.course_id
			 WHERE o.status = 'paid' AND o.paid_at BETWEEN %s AND %s {$scope_sql}",
			$range['from'],
			$range['to']
		) );

		$pending_orders = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM `{$t_orders}` o
			 INNER JOIN `{$t_courses}` c ON c.id = o.course_id
			 WHERE o.status = 'pending' {$scope_sql}"
		);

		$pending_subs = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM `{$t_sub}` s
			 INNER JOIN `{$t_lessons}` l ON l.id = s.lesson_id
			 INNER JOIN `{$t_courses}` c ON c.id = l.course_id
			 WHERE s.status = 'submitted' {$scope_sql}"
		);

		$pending_att = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM `{$t_att}` a
			 INNER JOIN `{$t_quizzes}` q ON q.id = a.quiz_id
			 INNER JOIN `{$t_courses}` c ON c.id = q.course_id
			 WHERE a.status = 'pending_review' {$scope_sql}"
		);

		$unresolved_qna = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM `{$t_qna}` q
			 INNER JOIN `{$t_courses}` c ON c.id = q.course_id
			 WHERE q.parent_id = 0 AND q.is_resolved = 0 {$scope_sql}"
		);

		$recent = $wpdb->get_results(
			"SELECT e.id, e.source, e.status, e.progress_pct, e.enrolled_at,
					c.title AS course_title,
					COALESCE(u.display_name, u.user_login, '—') AS user_name
			 FROM `{$t_enroll}` e
			 INNER JOIN `{$t_courses}` c ON c.id = e.course_id
			 LEFT JOIN `{$wpdb->users}` u ON u.ID = e.user_id
			 WHERE 1=1 {$scope_sql}
			 ORDER BY e.id DESC
			 LIMIT 15"
		) ?: array();

		return new WP_REST_Response( array(
			'kpis'               => array(
				'courses_published'   => $courses_published,
				'active_enrollments'  => $active_enrollments,
				'completion_rate'     => round( $avg_progress, 1 ),
				'certificates_issued' => $certificates_issued,
				'revenue_period'      => round( $revenue_period, 2 ),
				'pending_orders'      => $pending_orders,
				'pending_grading'     => $pending_subs + $pending_att,
				'unresolved_qna'      => $unresolved_qna,
				'currency'            => sanitize_text_field( (string) get_option( 'aura_academy_default_currency', get_option( 'aura_currency', 'USD' ) ) ),
			),
			'recent_enrollments' => $recent,
			'updated_at'         => current_time( 'H:i:s' ),
		), 200 );
	}

	public static function get_chart( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$type    = sanitize_key( (string) ( $request->get_param( 'type' ) ?: 'enrollments-status' ) );
		$period  = sanitize_key( (string) ( $request->get_param( 'period' ) ?: '30d' ) );
		$area_id = absint( $request->get_param( 'area_id' ) );
		$range   = self::period_range( $period );

		$p         = $wpdb->prefix;
		$t_courses = $p . 'aura_academy_courses';
		$t_enroll  = $p . 'aura_academy_enrollments';
		$t_orders  = $p . 'aura_academy_orders';
		$scope_sql = self::course_scope_sql( $area_id );

		switch ( $type ) {
			case 'trend':
				$enr_rows = $wpdb->get_results( $wpdb->prepare(
					"SELECT DATE(e.enrolled_at) AS d, COUNT(*) AS cnt
					 FROM `{$t_enroll}` e
					 INNER JOIN `{$t_courses}` c ON c.id = e.course_id
					 WHERE e.enrolled_at BETWEEN %s AND %s {$scope_sql}
					 GROUP BY DATE(e.enrolled_at)
					 ORDER BY d ASC",
					$range['from'],
					$range['to']
				) ) ?: array();

				$comp_rows = $wpdb->get_results( $wpdb->prepare(
					"SELECT DATE(e.completed_at) AS d, COUNT(*) AS cnt
					 FROM `{$t_enroll}` e
					 INNER JOIN `{$t_courses}` c ON c.id = e.course_id
					 WHERE e.status = 'completed' AND e.completed_at BETWEEN %s AND %s {$scope_sql}
					 GROUP BY DATE(e.completed_at)
					 ORDER BY d ASC",
					$range['from'],
					$range['to']
				) ) ?: array();

				$enr_map  = array();
				$comp_map = array();
				foreach ( $enr_rows as $r ) {
					$enr_map[ $r->d ] = (int) $r->cnt;
				}
				foreach ( $comp_rows as $r ) {
					$comp_map[ $r->d ] = (int) $r->cnt;
				}
				$labels = array_values( array_unique( array_merge( array_keys( $enr_map ), array_keys( $comp_map ) ) ) );
				sort( $labels );

				return new WP_REST_Response( array(
					'labels'   => $labels,
					'datasets' => array(
						array(
							'label'           => __( 'Matrículas', 'aura-suite' ),
							'data'            => array_map( fn( $d ) => $enr_map[ $d ] ?? 0, $labels ),
							'borderColor'     => '#6366f1',
							'backgroundColor' => 'rgba(99, 102, 241, 0.16)',
							'tension'         => 0.35,
							'fill'            => true,
						),
						array(
							'label'           => __( 'Completados', 'aura-suite' ),
							'data'            => array_map( fn( $d ) => $comp_map[ $d ] ?? 0, $labels ),
							'borderColor'     => '#10b981',
							'backgroundColor' => 'rgba(16, 185, 129, 0.14)',
							'tension'         => 0.35,
							'fill'            => true,
						),
					),
				), 200 );

			case 'top-courses':
				$rows = $wpdb->get_results(
					"SELECT c.title, COUNT(e.id) AS cnt
					 FROM `{$t_courses}` c
					 LEFT JOIN `{$t_enroll}` e ON e.course_id = c.id AND e.status IN ('active','completed')
					 WHERE 1=1 {$scope_sql}
					 GROUP BY c.id
					 ORDER BY cnt DESC, c.id DESC
					 LIMIT 7"
				) ?: array();

				return new WP_REST_Response( array(
					'labels'   => array_map(
						fn( $r ) => function_exists( 'mb_strimwidth' )
							? mb_strimwidth( (string) $r->title, 0, 28, '…', 'UTF-8' )
							: substr( (string) $r->title, 0, 28 ),
						$rows
					),
					'datasets' => array(
						array(
							'label'           => __( 'Alumnos', 'aura-suite' ),
							'data'            => array_map( fn( $r ) => (int) $r->cnt, $rows ),
							'backgroundColor' => '#6366f1',
							'borderRadius'    => 6,
						),
					),
				), 200 );

			case 'revenue':
				$rows = $wpdb->get_results( $wpdb->prepare(
					"SELECT DATE(o.paid_at) AS d, COALESCE(SUM(o.amount), 0) AS total
					 FROM `{$t_orders}` o
					 INNER JOIN `{$t_courses}` c ON c.id = o.course_id
					 WHERE o.status = 'paid' AND o.paid_at BETWEEN %s AND %s {$scope_sql}
					 GROUP BY DATE(o.paid_at)
					 ORDER BY d ASC",
					$range['from'],
					$range['to']
				) ) ?: array();

				return new WP_REST_Response( array(
					'labels'   => array_map( fn( $r ) => (string) $r->d, $rows ),
					'datasets' => array(
						array(
							'label'           => __( 'Ingresos', 'aura-suite' ),
							'data'            => array_map( fn( $r ) => round( (float) $r->total, 2 ), $rows ),
							'backgroundColor' => 'rgba(16, 185, 129, 0.75)',
							'borderColor'     => '#10b981',
							'borderRadius'    => 6,
						),
					),
				), 200 );

			default: // enrollments-status
				$rows = $wpdb->get_results(
					"SELECT e.status, COUNT(*) AS cnt
					 FROM `{$t_enroll}` e
					 INNER JOIN `{$t_courses}` c ON c.id = e.course_id
					 WHERE 1=1 {$scope_sql}
					 GROUP BY e.status"
				) ?: array();

				$map = array();
				foreach ( $rows as $r ) {
					$map[ $r->status ] = (int) $r->cnt;
				}

				return new WP_REST_Response( array(
					'labels'   => array(
						__( 'Activas', 'aura-suite' ),
						__( 'Completadas', 'aura-suite' ),
						__( 'Pendientes', 'aura-suite' ),
						__( 'Expiradas', 'aura-suite' ),
						__( 'Canceladas', 'aura-suite' ),
					),
					'datasets' => array(
						array(
							'data'            => array(
								$map['active'] ?? 0,
								$map['completed'] ?? 0,
								$map['pending'] ?? 0,
								$map['expired'] ?? 0,
								$map['cancelled'] ?? 0,
							),
							'backgroundColor' => array( '#6366f1', '#10b981', '#f59e0b', '#94a3b8', '#ef4444' ),
						),
					),
				), 200 );
		}
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: REPORTES Y AUDITORÍA
	// ─────────────────────────────────────────────────────────────

	public static function get_report_preview( WP_REST_Request $request ): WP_REST_Response {
		$type    = sanitize_key( (string) ( $request->get_param( 'type' ) ?: 'courses' ) );
		$filters = self::extract_report_filters( $request );
		$data    = self::resolve_report_data( $type, $filters );

		return new WP_REST_Response( $data, 200 );
	}

	public static function export_csv( WP_REST_Request $request ): void {
		$params  = $request->get_json_params() ?: $request->get_body_params();
		$type    = sanitize_key( (string) ( $params['type'] ?? $request->get_param( 'type' ) ?? 'courses' ) );
		$filters = self::extract_report_filters( $request, $params );
		$data    = self::resolve_report_data( $type, $filters );

		Aura_Academy_Reports::export_csv( $data, 'academia-reporte-' . $type . '-' . gmdate( 'Y-m-d' ) );
	}

	public static function export_pdf( WP_REST_Request $request ): void {
		$params  = $request->get_json_params() ?: $request->get_body_params();
		$type    = sanitize_key( (string) ( $params['type'] ?? $request->get_param( 'type' ) ?? 'courses' ) );
		$filters = self::extract_report_filters( $request, $params );
		$data    = self::resolve_report_data( $type, $filters );

		$titles = array(
			'courses'     => __( 'Reporte de Cursos y Desempeño', 'aura-suite' ),
			'enrollments' => __( 'Reporte de Alumnos y Progreso', 'aura-suite' ),
			'revenue'     => __( 'Reporte de Ingresos y Órdenes', 'aura-suite' ),
			'evaluations' => __( 'Reporte de Evaluaciones (Quizzes y Tareas)', 'aura-suite' ),
		);

		Aura_Academy_Reports::export_pdf(
			$data,
			$titles[ $type ] ?? __( 'Reporte Academia LMS', 'aura-suite' ),
			sprintf( __( 'Período: %s', 'aura-suite' ), strtoupper( (string) $filters['period'] ) )
		);
	}

	public static function get_audit( WP_REST_Request $request ): WP_REST_Response {
		$filters = array(
			'page'        => max( 1, absint( $request->get_param( 'page' ) ?: 1 ) ),
			'per_page'    => min( 100, max( 10, absint( $request->get_param( 'per_page' ) ?: 25 ) ) ),
			'operation'   => sanitize_key( (string) $request->get_param( 'operation' ) ),
			'entity_type' => sanitize_key( (string) $request->get_param( 'entity_type' ) ),
			'user_id'     => absint( $request->get_param( 'user_id' ) ),
			'search'      => sanitize_text_field( (string) $request->get_param( 'search' ) ),
		);

		return new WP_REST_Response( Aura_Academy_Audit::get_logs( $filters ), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// HELPERS PRIVADOS
	// ─────────────────────────────────────────────────────────────

	private static function period_range( string $period ): array {
		$now = current_time( 'timestamp' );
		$to  = gmdate( 'Y-m-d 23:59:59', $now );

		switch ( $period ) {
			case 'all':
				$from = '2000-01-01 00:00:00';
				break;
			case '7d':
				$from = gmdate( 'Y-m-d 00:00:00', strtotime( '-6 days', $now ) );
				break;
			case '90d':
				$from = gmdate( 'Y-m-d 00:00:00', strtotime( '-89 days', $now ) );
				break;
			case 'year':
				$from = gmdate( 'Y', $now ) . '-01-01 00:00:00';
				break;
			default:
				$from = gmdate( 'Y-m-d 00:00:00', strtotime( '-29 days', $now ) );
				break;
		}

		return array( 'from' => $from, 'to' => $to );
	}

	private static function course_scope_sql( int $area_id = 0 ): string {
		global $wpdb;
		$sql = 'AND c.active = 1 AND (' . Aura_Academy_Roles::get_visibility_where_sql( 'c' ) . ')';
		if ( $area_id > 0 ) {
			$sql .= $wpdb->prepare( ' AND c.area_id = %d', $area_id );
		}
		return $sql;
	}

	private static function extract_report_filters( WP_REST_Request $request, array $params = array() ): array {
		return array(
			'period'    => sanitize_key( (string) ( $params['period'] ?? $request->get_param( 'period' ) ?? '30d' ) ),
			'date_from' => sanitize_text_field( (string) ( $params['date_from'] ?? $request->get_param( 'date_from' ) ?? '' ) ),
			'date_to'   => sanitize_text_field( (string) ( $params['date_to'] ?? $request->get_param( 'date_to' ) ?? '' ) ),
			'course_id' => absint( $params['course_id'] ?? $request->get_param( 'course_id' ) ?? 0 ),
			'area_id'   => absint( $params['area_id'] ?? $request->get_param( 'area_id' ) ?? 0 ),
		);
	}

	private static function resolve_report_data( string $type, array $filters ): array {
		switch ( $type ) {
			case 'enrollments':
				return Aura_Academy_Reports::get_enrollments_report( $filters );
			case 'revenue':
				return Aura_Academy_Reports::get_revenue_report( $filters );
			case 'evaluations':
				return Aura_Academy_Reports::get_evaluations_report( $filters );
			default:
				return Aura_Academy_Reports::get_courses_report( $filters );
		}
	}
}
