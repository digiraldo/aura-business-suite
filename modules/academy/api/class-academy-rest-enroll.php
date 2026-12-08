<?php
/**
 * REST API — Matrículas, Órdenes Offline, Cupones, Instructores y Portales
 *
 * Endpoints bajo `/aura/v1/academy/`:
 *  - GET/POST            /academy/enrollments
 *  - POST                /academy/enrollments/csv
 *  - POST                /academy/enrollments/{id}/status
 *  - POST                /academy/enrollments/{id}/reset-progress
 *  - POST                /academy/enrollments/{id}/issue-certificate
 *  - POST                /academy/courses/{course_id}/self-enroll
 *  - POST                /academy/coupons/validate
 *  - GET/POST            /academy/coupons
 *  - DELETE              /academy/coupons/{id}
 *  - GET                 /academy/orders
 *  - POST                /academy/orders/{id}/pay
 *  - POST                /academy/orders/{id}/cancel
 *  - GET                 /academy/instructors
 *  - POST                /academy/instructors/{user_id}/status
 *  - GET                 /academy/users-search
 *  - GET                 /academy/portal/my-courses
 *  - GET                 /academy/portal/instructor-summary
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy\API
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Rest_Enroll {

	const NS = 'aura/v1';

	/**
	 * Registra el hook de REST API.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registra rutas de matrículas, órdenes, instructores y portales.
	 */
	public static function register_routes(): void {
		$ns = self::NS;

		// ── Matrículas Admin ──────────────────────────────────────
		register_rest_route( $ns, '/academy/enrollments', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_enrollments' ),
				'permission_callback' => array( __CLASS__, 'can_view_enrollments' ),
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_enrollment' ),
				'permission_callback' => array( __CLASS__, 'can_manage_students' ),
			),
		) );

		register_rest_route( $ns, '/academy/enrollments/csv', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'import_csv' ),
			'permission_callback' => array( __CLASS__, 'can_manage_students' ),
		) );

		register_rest_route( $ns, '/academy/enrollments/(?P<id>\d+)/status', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'update_enrollment_status' ),
			'permission_callback' => array( __CLASS__, 'can_manage_students' ),
		) );

		register_rest_route( $ns, '/academy/enrollments/(?P<id>\d+)/reset-progress', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'reset_progress' ),
			'permission_callback' => array( __CLASS__, 'can_manage_students' ),
		) );

		register_rest_route( $ns, '/academy/enrollments/(?P<id>\d+)/issue-certificate', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'issue_certificate' ),
			'permission_callback' => array( __CLASS__, 'can_manage_students' ),
		) );

		// ── Auto-matrícula y Cupones ──────────────────────────────
		register_rest_route( $ns, '/academy/courses/(?P<course_id>\d+)/self-enroll', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'self_enroll' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		// ── Checkout y Webhooks de Pasarelas Online (Extensible) ──
		register_rest_route( $ns, '/academy/courses/(?P<course_id>\d+)/checkout', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'start_gateway_checkout' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/courses/(?P<course_id>\d+)/stripe-checkout', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'start_stripe_checkout_alias' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/payments/(?P<gateway>[a-z0-9_-]+)/verify-return', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'verify_gateway_return' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/payments/(?P<gateway>[a-z0-9_-]+)/webhook', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_payment_webhook' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/academy/coupons/validate', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'validate_coupon' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/coupons', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_coupons' ),
				'permission_callback' => array( __CLASS__, 'can_view_enrollments' ),
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'save_coupon' ),
				'permission_callback' => array( __CLASS__, 'can_manage_students' ),
			),
		) );

		register_rest_route( $ns, '/academy/coupons/(?P<id>\d+)', array(
			'methods'             => WP_REST_Server::DELETABLE,
			'callback'            => array( __CLASS__, 'delete_coupon' ),
			'permission_callback' => array( __CLASS__, 'can_manage_students' ),
		) );

		// ── Órdenes Offline ───────────────────────────────────────
		register_rest_route( $ns, '/academy/orders', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'list_orders' ),
			'permission_callback' => array( __CLASS__, 'can_view_enrollments' ),
		) );

		register_rest_route( $ns, '/academy/orders/(?P<id>\d+)/pay', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'pay_order' ),
			'permission_callback' => array( __CLASS__, 'can_manage_students' ),
		) );

		register_rest_route( $ns, '/academy/orders/(?P<id>\d+)/cancel', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'cancel_order' ),
			'permission_callback' => array( __CLASS__, 'can_manage_students' ),
		) );

		// ── Instructores ──────────────────────────────────────────
		register_rest_route( $ns, '/academy/instructors', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'list_instructors' ),
			'permission_callback' => array( __CLASS__, 'can_view_instructors' ),
		) );

		register_rest_route( $ns, '/academy/instructors/(?P<user_id>\d+)/status', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'update_instructor_status' ),
			'permission_callback' => array( __CLASS__, 'can_manage_instructors' ),
		) );

		register_rest_route( $ns, '/academy/users-search', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'search_users' ),
			'permission_callback' => array( __CLASS__, 'can_search_users' ),
		) );

		// ── Portales Frontend (Alumno / Docente) ──────────────────
		register_rest_route( $ns, '/academy/portal/my-courses', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'portal_my_courses' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		register_rest_route( $ns, '/academy/portal/instructor-summary', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'portal_instructor_summary' ),
			'permission_callback' => array( __CLASS__, 'can_access_instructor_portal' ),
		) );
	}

	// ─────────────────────────────────────────────────────────────
	// PERMISSION CALLBACKS
	// ─────────────────────────────────────────────────────────────

	public static function can_view_enrollments(): bool {
		return Aura_Academy_Roles::can_manage_students() || Aura_Academy_Roles::can_view();
	}

	public static function can_manage_students(): bool {
		return Aura_Academy_Roles::can_manage_students();
	}

	public static function can_view_instructors(): bool {
		return Aura_Academy_Roles::can_manage_instructors() || Aura_Academy_Roles::can_view();
	}

	public static function can_manage_instructors(): bool {
		return Aura_Academy_Roles::can_manage_instructors();
	}

	public static function can_search_users(): bool {
		return Aura_Academy_Roles::can_manage_students()
			|| Aura_Academy_Roles::can_manage_courses()
			|| Aura_Academy_Roles::can_manage_instructors();
	}

	public static function can_access_instructor_portal(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$uid = get_current_user_id();
		return Aura_Academy_Roles::can_grade( $uid )
			|| Aura_Academy_Roles::can_manage_courses( $uid )
			|| ! empty( Aura_Academy_Instructors::get_instructor_courses( $uid ) );
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: MATRÍCULAS
	// ─────────────────────────────────────────────────────────────

	public static function list_enrollments( WP_REST_Request $request ): WP_REST_Response {
		$filters = array(
			'page'      => max( 1, absint( $request->get_param( 'page' ) ?: 1 ) ),
			'per_page'  => min( 100, max( 1, absint( $request->get_param( 'per_page' ) ?: 25 ) ) ),
			'course_id' => absint( $request->get_param( 'course_id' ) ),
			'user_id'   => absint( $request->get_param( 'user_id' ) ),
			'status'    => sanitize_key( (string) $request->get_param( 'status' ) ),
			'source'    => sanitize_key( (string) $request->get_param( 'source' ) ),
			'search'    => sanitize_text_field( (string) $request->get_param( 'search' ) ),
		);

		return new WP_REST_Response( Aura_Academy_Enrollments::get_list( $filters ), 200 );
	}

	public static function create_enrollment( WP_REST_Request $request ): WP_REST_Response {
		$params    = $request->get_json_params() ?: $request->get_body_params();
		$course_id = absint( $params['course_id'] ?? 0 );
		$status    = sanitize_key( (string) ( $params['status'] ?? 'active' ) );
		$expires   = ! empty( $params['expires_at'] ) ? sanitize_text_field( (string) $params['expires_at'] ) : null;

		$user_ids = array();
		if ( ! empty( $params['user_ids'] ) && is_array( $params['user_ids'] ) ) {
			$user_ids = array_unique( array_filter( array_map( 'absint', $params['user_ids'] ) ) );
		} elseif ( ! empty( $params['user_id'] ) ) {
			$user_ids = array( absint( $params['user_id'] ) );
		}

		if ( ! $course_id || empty( $user_ids ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Debes seleccionar un curso y al menos un usuario.', 'aura-suite' ) ), 400 );
		}

		$created = array();
		$errors  = array();

		foreach ( $user_ids as $uid ) {
			$res = Aura_Academy_Enrollments::enroll( $course_id, $uid, array(
				'source'         => 'manual',
				'status'         => $status,
				'expires_at'     => $expires,
				'check_capacity' => false,
			) );
			if ( is_wp_error( $res ) ) {
				$errors[] = $res->get_error_message();
			} else {
				$created[] = $res;
			}
		}

		if ( empty( $created ) ) {
			return new WP_REST_Response( array( 'message' => implode( ' ', $errors ) ?: __( 'No se pudo matricular.', 'aura-suite' ) ), 400 );
		}

		return new WP_REST_Response( array(
			'success'        => true,
			'enrollment_ids' => $created,
			'errors'         => $errors,
			'message'        => sprintf(
				/* translators: %d: cantidad de alumnos matriculados */
				_n( '%d alumno matriculado correctamente.', '%d alumnos matriculados correctamente.', count( $created ), 'aura-suite' ),
				count( $created )
			),
		), 201 );
	}

	public static function import_csv( WP_REST_Request $request ): WP_REST_Response {
		$params    = $request->get_json_params() ?: $request->get_body_params();
		$course_id = absint( $params['course_id'] ?? $request->get_param( 'course_id' ) );
		$csv_text  = (string) ( $params['csv_content'] ?? $request->get_param( 'csv_content' ) ?? '' );

		$files = $request->get_file_params();
		if ( empty( $csv_text ) && ! empty( $files['file']['tmp_name'] ) && file_exists( $files['file']['tmp_name'] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$csv_text = (string) file_get_contents( $files['file']['tmp_name'] );
		}

		if ( ! $course_id || '' === trim( $csv_text ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Debes seleccionar el curso y adjuntar el archivo CSV.', 'aura-suite' ) ), 400 );
		}

		$options = array(
			'create_users' => ! empty( $params['create_users'] ) || ! empty( $request->get_param( 'create_users' ) ),
			'status'       => sanitize_key( (string) ( $params['status'] ?? $request->get_param( 'status' ) ?? 'active' ) ),
		);

		$res = Aura_Academy_Enrollments::bulk_enroll_csv( $course_id, $csv_text, $options );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array_merge( array( 'success' => true ), $res ), 200 );
	}

	public static function update_enrollment_status( WP_REST_Request $request ): WP_REST_Response {
		$id     = (int) $request['id'];
		$params = $request->get_json_params() ?: $request->get_body_params();
		$status = sanitize_key( (string) ( $params['status'] ?? '' ) );

		$res = Aura_Academy_Enrollments::update_status( $id, $status );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success'    => true,
			'enrollment' => Aura_Academy_Enrollments::get( $id ),
			'message'    => __( 'Estado de matrícula actualizado.', 'aura-suite' ),
		), 200 );
	}

	public static function reset_progress( WP_REST_Request $request ): WP_REST_Response {
		$res = Aura_Academy_Progress::reset_progress( (int) $request['id'] );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'message' => __( 'Progreso reiniciado a 0%.', 'aura-suite' ),
		), 200 );
	}

	public static function issue_certificate( WP_REST_Request $request ): WP_REST_Response {
		if ( ! class_exists( 'Aura_Academy_Certificates_Bridge' ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Puente de certificados no disponible.', 'aura-suite' ) ), 500 );
		}

		$res = Aura_Academy_Certificates_Bridge::issue_for_enrollment( (int) $request['id'] );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success'     => true,
			'certificate' => Aura_Academy_Certificates_Bridge::get_certificate_info( (int) $res['certificate_id'] ),
			'message'     => __( 'Certificado emitido correctamente.', 'aura-suite' ),
		), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: AUTO-MATRÍCULA, CUPONES Y ÓRDENES OFFLINE
	// ─────────────────────────────────────────────────────────────

	public static function self_enroll( WP_REST_Request $request ): WP_REST_Response {
		$course_id   = (int) $request['course_id'];
		$uid         = get_current_user_id();
		$params      = $request->get_json_params() ?: $request->get_body_params();
		$coupon_code = sanitize_text_field( (string) ( $params['coupon_code'] ?? '' ) );

		$order_data = array(
			'payment_method' => sanitize_key( (string) ( $params['payment_method'] ?? 'offline' ) ),
			'reference'      => sanitize_text_field( (string) ( $params['reference'] ?? '' ) ),
			'notes'          => sanitize_textarea_field( (string) ( $params['notes'] ?? '' ) ),
		);

		$res = Aura_Academy_Enrollments::self_enroll( $course_id, $uid, $coupon_code, $order_data );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message(), 'code' => $res->get_error_code() ), 400 );
		}

		return new WP_REST_Response( array_merge( array( 'success' => true ), $res ), 200 );
	}

	/**
	 * Alias directo `/academy/courses/{course_id}/stripe-checkout` hacia `start_gateway_checkout`.
	 */
	public static function start_stripe_checkout_alias( WP_REST_Request $request ): WP_REST_Response {
		$request->set_param( 'gateway', 'stripe' );
		return self::start_gateway_checkout( $request );
	}

	/**
	 * Inicia una sesión de pago online para cualquier pasarela registrada (Stripe, futuro Mercado Pago/PayPal/Wompi).
	 */
	public static function start_gateway_checkout( WP_REST_Request $request ): WP_REST_Response {
		$course_id   = (int) $request['course_id'];
		$uid         = get_current_user_id();
		$params      = $request->get_json_params() ?: $request->get_body_params();
		$params      = is_array( $params ) ? $params : array();
		$gateway_id  = sanitize_key( (string) ( $params['gateway'] ?? $request->get_param( 'gateway' ) ?? 'stripe' ) ) ?: 'stripe';
		$coupon_code = sanitize_text_field( (string) ( $params['coupon_code'] ?? '' ) );

		$gw = class_exists( 'Aura_Academy_Gateways_Manager' ) ? Aura_Academy_Gateways_Manager::get( $gateway_id ) : null;
		if ( ! $gw || ! $gw->is_ready() ) {
			return new WP_REST_Response( array(
				'message' => __( 'La pasarela de pago seleccionada no está activa o configurada.', 'aura-suite' ),
				'code'    => 'gateway_unavailable',
			), 400 );
		}

		$user = get_userdata( $uid );
		if ( ! $user instanceof WP_User ) {
			return new WP_REST_Response( array( 'message' => __( 'Debes iniciar sesión para continuar.', 'aura-suite' ) ), 401 );
		}

		$course = Aura_Academy_Courses::get( $course_id, false );
		if ( ! $course || 'published' !== $course->status ) {
			return new WP_REST_Response( array( 'message' => __( 'El curso no está disponible para compra.', 'aura-suite' ) ), 404 );
		}

		if ( 'paid' !== $course->access_mode ) {
			return new WP_REST_Response( array( 'message' => __( 'Este curso no requiere pago en línea.', 'aura-suite' ) ), 400 );
		}

		$existing = Aura_Academy_Enrollments::get_by_course_user( $course_id, $uid );
		if ( $existing && in_array( $existing->status, array( 'active', 'completed' ), true ) ) {
			return new WP_REST_Response( array(
				'success'       => true,
				'action'        => 'already_enrolled',
				'enrollment_id' => (int) $existing->id,
				'classroom_url' => Aura_Academy_Frontend::get_classroom_url( $course->slug ),
			), 200 );
		}

		$prereq = Aura_Academy_Courses::check_prerequisites_met( $course_id, $uid );
		if ( ! $prereq['met'] ) {
			return new WP_REST_Response( array( 'message' => __( 'Debes completar primero los cursos prerrequisito.', 'aura-suite' ) ), 400 );
		}

		if ( $course->capacity > 0 ) {
			global $wpdb;
			$t_enroll = $wpdb->prefix . Aura_Academy_Enrollments::TABLE;
			$cnt      = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM `{$t_enroll}` WHERE course_id = %d AND status IN ('active','completed')",
				$course_id
			) );
			if ( $cnt >= $course->capacity ) {
				return new WP_REST_Response( array( 'message' => __( 'El curso ha alcanzado su cupo máximo.', 'aura-suite' ) ), 400 );
			}
		}

		$price        = (float) $course->effective_price;
		$final_amount = $price;
		if ( '' !== trim( $coupon_code ) ) {
			$check = Aura_Academy_Enrollments::validate_coupon( $coupon_code, $course_id, $price );
			if ( is_wp_error( $check ) ) {
				return new WP_REST_Response( array( 'message' => $check->get_error_message(), 'code' => $check->get_error_code() ), 400 );
			}
			$final_amount = (float) $check['final_amount'];
		}

		// Si el cupón cubre el 100%, matricular directo sin pasar por pasarela.
		if ( $final_amount <= 0 ) {
			$enrollment_id = Aura_Academy_Enrollments::enroll( $course_id, $uid, array(
				'source' => 'self',
				'status' => 'active',
			) );
			if ( is_wp_error( $enrollment_id ) ) {
				return new WP_REST_Response( array( 'message' => $enrollment_id->get_error_message() ), 400 );
			}
			if ( '' !== trim( $coupon_code ) ) {
				Aura_Academy_Enrollments::increment_coupon_use( $coupon_code );
			}
			return new WP_REST_Response( array(
				'success'       => true,
				'action'        => 'enrolled',
				'enrollment_id' => $enrollment_id,
				'classroom_url' => Aura_Academy_Frontend::get_classroom_url( $course->slug ),
			), 200 );
		}

		// Cancelar sesiones pendientes previas del mismo usuario/curso en la misma pasarela para permitir reintentos limpios.
		Aura_Academy_Enrollments::cancel_pending_gateway_orders( $course_id, $uid, $gateway_id );

		$order_id = Aura_Academy_Enrollments::create_offline_order( $course_id, $uid, array(
			'coupon_code'    => $coupon_code,
			'payment_method' => $gateway_id,
			'notes'          => sprintf( __( 'Checkout iniciado vía %s', 'aura-suite' ), $gw->get_label() ),
		) );

		if ( is_wp_error( $order_id ) ) {
			return new WP_REST_Response( array( 'message' => $order_id->get_error_message() ), 400 );
		}

		$course_url  = Aura_Academy_Frontend::get_course_url( $course->slug );
		$success_url = add_query_arg( array(
			'aura_gateway' => $gateway_id,
			'order_id'     => (int) $order_id,
		), $course_url );
		if ( 'stripe' === $gateway_id ) {
			$success_url .= ( false === strpos( $success_url, '?' ) ? '?' : '&' ) . 'stripe_session_id={CHECKOUT_SESSION_ID}';
		}

		$cancel_url = add_query_arg( array(
			'aura_payment_cancel' => 1,
			'aura_gateway'        => $gateway_id,
			'order_id'            => (int) $order_id,
		), $course_url );

		$checkout = $gw->create_checkout( $course, (int) $order_id, $user, $final_amount, $success_url, $cancel_url );
		if ( is_wp_error( $checkout ) ) {
			Aura_Academy_Enrollments::cancel_order( (int) $order_id, $checkout->get_error_message() );
			return new WP_REST_Response( array(
				'message' => $checkout->get_error_message(),
				'code'    => $checkout->get_error_code(),
			), 400 );
		}

		if ( ! empty( $checkout['session_id'] ) ) {
			Aura_Academy_Enrollments::set_order_reference( (int) $order_id, (string) $checkout['session_id'] );
		}

		Aura_Academy_Audit::log( 'gateway_checkout_created', 'order', (int) $order_id, array(
			'gateway'    => $gateway_id,
			'course_id'  => $course_id,
			'amount'     => $final_amount,
			'session_id' => $checkout['session_id'] ?? '',
		) );

		return new WP_REST_Response( array(
			'success'      => true,
			'action'       => 'gateway_redirect',
			'gateway'      => $gateway_id,
			'order_id'     => (int) $order_id,
			'session_id'   => (string) ( $checkout['session_id'] ?? '' ),
			'checkout_url' => (string) $checkout['checkout_url'],
		), 200 );
	}

	/**
	 * Helper reutilizable para confirmar una orden al regresar desde la pasarela (`success_url`).
	 *
	 * @return array|WP_Error
	 */
	public static function confirm_gateway_return_for_order( string $gateway_id, int $order_id, int $user_id, array $params ) {
		$gateway_id = sanitize_key( $gateway_id );
		$gw         = class_exists( 'Aura_Academy_Gateways_Manager' ) ? Aura_Academy_Gateways_Manager::get( $gateway_id ) : null;
		if ( ! $gw || ! $gw->is_enabled() ) {
			return new WP_Error( 'gateway_unavailable', __( 'Pasarela de pago no disponible.', 'aura-suite' ) );
		}

		$order = Aura_Academy_Enrollments::get_order( $order_id );
		if ( ! $order || (int) $order->user_id !== $user_id ) {
			return new WP_Error( 'order_forbidden', __( 'Orden no encontrada o sin acceso.', 'aura-suite' ) );
		}

		if ( 'paid' === $order->status ) {
			return array(
				'paid'         => true,
				'already_paid' => true,
				'order_id'     => $order_id,
			);
		}

		$verify = $gw->verify_return( $params, $order );
		if ( is_wp_error( $verify ) ) {
			return $verify;
		}

		if ( empty( $verify['paid'] ) ) {
			return array(
				'paid'     => false,
				'order_id' => $order_id,
			);
		}

		if ( ! empty( $verify['gateway_ref'] ) ) {
			Aura_Academy_Enrollments::set_order_reference( $order_id, (string) $verify['gateway_ref'] );
		}

		$paid_res = Aura_Academy_Enrollments::mark_order_paid( $order_id, null );
		if ( is_wp_error( $paid_res ) ) {
			return $paid_res;
		}

		Aura_Academy_Audit::log( 'gateway_return_confirmed', 'order', $order_id, array(
			'gateway'     => $gateway_id,
			'gateway_ref' => $verify['gateway_ref'] ?? '',
		) );

		return array(
			'paid'         => true,
			'already_paid' => false,
			'order_id'     => $order_id,
			'gateway_ref'  => (string) ( $verify['gateway_ref'] ?? '' ),
		);
	}

	public static function verify_gateway_return( WP_REST_Request $request ): WP_REST_Response {
		$gateway_id = sanitize_key( (string) $request['gateway'] );
		$params     = $request->get_json_params() ?: $request->get_body_params();
		$params     = is_array( $params ) ? $params : array();
		$order_id   = absint( $params['order_id'] ?? 0 );
		$uid        = get_current_user_id();

		$res = self::confirm_gateway_return_for_order( $gateway_id, $order_id, $uid, $params );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message(), 'code' => $res->get_error_code() ), 400 );
		}

		return new WP_REST_Response( array_merge( array( 'success' => true ), $res ), 200 );
	}

	/**
	 * Endpoint público Webhook autenticado criptográficamente por cada pasarela.
	 */
	public static function handle_payment_webhook( WP_REST_Request $request ): WP_REST_Response {
		$gateway_id = sanitize_key( (string) $request['gateway'] );
		$gw         = class_exists( 'Aura_Academy_Gateways_Manager' ) ? Aura_Academy_Gateways_Manager::get( $gateway_id ) : null;
		if ( ! $gw || ! $gw->is_enabled() ) {
			return new WP_REST_Response( array( 'message' => __( 'Pasarela no habilitada.', 'aura-suite' ) ), 404 );
		}

		$res = $gw->handle_webhook( $request );
		if ( is_wp_error( $res ) ) {
			$err_data = $res->get_error_data();
			$status   = ( is_array( $err_data ) && ! empty( $err_data['status'] ) ) ? (int) $err_data['status'] : 400;
			return new WP_REST_Response( array(
				'received' => false,
				'code'     => $res->get_error_code(),
				'message'  => $res->get_error_message(),
			), $status );
		}

		$code = ! empty( $res['status_code'] ) ? (int) $res['status_code'] : 200;
		return new WP_REST_Response( array_merge( array( 'received' => true ), $res ), $code );
	}

	public static function validate_coupon( WP_REST_Request $request ): WP_REST_Response {
		$params    = $request->get_json_params() ?: $request->get_body_params();
		$code      = sanitize_text_field( (string) ( $params['code'] ?? '' ) );
		$course_id = absint( $params['course_id'] ?? 0 );

		$course = Aura_Academy_Courses::get( $course_id, false );
		if ( ! $course ) {
			return new WP_REST_Response( array( 'message' => __( 'Curso no encontrado.', 'aura-suite' ) ), 404 );
		}

		$res = Aura_Academy_Enrollments::validate_coupon( $code, $course_id, (float) $course->effective_price );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message(), 'code' => $res->get_error_code() ), 400 );
		}

		return new WP_REST_Response( array(
			'valid'           => true,
			'discount_amount' => $res['discount_amount'],
			'final_amount'    => $res['final_amount'],
			'currency'        => $course->currency,
		), 200 );
	}

	public static function list_coupons(): WP_REST_Response {
		return new WP_REST_Response( array( 'items' => Aura_Academy_Enrollments::get_coupons() ), 200 );
	}

	public static function save_coupon( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params() ?: $request->get_body_params();
		$res    = Aura_Academy_Enrollments::save_coupon( (array) $params );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}
		return new WP_REST_Response( array( 'success' => true, 'id' => $res ), 200 );
	}

	public static function delete_coupon( WP_REST_Request $request ): WP_REST_Response {
		Aura_Academy_Enrollments::delete_coupon( (int) $request['id'] );
		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	public static function list_orders( WP_REST_Request $request ): WP_REST_Response {
		$filters = array(
			'page'      => max( 1, absint( $request->get_param( 'page' ) ?: 1 ) ),
			'per_page'  => min( 100, max( 1, absint( $request->get_param( 'per_page' ) ?: 25 ) ) ),
			'course_id' => absint( $request->get_param( 'course_id' ) ),
			'user_id'   => absint( $request->get_param( 'user_id' ) ),
			'status'    => sanitize_key( (string) $request->get_param( 'status' ) ),
		);

		return new WP_REST_Response( Aura_Academy_Enrollments::get_orders( $filters ), 200 );
	}

	public static function pay_order( WP_REST_Request $request ): WP_REST_Response {
		$order_id = (int) $request['id'];
		$res      = Aura_Academy_Enrollments::mark_order_paid( $order_id );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'order'   => Aura_Academy_Enrollments::get_order( $order_id ),
			'message' => __( 'Orden marcada como pagada y matrícula activada.', 'aura-suite' ),
		), 200 );
	}

	public static function cancel_order( WP_REST_Request $request ): WP_REST_Response {
		$order_id = (int) $request['id'];
		$params   = $request->get_json_params() ?: $request->get_body_params();
		$reason   = sanitize_text_field( (string) ( $params['reason'] ?? '' ) );

		$res = Aura_Academy_Enrollments::cancel_order( $order_id, $reason );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		return new WP_REST_Response( array( 'success' => true, 'message' => __( 'Orden cancelada.', 'aura-suite' ) ), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: INSTRUCTORES Y BÚSQUEDA DE USUARIOS
	// ─────────────────────────────────────────────────────────────

	public static function list_instructors( WP_REST_Request $request ): WP_REST_Response {
		$filters = array(
			'search' => sanitize_text_field( (string) $request->get_param( 'search' ) ),
			'status' => sanitize_key( (string) $request->get_param( 'status' ) ),
		);

		return new WP_REST_Response( array(
			'items' => Aura_Academy_Instructors::get_catalog( $filters ),
		), 200 );
	}

	public static function update_instructor_status( WP_REST_Request $request ): WP_REST_Response {
		$user_id = (int) $request['user_id'];
		$params  = $request->get_json_params() ?: $request->get_body_params();
		$status  = sanitize_key( (string) ( $params['status'] ?? 'approved' ) );
		$pct     = isset( $params['commission_pct'] ) && '' !== (string) $params['commission_pct']
			? (float) $params['commission_pct']
			: null;

		$res = Aura_Academy_Instructors::set_instructor_status( $user_id, $status, $pct );
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message() ), 400 );
		}

		if ( class_exists( 'Aura_Academy_Notifications' ) ) {
			Aura_Academy_Notifications::send_instructor_status_email( $user_id, $status );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'message' => __( 'Estado de instructor actualizado.', 'aura-suite' ),
		), 200 );
	}

	public static function search_users( WP_REST_Request $request ): WP_REST_Response {
		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$args   = array(
			'number' => 25,
			'fields' => array( 'ID', 'user_login', 'display_name', 'user_email' ),
		);
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_nicename', 'user_email', 'display_name' );
		}

		$users = get_users( $args );
		$items = array();
		foreach ( $users as $u ) {
			$items[] = array(
				'id'           => (int) $u->ID,
				'user_login'   => $u->user_login,
				'display_name' => $u->display_name ?: $u->user_login,
				'user_email'   => $u->user_email,
			);
		}

		return new WP_REST_Response( array( 'items' => $items ), 200 );
	}

	// ─────────────────────────────────────────────────────────────
	// HANDLERS: PORTAL ALUMNO Y PORTAL INSTRUCTOR
	// ─────────────────────────────────────────────────────────────

	public static function portal_my_courses(): WP_REST_Response {
		$uid         = get_current_user_id();
		$enrollments = Aura_Academy_Enrollments::get_user_enrollments( $uid );

		$items = array();
		foreach ( $enrollments as $enr ) {
			$course      = Aura_Academy_Courses::get( (int) $enr->course_id, false );
			$certificate = ( ! empty( $enr->certificate_id ) && class_exists( 'Aura_Academy_Certificates_Bridge' ) )
				? Aura_Academy_Certificates_Bridge::get_certificate_info( (int) $enr->certificate_id )
				: null;

			$items[] = array(
				'enrollment'  => $enr,
				'course'      => $course,
				'certificate' => $certificate,
			);
		}

		return new WP_REST_Response( array( 'items' => $items ), 200 );
	}

	public static function portal_instructor_summary(): WP_REST_Response {
		global $wpdb;

		$uid     = get_current_user_id();
		$courses = Aura_Academy_Roles::is_admin( $uid )
			? Aura_Academy_Courses::get_list( array( 'per_page' => 50 ) )['items']
			: Aura_Academy_Instructors::get_instructor_courses( $uid );

		$pending_submissions = array_values( array_filter(
			Aura_Academy_Assignments::get_list( array( 'status' => 'submitted', 'limit' => 50 ) ),
			fn( $s ) => Aura_Academy_Roles::user_can_grade_course( (int) $s->course_id, $uid )
		) );

		$pending_attempts = array_values( array_filter(
			Aura_Academy_Quizzes::get_attempts( array( 'status' => 'pending_review', 'limit' => 50 ) ),
			fn( $a ) => Aura_Academy_Roles::user_can_grade_course( (int) $a->course_id, $uid )
		) );

		$t_qna     = $wpdb->prefix . 'aura_academy_qna';
		$t_courses = $wpdb->prefix . 'aura_academy_courses';
		$vis_sql   = Aura_Academy_Roles::get_visibility_where_sql( 'c', $uid );
		$qna_rows  = $wpdb->get_results(
			"SELECT q.*, c.title AS course_title, u.display_name AS user_name
			 FROM `{$t_qna}` q
			 INNER JOIN `{$t_courses}` c ON c.id = q.course_id
			 LEFT JOIN `{$wpdb->users}` u ON u.ID = q.user_id
			 WHERE q.parent_id = 0 AND q.is_resolved = 0 AND c.active = 1 AND ({$vis_sql})
			 ORDER BY q.id DESC
			 LIMIT 30"
		) ?: array();

		return new WP_REST_Response( array(
			'courses'             => $courses,
			'pending_submissions' => $pending_submissions,
			'pending_attempts'    => $pending_attempts,
			'unresolved_qna'      => $qna_rows,
		), 200 );
	}
}
