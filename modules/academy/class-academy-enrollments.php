<?php
/**
 * Aura Academy Enrollments & Offline Orders Manager
 * Matrículas (self, manual, csv, order, bridge), verificación de cupos,
 * expiración, cupones, órdenes offline y enlace automático con wp_aura_students.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Enrollments {

	const TABLE         = 'aura_academy_enrollments';
	const TABLE_ORDERS  = 'aura_academy_orders';
	const TABLE_COUPONS = 'aura_academy_coupons';

	const SOURCES         = array( 'self', 'manual', 'csv', 'order', 'bridge' );
	const STATUSES        = array( 'pending', 'active', 'completed', 'expired', 'cancelled' );
	const PAYMENT_METHODS = array( 'free', 'offline', 'transfer', 'cash', 'stripe', 'other' );
	const ORDER_STATUSES  = array( 'pending', 'paid', 'cancelled', 'refunded' );

	/**
	 * Verifica si un identificador de método de pago es válido (offline o pasarela registrada).
	 */
	public static function is_valid_payment_method( string $method ): bool {
		$method = sanitize_key( $method );
		if ( in_array( $method, self::PAYMENT_METHODS, true ) ) {
			return true;
		}
		return class_exists( 'Aura_Academy_Gateways_Manager' ) && Aura_Academy_Gateways_Manager::is_gateway_method( $method );
	}

	// ─────────────────────────────────────────────────────────────
	// MATRÍCULAS
	// ─────────────────────────────────────────────────────────────

	/**
	 * Matricula (o reactiva) a un usuario en un curso.
	 *
	 * @param  int   $course_id ID del curso.
	 * @param  int   $user_id   ID de usuario WordPress.
	 * @param  array $args      Claves: source, order_id, status, expires_at, check_capacity, check_prerequisites, fail_on_duplicate.
	 * @return int|WP_Error ID de la matrícula o error.
	 */
	public static function enroll( int $course_id, int $user_id, array $args = array() ) {
		global $wpdb;

		if ( $course_id <= 0 || $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return new WP_Error( 'invalid_args', __( 'Curso o usuario inválido.', 'aura-suite' ) );
		}

		$course = Aura_Academy_Courses::get( $course_id, false );
		if ( ! $course ) {
			return new WP_Error( 'course_not_found', __( 'Curso no encontrado.', 'aura-suite' ) );
		}

		$table    = $wpdb->prefix . self::TABLE;
		$existing = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$table}` WHERE course_id = %d AND user_id = %d",
			$course_id,
			$user_id
		) );

		$raw_source = (string) ( $args['source'] ?? 'manual' );
		$source     = in_array( $raw_source, self::SOURCES, true ) ? $raw_source : 'manual';
		$raw_status = (string) ( $args['status'] ?? 'active' );
		$status     = in_array( $raw_status, self::STATUSES, true ) ? $raw_status : 'active';
		$order_id = ! empty( $args['order_id'] ) ? absint( $args['order_id'] ) : null;

		if ( $existing ) {
			if ( ! empty( $args['fail_on_duplicate'] ) && in_array( $existing->status, array( 'active', 'completed', 'pending' ), true ) ) {
				return new WP_Error( 'already_enrolled', __( 'El usuario ya está matriculado en este curso.', 'aura-suite' ) );
			}

			if ( in_array( $existing->status, array( 'cancelled', 'expired', 'pending' ), true ) || ! empty( $args['force_status'] ) ) {
				$check_capacity = $args['check_capacity'] ?? true;
				if ( $check_capacity && $course->capacity > 0 && in_array( $status, array( 'active', 'completed' ), true ) && ! in_array( $existing->status, array( 'active', 'completed' ), true ) ) {
					$current_enrolled = (int) $wpdb->get_var( $wpdb->prepare(
						"SELECT COUNT(*) FROM `{$table}` WHERE course_id = %d AND status IN ('active','completed')",
						$course_id
					) );
					if ( $current_enrolled >= $course->capacity ) {
						return new WP_Error( 'course_full', __( 'El curso ha alcanzado su cupo máximo.', 'aura-suite' ) );
					}
				}
				$update = array(
					'status'   => $status,
					'source'   => $source,
					'order_id' => $order_id ?: $existing->order_id,
				);
				if ( 'active' === $status && in_array( $existing->status, array( 'cancelled', 'expired' ), true ) ) {
					$update['enrolled_at'] = current_time( 'mysql' );
				}
				if ( array_key_exists( 'expires_at', $args ) ) {
					$update['expires_at'] = $args['expires_at'] ?: null;
				} elseif ( 'active' === $status && in_array( $existing->status, array( 'cancelled', 'expired' ), true ) ) {
					if ( ! empty( $course->settings['access_days'] ) && (int) $course->settings['access_days'] > 0 ) {
						$days                 = (int) $course->settings['access_days'];
						$update['expires_at'] = gmdate( 'Y-m-d H:i:s', strtotime( "+{$days} days", current_time( 'timestamp' ) ) );
					} elseif ( ! empty( $existing->expires_at ) && strtotime( $existing->expires_at ) < current_time( 'timestamp' ) ) {
						$update['expires_at'] = null;
					}
				}
				$wpdb->update( $table, $update, array( 'id' => (int) $existing->id ) );
				do_action( 'aura_academy_enrolled', (int) $existing->id, $course_id, $user_id, $status );
			}

			return (int) $existing->id;
		}

		// Verificar cupos si el curso tiene capacidad máxima definida.
		$check_capacity = $args['check_capacity'] ?? true;
		if ( $check_capacity && $course->capacity > 0 ) {
			$current_enrolled = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table}` WHERE course_id = %d AND status IN ('active','completed')",
				$course_id
			) );
			if ( $current_enrolled >= $course->capacity ) {
				return new WP_Error( 'course_full', __( 'El curso ha alcanzado su cupo máximo.', 'aura-suite' ) );
			}
		}

		// Verificar prerrequisitos si se solicita.
		if ( ! empty( $args['check_prerequisites'] ) ) {
			$prereq = Aura_Academy_Courses::check_prerequisites_met( $course_id, $user_id );
			if ( ! $prereq['met'] ) {
				return new WP_Error( 'prerequisites_not_met', __( 'Debes completar los cursos prerrequisito antes de matricularte.', 'aura-suite' ) );
			}
		}

		$student_id = self::find_linked_student_id( $user_id );
		$now        = current_time( 'mysql' );
		$expires_at = ! empty( $args['expires_at'] ) ? sanitize_text_field( (string) $args['expires_at'] ) : null;

		if ( ! $expires_at && ! empty( $course->settings['access_days'] ) && (int) $course->settings['access_days'] > 0 ) {
			$days       = (int) $course->settings['access_days'];
			$expires_at = gmdate( 'Y-m-d H:i:s', strtotime( "+{$days} days", current_time( 'timestamp' ) ) );
		}

		$res = $wpdb->insert(
			$table,
			array(
				'course_id'    => $course_id,
				'user_id'      => $user_id,
				'student_id'   => $student_id,
				'source'       => $source,
				'order_id'     => $order_id,
				'status'       => $status,
				'progress_pct' => 0.00,
				'enrolled_at'  => $now,
				'expires_at'   => $expires_at,
			)
		);

		if ( false === $res ) {
			return new WP_Error( 'db_error', __( 'No se pudo registrar la matrícula.', 'aura-suite' ) );
		}

		$enrollment_id = (int) $wpdb->insert_id;

		Aura_Academy_Audit::log( 'enrollment_created', 'enrollment', $enrollment_id, array(
			'course_id'  => $course_id,
			'user_id'    => $user_id,
			'student_id' => $student_id,
			'source'     => $source,
			'status'     => $status,
		) );

		do_action( 'aura_academy_enrolled', $enrollment_id, $course_id, $user_id, $status );

		return $enrollment_id;
	}

	/**
	 * Auto-matrícula desde el frontend según el modo de acceso del curso.
	 *
	 * @return array|WP_Error
	 */
	public static function self_enroll( int $course_id, ?int $user_id = null, string $coupon_code = '', array $order_data = array() ) {
		$uid = $user_id ?: get_current_user_id();
		if ( $uid <= 0 ) {
			return new WP_Error( 'login_required', __( 'Debes iniciar sesión para inscribirte.', 'aura-suite' ) );
		}

		$course = Aura_Academy_Courses::get( $course_id, false );
		if ( ! $course || 'published' !== $course->status ) {
			return new WP_Error( 'course_unavailable', __( 'El curso no está disponible para matrícula.', 'aura-suite' ) );
		}

		$existing = self::get_by_course_user( $course_id, $uid );
		if ( $existing && in_array( $existing->status, array( 'active', 'completed' ), true ) ) {
			return array(
				'action'        => 'already_enrolled',
				'enrollment_id' => (int) $existing->id,
				'status'        => $existing->status,
			);
		}

		$prereq = Aura_Academy_Courses::check_prerequisites_met( $course_id, $uid );
		if ( ! $prereq['met'] ) {
			return new WP_Error( 'prerequisites_not_met', __( 'Debes completar primero los cursos prerrequisito.', 'aura-suite' ) );
		}

		if ( $course->capacity > 0 && ( ! $existing || ! in_array( $existing->status, array( 'active', 'completed' ), true ) ) ) {
			global $wpdb;
			$t_enroll         = $wpdb->prefix . self::TABLE;
			$current_enrolled = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM `{$t_enroll}` WHERE course_id = %d AND status IN ('active','completed')",
				$course_id
			) );
			if ( $current_enrolled >= $course->capacity ) {
				return new WP_Error( 'course_full', __( 'El curso ha alcanzado su cupo máximo.', 'aura-suite' ) );
			}
		}

		if ( 'paid' === $course->access_mode ) {
			$price = (float) $course->effective_price;
			if ( '' !== trim( $coupon_code ) ) {
				$coupon_check = self::validate_coupon( $coupon_code, $course_id, $price );
				if ( is_wp_error( $coupon_check ) ) {
					return $coupon_check;
				}
				$final_amount = (float) $coupon_check['final_amount'];
			} else {
				$final_amount = $price;
			}

			if ( $final_amount <= 0 ) {
				$enrollment_id = self::enroll( $course_id, $uid, array(
					'source' => 'self',
					'status' => 'active',
				) );
				if ( is_wp_error( $enrollment_id ) ) {
					return $enrollment_id;
				}
				if ( '' !== trim( $coupon_code ) ) {
					self::increment_coupon_use( $coupon_code );
				}
				return array(
					'action'        => 'enrolled',
					'enrollment_id' => $enrollment_id,
					'status'        => 'active',
				);
			}

			$order_id = self::create_offline_order( $course_id, $uid, array_merge( $order_data, array(
				'coupon_code' => $coupon_code,
			) ) );
			if ( is_wp_error( $order_id ) ) {
				return $order_id;
			}

			return array(
				'action'   => 'order_created',
				'order_id' => $order_id,
				'amount'   => $final_amount,
				'status'   => 'pending',
			);
		}

		$target_status = ( 'approval' === $course->access_mode ) ? 'pending' : 'active';
		$enrollment_id = self::enroll( $course_id, $uid, array(
			'source'              => 'self',
			'status'              => $target_status,
			'check_prerequisites' => true,
		) );

		if ( is_wp_error( $enrollment_id ) ) {
			return $enrollment_id;
		}

		return array(
			'action'        => ( 'pending' === $target_status ) ? 'pending_approval' : 'enrolled',
			'enrollment_id' => $enrollment_id,
			'status'        => $target_status,
		);
	}

	/**
	 * Importación masiva de matrículas desde contenido CSV.
	 * Columnas soportadas: email (o user_email), first_name, last_name, status.
	 *
	 * @return array{enrolled:int, skipped:int, created_users:int, errors:array}
	 */
	public static function bulk_enroll_csv( int $course_id, string $csv_content, array $options = array() ) {
		$course = Aura_Academy_Courses::get( $course_id, false );
		if ( ! $course ) {
			return new WP_Error( 'course_not_found', __( 'Curso no encontrado.', 'aura-suite' ) );
		}

		$csv_content = preg_replace( '/^\xEF\xBB\xBF/', '', $csv_content );
		$lines       = preg_split( '/\r\n|\r|\n/', trim( (string) $csv_content ) );
		if ( empty( $lines ) ) {
			return new WP_Error( 'empty_csv', __( 'El archivo CSV está vacío.', 'aura-suite' ) );
		}

		$create_users  = ! empty( $options['create_users'] );
		$raw_def_stat  = strtolower( trim( (string) ( $options['status'] ?? 'active' ) ) );
		$default_stat  = in_array( $raw_def_stat, self::STATUSES, true ) ? $raw_def_stat : 'active';
		$enrolled      = 0;
		$skipped       = 0;
		$created_users = 0;
		$errors        = array();

		$header_map = null;
		foreach ( $lines as $idx => $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			// Detectar separador (coma o punto y coma).
			$delimiter = ( substr_count( $line, ';' ) > substr_count( $line, ',' ) ) ? ';' : ',';
			$cols      = str_getcsv( $line, $delimiter );
			$cols      = array_map( 'trim', $cols );

			if ( 0 === $idx ) {
				$lower = array_map( 'strtolower', $cols );
				if ( in_array( 'email', $lower, true ) || in_array( 'user_email', $lower, true ) || in_array( 'correo', $lower, true ) ) {
					$header_map = $lower;
					continue;
				}
			}

			$email      = '';
			$first_name = '';
			$last_name  = '';
			$row_status = $default_stat;

			if ( is_array( $header_map ) ) {
				$assoc = array();
				foreach ( $header_map as $col_i => $col_name ) {
					$assoc[ $col_name ] = $cols[ $col_i ] ?? '';
				}
				$email      = sanitize_email( $assoc['email'] ?? $assoc['user_email'] ?? $assoc['correo'] ?? '' );
				$first_name = sanitize_text_field( $assoc['first_name'] ?? $assoc['nombre'] ?? '' );
				$last_name  = sanitize_text_field( $assoc['last_name'] ?? $assoc['apellido'] ?? '' );
				$raw_row_status = strtolower( trim( (string) ( $assoc['status'] ?? $assoc['estado'] ?? '' ) ) );
				if ( '' !== $raw_row_status && in_array( $raw_row_status, self::STATUSES, true ) ) {
					$row_status = $raw_row_status;
				}
			} else {
				$email      = sanitize_email( $cols[0] ?? '' );
				$first_name = sanitize_text_field( $cols[1] ?? '' );
				$last_name  = sanitize_text_field( $cols[2] ?? '' );
			}

			if ( ! is_email( $email ) ) {
				$skipped++;
				$errors[] = sprintf( __( 'Línea %d: correo inválido (%s).', 'aura-suite' ), $idx + 1, $cols[0] ?? '' );
				continue;
			}

			$user = get_user_by( 'email', $email );
			if ( ! $user ) {
				if ( ! $create_users ) {
					$skipped++;
					$errors[] = sprintf( __( 'Línea %d: usuario no registrado (%s).', 'aura-suite' ), $idx + 1, $email );
					continue;
				}
				$login    = sanitize_user( strstr( $email, '@', true ), true ) ?: ( 'alumno_' . wp_rand( 1000, 9999 ) );
				$base_log = $login;
				$n        = 2;
				while ( username_exists( $login ) ) {
					$login = $base_log . $n++;
				}
				$new_uid = wp_insert_user( array(
					'user_login'   => $login,
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 12, true ),
					'first_name'   => $first_name,
					'last_name'    => $last_name,
					'display_name' => trim( $first_name . ' ' . $last_name ) ?: $login,
					'role'         => wp_roles()->is_role( 'academic_student' ) ? 'academic_student' : 'subscriber',
				) );
				if ( is_wp_error( $new_uid ) ) {
					$skipped++;
					$errors[] = sprintf( __( 'Línea %d: %s', 'aura-suite' ), $idx + 1, $new_uid->get_error_message() );
					continue;
				}
				$u_obj = get_userdata( $new_uid );
				if ( $u_obj ) {
					$u_obj->add_cap( 'aura_academy_learn' );
				}
				$created_users++;
				$uid = (int) $new_uid;
			} else {
				$uid = (int) $user->ID;
			}

			$res = self::enroll( $course_id, $uid, array(
				'source'         => 'csv',
				'status'         => $row_status,
				'check_capacity' => false,
			) );
			if ( is_wp_error( $res ) ) {
				$skipped++;
				$errors[] = sprintf( __( 'Línea %d (%s): %s', 'aura-suite' ), $idx + 1, $email, $res->get_error_message() );
			} else {
				$enrolled++;
			}
		}

		Aura_Academy_Audit::log( 'enrollments_csv_imported', 'course', $course_id, array(
			'enrolled'      => $enrolled,
			'skipped'       => $skipped,
			'created_users' => $created_users,
		) );

		return array(
			'enrolled'      => $enrolled,
			'skipped'       => $skipped,
			'created_users' => $created_users,
			'errors'        => $errors,
		);
	}

	public static function get( int $enrollment_id ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $enrollment_id ) );
		return $row ? self::hydrate_enrollment( $row ) : null;
	}

	public static function get_by_course_user( int $course_id, int $user_id ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		$row   = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$table}` WHERE course_id = %d AND user_id = %d",
			$course_id,
			$user_id
		) );
		return $row ? self::hydrate_enrollment( $row ) : null;
	}

	/**
	 * Lista matrículas con filtros y paginación.
	 */
	public static function get_list( array $filters = array() ): array {
		global $wpdb;

		$table     = $wpdb->prefix . self::TABLE;
		$t_courses = $wpdb->prefix . 'aura_academy_courses';
		$page      = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$per_page  = min( 100, max( 1, (int) ( $filters['per_page'] ?? 25 ) ) );
		$offset    = ( $page - 1 ) * $per_page;

		$where  = array( 'c.active = 1' );
		$params = array();

		if ( empty( $filters['skip_acl'] ) ) {
			$where[] = '(' . Aura_Academy_Roles::get_visibility_where_sql( 'c' ) . ')';
		}

		if ( ! empty( $filters['course_id'] ) ) {
			$where[]  = 'e.course_id = %d';
			$params[] = absint( $filters['course_id'] );
		}
		if ( ! empty( $filters['user_id'] ) ) {
			$where[]  = 'e.user_id = %d';
			$params[] = absint( $filters['user_id'] );
		}
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], self::STATUSES, true ) ) {
			$where[]  = 'e.status = %s';
			$params[] = $filters['status'];
		}
		if ( ! empty( $filters['source'] ) && in_array( $filters['source'], self::SOURCES, true ) ) {
			$where[]  = 'e.source = %s';
			$params[] = $filters['source'];
		}
		if ( ! empty( $filters['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $filters['search'] ) ) . '%';
			$where[]  = '(u.display_name LIKE %s OR u.user_email LIKE %s OR c.title LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = 'WHERE ' . implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*)
					  FROM `{$table}` e
					  INNER JOIN `{$t_courses}` c ON c.id = e.course_id
					  LEFT JOIN `{$wpdb->users}` u ON u.ID = e.user_id
					  {$where_sql}";
		$total     = $params
			? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) )
			: (int) $wpdb->get_var( $count_sql );

		$data_sql = "SELECT e.*, c.title AS course_title, c.slug AS course_slug, c.area_id,
							u.display_name AS user_name, u.user_email, u.user_login
					 FROM `{$table}` e
					 INNER JOIN `{$t_courses}` c ON c.id = e.course_id
					 LEFT JOIN `{$wpdb->users}` u ON u.ID = e.user_id
					 {$where_sql}
					 ORDER BY e.id DESC
					 LIMIT %d OFFSET %d";
		$data_params = array_merge( $params, array( $per_page, $offset ) );
		$rows        = $wpdb->get_results( $wpdb->prepare( $data_sql, ...$data_params ) ) ?: array();

		foreach ( $rows as $row ) {
			self::hydrate_enrollment( $row );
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
	 * Devuelve los cursos en los que está matriculado un usuario (para portal alumno).
	 */
	public static function get_user_enrollments( int $user_id, string $status = '' ): array {
		$filters = array(
			'user_id'  => $user_id,
			'per_page' => 100,
			'skip_acl' => true,
		);
		if ( '' !== $status ) {
			$filters['status'] = $status;
		}
		$res = self::get_list( $filters );
		return $res['items'];
	}

	/**
	 * Cambia el estado de una matrícula (p.ej. aprobar pending -> active o cancelar).
	 */
	public static function update_status( int $enrollment_id, string $status ) {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return new WP_Error( 'invalid_status', __( 'Estado de matrícula inválido.', 'aura-suite' ) );
		}

		$enrollment = self::get( $enrollment_id );
		if ( ! $enrollment ) {
			return new WP_Error( 'not_found', __( 'Matrícula no encontrada.', 'aura-suite' ) );
		}

		$update = array( 'status' => $status );
		if ( 'completed' === $status && empty( $enrollment->completed_at ) ) {
			$update['completed_at'] = current_time( 'mysql' );
			$update['progress_pct'] = 100.00;
		}

		$wpdb->update( $wpdb->prefix . self::TABLE, $update, array( 'id' => $enrollment_id ) );

		Aura_Academy_Audit::log( 'enrollment_status_updated', 'enrollment', $enrollment_id, array(
			'old_status' => $enrollment->status,
			'new_status' => $status,
		) );

		if ( 'active' === $status && 'pending' === $enrollment->status ) {
			do_action( 'aura_academy_enrollment_approved', $enrollment_id, $enrollment->course_id, $enrollment->user_id );
		}

		return true;
	}

	/**
	 * Marca como expiradas las matrículas cuya fecha límite ya venció (ejecutado por cron).
	 */
	public static function expire_due_enrollments(): int {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		$now   = current_time( 'mysql' );

		$affected = $wpdb->query( $wpdb->prepare(
			"UPDATE `{$table}` SET status = 'expired'
			 WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at < %s",
			$now
		) );

		return max( 0, (int) $affected );
	}

	// ─────────────────────────────────────────────────────────────
	// ÓRDENES OFFLINE Y CUPONES
	// ─────────────────────────────────────────────────────────────

	/**
	 * Valida un cupón para un curso y precio dados.
	 *
	 * @return array|WP_Error
	 */
	public static function validate_coupon( string $code, int $course_id, float $price ) {
		global $wpdb;
		$code  = strtoupper( sanitize_text_field( trim( $code ) ) );
		$table = $wpdb->prefix . self::TABLE_COUPONS;

		$coupon = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$table}` WHERE code = %s AND active = 1",
			$code
		) );

		if ( ! $coupon ) {
			return new WP_Error( 'invalid_coupon', __( 'Cupón inválido o inactivo.', 'aura-suite' ) );
		}
		if ( ! empty( $coupon->course_id ) && (int) $coupon->course_id !== $course_id ) {
			return new WP_Error( 'coupon_wrong_course', __( 'Este cupón no aplica para este curso.', 'aura-suite' ) );
		}
		if ( ! empty( $coupon->expires_at ) && strtotime( $coupon->expires_at ) < current_time( 'timestamp' ) ) {
			return new WP_Error( 'coupon_expired', __( 'Este cupón ha expirado.', 'aura-suite' ) );
		}
		if ( (int) $coupon->max_uses > 0 && (int) $coupon->used_count >= (int) $coupon->max_uses ) {
			return new WP_Error( 'coupon_exhausted', __( 'Este cupón alcanzó el límite de usos.', 'aura-suite' ) );
		}

		$discount = 0.0;
		if ( 'percent' === $coupon->discount_type ) {
			$pct      = min( 100.0, max( 0.0, (float) $coupon->discount_value ) );
			$discount = round( $price * ( $pct / 100.0 ), 2 );
		} else {
			$discount = min( $price, max( 0.0, (float) $coupon->discount_value ) );
		}

		return array(
			'coupon'          => $coupon,
			'discount_amount' => $discount,
			'final_amount'    => max( 0.0, round( $price - $discount, 2 ) ),
		);
	}

	/**
	 * Crea una orden offline pendiente de aprobación/pago.
	 *
	 * @return int|WP_Error ID de la orden o error.
	 */
	public static function create_offline_order( int $course_id, int $user_id, array $data = array() ) {
		global $wpdb;

		$course = Aura_Academy_Courses::get( $course_id, false );
		if ( ! $course ) {
			return new WP_Error( 'course_not_found', __( 'Curso no encontrado.', 'aura-suite' ) );
		}
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return new WP_Error( 'invalid_user', __( 'Usuario inválido.', 'aura-suite' ) );
		}

		$base_amount     = isset( $data['amount'] ) ? max( 0.0, round( (float) $data['amount'], 2 ) ) : (float) $course->effective_price;
		$discount_amount = 0.0;
		$coupon_code     = '';

		if ( ! empty( $data['coupon_code'] ) ) {
			$check = self::validate_coupon( (string) $data['coupon_code'], $course_id, $base_amount );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
			$discount_amount = (float) $check['discount_amount'];
			$base_amount     = (float) $check['final_amount'];
			$coupon_code     = strtoupper( sanitize_text_field( (string) $data['coupon_code'] ) );
		}

		$raw_method = sanitize_key( (string) ( $data['payment_method'] ?? 'offline' ) );
		$method     = self::is_valid_payment_method( $raw_method ) ? $raw_method : 'offline';

		$res = $wpdb->insert(
			$wpdb->prefix . self::TABLE_ORDERS,
			array(
				'course_id'       => $course_id,
				'user_id'         => $user_id,
				'amount'          => $base_amount,
				'discount_amount' => $discount_amount,
				'coupon_code'     => $coupon_code ?: null,
				'payment_method'  => $method,
				'status'          => 'pending',
				'reference'       => sanitize_text_field( (string) ( $data['reference'] ?? '' ) ) ?: null,
				'notes'           => sanitize_textarea_field( (string) ( $data['notes'] ?? '' ) ) ?: null,
				'created_at'      => current_time( 'mysql' ),
			)
		);

		if ( false === $res ) {
			return new WP_Error( 'db_error', __( 'No se pudo crear la orden.', 'aura-suite' ) );
		}

		$order_id = (int) $wpdb->insert_id;
		Aura_Academy_Audit::log( 'order_created', 'order', $order_id, array(
			'course_id' => $course_id,
			'user_id'   => $user_id,
			'amount'    => $base_amount,
			'method'    => $method,
		) );

		return $order_id;
	}

	/**
	 * Marca una orden offline como pagada, activa la matrícula y dispara aura_academy_order_paid.
	 *
	 * @return bool|WP_Error
	 */
	public static function mark_order_paid( int $order_id, ?int $approved_by = null ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_ORDERS;

		$order = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $order_id ) );
		if ( ! $order ) {
			return new WP_Error( 'order_not_found', __( 'Orden no encontrada.', 'aura-suite' ) );
		}
		if ( 'paid' === $order->status ) {
			return true;
		}

		$approver = $approved_by ?: ( get_current_user_id() ?: null );
		$paid_at  = current_time( 'mysql' );

		$res = $wpdb->update(
			$table,
			array(
				'status'      => 'paid',
				'approved_by' => $approver,
				'paid_at'     => $paid_at,
			),
			array( 'id' => $order_id )
		);

		if ( false === $res ) {
			return new WP_Error( 'db_error', __( 'No se pudo aprobar el pago de la orden.', 'aura-suite' ) );
		}

		if ( ! empty( $order->coupon_code ) ) {
			self::increment_coupon_use( (string) $order->coupon_code );
		}

		$enrollment_id = self::enroll( (int) $order->course_id, (int) $order->user_id, array(
			'source'       => 'order',
			'order_id'     => $order_id,
			'status'       => 'active',
			'force_status' => true,
		) );

		if ( is_wp_error( $enrollment_id ) ) {
			return $enrollment_id;
		}

		$order->status      = 'paid';
		$order->approved_by = $approver;
		$order->paid_at     = $paid_at;

		Aura_Academy_Audit::log( 'order_paid', 'order', $order_id, array(
			'course_id'     => (int) $order->course_id,
			'user_id'       => (int) $order->user_id,
			'enrollment_id' => $enrollment_id,
			'amount'        => (float) $order->amount,
		) );

		do_action( 'aura_academy_order_paid', $order_id, (int) $order->course_id, (int) $order->user_id, $order );

		return true;
	}

	public static function cancel_order( int $order_id, string $reason = '' ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_ORDERS;
		$order = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $order_id ) );
		if ( ! $order ) {
			return new WP_Error( 'order_not_found', __( 'Orden no encontrada.', 'aura-suite' ) );
		}

		$notes = trim( (string) $order->notes . ( '' !== $reason ? "\nCancelación: " . sanitize_text_field( $reason ) : '' ) );
		$wpdb->update(
			$table,
			array(
				'status' => 'cancelled',
				'notes'  => $notes ?: null,
			),
			array( 'id' => $order_id )
		);

		Aura_Academy_Audit::log( 'order_cancelled', 'order', $order_id, array( 'reason' => $reason ) );
		return true;
	}

	/**
	 * Actualiza el campo reference (ID de sesión o transacción) de una orden.
	 */
	public static function set_order_reference( int $order_id, string $reference ): bool {
		global $wpdb;
		$reference = substr( sanitize_text_field( trim( $reference ) ), 0, 191 );
		if ( $order_id <= 0 || '' === $reference ) {
			return false;
		}
		$res = $wpdb->update(
			$wpdb->prefix . self::TABLE_ORDERS,
			array( 'reference' => $reference ),
			array( 'id' => $order_id ),
			array( '%s' ),
			array( '%d' )
		);
		return false !== $res;
	}

	/**
	 * Cancela órdenes pendientes previas de pasarelas online de un mismo usuario y curso
	 * antes de iniciar un nuevo intento de pago para evitar acumulación de órdenes abandonadas.
	 */
	public static function cancel_pending_gateway_orders( int $course_id, int $user_id, string $gateway_id = '' ): int {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_ORDERS;
		if ( '' !== $gateway_id ) {
			$rows = $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM `{$table}` WHERE course_id = %d AND user_id = %d AND status = 'pending' AND payment_method = %s",
				$course_id,
				$user_id,
				sanitize_key( $gateway_id )
			) ) ?: array();
		} else {
			$rows = $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM `{$table}` WHERE course_id = %d AND user_id = %d AND status = 'pending' AND payment_method NOT IN ('free','offline','transfer','cash','other')",
				$course_id,
				$user_id
			) ) ?: array();
		}

		$cnt = 0;
		foreach ( $rows as $oid ) {
			if ( true === self::cancel_order( (int) $oid, __( 'Reemplazada por un nuevo intento de pago online.', 'aura-suite' ) ) ) {
				$cnt++;
			}
		}
		return $cnt;
	}

	public static function get_order( int $order_id ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_ORDERS;
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $order_id ) );
		if ( $row ) {
			$row->id              = (int) $row->id;
			$row->course_id       = (int) $row->course_id;
			$row->user_id         = (int) $row->user_id;
			$row->amount          = (float) $row->amount;
			$row->discount_amount = (float) $row->discount_amount;
		}
		return $row;
	}

	public static function get_orders( array $filters = array() ): array {
		global $wpdb;
		$table     = $wpdb->prefix . self::TABLE_ORDERS;
		$t_courses = $wpdb->prefix . 'aura_academy_courses';
		$page      = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$per_page  = min( 100, max( 1, (int) ( $filters['per_page'] ?? 25 ) ) );
		$offset    = ( $page - 1 ) * $per_page;

		$where  = array( '1=1' );
		$params = array();

		if ( empty( $filters['skip_acl'] ) ) {
			$where[] = '(' . Aura_Academy_Roles::get_visibility_where_sql( 'c' ) . ')';
		}
		if ( ! empty( $filters['course_id'] ) ) {
			$where[]  = 'o.course_id = %d';
			$params[] = absint( $filters['course_id'] );
		}
		if ( ! empty( $filters['user_id'] ) ) {
			$where[]  = 'o.user_id = %d';
			$params[] = absint( $filters['user_id'] );
		}
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], self::ORDER_STATUSES, true ) ) {
			$where[]  = 'o.status = %s';
			$params[] = $filters['status'];
		}

		$where_sql = 'WHERE ' . implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM `{$table}` o INNER JOIN `{$t_courses}` c ON c.id = o.course_id {$where_sql}";
		$total     = $params
			? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) )
			: (int) $wpdb->get_var( $count_sql );

		$data_sql = "SELECT o.*, c.title AS course_title, c.currency, u.display_name AS user_name, u.user_email
					 FROM `{$table}` o
					 INNER JOIN `{$t_courses}` c ON c.id = o.course_id
					 LEFT JOIN `{$wpdb->users}` u ON u.ID = o.user_id
					 {$where_sql}
					 ORDER BY o.id DESC
					 LIMIT %d OFFSET %d";
		$data_params = array_merge( $params, array( $per_page, $offset ) );
		$rows        = $wpdb->get_results( $wpdb->prepare( $data_sql, ...$data_params ) ) ?: array();

		foreach ( $rows as $row ) {
			$row->id              = (int) $row->id;
			$row->course_id       = (int) $row->course_id;
			$row->user_id         = (int) $row->user_id;
			$row->amount          = (float) $row->amount;
			$row->discount_amount = (float) $row->discount_amount;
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
	 * Guarda (crea o actualiza) un cupón de descuento.
	 */
	public static function save_coupon( array $data ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_COUPONS;

		$code = strtoupper( sanitize_text_field( (string) ( $data['code'] ?? '' ) ) );
		if ( '' === $code ) {
			return new WP_Error( 'missing_code', __( 'El código del cupón es obligatorio.', 'aura-suite' ) );
		}

		$payload = array(
			'code'           => $code,
			'discount_type'  => in_array( $data['discount_type'] ?? 'percent', array( 'percent', 'fixed' ), true ) ? $data['discount_type'] : 'percent',
			'discount_value' => max( 0.0, round( (float) ( $data['discount_value'] ?? 0 ), 2 ) ),
			'course_id'      => ! empty( $data['course_id'] ) ? absint( $data['course_id'] ) : null,
			'max_uses'       => max( 0, (int) ( $data['max_uses'] ?? 0 ) ),
			'expires_at'     => ! empty( $data['expires_at'] ) ? sanitize_text_field( (string) $data['expires_at'] ) : null,
			'active'         => isset( $data['active'] ) ? ( ! empty( $data['active'] ) ? 1 : 0 ) : 1,
		);

		$id = absint( $data['id'] ?? 0 );
		if ( $id > 0 ) {
			$wpdb->update( $table, $payload, array( 'id' => $id ) );
			return $id;
		}

		$payload['created_at'] = current_time( 'mysql' );
		$res                   = $wpdb->insert( $table, $payload );
		if ( false === $res ) {
			return new WP_Error( 'db_error', __( 'No se pudo guardar el cupón (verifica que el código sea único).', 'aura-suite' ) );
		}
		return (int) $wpdb->insert_id;
	}

	public static function delete_coupon( int $coupon_id ): bool {
		global $wpdb;
		return false !== $wpdb->delete( $wpdb->prefix . self::TABLE_COUPONS, array( 'id' => $coupon_id ), array( '%d' ) );
	}

	public static function get_coupons(): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_COUPONS;
		return $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY id DESC" ) ?: array();
	}

	// ─────────────────────────────────────────────────────────────
	// HELPERS PRIVADOS
	// ─────────────────────────────────────────────────────────────

	private static function find_linked_student_id( int $user_id ): ?int {
		global $wpdb;
		$t_students = $wpdb->prefix . 'aura_students';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_students ) ) !== $t_students ) {
			return null;
		}
		$sid = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM `{$t_students}` WHERE wp_user_id = %d AND deleted_at IS NULL LIMIT 1",
			$user_id
		) );
		return $sid ? (int) $sid : null;
	}

	private static function increment_coupon_use( string $code ): void {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_COUPONS;
		$wpdb->query( $wpdb->prepare(
			"UPDATE `{$table}` SET used_count = used_count + 1 WHERE code = %s",
			strtoupper( $code )
		) );
	}

	private static function hydrate_enrollment( object $row ): object {
		$row->id             = (int) $row->id;
		$row->course_id      = (int) $row->course_id;
		$row->user_id        = (int) $row->user_id;
		$row->student_id     = $row->student_id ? (int) $row->student_id : null;
		$row->order_id       = $row->order_id ? (int) $row->order_id : null;
		$row->progress_pct   = round( (float) $row->progress_pct, 2 );
		$row->certificate_id = $row->certificate_id ? (int) $row->certificate_id : null;
		if ( ! isset( $row->user_name ) ) {
			$u                = get_userdata( $row->user_id );
			$row->user_name   = $u ? $u->display_name : '—';
			$row->user_email  = $u ? $u->user_email : '';
			$row->user_login  = $u ? $u->user_login : '';
		}
		return $row;
	}
}
