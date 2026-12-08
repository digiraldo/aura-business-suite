<?php
/**
 * REST API — Configuración del Módulo Academia LMS
 *
 * Endpoints bajo `/aura/v1/academy/`:
 *  - GET  /academy/settings
 *  - POST /academy/settings
 *  - GET  /academy/settings/financial-categories
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy\API
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Rest_Settings {

	const NS = 'aura/v1';

	/**
	 * Mapa de opciones `aura_academy_*` con tipo, default y rango permitido.
	 */
	private static $options_map = array(
		'aura_academy_module_name'                     => array( 'type' => 'string', 'default' => 'Academia LMS' ),
		'aura_academy_default_currency'                => array( 'type' => 'string', 'default' => 'USD' ),
		'aura_academy_instructor_commission_pct'       => array( 'type' => 'float',  'default' => 70.0, 'min' => 0.0, 'max' => 100.0 ),
		'aura_academy_default_commission_pct'          => array( 'type' => 'float',  'default' => 70.0, 'min' => 0.0, 'max' => 100.0 ),
		'aura_academy_enable_reviews'                  => array( 'type' => 'bool',   'default' => true ),
		'aura_academy_auto_approve_reviews'            => array( 'type' => 'bool',   'default' => true ),
		'aura_academy_enable_qna'                      => array( 'type' => 'bool',   'default' => true ),
		'aura_academy_audit_retention_days'            => array( 'type' => 'int',    'default' => 365, 'min' => 30, 'max' => 3650 ),
		'aura_academy_default_certificate_template_id' => array( 'type' => 'int',    'default' => 0, 'min' => 0 ),
		'aura_academy_auto_issue_certificate'          => array( 'type' => 'bool',   'default' => true ),
		'aura_academy_fin_integration_enabled'         => array( 'type' => 'bool',   'default' => false ),
		'aura_academy_fin_income_category_id'          => array( 'type' => 'int',    'default' => 0, 'min' => 0 ),
		'aura_academy_fin_expense_category_id'         => array( 'type' => 'int',    'default' => 0, 'min' => 0 ),
		'aura_academy_use_google_drive'                => array( 'type' => 'bool',   'default' => true ),
		'aura_academy_drive_folder_name'               => array( 'type' => 'string', 'default' => 'Academia_LMS' ),
		'aura_academy_max_upload_mb'                   => array( 'type' => 'int',    'default' => 10, 'min' => 1, 'max' => 100 ),
		'aura_academy_video_complete_pct'              => array( 'type' => 'int',    'default' => 90, 'min' => 10, 'max' => 100 ),
		'aura_academy_gateways_allow_offline'          => array( 'type' => 'bool',   'default' => true ),
		'aura_academy_stripe_enabled'                  => array( 'type' => 'bool',   'default' => false ),
		'aura_academy_stripe_mode'                     => array( 'type' => 'string', 'default' => 'test' ),
		'aura_academy_stripe_test_publishable_key'     => array( 'type' => 'string', 'default' => '' ),
		'aura_academy_stripe_test_secret_key'          => array( 'type' => 'string', 'default' => '' ),
		'aura_academy_stripe_test_webhook_secret'      => array( 'type' => 'string', 'default' => '' ),
		'aura_academy_stripe_live_publishable_key'     => array( 'type' => 'string', 'default' => '' ),
		'aura_academy_stripe_live_secret_key'          => array( 'type' => 'string', 'default' => '' ),
		'aura_academy_stripe_live_webhook_secret'      => array( 'type' => 'string', 'default' => '' ),
	);

	/**
	 * Claves consideradas secretos que se enmascaran al leer y no se sobreescriben si llegan enmascaradas.
	 */
	private static $secret_option_keys = array(
		'aura_academy_stripe_test_secret_key',
		'aura_academy_stripe_test_webhook_secret',
		'aura_academy_stripe_live_secret_key',
		'aura_academy_stripe_live_webhook_secret',
	);

	/**
	 * Registra el hook de REST API.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registra rutas de configuración.
	 */
	public static function register_routes(): void {
		$ns = self::NS;

		register_rest_route( $ns, '/academy/settings', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_settings' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'save_settings' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			),
		) );

		register_rest_route( $ns, '/academy/settings/financial-categories', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'get_financial_categories' ),
			'permission_callback' => array( __CLASS__, 'can_manage' ),
		) );

		register_rest_route( $ns, '/academy/import-tutor', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'import_tutor' ),
			'permission_callback' => array( __CLASS__, 'can_manage' ),
		) );

		register_rest_route( $ns, '/academy/settings/gateways/(?P<gateway>[a-z0-9_-]+)/test', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'test_gateway_connection' ),
			'permission_callback' => array( __CLASS__, 'can_manage' ),
		) );
	}

	public static function can_manage(): bool {
		return Aura_Academy_Roles::can_settings();
	}

	public static function get_settings(): WP_REST_Response {
		$data = array();
		foreach ( self::$options_map as $key => $meta ) {
			$raw = get_option( $key, $meta['default'] );
			$val = self::cast( $raw, $meta['type'], $meta['default'] );
			if ( in_array( $key, self::$secret_option_keys, true ) && class_exists( 'Aura_Academy_Gateways_Manager' ) ) {
				$data[ $key ] = Aura_Academy_Gateways_Manager::mask_secret( (string) $val );
			} else {
				$data[ $key ] = $val;
			}
		}
		if ( false === get_option( 'aura_academy_instructor_commission_pct', false ) ) {
			$data['aura_academy_instructor_commission_pct'] = $data['aura_academy_default_commission_pct'];
		}
		return new WP_REST_Response( $data, 200 );
	}

	public static function save_settings( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params();
		if ( empty( $params ) ) {
			$params = $request->get_body_params();
		}
		$params = is_array( $params ) ? $params : array();

		$changes = array();

		foreach ( self::$options_map as $key => $meta ) {
			if ( ! array_key_exists( $key, $params ) ) {
				continue;
			}

			$is_secret = in_array( $key, self::$secret_option_keys, true );
			if ( $is_secret && class_exists( 'Aura_Academy_Gateways_Manager' ) && Aura_Academy_Gateways_Manager::is_masked_value( (string) $params[ $key ] ) ) {
				continue;
			}

			$value = self::cast( $params[ $key ], $meta['type'], $meta['default'] );

			if ( 'int' === $meta['type'] || 'float' === $meta['type'] ) {
				if ( isset( $meta['min'] ) && $value < $meta['min'] ) {
					$value = $meta['min'];
				}
				if ( isset( $meta['max'] ) && $value > $meta['max'] ) {
					$value = $meta['max'];
				}
			}

			if ( 'aura_academy_default_currency' === $key ) {
				$value = strtoupper( trim( (string) $value ) ) ?: 'USD';
			}
			if ( 'aura_academy_stripe_mode' === $key ) {
				$value = in_array( $value, array( 'test', 'live' ), true ) ? $value : 'test';
			}

			$old = get_option( $key, $meta['default'] );
			update_option( $key, $value );

			if ( (string) $old !== (string) $value ) {
				$changes[ $key ] = $is_secret
					? array( 'from' => '***', 'to' => '***' )
					: array( 'from' => $old, 'to' => $value );
			}
		}

		// Mantener sincronizada la comisión global de instructores.
		if ( array_key_exists( 'aura_academy_instructor_commission_pct', $params ) && ! array_key_exists( 'aura_academy_default_commission_pct', $params ) ) {
			$pct = self::cast( $params['aura_academy_instructor_commission_pct'], 'float', 70.0 );
			update_option( 'aura_academy_default_commission_pct', max( 0.0, min( 100.0, $pct ) ) );
		}

		if ( class_exists( 'Aura_Academy_Gateways_Manager' ) ) {
			Aura_Academy_Gateways_Manager::reset_cache();
		}

		if ( ! empty( $changes ) && class_exists( 'Aura_Academy_Audit' ) ) {
			Aura_Academy_Audit::log( 'settings_updated', 'module', 0, array(
				'fields' => array_keys( $changes ),
			) );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'changes' => count( $changes ),
			'message' => __( 'Configuración de Academia LMS guardada correctamente.', 'aura-suite' ),
		), 200 );
	}

	public static function test_gateway_connection( WP_REST_Request $request ): WP_REST_Response {
		$gateway_id = sanitize_key( (string) $request['gateway'] );
		$gw         = class_exists( 'Aura_Academy_Gateways_Manager' ) ? Aura_Academy_Gateways_Manager::get( $gateway_id ) : null;
		if ( ! $gw ) {
			return new WP_REST_Response( array( 'message' => __( 'Pasarela de pago no encontrada.', 'aura-suite' ) ), 404 );
		}

		$res = $gw->test_connection();
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message(), 'code' => $res->get_error_code() ), 400 );
		}

		return new WP_REST_Response( $res, 200 );
	}

	public static function get_financial_categories( WP_REST_Request $request ): WP_REST_Response {
		if ( ! class_exists( 'Aura_Academy_Financial_Bridge' ) ) {
			return new WP_REST_Response( array(), 200 );
		}

		$type = sanitize_key( (string) $request->get_param( 'type' ) );
		$cats = Aura_Academy_Financial_Bridge::get_categories( $type );

		$result = array();
		foreach ( $cats as $id => $name ) {
			$result[] = array( 'id' => $id, 'name' => $name );
		}

		return new WP_REST_Response( $result, 200 );
	}

	public static function import_tutor( WP_REST_Request $request ): WP_REST_Response {
		if ( ! class_exists( 'Aura_Academy_Tutor_Importer' ) ) {
			return new WP_REST_Response( array( 'message' => __( 'Importador de Tutor LMS no disponible.', 'aura-suite' ) ), 500 );
		}

		$files   = $request->get_file_params();
		$params  = $request->get_params();
		$options = array(
			'on_conflict'        => sanitize_key( (string) ( $params['on_conflict'] ?? 'update' ) ),
			'download_media'     => ! array_key_exists( 'download_media', $params ) || ! empty( $params['download_media'] ) && '0' !== (string) $params['download_media'] && 'false' !== (string) $params['download_media'],
			'import_enrollments' => ! empty( $params['import_enrollments'] ) && '0' !== (string) $params['import_enrollments'] && 'false' !== (string) $params['import_enrollments'],
		);

		$file = $files['file'] ?? null;
		if ( ! empty( $file['tmp_name'] ) && file_exists( $file['tmp_name'] ) ) {
			$res = Aura_Academy_Tutor_Importer::import_from_file( (string) $file['tmp_name'], (string) ( $file['name'] ?? '' ), $options );
		} else {
			return new WP_REST_Response( array( 'message' => __( 'Adjunta un paquete .ZIP o archivo .JSON exportado de Tutor LMS.', 'aura-suite' ) ), 400 );
		}

		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response( array( 'message' => $res->get_error_message(), 'code' => $res->get_error_code() ), 400 );
		}

		$msg = sprintf(
			/* translators: 1: cursos, 2: secciones, 3: lecciones, 4: quizzes */
			__( 'Migración Tutor LMS completada: %1$d curso(s), %2$d secciones, %3$d lecciones, %4$d quizzes.', 'aura-suite' ),
			(int) $res['total_courses'],
			(int) $res['total_sections'],
			(int) $res['total_lessons'],
			(int) $res['total_quizzes']
		);

		return new WP_REST_Response( array_merge( array( 'success' => true, 'message' => $msg ), $res ), 200 );
	}

	private static function cast( $value, string $type, $default ) {
		switch ( $type ) {
			case 'int':
				return is_numeric( $value ) ? (int) $value : (int) $default;
			case 'float':
				return is_numeric( $value ) ? (float) $value : (float) $default;
			case 'bool':
				if ( is_bool( $value ) ) {
					return $value;
				}
				return in_array( $value, array( '1', 'true', 1, true, 'on', 'yes' ), true );
			case 'string':
			default:
				return is_string( $value ) ? sanitize_text_field( $value ) : (string) $default;
		}
	}
}
