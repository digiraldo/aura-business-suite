<?php
/**
 * Notificaciones de Academia LMS (Correos HTML vía wp_mail)
 *
 * Envía correos transaccionales HTML limpios para:
 *  - Bienvenida de matrícula activa
 *  - Aprobación de matrícula pendiente
 *  - Quiz calificado / revisado por docente
 *  - Entrega de tarea evaluada
 *  - Certificado oficial emitido (con enlace y PDF adjunto)
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Notifications {

	/**
	 * Registra los hooks de eventos académicos.
	 */
	public static function init(): void {
		add_action( 'aura_academy_enrolled',            array( __CLASS__, 'on_enrolled' ), 20, 4 );
		add_action( 'aura_academy_enrollment_approved', array( __CLASS__, 'on_enrollment_approved' ), 20, 3 );
		add_action( 'aura_academy_quiz_graded',         array( __CLASS__, 'on_quiz_graded' ), 20, 2 );
		add_action( 'aura_academy_assignment_graded',   array( __CLASS__, 'on_assignment_graded' ), 20, 2 );
		add_action( 'aura_academy_certificate_issued',  array( __CLASS__, 'on_certificate_issued' ), 20, 4 );
	}

	/**
	 * Correo de bienvenida cuando una matrícula queda activa.
	 */
	public static function on_enrolled( int $enrollment_id, int $course_id, int $user_id, string $status ): void {
		if ( 'active' !== $status ) {
			return;
		}
		self::send_enrollment_welcome( $enrollment_id, $course_id, $user_id );
	}

	/**
	 * Correo de aprobación cuando una matrícula pending pasa a active.
	 */
	public static function on_enrollment_approved( int $enrollment_id, int $course_id, int $user_id ): void {
		self::send_enrollment_approved( $enrollment_id, $course_id, $user_id );
	}

	/**
	 * Correo cuando un docente califica un intento de quiz.
	 */
	public static function on_quiz_graded( int $attempt_id, ?object $attempt = null ): void {
		if ( ! $attempt ) {
			$attempt = Aura_Academy_Quizzes::get_attempt( $attempt_id );
		}
		if ( ! $attempt ) {
			return;
		}

		$user = get_userdata( (int) $attempt->user_id );
		$quiz = Aura_Academy_Quizzes::get_quiz( (int) $attempt->quiz_id, false );
		if ( ! $user || ! is_email( $user->user_email ) || ! $quiz ) {
			return;
		}

		$course = Aura_Academy_Courses::get( (int) $quiz->course_id, false );
		$status_label = $attempt->is_passed
			? __( 'Aprobado', 'aura-suite' )
			: __( 'No aprobado', 'aura-suite' );

		$body = '<p>' . sprintf(
			/* translators: %s: nombre del estudiante */
			esc_html__( 'Hola %s,', 'aura-suite' ),
			esc_html( $user->display_name ?: $user->user_login )
		) . '</p>';

		$body .= '<p>' . sprintf(
			/* translators: 1: título del quiz, 2: título del curso */
			esc_html__( 'Tu evaluación "%1$s" en el curso "%2$s" ha sido calificada.', 'aura-suite' ),
			esc_html( $quiz->title ),
			esc_html( $course ? $course->title : '' )
		) . '</p>';

		$body .= '<table style="width:100%;border-collapse:collapse;margin:16px 0;background:#f8fafc;border-radius:8px;">'
			. '<tr><td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;"><strong>' . esc_html__( 'Resultado', 'aura-suite' ) . '</strong></td><td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;">' . esc_html( $status_label ) . '</td></tr>'
			. '<tr><td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;"><strong>' . esc_html__( 'Puntaje', 'aura-suite' ) . '</strong></td><td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;">' . esc_html( number_format( (float) $attempt->percentage, 1 ) . '%' ) . ' (' . esc_html( $attempt->earned_marks . ' / ' . $attempt->total_marks ) . ')</td></tr>'
			. ( ! empty( $attempt->feedback ) ? '<tr><td style="padding:10px 14px;"><strong>' . esc_html__( 'Comentarios del docente', 'aura-suite' ) . '</strong></td><td style="padding:10px 14px;">' . nl2br( esc_html( (string) $attempt->feedback ) ) . '</td></tr>' : '' )
			. '</table>';

		if ( $course ) {
			$body .= self::render_cta_button( $course->classroom_url, __( 'Ir al Aula Virtual', 'aura-suite' ) );
		}

		$subject = sprintf(
			/* translators: %s: nombre del quiz */
			__( 'Evaluación calificada: %s', 'aura-suite' ),
			$quiz->title
		);

		self::send_html_mail( $user->user_email, $subject, __( 'Resultado de Evaluación', 'aura-suite' ), $body );
	}

	/**
	 * Correo cuando un docente califica una entrega de tarea.
	 */
	public static function on_assignment_graded( int $submission_id, ?object $submission = null ): void {
		if ( ! $submission ) {
			$submission = Aura_Academy_Assignments::get( $submission_id );
		}
		if ( ! $submission ) {
			return;
		}

		$user = get_userdata( (int) $submission->user_id );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}

		$course = Aura_Academy_Courses::get( (int) $submission->course_id, false );
		$status_map = array(
			'passed' => __( 'Aprobada', 'aura-suite' ),
			'failed' => __( 'No aprobada', 'aura-suite' ),
			'retry'  => __( 'Requiere corrección / Reintento', 'aura-suite' ),
		);
		$status_label = $status_map[ $submission->status ] ?? $submission->status;

		$body = '<p>' . sprintf(
			esc_html__( 'Hola %s,', 'aura-suite' ),
			esc_html( $user->display_name ?: $user->user_login )
		) . '</p>';

		$body .= '<p>' . sprintf(
			/* translators: 1: lección/tarea, 2: curso */
			esc_html__( 'Tu entrega de la tarea "%1$s" (%2$s) ha sido revisada por el instructor.', 'aura-suite' ),
			esc_html( (string) $submission->lesson_title ),
			esc_html( (string) $submission->course_title )
		) . '</p>';

		$body .= '<table style="width:100%;border-collapse:collapse;margin:16px 0;background:#f8fafc;border-radius:8px;">'
			. '<tr><td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;"><strong>' . esc_html__( 'Estado', 'aura-suite' ) . '</strong></td><td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;">' . esc_html( $status_label ) . '</td></tr>'
			. '<tr><td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;"><strong>' . esc_html__( 'Calificación', 'aura-suite' ) . '</strong></td><td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;">' . esc_html( number_format( (float) $submission->score, 1 ) . ' / ' . number_format( (float) $submission->max_score, 1 ) ) . '</td></tr>'
			. ( ! empty( $submission->feedback ) ? '<tr><td style="padding:10px 14px;"><strong>' . esc_html__( 'Retroalimentación', 'aura-suite' ) . '</strong></td><td style="padding:10px 14px;">' . nl2br( esc_html( (string) $submission->feedback ) ) . '</td></tr>' : '' )
			. '</table>';

		if ( $course ) {
			$body .= self::render_cta_button( $course->classroom_url, __( 'Abrir Aula Virtual', 'aura-suite' ) );
		}

		$subject = sprintf(
			/* translators: %s: título de la tarea */
			__( 'Tarea revisada: %s', 'aura-suite' ),
			(string) $submission->lesson_title
		);

		self::send_html_mail( $user->user_email, $subject, __( 'Revisión de Tarea', 'aura-suite' ), $body );
	}

	/**
	 * Correo cuando se emite el certificado oficial al completar el curso.
	 */
	public static function on_certificate_issued( int $certificate_id, int $enrollment_id, int $course_id, int $user_id ): void {
		$user   = get_userdata( $user_id );
		$course = Aura_Academy_Courses::get( $course_id, false );
		$cert   = Aura_Academy_Certificates_Bridge::get_certificate_info( $certificate_id );

		if ( ! $user || ! is_email( $user->user_email ) || ! $course || ! $cert ) {
			return;
		}

		$body = '<p>' . sprintf(
			esc_html__( '¡Felicidades %s!', 'aura-suite' ),
			esc_html( $user->display_name ?: $user->user_login )
		) . '</p>';

		$body .= '<p>' . sprintf(
			/* translators: %s: título del curso */
			esc_html__( 'Has completado exitosamente el curso "%s" y tu certificado oficial ya se encuentra disponible.', 'aura-suite' ),
			esc_html( $course->title )
		) . '</p>';

		$body .= '<p><strong>' . esc_html__( 'Folio oficial:', 'aura-suite' ) . '</strong> ' . esc_html( $cert->folio ) . '</p>';
		$body .= self::render_cta_button( $cert->download_url, __( 'Descargar Certificado PDF', 'aura-suite' ) );

		if ( ! empty( $cert->verify_url ) ) {
			$body .= '<p style="font-size:13px;color:#475569;">'
				. esc_html__( 'Enlace de verificación pública:', 'aura-suite' ) . ' '
				. '<a href="' . esc_url( $cert->verify_url ) . '">' . esc_html( $cert->verify_url ) . '</a>'
				. '</p>';
		}

		$attachments = array();
		if ( ! empty( $cert->pdf_path ) && file_exists( $cert->pdf_path ) ) {
			$attachments[] = $cert->pdf_path;
		}

		$subject = sprintf(
			/* translators: %s: nombre del curso */
			__( 'Tu certificado de "%s" está listo', 'aura-suite' ),
			$course->title
		);

		self::send_html_mail( $user->user_email, $subject, __( 'Certificado Emitido', 'aura-suite' ), $body, $attachments );
	}

	/**
	 * Envía bienvenida de matrícula activa.
	 */
	public static function send_enrollment_welcome( int $enrollment_id, int $course_id, int $user_id ): bool {
		$user   = get_userdata( $user_id );
		$course = Aura_Academy_Courses::get( $course_id, false );
		if ( ! $user || ! is_email( $user->user_email ) || ! $course ) {
			return false;
		}

		$body = '<p>' . sprintf(
			esc_html__( 'Hola %s,', 'aura-suite' ),
			esc_html( $user->display_name ?: $user->user_login )
		) . '</p>';

		$body .= '<p>' . sprintf(
			/* translators: %s: título del curso */
			esc_html__( 'Tu matrícula en el curso "%s" está activa. Ya puedes ingresar al Aula Virtual para comenzar tus lecciones.', 'aura-suite' ),
			esc_html( $course->title )
		) . '</p>';

		$body .= self::render_cta_button( $course->classroom_url, __( 'Entrar al Aula Virtual', 'aura-suite' ) );

		$subject = sprintf(
			/* translators: %s: título del curso */
			__( 'Bienvenido al curso: %s', 'aura-suite' ),
			$course->title
		);

		return self::send_html_mail( $user->user_email, $subject, __( 'Matrícula Confirmada', 'aura-suite' ), $body );
	}

	/**
	 * Envía notificación de aprobación de matrícula / solicitud docente.
	 */
	public static function send_enrollment_approved( int $enrollment_id, int $course_id, int $user_id ): bool {
		$user   = get_userdata( $user_id );
		$course = Aura_Academy_Courses::get( $course_id, false );
		if ( ! $user || ! is_email( $user->user_email ) || ! $course ) {
			return false;
		}

		$body = '<p>' . sprintf(
			esc_html__( 'Hola %s,', 'aura-suite' ),
			esc_html( $user->display_name ?: $user->user_login )
		) . '</p>';

		$body .= '<p>' . sprintf(
			/* translators: %s: título del curso */
			esc_html__( 'Tu solicitud de acceso al curso "%s" ha sido aprobada. Ya tienes acceso completo al contenido.', 'aura-suite' ),
			esc_html( $course->title )
		) . '</p>';

		$body .= self::render_cta_button( $course->classroom_url, __( 'Comenzar Curso', 'aura-suite' ) );

		$subject = sprintf(
			/* translators: %s: título del curso */
			__( 'Solicitud aprobada: %s', 'aura-suite' ),
			$course->title
		);

		return self::send_html_mail( $user->user_email, $subject, __( 'Acceso Aprobado', 'aura-suite' ), $body );
	}

	/**
	 * Envía notificación de aprobación o cambio de estado de instructor.
	 */
	public static function send_instructor_status_email( int $user_id, string $status ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return false;
		}

		$is_approved = ( 'approved' === $status );
		$subject     = $is_approved
			? __( 'Tu perfil de instructor en Academia LMS ha sido aprobado', 'aura-suite' )
			: __( 'Actualización de estado de instructor en Academia LMS', 'aura-suite' );

		$body = '<p>' . sprintf(
			esc_html__( 'Hola %s,', 'aura-suite' ),
			esc_html( $user->display_name ?: $user->user_login )
		) . '</p>';

		$body .= '<p>' . ( $is_approved
			? esc_html__( 'Tu perfil docente ha sido aprobado. Ya puedes gestionar cursos, revisar entregas de tareas y responder consultas de tus estudiantes.', 'aura-suite' )
			: esc_html__( 'El estado de tu perfil docente fue actualizado a: ', 'aura-suite' ) . '<strong>' . esc_html( $status ) . '</strong>.'
		) . '</p>';

		if ( $is_approved ) {
			$body .= self::render_cta_button( admin_url( 'admin.php?page=aura-academy' ), __( 'Ir al Panel de Academia', 'aura-suite' ) );
		}

		return self::send_html_mail( $user->user_email, $subject, __( 'Estado Docente', 'aura-suite' ), $body );
	}

	/**
	 * Renderiza botón CTA estándar para los correos HTML.
	 */
	private static function render_cta_button( string $url, string $label ): string {
		return '<p style="margin:22px 0;">'
			. '<a href="' . esc_url( $url ) . '" style="display:inline-block;background:#4f46e5;color:#ffffff;font-weight:600;padding:11px 22px;border-radius:8px;text-decoration:none;">'
			. esc_html( $label )
			. '</a></p>';
	}

	/**
	 * Envuelve el contenido en una plantilla HTML limpia y envía con wp_mail().
	 */
	private static function send_html_mail(
		string $to,
		string $subject,
		string $heading,
		string $content_html,
		array  $attachments = array()
	): bool {
		$module_name = sanitize_text_field( (string) get_option( 'aura_academy_module_name', __( 'Academia LMS', 'aura-suite' ) ) );
		$org_name    = get_bloginfo( 'name' ) ?: 'AURA Business Suite';

		$html = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;color:#0f172a;">'
			. '<div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;">'
			. '<div style="background:linear-gradient(135deg,#4f46e5,#6366f1);padding:20px 24px;color:#ffffff;">'
			. '<div style="font-size:12px;opacity:0.85;text-transform:uppercase;letter-spacing:0.06em;">' . esc_html( $org_name . ' · ' . $module_name ) . '</div>'
			. '<h1 style="margin:6px 0 0;font-size:20px;font-weight:700;">' . esc_html( $heading ) . '</h1>'
			. '</div>'
			. '<div style="padding:24px;font-size:15px;line-height:1.6;color:#1e293b;">' . $content_html . '</div>'
			. '<div style="padding:14px 24px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">'
			. esc_html( $org_name ) . ' · AURA Business Suite'
			. '</div></div></body></html>';

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
		);

		return (bool) wp_mail( $to, '[' . $module_name . '] ' . $subject, $html, $headers, $attachments );
	}
}
