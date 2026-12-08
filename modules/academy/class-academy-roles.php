<?php
/**
 * Aura Academy Roles & CBAC Helpers
 * Control de permisos por capabilities (aura_academy_*), scoping por áreas
 * (wp_aura_area_users) y propiedad/co-instrucción de cursos.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Roles {

	/**
	 * Verifica si el usuario tiene capacidad administrativa global en Academia.
	 */
	public static function is_admin( ?int $user_id = null ): bool {
		return self::has_cap( 'manage_options', $user_id )
			|| self::has_cap( 'aura_academy_settings', $user_id );
	}

	/**
	 * Verifica permiso general de vista del módulo Academia.
	 */
	public static function can_view( ?int $user_id = null ): bool {
		return self::is_admin( $user_id )
			|| self::has_cap( 'aura_academy_view', $user_id )
			|| self::has_cap( 'aura_academy_manage_courses', $user_id )
			|| self::has_cap( 'aura_academy_manage_students', $user_id )
			|| self::has_cap( 'aura_academy_manage_instructors', $user_id )
			|| self::has_cap( 'aura_academy_grade', $user_id )
			|| self::has_cap( 'aura_academy_reports', $user_id );
	}

	public static function can_manage_courses( ?int $user_id = null ): bool {
		return self::is_admin( $user_id ) || self::has_cap( 'aura_academy_manage_courses', $user_id );
	}

	public static function can_manage_students( ?int $user_id = null ): bool {
		return self::is_admin( $user_id ) || self::has_cap( 'aura_academy_manage_students', $user_id );
	}

	public static function can_manage_instructors( ?int $user_id = null ): bool {
		return self::is_admin( $user_id ) || self::has_cap( 'aura_academy_manage_instructors', $user_id );
	}

	public static function can_grade( ?int $user_id = null ): bool {
		return self::is_admin( $user_id ) || self::has_cap( 'aura_academy_grade', $user_id );
	}

	public static function can_reports( ?int $user_id = null ): bool {
		return self::is_admin( $user_id ) || self::has_cap( 'aura_academy_reports', $user_id );
	}

	public static function can_settings( ?int $user_id = null ): bool {
		return self::is_admin( $user_id );
	}

	public static function can_learn( ?int $user_id = null ): bool {
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 ) {
			return false;
		}
		return self::has_cap( 'aura_academy_learn', $uid )
			|| self::can_view( $uid )
			|| is_user_logged_in();
	}

	/**
	 * Devuelve los IDs de áreas a los que pertenece un usuario.
	 *
	 * @return int[]
	 */
	public static function get_user_area_ids( ?int $user_id = null ): array {
		global $wpdb;

		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 ) {
			return array();
		}

		$t_area_users = $wpdb->prefix . 'aura_area_users';
		$t_areas      = $wpdb->prefix . 'aura_areas';
		$ids          = array();

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_area_users ) ) === $t_area_users ) {
			$rows = $wpdb->get_col(
				$wpdb->prepare( "SELECT area_id FROM `{$t_area_users}` WHERE user_id = %d", $uid )
			);
			foreach ( (array) $rows as $aid ) {
				$ids[] = (int) $aid;
			}
		}

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_areas ) ) === $t_areas ) {
			$rows = $wpdb->get_col(
				$wpdb->prepare( "SELECT id FROM `{$t_areas}` WHERE responsible_user_id = %d AND status = 'active'", $uid )
			);
			foreach ( (array) $rows as $aid ) {
				$ids[] = (int) $aid;
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Indica si el usuario es instructor principal o co-instructor del curso.
	 */
	public static function is_course_instructor( int $course_id, ?int $user_id = null ): bool {
		global $wpdb;

		$uid = self::resolve_user_id( $user_id );
		if ( $course_id <= 0 || $uid <= 0 ) {
			return false;
		}

		$t_courses = $wpdb->prefix . 'aura_academy_courses';
		$t_inst    = $wpdb->prefix . 'aura_academy_course_instructors';

		$primary = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT primary_instructor_id FROM `{$t_courses}` WHERE id = %d AND active = 1", $course_id )
		);
		if ( $primary === $uid ) {
			return true;
		}

		$exists = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$t_inst}` WHERE course_id = %d AND user_id = %d",
				$course_id,
				$uid
			)
		);

		return $exists > 0;
	}

	/**
	 * Verifica si el usuario tiene permiso para gestionar/editar un curso específico.
	 */
	public static function user_can_manage_course( int $course_id, ?int $user_id = null ): bool {
		global $wpdb;

		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 || $course_id <= 0 ) {
			return false;
		}

		if ( self::is_admin( $uid ) ) {
			return true;
		}

		if ( ! self::can_manage_courses( $uid ) && ! self::is_course_instructor( $course_id, $uid ) ) {
			return false;
		}

		if ( self::is_course_instructor( $course_id, $uid ) && ( self::can_manage_courses( $uid ) || self::can_grade( $uid ) ) ) {
			return true;
		}

		$area_ids = self::get_user_area_ids( $uid );
		if ( empty( $area_ids ) ) {
			// Sin áreas asignadas: si tiene aura_academy_manage_courses puede gestionar cursos sin restricción de área.
			return self::can_manage_courses( $uid );
		}

		$t_courses = $wpdb->prefix . 'aura_academy_courses';
		$course_area = $wpdb->get_var(
			$wpdb->prepare( "SELECT area_id FROM `{$t_courses}` WHERE id = %d AND active = 1", $course_id )
		);

		if ( null === $course_area || '' === $course_area ) {
			return self::can_manage_courses( $uid );
		}

		return in_array( (int) $course_area, $area_ids, true );
	}

	/**
	 * Verifica si el usuario puede calificar quizzes/tareas de un curso.
	 */
	public static function user_can_grade_course( int $course_id, ?int $user_id = null ): bool {
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 || $course_id <= 0 ) {
			return false;
		}
		if ( self::is_admin( $uid ) ) {
			return true;
		}
		if ( self::is_course_instructor( $course_id, $uid ) && ( self::can_grade( $uid ) || self::can_manage_courses( $uid ) ) ) {
			return true;
		}
		if ( self::can_grade( $uid ) ) {
			return self::user_is_in_course_area( $course_id, $uid );
		}
		return false;
	}

	/**
	 * Verifica si el usuario puede ver un curso en paneles administrativos según área/instructor.
	 */
	public static function user_can_view_course_admin( int $course_id, ?int $user_id = null ): bool {
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 || $course_id <= 0 ) {
			return false;
		}
		if ( self::is_admin( $uid ) ) {
			return true;
		}
		if ( self::is_course_instructor( $course_id, $uid ) ) {
			return true;
		}
		if ( ! self::can_view( $uid ) ) {
			return false;
		}
		return self::user_is_in_course_area( $course_id, $uid );
	}

	/**
	 * Genera la cláusula WHERE SQL de visibilidad administrativa para cursos (alias c).
	 */
	public static function get_visibility_where_sql( string $alias = 'c', ?int $user_id = null ): string {
		global $wpdb;

		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 ) {
			return '1=0';
		}

		if ( self::is_admin( $uid ) ) {
			return '1=1';
		}

		if ( ! self::can_view( $uid ) ) {
			return '1=0';
		}

		$t_inst   = $wpdb->prefix . 'aura_academy_course_instructors';
		$area_ids = self::get_user_area_ids( $uid );

		$instructor_sql = "( {$alias}.primary_instructor_id = {$uid} OR {$alias}.id IN (SELECT ci.course_id FROM `{$t_inst}` ci WHERE ci.user_id = {$uid}) )";

		if ( empty( $area_ids ) ) {
			return '1=1';
		}

		$in_areas = implode( ',', array_map( 'intval', $area_ids ) );
		return "( {$instructor_sql} OR {$alias}.area_id IS NULL OR {$alias}.area_id IN ({$in_areas}) )";
	}

	/**
	 * Verifica si el usuario pertenece al área del curso (o si el curso es transversal sin área).
	 */
	private static function user_is_in_course_area( int $course_id, int $user_id ): bool {
		global $wpdb;

		$area_ids = self::get_user_area_ids( $user_id );
		if ( empty( $area_ids ) ) {
			return true;
		}

		$t_courses   = $wpdb->prefix . 'aura_academy_courses';
		$course_area = $wpdb->get_var(
			$wpdb->prepare( "SELECT area_id FROM `{$t_courses}` WHERE id = %d", $course_id )
		);

		if ( null === $course_area || '' === $course_area ) {
			return true;
		}

		return in_array( (int) $course_area, $area_ids, true );
	}

	private static function resolve_user_id( ?int $user_id ): int {
		return null !== $user_id ? (int) $user_id : (int) get_current_user_id();
	}

	private static function has_cap( string $cap, ?int $user_id = null ): bool {
		if ( null === $user_id ) {
			return current_user_can( $cap );
		}
		return $user_id > 0 && user_can( $user_id, $cap );
	}
}
