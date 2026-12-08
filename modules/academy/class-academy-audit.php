<?php
/**
 * Aura Academy Audit Manager
 * Registra las operaciones del módulo Academia LMS en wp_aura_academy_audit.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Audit {

	const TABLE = 'aura_academy_audit';

	/**
	 * Registra una operación en el log de auditoría de Academia LMS.
	 *
	 * @param string     $operation   Nombre de operación (p.ej. 'course_created', 'order_paid').
	 * @param string     $entity_type Tipo de entidad ('course', 'enrollment', 'order', 'quiz', 'submission', etc.).
	 * @param int        $entity_id   ID de la entidad afectada.
	 * @param mixed|null $details     Información adicional serializada a JSON.
	 */
	public static function log(
		string $operation,
		string $entity_type = '',
		int    $entity_id   = 0,
		$details            = null
	): void {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}

		$wpdb->insert(
			$table,
			array(
				'operation'   => sanitize_key( $operation ),
				'entity_type' => $entity_type ? sanitize_key( $entity_type ) : null,
				'entity_id'   => $entity_id > 0 ? $entity_id : null,
				'user_id'     => get_current_user_id() ?: null,
				'ip_address'  => self::get_user_ip(),
				'user_agent'  => isset( $_SERVER['HTTP_USER_AGENT'] )
					? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 300 )
					: null,
				'details'     => null !== $details
					? wp_json_encode( $details, JSON_UNESCAPED_UNICODE )
					: null,
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Lista registros de auditoría con filtros y paginación.
	 *
	 * @param  array $filters Claves: page, per_page, operation, entity_type, user_id, search.
	 * @return array{items:array, total:int, page:int, per_page:int, total_pages:int}
	 */
	public static function get_logs( array $filters = array() ): array {
		global $wpdb;

		$table    = $wpdb->prefix . self::TABLE;
		$page     = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$per_page = min( 100, max( 10, (int) ( $filters['per_page'] ?? 25 ) ) );
		$offset   = ( $page - 1 ) * $per_page;

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['operation'] ) ) {
			$where[]  = 'a.operation = %s';
			$params[] = sanitize_key( (string) $filters['operation'] );
		}
		if ( ! empty( $filters['entity_type'] ) ) {
			$where[]  = 'a.entity_type = %s';
			$params[] = sanitize_key( (string) $filters['entity_type'] );
		}
		if ( ! empty( $filters['user_id'] ) ) {
			$where[]  = 'a.user_id = %d';
			$params[] = absint( $filters['user_id'] );
		}
		if ( ! empty( $filters['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $filters['search'] ) ) . '%';
			$where[]  = '(a.operation LIKE %s OR a.entity_type LIKE %s OR a.details LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = 'WHERE ' . implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM `{$table}` a {$where_sql}";
		$total     = $params
			? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) )
			: (int) $wpdb->get_var( $count_sql );

		$data_sql    = "SELECT a.*, u.display_name AS user_name, u.user_login
						FROM `{$table}` a
						LEFT JOIN `{$wpdb->users}` u ON u.ID = a.user_id
						{$where_sql}
						ORDER BY a.id DESC
						LIMIT %d OFFSET %d";
		$data_params = array_merge( $params, array( $per_page, $offset ) );
		$rows        = $wpdb->get_results( $wpdb->prepare( $data_sql, ...$data_params ) ) ?: array();

		foreach ( $rows as $row ) {
			$row->id          = (int) $row->id;
			$row->entity_id   = $row->entity_id ? (int) $row->entity_id : null;
			$row->user_id     = $row->user_id ? (int) $row->user_id : null;
			$row->details_arr = $row->details ? json_decode( $row->details, true ) : null;
		}

		return array(
			'items'       => $rows,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
		);
	}

	/**
	 * Obtiene la IP real del usuario evitando cabeceras de proxy falsificadas.
	 */
	private static function get_user_ip(): string {
		$keys = array(
			'HTTP_CLIENT_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_FORWARDED',
			'HTTP_X_CLUSTER_CLIENT_IP',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
			'REMOTE_ADDR',
		);

		foreach ( $keys as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = filter_var(
					strtok( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ), ',' ),
					FILTER_VALIDATE_IP
				);
				if ( $ip ) {
					return $ip;
				}
			}
		}

		return '0.0.0.0';
	}
}
