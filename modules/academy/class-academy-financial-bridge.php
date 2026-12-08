<?php
/**
 * Puente de Integración: Academia LMS ↔ Módulo Financial AURA
 *
 * Escucha `aura_academy_order_paid`. Cuando la integración está habilitada y las
 * tablas financieras existen, registra:
 *  - Ingreso en `wp_aura_finance_transactions` con `area_id` y moneda.
 *  - Egreso(s) opcional(es) de comisión para instructores/co-instructores si
 *    está configurada la categoría financiera de egresos (`aura_academy_fin_expense_category_id`).
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Financial_Bridge {

	const OPT_ENABLED     = 'aura_academy_fin_integration_enabled';
	const OPT_INCOME_CAT  = 'aura_academy_fin_income_category_id';
	const OPT_EXPENSE_CAT = 'aura_academy_fin_expense_category_id';

	/**
	 * Engancha el listener de órdenes pagadas.
	 */
	public static function init(): void {
		add_action( 'aura_academy_order_paid', array( __CLASS__, 'on_order_paid' ), 10, 4 );
	}

	/**
	 * Indica si la tabla de transacciones del módulo Financial está disponible.
	 */
	public static function is_financial_active(): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'aura_finance_transactions';
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}

	/**
	 * Indica si la integración está activada en configuración y Financial disponible.
	 */
	public static function is_integration_enabled(): bool {
		return (bool) get_option( self::OPT_ENABLED, false ) && self::is_financial_active();
	}

	/**
	 * Listener del hook `aura_academy_order_paid`.
	 *
	 * @param int         $order_id  ID de la orden en wp_aura_academy_orders.
	 * @param int         $course_id ID del curso.
	 * @param int         $user_id   ID del alumno.
	 * @param object|null $order     Fila de la orden pagada.
	 */
	public static function on_order_paid( int $order_id, int $course_id, int $user_id, ?object $order = null ): void {
		if ( ! self::is_integration_enabled() ) {
			return;
		}

		self::ensure_academy_enum_supported();

		if ( ! $order ) {
			$order = Aura_Academy_Enrollments::get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}

		$amount = (float) $order->amount;
		if ( $amount <= 0 ) {
			return;
		}

		$course = Aura_Academy_Courses::get( $course_id, false );
		if ( ! $course ) {
			return;
		}

		$student_user = get_userdata( $user_id );
		$student_name = $student_user ? ( $student_user->display_name ?: $student_user->user_login ) : ( '#' . $user_id );
		$area_id      = ! empty( $course->area_id ) ? (int) $course->area_id : 0;
		$currency     = strtoupper( sanitize_text_field( (string) ( $course->currency ?: get_option( 'aura_academy_default_currency', 'USD' ) ) ) );
		$tx_date      = substr( (string) ( $order->paid_at ?: current_time( 'mysql' ) ), 0, 10 );

		// 1. Registrar ingreso de matrícula (idempotente por orden y acción).
		$income_cat = (int) get_option( self::OPT_INCOME_CAT, 0 );
		if ( $income_cat > 0 && ! self::transaction_exists( $order_id, 'order_paid' ) ) {
			$desc = sprintf(
				/* translators: 1: ID orden, 2: curso, 3: alumno */
				__( 'Academia LMS — Orden #%1$d (%2$s) — %3$s', 'aura-suite' ),
				$order_id,
				$course->title,
				$student_name
			);

			self::insert_transaction(
				'income',
				$income_cat,
				$amount,
				$currency,
				$tx_date,
				$desc,
				'academy',
				$order_id,
				'order_paid',
				$area_id,
				(string) ( $order->payment_method ?? 'offline' ),
				(string) ( $order->reference ?? '' ),
				$user_id
			);
		}

		// 2. Calcular y registrar egresos por comisiones de instructores si hay categoría de egreso configurada.
		$expense_cat = (int) get_option( self::OPT_EXPENSE_CAT, 0 );
		if ( $expense_cat > 0 && class_exists( 'Aura_Academy_Instructors' ) ) {
			$commissions = Aura_Academy_Instructors::calculate_commissions( $course_id, $amount );
			foreach ( $commissions as $comm ) {
				$comm_amt = (float) ( $comm['amount'] ?? 0 );
				if ( $comm_amt <= 0 ) {
					continue;
				}

				$inst_uid = (int) ( $comm['user_id'] ?? 0 );
				if ( self::transaction_exists( $order_id, 'instructor_commission', $inst_uid ) ) {
					continue;
				}

				$inst_name = (string) ( $comm['display_name'] ?? '' );
				$desc_exp  = sprintf(
					/* translators: 1: instructor, 2: curso, 3: ID orden */
					__( 'Comisión docente (%1$s) — %2$s — Orden #%3$d', 'aura-suite' ),
					$inst_name,
					$course->title,
					$order_id
				);

				self::insert_transaction(
					'expense',
					$expense_cat,
					$comm_amt,
					$currency,
					$tx_date,
					$desc_exp,
					'academy',
					$order_id,
					'instructor_commission',
					$area_id,
					'transfer',
					(string) ( $order->reference ?? '' ),
					$inst_uid
				);
			}
		}
	}

	/**
	 * Devuelve las categorías activas del módulo Financial.
	 *
	 * @param  string $type 'income' | 'expense' | 'both' | ''
	 * @return array<int, string>
	 */
	public static function get_categories( string $type = '' ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'aura_finance_categories';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}

		if ( $type ) {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT id, name FROM `{$table}` WHERE is_active = 1 AND (type = %s OR type = 'both') ORDER BY name ASC",
				$type
			) ) ?: array();
		} else {
			$rows = $wpdb->get_results(
				"SELECT id, name FROM `{$table}` WHERE is_active = 1 ORDER BY name ASC"
			) ?: array();
		}

		$out = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->id ] = (string) $row->name;
		}
		return $out;
	}

	/**
	 * Garantiza que el ENUM `related_module` de Finanzas acepte `'academy'` en instalaciones existentes.
	 */
	public static function ensure_academy_enum_supported(): void {
		static $checked = false;
		if ( $checked ) {
			return;
		}
		$checked = true;

		global $wpdb;
		$table = $wpdb->prefix . 'aura_finance_transactions';
		$col   = $wpdb->get_row( "SHOW COLUMNS FROM `{$table}` LIKE 'related_module'" );
		if ( $col && isset( $col->Type ) && false === strpos( (string) $col->Type, "'academy'" ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				"ALTER TABLE `{$table}` MODIFY COLUMN `related_module` ENUM('inventory','library','vehicles','forms','students','academy') NULL COMMENT 'Módulo que generó transacción'"
			);
		}
	}

	/**
	 * Verifica si ya existe una transacción registrada para evitar duplicados por reintentos.
	 */
	private static function transaction_exists( int $order_id, string $related_action, int $related_user_id = 0 ): bool {
		global $wpdb;

		if ( $order_id <= 0 ) {
			return false;
		}

		$table   = $wpdb->prefix . 'aura_finance_transactions';
		$columns = $wpdb->get_col( "DESCRIBE `{$table}`", 0 ) ?: array();
		$col_map = array_flip( $columns );

		if ( $related_user_id > 0 && isset( $col_map['related_user_id'] ) ) {
			return (bool) $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM `{$table}` WHERE related_module IN ('academy', '') AND related_item_id = %d AND related_action = %s AND related_user_id = %d LIMIT 1",
				$order_id,
				$related_action,
				$related_user_id
			) );
		}

		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM `{$table}` WHERE related_module IN ('academy', '') AND related_item_id = %d AND related_action = %s LIMIT 1",
			$order_id,
			$related_action
		) );
	}

	/**
	 * Inserta una transacción financiera validando categoría y columnas disponibles.
	 */
	private static function insert_transaction(
		string $type,
		int    $category_id,
		float  $amount,
		string $currency,
		string $date,
		string $description,
		string $related_module,
		int    $related_item_id,
		string $related_action,
		int    $area_id = 0,
		string $payment_method = 'offline',
		string $reference_number = '',
		int    $related_user_id = 0
	): int {
		global $wpdb;

		$table = $wpdb->prefix . 'aura_finance_transactions';
		$cat   = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM `{$wpdb->prefix}aura_finance_categories` WHERE id = %d AND is_active = 1 LIMIT 1",
			$category_id
		) );

		if ( ! $cat ) {
			Aura_Academy_Audit::log( 'financial_sync_error', 'order', $related_item_id, array(
				'category_id' => $category_id,
				'message'     => sprintf(
					__( 'Integración financiera: categoría ID=%d no encontrada o inactiva.', 'aura-suite' ),
					$category_id
				),
			) );
			return 0;
		}

		$columns = $wpdb->get_col( "DESCRIBE `{$table}`", 0 ) ?: array();
		$col_map = array_flip( $columns );

		$base_currency   = class_exists( 'Aura_Financial_Currency' ) ? Aura_Financial_Currency::get_base_currency() : $currency;
		$stored_amount   = $amount;
		$original_amount = null;
		$exchange_rate   = null;

		if ( $currency && $base_currency && $currency !== $base_currency ) {
			$original_amount = $amount;
			$exchange_rate   = 1.0;
			if ( class_exists( 'Aura_Financial_Currency' ) && method_exists( 'Aura_Financial_Currency', 'convert' ) ) {
				$converted = Aura_Financial_Currency::convert( $amount, $currency, $base_currency );
				if ( is_numeric( $converted ) && (float) $converted > 0 ) {
					$stored_amount = round( (float) $converted, 2 );
					$exchange_rate = round( $stored_amount / max( 0.01, $amount ), 4 );
				}
			}
		}

		$now  = current_time( 'mysql' );
		$data = array(
			'transaction_type' => $type,
			'category_id'      => $category_id,
			'amount'           => $stored_amount,
			'transaction_date' => $date,
			'description'      => $description,
			'status'           => 'pending',
			'related_module'   => $related_module,
			'related_item_id'  => $related_item_id > 0 ? $related_item_id : null,
			'related_action'   => $related_action ?: null,
			'created_by'       => get_current_user_id() ?: 1,
			'created_at'       => $now,
			'updated_at'       => $now,
		);

		if ( isset( $col_map['expense_category_id'] ) ) {
			$data['expense_category_id'] = $category_id;
		}
		if ( $area_id > 0 && isset( $col_map['area_id'] ) ) {
			$data['area_id'] = $area_id;
		}
		if ( isset( $col_map['currency'] ) ) {
			$data['currency'] = $currency ?: $base_currency;
		}
		if ( null !== $original_amount && isset( $col_map['original_amount'] ) ) {
			$data['original_amount'] = $original_amount;
		}
		if ( null !== $exchange_rate && isset( $col_map['exchange_rate'] ) ) {
			$data['exchange_rate'] = $exchange_rate;
		}
		if ( $payment_method && isset( $col_map['payment_method'] ) ) {
			$data['payment_method'] = $payment_method;
		}
		if ( $reference_number && isset( $col_map['reference_number'] ) ) {
			$data['reference_number'] = $reference_number;
		}
		if ( $related_user_id > 0 && isset( $col_map['related_user_id'] ) ) {
			$data['related_user_id'] = $related_user_id;
		}

		$inserted = $wpdb->insert( $table, $data );
		if ( ! $inserted ) {
			return 0;
		}

		$tx_id = (int) $wpdb->insert_id;

		Aura_Academy_Audit::log( 'financial_sync', 'order', $related_item_id, array(
			'transaction_id' => $tx_id,
			'type'           => $type,
			'amount'         => $stored_amount,
			'currency'       => $currency,
			'area_id'        => $area_id > 0 ? $area_id : null,
		) );

		return $tx_id;
	}
}
