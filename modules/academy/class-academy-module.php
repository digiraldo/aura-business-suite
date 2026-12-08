<?php
/**
 * Aura Academy Module
 * Singleton principal del módulo Academia LMS.
 * Inicializa setup, UI admin, frontend, puentes, notificaciones,
 * reportes, bundle portátil, REST API, AJAX login y cron de expiración.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Module {

	/** @var self|null Instancia única */
	private static $instance = null;

	const CRON_EXPIRE_HOOK = 'aura_academy_expire_enrollments';

	/**
	 * Obtener o crear la instancia única del módulo.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor privado — usar get_instance().
	 */
	private function __construct() {
		$this->init();
	}

	/**
	 * Inicializa todos los subcomponentes y hooks de Academia LMS.
	 */
	private function init(): void {
		// Núcleo: BD, rewrite rules y entregas de tareas.
		if ( class_exists( 'Aura_Academy_Setup' ) ) {
			Aura_Academy_Setup::init();
		}
		if ( class_exists( 'Aura_Academy_Assignments' ) ) {
			Aura_Academy_Assignments::init();
		}
		if ( class_exists( 'Aura_Academy_Gateways_Manager' ) ) {
			Aura_Academy_Gateways_Manager::init();
		}

		// UI Admin y Frontend.
		if ( class_exists( 'Aura_Academy_Admin' ) ) {
			Aura_Academy_Admin::init();
		}
		if ( class_exists( 'Aura_Academy_Frontend' ) ) {
			Aura_Academy_Frontend::init();
		}

		// Puentes modulares, notificaciones y portabilidad.
		if ( class_exists( 'Aura_Academy_Certificates_Bridge' ) ) {
			Aura_Academy_Certificates_Bridge::init();
		}
		if ( class_exists( 'Aura_Academy_Financial_Bridge' ) ) {
			Aura_Academy_Financial_Bridge::init();
		}
		if ( class_exists( 'Aura_Academy_Notifications' ) ) {
			Aura_Academy_Notifications::init();
		}
		if ( class_exists( 'Aura_Academy_Bundle' ) ) {
			Aura_Academy_Bundle::init();
		}

		// Controladores REST API (/aura/v1/academy/*).
		if ( class_exists( 'Aura_Academy_Rest_Courses' ) ) {
			Aura_Academy_Rest_Courses::init();
		}
		if ( class_exists( 'Aura_Academy_Rest_Player' ) ) {
			Aura_Academy_Rest_Player::init();
		}
		if ( class_exists( 'Aura_Academy_Rest_Quizzes' ) ) {
			Aura_Academy_Rest_Quizzes::init();
		}
		if ( class_exists( 'Aura_Academy_Rest_Enroll' ) ) {
			Aura_Academy_Rest_Enroll::init();
		}
		if ( class_exists( 'Aura_Academy_Rest_Stats' ) ) {
			Aura_Academy_Rest_Stats::init();
		}
		if ( class_exists( 'Aura_Academy_Rest_Settings' ) ) {
			Aura_Academy_Rest_Settings::init();
		}

		// AJAX login rápido para frontend (ficha de curso / aula virtual).
		add_action( 'wp_ajax_nopriv_aura_academy_login', array( __CLASS__, 'ajax_login' ) );
		add_action( 'wp_ajax_aura_academy_login',        array( __CLASS__, 'ajax_login' ) );

		// Cron diario de expiración de matrículas y limpieza de auditoría.
		add_action( self::CRON_EXPIRE_HOOK, array( __CLASS__, 'run_maintenance_cron' ) );
		if ( ! wp_next_scheduled( self::CRON_EXPIRE_HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::CRON_EXPIRE_HOOK );
		}
	}

	/**
	 * Ejecuta tareas programadas diarias: expiración de matrículas y retención de auditoría.
	 */
	public static function run_maintenance_cron(): void {
		global $wpdb;

		if ( class_exists( 'Aura_Academy_Enrollments' ) ) {
			$expired = Aura_Academy_Enrollments::expire_due_enrollments();
			if ( $expired > 0 && class_exists( 'Aura_Academy_Audit' ) ) {
				Aura_Academy_Audit::log( 'enrollments_auto_expired', 'module', 0, array(
					'count' => $expired,
				) );
			}
		}

		$retention_days = max( 30, (int) get_option( 'aura_academy_audit_retention_days', 365 ) );
		$t_audit        = $wpdb->prefix . 'aura_academy_audit';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_audit ) ) === $t_audit ) {
			$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$retention_days} days", current_time( 'timestamp' ) ) );
			$wpdb->query( $wpdb->prepare(
				"DELETE FROM `{$t_audit}` WHERE created_at < %s",
				$cutoff
			) );
		}
	}

	/**
	 * Endpoint AJAX ligero para inicio de sesión desde ficha de curso / aula virtual.
	 */
	public static function ajax_login(): void {
		check_ajax_referer( 'aura_academy_login_nonce', 'nonce' );

		if ( is_user_logged_in() ) {
			wp_send_json_success( array(
				'user_id'    => get_current_user_id(),
				'rest_nonce' => wp_create_nonce( 'wp_rest' ),
			) );
		}

		$login    = sanitize_text_field( wp_unslash( $_POST['username'] ?? $_POST['log'] ?? '' ) );
		$password = (string) wp_unslash( $_POST['password'] ?? $_POST['pwd'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$remember = ! empty( $_POST['remember'] );

		if ( '' === $login || '' === $password ) {
			wp_send_json_error( array( 'message' => __( 'Ingresa tu usuario/correo y contraseña.', 'aura-suite' ) ), 400 );
		}

		$user = wp_signon( array(
			'user_login'    => $login,
			'user_password' => $password,
			'remember'      => $remember,
		), is_ssl() );

		if ( is_wp_error( $user ) ) {
			wp_send_json_error( array( 'message' => wp_strip_all_tags( $user->get_error_message() ) ), 401 );
		}

		wp_set_current_user( $user->ID );
		wp_send_json_success( array(
			'user_id'    => (int) $user->ID,
			'rest_nonce' => wp_create_nonce( 'wp_rest' ),
			'message'    => __( 'Sesión iniciada correctamente.', 'aura-suite' ),
		) );
	}
}
