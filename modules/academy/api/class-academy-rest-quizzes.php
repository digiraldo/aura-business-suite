<?php
/**
 * REST API — Quizzes, Intentos, Entregas de Tareas y Descarga Segura
 *
 * Endpoints bajo `/aura/v1/academy/`:
 *  - GET                 /academy/quizzes/lesson/{lesson_id}
 *  - POST|PUT            /academy/quizzes/{quiz_id}
 *  - POST                /academy/quizzes/{quiz_id}/questions
 *  - DELETE              /academy/questions/{question_id}
 *  - POST                /academy/quizzes/{quiz_id}/start
 *  - POST                /academy/attempts/{attempt_id}/submit
 *  - GET                 /academy/attempts
 *  - POST                /academy/attempts/{attempt_id}/grade
 *  - GET                 /academy/submissions
 *  - POST                /academy/lessons/{lesson_id}/submit
 *  - POST                /academy/submissions/{submission_id}/grade
 *  - GET                 /academy/submissions/{submission_id}/download
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy\API
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Rest_Quizzes {

	const NS = 'aura/v1';

	/**
	 * Registra el hook de REST API.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registra todas las rutas de quizzes y tareas.
	 */
	public static function register_routes(): void {
		$ns = self::NS;

		// ── Gestión de Quizzes y Preguntas ────────────────────────
		register_rest_route( $ns, '/academy/quizzes/lesson/(?P<lesson_id>\d+)', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_quiz_by_lesson' ),
			'permission_callback' => array( __CLASS__, 'can_manage_lesson_quiz' ),
		) );

		register_rest_route( $ns, '/academy/quizzes/(?P<quiz_id>\d+)', array(
			'methods'             => WP_REST_Server::EDITABLE,
			'callback'            => array( __CLASS__, 'update_quiz' ),
			'permission_callback' => array( __CLASS__, 'can_manage_quiz' ),
		) );

		register_rest_route( $ns, '/academy/quizzes/(?P<quiz_id>\d+)/questions', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'save_question' ),
			'permission_callback' => array( __CLASS__, 'can_manage_quiz' ),
		) );

		register_rest_route( $ns, '/academy/questions/(?P<question_id>\d+)', array(
			'methods'             => WP_REST_Server::DELETABLE,
			'callback'            => array( __CLASS__, 'delete_question' ),
			'permission_callback' => array( __CLASS__, 'can_manage_question' ),
		) );

		// ── Ejecución y Calificación de Intentos ──────────────────
		register_rest_route( $ns, '/academy/quizzes/(?P<quiz_id>\d+)/start', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'start_attempt' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/attempts/(?P<attempt_id>\d+)/submit', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'submit_attempt' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/attempts', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'list_attempts' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/attempts/(?P<attempt_id>\d+)/grade', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'grade_attempt' ),
			'permission_callback' => array( __CLASS__, 'can_grade_attempt' ),
		) );

		// ── Entregas y Evaluación de Tareas ───────────────────────
		register_rest_route( $ns, '/academy/submissions', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'list_submissions' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/lessons/(?P<lesson_id>\d+)/submit', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'submit_assignment' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/submissions/(?P<submission_id>\d+)/grade', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'grade_submission' ),
			'permission_callback' => array( __CLASS__, 'can_grade_submission' ),
		) );

		register_rest_route( $ns, '/academy/submissions/(?P<submission_id>\d+)/download', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'download_submission_file' ),
			'permission_callback' => 'is_user_logged_in',
		) );
	}

	// ─────────────────────────────────────────────────────────────
	// PERMISSION CALLBACKS
	// ─────────────────────────────────────────────────────────────

	public static function can_manage_lesson_quiz( WP_REST_Request $request ): bool {
		$lesson = Aura_Academy_Courses::get_lesson( (int) $request['lesson_id'] );
		return $lesson && (
			Aura_Academy_Roles::user_can_manage_course( (int) $lesson->course_id )
			|| Aura_Academy_Roles::user_can_grade_course( (int) $lesson->course_id )
		);
	}

	public static function can_manage_quiz( WP_REST_Request $request ): bool {
		$quiz = Aura_Academy_Quizzes::get_quiz( (int) $request['quiz_id'], false );
		return $quiz && Aura_Academy_Roles::user_can_manage_course( (int) $quiz->course_id );
	}

	public static function can_manage_question( WP_REST_Request $request ): bool {
		global $wpdb;
		$qid     = (int) $request['question_id'];
		$quiz_id = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT quiz_id FROM `{$wpdb->prefix}aura_academy_quiz_questions` WHERE id = %d LIMIT 1",
			$qid
		) );
		if ( ! $quiz_id ) {
			return false;
		}
		$quiz = Aura_Academy_Quizzes::get_quiz( $quiz_id, false );
		return $quiz && Aura_Academy_Roles::user_can_manage_course( (int) $quiz->course_id );
	}

	public static function can_grade_attempt( WP_REST_Request $request ): bool {
		$attempt = Aura_Academy_Quizzes::get_attempt( (int) $request['attempt_id'] );
		if ( ! $attempt ) {
			return false;
		}
		$quiz = Aura_Academy_Quizzes::get_quiz( (int) $attempt->quiz_id, false );
		return $quiz && Aura_Academy_Roles::user_can_grade_course( (int) $quiz->course_id );
	}

	public static function can_grade_submission( WP_REST_Request $request ): bool {
		$sub = Aura_Academy_Assignments::get( (int) $request['submission_id'] );
		return $sub && Aura_Academy_Roles::user_can_grade_course( (int) $sub->course_id );
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: GESTIÓN QUIZZES
	// ─────────────────────────────────────────────────────────────

	public static function get_quiz_by_lesson( WP_REST_Request $request ): WP_REST_Response {
		$lesson_id = (int) $request['lesson_id'];
		$lesson    = Aura_Academy_Courses::get_lesson( $lesson_id );
		if ( ! $lesson ) {
			return new WP_REST_Response( array( 'message' => __( 'Lección no encontrada.', 'aura-suite' ) ), 404 );
		}

		$quiz = Aura_Academy_Quizzes::get_quiz_by_lesson( $lesson_id, true, false );
		if ( ! $quiz ) {
			$qid = Aura_Academy_Quizzes::create_quiz( $lesson_id, (int) $lesson->course_id, array( 'title' => $lesson->title ) );
			if ( is_wp_error( $qid ) ) {
				return new WP_REST_Response( array( 'message' => $qid->get_error_message() ), 400 );
			}
			$quiz = Aura_Academy_Quizzes::get_quiz( $qid, true, false );
		}

		return new WP_REST_Response( $quiz, 200 );
	}

	public static function update_quiz( WP_REST_Request $request ): WP_REST_Response {
		$quiz_id = (int) $request['quiz_id'];
		$params  = $request->get_json_params() ?: $request->get_body_params();
		$res     = Aura_Academy_Quizzes::update_quiz( $quiz_id, (array) $params );

		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'quiz'    => Aura_Academy_Quizzes::get_quiz( $quiz_id, true, false ),
		), 200 );
	}

	public static function save_question( WP_REST_Request $request ): WP_REST_Response {
		$quiz_id = (int) $request['quiz_id'];
		$params  = $request->get_json_params() ?: $request->get_body_params();
		$res     = Aura_Academy_Quizzes::save_question( $quiz_id, (array) $params );

		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success'     => true,
			'question_id' => $res,
			'questions'   => Aura_Academy_Quizzes::get_questions( $quiz_id, false ),
		), 200 );
	}

	public static function delete_question( WP_REST_Request $request ): WP_REST_Response {
		Aura_Academy_Quizzes::delete_question( (int) $request['question_id'] );
		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: INTENTOS DE QUIZ
	// ─────────────────────────────────────────────────────────────

	public static function start_attempt( WP_REST_Request $request ): WP_REST_Response {
		$quiz_id = (int) $request['quiz_id'];
		$uid     = get_current_user_id();
		$quiz    = Aura_Academy_Quizzes::get_quiz( $quiz_id, false );

		if ( ! $quiz ) {
			return new WP_REST_Response( array( 'message' => __( 'Quiz no encontrado.', 'aura-suite' ) ), 404 );
		}

		$lesson   = Aura_Academy_Courses::get_lesson( (int) $quiz->lesson_id );
		$course   = Aura_Academy_Courses::get( (int) $quiz->course_id, false );
		$is_staff = $uid > 0 && ( Aura_Academy_Roles::is_admin( $uid ) || Aura_Academy_Roles::is_course_instructor( (int) $quiz->course_id, $uid ) );
		if ( ! $lesson || ! $course || ( ( 'published' !== $course->status || 'published' !== $lesson->status ) && ! $is_staff ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Evaluación no disponible.', 'aura-suite' ) ), 404 );
		}

		$access = Aura_Academy_Courses::check_lesson_access( (int) $quiz->lesson_id, $uid );
		if ( empty( $access['allowed'] ) ) {
			return new WP_REST_Response( array( 'message' => $access['reason'], 'code' => $access['code'] ), 403 );
		}

		$enrollment = Aura_Academy_Enrollments::get_by_course_user( (int) $quiz->course_id, $uid );
		if ( ! $enrollment || ! in_array( $enrollment->status, array( 'active', 'completed' ), true ) ) {
			$course = Aura_Academy_Courses::get( (int) $quiz->course_id, false );
			if ( $course && 'open' === $course->access_mode && $uid > 0 ) {
				$eid = Aura_Academy_Enrollments::enroll( (int) $quiz->course_id, $uid, array(
					'source'         => 'self',
					'status'         => 'active',
					'check_capacity' => false,
				) );
				if ( ! is_wp_error( $eid ) ) {
					$enrollment = Aura_Academy_Enrollments::get( $eid );
				}
			}
		}
		if ( ! $enrollment || ! in_array( $enrollment->status, array( 'active', 'completed' ), true ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Debes estar matriculado para presentar esta evaluación.', 'aura-suite' ) ), 403 );
		}

		$attempt = Aura_Academy_Quizzes::start_attempt( $quiz_id, (int) $enrollment->id, $uid );
		if ( is_wp_error( $attempt ) ) {
			return new WP_REST_Response( array( 'message' => $attempt->get_error_message(), 'code' => $attempt->get_error_code() ), 400 );
		}

		return new WP_REST_Response( $attempt, 201 );
	}

	public static function submit_attempt( WP_REST_Request $request ): WP_REST_Response {
		$attempt_id = (int) $request['attempt_id'];
		$uid        = get_current_user_id();
		$params     = $request->get_json_params() ?: $request->get_body_params();
		$answers    = is_array( $params['answers'] ?? null ) ? $params['answers'] : array();

		$res = Aura_Academy_Quizzes::submit_attempt( $attempt_id, $answers, $uid );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message(), 'code' => $res->get_error_code() ), 400 );
		}

		$quiz       = Aura_Academy_Quizzes::get_quiz( (int) $res->quiz_id, false );
		$enrollment = Aura_Academy_Enrollments::get( (int) $res->enrollment_id );

		return new WP_REST_Response( array(
			'attempt'    => $res,
			'enrollment' => $enrollment,
			'show_answers' => $quiz ? $quiz->show_correct_answers : false,
		), 200 );
	}

	public static function list_attempts( WP_REST_Request $request ): WP_REST_Response {
		$uid       = get_current_user_id();
		$course_id = absint( $request->get_param( 'course_id' ) );
		$quiz_id   = absint( $request->get_param( 'quiz_id' ) );
		$status    = sanitize_key( (string) $request->get_param( 'status' ) );

		$is_grader = Aura_Academy_Roles::can_grade( $uid ) || Aura_Academy_Roles::can_view( $uid );
		$filters   = array(
			'course_id' => $course_id,
			'quiz_id'   => $quiz_id,
			'status'    => $status,
			'limit'     => min( 100, max( 1, absint( $request->get_param( 'limit' ) ?: 50 ) ) ),
		);

		if ( ! $is_grader ) {
			$filters['user_id'] = $uid;
		} elseif ( ! empty( $request->get_param( 'user_id' ) ) ) {
			$filters['user_id'] = absint( $request->get_param( 'user_id' ) );
		}

		$items = Aura_Academy_Quizzes::get_attempts( $filters );
		if ( $is_grader && ! Aura_Academy_Roles::is_admin( $uid ) ) {
			$items = array_values( array_filter( $items, fn( $a ) => Aura_Academy_Roles::user_can_grade_course( (int) $a->course_id, $uid ) ) );
		}

		return new WP_REST_Response( array( 'items' => $items ), 200 );
	}

	public static function grade_attempt( WP_REST_Request $request ): WP_REST_Response {
		$attempt_id    = (int) $request['attempt_id'];
		$params        = $request->get_json_params() ?: $request->get_body_params();
		$manual_scores = is_array( $params['scores'] ?? null ) ? $params['scores'] : (array) ( $params['manual_scores'] ?? array() );
		$feedback      = (string) ( $params['feedback'] ?? '' );

		$res = Aura_Academy_Quizzes::grade_attempt( $attempt_id, $manual_scores, $feedback );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'attempt' => $res,
			'message' => __( 'Evaluación calificada correctamente.', 'aura-suite' ),
		), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: TAREAS Y ENTREGAS
	// ─────────────────────────────────────────────────────────────

	public static function list_submissions( WP_REST_Request $request ): WP_REST_Response {
		$uid       = get_current_user_id();
		$is_grader = Aura_Academy_Roles::can_grade( $uid ) || Aura_Academy_Roles::can_view( $uid );

		$filters = array(
			'course_id' => absint( $request->get_param( 'course_id' ) ),
			'lesson_id' => absint( $request->get_param( 'lesson_id' ) ),
			'status'    => sanitize_key( (string) $request->get_param( 'status' ) ),
			'limit'     => min( 100, max( 1, absint( $request->get_param( 'limit' ) ?: 50 ) ) ),
		);

		if ( ! $is_grader ) {
			$filters['user_id'] = $uid;
		} elseif ( ! empty( $request->get_param( 'user_id' ) ) ) {
			$filters['user_id'] = absint( $request->get_param( 'user_id' ) );
		}

		$items = Aura_Academy_Assignments::get_list( $filters );
		if ( $is_grader && ! Aura_Academy_Roles::is_admin( $uid ) ) {
			$items = array_values( array_filter( $items, fn( $s ) => Aura_Academy_Roles::user_can_grade_course( (int) $s->course_id, $uid ) ) );
		}

		return new WP_REST_Response( array( 'items' => $items ), 200 );
	}

	public static function submit_assignment( WP_REST_Request $request ): WP_REST_Response {
		$lesson_id = (int) $request['lesson_id'];
		$uid       = get_current_user_id();
		$lesson    = Aura_Academy_Courses::get_lesson( $lesson_id );

		if ( ! $lesson || 'assignment' !== $lesson->item_type ) {
			return new WP_REST_Response( array( 'message' => __( 'La tarea no existe.', 'aura-suite' ) ), 404 );
		}

		$course   = Aura_Academy_Courses::get( (int) $lesson->course_id, false );
		$is_staff = $uid > 0 && ( Aura_Academy_Roles::is_admin( $uid ) || Aura_Academy_Roles::is_course_instructor( (int) $lesson->course_id, $uid ) );
		if ( ! $course || ( ( 'published' !== $course->status || 'published' !== $lesson->status ) && ! $is_staff ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Tarea no disponible.', 'aura-suite' ) ), 404 );
		}

		$access = Aura_Academy_Courses::check_lesson_access( $lesson_id, $uid );
		if ( empty( $access['allowed'] ) ) {
			return new WP_REST_Response( array( 'message' => $access['reason'], 'code' => $access['code'] ), 403 );
		}

		$enrollment = Aura_Academy_Enrollments::get_by_course_user( (int) $lesson->course_id, $uid );
		if ( ! $enrollment || ! in_array( $enrollment->status, array( 'active', 'completed' ), true ) ) {
			$course = Aura_Academy_Courses::get( (int) $lesson->course_id, false );
			if ( $course && 'open' === $course->access_mode && $uid > 0 ) {
				$eid = Aura_Academy_Enrollments::enroll( (int) $lesson->course_id, $uid, array(
					'source'         => 'self',
					'status'         => 'active',
					'check_capacity' => false,
				) );
				if ( ! is_wp_error( $eid ) ) {
					$enrollment = Aura_Academy_Enrollments::get( $eid );
				}
			}
		}
		if ( ! $enrollment || ! in_array( $enrollment->status, array( 'active', 'completed' ), true ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Debes estar matriculado para entregar esta tarea.', 'aura-suite' ) ), 403 );
		}

		$params       = $request->get_json_params() ?: $request->get_body_params();
		$content_text = (string) ( $params['content_text'] ?? $request->get_param( 'content_text' ) ?? '' );
		$file_params  = $request->get_file_params();
		$files        = $file_params['files'] ?? $file_params['file'] ?? array();

		$res = Aura_Academy_Assignments::submit( $lesson_id, (int) $enrollment->id, $uid, $content_text, is_array( $files ) ? $files : array() );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message(), 'code' => $res->get_error_code() ), 400 );
		}

		return new WP_REST_Response( array(
			'success'    => true,
			'submission' => $res,
			'message'    => __( 'Tarea entregada correctamente.', 'aura-suite' ),
		), 201 );
	}

	public static function grade_submission( WP_REST_Request $request ): WP_REST_Response {
		$submission_id = (int) $request['submission_id'];
		$params        = $request->get_json_params() ?: $request->get_body_params();

		$score     = (float) ( $params['score'] ?? 0 );
		$max_score = (float) ( $params['max_score'] ?? 100 );
		$status    = sanitize_key( (string) ( $params['status'] ?? 'passed' ) );
		$feedback  = (string) ( $params['feedback'] ?? '' );

		$res = Aura_Academy_Assignments::grade( $submission_id, $score, $max_score, $status, $feedback );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success'    => true,
			'submission' => $res,
			'message'    => __( 'Entrega calificada correctamente.', 'aura-suite' ),
		), 200 );
	}

	public static function download_submission_file( WP_REST_Request $request ) {
		$submission_id = (int) $request['submission_id'];
		$file_index    = absint( $request->get_param( 'file_index' ) );
		$mode          = sanitize_key( (string) ( $request->get_param( 'mode' ) ?: 'download' ) );

		$row = Aura_Academy_Assignments::get( $submission_id );
		if ( ! $row ) {
			return new WP_REST_Response( array( 'message' => __( 'Entrega no encontrada.', 'aura-suite' ) ), 404 );
		}

		$uid        = get_current_user_id();
		$can_access = ( (int) $row->user_id === $uid ) || Aura_Academy_Roles::user_can_grade_course( (int) $row->course_id, $uid );
		if ( ! $can_access ) {
			return new WP_REST_Response( array( 'message' => __( 'Sin permisos para descargar este archivo.', 'aura-suite' ) ), 403 );
		}

		$file_meta = $row->files[ $file_index ] ?? null;
		if ( ! is_array( $file_meta ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Archivo no encontrado.', 'aura-suite' ) ), 404 );
		}

		$bytes = Aura_Academy_Assignments::read_file_bytes( $file_meta );
		if ( false === $bytes ) {
			return new WP_REST_Response( array( 'message' => __( 'No se pudo recuperar el archivo.', 'aura-suite' ) ), 404 );
		}

		$mime       = (string) ( $file_meta['mime_type'] ?? 'application/octet-stream' );
		$filename   = sanitize_file_name( (string) ( $file_meta['original_filename'] ?? ( 'entrega-' . $submission_id ) ) );
		$can_inline = ( 0 === strpos( $mime, 'image/' ) || 'application/pdf' === $mime || 'text/plain' === $mime );
		$disp       = ( 'inline' === $mode && $can_inline ) ? 'inline' : 'attachment';

		if ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . strlen( $bytes ) );
		header( 'Content-Disposition: ' . $disp . '; filename="' . $filename . '"' );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}
