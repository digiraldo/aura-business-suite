<?php
/**
 * REST API — Aula Virtual, Progreso, Q&A y Reseñas
 *
 * Endpoints bajo `/aura/v1/academy/`:
 *  - GET    /academy/player/course/{course_id}
 *  - GET    /academy/player/lesson/{lesson_id}
 *  - POST   /academy/player/lessons/{lesson_id}/complete
 *  - POST   /academy/player/lessons/{lesson_id}/video-progress
 *  - POST   /academy/player/courses/{course_id}/complete
 *  - GET    /academy/qna
 *  - POST   /academy/qna
 *  - POST   /academy/qna/{id}/resolve
 *  - DELETE /academy/qna/{id}
 *  - GET    /academy/reviews
 *  - POST   /academy/reviews
 *  - POST   /academy/reviews/{id}/moderate
 *  - DELETE /academy/reviews/{id}
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy\API
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Rest_Player {

	const NS = 'aura/v1';

	/**
	 * Registra el hook de REST API.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registra rutas de Aula Virtual, Q&A y Reseñas.
	 */
	public static function register_routes(): void {
		$ns = self::NS;

		register_rest_route( $ns, '/academy/player/course/(?P<course_id>\d+)', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_classroom' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/academy/player/lesson/(?P<lesson_id>\d+)', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_lesson_content' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/academy/player/lessons/(?P<lesson_id>\d+)/complete', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'complete_lesson' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/player/lessons/(?P<lesson_id>\d+)/video-progress', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'update_video_progress' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/player/courses/(?P<course_id>\d+)/complete', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'complete_course' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		// ── Q&A ───────────────────────────────────────────────────
		register_rest_route( $ns, '/academy/qna', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_qna' ),
				'permission_callback' => 'is_user_logged_in',
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_qna' ),
				'permission_callback' => 'is_user_logged_in',
			),
		) );

		register_rest_route( $ns, '/academy/qna/(?P<id>\d+)/resolve', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'resolve_qna' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/qna/(?P<id>\d+)', array(
			'methods'             => WP_REST_Server::DELETABLE,
			'callback'            => array( __CLASS__, 'delete_qna' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		// ── Reseñas ───────────────────────────────────────────────
		register_rest_route( $ns, '/academy/reviews', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_reviews' ),
				'permission_callback' => '__return_true',
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'submit_review' ),
				'permission_callback' => 'is_user_logged_in',
			),
		) );

		register_rest_route( $ns, '/academy/reviews/(?P<id>\d+)/moderate', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'moderate_review' ),
			'permission_callback' => array( __CLASS__, 'can_moderate_reviews' ),
		) );

		register_rest_route( $ns, '/academy/reviews/(?P<id>\d+)', array(
			'methods'             => WP_REST_Server::DELETABLE,
			'callback'            => array( __CLASS__, 'delete_review' ),
			'permission_callback' => 'is_user_logged_in',
		) );
	}

	public static function can_moderate_reviews(): bool {
		return Aura_Academy_Roles::can_grade() || Aura_Academy_Roles::can_manage_courses();
	}

	// ─────────────────────────────────────────────────────────────
	// AULA VIRTUAL: CURSO, LECCIÓN Y PROGRESO
	// ─────────────────────────────────────────────────────────────

	public static function get_classroom( WP_REST_Request $request ): WP_REST_Response {
		$course_id = (int) $request['course_id'];
		$uid       = get_current_user_id();
		$course    = Aura_Academy_Courses::get( $course_id, true, $uid ?: null );

		if ( ! $course ) {
			return new WP_REST_Response( array( 'message' => __( 'Curso no encontrado.', 'aura-suite' ) ), 404 );
		}

		$is_staff = $uid > 0 && ( Aura_Academy_Roles::is_admin( $uid ) || Aura_Academy_Roles::is_course_instructor( $course_id, $uid ) );
		if ( 'published' !== $course->status && ! $is_staff ) {
			return new WP_REST_Response( array( 'message' => __( 'Este curso no está disponible.', 'aura-suite' ) ), 403 );
		}

		$enrollment = $uid > 0 ? Aura_Academy_Enrollments::get_by_course_user( $course_id, $uid ) : null;
		$can_enter  = $is_staff
			|| ( 'open' === $course->access_mode )
			|| ( $enrollment && in_array( $enrollment->status, array( 'active', 'completed' ), true ) );

		if ( ! $can_enter ) {
			return new WP_REST_Response( array(
				'code'    => $uid > 0 ? 'not_enrolled' : 'login_required',
				'message' => $uid > 0
					? __( 'Debes estar matriculado y activo para acceder al Aula Virtual.', 'aura-suite' )
					: __( 'Debes iniciar sesión para ingresar al Aula Virtual.', 'aura-suite' ),
			), $uid > 0 ? 403 : 401 );
		}

		// Sanitizar payload de lecciones bloqueadas por Drip antes de devolver el temario.
		if ( ! empty( $course->sections ) ) {
			foreach ( $course->sections as $section ) {
				foreach ( ( $section->lessons ?? array() ) as $lesson ) {
					$access = $lesson->drip_access ?? Aura_Academy_Courses::check_lesson_access( (int) $lesson->id, $uid );
					$lesson->drip_access = $access;
					if ( empty( $access['allowed'] ) ) {
						$lesson->content_html = null;
						$lesson->video_url    = null;
						$lesson->attachments  = array();
					}
				}
			}
		}

		$certificate = null;
		if ( $enrollment && ! empty( $enrollment->certificate_id ) && class_exists( 'Aura_Academy_Certificates_Bridge' ) ) {
			$certificate = Aura_Academy_Certificates_Bridge::get_certificate_info( (int) $enrollment->certificate_id );
		}

		return new WP_REST_Response( array(
			'course'      => $course,
			'enrollment'  => $enrollment,
			'certificate' => $certificate,
			'is_staff'    => $is_staff,
		), 200 );
	}

	public static function get_lesson_content( WP_REST_Request $request ): WP_REST_Response {
		$lesson_id = (int) $request['lesson_id'];
		$uid       = get_current_user_id();

		$lesson = Aura_Academy_Courses::get_lesson( $lesson_id );
		if ( ! $lesson ) {
			return new WP_REST_Response( array( 'message' => __( 'Lección no encontrada.', 'aura-suite' ) ), 404 );
		}

		$course   = Aura_Academy_Courses::get( (int) $lesson->course_id, false );
		$is_staff = $uid > 0 && ( Aura_Academy_Roles::is_admin( $uid ) || Aura_Academy_Roles::is_course_instructor( (int) $lesson->course_id, $uid ) );
		if ( ! $course || ( ( 'published' !== $course->status || 'published' !== $lesson->status ) && ! $is_staff ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Lección no disponible.', 'aura-suite' ) ), 404 );
		}

		$access = Aura_Academy_Courses::check_lesson_access( $lesson_id, $uid );
		if ( empty( $access['allowed'] ) ) {
			return new WP_REST_Response( array(
				'allowed'   => false,
				'code'      => $access['code'],
				'message'   => $access['reason'],
				'unlock_at' => $access['unlock_at'],
			), 403 );
		}

		$enrollment = $uid > 0 ? Aura_Academy_Enrollments::get_by_course_user( (int) $lesson->course_id, $uid ) : null;
		if ( $enrollment ) {
			global $wpdb;
			$t_prog = $wpdb->prefix . 'aura_academy_progress';
			$prog   = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM `{$t_prog}` WHERE enrollment_id = %d AND lesson_id = %d LIMIT 1",
				(int) $enrollment->id,
				$lesson_id
			) );
			if ( $prog ) {
				$prog->enrollment_id     = (int) $prog->enrollment_id;
				$prog->lesson_id         = (int) $prog->lesson_id;
				$prog->user_id           = (int) $prog->user_id;
				$prog->watch_seconds     = (int) $prog->watch_seconds;
				$prog->last_position_sec = (int) $prog->last_position_sec;
				$lesson->progress        = $prog;
				$lesson->is_completed    = ( 'completed' === $prog->status );
			} else {
				$lesson->progress     = null;
				$lesson->is_completed = false;
			}
		}

		$quiz        = null;
		$attempts   = array();
		$submissions = array();

		if ( 'quiz' === $lesson->item_type ) {
			$quiz = Aura_Academy_Quizzes::get_quiz_by_lesson( $lesson_id, true, true );
			if ( $quiz && $enrollment ) {
				$attempts = Aura_Academy_Quizzes::get_attempts( array(
					'quiz_id'       => (int) $quiz->id,
					'enrollment_id' => (int) $enrollment->id,
					'limit'         => 20,
				) );
			}
		} elseif ( 'assignment' === $lesson->item_type && $enrollment ) {
			$submissions = Aura_Academy_Assignments::get_user_submissions( (int) $enrollment->id, $lesson_id );
		}

		$qna = self::query_qna( array(
			'course_id' => (int) $lesson->course_id,
			'lesson_id' => $lesson_id,
			'per_page'  => 50,
		) );

		return new WP_REST_Response( array(
			'allowed'     => true,
			'lesson'      => $lesson,
			'enrollment'  => $enrollment,
			'quiz'        => $quiz,
			'attempts'    => $attempts,
			'submissions' => $submissions,
			'qna'         => $qna['items'],
		), 200 );
	}

	public static function complete_lesson( WP_REST_Request $request ): WP_REST_Response {
		$lesson_id = (int) $request['lesson_id'];
		$uid       = get_current_user_id();

		$lesson = Aura_Academy_Courses::get_lesson( $lesson_id );
		if ( ! $lesson ) {
			return new WP_REST_Response( array( 'message' => __( 'Lección no encontrada.', 'aura-suite' ) ), 404 );
		}

		$course   = Aura_Academy_Courses::get( (int) $lesson->course_id, false );
		$is_staff = $uid > 0 && ( Aura_Academy_Roles::is_admin( $uid ) || Aura_Academy_Roles::is_course_instructor( (int) $lesson->course_id, $uid ) );
		if ( ! $course || ( ( 'published' !== $course->status || 'published' !== $lesson->status ) && ! $is_staff ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Lección no disponible.', 'aura-suite' ) ), 404 );
		}

		if ( in_array( $lesson->item_type, array( 'quiz', 'assignment' ), true ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Las evaluaciones y tareas se completan automáticamente al aprobarse.', 'aura-suite' ) ), 400 );
		}

		$access = Aura_Academy_Courses::check_lesson_access( $lesson_id, $uid );
		if ( empty( $access['allowed'] ) ) {
			return new WP_REST_Response( array( 'message' => $access['reason'], 'code' => $access['code'] ), 403 );
		}

		$enrollment = self::ensure_active_enrollment_for_open( (int) $lesson->course_id, $uid );
		if ( ! $enrollment ) {
			return new WP_REST_Response( array( 'message' => __( 'No tienes matrícula activa en este curso.', 'aura-suite' ) ), 403 );
		}

		$res = Aura_Academy_Progress::mark_lesson_completed( (int) $enrollment->id, $lesson_id, $uid );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		if ( ! empty( $res['certificate_id'] ) && class_exists( 'Aura_Academy_Certificates_Bridge' ) ) {
			$res['certificate'] = Aura_Academy_Certificates_Bridge::get_certificate_info( (int) $res['certificate_id'] );
		}

		return new WP_REST_Response( $res, 200 );
	}

	public static function update_video_progress( WP_REST_Request $request ): WP_REST_Response {
		$lesson_id = (int) $request['lesson_id'];
		$uid       = get_current_user_id();
		$params    = $request->get_json_params() ?: $request->get_body_params();

		$lesson = Aura_Academy_Courses::get_lesson( $lesson_id );
		if ( ! $lesson ) {
			return new WP_REST_Response( array( 'message' => __( 'Lección no encontrada.', 'aura-suite' ) ), 404 );
		}

		$course   = Aura_Academy_Courses::get( (int) $lesson->course_id, false );
		$is_staff = $uid > 0 && ( Aura_Academy_Roles::is_admin( $uid ) || Aura_Academy_Roles::is_course_instructor( (int) $lesson->course_id, $uid ) );
		if ( ! $course || ( ( 'published' !== $course->status || 'published' !== $lesson->status ) && ! $is_staff ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Lección no disponible.', 'aura-suite' ) ), 404 );
		}

		if ( in_array( $lesson->item_type, array( 'quiz', 'assignment' ), true ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Las evaluaciones y tareas se completan automáticamente al aprobarse.', 'aura-suite' ) ), 400 );
		}

		$access = Aura_Academy_Courses::check_lesson_access( $lesson_id, $uid );
		if ( empty( $access['allowed'] ) ) {
			return new WP_REST_Response( array( 'message' => $access['reason'], 'code' => $access['code'] ), 403 );
		}

		$enrollment = self::ensure_active_enrollment_for_open( (int) $lesson->course_id, $uid );
		if ( ! $enrollment ) {
			return new WP_REST_Response( array( 'message' => __( 'Matrícula no encontrada.', 'aura-suite' ) ), 403 );
		}

		$watch_sec = absint( $params['watch_seconds'] ?? 0 );
		$pos_sec   = absint( $params['last_position_sec'] ?? 0 );

		$res = Aura_Academy_Progress::update_video_progress( (int) $enrollment->id, $lesson_id, $watch_sec, $pos_sec, $uid );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		if ( ! empty( $res['certificate_id'] ) && class_exists( 'Aura_Academy_Certificates_Bridge' ) ) {
			$res['certificate'] = Aura_Academy_Certificates_Bridge::get_certificate_info( (int) $res['certificate_id'] );
		}

		return new WP_REST_Response( $res, 200 );
	}

	public static function complete_course( WP_REST_Request $request ): WP_REST_Response {
		$course_id  = (int) $request['course_id'];
		$uid        = get_current_user_id();
		$enrollment = self::ensure_active_enrollment_for_open( $course_id, $uid );

		if ( ! $enrollment ) {
			return new WP_REST_Response( array( 'message' => __( 'Matrícula no encontrada.', 'aura-suite' ) ), 404 );
		}

		$res = Aura_Academy_Progress::complete_course( (int) $enrollment->id, false );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array(
				'message' => $res->get_error_message(),
				'code'    => $res->get_error_code(),
				'details' => $res->get_error_data(),
			), 400 );
		}

		$fresh = Aura_Academy_Enrollments::get( (int) $enrollment->id );
		$cert  = ( $fresh && $fresh->certificate_id )
			? Aura_Academy_Certificates_Bridge::get_certificate_info( (int) $fresh->certificate_id )
			: null;

		return new WP_REST_Response( array(
			'success'     => true,
			'enrollment'  => $fresh,
			'certificate' => $cert,
			'message'     => __( '¡Curso completado con éxito!', 'aura-suite' ),
		), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// Q&A DE LECCIONES Y CURSOS
	// ─────────────────────────────────────────────────────────────

	public static function list_qna( WP_REST_Request $request ): WP_REST_Response {
		$uid       = get_current_user_id();
		$course_id = absint( $request->get_param( 'course_id' ) );
		$lesson_id = absint( $request->get_param( 'lesson_id' ) );
		$resolved  = $request->get_param( 'is_resolved' );
		$page      = max( 1, absint( $request->get_param( 'page' ) ?: 1 ) );
		$per_page  = min( 100, max( 1, absint( $request->get_param( 'per_page' ) ?: 25 ) ) );

		$is_staff = Aura_Academy_Roles::can_grade( $uid ) || Aura_Academy_Roles::can_view( $uid );
		if ( ! $is_staff ) {
			if ( ! $course_id ) {
				return new WP_REST_Response( array( 'message' => __( 'Debes indicar el curso.', 'aura-suite' ) ), 400 );
			}
			$course = Aura_Academy_Courses::get( $course_id, false );
			$enr    = Aura_Academy_Enrollments::get_by_course_user( $course_id, $uid );
			if ( ! $course || ( 'open' !== $course->access_mode && ( ! $enr || ! in_array( $enr->status, array( 'active', 'completed' ), true ) ) ) ) {
				return new WP_REST_Response( array( 'message' => __( 'Sin acceso al Q&A de este curso.', 'aura-suite' ) ), 403 );
			}
		}

		return new WP_REST_Response( self::query_qna( array(
			'course_id'   => $course_id,
			'lesson_id'   => $lesson_id,
			'is_resolved' => ( null !== $resolved && '' !== (string) $resolved ) ? (int) $resolved : null,
			'page'        => $page,
			'per_page'    => $per_page,
			'admin_scope' => $is_staff,
		) ), 200 );
	}

	public static function create_qna( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		if ( ! get_option( 'aura_academy_enable_qna', true ) ) {
			return new WP_REST_Response( array( 'message' => __( 'El módulo de preguntas y respuestas está desactivado.', 'aura-suite' ) ), 403 );
		}

		$uid       = get_current_user_id();
		$params    = $request->get_json_params() ?: $request->get_body_params();
		$course_id = absint( $params['course_id'] ?? 0 );
		$lesson_id = ! empty( $params['lesson_id'] ) ? absint( $params['lesson_id'] ) : null;
		$parent_id = absint( $params['parent_id'] ?? 0 );
		$message   = sanitize_textarea_field( (string) ( $params['message'] ?? '' ) );

		if ( ! $course_id || '' === trim( $message ) ) {
			return new WP_REST_Response( array( 'message' => __( 'El curso y el mensaje son obligatorios.', 'aura-suite' ) ), 400 );
		}

		$is_staff = Aura_Academy_Roles::user_can_grade_course( $course_id, $uid ) || Aura_Academy_Roles::user_can_manage_course( $course_id, $uid );
		if ( ! $is_staff ) {
			$enr = self::ensure_active_enrollment_for_open( $course_id, $uid );
			if ( ! $enr || ! in_array( $enr->status, array( 'active', 'completed' ), true ) ) {
				return new WP_REST_Response( array( 'message' => __( 'Debes estar matriculado en el curso para publicar en Q&A.', 'aura-suite' ) ), 403 );
			}
		}

		$t_qna = $wpdb->prefix . 'aura_academy_qna';
		$res   = $wpdb->insert( $t_qna, array(
			'course_id'   => $course_id,
			'lesson_id'   => $lesson_id,
			'parent_id'   => $parent_id,
			'user_id'     => $uid,
			'message'     => $message,
			'is_resolved' => 0,
			'created_at'  => current_time( 'mysql' ),
		) );

		if ( false === $res ) {
			return new WP_REST_Response( array( 'message' => __( 'No se pudo guardar la consulta.', 'aura-suite' ) ), 500 );
		}

		$id = (int) $wpdb->insert_id;

		if ( $parent_id > 0 && $is_staff ) {
			$wpdb->update( $t_qna, array( 'is_resolved' => 1 ), array( 'id' => $parent_id ) );
		}

		Aura_Academy_Audit::log( 'qna_created', 'qna', $id, array(
			'course_id' => $course_id,
			'parent_id' => $parent_id,
		) );

		return new WP_REST_Response( array(
			'success' => true,
			'id'      => $id,
			'message' => __( 'Mensaje publicado.', 'aura-suite' ),
		), 201 );
	}

	public static function resolve_qna( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$id    = (int) $request['id'];
		$t_qna = $wpdb->prefix . 'aura_academy_qna';
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t_qna}` WHERE id = %d", $id ) );
		if ( ! $row ) {
			return new WP_REST_Response( array( 'message' => __( 'Pregunta no encontrada.', 'aura-suite' ) ), 404 );
		}

		$uid = get_current_user_id();
		if ( (int) $row->user_id !== $uid && ! Aura_Academy_Roles::user_can_grade_course( (int) $row->course_id, $uid ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Sin permisos.', 'aura-suite' ) ), 403 );
		}

		$params      = $request->get_json_params() ?: $request->get_body_params();
		$is_resolved = isset( $params['is_resolved'] ) ? ( ! empty( $params['is_resolved'] ) ? 1 : 0 ) : 1;

		$wpdb->update( $t_qna, array( 'is_resolved' => $is_resolved ), array( 'id' => $id ) );
		return new WP_REST_Response( array( 'success' => true, 'is_resolved' => (bool) $is_resolved ), 200 );
	}

	public static function delete_qna( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$id    = (int) $request['id'];
		$t_qna = $wpdb->prefix . 'aura_academy_qna';
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t_qna}` WHERE id = %d", $id ) );
		if ( ! $row ) {
			return new WP_REST_Response( array( 'message' => __( 'Elemento no encontrado.', 'aura-suite' ) ), 404 );
		}

		$uid = get_current_user_id();
		if ( (int) $row->user_id !== $uid && ! Aura_Academy_Roles::user_can_grade_course( (int) $row->course_id, $uid ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Sin permisos.', 'aura-suite' ) ), 403 );
		}

		$wpdb->delete( $t_qna, array( 'parent_id' => $id ), array( '%d' ) );
		$wpdb->delete( $t_qna, array( 'id' => $id ), array( '%d' ) );

		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// RESEÑAS DE CURSOS
	// ─────────────────────────────────────────────────────────────

	public static function list_reviews( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$course_id = absint( $request->get_param( 'course_id' ) );
		$status    = sanitize_key( (string) $request->get_param( 'status' ) );
		$page      = max( 1, absint( $request->get_param( 'page' ) ?: 1 ) );
		$per_page  = min( 100, max( 1, absint( $request->get_param( 'per_page' ) ?: 25 ) ) );
		$offset    = ( $page - 1 ) * $per_page;

		$is_mod = is_user_logged_in() && self::can_moderate_reviews();

		$where  = array( 'c.active = 1' );
		$params = array();

		if ( ! $is_mod ) {
			$where[] = "r.status = 'approved'";
		} elseif ( '' !== $status && in_array( $status, array( 'pending', 'approved', 'rejected' ), true ) ) {
			$where[]  = 'r.status = %s';
			$params[] = $status;
		}

		if ( $is_mod ) {
			$where[] = '(' . Aura_Academy_Roles::get_visibility_where_sql( 'c' ) . ')';
		}

		if ( $course_id > 0 ) {
			$where[]  = 'r.course_id = %d';
			$params[] = $course_id;
		}

		$t_rev     = $wpdb->prefix . 'aura_academy_reviews';
		$t_courses = $wpdb->prefix . 'aura_academy_courses';
		$where_sql = 'WHERE ' . implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM `{$t_rev}` r INNER JOIN `{$t_courses}` c ON c.id = r.course_id {$where_sql}";
		$total     = $params
			? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) )
			: (int) $wpdb->get_var( $count_sql );

		$sql = "SELECT r.*, c.title AS course_title, u.display_name AS user_name, u.user_email
				FROM `{$t_rev}` r
				INNER JOIN `{$t_courses}` c ON c.id = r.course_id
				LEFT JOIN `{$wpdb->users}` u ON u.ID = r.user_id
				{$where_sql}
				ORDER BY r.id DESC
				LIMIT %d OFFSET %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...array_merge( $params, array( $per_page, $offset ) ) ) ) ?: array();

		foreach ( $rows as $row ) {
			$row->id         = (int) $row->id;
			$row->course_id  = (int) $row->course_id;
			$row->user_id    = (int) $row->user_id;
			$row->rating     = (int) $row->rating;
			$row->avatar_url = get_avatar_url( $row->user_id, array( 'size' => 48 ) );
		}

		return new WP_REST_Response( array(
			'items'       => $rows,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
		), 200 );
	}

	public static function submit_review( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		if ( ! get_option( 'aura_academy_enable_reviews', true ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Las reseñas están desactivadas.', 'aura-suite' ) ), 403 );
		}

		$uid       = get_current_user_id();
		$params    = $request->get_json_params() ?: $request->get_body_params();
		$course_id = absint( $params['course_id'] ?? 0 );
		$rating    = max( 1, min( 5, absint( $params['rating'] ?? 5 ) ) );
		$comment   = sanitize_textarea_field( (string) ( $params['comment'] ?? '' ) );

		$enr = Aura_Academy_Enrollments::get_by_course_user( $course_id, $uid );
		if ( ! $enr || ! in_array( $enr->status, array( 'active', 'completed' ), true ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Solo los alumnos inscritos pueden dejar una reseña.', 'aura-suite' ) ), 403 );
		}

		$auto_approve = (bool) get_option( 'aura_academy_auto_approve_reviews', true );
		$status       = $auto_approve ? 'approved' : 'pending';
		$t_rev        = $wpdb->prefix . 'aura_academy_reviews';

		$existing_id = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM `{$t_rev}` WHERE course_id = %d AND user_id = %d LIMIT 1",
			$course_id,
			$uid
		) );

		if ( $existing_id > 0 ) {
			$wpdb->update(
				$t_rev,
				array(
					'rating'  => $rating,
					'comment' => $comment ?: null,
					'status'  => $status,
				),
				array( 'id' => $existing_id )
			);
			$rev_id = $existing_id;
		} else {
			$wpdb->insert( $t_rev, array(
				'course_id'  => $course_id,
				'user_id'    => $uid,
				'rating'     => $rating,
				'comment'    => $comment ?: null,
				'status'     => $status,
				'created_at' => current_time( 'mysql' ),
			) );
			$rev_id = (int) $wpdb->insert_id;
		}

		return new WP_REST_Response( array(
			'success' => true,
			'id'      => $rev_id,
			'status'  => $status,
			'message' => $auto_approve
				? __( 'Reseña publicada correctamente.', 'aura-suite' )
				: __( 'Reseña enviada para moderación.', 'aura-suite' ),
		), 201 );
	}

	public static function moderate_review( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$id     = (int) $request['id'];
		$params = $request->get_json_params() ?: $request->get_body_params();
		$status = sanitize_key( (string) ( $params['status'] ?? '' ) );

		if ( ! in_array( $status, array( 'approved', 'rejected', 'pending' ), true ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Estado inválido.', 'aura-suite' ) ), 400 );
		}

		$wpdb->update( $wpdb->prefix . 'aura_academy_reviews', array( 'status' => $status ), array( 'id' => $id ) );
		return new WP_REST_Response( array( 'success' => true, 'status' => $status ), 200 );
	}

	public static function delete_review( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$id    = (int) $request['id'];
		$t_rev = $wpdb->prefix . 'aura_academy_reviews';
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t_rev}` WHERE id = %d", $id ) );
		if ( ! $row ) {
			return new WP_REST_Response( array( 'message' => __( 'Reseña no encontrada.', 'aura-suite' ) ), 404 );
		}

		$uid = get_current_user_id();
		if ( (int) $row->user_id !== $uid && ! self::can_moderate_reviews() ) {
			return new WP_REST_Response( array( 'message' => __( 'Sin permisos.', 'aura-suite' ) ), 403 );
		}

		$wpdb->delete( $t_rev, array( 'id' => $id ), array( '%d' ) );
		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// HELPERS PRIVADOS
	// ─────────────────────────────────────────────────────────────

	private static function ensure_active_enrollment_for_open( int $course_id, int $user_id ): ?object {
		$enrollment = Aura_Academy_Enrollments::get_by_course_user( $course_id, $user_id );
		if ( $enrollment && in_array( $enrollment->status, array( 'active', 'completed' ), true ) ) {
			return $enrollment;
		}

		$course = Aura_Academy_Courses::get( $course_id, false );
		if ( $course && 'open' === $course->access_mode && $user_id > 0 ) {
			$eid = Aura_Academy_Enrollments::enroll( $course_id, $user_id, array(
				'source'         => 'self',
				'status'         => 'active',
				'check_capacity' => false,
			) );
			if ( ! is_wp_error( $eid ) ) {
				return Aura_Academy_Enrollments::get( $eid );
			}
		}

		return null;
	}

	private static function query_qna( array $filters ): array {
		global $wpdb;

		$t_qna     = $wpdb->prefix . 'aura_academy_qna';
		$t_courses = $wpdb->prefix . 'aura_academy_courses';
		$t_lessons = $wpdb->prefix . 'aura_academy_lessons';

		$page     = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$per_page = min( 100, max( 1, (int) ( $filters['per_page'] ?? 25 ) ) );
		$offset   = ( $page - 1 ) * $per_page;

		$where  = array( 'q.parent_id = 0', 'c.active = 1' );
		$params = array();

		if ( ! empty( $filters['admin_scope'] ) ) {
			$where[] = '(' . Aura_Academy_Roles::get_visibility_where_sql( 'c' ) . ')';
		}
		if ( ! empty( $filters['course_id'] ) ) {
			$where[]  = 'q.course_id = %d';
			$params[] = (int) $filters['course_id'];
		}
		if ( ! empty( $filters['lesson_id'] ) ) {
			$where[]  = 'q.lesson_id = %d';
			$params[] = (int) $filters['lesson_id'];
		}
		if ( null !== ( $filters['is_resolved'] ?? null ) ) {
			$where[]  = 'q.is_resolved = %d';
			$params[] = (int) $filters['is_resolved'];
		}

		$where_sql = 'WHERE ' . implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM `{$t_qna}` q INNER JOIN `{$t_courses}` c ON c.id = q.course_id {$where_sql}";
		$total     = $params
			? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) )
			: (int) $wpdb->get_var( $count_sql );

		$sql = "SELECT q.*, c.title AS course_title, l.title AS lesson_title, u.display_name AS user_name
				FROM `{$t_qna}` q
				INNER JOIN `{$t_courses}` c ON c.id = q.course_id
				LEFT JOIN `{$t_lessons}` l ON l.id = q.lesson_id
				LEFT JOIN `{$wpdb->users}` u ON u.ID = q.user_id
				{$where_sql}
				ORDER BY q.is_resolved ASC, q.id DESC
				LIMIT %d OFFSET %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...array_merge( $params, array( $per_page, $offset ) ) ) ) ?: array();

		if ( ! empty( $rows ) ) {
			$parent_ids   = array_map( fn( $r ) => (int) $r->id, $rows );
			$placeholders = implode( ',', array_fill( 0, count( $parent_ids ), '%d' ) );
			$replies      = $wpdb->get_results( $wpdb->prepare(
				"SELECT r.*, u.display_name AS user_name
				 FROM `{$t_qna}` r
				 LEFT JOIN `{$wpdb->users}` u ON u.ID = r.user_id
				 WHERE r.parent_id IN ({$placeholders})
				 ORDER BY r.id ASC",
				...$parent_ids
			) ) ?: array();

			$reply_map = array();
			foreach ( $replies as $rep ) {
				$rep->id        = (int) $rep->id;
				$rep->parent_id = (int) $rep->parent_id;
				$rep->user_id   = (int) $rep->user_id;
				$reply_map[ $rep->parent_id ][] = $rep;
			}

			foreach ( $rows as $row ) {
				$row->id          = (int) $row->id;
				$row->course_id   = (int) $row->course_id;
				$row->lesson_id   = $row->lesson_id ? (int) $row->lesson_id : null;
				$row->user_id     = (int) $row->user_id;
				$row->is_resolved = (bool) $row->is_resolved;
				$row->replies     = $reply_map[ $row->id ] ?? array();
			}
		}

		return array(
			'items'       => $rows,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
		);
	}
}
