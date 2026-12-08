<?php
/**
 * Interfaz estándar para Pasarelas de Pago en Academia LMS.
 *
 * Permite incorporar nuevos proveedores (Stripe, Mercado Pago, PayPal, Wompi, etc.)
 * sin modificar el núcleo de matrículas, órdenes ni el puente financiero AURA.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy\Payments
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Aura_Academy_Gateway_Interface {

	/**
	 * Identificador único en minúsculas (ej. 'stripe', 'mercadopago', 'paypal', 'wompi').
	 */
	public function get_id(): string;

	/**
	 * Nombre visible en administración (ej. 'Stripe Checkout').
	 */
	public function get_label(): string;

	/**
	 * Texto sugerido para el botón de compra en frontend.
	 */
	public function get_button_label(): string;

	/**
	 * Descripción corta del medio de pago.
	 */
	public function get_description(): string;

	/**
	 * Indica si la pasarela fue activada por el administrador.
	 */
	public function is_enabled(): bool;

	/**
	 * Indica si la pasarela está activada y tiene credenciales válidas para operar.
	 */
	public function is_ready(): bool;

	/**
	 * Entorno activo ('test' o 'live').
	 */
	public function get_mode(): string;

	/**
	 * URL pública del endpoint Webhook para esta pasarela.
	 */
	public function get_webhook_url(): string;

	/**
	 * Inicia una sesión/preferencia de pago y devuelve la URL de redirección.
	 *
	 * @param  object  $course       Fila del curso.
	 * @param  int     $order_id     ID de orden pending en wp_aura_academy_orders.
	 * @param  WP_User $user         Usuario comprador.
	 * @param  float   $final_amount Monto final tras cupón.
	 * @param  string  $success_url  URL de retorno al completar el pago.
	 * @param  string  $cancel_url   URL de retorno al cancelar el pago.
	 * @return array|WP_Error        array{checkout_url:string, session_id:string, gateway_ref?:string}
	 */
	public function create_checkout( object $course, int $order_id, WP_User $user, float $final_amount, string $success_url, string $cancel_url );

	/**
	 * Verifica servidor-a-servidor una sesión al regresar por success_url.
	 *
	 * @param  array  $params Parámetros GET/POST recibidos.
	 * @param  object $order  Orden local en wp_aura_academy_orders.
	 * @return array|WP_Error array{paid:bool, gateway_ref:string, amount_paid:float, currency:string, raw:array}
	 */
	public function verify_return( array $params, object $order );

	/**
	 * Procesa y valida criptográficamente un evento Webhook entrante.
	 *
	 * @param  WP_REST_Request $request Petición HTTP recibida.
	 * @return array|WP_Error           array{handled:bool, status_code:int, event_type:string, order_id?:int, paid?:bool, message?:string}
	 */
	public function handle_webhook( WP_REST_Request $request );

	/**
	 * Prueba conectividad básica contra la API del proveedor con las llaves actuales.
	 *
	 * @return array|WP_Error array{ok:bool, mode:string, message:string}
	 */
	public function test_connection();
}
