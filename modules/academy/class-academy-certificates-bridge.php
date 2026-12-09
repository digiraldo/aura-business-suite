<?php
/**
 * Puente de Integración: Academia LMS ↔ Módulo Certificados AURA
 *
 * Escucha `aura_academy_course_completed`. Si el curso tiene
 * `certificate_template_id` (o existe plantilla global/predeterminada),
 * emite el certificado oficial en `wp_aura_certificates` usando
 * `Aura_Certificates_Issuer` (QR vía `Aura_DocVerify_QRCode` y PDF mPDF)
 * y persiste el `certificate_id` en `wp_aura_academy_enrollments`.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Certificates_Bridge {

	const OPT_AUTO_ISSUE       = 'aura_academy_auto_issue_certificate';
	const OPT_DEFAULT_TEMPLATE = 'aura_academy_default_certificate_template_id';

	/**
	 * Registra los hooks del puente con Certificados.
	 */
	public static function init(): void {
		add_action( 'aura_academy_course_completed', array( __CLASS__, 'on_course_completed' ), 10, 3 );
	}

	/**
	 * Verifica si el motor de Certificados está disponible y con tablas creadas.
	 */
	public static function is_certificates_active(): bool {
		global $wpdb;

		if ( ! class_exists( 'Aura_Certificates_Issuer' ) || ! class_exists( 'Aura_Certificates_Templates' ) ) {
			return false;
		}

		$t_certs = $wpdb->prefix . 'aura_certificates';
		$t_tpls  = $wpdb->prefix . 'aura_certificate_templates';

		return ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_certs ) ) === $t_certs )
			&& ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_tpls ) ) === $t_tpls );
	}

	/**
	 * Listener del evento `aura_academy_course_completed`.
	 *
	 * @param int $enrollment_id ID de la matrícula en wp_aura_academy_enrollments.
	 * @param int $course_id     ID del curso.
	 * @param int $user_id       ID del usuario WordPress.
	 */
	public static function on_course_completed( int $enrollment_id, int $course_id, int $user_id ): void {
		if ( ! get_option( self::OPT_AUTO_ISSUE, true ) ) {
			return;
		}

		self::issue_for_enrollment( $enrollment_id );
	}

	/**
	 * Emite (o recupera si ya existe) el certificado oficial para una matrícula completada.
	 *
	 * @param  int $enrollment_id ID de matrícula LMS.
	 * @param  int $template_id   ID de plantilla opcional (0 = curso -> ajuste LMS -> default Certificados).
	 * @return array|WP_Error
	 */
	public static function issue_for_enrollment( int $enrollment_id, int $template_id = 0 ) {
		global $wpdb;

		if ( ! self::is_certificates_active() ) {
			return new WP_Error( 'certificates_unavailable', __( 'El módulo de Certificados no está disponible.', 'aura-suite' ) );
		}

		$enrollment = Aura_Academy_Enrollments::get( $enrollment_id );
		if ( ! $enrollment ) {
			return new WP_Error( 'enrollment_not_found', __( 'Matrícula no encontrada.', 'aura-suite' ) );
		}

		$t_certs  = $wpdb->prefix . 'aura_certificates';
		$t_enroll = $wpdb->prefix . 'aura_academy_enrollments';

		// Si ya tiene un certificado activo emitido, retornarlo sin duplicar.
		if ( ! empty( $enrollment->certificate_id ) ) {
			$existing = $wpdb->get_row( $wpdb->prepare(
				"SELECT id, folio, pdf_path, verify_url FROM `{$t_certs}` WHERE id = %d AND status = 'active' LIMIT 1",
				(int) $enrollment->certificate_id
			) );
			if ( $existing ) {
				return array(
					'certificate_id' => (int) $existing->id,
					'folio'          => (string) $existing->folio,
					'pdf_path'       => (string) $existing->pdf_path,
					'verify_url'     => (string) $existing->verify_url,
					'already_issued' => true,
				);
			}
		}

		$course = Aura_Academy_Courses::get( (int) $enrollment->course_id, false );
		if ( ! $course ) {
			return new WP_Error( 'course_not_found', __( 'Curso no encontrado.', 'aura-suite' ) );
		}

		$user = get_userdata( (int) $enrollment->user_id );
		if ( ! $user ) {
			return new WP_Error( 'user_not_found', __( 'Usuario no encontrado.', 'aura-suite' ) );
		}

		$resolved_tpl = self::resolve_template_id( $course, $template_id );
		if ( $resolved_tpl <= 0 ) {
			$default_tpl = Aura_Certificates_Templates::get_default_template();
			if ( ! $default_tpl ) {
				Aura_Academy_Audit::log( 'certificate_issue_skipped', 'enrollment', $enrollment_id, array(
					'reason' => 'no_template_configured',
				) );
				return new WP_Error( 'no_template', __( 'No hay plantilla de certificado configurada para este curso ni plantilla predeterminada.', 'aura-suite' ) );
			}
			$resolved_tpl = (int) $default_tpl->id;
		}

		$recipient_name = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
		if ( '' === $recipient_name ) {
			$recipient_name = $user->display_name ?: $user->user_login;
		}

		$hours_label = self::calculate_course_hours_label( (int) $course->id );
		$grade_label = self::calculate_enrollment_grade_label( $enrollment_id );
		$doc_id      = self::resolve_user_document_id( (int) $user->ID, (int) ( $enrollment->student_id ?? 0 ) );

		$default_city = class_exists( 'Aura_Certificates_Settings' )
			? sanitize_text_field( (string) Aura_Certificates_Settings::get( 'default_city', '' ) )
			: '';

		$payload = array(
			'recipient_type'       => 'wp_user',
			'recipient_type_label' => __( 'Estudiante', 'aura-suite' ),
			'wp_user_id'           => (int) $user->ID,
			'student_id'           => ! empty( $enrollment->student_id ) ? (int) $enrollment->student_id : 0,
			'enrollment_id'        => $enrollment_id,
			'recipient_name'       => $recipient_name,
			'recipient_email'      => (string) $user->user_email,
			'recipient_document'   => $doc_id,
			'course_name'          => (string) $course->title,
			'program_name'         => (string) ( $course->area_name ?: ( $course->category_name ?: __( 'Academia LMS', 'aura-suite' ) ) ),
			'instructor_name'      => (string) ( $course->instructor_name ?: '' ),
			'category'             => (string) ( $course->category_name ?: __( 'Curso en Línea', 'aura-suite' ) ),
			'hours'                => $hours_label,
			'grade'                => $grade_label,
			'city'                 => $default_city ?: __( 'Campus Virtual', 'aura-suite' ),
			'graduation_date'      => ! empty( $enrollment->completed_at ) ? substr( (string) $enrollment->completed_at, 0, 10 ) : current_time( 'Y-m-d' ),
			'template_id'          => $resolved_tpl,
			'description'          => sprintf(
				/* translators: %s: título del curso */
				__( 'Por haber completado satisfactoriamente el curso "%s".', 'aura-suite' ),
				$course->title
			),
			'send_email'           => false,
			'send_whatsapp'        => false,
		);

		$result = Aura_Certificates_Issuer::issue_custom_certificate( $payload );
		if ( is_wp_error( $result ) ) {
			Aura_Academy_Audit::log( 'certificate_issue_error', 'enrollment', $enrollment_id, array(
				'error' => $result->get_error_message(),
			) );
			return $result;
		}

		$cert_id = (int) ( $result['certificate_id'] ?? 0 );
		if ( $cert_id > 0 ) {
			$wpdb->update(
				$t_enroll,
				array( 'certificate_id' => $cert_id ),
				array( 'id' => $enrollment_id ),
				array( '%d' ),
				array( '%d' )
			);

			Aura_Academy_Audit::log( 'certificate_issued', 'certificate', $cert_id, array(
				'enrollment_id' => $enrollment_id,
				'course_id'     => (int) $course->id,
				'user_id'       => (int) $user->ID,
				'folio'         => (string) ( $result['folio'] ?? '' ),
			) );

			do_action( 'aura_academy_certificate_issued', $cert_id, $enrollment_id, (int) $course->id, (int) $user->ID );
		}

		return $result;
	}

	/**
	 * Devuelve los metadatos públicos de un certificado emitido para el alumno/UI.
	 */
	public static function get_certificate_info( int $certificate_id ): ?object {
		global $wpdb;

		if ( $certificate_id <= 0 ) {
			return null;
		}

		$t_certs = $wpdb->prefix . 'aura_certificates';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_certs ) ) !== $t_certs ) {
			return null;
		}

		$cert = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, folio, uuid, verification_code, pdf_path, qr_path, verify_url, issued_at, status
			 FROM `{$t_certs}`
			 WHERE id = %d
			 LIMIT 1",
			$certificate_id
		) );

		if ( ! $cert ) {
			return null;
		}

		$code  = (string) ( $cert->uuid ?: $cert->verification_code ?: '' );
		$token = '';
		if ( $code && class_exists( 'Aura_Certificates_Issuer' ) && method_exists( 'Aura_Certificates_Issuer', 'build_download_token' ) ) {
			$token = Aura_Certificates_Issuer::build_download_token( (string) $cert->folio, $code );
		}

		$download_url = admin_url( 'admin-ajax.php?action=aura_cert_download&folio=' . rawurlencode( (string) $cert->folio ) );
		if ( $token ) {
			$download_url .= '&token=' . rawurlencode( $token );
		}

		return (object) array(
			'id'           => (int) $cert->id,
			'folio'        => (string) $cert->folio,
			'status'       => (string) $cert->status,
			'issued_at'    => (string) $cert->issued_at,
			'verify_url'   => (string) $cert->verify_url,
			'download_url' => $download_url,
			'pdf_path'     => (string) $cert->pdf_path,
			'qr_path'      => (string) $cert->qr_path,
		);
	}

	/**
	 * Resuelve la plantilla activa aplicable (parámetro > curso > opción LMS > default Certificados).
	 */
	private static function resolve_template_id( object $course, int $explicit_tpl = 0 ): int {
		global $wpdb;
		$t_tpls = $wpdb->prefix . 'aura_certificate_templates';

		$candidates = array(
			$explicit_tpl,
			(int) ( $course->certificate_template_id ?? 0 ),
			(int) get_option( self::OPT_DEFAULT_TEMPLATE, 0 ),
		);

		foreach ( $candidates as $tid ) {
			if ( $tid > 0 ) {
				$valid = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT id FROM `{$t_tpls}` WHERE id = %d AND is_active = 1 LIMIT 1",
					$tid
				) );
				if ( $valid > 0 ) {
					return $valid;
				}
			}
		}

		return 0;
	}

	/**
	 * Calcula la intensidad horaria total del curso si hay duraciones registradas.
	 */
	private static function calculate_course_hours_label( int $course_id ): string {
		global $wpdb;
		$t_lessons = $wpdb->prefix . 'aura_academy_lessons';
		$total_sec = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COALESCE(SUM(duration_sec), 0) FROM `{$t_lessons}` WHERE course_id = %d AND status = 'published'",
			$course_id
		) );

		if ( $total_sec <= 0 ) {
			return __( 'Modalidad Virtual', 'aura-suite' );
		}

		$hours = max( 1, (int) ceil( $total_sec / 3600 ) );
		return sprintf(
			/* translators: %d: número de horas académicas */
			_n( '%d hora', '%d horas', $hours, 'aura-suite' ),
			$hours
		);
	}

	/**
	 * Calcula promedio simple de quizzes/tareas evaluadas para mostrar en el certificado si existe.
	 */
	private static function calculate_enrollment_grade_label( int $enrollment_id ): string {
		global $wpdb;
		$t_att = $wpdb->prefix . 'aura_academy_quiz_attempts';
		$t_sub = $wpdb->prefix . 'aura_academy_submissions';

		$scores = array();

		$quiz_avg = $wpdb->get_var( $wpdb->prepare(
			"SELECT AVG(best_pct) FROM (
				SELECT quiz_id, MAX(percentage) AS best_pct
				FROM `{$t_att}`
				WHERE enrollment_id = %d AND status = 'graded'
				GROUP BY quiz_id
			) q",
			$enrollment_id
		) );
		if ( null !== $quiz_avg ) {
			$scores[] = (float) $quiz_avg;
		}

		$sub_avg = $wpdb->get_var( $wpdb->prepare(
			"SELECT AVG((score / NULLIF(max_score, 0)) * 100)
			 FROM `{$t_sub}`
			 WHERE enrollment_id = %d AND status IN ('passed','failed') AND score IS NOT NULL",
			$enrollment_id
		) );
		if ( null !== $sub_avg ) {
			$scores[] = (float) $sub_avg;
		}

		if ( empty( $scores ) ) {
			return __( 'Aprobado (100%)', 'aura-suite' );
		}

		$avg = round( array_sum( $scores ) / count( $scores ), 1 );
		return $avg . '%';
	}

	/**
	 * Resuelve el documento de identidad del estudiante si está vinculado a wp_aura_students.
	 */
	private static function resolve_user_document_id( int $user_id, int $student_id ): string {
		global $wpdb;
		$t_students = $wpdb->prefix . 'aura_students';

		if ( $student_id > 0 && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_students ) ) === $t_students ) {
			$doc = $wpdb->get_var( $wpdb->prepare(
				"SELECT id_number FROM `{$t_students}` WHERE id = %d LIMIT 1",
				$student_id
			) );
			if ( ! empty( $doc ) ) {
				return (string) $doc;
			}
		}

		return (string) get_user_meta( $user_id, 'aura_document_id', true );
	}
}
