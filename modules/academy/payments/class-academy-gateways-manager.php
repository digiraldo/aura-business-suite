<?php
/**
 * Gestor central de Pasarelas de Pago — Academia LMS.
 *
 * Centraliza el registro y descubrimiento de adaptadores que implementan
 * `Aura_Academy_Gateway_Interface` (Stripe, futuro Mercado Pago / PayPal / Wompi),
 * la convivencia con pagos offline y el enmascaramiento seguro de secretos.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy\Payments
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Gateways_Manager {

	/** @var array<string, Aura_Academy_Gateway_Interface>|null */
	private static $gateways = null;

	/**
	 * Inicializa el registro de pasarelas disponibles.
	 */
	public static function init(): void {
		self::get_all();
	}

	/**
	 * Devuelve todas las pasarelas registradas (habilitadas o no).
	 *
	 * @return array<string, Aura_Academy_Gateway_Interface>
	 */
	public static function get_all(): array {
		if ( null !== self::$gateways ) {
			return self::$gateways;
		}

		$list = array();
		if ( class_exists( 'Aura_Academy_Gateway_Stripe' ) ) {
			$stripe                      = new Aura_Academy_Gateway_Stripe();
			$list[ $stripe->get_id() ]   = $stripe;
		}

		/**
		 * Permite registrar adaptadores adicionales (Mercado Pago, PayPal, Wompi, etc.).
		 *
		 * @param array<string, Aura_Academy_Gateway_Interface> $list
		 */
		$filtered = apply_filters( 'aura_academy_register_gateways', $list );
		$valid    = array();
		foreach ( (array) $filtered as $id => $gw ) {
			if ( $gw instanceof Aura_Academy_Gateway_Interface ) {
				$valid[ sanitize_key( (string) $gw->get_id() ) ] = $gw;
			}
		}

		self::$gateways = $valid;
		return self::$gateways;
	}

	/**
	 * Reinicia la caché en memoria del registro (útil tras guardar ajustes o pruebas).
	 */
	public static function reset_cache(): void {
		self::$gateways = null;
	}

	/**
	 * Obtiene una pasarela por su ID.
	 */
	public static function get( string $gateway_id ): ?Aura_Academy_Gateway_Interface {
		$all = self::get_all();
		$key = sanitize_key( $gateway_id );
		return $all[ $key ] ?? null;
	}

	/**
	 * Devuelve solo pasarelas activas y listas para cobrar en frontend.
	 *
	 * @return array<string, Aura_Academy_Gateway_Interface>
	 */
	public static function get_available(): array {
		$available = array();
		foreach ( self::get_all() as $id => $gw ) {
			if ( $gw->is_enabled() && $gw->is_ready() ) {
				$available[ $id ] = $gw;
			}
		}
		return $available;
	}

	/**
	 * Indica si existe al menos una pasarela online activa y configurada.
	 */
	public static function has_available_gateway(): bool {
		return ! empty( self::get_available() );
	}

	/**
	 * Indica si los métodos offline (transferencia/efectivo) deben mostrarse en la ficha del curso.
	 */
	public static function allow_offline_fallback(): bool {
		if ( ! self::has_available_gateway() ) {
			return true;
		}
		return (bool) get_option( 'aura_academy_gateways_allow_offline', true );
	}

	/**
	 * Verifica si un identificador de método de pago corresponde a una pasarela registrada.
	 */
	public static function is_gateway_method( string $method ): bool {
		return null !== self::get( $method );
	}

	/**
	 * Enmascara una clave secreta dejando solo el prefijo y los últimos 4 caracteres.
	 */
	public static function mask_secret( string $secret ): string {
		$secret = trim( $secret );
		if ( '' === $secret ) {
			return '';
		}
		$len = strlen( $secret );
		if ( $len <= 10 ) {
			return str_repeat( '•', $len );
		}
		$prefix_len = min( 8, max( 4, (int) floor( $len / 4 ) ) );
		return substr( $secret, 0, $prefix_len ) . str_repeat( '•', 8 ) . substr( $secret, -4 );
	}

	/**
	 * Detecta si un valor enviado desde un input corresponde a una máscara sin cambios.
	 */
	public static function is_masked_value( string $val ): bool {
		return '' !== $val && false !== strpos( $val, '•' );
	}
}
