<?php
/**
 * Reportes y Exportación — Academia LMS
 *
 * Provee los 4 tipos de reporte tabular del módulo Academia LMS con filtros,
 * exportación a CSV (UTF-8 BOM) y exportación a PDF institucional vía \Mpdf\Mpdf.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Reports {

	/**
	 * Convierte un período legible en fechas FROM / TO.
	 *
	 * @param  string $period '7d'|'30d'|'90d'|'year'|'all'|'custom'
	 * @param  string $from   Fecha inicial (Y-m-d)
	 * @param  string $to     Fecha final (Y-m-d)
	 * @return array{from:string, to:string}
	 */
	private static function period_to_dates( string $period, string $from = '', string $to = '' ): array {
		$now = current_time( 'timestamp' );

		if ( 'all' === $period ) {
			return array(
				'from' => '2000-01-01 00:00:00',
				'to'   => gmdate( 'Y-m-d 23:59:59', $now ),
			);
		}

		if ( 'custom' === $period ) {
			$clean_from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : '2000-01-01';
			$clean_to   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ? $to : gmdate( 'Y-m-d', $now );
			return array(
				'from' => $clean_from . ' 00:00:00',
				'to'   => $clean_to . ' 23:59:59',
			);
		}

		switch ( $period ) {
			case '7d':
				$start = gmdate( 'Y-m-d 00:00:00', strtotime( '-6 days', $now ) );
				break;
			case '90d':
				$start = gmdate( 'Y-m-d 00:00:00', strtotime( '-89 days', $now ) );
				break;
			case 'year':
				$start = gmdate( 'Y', $now ) . '-01-01 00:00:00';
				break;
			default: // 30d
				$start = gmdate( 'Y-m-d 00:00:00', strtotime( '-29 days', $now ) );
				break;
		}

		return array(
			'from' => $start,
			'to'   => gmdate( 'Y-m-d 23:59:59', $now ),
		);
	}

	/**
	 * Cláusula WHERE común de visibilidad CBAC, área y curso (con prefijo AND).
	 */
	private static function course_scope_where( int $area_id = 0, int $course_id = 0 ): string {
		global $wpdb;

		$clauses = array(
			'AND c.active = 1',
			'AND (' . Aura_Academy_Roles::get_visibility_where_sql( 'c' ) . ')',
		);

		if ( $area_id > 0 ) {
			$clauses[] = $wpdb->prepare( 'AND c.area_id = %d', $area_id );
		}
		if ( $course_id > 0 ) {
			$clauses[] = $wpdb->prepare( 'AND c.id = %d', $course_id );
		}

		return implode( ' ', $clauses );
	}

	/**
	 * Reporte 1: Cursos y Desempeño.
	 */
	public static function get_courses_report( array $filters = array() ): array {
		global $wpdb;

		$dates     = self::period_to_dates( (string) ( $filters['period'] ?? '30d' ), (string) ( $filters['date_from'] ?? '' ), (string) ( $filters['date_to'] ?? '' ) );
		$scope_sql = self::course_scope_where( (int) ( $filters['area_id'] ?? 0 ), (int) ( $filters['course_id'] ?? 0 ) );

		$t_courses = $wpdb->prefix . 'aura_academy_courses';
		$t_enroll  = $wpdb->prefix . 'aura_academy_enrollments';
		$t_lessons = $wpdb->prefix . 'aura_academy_lessons';
		$t_orders  = $wpdb->prefix . 'aura_academy_orders';
		$t_areas   = $wpdb->prefix . 'aura_areas';

		$has_areas = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_areas ) ) === $t_areas );
		$area_join = $has_areas ? "LEFT JOIN `{$t_areas}` a ON a.id = c.area_id" : '';
		$area_col  = $has_areas ? "COALESCE(a.name, '—') AS area" : "'—' AS area";

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT
				c.id,
				c.title AS curso,
				{$area_col},
				COALESCE(u.display_name, '—') AS instructor,
				c.access_mode AS acceso,
				c.status AS estado,
				(SELECT COUNT(*) FROM `{$t_lessons}` l WHERE l.course_id = c.id AND l.status = 'published') AS lecciones,
				COUNT(DISTINCT e.id) AS matriculas,
				SUM(CASE WHEN e.status = 'completed' THEN 1 ELSE 0 END) AS completados,
				ROUND(COALESCE(AVG(e.progress_pct), 0), 1) AS progreso_promedio,
				COALESCE((SELECT SUM(o.amount) FROM `{$t_orders}` o WHERE o.course_id = c.id AND o.status = 'paid' AND o.paid_at BETWEEN %s AND %s), 0) AS ingresos
			 FROM `{$t_courses}` c
			 {$area_join}
			 LEFT JOIN `{$wpdb->users}` u ON u.ID = c.primary_instructor_id
			 LEFT JOIN `{$t_enroll}` e ON e.course_id = c.id AND e.enrolled_at BETWEEN %s AND %s
			 WHERE 1=1 {$scope_sql}
			 GROUP BY c.id
			 ORDER BY matriculas DESC, c.id DESC",
			$dates['from'],
			$dates['to'],
			$dates['from'],
			$dates['to']
		) ) ?: array();

		$access_labels = array(
			'open'        => __( 'Abierto', 'aura-suite' ),
			'free_enroll' => __( 'Gratis (Matrícula)', 'aura-suite' ),
			'paid'        => __( 'De Pago', 'aura-suite' ),
			'approval'    => __( 'Con Aprobación', 'aura-suite' ),
		);
		$status_labels = array(
			'draft'     => __( 'Borrador', 'aura-suite' ),
			'published' => __( 'Publicado', 'aura-suite' ),
			'scheduled' => __( 'Programado', 'aura-suite' ),
			'archived'  => __( 'Archivado', 'aura-suite' ),
		);

		$total_enroll = 0;
		$total_comp   = 0;
		$total_rev    = 0.0;

		foreach ( $rows as $row ) {
			$row->acceso            = $access_labels[ $row->acceso ] ?? $row->acceso;
			$row->estado            = $status_labels[ $row->estado ] ?? $row->estado;
			$total_enroll          += (int) $row->matriculas;
			$total_comp            += (int) $row->completados;
			$total_rev             += (float) $row->ingresos;
			$row->progreso_promedio = number_format( (float) $row->progreso_promedio, 1 ) . '%';
			$row->ingresos          = number_format( (float) $row->ingresos, 2 );
		}

		return array(
			'headers' => array(
				'ID',
				__( 'Curso', 'aura-suite' ),
				__( 'Área', 'aura-suite' ),
				__( 'Instructor', 'aura-suite' ),
				__( 'Acceso', 'aura-suite' ),
				__( 'Estado', 'aura-suite' ),
				__( 'Lecciones', 'aura-suite' ),
				__( 'Matrículas', 'aura-suite' ),
				__( 'Completados', 'aura-suite' ),
				__( 'Progreso Prom.', 'aura-suite' ),
				__( 'Ingresos', 'aura-suite' ),
			),
			'rows'    => $rows,
			'totals'  => array(
				'cursos'      => count( $rows ),
				'matriculas'  => $total_enroll,
				'completados' => $total_comp,
				'ingresos'    => round( $total_rev, 2 ),
			),
		);
	}

	/**
	 * Reporte 2: Alumnos y Progreso.
	 */
	public static function get_enrollments_report( array $filters = array() ): array {
		global $wpdb;

		$dates     = self::period_to_dates( (string) ( $filters['period'] ?? '30d' ), (string) ( $filters['date_from'] ?? '' ), (string) ( $filters['date_to'] ?? '' ) );
		$scope_sql = self::course_scope_where( (int) ( $filters['area_id'] ?? 0 ), (int) ( $filters['course_id'] ?? 0 ) );

		$t_enroll  = $wpdb->prefix . 'aura_academy_enrollments';
		$t_courses = $wpdb->prefix . 'aura_academy_courses';

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT
				e.id,
				COALESCE(u.display_name, u.user_login, '—') AS alumno,
				COALESCE(u.user_email, '—') AS correo,
				c.title AS curso,
				e.source AS origen,
				e.status AS estado,
				e.progress_pct AS progreso,
				DATE_FORMAT(e.enrolled_at, '%%Y-%%m-%%d') AS fecha_matricula,
				COALESCE(DATE_FORMAT(e.completed_at, '%%Y-%%m-%%d'), '—') AS fecha_fin,
				CASE WHEN e.certificate_id IS NOT NULL AND e.certificate_id > 0 THEN 'Sí' ELSE 'No' END AS certificado
			 FROM `{$t_enroll}` e
			 INNER JOIN `{$t_courses}` c ON c.id = e.course_id
			 LEFT JOIN `{$wpdb->users}` u ON u.ID = e.user_id
			 WHERE e.enrolled_at BETWEEN %s AND %s {$scope_sql}
			 ORDER BY e.enrolled_at DESC, e.id DESC",
			$dates['from'],
			$dates['to']
		) ) ?: array();

		$status_labels = array(
			'pending'   => __( 'Pendiente', 'aura-suite' ),
			'active'    => __( 'Activa', 'aura-suite' ),
			'completed' => __( 'Completada', 'aura-suite' ),
			'expired'   => __( 'Expirada', 'aura-suite' ),
			'cancelled' => __( 'Cancelada', 'aura-suite' ),
		);

		$completed_count = 0;
		$sum_pct         = 0.0;
		$certs_count     = 0;

		foreach ( $rows as $row ) {
			if ( 'completed' === $row->estado ) {
				$completed_count++;
			}
			if ( 'Sí' === $row->certificado ) {
				$certs_count++;
			}
			$sum_pct      += (float) $row->progreso;
			$row->estado   = $status_labels[ $row->estado ] ?? $row->estado;
			$row->progreso = number_format( (float) $row->progreso, 1 ) . '%';
		}

		$avg_pct = count( $rows ) > 0 ? round( $sum_pct / count( $rows ), 1 ) : 0.0;

		return array(
			'headers' => array(
				'ID',
				__( 'Alumno', 'aura-suite' ),
				__( 'Correo', 'aura-suite' ),
				__( 'Curso', 'aura-suite' ),
				__( 'Origen', 'aura-suite' ),
				__( 'Estado', 'aura-suite' ),
				__( 'Progreso', 'aura-suite' ),
				__( 'Fecha Matrícula', 'aura-suite' ),
				__( 'Finalizado', 'aura-suite' ),
				__( 'Certificado', 'aura-suite' ),
			),
			'rows'    => $rows,
			'totals'  => array(
				'matriculas'       => count( $rows ),
				'completadas'      => $completed_count,
				'certificados'     => $certs_count,
				'progreso_promedio'=> $avg_pct,
			),
		);
	}

	/**
	 * Reporte 3: Ingresos y Órdenes Offline.
	 */
	public static function get_revenue_report( array $filters = array() ): array {
		global $wpdb;

		$dates     = self::period_to_dates( (string) ( $filters['period'] ?? '30d' ), (string) ( $filters['date_from'] ?? '' ), (string) ( $filters['date_to'] ?? '' ) );
		$scope_sql = self::course_scope_where( (int) ( $filters['area_id'] ?? 0 ), (int) ( $filters['course_id'] ?? 0 ) );

		$t_orders  = $wpdb->prefix . 'aura_academy_orders';
		$t_courses = $wpdb->prefix . 'aura_academy_courses';

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT
				o.id,
				COALESCE(u.display_name, u.user_login, '—') AS alumno,
				c.title AS curso,
				o.payment_method AS metodo,
				o.status AS estado,
				o.amount AS monto,
				o.discount_amount AS descuento,
				COALESCE(o.coupon_code, '—') AS cupon,
				COALESCE(o.reference, '—') AS referencia,
				DATE_FORMAT(o.created_at, '%%Y-%%m-%%d') AS fecha_creacion,
				COALESCE(DATE_FORMAT(o.paid_at, '%%Y-%%m-%%d'), '—') AS fecha_pago
			 FROM `{$t_orders}` o
			 INNER JOIN `{$t_courses}` c ON c.id = o.course_id
			 LEFT JOIN `{$wpdb->users}` u ON u.ID = o.user_id
			 WHERE o.created_at BETWEEN %s AND %s {$scope_sql}
			 ORDER BY o.id DESC",
			$dates['from'],
			$dates['to']
		) ) ?: array();

		$status_labels = array(
			'pending'   => __( 'Pendiente', 'aura-suite' ),
			'paid'      => __( 'Pagada', 'aura-suite' ),
			'cancelled' => __( 'Cancelada', 'aura-suite' ),
			'refunded'  => __( 'Reembolsada', 'aura-suite' ),
		);

		$paid_total    = 0.0;
		$pending_total = 0.0;
		$discount_sum  = 0.0;

		foreach ( $rows as $row ) {
			$amt           = (float) $row->monto;
			$discount_sum += (float) $row->descuento;
			if ( 'paid' === $row->estado ) {
				$paid_total += $amt;
			} elseif ( 'pending' === $row->estado ) {
				$pending_total += $amt;
			}
			$row->estado    = $status_labels[ $row->estado ] ?? $row->estado;
			$row->monto     = number_format( $amt, 2 );
			$row->descuento = number_format( (float) $row->descuento, 2 );
		}

		return array(
			'headers' => array(
				'ID',
				__( 'Alumno', 'aura-suite' ),
				__( 'Curso', 'aura-suite' ),
				__( 'Método', 'aura-suite' ),
				__( 'Estado', 'aura-suite' ),
				__( 'Monto', 'aura-suite' ),
				__( 'Descuento', 'aura-suite' ),
				__( 'Cupón', 'aura-suite' ),
				__( 'Referencia', 'aura-suite' ),
				__( 'Fecha Orden', 'aura-suite' ),
				__( 'Fecha Pago', 'aura-suite' ),
			),
			'rows'    => $rows,
			'totals'  => array(
				'ordenes'          => count( $rows ),
				'recaudado_pagado' => round( $paid_total, 2 ),
				'pendiente_cobro'  => round( $pending_total, 2 ),
				'descuentos'       => round( $discount_sum, 2 ),
			),
		);
	}

	/**
	 * Reporte 4: Resultados de Evaluaciones (Quizzes y Tareas).
	 */
	public static function get_evaluations_report( array $filters = array() ): array {
		global $wpdb;

		$dates     = self::period_to_dates( (string) ( $filters['period'] ?? '30d' ), (string) ( $filters['date_from'] ?? '' ), (string) ( $filters['date_to'] ?? '' ) );
		$scope_sql = self::course_scope_where( (int) ( $filters['area_id'] ?? 0 ), (int) ( $filters['course_id'] ?? 0 ) );

		$t_att     = $wpdb->prefix . 'aura_academy_quiz_attempts';
		$t_quizzes = $wpdb->prefix . 'aura_academy_quizzes';
		$t_sub     = $wpdb->prefix . 'aura_academy_submissions';
		$t_lessons = $wpdb->prefix . 'aura_academy_lessons';
		$t_courses = $wpdb->prefix . 'aura_academy_courses';

		$quiz_rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT
				CONCAT('Q-', a.id) AS ref_id,
				'Quiz' AS tipo,
				COALESCE(u.display_name, u.user_login, '—') AS alumno,
				c.title AS curso,
				q.title AS evaluacion,
				CONCAT(FORMAT(a.percentage, 1), '%%') AS puntaje,
				CASE
					WHEN a.status = 'pending_review' THEN 'Pendiente revisión'
					WHEN a.is_passed = 1 THEN 'Aprobado'
					ELSE 'No aprobado'
				END AS resultado,
				DATE_FORMAT(a.started_at, '%%Y-%%m-%%d %%H:%%i') AS fecha
			 FROM `{$t_att}` a
			 INNER JOIN `{$t_quizzes}` q ON q.id = a.quiz_id
			 INNER JOIN `{$t_courses}` c ON c.id = q.course_id
			 LEFT JOIN `{$wpdb->users}` u ON u.ID = a.user_id
			 WHERE a.started_at BETWEEN %s AND %s {$scope_sql}
			 ORDER BY a.id DESC",
			$dates['from'],
			$dates['to']
		) ) ?: array();

		$sub_rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT
				CONCAT('T-', s.id) AS ref_id,
				'Tarea' AS tipo,
				COALESCE(u.display_name, u.user_login, '—') AS alumno,
				c.title AS curso,
				l.title AS evaluacion,
				CASE
					WHEN s.score IS NOT NULL THEN CONCAT(FORMAT(s.score, 1), ' / ', FORMAT(s.max_score, 1))
					ELSE '—'
				END AS puntaje,
				CASE s.status
					WHEN 'passed' THEN 'Aprobada'
					WHEN 'failed' THEN 'No aprobada'
					WHEN 'retry' THEN 'Reintento'
					ELSE 'Pendiente revisión'
				END AS resultado,
				DATE_FORMAT(s.submitted_at, '%%Y-%%m-%%d %%H:%%i') AS fecha
			 FROM `{$t_sub}` s
			 INNER JOIN `{$t_lessons}` l ON l.id = s.lesson_id
			 INNER JOIN `{$t_courses}` c ON c.id = l.course_id
			 LEFT JOIN `{$wpdb->users}` u ON u.ID = s.user_id
			 WHERE s.submitted_at BETWEEN %s AND %s {$scope_sql}
			 ORDER BY s.id DESC",
			$dates['from'],
			$dates['to']
		) ) ?: array();

		$rows = array_merge( $quiz_rows, $sub_rows );
		usort( $rows, fn( $a, $b ) => strcmp( (string) $b->fecha, (string) $a->fecha ) );

		$pending = 0;
		$passed  = 0;
		foreach ( $rows as $row ) {
			if ( 'Pendiente revisión' === $row->resultado ) {
				$pending++;
			} elseif ( in_array( $row->resultado, array( 'Aprobado', 'Aprobada' ), true ) ) {
				$passed++;
			}
		}

		return array(
			'headers' => array(
				'Ref.',
				__( 'Tipo', 'aura-suite' ),
				__( 'Alumno', 'aura-suite' ),
				__( 'Curso', 'aura-suite' ),
				__( 'Evaluación / Tarea', 'aura-suite' ),
				__( 'Puntaje', 'aura-suite' ),
				__( 'Resultado', 'aura-suite' ),
				__( 'Fecha', 'aura-suite' ),
			),
			'rows'    => $rows,
			'totals'  => array(
				'evaluaciones'       => count( $rows ),
				'quizzes'            => count( $quiz_rows ),
				'tareas'             => count( $sub_rows ),
				'aprobadas'          => $passed,
				'pendientes_revision'=> $pending,
			),
		);
	}

	/**
	 * Envía una exportación CSV UTF-8 BOM al navegador y finaliza la ejecución.
	 */
	public static function export_csv( array $data, string $filename ): void {
		$headers        = $data['headers'] ?? array();
		$rows           = $data['rows'] ?? array();
		$clean_filename = sanitize_file_name( $filename ) . '.csv';

		if ( ob_get_level() ) {
			ob_end_clean();
		}

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $clean_filename . '"' );
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$output = fopen( 'php://output', 'w' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputs
		fputs( $output, "\xEF\xBB\xBF" );

		if ( ! empty( $headers ) ) {
			fputcsv( $output, $headers, ',', '"', '\\' );
		}

		foreach ( $rows as $row ) {
			fputcsv( $output, array_values( (array) $row ), ',', '"', '\\' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $output );
		exit;
	}

	/**
	 * Envía un reporte PDF institucional generado con \Mpdf\Mpdf y finaliza.
	 */
	public static function export_pdf( array $data, string $title, string $subtitle = '' ): void {
		if ( ! class_exists( '\Mpdf\Mpdf' ) ) {
			wp_die( esc_html__( 'La librería mPDF no está disponible.', 'aura-suite' ), 500 );
		}

		$headers = $data['headers'] ?? array();
		$rows    = $data['rows'] ?? array();
		$totals  = $data['totals'] ?? array();
		$org     = get_option( 'blogname', 'AURA Business Suite' );
		$date    = current_time( 'd/m/Y H:i' );

		ob_start();
		?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
	body      { font-family: Arial, sans-serif; font-size: 9px; color: #1d2327; margin: 0; }
	.header   { background: #312e81; color: #fff; padding: 10px 12px 8px; margin-bottom: 10px; }
	.header h1 { margin: 0 0 2px; font-size: 14px; font-weight: 700; }
	.header p  { margin: 0; font-size: 9px; opacity: .85; }
	.subtitle  { font-size: 9px; color: #50575e; margin: 0 0 8px 12px; }
	table     { width: 100%; border-collapse: collapse; margin: 0 0 10px; }
	th        { background: #4f46e5; color: #fff; padding: 5px 6px; font-size: 9px; font-weight: 600; text-align: left; }
	td        { padding: 4px 6px; border-bottom: 1px solid #e8eaf0; font-size: 8.5px; }
	tr:nth-child(even) td { background: #f8fafc; }
	.totals   { margin: 0 0 0 auto; background: #f8fafc; border: 1px solid #dde0e4; border-radius: 3px; padding: 6px 10px; font-size: 9px; width: auto; display: inline-block; }
	.totals strong { font-size: 10px; }
	.footer   { font-size: 8px; color: #64748b; text-align: right; margin-top: 8px; }
</style>
</head>
<body>
<div class="header">
	<h1><?php echo esc_html( $org ); ?> — <?php echo esc_html( $title ); ?></h1>
	<p><?php esc_html_e( 'Generado:', 'aura-suite' ); ?> <?php echo esc_html( $date ); ?></p>
</div>
<?php if ( $subtitle ) : ?>
<p class="subtitle"><?php echo esc_html( $subtitle ); ?></p>
<?php endif; ?>
<table>
	<thead>
		<tr>
			<?php foreach ( $headers as $h ) : ?>
			<th><?php echo esc_html( $h ); ?></th>
			<?php endforeach; ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $rows as $row ) : ?>
		<tr>
			<?php foreach ( array_values( (array) $row ) as $v ) : ?>
			<td><?php echo esc_html( (string) $v ); ?></td>
			<?php endforeach; ?>
		</tr>
		<?php endforeach; ?>
		<?php if ( empty( $rows ) ) : ?>
		<tr><td colspan="<?php echo esc_attr( max( 1, count( $headers ) ) ); ?>" style="text-align:center;padding:12px;color:#64748b;">
			<?php esc_html_e( 'Sin registros para los filtros aplicados.', 'aura-suite' ); ?>
		</td></tr>
		<?php endif; ?>
	</tbody>
</table>
<?php if ( ! empty( $totals ) ) : ?>
<div class="totals">
	<?php foreach ( $totals as $key => $val ) : ?>
	<div><strong><?php echo esc_html( ucfirst( str_replace( '_', ' ', $key ) ) ); ?>:</strong> <?php echo esc_html( is_float( $val ) ? number_format( $val, 2 ) : number_format( (float) $val ) ); ?></div>
	<?php endforeach; ?>
</div>
<?php endif; ?>
<div class="footer"><?php echo esc_html( $org ); ?> · Academia LMS · AURA Business Suite</div>
</body>
</html>
		<?php
		$html     = ob_get_clean();
		$filename = sanitize_file_name( $title ) . '-' . gmdate( 'Y-m-d' ) . '.pdf';

		try {
			$mpdf = new \Mpdf\Mpdf( array(
				'format'        => 'A4',
				'orientation'   => 'L',
				'margin_top'    => 5,
				'margin_left'   => 8,
				'margin_right'  => 8,
				'margin_bottom' => 8,
			) );
			$mpdf->SetTitle( $title );
			$mpdf->WriteHTML( $html );
			$mpdf->Output( $filename, 'D' );
		} catch ( \Exception $e ) {
			wp_die( esc_html( $e->getMessage() ), 500 );
		}

		exit;
	}
}
