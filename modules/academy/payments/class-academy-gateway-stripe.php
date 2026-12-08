<?php
/**
 * Adaptador Nativo de Pasarela: Stripe Checkout — Academia LMS.
 *
 * Implementa `Aura_Academy_Gateway_Interface` comunicándose directamente con la
 * API REST oficial de Stripe (`wp_remote_post` / `wp_remote_get`) sin SDKs externos,
 * con soporte Test/Live, cobro en USD (y conversión estándar a centavos/unidades mínimas),
 * verificación servidor-a-servidor al retornar por `success_url` y verificación
 * criptográfica HMAC-SHA256 del header `Stripe-Signature` en el Webhook.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy\Payments
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Gateway_Stripe implements Aura_Academy_Gateway_Interface {

	const API_BASE        = 'https://api.stripe.com/v1';
	const API_VERSION     = '2024-06-20';
	const SIG_TOLERANCE   = 300;
	const ZERO_DECIMAL    = array( 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' );

	public function get_id(): string {
		return 'stripe';
	}

	public function get_label(): string {
		return __( 'Stripe Checkout', 'aura-suite' );
	}

	public function get_button_label(): string {
		return __( 'Pagar con tarjeta (Stripe)', 'aura-suite' );
	}

	public function get_description(): string {
		return __( 'Pago seguro con tarjeta de crédito o débito mediante Stripe Checkout.', 'aura-suite' );
	}

	public function get_mode(): string {
		$mode = sanitize_key( (string) get_option( 'aura_academy_stripe_mode', 'test' ) );
		return in_array( $mode, array( 'test', 'live' ), true ) ? $mode : 'test';
	}

	public function is_enabled(): bool {
		return (bool) get_option( 'aura_academy_stripe_enabled', false );
	}

	/**
	 * Devuelve las credenciales correspondientes al entorno activo ('test' o 'live').
	 *
	 * @return array{mode:string,publishable_key:string,secret_key:string,webhook_secret:string}
	 */
	public function get_credentials( ?string $override_mode = null ): array {
		$mode   = ( null !== $override_mode && in_array( $override_mode, array( 'test', 'live' ), true ) )
			? $override_mode
			: $this->get_mode();
		$prefix = ( 'live' === $mode ) ? 'aura_academy_stripe_live_' : 'aura_academy_stripe_test_';

		return array(
			'mode'            => $mode,
			'publishable_key' => trim( (string) get_option( $prefix . 'publishable_key', '' ) ),
			'secret_key'      => trim( (string) get_option( $prefix . 'secret_key', '' ) ),
			'webhook_secret'  => trim( (string) get_option( $prefix . 'webhook_secret', '' ) ),
		);
	}

	public function is_ready(): bool {
		if ( ! $this->is_enabled() ) {
			return false;
		}
		$creds = $this->get_credentials();
		return '' !== $creds['secret_key'];
	}

	public function get_webhook_url(): string {
		return esc_url_raw( rest_url( 'aura/v1/academy/payments/stripe/webhook' ) );
	}

	/**
	 * Convierte monto decimal (ej. 27.00 USD) a unidades mínimas enteras de Stripe (2700).
	 */
	public static function to_minor_units( float $amount, string $currency = 'USD' ): int {
		$curr = strtolower( trim( $currency ?: 'USD' ) );
		if ( in_array( $curr, self::ZERO_DECIMAL, true ) ) {
			return max( 0, (int) round( $amount ) );
		}
		return max( 0, (int) round( $amount * 100 ) );
	}

	/**
	 * Convierte unidades mínimas de Stripe (ej. 2700) a monto decimal legible (27.00).
	 */
	public static function from_minor_units( int $minor, string $currency = 'USD' ): float {
		$curr = strtolower( trim( $currency ?: 'USD' ) );
		if ( in_array( $curr, self::ZERO_DECIMAL, true ) ) {
			return (float) $minor;
		}
		return round( $minor / 100, 2 );
	}

	/**
	 * Crea una sesión de Stripe Checkout y devuelve checkout_url + session_id.
	 */
	public function create_checkout( object $course, int $order_id, WP_User $user, float $final_amount, string $success_url, string $cancel_url ) {
		$creds = $this->get_credentials();
		if ( '' === $creds['secret_key'] ) {
			return new WP_Error( 'stripe_not_configured', __( 'Stripe no tiene una Secret Key configurada para el entorno activo.', 'aura-suite' ) );
		}

		$currency   = strtolower( sanitize_text_field( (string) ( $course->currency ?: get_option( 'aura_academy_default_currency', 'USD' ) ) ) ) ?: 'usd';
		$unit_minor = self::to_minor_units( $final_amount, $currency );
		if ( $unit_minor < 50 && ! in_array( $currency, self::ZERO_DECIMAL, true ) ) {
			return new WP_Error( 'stripe_amount_too_low', __( 'El monto mínimo permitido por Stripe es de $0.50 USD.', 'aura-suite' ) );
		}

		$product_name = wp_strip_all_tags( (string) ( $course->title ?: sprintf( __( 'Curso #%d', 'aura-suite' ), (int) $course->id ) ) );
		if ( function_exists( 'mb_substr' ) ) {
			$product_name = mb_substr( $product_name, 0, 120 );
		} else {
			$product_name = substr( $product_name, 0, 120 );
		}

		$payload = array(
			'mode'                => 'payment',
			'client_reference_id' => (string) $order_id,
			'customer_email'      => sanitize_email( (string) $user->user_email ),
			'success_url'         => $success_url,
			'cancel_url'          => $cancel_url,
			'line_items'          => array(
				array(
					'quantity'   => 1,
					'price_data' => array(
						'currency'     => $currency,
						'unit_amount'  => $unit_minor,
						'product_data' => array(
							'name'        => $product_name,
							'description' => sprintf( __( 'Matrícula Academia LMS · Orden #%d', 'aura-suite' ), $order_id ),
						),
					),
				),
			),
			'metadata'            => array(
				'order_id'  => (string) $order_id,
				'course_id' => (string) $course->id,
				'user_id'   => (string) $user->ID,
				'source'    => 'aura_academy',
			),
			'payment_intent_data' => array(
				'metadata' => array(
					'order_id'  => (string) $order_id,
					'course_id' => (string) $course->id,
					'user_id'   => (string) $user->ID,
				),
			),
		);

		$encoded_body = http_build_query( $payload, '', '&', PHP_QUERY_RFC3986 );

		$resp = $this->request( 'POST', '/checkout/sessions', $encoded_body, $creds['secret_key'] );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		$session_id   = sanitize_text_field( (string) ( $resp['id'] ?? '' ) );
		$checkout_url = esc_url_raw( (string) ( $resp['url'] ?? '' ) );

		if ( '' === $session_id || '' === $checkout_url ) {
			return new WP_Error( 'stripe_invalid_response', __( 'Stripe no devolvió una URL de pago válida.', 'aura-suite' ) );
		}

		return array(
			'session_id'   => $session_id,
			'checkout_url' => $checkout_url,
			'gateway_ref'  => $session_id,
		);
	}

	/**
	 * Consulta una Checkout Session directamente en Stripe (verificación server-to-server en retorno).
	 */
	public function verify_return( array $params, object $order ) {
		$session_id = sanitize_text_field( (string) ( $params['stripe_session_id'] ?? $params['session_id'] ?? '' ) );
		if ( '' === $session_id || 0 !== strpos( $session_id, 'cs_' ) ) {
			return new WP_Error( 'invalid_stripe_session', __( 'Identificador de sesión de Stripe inválido.', 'aura-suite' ) );
		}

		$creds = $this->get_credentials();
		if ( '' === $creds['secret_key'] ) {
			return new WP_Error( 'stripe_not_configured', __( 'Secret Key de Stripe no configurada.', 'aura-suite' ) );
		}

		$session = $this->request( 'GET', '/checkout/sessions/' . rawurlencode( $session_id ), null, $creds['secret_key'] );
		if ( is_wp_error( $session ) ) {
			return $session;
		}

		$meta_order_id = (int) ( $session['metadata']['order_id'] ?? $session['client_reference_id'] ?? 0 );
		if ( $meta_order_id !== (int) $order->id ) {
			return new WP_Error( 'order_mismatch', __( 'La sesión de pago de Stripe no corresponde a esta orden.', 'aura-suite' ) );
		}

		$payment_status = strtolower( (string) ( $session['payment_status'] ?? '' ) );
		if ( 'paid' !== $payment_status ) {
			return array(
				'paid'        => false,
				'gateway_ref' => (string) ( $session['payment_intent'] ?? $session_id ),
				'amount_paid' => 0.0,
				'currency'    => strtoupper( (string) ( $session['currency'] ?? 'USD' ) ),
				'raw'         => $session,
			);
		}

		$currency       = strtoupper( (string) ( $session['currency'] ?? 'USD' ) );
		$expected_minor = self::to_minor_units( (float) $order->amount, $currency );
		$paid_minor     = (int) ( $session['amount_total'] ?? 0 );
		if ( $expected_minor > 0 && $paid_minor < $expected_minor ) {
			return new WP_Error( 'amount_mismatch', __( 'El monto cobrado en Stripe no coincide con el importe de la orden.', 'aura-suite' ) );
		}

		$gateway_ref = sanitize_text_field( (string) ( $session['payment_intent'] ?? $session_id ) );

		return array(
			'paid'        => true,
			'gateway_ref' => $gateway_ref,
			'amount_paid' => self::from_minor_units( $paid_minor, $currency ),
			'currency'    => $currency,
			'raw'         => $session,
		);
	}

	/**
	 * Verifica la firma criptográfica HMAC-SHA256 del encabezado `Stripe-Signature`.
	 */
	public static function verify_webhook_signature( string $payload, string $sig_header, string $secret, int $tolerance = self::SIG_TOLERANCE ) {
		$secret = trim( $secret );
		if ( '' === $secret ) {
			return new WP_Error( 'missing_webhook_secret', __( 'Webhook Signing Secret de Stripe no configurado.', 'aura-suite' ), array( 'status' => 400 ) );
		}

		$sig_header = trim( $sig_header );
		if ( '' === $sig_header ) {
			return new WP_Error( 'missing_signature', __( 'Encabezado Stripe-Signature ausente.', 'aura-suite' ), array( 'status' => 400 ) );
		}

		$timestamp  = 0;
		$signatures = array();

		foreach ( explode( ',', $sig_header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			$k = trim( $kv[0] );
			$v = trim( $kv[1] );
			if ( 't' === $k ) {
				$timestamp = (int) $v;
			} elseif ( 'v1' === $k && '' !== $v ) {
				$signatures[] = $v;
			}
		}

		if ( $timestamp <= 0 || empty( $signatures ) ) {
			return new WP_Error( 'malformed_signature', __( 'Formato inválido en encabezado Stripe-Signature.', 'aura-suite' ), array( 'status' => 400 ) );
		}

		if ( $tolerance > 0 && abs( time() - $timestamp ) > $tolerance ) {
			return new WP_Error( 'signature_expired', __( 'La firma del Webhook de Stripe excedió la ventana de tolerancia.', 'aura-suite' ), array( 'status' => 400 ) );
		}

		$signed_payload = $timestamp . '.' . $payload;
		$expected_sig   = hash_hmac( 'sha256', $signed_payload, $secret );

		foreach ( $signatures as $candidate ) {
			if ( hash_equals( $expected_sig, $candidate ) ) {
				return true;
			}
		}

		return new WP_Error( 'invalid_signature', __( 'Firma HMAC de Stripe inválida.', 'aura-suite' ), array( 'status' => 401 ) );
	}

	/**
	 * Procesa webhooks entrantes de Stripe de forma segura e idempotente.
	 */
	public function handle_webhook( WP_REST_Request $request ) {
		$payload    = (string) $request->get_body();
		$sig_header = (string) $request->get_header( 'stripe-signature' );
		$creds      = $this->get_credentials();

		$sig_ok = self::verify_webhook_signature( $payload, $sig_header, $creds['webhook_secret'] );
		if ( is_wp_error( $sig_ok ) ) {
			if ( class_exists( 'Aura_Academy_Audit' ) ) {
				Aura_Academy_Audit::log( 'stripe_webhook_rejected', 'order', 0, array(
					'code'    => $sig_ok->get_error_code(),
					'message' => $sig_ok->get_error_message(),
				) );
			}
			return $sig_ok;
		}

		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) || empty( $event['type'] ) ) {
			return new WP_Error( 'invalid_payload', __( 'Payload JSON de Webhook Stripe inválido.', 'aura-suite' ), array( 'status' => 400 ) );
		}

		$event_type = sanitize_text_field( (string) $event['type'] );
		$session    = is_array( $event['data']['object'] ?? null ) ? $event['data']['object'] : array();

		if ( ! in_array( $event_type, array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ), true ) ) {
			return array(
				'handled'     => true,
				'status_code' => 200,
				'event_type'  => $event_type,
				'paid'        => false,
				'message'     => __( 'Evento recibido e ignorado por no requerir acreditación.', 'aura-suite' ),
			);
		}

		$payment_status = strtolower( (string) ( $session['payment_status'] ?? '' ) );
		if ( 'paid' !== $payment_status ) {
			return array(
				'handled'     => true,
				'status_code' => 200,
				'event_type'  => $event_type,
				'paid'        => false,
				'message'     => __( 'Sesión recibida aún sin pago confirmado.', 'aura-suite' ),
			);
		}

		$order_id = (int) ( $session['metadata']['order_id'] ?? $session['client_reference_id'] ?? 0 );
		if ( $order_id <= 0 ) {
			return new WP_Error( 'missing_order_id', __( 'El evento de Stripe no incluye metadata.order_id.', 'aura-suite' ), array( 'status' => 400 ) );
		}

		$order = Aura_Academy_Enrollments::get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'order_not_found', __( 'Orden referenciada por Stripe no encontrada.', 'aura-suite' ), array( 'status' => 404 ) );
		}

		$course         = Aura_Academy_Courses::get( (int) $order->course_id, false );
		$course_curr    = strtoupper( (string) ( $course ? $course->currency : get_option( 'aura_academy_default_currency', 'USD' ) ) );
		$session_curr   = strtoupper( (string) ( $session['currency'] ?? $course_curr ) );
		$expected_minor = self::to_minor_units( (float) $order->amount, $course_curr );
		$paid_minor     = (int) ( $session['amount_total'] ?? 0 );

		if ( $session_curr !== $course_curr || ( $expected_minor > 0 && $paid_minor < $expected_minor ) ) {
			return new WP_Error( 'amount_or_currency_mismatch', __( 'El monto o moneda del Webhook Stripe no coincide con la orden.', 'aura-suite' ), array( 'status' => 400 ) );
		}

		$gateway_ref = sanitize_text_field( (string) ( $session['payment_intent'] ?? $session['id'] ?? '' ) );
		if ( '' !== $gateway_ref && 'paid' !== $order->status ) {
			Aura_Academy_Enrollments::set_order_reference( $order_id, $gateway_ref );
		}

		$paid_res = Aura_Academy_Enrollments::mark_order_paid( $order_id, null );
		if ( is_wp_error( $paid_res ) ) {
			return $paid_res;
		}

		if ( class_exists( 'Aura_Academy_Audit' ) ) {
			Aura_Academy_Audit::log( 'stripe_webhook_paid', 'order', $order_id, array(
				'event_id'       => sanitize_text_field( (string) ( $event['id'] ?? '' ) ),
				'event_type'     => $event_type,
				'payment_intent' => $gateway_ref,
				'amount_total'   => $paid_minor,
				'currency'       => $session_curr,
			) );
		}

		return array(
			'handled'     => true,
			'status_code' => 200,
			'event_type'  => $event_type,
			'order_id'    => $order_id,
			'paid'        => true,
			'gateway_ref' => $gateway_ref,
			'message'     => __( 'Pago confirmado y matrícula activada.', 'aura-suite' ),
		);
	}

	/**
	 * Verifica conectividad básica contra /v1/balance de Stripe.
	 */
	public function test_connection() {
		$creds = $this->get_credentials();
		if ( '' === $creds['secret_key'] ) {
			return new WP_Error( 'missing_secret_key', __( 'Ingresa y guarda una Secret Key de Stripe para el entorno activo.', 'aura-suite' ) );
		}

		$resp = $this->request( 'GET', '/balance', null, $creds['secret_key'] );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		$livemode = ! empty( $resp['livemode'] );
		$mode_lbl = $livemode ? __( 'Producción (Live)', 'aura-suite' ) : __( 'Pruebas (Test)', 'aura-suite' );

		return array(
			'ok'      => true,
			'mode'    => $livemode ? 'live' : 'test',
			'message' => sprintf(
				/* translators: %s: modo de Stripe */
				__( 'Conexión exitosa con la API de Stripe en entorno %s.', 'aura-suite' ),
				$mode_lbl
			),
		);
	}

	/**
	 * Ejecuta una petición HTTP autenticada hacia la API REST de Stripe.
	 *
	 * @param  string      $method     'GET' | 'POST'
	 * @param  string      $path       Ruta relativa a /v1 (ej. '/checkout/sessions')
	 * @param  string|null $body       Cuerpo urlencoded en POST
	 * @param  string      $secret_key Secret Key de Stripe
	 * @return array|WP_Error
	 */
	private function request( string $method, string $path, ?string $body, string $secret_key ) {
		$url  = self::API_BASE . $path;
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization'  => 'Bearer ' . $secret_key,
				'Stripe-Version' => self::API_VERSION,
			),
		);

		if ( 'POST' === $method && null !== $body ) {
			$args['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
			$args['body']                    = $body;
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'stripe_http_error', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			$msg = is_array( $data ) && ! empty( $data['error']['message'] )
				? sanitize_text_field( (string) $data['error']['message'] )
				: sprintf( __( 'Error %d al comunicarse con Stripe.', 'aura-suite' ), $code );
			return new WP_Error( 'stripe_api_error', $msg, array( 'status' => $code ?: 502 ) );
		}

		return $data;
	}
}
