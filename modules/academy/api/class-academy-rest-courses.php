<?php
/**
 * REST API — Cursos, Currículum, Prerrequisitos y Catálogo Público
 *
 * Endpoints bajo `/aura/v1/academy/`:
 *  - GET/POST            /academy/courses
 *  - GET/POST/PUT/DELETE /academy/courses/{id}
 *  - GET                 /academy/courses/linkable
 *  - POST/PUT            /academy/courses/{id}/prerequisites
 *  - POST/PUT            /academy/courses/{id}/links
 *  - GET                 /academy/courses/{id}/curriculum
 *  - POST                /academy/courses/{id}/sections
 *  - POST                /academy/courses/{id}/sections/reorder
 *  - POST/PUT/DELETE     /academy/sections/{section_id}
 *  - POST                /academy/sections/{section_id}/lessons
 *  - POST                /academy/sections/{section_id}/lessons/reorder
 *  - GET/POST/PUT/DELETE /academy/lessons/{lesson_id}
 *  - GET                 /academy/catalog
 *  - GET                 /academy/catalog/{slug}
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy\API
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Rest_Courses {

	const NS = 'aura/v1';

	/**
	 * Registra el hook de REST API.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registra las rutas de cursos, currículum y catálogo público.
	 */
	public static function register_routes(): void {
		$ns = self::NS;

		register_rest_route( $ns, '/academy/courses', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_courses' ),
				'permission_callback' => array( __CLASS__, 'can_view' ),
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_course' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			),
		) );

		register_rest_route( $ns, '/academy/courses/linkable', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_linkable_resources' ),
			'permission_callback' => array( __CLASS__, 'can_view' ),
		) );

		register_rest_route( $ns, '/academy/courses/(?P<id>\d+)', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_course' ),
				'permission_callback' => array( __CLASS__, 'can_view_course' ),
			),
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( __CLASS__, 'update_course' ),
				'permission_callback' => array( __CLASS__, 'can_manage_course' ),
			),
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'delete_course' ),
				'permission_callback' => array( __CLASS__, 'can_manage_course' ),
			),
		) );

		register_rest_route( $ns, '/academy/courses/(?P<id>\d+)/prerequisites', array(
			'methods'             => WP_REST_Server::EDITABLE,
			'callback'            => array( __CLASS__, 'set_prerequisites' ),
			'permission_callback' => array( __CLASS__, 'can_manage_course' ),
		) );

		register_rest_route( $ns, '/academy/courses/(?P<id>\d+)/links', array(
			'methods'             => WP_REST_Server::EDITABLE,
			'callback'            => array( __CLASS__, 'set_links' ),
			'permission_callback' => array( __CLASS__, 'can_manage_course' ),
		) );

		register_rest_route( $ns, '/academy/courses/(?P<id>\d+)/curriculum', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_curriculum' ),
			'permission_callback' => array( __CLASS__, 'can_view_course' ),
		) );

		register_rest_route( $ns, '/academy/courses/(?P<id>\d+)/sections', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'create_section' ),
			'permission_callback' => array( __CLASS__, 'can_manage_course' ),
		) );

		register_rest_route( $ns, '/academy/courses/(?P<id>\d+)/sections/reorder', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'reorder_sections' ),
			'permission_callback' => array( __CLASS__, 'can_manage_course' ),
		) );

		register_rest_route( $ns, '/academy/sections/(?P<section_id>\d+)', array(
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( __CLASS__, 'update_section' ),
				'permission_callback' => array( __CLASS__, 'can_manage_section' ),
			),
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'delete_section' ),
				'permission_callback' => array( __CLASS__, 'can_manage_section' ),
			),
		) );

		register_rest_route( $ns, '/academy/sections/(?P<section_id>\d+)/lessons', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'create_lesson' ),
			'permission_callback' => array( __CLASS__, 'can_manage_section' ),
		) );

		register_rest_route( $ns, '/academy/sections/(?P<section_id>\d+)/lessons/reorder', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'reorder_lessons' ),
			'permission_callback' => array( __CLASS__, 'can_manage_section' ),
		) );

		register_rest_route( $ns, '/academy/lessons/(?P<lesson_id>\d+)', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_lesson' ),
				'permission_callback' => array( __CLASS__, 'can_manage_lesson' ),
			),
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( __CLASS__, 'update_lesson' ),
				'permission_callback' => array( __CLASS__, 'can_manage_lesson' ),
			),
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'delete_lesson' ),
				'permission_callback' => array( __CLASS__, 'can_manage_lesson' ),
			),
		) );

		register_rest_route( $ns, '/academy/catalog', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_public_catalog' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/academy/catalog/(?P<slug>[a-zA-Z0-9_-]+)', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_public_course' ),
			'permission_callback' => '__return_true',
		) );
	}

	// ─────────────────────────────────────────────────────────────
	// PERMISSION CALLBACKS
	// ─────────────────────────────────────────────────────────────

	public static function can_view(): bool {
		return Aura_Academy_Roles::can_view();
	}

	public static function can_manage(): bool {
		return Aura_Academy_Roles::can_manage_courses();
	}

	public static function can_view_course( WP_REST_Request $request ): bool {
		return Aura_Academy_Roles::user_can_view_course_admin( (int) $request['id'] );
	}

	public static function can_manage_course( WP_REST_Request $request ): bool {
		return Aura_Academy_Roles::user_can_manage_course( (int) $request['id'] );
	}

	public static function can_manage_section( WP_REST_Request $request ): bool {
		$course_id = self::get_course_id_from_section( (int) $request['section_id'] );
		return $course_id > 0 && Aura_Academy_Roles::user_can_manage_course( $course_id );
	}

	public static function can_manage_lesson( WP_REST_Request $request ): bool {
		$lesson = Aura_Academy_Courses::get_lesson( (int) $request['lesson_id'] );
		return $lesson && Aura_Academy_Roles::user_can_manage_course( (int) $lesson->course_id );
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: CURSOS
	// ─────────────────────────────────────────────────────────────

	public static function list_courses( WP_REST_Request $request ): WP_REST_Response {
		$filters = array(
			'page'          => max( 1, absint( $request->get_param( 'page' ) ?: 1 ) ),
			'per_page'      => min( 100, max( 1, absint( $request->get_param( 'per_page' ) ?: 25 ) ) ),
			'search'        => sanitize_text_field( (string) $request->get_param( 'search' ) ),
			'status'        => sanitize_key( (string) $request->get_param( 'status' ) ),
			'access_mode'   => sanitize_key( (string) $request->get_param( 'access_mode' ) ),
			'level'         => sanitize_text_field( (string) $request->get_param( 'level' ) ),
			'category_name' => sanitize_text_field( (string) $request->get_param( 'category_name' ) ),
			'area_id'       => absint( $request->get_param( 'area_id' ) ),
			'instructor_id' => absint( $request->get_param( 'instructor_id' ) ),
			'sort_by'       => sanitize_key( (string) $request->get_param( 'sort_by' ) ),
			'sort_dir'      => sanitize_key( (string) $request->get_param( 'sort_dir' ) ),
		);

		return new WP_REST_Response( Aura_Academy_Courses::get_list( $filters ), 200 );
	}

	public static function create_course( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params();
		if ( empty( $params ) ) {
			$params = $request->get_body_params();
		}

		$res = Aura_Academy_Courses::create( (array) $params );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message(), 'code' => $res->get_error_code() ), 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'id'      => $res,
			'course'  => Aura_Academy_Courses::get( $res, true ),
			'message' => __( 'Curso creado correctamente.', 'aura-suite' ),
		), 201 );
	}

	public static function get_course( WP_REST_Request $request ): WP_REST_Response {
		$with_curriculum = $request->has_param( 'with_curriculum' )
			? filter_var( $request->get_param( 'with_curriculum' ), FILTER_VALIDATE_BOOLEAN )
			: true;
		$course          = Aura_Academy_Courses::get( (int) $request['id'], $with_curriculum );
		if ( ! $course ) {
			return new WP_REST_Response( array( 'message' => __( 'Curso no encontrado.', 'aura-suite' ) ), 404 );
		}

		return new WP_REST_Response( $course, 200 );
	}

	public static function update_course( WP_REST_Request $request ): WP_REST_Response {
		$id     = (int) $request['id'];
		$params = $request->get_json_params();
		if ( empty( $params ) ) {
			$params = $request->get_body_params();
		}

		$res = Aura_Academy_Courses::update( $id, (array) $params );
		if ( is_wp_error( $res ) ) {
			$code = 'not_found' === $res->get_error_code() ? 404 : 400;
			return new WP_REST_Response( array( 'message' => $res->get_error_message(), 'code' => $res->get_error_code() ), $code );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'course'  => Aura_Academy_Courses::get( $id, true ),
			'message' => __( 'Curso actualizado correctamente.', 'aura-suite' ),
		), 200 );
	}

	public static function delete_course( WP_REST_Request $request ): WP_REST_Response {
		$hard = (bool) $request->get_param( 'hard' );
		$res  = Aura_Academy_Courses::delete( (int) $request['id'], $hard );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 404 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'message' => __( 'Curso eliminado correctamente.', 'aura-suite' ),
		), 200 );
	}

	public static function get_linkable_resources(): WP_REST_Response {
		global $wpdb;

		$areas = array();
		$t_areas = $wpdb->prefix . 'aura_areas';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_areas ) ) === $t_areas ) {
			$areas = $wpdb->get_results( "SELECT id, name, color FROM `{$t_areas}` WHERE status = 'active' ORDER BY name ASC" ) ?: array();
		}

		$cert_templates = class_exists( 'Aura_Certificates_Templates' )
			? Aura_Certificates_Templates::get_active_templates_for_select()
			: array();

		$courses_list = Aura_Academy_Courses::get_list( array(
			'per_page' => 200,
			'sort_by'  => 'title',
			'sort_dir' => 'ASC',
		) );

		return new WP_REST_Response( array(
			'student_courses'       => Aura_Academy_Courses::get_linkable_student_courses(),
			'cal_programs'          => Aura_Academy_Courses::get_linkable_cal_programs(),
			'areas'                 => $areas,
			'certificate_templates' => $cert_templates,
			'instructors'           => Aura_Academy_Instructors::get_catalog( array( 'status' => 'approved' ) ),
			'courses'               => $courses_list['items'] ?? array(),
		), 200 );
	}

	public static function set_prerequisites( WP_REST_Request $request ): WP_REST_Response {
		$id     = (int) $request['id'];
		$params = $request->get_json_params() ?: $request->get_body_params();
		$ids    = is_array( $params['prerequisites'] ?? null ) ? $params['prerequisites'] : (array) ( $params['required_course_ids'] ?? array() );

		Aura_Academy_Courses::set_prerequisites( $id, $ids );
		return new WP_REST_Response( array(
			'success'       => true,
			'prerequisites' => Aura_Academy_Courses::get_prerequisites( $id ),
		), 200 );
	}

	public static function set_links( WP_REST_Request $request ): WP_REST_Response {
		$id     = (int) $request['id'];
		$params = $request->get_json_params() ?: $request->get_body_params();
		$sc_id  = ! empty( $params['linked_student_course_id'] ) ? absint( $params['linked_student_course_id'] ) : null;
		$cp_id  = ! empty( $params['linked_cal_program_id'] ) ? absint( $params['linked_cal_program_id'] ) : null;

		$res = Aura_Academy_Courses::link_external_programs( $id, $sc_id, $cp_id );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'course'  => Aura_Academy_Courses::get( $id, false ),
		), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: SECCIONES Y LECCIONES
	// ─────────────────────────────────────────────────────────────

	public static function get_curriculum( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( array(
			'sections' => Aura_Academy_Courses::get_curriculum( (int) $request['id'] ),
		), 200 );
	}

	public static function create_section( WP_REST_Request $request ): WP_REST_Response {
		$course_id = (int) $request['id'];
		$params    = $request->get_json_params() ?: $request->get_body_params();
		$res       = Aura_Academy_Courses::create_section( $course_id, (array) $params );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success'    => true,
			'section_id' => $res,
			'sections'   => Aura_Academy_Courses::get_curriculum( $course_id ),
		), 201 );
	}

	public static function update_section( WP_REST_Request $request ): WP_REST_Response {
		$sid    = (int) $request['section_id'];
		$params = $request->get_json_params() ?: $request->get_body_params();
		$res    = Aura_Academy_Courses::update_section( $sid, (array) $params );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	public static function delete_section( WP_REST_Request $request ): WP_REST_Response {
		$res = Aura_Academy_Courses::delete_section( (int) $request['section_id'] );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	public static function reorder_sections( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params() ?: $request->get_body_params();
		$ids    = (array) ( $params['section_ids'] ?? array() );
		Aura_Academy_Courses::reorder_sections( (int) $request['id'], $ids );
		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	public static function create_lesson( WP_REST_Request $request ): WP_REST_Response {
		$sid       = (int) $request['section_id'];
		$course_id = self::get_course_id_from_section( $sid );
		$params    = $request->get_json_params() ?: $request->get_body_params();
		$res       = Aura_Academy_Courses::create_lesson( $course_id, $sid, (array) $params );

		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success'   => true,
			'lesson_id' => $res,
			'lesson'    => Aura_Academy_Courses::get_lesson( $res ),
		), 201 );
	}

	public static function get_lesson( WP_REST_Request $request ): WP_REST_Response {
		$lesson = Aura_Academy_Courses::get_lesson( (int) $request['lesson_id'] );
		if ( ! $lesson ) {
			return new WP_REST_Response( array( 'message' => __( 'Lección no encontrada.', 'aura-suite' ) ), 404 );
		}
		if ( 'quiz' === $lesson->item_type ) {
			$lesson->quiz = Aura_Academy_Quizzes::get_quiz_by_lesson( (int) $lesson->id, true, false );
		}
		return new WP_REST_Response( $lesson, 200 );
	}

	public static function update_lesson( WP_REST_Request $request ): WP_REST_Response {
		$lid    = (int) $request['lesson_id'];
		$params = $request->get_json_params() ?: $request->get_body_params();
		$res    = Aura_Academy_Courses::update_lesson( $lid, (array) $params );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'lesson'  => Aura_Academy_Courses::get_lesson( $lid ),
		), 200 );
	}

	public static function delete_lesson( WP_REST_Request $request ): WP_REST_Response {
		$res = Aura_Academy_Courses::delete_lesson( (int) $request['lesson_id'] );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	public static function reorder_lessons( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params() ?: $request->get_body_params();
		$ids    = (array) ( $params['lesson_ids'] ?? array() );
		Aura_Academy_Courses::reorder_lessons( (int) $request['section_id'], $ids );
		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: CATÁLOGO PÚBLICO
	// ─────────────────────────────────────────────────────────────

	public static function get_public_catalog( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$filters = array(
			'public_only'   => true,
			'page'          => max( 1, absint( $request->get_param( 'page' ) ?: 1 ) ),
			'per_page'      => min( 48, max( 1, absint( $request->get_param( 'per_page' ) ?: 12 ) ) ),
			'search'        => sanitize_text_field( (string) $request->get_param( 'search' ) ),
			'access_mode'   => sanitize_key( (string) $request->get_param( 'access_mode' ) ),
			'level'         => sanitize_text_field( (string) $request->get_param( 'level' ) ),
			'category_name' => sanitize_text_field( (string) $request->get_param( 'category_name' ) ),
			'area_id'       => absint( $request->get_param( 'area_id' ) ),
			'sort_by'       => sanitize_key( (string) $request->get_param( 'sort_by' ) ),
			'sort_dir'      => sanitize_key( (string) $request->get_param( 'sort_dir' ) ),
		);

		$res = Aura_Academy_Courses::get_list( $filters );

		$uid = get_current_user_id();
		if ( $uid > 0 && ! empty( $res['items'] ) ) {
			foreach ( $res['items'] as $course ) {
				$enr = Aura_Academy_Enrollments::get_by_course_user( (int) $course->id, $uid );
				$course->my_enrollment = $enr ? array(
					'id'           => (int) $enr->id,
					'status'       => $enr->status,
					'progress_pct' => $enr->progress_pct,
				) : null;
			}
		}

		$areas   = array();
		$t_areas = $wpdb->prefix . 'aura_areas';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_areas ) ) === $t_areas ) {
			$areas = $wpdb->get_results( "SELECT id, name, color FROM `{$t_areas}` WHERE status = 'active' ORDER BY name ASC" ) ?: array();
		}

		$res['categories'] = Aura_Academy_Courses::get_categories();
		$res['areas']      = $areas;

		return new WP_REST_Response( $res, 200 );
	}

	public static function get_public_course( WP_REST_Request $request ): WP_REST_Response {
		$slug   = sanitize_title( (string) $request['slug'] );
		$uid    = get_current_user_id();
		$course = Aura_Academy_Courses::get_by_slug( $slug, true, $uid ?: null );

		if ( ! $course || ( 'published' !== $course->status && ! Aura_Academy_Roles::user_can_view_course_admin( (int) $course->id ) ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Curso no encontrado.', 'aura-suite' ) ), 404 );
		}

		// Ocultar contenido sensible de lecciones que no sean vista previa en ficha pública.
		if ( ! empty( $course->sections ) ) {
			foreach ( $course->sections as $section ) {
				foreach ( ( $section->lessons ?? array() ) as $lesson ) {
					if ( ! $lesson->is_preview ) {
						$lesson->content_html = null;
						$lesson->video_url    = null;
						$lesson->attachments  = array();
					}
				}
			}
		}

		$enrollment = $uid > 0 ? Aura_Academy_Enrollments::get_by_course_user( (int) $course->id, $uid ) : null;
		$prereq     = $uid > 0 ? Aura_Academy_Courses::check_prerequisites_met( (int) $course->id, $uid ) : array( 'met' => empty( $course->prerequisites ), 'missing' => $course->prerequisites );

		return new WP_REST_Response( array(
			'course'        => $course,
			'enrollment'    => $enrollment,
			'prerequisites' => $prereq,
		), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// HELPERS
	// ─────────────────────────────────────────────────────────────

	private static function get_course_id_from_section( int $section_id ): int {
		global $wpdb;
		if ( $section_id <= 0 ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT course_id FROM `{$wpdb->prefix}aura_academy_sections` WHERE id = %d LIMIT 1",
			$section_id
		) );
	}
}
