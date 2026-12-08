<?php
/**
 * Aura Academy Courses Manager
 * CRUD de cursos, secciones, lecciones, prerrequisitos, Content Drip (4 modos)
 * y vinculación híbrida opcional con Estudiantes y Calendario.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Courses {

	const TABLE_COURSES     = 'aura_academy_courses';
	const TABLE_PREREQS     = 'aura_academy_prerequisites';
	const TABLE_SECTIONS    = 'aura_academy_sections';
	const TABLE_LESSONS     = 'aura_academy_lessons';
	const TABLE_INSTRUCTORS = 'aura_academy_course_instructors';

	const ACCESS_MODES     = array( 'open', 'free_enroll', 'paid', 'approval' );
	const COMPLETION_MODES = array( 'strict', 'flexible' );
	const DRIP_TYPES       = array( 'none', 'unlock_by_date', 'specific_days', 'unlock_sequentially', 'after_finishing_prerequisites' );
	const STATUSES         = array( 'draft', 'published', 'scheduled', 'archived' );
	const ITEM_TYPES       = array( 'lesson', 'video', 'quiz', 'assignment', 'live_link' );
	const VIDEO_PROVIDERS  = array( 'html5', 'youtube', 'vimeo', 'external' );

	// ─────────────────────────────────────────────────────────────
	// CURSOS: CRUD
	// ─────────────────────────────────────────────────────────────

	/**
	 * Crea un nuevo curso.
	 *
	 * @param  array $data Datos del curso.
	 * @return int|WP_Error ID del curso o error.
	 */
	public static function create( array $data ) {
		global $wpdb;

		$title = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
		if ( '' === trim( $title ) ) {
			return new WP_Error( 'missing_title', __( 'El título del curso es obligatorio.', 'aura-suite' ) );
		}

		$raw_slug = ! empty( $data['slug'] ) ? (string) $data['slug'] : $title;
		$slug     = self::generate_unique_slug( $raw_slug );

		$row               = self::sanitize_course_fields( $data );
		$row['title']      = $title;
		$row['slug']       = $slug;
		$row['active']     = 1;
		$row['created_at'] = current_time( 'mysql' );
		$row['updated_at'] = $row['created_at'];

		if ( empty( $row['primary_instructor_id'] ) ) {
			$uid = get_current_user_id();
			if ( $uid > 0 ) {
				$row['primary_instructor_id'] = $uid;
			}
		}

		$table  = $wpdb->prefix . self::TABLE_COURSES;
		$result = $wpdb->insert( $table, $row );
		if ( false === $result ) {
			return new WP_Error( 'db_error', __( 'No se pudo guardar el curso.', 'aura-suite' ) );
		}

		$course_id = (int) $wpdb->insert_id;

		if ( ! empty( $data['prerequisites'] ) && is_array( $data['prerequisites'] ) ) {
			self::set_prerequisites( $course_id, $data['prerequisites'] );
		}

		if ( ! empty( $data['instructors'] ) && is_array( $data['instructors'] ) && class_exists( 'Aura_Academy_Instructors' ) ) {
			Aura_Academy_Instructors::sync_course_instructors( $course_id, $data['instructors'] );
		} elseif ( ! empty( $row['primary_instructor_id'] ) ) {
			self::ensure_lead_instructor_row( $course_id, (int) $row['primary_instructor_id'] );
		}

		Aura_Academy_Audit::log( 'course_created', 'course', $course_id, array(
			'title'       => $title,
			'slug'        => $slug,
			'access_mode' => $row['access_mode'] ?? 'free_enroll',
		) );

		return $course_id;
	}

	/**
	 * Actualiza un curso existente.
	 *
	 * @param  int   $course_id ID del curso.
	 * @param  array $data      Campos a actualizar.
	 * @return bool|WP_Error
	 */
	public static function update( int $course_id, array $data ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_COURSES;

		$existing = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$table}` WHERE id = %d AND active = 1",
			$course_id
		) );
		if ( ! $existing ) {
			return new WP_Error( 'not_found', __( 'Curso no encontrado.', 'aura-suite' ) );
		}

		$row = self::sanitize_course_fields( $data );

		if ( array_key_exists( 'title', $data ) ) {
			$title = sanitize_text_field( (string) $data['title'] );
			if ( '' === trim( $title ) ) {
				return new WP_Error( 'missing_title', __( 'El título del curso es obligatorio.', 'aura-suite' ) );
			}
			$row['title'] = $title;
		}

		if ( ! empty( $data['slug'] ) && sanitize_title( (string) $data['slug'] ) !== $existing->slug ) {
			$row['slug'] = self::generate_unique_slug( (string) $data['slug'], $course_id );
		}

		$row['updated_at'] = current_time( 'mysql' );

		$result = $wpdb->update( $table, $row, array( 'id' => $course_id ) );
		if ( false === $result ) {
			return new WP_Error( 'db_error', __( 'No se pudo actualizar el curso.', 'aura-suite' ) );
		}

		if ( array_key_exists( 'prerequisites', $data ) && is_array( $data['prerequisites'] ) ) {
			self::set_prerequisites( $course_id, $data['prerequisites'] );
		}

		if ( array_key_exists( 'instructors', $data ) && is_array( $data['instructors'] ) && class_exists( 'Aura_Academy_Instructors' ) ) {
			Aura_Academy_Instructors::sync_course_instructors( $course_id, $data['instructors'] );
		} elseif ( ! empty( $row['primary_instructor_id'] ) ) {
			self::ensure_lead_instructor_row( $course_id, (int) $row['primary_instructor_id'] );
		}

		Aura_Academy_Audit::log( 'course_updated', 'course', $course_id, array(
			'changed_fields' => array_keys( $row ),
		) );

		return true;
	}

	/**
	 * Elimina un curso (soft delete por defecto).
	 */
	public static function delete( int $course_id, bool $hard = false ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_COURSES;

		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, title FROM `{$table}` WHERE id = %d", $course_id ) );
		if ( ! $existing ) {
			return new WP_Error( 'not_found', __( 'Curso no encontrado.', 'aura-suite' ) );
		}

		if ( $hard ) {
			$wpdb->delete( $wpdb->prefix . self::TABLE_LESSONS, array( 'course_id' => $course_id ), array( '%d' ) );
			$wpdb->delete( $wpdb->prefix . self::TABLE_SECTIONS, array( 'course_id' => $course_id ), array( '%d' ) );
			$wpdb->delete( $wpdb->prefix . self::TABLE_PREREQS, array( 'course_id' => $course_id ), array( '%d' ) );
			$wpdb->delete( $wpdb->prefix . self::TABLE_INSTRUCTORS, array( 'course_id' => $course_id ), array( '%d' ) );
			$wpdb->delete( $table, array( 'id' => $course_id ), array( '%d' ) );
		} else {
			$wpdb->update(
				$table,
				array(
					'active'     => 0,
					'status'     => 'archived',
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'id' => $course_id )
			);
		}

		Aura_Academy_Audit::log( 'course_deleted', 'course', $course_id, array(
			'hard'  => $hard,
			'title' => $existing->title,
		) );

		return true;
	}

	/**
	 * Obtiene un curso hidratado por ID.
	 */
	public static function get( int $course_id, bool $with_curriculum = false, ?int $user_id = null ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_COURSES;

		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$table}` WHERE id = %d AND active = 1",
			$course_id
		) );
		if ( ! $row ) {
			return null;
		}

		return self::hydrate_course( $row, $with_curriculum, $user_id );
	}

	/**
	 * Obtiene un curso hidratado por slug.
	 */
	public static function get_by_slug( string $slug, bool $with_curriculum = false, ?int $user_id = null ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_COURSES;
		$slug  = sanitize_title( $slug );
		if ( '' === $slug ) {
			return null;
		}

		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$table}` WHERE slug = %s AND active = 1",
			$slug
		) );
		if ( ! $row ) {
			return null;
		}

		return self::hydrate_course( $row, $with_curriculum, $user_id );
	}

	/**
	 * Lista cursos con filtros, paginación y visibilidad CBAC o catálogo público.
	 *
	 * @param  array $filters Claves: page, per_page, search, status, access_mode, level, category_name, area_id, instructor_id, public_only, sort_by, sort_dir.
	 * @return array{items:array, total:int, page:int, per_page:int, total_pages:int}
	 */
	public static function get_list( array $filters = array() ): array {
		global $wpdb;

		$table      = $wpdb->prefix . self::TABLE_COURSES;
		$t_areas    = $wpdb->prefix . 'aura_areas';
		$t_enroll   = $wpdb->prefix . 'aura_academy_enrollments';
		$t_lessons  = $wpdb->prefix . self::TABLE_LESSONS;
		$t_reviews  = $wpdb->prefix . 'aura_academy_reviews';

		$page        = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$per_page    = min( 100, max( 1, (int) ( $filters['per_page'] ?? 20 ) ) );
		$offset      = ( $page - 1 ) * $per_page;
		$public_only = ! empty( $filters['public_only'] );

		$where  = array( 'c.active = 1' );
		$params = array();

		if ( $public_only ) {
			$where[] = "c.status = 'published'";
		} else {
			$where[] = '(' . Aura_Academy_Roles::get_visibility_where_sql( 'c' ) . ')';
		}

		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], self::STATUSES, true ) ) {
			$where[]  = 'c.status = %s';
			$params[] = $filters['status'];
		}

		if ( ! empty( $filters['access_mode'] ) && in_array( $filters['access_mode'], self::ACCESS_MODES, true ) ) {
			$where[]  = 'c.access_mode = %s';
			$params[] = $filters['access_mode'];
		}

		if ( ! empty( $filters['level'] ) ) {
			$where[]  = 'c.level = %s';
			$params[] = sanitize_text_field( (string) $filters['level'] );
		}

		if ( ! empty( $filters['category_name'] ) ) {
			$where[]  = 'c.category_name = %s';
			$params[] = sanitize_text_field( (string) $filters['category_name'] );
		}

		if ( ! empty( $filters['area_id'] ) ) {
			$where[]  = 'c.area_id = %d';
			$params[] = absint( $filters['area_id'] );
		}

		if ( ! empty( $filters['instructor_id'] ) ) {
			$inst_id  = absint( $filters['instructor_id'] );
			$t_inst   = $wpdb->prefix . self::TABLE_INSTRUCTORS;
			$where[]  = "(c.primary_instructor_id = %d OR c.id IN (SELECT course_id FROM `{$t_inst}` WHERE user_id = %d))";
			$params[] = $inst_id;
			$params[] = $inst_id;
		}

		if ( ! empty( $filters['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $filters['search'] ) ) . '%';
			$where[]  = '(c.title LIKE %s OR c.subtitle LIKE %s OR c.category_name LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = 'WHERE ' . implode( ' AND ', $where );

		$sort_allowed = array( 'id', 'title', 'price', 'status', 'created_at', 'updated_at' );
		$sort_by      = in_array( $filters['sort_by'] ?? '', $sort_allowed, true ) ? $filters['sort_by'] : 'created_at';
		$sort_dir     = strtoupper( (string) ( $filters['sort_dir'] ?? 'DESC' ) ) === 'ASC' ? 'ASC' : 'DESC';

		$count_sql = "SELECT COUNT(*) FROM `{$table}` c {$where_sql}";
		$total     = $params
			? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) )
			: (int) $wpdb->get_var( $count_sql );

		$has_areas = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_areas ) ) === $t_areas );
		$area_join = $has_areas ? "LEFT JOIN `{$t_areas}` a ON a.id = c.area_id" : '';
		$area_cols = $has_areas ? 'a.name AS area_name, a.color AS area_color,' : 'NULL AS area_name, NULL AS area_color,';

		$data_sql = "SELECT c.*, {$area_cols}
							u.display_name AS instructor_name,
							(SELECT COUNT(*) FROM `{$t_lessons}` l WHERE l.course_id = c.id AND l.status = 'published') AS lessons_count,
							(SELECT COUNT(*) FROM `{$t_enroll}` e WHERE e.course_id = c.id AND e.status IN ('active','completed')) AS enrolled_count,
							(SELECT COALESCE(AVG(r.rating), 0) FROM `{$t_reviews}` r WHERE r.course_id = c.id AND r.status = 'approved') AS avg_rating,
							(SELECT COUNT(*) FROM `{$t_reviews}` r WHERE r.course_id = c.id AND r.status = 'approved') AS reviews_count
					 FROM `{$table}` c
					 {$area_join}
					 LEFT JOIN `{$wpdb->users}` u ON u.ID = c.primary_instructor_id
					 {$where_sql}
					 ORDER BY c.{$sort_by} {$sort_dir}
					 LIMIT %d OFFSET %d";

		$data_params = array_merge( $params, array( $per_page, $offset ) );
		$rows        = $wpdb->get_results( $wpdb->prepare( $data_sql, ...$data_params ) ) ?: array();

		foreach ( $rows as $row ) {
			self::cast_course_scalars( $row );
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
	 * Devuelve categorías registradas en cursos publicados/activos.
	 */
	public static function get_categories(): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_COURSES;
		return $wpdb->get_results(
			"SELECT category_name AS name, COUNT(*) AS count
			 FROM `{$table}`
			 WHERE active = 1 AND category_name IS NOT NULL AND category_name != ''
			 GROUP BY category_name
			 ORDER BY category_name ASC"
		) ?: array();
	}

	// ─────────────────────────────────────────────────────────────
	// SECCIONES: CRUD
	// ─────────────────────────────────────────────────────────────

	public static function create_section( int $course_id, array $data ) {
		global $wpdb;

		if ( ! self::course_exists( $course_id ) ) {
			return new WP_Error( 'course_not_found', __( 'Curso no encontrado.', 'aura-suite' ) );
		}

		$title = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
		if ( '' === trim( $title ) ) {
			return new WP_Error( 'missing_title', __( 'El título de la sección es obligatorio.', 'aura-suite' ) );
		}

		$table = $wpdb->prefix . self::TABLE_SECTIONS;
		$order = isset( $data['sort_order'] )
			? (int) $data['sort_order']
			: (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM `{$table}` WHERE course_id = %d", $course_id ) );

		$drip_json = null;
		if ( isset( $data['drip_settings'] ) ) {
			$drip_json = is_string( $data['drip_settings'] )
				? $data['drip_settings']
				: wp_json_encode( $data['drip_settings'], JSON_UNESCAPED_UNICODE );
		} elseif ( isset( $data['drip_settings_json'] ) ) {
			$drip_json = is_string( $data['drip_settings_json'] )
				? $data['drip_settings_json']
				: wp_json_encode( $data['drip_settings_json'], JSON_UNESCAPED_UNICODE );
		}

		$res = $wpdb->insert(
			$table,
			array(
				'course_id'          => $course_id,
				'title'              => $title,
				'summary'            => sanitize_textarea_field( (string) ( $data['summary'] ?? '' ) ) ?: null,
				'sort_order'         => $order,
				'drip_settings_json' => $drip_json,
				'created_at'         => current_time( 'mysql' ),
			)
		);

		if ( false === $res ) {
			return new WP_Error( 'db_error', __( 'No se pudo crear la sección.', 'aura-suite' ) );
		}

		$section_id = (int) $wpdb->insert_id;
		Aura_Academy_Audit::log( 'section_created', 'section', $section_id, array( 'course_id' => $course_id, 'title' => $title ) );

		return $section_id;
	}

	public static function update_section( int $section_id, array $data ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_SECTIONS;

		$row = array();
		if ( array_key_exists( 'title', $data ) ) {
			$title = sanitize_text_field( (string) $data['title'] );
			if ( '' === trim( $title ) ) {
				return new WP_Error( 'missing_title', __( 'El título de la sección es obligatorio.', 'aura-suite' ) );
			}
			$row['title'] = $title;
		}
		if ( array_key_exists( 'summary', $data ) ) {
			$row['summary'] = sanitize_textarea_field( (string) $data['summary'] ) ?: null;
		}
		if ( array_key_exists( 'sort_order', $data ) ) {
			$row['sort_order'] = (int) $data['sort_order'];
		}
		if ( array_key_exists( 'drip_settings', $data ) ) {
			$row['drip_settings_json'] = is_string( $data['drip_settings'] )
				? $data['drip_settings']
				: wp_json_encode( $data['drip_settings'], JSON_UNESCAPED_UNICODE );
		} elseif ( array_key_exists( 'drip_settings_json', $data ) ) {
			$row['drip_settings_json'] = is_string( $data['drip_settings_json'] )
				? $data['drip_settings_json']
				: wp_json_encode( $data['drip_settings_json'], JSON_UNESCAPED_UNICODE );
		}

		if ( empty( $row ) ) {
			return true;
		}

		$res = $wpdb->update( $table, $row, array( 'id' => $section_id ) );
		return false !== $res ? true : new WP_Error( 'db_error', __( 'No se pudo actualizar la sección.', 'aura-suite' ) );
	}

	public static function delete_section( int $section_id ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . self::TABLE_LESSONS, array( 'section_id' => $section_id ), array( '%d' ) );
		$res = $wpdb->delete( $wpdb->prefix . self::TABLE_SECTIONS, array( 'id' => $section_id ), array( '%d' ) );
		return false !== $res ? true : new WP_Error( 'db_error', __( 'No se pudo eliminar la sección.', 'aura-suite' ) );
	}

	public static function reorder_sections( int $course_id, array $section_ids ): bool {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_SECTIONS;
		$order = 1;
		foreach ( $section_ids as $sid ) {
			$wpdb->update(
				$table,
				array( 'sort_order' => $order++ ),
				array( 'id' => absint( $sid ), 'course_id' => $course_id )
			);
		}
		return true;
	}

	public static function get_sections( int $course_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_SECTIONS;
		$rows  = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM `{$table}` WHERE course_id = %d ORDER BY sort_order ASC, id ASC",
			$course_id
		) ) ?: array();

		foreach ( $rows as $row ) {
			$row->id            = (int) $row->id;
			$row->course_id     = (int) $row->course_id;
			$row->sort_order    = (int) $row->sort_order;
			$row->drip_settings = $row->drip_settings_json ? json_decode( $row->drip_settings_json, true ) : array();
		}

		return $rows;
	}

	// ─────────────────────────────────────────────────────────────
	// LECCIONES: CRUD
	// ─────────────────────────────────────────────────────────────

	public static function create_lesson( int $course_id, int $section_id, array $data ) {
		global $wpdb;

		if ( ! self::course_exists( $course_id ) ) {
			return new WP_Error( 'course_not_found', __( 'Curso no encontrado.', 'aura-suite' ) );
		}

		$title = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
		if ( '' === trim( $title ) ) {
			return new WP_Error( 'missing_title', __( 'El título de la lección es obligatorio.', 'aura-suite' ) );
		}

		$table = $wpdb->prefix . self::TABLE_LESSONS;
		$order = isset( $data['sort_order'] )
			? (int) $data['sort_order']
			: (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM `{$table}` WHERE section_id = %d", $section_id ) );

		$row               = self::sanitize_lesson_fields( $data );
		$row['course_id']  = $course_id;
		$row['section_id'] = $section_id;
		$row['title']      = $title;
		$row['slug']       = sanitize_title( (string) ( $data['slug'] ?? $title ) ) ?: ( 'leccion-' . time() );
		$row['sort_order'] = $order;
		$row['created_at'] = current_time( 'mysql' );
		$row['updated_at'] = $row['created_at'];

		$res = $wpdb->insert( $table, $row );
		if ( false === $res ) {
			return new WP_Error( 'db_error', __( 'No se pudo crear la lección.', 'aura-suite' ) );
		}

		$lesson_id = (int) $wpdb->insert_id;

		// Si el tipo es quiz y viene config de quiz, crear registro base automáticamente.
		if ( ( $row['item_type'] ?? 'lesson' ) === 'quiz' && class_exists( 'Aura_Academy_Quizzes' ) ) {
			$existing_quiz = Aura_Academy_Quizzes::get_quiz_by_lesson( $lesson_id, false );
			if ( ! $existing_quiz ) {
				Aura_Academy_Quizzes::create_quiz( $lesson_id, $course_id, array(
					'title' => $title,
				) );
			}
		}

		Aura_Academy_Audit::log( 'lesson_created', 'lesson', $lesson_id, array(
			'course_id'  => $course_id,
			'section_id' => $section_id,
			'item_type'  => $row['item_type'] ?? 'lesson',
			'title'      => $title,
		) );

		return $lesson_id;
	}

	public static function update_lesson( int $lesson_id, array $data ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_LESSONS;

		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $lesson_id ) );
		if ( ! $existing ) {
			return new WP_Error( 'not_found', __( 'Lección no encontrada.', 'aura-suite' ) );
		}

		$row = self::sanitize_lesson_fields( $data );
		if ( array_key_exists( 'title', $data ) ) {
			$title = sanitize_text_field( (string) $data['title'] );
			if ( '' === trim( $title ) ) {
				return new WP_Error( 'missing_title', __( 'El título de la lección es obligatorio.', 'aura-suite' ) );
			}
			$row['title'] = $title;
		}
		if ( array_key_exists( 'section_id', $data ) ) {
			$row['section_id'] = absint( $data['section_id'] );
		}
		if ( array_key_exists( 'sort_order', $data ) ) {
			$row['sort_order'] = (int) $data['sort_order'];
		}
		if ( ! empty( $data['slug'] ) ) {
			$row['slug'] = sanitize_title( (string) $data['slug'] );
		}

		$row['updated_at'] = current_time( 'mysql' );

		$res = $wpdb->update( $table, $row, array( 'id' => $lesson_id ) );
		return false !== $res ? true : new WP_Error( 'db_error', __( 'No se pudo actualizar la lección.', 'aura-suite' ) );
	}

	public static function delete_lesson( int $lesson_id ) {
		global $wpdb;
		$res = $wpdb->delete( $wpdb->prefix . self::TABLE_LESSONS, array( 'id' => $lesson_id ), array( '%d' ) );
		return false !== $res ? true : new WP_Error( 'db_error', __( 'No se pudo eliminar la lección.', 'aura-suite' ) );
	}

	public static function reorder_lessons( int $section_id, array $lesson_ids ): bool {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_LESSONS;
		$order = 1;
		foreach ( $lesson_ids as $lid ) {
			$wpdb->update(
				$table,
				array( 'sort_order' => $order++, 'section_id' => $section_id ),
				array( 'id' => absint( $lid ) )
			);
		}
		return true;
	}

	public static function get_lesson( int $lesson_id ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_LESSONS;
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $lesson_id ) );
		if ( ! $row ) {
			return null;
		}
		return self::hydrate_lesson( $row );
	}

	/**
	 * Devuelve el temario completo (secciones con sus lecciones).
	 * Si se pasa $user_id > 0, enriquece cada lección con estado de progreso y bloqueo Drip.
	 */
	public static function get_curriculum( int $course_id, ?int $user_id = null ): array {
		global $wpdb;

		$sections = self::get_sections( $course_id );
		$t_less   = $wpdb->prefix . self::TABLE_LESSONS;

		$lessons = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM `{$t_less}` WHERE course_id = %d ORDER BY sort_order ASC, id ASC",
			$course_id
		) ) ?: array();

		$progress_map = array();
		if ( $user_id && $user_id > 0 && class_exists( 'Aura_Academy_Enrollments' ) && class_exists( 'Aura_Academy_Progress' ) ) {
			$enrollment = Aura_Academy_Enrollments::get_by_course_user( $course_id, $user_id );
			if ( $enrollment ) {
				$prog         = Aura_Academy_Progress::get_enrollment_progress( (int) $enrollment->id );
				$progress_map = $prog['lessons'] ?? array();
			}
		}

		$by_section = array();
		foreach ( $lessons as $lesson ) {
			self::hydrate_lesson( $lesson );
			$lid = (int) $lesson->id;
			if ( $user_id && $user_id > 0 ) {
				$lesson->progress    = $progress_map[ $lid ] ?? null;
				$lesson->is_completed = ! empty( $progress_map[ $lid ] ) && 'completed' === $progress_map[ $lid ]->status;
				$lesson->drip_access = self::check_lesson_access( $lid, $user_id );
			}
			$by_section[ (int) $lesson->section_id ][] = $lesson;
		}

		foreach ( $sections as $section ) {
			$section->lessons = $by_section[ (int) $section->id ] ?? array();
		}

		return $sections;
	}

	// ─────────────────────────────────────────────────────────────
	// PRERREQUISITOS
	// ─────────────────────────────────────────────────────────────

	public static function set_prerequisites( int $course_id, array $required_course_ids ): bool {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_PREREQS;

		$wpdb->delete( $table, array( 'course_id' => $course_id ), array( '%d' ) );

		$clean = array_unique( array_filter( array_map( 'absint', $required_course_ids ) ) );
		foreach ( $clean as $req_id ) {
			if ( $req_id === $course_id ) {
				continue;
			}
			$wpdb->insert(
				$table,
				array(
					'course_id'          => $course_id,
					'required_course_id' => $req_id,
				),
				array( '%d', '%d' )
			);
		}

		return true;
	}

	public static function get_prerequisites( int $course_id ): array {
		global $wpdb;
		$t_pre     = $wpdb->prefix . self::TABLE_PREREQS;
		$t_courses = $wpdb->prefix . self::TABLE_COURSES;

		return $wpdb->get_results( $wpdb->prepare(
			"SELECT c.id, c.title, c.slug, c.cover_url
			 FROM `{$t_pre}` p
			 INNER JOIN `{$t_courses}` c ON c.id = p.required_course_id
			 WHERE p.course_id = %d AND c.active = 1
			 ORDER BY c.title ASC",
			$course_id
		) ) ?: array();
	}

	/**
	 * Verifica si un usuario ha completado todos los prerrequisitos del curso.
	 *
	 * @return array{met:bool, missing:array}
	 */
	public static function check_prerequisites_met( int $course_id, int $user_id ): array {
		global $wpdb;

		$prereqs = self::get_prerequisites( $course_id );
		if ( empty( $prereqs ) ) {
			return array( 'met' => true, 'missing' => array() );
		}

		$t_enroll = $wpdb->prefix . 'aura_academy_enrollments';
		$missing  = array();

		foreach ( $prereqs as $req ) {
			$done = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM `{$t_enroll}` WHERE course_id = %d AND user_id = %d AND status = 'completed'",
				(int) $req->id,
				$user_id
			) );
			if ( 0 === $done ) {
				$missing[] = $req;
			}
		}

		return array(
			'met'     => empty( $missing ),
			'missing' => $missing,
		);
	}

	// ─────────────────────────────────────────────────────────────
	// CONTENT DRIP (4 MODOS)
	// ─────────────────────────────────────────────────────────────

	/**
	 * Evalúa si un usuario tiene acceso a una lección aplicando Content Drip (4 modos):
	 *  - unlock_by_date
	 *  - specific_days
	 *  - unlock_sequentially
	 *  - after_finishing_prerequisites
	 *
	 * @return array{allowed:bool, code:string, reason:string, unlock_at:?string}
	 */
	public static function check_lesson_access( int $lesson_id, int $user_id ): array {
		global $wpdb;

		$lesson = self::get_lesson( $lesson_id );
		if ( ! $lesson ) {
			return array(
				'allowed'   => false,
				'code'      => 'not_found',
				'reason'    => __( 'Lección no encontrada.', 'aura-suite' ),
				'unlock_at' => null,
			);
		}

		$course = self::get( (int) $lesson->course_id, false );
		if ( ! $course ) {
			return array(
				'allowed'   => false,
				'code'      => 'course_not_found',
				'reason'    => __( 'Curso no encontrado.', 'aura-suite' ),
				'unlock_at' => null,
			);
		}

		if ( $lesson->is_preview ) {
			return array( 'allowed' => true, 'code' => 'preview', 'reason' => '', 'unlock_at' => null );
		}

		if ( $user_id > 0 && ( Aura_Academy_Roles::is_admin( $user_id ) || Aura_Academy_Roles::is_course_instructor( (int) $course->id, $user_id ) ) ) {
			return array( 'allowed' => true, 'code' => 'instructor_bypass', 'reason' => '', 'unlock_at' => null );
		}

		if ( 'open' === $course->access_mode ) {
			// Modo abierto permite lectura pública sin matrícula si no tiene Drip por matrícula.
			if ( ! $course->drip_enabled || 'none' === $course->drip_type ) {
				return array( 'allowed' => true, 'code' => 'open', 'reason' => '', 'unlock_at' => null );
			}
		}

		if ( $user_id <= 0 ) {
			return array(
				'allowed'   => false,
				'code'      => 'login_required',
				'reason'    => __( 'Debes iniciar sesión para acceder a esta lección.', 'aura-suite' ),
				'unlock_at' => null,
			);
		}

		$t_enroll   = $wpdb->prefix . 'aura_academy_enrollments';
		$enrollment = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `{$t_enroll}` WHERE course_id = %d AND user_id = %d",
			(int) $course->id,
			$user_id
		) );

		if ( ! $enrollment || ! in_array( $enrollment->status, array( 'active', 'completed' ), true ) ) {
			return array(
				'allowed'   => false,
				'code'      => 'not_enrolled',
				'reason'    => __( 'Debes estar matriculado y activo en el curso.', 'aura-suite' ),
				'unlock_at' => null,
			);
		}

		if ( ! empty( $enrollment->expires_at ) && strtotime( $enrollment->expires_at ) < current_time( 'timestamp' ) ) {
			return array(
				'allowed'   => false,
				'code'      => 'enrollment_expired',
				'reason'    => __( 'Tu matrícula ha expirado.', 'aura-suite' ),
				'unlock_at' => null,
			);
		}

		if ( ! $course->drip_enabled || 'none' === $course->drip_type ) {
			return array( 'allowed' => true, 'code' => 'open', 'reason' => '', 'unlock_at' => null );
		}

		$section      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$wpdb->prefix}" . self::TABLE_SECTIONS . "` WHERE id = %d", (int) $lesson->section_id ) );
		$section_drip = ( $section && ! empty( $section->drip_settings_json ) ) ? ( json_decode( $section->drip_settings_json, true ) ?: array() ) : array();
		$lesson_drip  = is_array( $lesson->drip_settings ) ? $lesson->drip_settings : array();
		$drip_cfg     = array_merge( $section_drip, $lesson_drip );
		$now_ts       = current_time( 'timestamp' );

		switch ( $course->drip_type ) {
			case 'unlock_by_date':
				$unlock_date = trim( (string) ( $drip_cfg['unlock_date'] ?? '' ) );
				if ( '' !== $unlock_date ) {
					$unlock_ts = strtotime( $unlock_date );
					if ( false !== $unlock_ts && $now_ts < $unlock_ts ) {
						return array(
							'allowed'   => false,
							'code'      => 'locked_by_date',
							'reason'    => sprintf( __( 'Disponible a partir del %s.', 'aura-suite' ), wp_date( 'd/m/Y H:i', $unlock_ts ) ),
							'unlock_at' => gmdate( 'Y-m-d H:i:s', $unlock_ts ),
						);
					}
				}
				break;

			case 'specific_days':
				$days = (int) ( $drip_cfg['days_after_enroll'] ?? $drip_cfg['days'] ?? 0 );
				if ( $days > 0 ) {
					$enroll_ts = strtotime( (string) $enrollment->enrolled_at );
					$unlock_ts = strtotime( '+' . $days . ' days', $enroll_ts );
					if ( false !== $unlock_ts && $now_ts < $unlock_ts ) {
						return array(
							'allowed'   => false,
							'code'      => 'locked_by_days',
							'reason'    => sprintf( __( 'Se desbloquea %d días después de tu matrícula (%s).', 'aura-suite' ), $days, wp_date( 'd/m/Y', $unlock_ts ) ),
							'unlock_at' => gmdate( 'Y-m-d H:i:s', $unlock_ts ),
						);
					}
				}
				break;

			case 'unlock_sequentially':
				$t_less  = $wpdb->prefix . self::TABLE_LESSONS;
				$t_sec   = $wpdb->prefix . self::TABLE_SECTIONS;
				$t_prog  = $wpdb->prefix . 'aura_academy_progress';

				$ordered_ids = $wpdb->get_col( $wpdb->prepare(
					"SELECT l.id
					 FROM `{$t_less}` l
					 INNER JOIN `{$t_sec}` s ON s.id = l.section_id
					 WHERE l.course_id = %d AND l.status = 'published'
					 ORDER BY s.sort_order ASC, s.id ASC, l.sort_order ASC, l.id ASC",
					(int) $course->id
				) );

				$completed_ids = $wpdb->get_col( $wpdb->prepare(
					"SELECT lesson_id FROM `{$t_prog}` WHERE enrollment_id = %d AND status = 'completed'",
					(int) $enrollment->id
				) );
				$completed_map = array_flip( array_map( 'intval', (array) $completed_ids ) );

				foreach ( (array) $ordered_ids as $oid ) {
					$oid = (int) $oid;
					if ( $oid === $lesson_id ) {
						break;
					}
					if ( ! isset( $completed_map[ $oid ] ) ) {
						return array(
							'allowed'   => false,
							'code'      => 'sequential_locked',
							'reason'    => __( 'Debes completar las lecciones anteriores para desbloquear esta clase.', 'aura-suite' ),
							'unlock_at' => null,
						);
					}
				}
				break;

			case 'after_finishing_prerequisites':
				$prereq_check = self::check_prerequisites_met( (int) $course->id, $user_id );
				if ( ! $prereq_check['met'] ) {
					return array(
						'allowed'   => false,
						'code'      => 'prerequisite_locked',
						'reason'    => __( 'Debes completar primero los cursos prerrequisito.', 'aura-suite' ),
						'unlock_at' => null,
					);
				}
				$req_lesson_id = (int) ( $drip_cfg['required_lesson_id'] ?? 0 );
				if ( $req_lesson_id > 0 && $req_lesson_id !== $lesson_id ) {
					$t_prog = $wpdb->prefix . 'aura_academy_progress';
					$done   = (int) $wpdb->get_var( $wpdb->prepare(
						"SELECT COUNT(*) FROM `{$t_prog}` WHERE enrollment_id = %d AND lesson_id = %d AND status = 'completed'",
						(int) $enrollment->id,
						$req_lesson_id
					) );
					if ( 0 === $done ) {
						return array(
							'allowed'   => false,
							'code'      => 'lesson_prerequisite_locked',
							'reason'    => __( 'Debes completar la lección prerrequisito indicada.', 'aura-suite' ),
							'unlock_at' => null,
						);
					}
				}
				break;
		}

		return array( 'allowed' => true, 'code' => 'unlocked', 'reason' => '', 'unlock_at' => null );
	}

	// ─────────────────────────────────────────────────────────────
	// VINCULACIÓN HÍBRIDA OPCIONAL (ESTUDIANTES / CALENDARIO)
	// ─────────────────────────────────────────────────────────────

	/**
	 * Devuelve cursos del módulo Estudiantes disponibles para vinculación opcional.
	 */
	public static function get_linkable_student_courses(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'aura_student_courses';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}
		return $wpdb->get_results(
			"SELECT id, name, slug, area_id, status FROM `{$table}` WHERE status != 'archived' ORDER BY name ASC"
		) ?: array();
	}

	/**
	 * Devuelve programas del módulo Calendario disponibles para vinculación opcional.
	 */
	public static function get_linkable_cal_programs(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'aura_cal_programs';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}
		return $wpdb->get_results(
			"SELECT id, name, code, area_id, status FROM `{$table}` WHERE deleted_at IS NULL ORDER BY name ASC"
		) ?: array();
	}

	/**
	 * Vincula un curso LMS a un curso de Estudiantes y/o Programa de Calendario.
	 */
	public static function link_external_programs( int $course_id, ?int $student_course_id = null, ?int $cal_program_id = null ) {
		return self::update( $course_id, array(
			'linked_student_course_id' => $student_course_id ?: null,
			'linked_cal_program_id'    => $cal_program_id ?: null,
		) );
	}

	// ─────────────────────────────────────────────────────────────
	// HELPERS PRIVADOS
	// ─────────────────────────────────────────────────────────────

	private static function course_exists( int $course_id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_COURSES;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE id = %d AND active = 1", $course_id ) );
	}

	private static function generate_unique_slug( string $raw, int $exclude_id = 0 ): string {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_COURSES;
		$base  = sanitize_title( $raw );
		if ( '' === $base ) {
			$base = 'curso';
		}

		$slug   = $base;
		$suffix = 2;

		while ( true ) {
			$found = $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM `{$table}` WHERE slug = %s AND id != %d",
				$slug,
				$exclude_id
			) );
			if ( ! $found ) {
				return $slug;
			}
			$slug = $base . '-' . $suffix++;
		}
	}

	private static function ensure_lead_instructor_row( int $course_id, int $user_id ): void {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE_INSTRUCTORS;

		// Degradar cualquier lead anterior diferente a co_instructor para evitar múltiples leads.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET role = 'co_instructor' WHERE course_id = %d AND role = 'lead' AND user_id != %d",
				$course_id,
				$user_id
			)
		);

		$exists = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table}` WHERE course_id = %d AND user_id = %d",
				$course_id,
				$user_id
			)
		);

		if ( $exists > 0 ) {
			$wpdb->update(
				$table,
				array( 'role' => 'lead' ),
				array( 'course_id' => $course_id, 'user_id' => $user_id ),
				array( '%s' ),
				array( '%d', '%d' )
			);
			return;
		}

		$wpdb->insert( $table, array(
			'course_id'        => $course_id,
			'user_id'          => $user_id,
			'role'             => 'lead',
			'commission_type'  => 'default',
			'commission_value' => 0.00,
			'assigned_at'      => current_time( 'mysql' ),
		) );
	}

	private static function sanitize_course_fields( array $data ): array {
		$row = array();

		if ( array_key_exists( 'area_id', $data ) ) {
			$row['area_id'] = ! empty( $data['area_id'] ) ? absint( $data['area_id'] ) : null;
		}
		if ( array_key_exists( 'subtitle', $data ) ) {
			$row['subtitle'] = sanitize_text_field( (string) $data['subtitle'] ) ?: null;
		}
		if ( array_key_exists( 'description', $data ) ) {
			$row['description'] = wp_kses_post( (string) $data['description'] );
		}
		if ( array_key_exists( 'thumbnail_id', $data ) ) {
			$row['thumbnail_id'] = ! empty( $data['thumbnail_id'] ) ? absint( $data['thumbnail_id'] ) : null;
		}
		if ( array_key_exists( 'cover_url', $data ) ) {
			$row['cover_url'] = esc_url_raw( (string) $data['cover_url'] ) ?: null;
		}
		if ( array_key_exists( 'level', $data ) ) {
			$row['level'] = sanitize_key( (string) $data['level'] ) ?: 'all';
		}
		if ( array_key_exists( 'language', $data ) ) {
			$row['language'] = sanitize_text_field( (string) $data['language'] ) ?: 'es';
		}
		if ( array_key_exists( 'category_name', $data ) ) {
			$row['category_name'] = sanitize_text_field( (string) $data['category_name'] ) ?: null;
		}
		if ( array_key_exists( 'access_mode', $data ) ) {
			$row['access_mode'] = in_array( $data['access_mode'], self::ACCESS_MODES, true ) ? $data['access_mode'] : 'free_enroll';
		}
		if ( array_key_exists( 'price', $data ) ) {
			$row['price'] = max( 0, round( (float) $data['price'], 2 ) );
		}
		if ( array_key_exists( 'sale_price', $data ) ) {
			$row['sale_price'] = ( null !== $data['sale_price'] && '' !== (string) $data['sale_price'] )
				? max( 0, round( (float) $data['sale_price'], 2 ) )
				: null;
		}
		if ( array_key_exists( 'currency', $data ) ) {
			$row['currency'] = strtoupper( sanitize_text_field( (string) $data['currency'] ) ) ?: 'USD';
		}
		if ( array_key_exists( 'capacity', $data ) ) {
			$row['capacity'] = max( 0, (int) $data['capacity'] );
		}
		if ( array_key_exists( 'completion_mode', $data ) ) {
			$row['completion_mode'] = in_array( $data['completion_mode'], self::COMPLETION_MODES, true ) ? $data['completion_mode'] : 'flexible';
		}
		if ( array_key_exists( 'autocomplete', $data ) ) {
			$row['autocomplete'] = ! empty( $data['autocomplete'] ) ? 1 : 0;
		}
		if ( array_key_exists( 'certificate_template_id', $data ) ) {
			$row['certificate_template_id'] = ! empty( $data['certificate_template_id'] ) ? absint( $data['certificate_template_id'] ) : null;
		}
		if ( array_key_exists( 'drip_enabled', $data ) ) {
			$row['drip_enabled'] = ! empty( $data['drip_enabled'] ) ? 1 : 0;
		}
		if ( array_key_exists( 'drip_type', $data ) ) {
			$row['drip_type'] = in_array( $data['drip_type'], self::DRIP_TYPES, true ) ? $data['drip_type'] : 'none';
		}
		if ( array_key_exists( 'status', $data ) ) {
			$row['status'] = in_array( $data['status'], self::STATUSES, true ) ? $data['status'] : 'draft';
		}
		if ( array_key_exists( 'scheduled_at', $data ) ) {
			$row['scheduled_at'] = ! empty( $data['scheduled_at'] ) ? sanitize_text_field( (string) $data['scheduled_at'] ) : null;
		}
		if ( array_key_exists( 'linked_student_course_id', $data ) ) {
			$row['linked_student_course_id'] = ! empty( $data['linked_student_course_id'] ) ? absint( $data['linked_student_course_id'] ) : null;
		}
		if ( array_key_exists( 'linked_cal_program_id', $data ) ) {
			$row['linked_cal_program_id'] = ! empty( $data['linked_cal_program_id'] ) ? absint( $data['linked_cal_program_id'] ) : null;
		}
		if ( array_key_exists( 'primary_instructor_id', $data ) ) {
			$row['primary_instructor_id'] = ! empty( $data['primary_instructor_id'] ) ? absint( $data['primary_instructor_id'] ) : null;
		}
		if ( array_key_exists( 'settings', $data ) ) {
			$row['settings_json'] = is_string( $data['settings'] ) ? $data['settings'] : wp_json_encode( $data['settings'], JSON_UNESCAPED_UNICODE );
		} elseif ( array_key_exists( 'settings_json', $data ) ) {
			$row['settings_json'] = is_string( $data['settings_json'] ) ? $data['settings_json'] : wp_json_encode( $data['settings_json'], JSON_UNESCAPED_UNICODE );
		}

		return $row;
	}

	private static function sanitize_lesson_fields( array $data ): array {
		$row = array();

		if ( array_key_exists( 'item_type', $data ) ) {
			$row['item_type'] = in_array( $data['item_type'], self::ITEM_TYPES, true ) ? $data['item_type'] : 'lesson';
		}
		if ( array_key_exists( 'content_html', $data ) ) {
			$row['content_html'] = wp_kses_post( (string) $data['content_html'] );
		}
		if ( array_key_exists( 'video_provider', $data ) ) {
			$row['video_provider'] = in_array( $data['video_provider'], self::VIDEO_PROVIDERS, true ) ? $data['video_provider'] : 'html5';
		}
		if ( array_key_exists( 'video_url', $data ) ) {
			$row['video_url'] = esc_url_raw( (string) $data['video_url'] ) ?: null;
		}
		if ( array_key_exists( 'duration_sec', $data ) ) {
			$row['duration_sec'] = max( 0, (int) $data['duration_sec'] );
		}
		if ( array_key_exists( 'attachments', $data ) ) {
			$row['attachments_json'] = is_string( $data['attachments'] ) ? $data['attachments'] : wp_json_encode( $data['attachments'], JSON_UNESCAPED_UNICODE );
		} elseif ( array_key_exists( 'attachments_json', $data ) ) {
			$row['attachments_json'] = is_string( $data['attachments_json'] ) ? $data['attachments_json'] : wp_json_encode( $data['attachments_json'], JSON_UNESCAPED_UNICODE );
		}
		if ( array_key_exists( 'is_preview', $data ) ) {
			$row['is_preview'] = ! empty( $data['is_preview'] ) ? 1 : 0;
		}
		if ( array_key_exists( 'drip_settings', $data ) ) {
			$row['drip_settings_json'] = is_string( $data['drip_settings'] ) ? $data['drip_settings'] : wp_json_encode( $data['drip_settings'], JSON_UNESCAPED_UNICODE );
		} elseif ( array_key_exists( 'drip_settings_json', $data ) ) {
			$row['drip_settings_json'] = is_string( $data['drip_settings_json'] ) ? $data['drip_settings_json'] : wp_json_encode( $data['drip_settings_json'], JSON_UNESCAPED_UNICODE );
		}
		if ( array_key_exists( 'status', $data ) ) {
			$row['status'] = in_array( $data['status'], array( 'published', 'draft' ), true ) ? $data['status'] : 'published';
		}

		return $row;
	}

	private static function hydrate_course( object $row, bool $with_curriculum, ?int $user_id = null ): object {
		global $wpdb;

		self::cast_course_scalars( $row );

		$row->prerequisites = self::get_prerequisites( $row->id );
		$row->instructors   = class_exists( 'Aura_Academy_Instructors' )
			? Aura_Academy_Instructors::get_course_instructors( $row->id )
			: array();

		$row->lessons_count = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM `{$wpdb->prefix}" . self::TABLE_LESSONS . "` WHERE course_id = %d AND status = 'published'",
			$row->id
		) );
		$row->enrolled_count = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM `{$wpdb->prefix}aura_academy_enrollments` WHERE course_id = %d AND status IN ('active','completed')",
			$row->id
		) );

		$t_areas = $wpdb->prefix . 'aura_areas';
		if ( $row->area_id && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_areas ) ) === $t_areas ) {
			$area = $wpdb->get_row( $wpdb->prepare( "SELECT name, color FROM `{$t_areas}` WHERE id = %d", $row->area_id ) );
			$row->area_name  = $area ? $area->name : null;
			$row->area_color = $area ? $area->color : null;
		} else {
			$row->area_name  = null;
			$row->area_color = null;
		}

		if ( $row->primary_instructor_id ) {
			$u = get_userdata( $row->primary_instructor_id );
			$row->instructor_name = $u ? $u->display_name : null;
		} else {
			$row->instructor_name = null;
		}

		if ( $with_curriculum ) {
			$row->sections = self::get_curriculum( $row->id, $user_id );
		}

		return $row;
	}

	private static function cast_course_scalars( object $row ): void {
		$row->id                       = (int) $row->id;
		$row->area_id                  = $row->area_id ? (int) $row->area_id : null;
		$row->thumbnail_id             = $row->thumbnail_id ? (int) $row->thumbnail_id : null;
		$row->price                    = (float) $row->price;
		$row->sale_price               = ( null !== $row->sale_price && '' !== $row->sale_price ) ? (float) $row->sale_price : null;
		$row->effective_price          = ( null !== $row->sale_price && $row->sale_price < $row->price ) ? $row->sale_price : $row->price;
		$row->capacity                 = (int) $row->capacity;
		$row->autocomplete             = (bool) $row->autocomplete;
		$row->certificate_template_id  = $row->certificate_template_id ? (int) $row->certificate_template_id : null;
		$row->drip_enabled             = (bool) $row->drip_enabled;
		$row->linked_student_course_id = $row->linked_student_course_id ? (int) $row->linked_student_course_id : null;
		$row->linked_cal_program_id    = $row->linked_cal_program_id ? (int) $row->linked_cal_program_id : null;
		$row->primary_instructor_id    = $row->primary_instructor_id ? (int) $row->primary_instructor_id : null;
		$row->settings                 = ! empty( $row->settings_json ) ? ( json_decode( $row->settings_json, true ) ?: array() ) : array();
		if ( ! $row->cover_url && $row->thumbnail_id ) {
			$img = wp_get_attachment_image_url( $row->thumbnail_id, 'large' );
			if ( $img ) {
				$row->cover_url = $img;
			}
		}
		if ( isset( $row->lessons_count ) ) {
			$row->lessons_count = (int) $row->lessons_count;
		}
		if ( isset( $row->enrolled_count ) ) {
			$row->enrolled_count = (int) $row->enrolled_count;
		}
		if ( isset( $row->avg_rating ) ) {
			$row->avg_rating = round( (float) $row->avg_rating, 2 );
		}
		if ( isset( $row->reviews_count ) ) {
			$row->reviews_count = (int) $row->reviews_count;
		}
		$row->course_url    = home_url( '/academia/curso/' . $row->slug . '/' );
		$row->classroom_url = home_url( '/academia/aula/' . $row->slug . '/' );
	}

	private static function hydrate_lesson( object $row ): object {
		$row->id            = (int) $row->id;
		$row->course_id     = (int) $row->course_id;
		$row->section_id    = (int) $row->section_id;
		$row->duration_sec  = (int) $row->duration_sec;
		$row->is_preview    = (bool) $row->is_preview;
		$row->sort_order    = (int) $row->sort_order;
		$row->attachments   = ! empty( $row->attachments_json ) ? ( json_decode( $row->attachments_json, true ) ?: array() ) : array();
		$row->drip_settings = ! empty( $row->drip_settings_json ) ? ( json_decode( $row->drip_settings_json, true ) ?: array() ) : array();
		return $row;
	}
}
