<?php
/**
 * Aura Academy Instructors Manager
 * Catálogo unificado de instructores (academic_teacher, caps LMS/Calendar,
 * tabla wp_aura_students profile_type = 'teacher'), co-instructores y comisiones.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Instructors {

	const TABLE = 'aura_academy_course_instructors';

	/**
	 * Devuelve el catálogo unificado de instructores elegibles y activos.
	 *
	 * @param  array $filters Claves opcionales: search, status ('approved'|'pending'|'all').
	 * @return array
	 */
	public static function get_catalog( array $filters = array() ): array {
		global $wpdb;

		$candidates = array();

		// 1. Usuarios por roles académicos o capacidades LMS / Calendario / Estudiantes.
		$role_users = get_users( array(
			'role__in' => array( 'academic_teacher', 'academic_coordinator', 'academic_director', 'administrator' ),
			'fields'   => array( 'ID', 'user_login', 'display_name', 'user_email' ),
		) );
		foreach ( $role_users as $u ) {
			$candidates[ (int) $u->ID ] = $u;
		}

		$cap_keys = array(
			'aura_academy_manage_courses',
			'aura_academy_grade',
			'aura_cal_manage_calendar',
			'aura_students_courses_manage',
		);
		foreach ( $cap_keys as $cap ) {
			$users = get_users( array(
				'capability' => $cap,
				'fields'     => array( 'ID', 'user_login', 'display_name', 'user_email' ),
			) );
			foreach ( $users as $u ) {
				$candidates[ (int) $u->ID ] = $u;
			}
		}

		// 2. Docentes registrados en wp_aura_students (profile_type = 'teacher').
		$t_students = $wpdb->prefix . 'aura_students';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_students ) ) === $t_students ) {
			$teacher_uids = $wpdb->get_col(
				"SELECT DISTINCT wp_user_id FROM `{$t_students}`
				 WHERE profile_type = 'teacher' AND wp_user_id IS NOT NULL AND wp_user_id > 0 AND deleted_at IS NULL"
			);
			foreach ( (array) $teacher_uids as $uid ) {
				$uid = (int) $uid;
				if ( $uid > 0 && ! isset( $candidates[ $uid ] ) ) {
					$u = get_userdata( $uid );
					if ( $u ) {
						$candidates[ $uid ] = $u;
					}
				}
			}
		}

		// 3. Instructores ya asignados a cursos de Academia.
		$t_inst = $wpdb->prefix . self::TABLE;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_inst ) ) === $t_inst ) {
			$assigned_uids = $wpdb->get_col( "SELECT DISTINCT user_id FROM `{$t_inst}`" );
			foreach ( (array) $assigned_uids as $uid ) {
				$uid = (int) $uid;
				if ( $uid > 0 && ! isset( $candidates[ $uid ] ) ) {
					$u = get_userdata( $uid );
					if ( $u ) {
						$candidates[ $uid ] = $u;
					}
				}
			}
		}

		$search        = strtolower( sanitize_text_field( (string) ( $filters['search'] ?? '' ) ) );
		$status_filter = sanitize_key( (string) ( $filters['status'] ?? '' ) );
		$default_pct   = (float) get_option( 'aura_academy_default_commission_pct', 70.0 );
		$t_courses     = $wpdb->prefix . 'aura_academy_courses';
		$t_enroll      = $wpdb->prefix . 'aura_academy_enrollments';
		$has_courses   = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_courses ) ) === $t_courses );

		$result = array();
		foreach ( $candidates as $uid => $u ) {
			$display_name = $u->display_name ?: $u->user_login;
			if ( '' !== $search ) {
				$haystack = strtolower( $display_name . ' ' . $u->user_email . ' ' . $u->user_login );
				if ( false === strpos( $haystack, $search ) ) {
					continue;
				}
			}

			$meta_status = (string) get_user_meta( $uid, 'aura_academy_instructor_status', true );
			$status      = '' !== $meta_status ? $meta_status : 'approved';
			if ( '' !== $status_filter && 'all' !== $status_filter && $status !== $status_filter ) {
				continue;
			}

			$courses_count  = 0;
			$students_count = 0;
			if ( $has_courses ) {
				$courses_count = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT COUNT(DISTINCT c.id)
					 FROM `{$t_courses}` c
					 LEFT JOIN `{$t_inst}` ci ON ci.course_id = c.id
					 WHERE c.active = 1 AND (c.primary_instructor_id = %d OR ci.user_id = %d)",
					$uid,
					$uid
				) );
				$students_count = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT COUNT(DISTINCT e.id)
					 FROM `{$t_enroll}` e
					 INNER JOIN `{$t_courses}` c ON c.id = e.course_id
					 LEFT JOIN `{$t_inst}` ci ON ci.course_id = c.id
					 WHERE c.active = 1 AND e.status IN ('active','completed')
					   AND (c.primary_instructor_id = %d OR ci.user_id = %d)",
					$uid,
					$uid
				) );
			}

			$custom_pct = get_user_meta( $uid, 'aura_academy_commission_pct', true );

			$result[] = array(
				'user_id'        => $uid,
				'user_login'     => $u->user_login,
				'display_name'   => $display_name,
				'user_email'     => $u->user_email,
				'avatar_url'     => get_avatar_url( $uid, array( 'size' => 64 ) ),
				'status'         => $status,
				'commission_pct' => '' !== $custom_pct ? (float) $custom_pct : $default_pct,
				'courses_count'  => $courses_count,
				'students_count' => $students_count,
			);
		}

		usort( $result, fn( $a, $b ) => strcasecmp( $a['display_name'], $b['display_name'] ) );
		return $result;
	}

	/**
	 * Asigna o actualiza un instructor/co-instructor en un curso con su comisión.
	 */
	public static function assign_to_course(
		int    $course_id,
		int    $user_id,
		string $role = 'co_instructor',
		string $commission_type = 'default',
		float  $commission_value = 0.0
	) {
		global $wpdb;

		if ( $course_id <= 0 || $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return new WP_Error( 'invalid_args', __( 'Curso o usuario instructor inválido.', 'aura-suite' ) );
		}

		$role            = in_array( $role, array( 'lead', 'co_instructor' ), true ) ? $role : 'co_instructor';
		$commission_type = in_array( $commission_type, array( 'default', 'percent', 'fixed' ), true ) ? $commission_type : 'default';
		$table           = $wpdb->prefix . self::TABLE;

		$exists = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM `{$table}` WHERE course_id = %d AND user_id = %d",
			$course_id,
			$user_id
		) );

		$payload = array(
			'role'             => $role,
			'commission_type'  => $commission_type,
			'commission_value' => max( 0, round( $commission_value, 2 ) ),
		);

		if ( $exists ) {
			$wpdb->update( $table, $payload, array( 'course_id' => $course_id, 'user_id' => $user_id ) );
		} else {
			$wpdb->insert( $table, array_merge( $payload, array(
				'course_id'   => $course_id,
				'user_id'     => $user_id,
				'assigned_at' => current_time( 'mysql' ),
			) ) );
		}

		if ( 'lead' === $role ) {
			$wpdb->update(
				$wpdb->prefix . 'aura_academy_courses',
				array( 'primary_instructor_id' => $user_id, 'updated_at' => current_time( 'mysql' ) ),
				array( 'id' => $course_id )
			);
		}

		Aura_Academy_Audit::log( 'instructor_assigned', 'course', $course_id, array(
			'user_id'          => $user_id,
			'role'             => $role,
			'commission_type'  => $commission_type,
			'commission_value' => $commission_value,
		) );

		return true;
	}

	/**
	 * Sincroniza la lista completa de instructores de un curso.
	 *
	 * @param int   $course_id   ID del curso.
	 * @param array $instructors Lista de arrays ['user_id', 'role', 'commission_type', 'commission_value'] o IDs.
	 */
	public static function sync_course_instructors( int $course_id, array $instructors ): bool {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		$wpdb->delete( $table, array( 'course_id' => $course_id ), array( '%d' ) );

		foreach ( $instructors as $item ) {
			if ( is_array( $item ) ) {
				$uid  = absint( $item['user_id'] ?? $item['id'] ?? 0 );
				$role = (string) ( $item['role'] ?? 'co_instructor' );
				$type = (string) ( $item['commission_type'] ?? 'default' );
				$val  = (float) ( $item['commission_value'] ?? 0 );
			} else {
				$uid  = absint( $item );
				$role = 'co_instructor';
				$type = 'default';
				$val  = 0.0;
			}

			if ( $uid > 0 ) {
				self::assign_to_course( $course_id, $uid, $role, $type, $val );
			}
		}

		return true;
	}

	public static function remove_from_course( int $course_id, int $user_id ): bool {
		global $wpdb;
		$wpdb->delete(
			$wpdb->prefix . self::TABLE,
			array( 'course_id' => $course_id, 'user_id' => $user_id ),
			array( '%d', '%d' )
		);
		return true;
	}

	public static function get_course_instructors( int $course_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT ci.*, u.user_login, u.display_name, u.user_email
			 FROM `{$table}` ci
			 INNER JOIN `{$wpdb->users}` u ON u.ID = ci.user_id
			 WHERE ci.course_id = %d
			 ORDER BY FIELD(ci.role, 'lead', 'co_instructor'), u.display_name ASC",
			$course_id
		) ) ?: array();

		foreach ( $rows as $row ) {
			$row->course_id        = (int) $row->course_id;
			$row->user_id          = (int) $row->user_id;
			$row->commission_value = (float) $row->commission_value;
			$row->avatar_url       = get_avatar_url( $row->user_id, array( 'size' => 64 ) );
		}

		return $rows;
	}

	/**
	 * Devuelve los cursos donde el usuario es instructor principal o co-instructor.
	 */
	public static function get_instructor_courses( int $user_id ): array {
		global $wpdb;
		$t_courses = $wpdb->prefix . 'aura_academy_courses';
		$t_inst    = $wpdb->prefix . self::TABLE;

		return $wpdb->get_results( $wpdb->prepare(
			"SELECT DISTINCT c.*
			 FROM `{$t_courses}` c
			 LEFT JOIN `{$t_inst}` ci ON ci.course_id = c.id
			 WHERE c.active = 1 AND (c.primary_instructor_id = %d OR ci.user_id = %d)
			 ORDER BY c.created_at DESC",
			$user_id,
			$user_id
		) ) ?: array();
	}

	/**
	 * Calcula el desglose de comisiones para un ingreso neto de un curso.
	 *
	 * @return array<int, array{user_id:int, display_name:string, role:string, commission_type:string, commission_value:float, amount:float}>
	 */
	public static function calculate_commissions( int $course_id, float $net_amount ): array {
		if ( $net_amount <= 0 ) {
			return array();
		}

		$instructors = self::get_course_instructors( $course_id );
		if ( empty( $instructors ) ) {
			return array();
		}

		$default_pct = (float) get_option( 'aura_academy_default_commission_pct', 70.0 );
		$breakdown   = array();

		foreach ( $instructors as $inst ) {
			$pct_or_val = (float) $inst->commission_value;
			$amount     = 0.0;

			if ( 'fixed' === $inst->commission_type ) {
				$amount = min( $net_amount, max( 0.0, $pct_or_val ) );
			} elseif ( 'percent' === $inst->commission_type ) {
				$amount = round( $net_amount * ( min( 100.0, max( 0.0, $pct_or_val ) ) / 100.0 ), 2 );
			} else {
				$user_pct = get_user_meta( (int) $inst->user_id, 'aura_academy_commission_pct', true );
				$pct      = '' !== $user_pct ? (float) $user_pct : $default_pct;
				$amount   = round( $net_amount * ( min( 100.0, max( 0.0, $pct ) ) / 100.0 ), 2 );
			}

			$breakdown[] = array(
				'user_id'          => (int) $inst->user_id,
				'display_name'     => (string) $inst->display_name,
				'role'             => (string) $inst->role,
				'commission_type'  => (string) $inst->commission_type,
				'commission_value' => $pct_or_val,
				'amount'           => $amount,
			);
		}

		return $breakdown;
	}

	/**
	 * Aprueba o suspende a un instructor y actualiza sus capacidades LMS básicas.
	 */
	public static function set_instructor_status( int $user_id, string $status = 'approved', ?float $default_commission_pct = null ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new WP_Error( 'user_not_found', __( 'Usuario no encontrado.', 'aura-suite' ) );
		}

		$status = in_array( $status, array( 'approved', 'pending', 'suspended' ), true ) ? $status : 'approved';
		update_user_meta( $user_id, 'aura_academy_instructor_status', $status );

		if ( null !== $default_commission_pct ) {
			update_user_meta( $user_id, 'aura_academy_commission_pct', max( 0.0, min( 100.0, round( $default_commission_pct, 2 ) ) ) );
		}

		if ( 'approved' === $status ) {
			$user->add_cap( 'aura_academy_view' );
			$user->add_cap( 'aura_academy_manage_courses' );
			$user->add_cap( 'aura_academy_grade' );
		} elseif ( 'suspended' === $status ) {
			$user->remove_cap( 'aura_academy_manage_courses' );
			$user->remove_cap( 'aura_academy_grade' );
		}

		Aura_Academy_Audit::log( 'instructor_status_updated', 'user', $user_id, array(
			'status'         => $status,
			'commission_pct' => $default_commission_pct,
		) );

		return true;
	}
}
