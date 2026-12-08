<?php
/**
 * Aura Academy Bundle Provider
 * Conecta el módulo Academia LMS al orquestador Aura_Portable_Bundle (.ZIP).
 *
 * Exporta, inspecciona e importa (merge y replace):
 * - Las 17 tablas `wp_aura_academy_*`
 * - Opciones `aura_academy_*`
 * - Portadas (Media Library) y archivos de entregas de tareas (Drive/Local)
 * - Remapeo íntegro de `users_by_login`, `areas_by_slug`, plantillas y certificados
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Bundle {

	const PROVIDER_ID = 'academy';

	/** Claves de configuración del módulo Academia LMS */
	private static $option_keys = array(
		'aura_academy_module_name',
		'aura_academy_default_currency',
		'aura_academy_instructor_commission_pct',
		'aura_academy_default_commission_pct',
		'aura_academy_enable_reviews',
		'aura_academy_auto_approve_reviews',
		'aura_academy_enable_qna',
		'aura_academy_audit_retention_days',
		'aura_academy_default_certificate_template_id',
		'aura_academy_auto_issue_certificate',
		'aura_academy_fin_integration_enabled',
		'aura_academy_fin_income_category_id',
		'aura_academy_fin_expense_category_id',
		'aura_academy_use_google_drive',
		'aura_academy_drive_folder_name',
		'aura_academy_max_upload_mb',
		'aura_academy_video_complete_pct',
	);

	/**
	 * Registra el provider `'academy'` en Aura_Portable_Bundle.
	 */
	public static function init(): void {
		add_filter( 'aura_portable_bundle_providers', array( __CLASS__, 'register_provider' ) );
	}

	/**
	 * Define el proveedor modular de Academia LMS.
	 */
	public static function register_provider( array $providers ): array {
		$providers[ self::PROVIDER_ID ] = array(
			'id'               => self::PROVIDER_ID,
			'label'            => __( 'Academia LMS', 'aura-suite' ),
			'description'      => __( 'Cursos, currículum, prerrequisitos, matrículas, progreso, quizzes, entregas de tareas, Q&A, reseñas, órdenes, cupones, bitácora, ajustes y adjuntos.', 'aura-suite' ),
			'icon'             => '🎓',
			'required_cap'     => 'aura_academy_settings',
			'dependencies'     => array( 'areas', 'users' ),
			'export_callback'  => array( __CLASS__, 'export' ),
			'inspect_callback' => array( __CLASS__, 'inspect' ),
			'import_callback'  => array( __CLASS__, 'import' ),
		);

		return $providers;
	}

	/**
	 * Exporta todas las tablas `wp_aura_academy_*`, opciones y binarios dentro del ZIP.
	 */
	public static function export( ZipArchive $zip, array $context = array() ): array {
		global $wpdb;

		$p             = $wpdb->prefix;
		$t_areas       = $p . 'aura_areas';
		$t_certs       = $p . 'aura_certificates';
		$t_cert_tpls   = $p . 'aura_certificate_templates';
		$media_count   = 0;
		$login_cache   = array();

		$resolve_login = function ( int $uid ) use ( &$login_cache ): string {
			if ( $uid <= 0 ) {
				return '';
			}
			if ( ! array_key_exists( $uid, $login_cache ) ) {
				$u                  = get_user_by( 'id', $uid );
				$login_cache[ $uid ] = $u ? (string) $u->user_login : '';
			}
			return $login_cache[ $uid ];
		};

		$has_table = fn( string $table ): bool => ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
		$fetch_all = function ( string $table, string $order = 'id ASC' ) use ( $wpdb, $has_table ): array {
			if ( ! $has_table( $table ) ) {
				return array();
			}
			return $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY {$order}", ARRAY_A ) ?: array();
		};

		// 1. Cursos + portadas + área + instructor + plantilla de certificado.
		$courses    = array();
		$has_areas  = $has_table( $t_areas );
		$has_tpls   = $has_table( $t_cert_tpls );
		$t_courses  = $p . 'aura_academy_courses';

		if ( $has_table( $t_courses ) ) {
			$select = 'c.*';
			$joins  = '';
			if ( $has_areas ) {
				$select .= ', a.slug AS area_slug, a.name AS area_name';
				$joins  .= " LEFT JOIN `{$t_areas}` a ON a.id = c.area_id";
			}
			if ( $has_tpls ) {
				$select .= ', tpl.slug AS certificate_template_slug';
				$joins  .= " LEFT JOIN `{$t_cert_tpls}` tpl ON tpl.id = c.certificate_template_id";
			}

			$rows = $wpdb->get_results( "SELECT {$select} FROM `{$t_courses}` c {$joins} ORDER BY c.id ASC", ARRAY_A ) ?: array();
			foreach ( $rows as $row ) {
				$cid       = (int) $row['id'];
				$thumb_rel = '';
				$thumb_id  = (int) ( $row['thumbnail_id'] ?? 0 );
				if ( $thumb_id > 0 ) {
					$src = get_attached_file( $thumb_id );
					if ( $src && file_exists( $src ) ) {
						$ext      = strtolower( pathinfo( $src, PATHINFO_EXTENSION ) ) ?: 'jpg';
						$zip_path = 'media/modules/academy/courses/course_' . $cid . '_' . sanitize_title( $row['slug'] ?: 'curso' ) . '.' . $ext;
						if ( $zip->addFile( $src, $zip_path ) ) {
							$thumb_rel = $zip_path;
							$media_count++;
						}
					}
				}
				$row['thumbnail_media_path']     = $thumb_rel;
				$row['primary_instructor_login'] = $resolve_login( (int) ( $row['primary_instructor_id'] ?? 0 ) );
				$courses[]                       = $row;
			}
		}

		// 2. Co-instructores.
		$course_instructors = $fetch_all( $p . 'aura_academy_course_instructors', 'course_id ASC, user_id ASC' );
		foreach ( $course_instructors as &$ci ) {
			$ci['user_login'] = $resolve_login( (int) ( $ci['user_id'] ?? 0 ) );
		}
		unset( $ci );

		// 3. Prerrequisitos, Secciones, Lecciones.
		$prerequisites = $fetch_all( $p . 'aura_academy_prerequisites', 'course_id ASC, required_course_id ASC' );
		$sections      = $fetch_all( $p . 'aura_academy_sections', 'course_id ASC, sort_order ASC, id ASC' );
		$lessons       = $fetch_all( $p . 'aura_academy_lessons', 'course_id ASC, sort_order ASC, id ASC' );

		// 4. Matrículas (con enlace a certificado por folio/uuid).
		$enrollments = array();
		$t_enroll    = $p . 'aura_academy_enrollments';
		if ( $has_table( $t_enroll ) ) {
			$has_certs = $has_table( $t_certs );
			$sql       = $has_certs
				? "SELECT e.*, cert.folio AS certificate_folio, cert.uuid AS certificate_uuid FROM `{$t_enroll}` e LEFT JOIN `{$t_certs}` cert ON cert.id = e.certificate_id ORDER BY e.id ASC"
				: "SELECT e.*, '' AS certificate_folio, '' AS certificate_uuid FROM `{$t_enroll}` e ORDER BY e.id ASC";
			$rows = $wpdb->get_results( $sql, ARRAY_A ) ?: array();
			foreach ( $rows as $r ) {
				$r['user_login'] = $resolve_login( (int) ( $r['user_id'] ?? 0 ) );
				$enrollments[]   = $r;
			}
		}

		// 5. Progreso.
		$progress = $fetch_all( $p . 'aura_academy_progress', 'enrollment_id ASC, lesson_id ASC' );
		foreach ( $progress as &$pr ) {
			$pr['user_login'] = $resolve_login( (int) ( $pr['user_id'] ?? 0 ) );
		}
		unset( $pr );

		// 6. Quizzes, preguntas, respuestas, intentos.
		$quizzes        = $fetch_all( $p . 'aura_academy_quizzes', 'id ASC' );
		$quiz_questions = $fetch_all( $p . 'aura_academy_quiz_questions', 'quiz_id ASC, sort_order ASC, id ASC' );
		$quiz_answers   = $fetch_all( $p . 'aura_academy_quiz_answers', 'question_id ASC, sort_order ASC, id ASC' );
		$quiz_attempts  = $fetch_all( $p . 'aura_academy_quiz_attempts', 'id ASC' );
		foreach ( $quiz_attempts as &$att ) {
			$att['user_login']      = $resolve_login( (int) ( $att['user_id'] ?? 0 ) );
			$att['graded_by_login'] = $resolve_login( (int) ( $att['graded_by'] ?? 0 ) );
		}
		unset( $att );

		// 7. Entregas de tareas + archivos físicos (Drive o local).
		$submissions = $fetch_all( $p . 'aura_academy_submissions', 'id ASC' );
		foreach ( $submissions as &$sub ) {
			$sub_id                = (int) $sub['id'];
			$sub['user_login']      = $resolve_login( (int) ( $sub['user_id'] ?? 0 ) );
			$sub['graded_by_login'] = $resolve_login( (int) ( $sub['graded_by'] ?? 0 ) );
			$zip_files             = array();

			$files = ! empty( $sub['files_json'] ) ? json_decode( (string) $sub['files_json'], true ) : array();
			if ( is_array( $files ) && class_exists( 'Aura_Academy_Assignments' ) ) {
				foreach ( $files as $idx => $f_meta ) {
					if ( ! is_array( $f_meta ) ) {
						continue;
					}
					$bytes = Aura_Academy_Assignments::read_file_bytes( $f_meta );
					if ( false !== $bytes && '' !== $bytes ) {
						$orig     = sanitize_file_name( (string) ( $f_meta['original_filename'] ?? ( 'archivo-' . $idx ) ) );
						$zip_path = "media/modules/academy/submissions/sub_{$sub_id}_{$idx}_{$orig}";
						if ( $zip->addFromString( $zip_path, $bytes ) ) {
							$f_meta['zip_path'] = $zip_path;
							$zip_files[]        = $f_meta;
							$media_count++;
						}
					} else {
						$zip_files[] = $f_meta;
					}
				}
			}
			$sub['exported_files'] = $zip_files;
		}
		unset( $sub );

		// 8. Q&A, Reseñas, Órdenes, Cupones, Auditoría.
		$qna = $fetch_all( $p . 'aura_academy_qna', 'id ASC' );
		foreach ( $qna as &$q ) {
			$q['user_login'] = $resolve_login( (int) ( $q['user_id'] ?? 0 ) );
		}
		unset( $q );

		$reviews = $fetch_all( $p . 'aura_academy_reviews', 'id ASC' );
		foreach ( $reviews as &$rev ) {
			$rev['user_login'] = $resolve_login( (int) ( $rev['user_id'] ?? 0 ) );
		}
		unset( $rev );

		$orders = $fetch_all( $p . 'aura_academy_orders', 'id ASC' );
		foreach ( $orders as &$ord ) {
			$ord['user_login']        = $resolve_login( (int) ( $ord['user_id'] ?? 0 ) );
			$ord['approved_by_login'] = $resolve_login( (int) ( $ord['approved_by'] ?? 0 ) );
		}
		unset( $ord );

		$coupons = $fetch_all( $p . 'aura_academy_coupons', 'id ASC' );

		$audit = $fetch_all( $p . 'aura_academy_audit', 'id ASC' );
		foreach ( $audit as &$aud ) {
			$aud['user_login'] = $resolve_login( (int) ( $aud['user_id'] ?? 0 ) );
		}
		unset( $aud );

		// 9. Opciones wp_options `aura_academy_*`.
		$settings = array();
		foreach ( self::$option_keys as $opt_key ) {
			$val = get_option( $opt_key, '__AURA_NOT_SET__' );
			if ( '__AURA_NOT_SET__' !== $val ) {
				$settings[ $opt_key ] = $val;
			}
		}

		$summary_counts = array(
			'courses'     => array( 'label' => __( 'Cursos', 'aura-suite' ), 'count' => count( $courses ) ),
			'lessons'     => array( 'label' => __( 'Lecciones', 'aura-suite' ), 'count' => count( $lessons ) ),
			'enrollments' => array( 'label' => __( 'Matrículas', 'aura-suite' ), 'count' => count( $enrollments ) ),
			'quizzes'     => array( 'label' => __( 'Quizzes', 'aura-suite' ), 'count' => count( $quizzes ) ),
			'submissions' => array( 'label' => __( 'Entregas', 'aura-suite' ), 'count' => count( $submissions ) ),
			'orders'      => array( 'label' => __( 'Órdenes', 'aura-suite' ), 'count' => count( $orders ) ),
		);

		return array(
			'media_count'    => $media_count,
			'summary_counts' => $summary_counts,
			'data'           => array(
				'meta'               => array(
					'label'      => __( 'Academia LMS', 'aura-suite' ),
					'db_version' => class_exists( 'Aura_Academy_Setup' ) ? Aura_Academy_Setup::DB_VERSION : '1.0.0',
				),
				'courses'            => $courses,
				'course_instructors' => $course_instructors,
				'prerequisites'      => $prerequisites,
				'sections'           => $sections,
				'lessons'            => $lessons,
				'enrollments'        => $enrollments,
				'progress'           => $progress,
				'quizzes'            => $quizzes,
				'quiz_questions'     => $quiz_questions,
				'quiz_answers'       => $quiz_answers,
				'quiz_attempts'      => $quiz_attempts,
				'submissions'        => $submissions,
				'qna'                => $qna,
				'reviews'            => $reviews,
				'orders'             => $orders,
				'coupons'            => $coupons,
				'audit'              => $audit,
				'settings'           => $settings,
			),
		);
	}

	/**
	 * Inspecciona el contenido del bundle antes de importar.
	 */
	public static function inspect( array $payload, string $extract_dir ): array {
		$media_cnt = 0;

		foreach ( ( $payload['courses'] ?? array() ) as $c ) {
			if ( ! empty( $c['thumbnail_media_path'] ) && file_exists( $extract_dir . '/' . ltrim( (string) $c['thumbnail_media_path'], '/\\' ) ) ) {
				$media_cnt++;
			}
		}
		foreach ( ( $payload['submissions'] ?? array() ) as $sub ) {
			foreach ( ( $sub['exported_files'] ?? array() ) as $f ) {
				if ( ! empty( $f['zip_path'] ) && file_exists( $extract_dir . '/' . ltrim( (string) $f['zip_path'], '/\\' ) ) ) {
					$media_cnt++;
				}
			}
		}

		return array(
			'courses'     => array( 'label' => __( 'Cursos', 'aura-suite' ), 'count' => count( $payload['courses'] ?? array() ) ),
			'sections'    => array( 'label' => __( 'Secciones', 'aura-suite' ), 'count' => count( $payload['sections'] ?? array() ) ),
			'lessons'     => array( 'label' => __( 'Lecciones', 'aura-suite' ), 'count' => count( $payload['lessons'] ?? array() ) ),
			'enrollments' => array( 'label' => __( 'Matrículas', 'aura-suite' ), 'count' => count( $payload['enrollments'] ?? array() ) ),
			'quizzes'     => array( 'label' => __( 'Quizzes', 'aura-suite' ), 'count' => count( $payload['quizzes'] ?? array() ) ),
			'submissions' => array( 'label' => __( 'Entregas', 'aura-suite' ), 'count' => count( $payload['submissions'] ?? array() ) ),
			'orders'      => array( 'label' => __( 'Órdenes', 'aura-suite' ), 'count' => count( $payload['orders'] ?? array() ) ),
			'qna'         => array( 'label' => __( 'Q&A', 'aura-suite' ), 'count' => count( $payload['qna'] ?? array() ) ),
			'reviews'     => array( 'label' => __( 'Reseñas', 'aura-suite' ), 'count' => count( $payload['reviews'] ?? array() ) ),
			'audit'       => array( 'label' => __( 'Auditoría', 'aura-suite' ), 'count' => count( $payload['audit'] ?? array() ) ),
			'media'       => array( 'label' => __( 'Archivos / Portadas', 'aura-suite' ), 'count' => $media_cnt ),
		);
	}

	/**
	 * Importa/restaura el módulo Academia LMS (merge o replace) remapeando IDs y relaciones.
	 */
	public static function import( array $payload, string $extract_dir, array $id_map, string $mode = 'merge' ): array {
		global $wpdb;

		if ( class_exists( 'Aura_Academy_Setup' ) ) {
			Aura_Academy_Setup::create_tables();
		}

		$p            = $wpdb->prefix;
		$t_courses    = $p . 'aura_academy_courses';
		$t_inst       = $p . 'aura_academy_course_instructors';
		$t_prereqs    = $p . 'aura_academy_prerequisites';
		$t_sections   = $p . 'aura_academy_sections';
		$t_lessons    = $p . 'aura_academy_lessons';
		$t_enroll     = $p . 'aura_academy_enrollments';
		$t_progress   = $p . 'aura_academy_progress';
		$t_quizzes    = $p . 'aura_academy_quizzes';
		$t_questions  = $p . 'aura_academy_quiz_questions';
		$t_answers    = $p . 'aura_academy_quiz_answers';
		$t_attempts   = $p . 'aura_academy_quiz_attempts';
		$t_sub        = $p . 'aura_academy_submissions';
		$t_qna        = $p . 'aura_academy_qna';
		$t_reviews    = $p . 'aura_academy_reviews';
		$t_orders     = $p . 'aura_academy_orders';
		$t_coupons    = $p . 'aura_academy_coupons';
		$t_audit      = $p . 'aura_academy_audit';
		$t_areas      = $p . 'aura_areas';
		$t_certs      = $p . 'aura_certificates';
		$t_cert_tpls  = $p . 'aura_certificate_templates';
		$t_students   = $p . 'aura_students';

		$stats = array(
			'label'               => __( 'Academia LMS', 'aura-suite' ),
			'courses_created'     => 0,
			'courses_updated'     => 0,
			'lessons_imported'    => 0,
			'enrollments_imported'=> 0,
			'orders_imported'     => 0,
			'submissions_imported'=> 0,
			'images'              => 0,
		);

		if ( 'replace' === $mode ) {
			foreach ( array(
				$t_audit, $t_reviews, $t_qna, $t_sub, $t_attempts, $t_answers, $t_questions, $t_quizzes,
				$t_progress, $t_enroll, $t_orders, $t_coupons, $t_lessons, $t_sections, $t_prereqs, $t_inst, $t_courses,
			) as $tbl ) {
				$wpdb->query( "DELETE FROM `{$tbl}`" );
			}
		}

		$current_uid = get_current_user_id() ?: 1;

		$resolve_user = function ( string $login, int $old_id, int $fallback = 0 ) use ( $id_map ): int {
			if ( $login && isset( $id_map['users_by_login'][ $login ] ) ) {
				return (int) $id_map['users_by_login'][ $login ];
			}
			if ( $login ) {
				$u = get_user_by( 'login', $login );
				if ( $u ) {
					return (int) $u->ID;
				}
			}
			if ( $old_id > 0 && isset( $id_map['users_old_to_new'][ $old_id ] ) ) {
				return (int) $id_map['users_old_to_new'][ $old_id ];
			}
			if ( $old_id > 0 && get_user_by( 'id', $old_id ) ) {
				return $old_id;
			}
			return $fallback;
		};

		$resolve_area = function ( int $old_aid, string $slug, string $name = '' ) use ( $id_map, $wpdb, $t_areas ): ?int {
			if ( $old_aid > 0 && isset( $id_map['areas_old_to_new'][ $old_aid ] ) ) {
				return (int) $id_map['areas_old_to_new'][ $old_aid ];
			}
			if ( $slug && isset( $id_map['areas_by_slug'][ $slug ] ) ) {
				return (int) $id_map['areas_by_slug'][ $slug ];
			}
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_areas ) ) === $t_areas ) {
				if ( $slug ) {
					$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t_areas}` WHERE slug = %s LIMIT 1", $slug ) );
					if ( $found > 0 ) {
						return $found;
					}
				}
				if ( $name ) {
					$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t_areas}` WHERE name = %s LIMIT 1", $name ) );
					if ( $found > 0 ) {
						return $found;
					}
				}
			}
			return null;
		};

		$has_certs     = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_certs ) ) === $t_certs );
		$has_cert_tpls = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_cert_tpls ) ) === $t_cert_tpls );
		$has_students  = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_students ) ) === $t_students );

		$resolve_cert_tpl = function ( int $old_tid, string $slug ) use ( $wpdb, $t_cert_tpls, $has_cert_tpls ): ?int {
			if ( ! $has_cert_tpls ) {
				return null;
			}
			if ( $slug ) {
				$tid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t_cert_tpls}` WHERE slug = %s LIMIT 1", $slug ) );
				if ( $tid > 0 ) {
					return $tid;
				}
			}
			if ( $old_tid > 0 ) {
				$tid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t_cert_tpls}` WHERE id = %d LIMIT 1", $old_tid ) );
				if ( $tid > 0 ) {
					return $tid;
				}
			}
			return null;
		};

		$resolve_certificate = function ( int $old_cid, string $folio, string $uuid ) use ( $id_map, $wpdb, $t_certs, $has_certs ): ?int {
			if ( $old_cid > 0 && isset( $id_map['certificates'][ $old_cid ] ) ) {
				return (int) $id_map['certificates'][ $old_cid ];
			}
			if ( ! $has_certs ) {
				return null;
			}
			if ( $folio ) {
				$cid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t_certs}` WHERE folio = %s LIMIT 1", $folio ) );
				if ( $cid > 0 ) {
					return $cid;
				}
			}
			if ( $uuid ) {
				$cid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t_certs}` WHERE uuid = %s LIMIT 1", $uuid ) );
				if ( $cid > 0 ) {
					return $cid;
				}
			}
			return null;
		};

		$course_map     = array();
		$section_map    = array();
		$lesson_map     = array();
		$enrollment_map = array();
		$order_map      = array();
		$quiz_map       = array();
		$question_map   = array();
		$answer_map     = array();
		$qna_map        = array();

		// 1. Cursos.
		foreach ( ( $payload['courses'] ?? array() ) as $c ) {
			$old_cid = (int) ( $c['id'] ?? 0 );
			$slug    = sanitize_title( (string) ( $c['slug'] ?? $c['title'] ?? '' ) );
			$title   = sanitize_text_field( (string) ( $c['title'] ?? '' ) );
			if ( '' === $slug || '' === $title ) {
				continue;
			}

			$existing_cid = 0;
			if ( 'merge' === $mode ) {
				$existing_cid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t_courses}` WHERE slug = %s LIMIT 1", $slug ) );
			}

			$new_thumb_id = null;
			if ( ! empty( $c['thumbnail_media_path'] ) ) {
				$attach_id = Aura_Portable_Bundle::import_media_attachment( $c['thumbnail_media_path'], $extract_dir, $title );
				if ( $attach_id > 0 ) {
					$new_thumb_id = $attach_id;
					$stats['images']++;
				}
			}

			$area_id = ! empty( $c['area_id'] ) || ! empty( $c['area_slug'] )
				? $resolve_area( (int) ( $c['area_id'] ?? 0 ), sanitize_title( $c['area_slug'] ?? '' ), sanitize_text_field( $c['area_name'] ?? '' ) )
				: null;

			$inst_uid = $resolve_user( (string) ( $c['primary_instructor_login'] ?? '' ), (int) ( $c['primary_instructor_id'] ?? 0 ), $current_uid );
			$tpl_id   = $resolve_cert_tpl( (int) ( $c['certificate_template_id'] ?? 0 ), sanitize_title( (string) ( $c['certificate_template_slug'] ?? '' ) ) );

			$row = array(
				'area_id'                  => $area_id,
				'slug'                     => $slug,
				'title'                    => $title,
				'subtitle'                 => $c['subtitle'] ?? null,
				'description'              => $c['description'] ?? null,
				'cover_url'                => $c['cover_url'] ?? null,
				'level'                    => sanitize_key( (string) ( $c['level'] ?? 'all' ) ) ?: 'all',
				'language'                 => sanitize_text_field( (string) ( $c['language'] ?? 'es' ) ) ?: 'es',
				'category_name'            => $c['category_name'] ?? null,
				'access_mode'              => (string) ( $c['access_mode'] ?? 'free_enroll' ),
				'price'                    => (float) ( $c['price'] ?? 0 ),
				'sale_price'               => isset( $c['sale_price'] ) && '' !== (string) $c['sale_price'] ? (float) $c['sale_price'] : null,
				'currency'                 => sanitize_text_field( (string) ( $c['currency'] ?? 'USD' ) ) ?: 'USD',
				'capacity'                 => max( 0, (int) ( $c['capacity'] ?? 0 ) ),
				'completion_mode'          => (string) ( $c['completion_mode'] ?? 'flexible' ),
				'autocomplete'             => (int) ( $c['autocomplete'] ?? 1 ),
				'certificate_template_id'  => $tpl_id,
				'drip_enabled'             => (int) ( $c['drip_enabled'] ?? 0 ),
				'drip_type'                => (string) ( $c['drip_type'] ?? 'none' ),
				'status'                   => (string) ( $c['status'] ?? 'draft' ),
				'scheduled_at'             => ! empty( $c['scheduled_at'] ) ? sanitize_text_field( (string) $c['scheduled_at'] ) : null,
				'linked_student_course_id' => ! empty( $c['linked_student_course_id'] ) ? (int) $c['linked_student_course_id'] : null,
				'linked_cal_program_id'    => ! empty( $c['linked_cal_program_id'] ) ? (int) $c['linked_cal_program_id'] : null,
				'primary_instructor_id'    => $inst_uid ?: null,
				'settings_json'            => $c['settings_json'] ?? null,
				'active'                   => isset( $c['active'] ) ? (int) $c['active'] : 1,
				'updated_at'               => ! empty( $c['updated_at'] ) ? sanitize_text_field( (string) $c['updated_at'] ) : current_time( 'mysql' ),
			);

			if ( $new_thumb_id ) {
				$row['thumbnail_id'] = $new_thumb_id;
				$row['cover_url']    = wp_get_attachment_image_url( $new_thumb_id, 'large' ) ?: $row['cover_url'];
			}

			if ( $existing_cid > 0 ) {
				$wpdb->update( $t_courses, $row, array( 'id' => $existing_cid ) );
				$new_cid = $existing_cid;
				$stats['courses_updated']++;
			} else {
				$row['created_at'] = ! empty( $c['created_at'] ) ? sanitize_text_field( (string) $c['created_at'] ) : current_time( 'mysql' );
				$wpdb->insert( $t_courses, $row );
				$new_cid = (int) $wpdb->insert_id;
				if ( $new_cid > 0 ) {
					$stats['courses_created']++;
				}
			}

			if ( $new_cid > 0 && $old_cid > 0 ) {
				$course_map[ $old_cid ] = $new_cid;
			}
		}

		// 2. Co-instructores.
		foreach ( ( $payload['course_instructors'] ?? array() ) as $ci ) {
			$new_cid = $course_map[ (int) ( $ci['course_id'] ?? 0 ) ] ?? 0;
			$new_uid = $resolve_user( (string) ( $ci['user_login'] ?? '' ), (int) ( $ci['user_id'] ?? 0 ), 0 );
			if ( ! $new_cid || ! $new_uid ) {
				continue;
			}
			$wpdb->replace( $t_inst, array(
				'course_id'        => $new_cid,
				'user_id'          => $new_uid,
				'role'             => (string) ( $ci['role'] ?? 'co_instructor' ),
				'commission_type'  => (string) ( $ci['commission_type'] ?? 'default' ),
				'commission_value' => (float) ( $ci['commission_value'] ?? 0 ),
				'assigned_at'      => ! empty( $ci['assigned_at'] ) ? sanitize_text_field( (string) $ci['assigned_at'] ) : current_time( 'mysql' ),
			) );
		}

		// 3. Prerrequisitos.
		foreach ( ( $payload['prerequisites'] ?? array() ) as $pr ) {
			$new_cid = $course_map[ (int) ( $pr['course_id'] ?? 0 ) ] ?? 0;
			$new_req = $course_map[ (int) ( $pr['required_course_id'] ?? 0 ) ] ?? 0;
			if ( $new_cid && $new_req && $new_cid !== $new_req ) {
				$wpdb->replace( $t_prereqs, array(
					'course_id'          => $new_cid,
					'required_course_id' => $new_req,
				) );
			}
		}

		// 4. Secciones.
		foreach ( ( $payload['sections'] ?? array() ) as $sec ) {
			$old_sid = (int) ( $sec['id'] ?? 0 );
			$new_cid = $course_map[ (int) ( $sec['course_id'] ?? 0 ) ] ?? 0;
			$title   = sanitize_text_field( (string) ( $sec['title'] ?? '' ) );
			if ( ! $new_cid || '' === $title ) {
				continue;
			}

			$existing_sid = 0;
			if ( 'merge' === $mode ) {
				$existing_sid = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT id FROM `{$t_sections}` WHERE course_id = %d AND title = %s LIMIT 1",
					$new_cid,
					$title
				) );
			}

			$sec_row = array(
				'course_id'          => $new_cid,
				'title'              => $title,
				'summary'            => $sec['summary'] ?? null,
				'sort_order'         => (int) ( $sec['sort_order'] ?? 0 ),
				'drip_settings_json' => $sec['drip_settings_json'] ?? null,
			);

			if ( $existing_sid > 0 ) {
				$wpdb->update( $t_sections, $sec_row, array( 'id' => $existing_sid ) );
				$new_sid = $existing_sid;
			} else {
				$sec_row['created_at'] = ! empty( $sec['created_at'] ) ? sanitize_text_field( (string) $sec['created_at'] ) : current_time( 'mysql' );
				$wpdb->insert( $t_sections, $sec_row );
				$new_sid = (int) $wpdb->insert_id;
			}

			if ( $new_sid > 0 && $old_sid > 0 ) {
				$section_map[ $old_sid ] = $new_sid;
			}
		}

		// 5. Lecciones.
		foreach ( ( $payload['lessons'] ?? array() ) as $les ) {
			$old_lid = (int) ( $les['id'] ?? 0 );
			$new_cid = $course_map[ (int) ( $les['course_id'] ?? 0 ) ] ?? 0;
			$new_sid = $section_map[ (int) ( $les['section_id'] ?? 0 ) ] ?? 0;
			$title   = sanitize_text_field( (string) ( $les['title'] ?? '' ) );
			$slug    = sanitize_title( (string) ( $les['slug'] ?? $title ) );
			if ( ! $new_cid || ! $new_sid || '' === $title ) {
				continue;
			}

			$existing_lid = 0;
			if ( 'merge' === $mode ) {
				$existing_lid = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT id FROM `{$t_lessons}` WHERE course_id = %d AND section_id = %d AND slug = %s LIMIT 1",
					$new_cid,
					$new_sid,
					$slug
				) );
			}

			$les_row = array(
				'course_id'          => $new_cid,
				'section_id'         => $new_sid,
				'item_type'          => (string) ( $les['item_type'] ?? 'lesson' ),
				'title'              => $title,
				'slug'               => $slug,
				'content_html'       => $les['content_html'] ?? null,
				'video_provider'     => (string) ( $les['video_provider'] ?? 'html5' ),
				'video_url'          => $les['video_url'] ?? null,
				'duration_sec'       => max( 0, (int) ( $les['duration_sec'] ?? 0 ) ),
				'attachments_json'   => $les['attachments_json'] ?? null,
				'is_preview'         => (int) ( $les['is_preview'] ?? 0 ),
				'sort_order'         => (int) ( $les['sort_order'] ?? 0 ),
				'drip_settings_json' => $les['drip_settings_json'] ?? null,
				'status'             => (string) ( $les['status'] ?? 'published' ),
				'updated_at'         => ! empty( $les['updated_at'] ) ? sanitize_text_field( (string) $les['updated_at'] ) : current_time( 'mysql' ),
			);

			if ( $existing_lid > 0 ) {
				$wpdb->update( $t_lessons, $les_row, array( 'id' => $existing_lid ) );
				$new_lid = $existing_lid;
			} else {
				$les_row['created_at'] = ! empty( $les['created_at'] ) ? sanitize_text_field( (string) $les['created_at'] ) : current_time( 'mysql' );
				$wpdb->insert( $t_lessons, $les_row );
				$new_lid = (int) $wpdb->insert_id;
			}

			if ( $new_lid > 0 ) {
				$stats['lessons_imported']++;
				if ( $old_lid > 0 ) {
					$lesson_map[ $old_lid ] = $new_lid;
				}
			}
		}

		// 6. Cupones.
		foreach ( ( $payload['coupons'] ?? array() ) as $cp ) {
			$code = strtoupper( sanitize_text_field( (string) ( $cp['code'] ?? '' ) ) );
			if ( '' === $code ) {
				continue;
			}
			$new_cid = ! empty( $cp['course_id'] ) ? ( $course_map[ (int) $cp['course_id'] ] ?? null ) : null;
			$ex_cp   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t_coupons}` WHERE code = %s LIMIT 1", $code ) );
			$cp_row  = array(
				'code'           => $code,
				'discount_type'  => (string) ( $cp['discount_type'] ?? 'percent' ),
				'discount_value' => (float) ( $cp['discount_value'] ?? 0 ),
				'course_id'      => $new_cid,
				'max_uses'       => (int) ( $cp['max_uses'] ?? 0 ),
				'used_count'     => (int) ( $cp['used_count'] ?? 0 ),
				'expires_at'     => ! empty( $cp['expires_at'] ) ? sanitize_text_field( (string) $cp['expires_at'] ) : null,
				'active'         => (int) ( $cp['active'] ?? 1 ),
			);
			if ( $ex_cp > 0 ) {
				$wpdb->update( $t_coupons, $cp_row, array( 'id' => $ex_cp ) );
			} else {
				$cp_row['created_at'] = ! empty( $cp['created_at'] ) ? sanitize_text_field( (string) $cp['created_at'] ) : current_time( 'mysql' );
				$wpdb->insert( $t_coupons, $cp_row );
			}
		}

		// 7. Órdenes offline.
		foreach ( ( $payload['orders'] ?? array() ) as $ord ) {
			$old_oid = (int) ( $ord['id'] ?? 0 );
			$new_cid = $course_map[ (int) ( $ord['course_id'] ?? 0 ) ] ?? 0;
			$new_uid = $resolve_user( (string) ( $ord['user_login'] ?? '' ), (int) ( $ord['user_id'] ?? 0 ), 0 );
			if ( ! $new_cid || ! $new_uid ) {
				continue;
			}
			$created_at = ! empty( $ord['created_at'] ) ? sanitize_text_field( (string) $ord['created_at'] ) : current_time( 'mysql' );

			if ( 'merge' === $mode ) {
				$dup_oid = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT id FROM `{$t_orders}` WHERE course_id = %d AND user_id = %d AND created_at = %s LIMIT 1",
					$new_cid,
					$new_uid,
					$created_at
				) );
				if ( $dup_oid > 0 ) {
					if ( $old_oid > 0 ) {
						$order_map[ $old_oid ] = $dup_oid;
					}
					continue;
				}
			}

			$approver = $resolve_user( (string) ( $ord['approved_by_login'] ?? '' ), (int) ( $ord['approved_by'] ?? 0 ), 0 );
			$wpdb->insert( $t_orders, array(
				'course_id'       => $new_cid,
				'user_id'         => $new_uid,
				'amount'          => (float) ( $ord['amount'] ?? 0 ),
				'discount_amount' => (float) ( $ord['discount_amount'] ?? 0 ),
				'coupon_code'     => $ord['coupon_code'] ?? null,
				'payment_method'  => (string) ( $ord['payment_method'] ?? 'offline' ),
				'status'          => (string) ( $ord['status'] ?? 'pending' ),
				'reference'       => $ord['reference'] ?? null,
				'notes'           => $ord['notes'] ?? null,
				'approved_by'     => $approver ?: null,
				'created_at'      => $created_at,
				'paid_at'         => ! empty( $ord['paid_at'] ) ? sanitize_text_field( (string) $ord['paid_at'] ) : null,
			) );
			if ( $wpdb->insert_id ) {
				$stats['orders_imported']++;
				if ( $old_oid > 0 ) {
					$order_map[ $old_oid ] = (int) $wpdb->insert_id;
				}
			}
		}

		// 8. Matrículas (con remapeo de usuario, orden, estudiante y certificado).
		foreach ( ( $payload['enrollments'] ?? array() ) as $enr ) {
			$old_eid = (int) ( $enr['id'] ?? 0 );
			$new_cid = $course_map[ (int) ( $enr['course_id'] ?? 0 ) ] ?? 0;
			$new_uid = $resolve_user( (string) ( $enr['user_login'] ?? '' ), (int) ( $enr['user_id'] ?? 0 ), 0 );
			if ( ! $new_cid || ! $new_uid ) {
				continue;
			}

			$new_sid = null;
			if ( $has_students ) {
				$sid = $wpdb->get_var( $wpdb->prepare(
					"SELECT id FROM `{$t_students}` WHERE wp_user_id = %d AND deleted_at IS NULL LIMIT 1",
					$new_uid
				) );
				$new_sid = $sid ? (int) $sid : null;
			}

			$new_oid     = ! empty( $enr['order_id'] ) ? ( $order_map[ (int) $enr['order_id'] ] ?? null ) : null;
			$new_cert_id = $resolve_certificate(
				(int) ( $enr['certificate_id'] ?? 0 ),
				sanitize_text_field( (string) ( $enr['certificate_folio'] ?? '' ) ),
				sanitize_text_field( (string) ( $enr['certificate_uuid'] ?? '' ) )
			);

			$existing_eid = 0;
			if ( 'merge' === $mode ) {
				$existing_eid = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT id FROM `{$t_enroll}` WHERE course_id = %d AND user_id = %d LIMIT 1",
					$new_cid,
					$new_uid
				) );
			}

			$enr_row = array(
				'course_id'      => $new_cid,
				'user_id'        => $new_uid,
				'student_id'     => $new_sid,
				'source'         => (string) ( $enr['source'] ?? 'manual' ),
				'order_id'       => $new_oid,
				'status'         => (string) ( $enr['status'] ?? 'active' ),
				'progress_pct'   => (float) ( $enr['progress_pct'] ?? 0 ),
				'enrolled_at'    => ! empty( $enr['enrolled_at'] ) ? sanitize_text_field( (string) $enr['enrolled_at'] ) : current_time( 'mysql' ),
				'expires_at'     => ! empty( $enr['expires_at'] ) ? sanitize_text_field( (string) $enr['expires_at'] ) : null,
				'completed_at'   => ! empty( $enr['completed_at'] ) ? sanitize_text_field( (string) $enr['completed_at'] ) : null,
				'certificate_id' => $new_cert_id,
			);

			if ( $existing_eid > 0 ) {
				$wpdb->update( $t_enroll, $enr_row, array( 'id' => $existing_eid ) );
				$new_eid = $existing_eid;
			} else {
				$wpdb->insert( $t_enroll, $enr_row );
				$new_eid = (int) $wpdb->insert_id;
			}

			if ( $new_eid > 0 ) {
				$stats['enrollments_imported']++;
				if ( $old_eid > 0 ) {
					$enrollment_map[ $old_eid ] = $new_eid;
				}
			}
		}

		// 9. Progreso de lecciones.
		foreach ( ( $payload['progress'] ?? array() ) as $pr ) {
			$new_eid = $enrollment_map[ (int) ( $pr['enrollment_id'] ?? 0 ) ] ?? 0;
			$new_lid = $lesson_map[ (int) ( $pr['lesson_id'] ?? 0 ) ] ?? 0;
			$new_uid = $resolve_user( (string) ( $pr['user_login'] ?? '' ), (int) ( $pr['user_id'] ?? 0 ), 0 );
			if ( ! $new_eid || ! $new_lid || ! $new_uid ) {
				continue;
			}
			$wpdb->replace( $t_progress, array(
				'enrollment_id'     => $new_eid,
				'lesson_id'         => $new_lid,
				'user_id'           => $new_uid,
				'status'            => (string) ( $pr['status'] ?? 'in_progress' ),
				'watch_seconds'     => (int) ( $pr['watch_seconds'] ?? 0 ),
				'last_position_sec' => (int) ( $pr['last_position_sec'] ?? 0 ),
				'completed_at'      => ! empty( $pr['completed_at'] ) ? sanitize_text_field( (string) $pr['completed_at'] ) : null,
			) );
		}

		// 10. Quizzes, Preguntas, Respuestas, Intentos.
		foreach ( ( $payload['quizzes'] ?? array() ) as $qz ) {
			$old_qid = (int) ( $qz['id'] ?? 0 );
			$new_lid = $lesson_map[ (int) ( $qz['lesson_id'] ?? 0 ) ] ?? 0;
			$new_cid = $course_map[ (int) ( $qz['course_id'] ?? 0 ) ] ?? 0;
			if ( ! $new_lid || ! $new_cid ) {
				continue;
			}

			$existing_qid = 0;
			if ( 'merge' === $mode ) {
				$existing_qid = (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT id FROM `{$t_quizzes}` WHERE lesson_id = %d LIMIT 1",
					$new_lid
				) );
			}

			$qz_row = array(
				'lesson_id'            => $new_lid,
				'course_id'            => $new_cid,
				'title'                => sanitize_text_field( (string) ( $qz['title'] ?? 'Evaluación' ) ),
				'description'          => $qz['description'] ?? null,
				'time_limit_min'       => (int) ( $qz['time_limit_min'] ?? 0 ),
				'attempts_allowed'     => (int) ( $qz['attempts_allowed'] ?? 0 ),
				'passing_grade'        => (float) ( $qz['passing_grade'] ?? 70.0 ),
				'randomize_questions'  => (int) ( $qz['randomize_questions'] ?? 0 ),
				'show_correct_answers' => (int) ( $qz['show_correct_answers'] ?? 1 ),
				'settings_json'        => $qz['settings_json'] ?? null,
				'updated_at'           => ! empty( $qz['updated_at'] ) ? sanitize_text_field( (string) $qz['updated_at'] ) : current_time( 'mysql' ),
			);

			if ( $existing_qid > 0 ) {
				$wpdb->update( $t_quizzes, $qz_row, array( 'id' => $existing_qid ) );
				$new_qid = $existing_qid;
			} else {
				$qz_row['created_at'] = ! empty( $qz['created_at'] ) ? sanitize_text_field( (string) $qz['created_at'] ) : current_time( 'mysql' );
				$wpdb->insert( $t_quizzes, $qz_row );
				$new_qid = (int) $wpdb->insert_id;
			}

			if ( $new_qid > 0 && $old_qid > 0 ) {
				$quiz_map[ $old_qid ] = $new_qid;
			}
		}

		foreach ( ( $payload['quiz_questions'] ?? array() ) as $qq ) {
			$old_qqid = (int) ( $qq['id'] ?? 0 );
			$new_qid  = $quiz_map[ (int) ( $qq['quiz_id'] ?? 0 ) ] ?? 0;
			if ( ! $new_qid ) {
				continue;
			}
			$wpdb->insert( $t_questions, array(
				'quiz_id'              => $new_qid,
				'question_type'        => (string) ( $qq['question_type'] ?? 'single_choice' ),
				'question_title'       => (string) ( $qq['question_title'] ?? '' ),
				'question_description' => $qq['question_description'] ?? null,
				'points'               => (float) ( $qq['points'] ?? 1.0 ),
				'is_required'          => (int) ( $qq['is_required'] ?? 1 ),
				'sort_order'           => (int) ( $qq['sort_order'] ?? 0 ),
				'settings_json'        => $qq['settings_json'] ?? null,
			) );
			if ( $wpdb->insert_id && $old_qqid > 0 ) {
				$question_map[ $old_qqid ] = (int) $wpdb->insert_id;
			}
		}

		foreach ( ( $payload['quiz_answers'] ?? array() ) as $qa ) {
			$old_aid  = (int) ( $qa['id'] ?? 0 );
			$new_qqid = $question_map[ (int) ( $qa['question_id'] ?? 0 ) ] ?? 0;
			if ( ! $new_qqid ) {
				continue;
			}
			$wpdb->insert( $t_answers, array(
				'question_id'  => $new_qqid,
				'answer_title' => (string) ( $qa['answer_title'] ?? '' ),
				'answer_match' => $qa['answer_match'] ?? null,
				'is_correct'   => (int) ( $qa['is_correct'] ?? 0 ),
				'sort_order'   => (int) ( $qa['sort_order'] ?? 0 ),
			) );
			if ( $wpdb->insert_id && $old_aid > 0 ) {
				$answer_map[ $old_aid ] = (int) $wpdb->insert_id;
			}
		}

		foreach ( ( $payload['quiz_attempts'] ?? array() ) as $att ) {
			$new_qid = $quiz_map[ (int) ( $att['quiz_id'] ?? 0 ) ] ?? 0;
			$new_eid = $enrollment_map[ (int) ( $att['enrollment_id'] ?? 0 ) ] ?? 0;
			$new_uid = $resolve_user( (string) ( $att['user_login'] ?? '' ), (int) ( $att['user_id'] ?? 0 ), 0 );
			if ( ! $new_qid || ! $new_eid || ! $new_uid ) {
				continue;
			}
			$grader = $resolve_user( (string) ( $att['graded_by_login'] ?? '' ), (int) ( $att['graded_by'] ?? 0 ), 0 );
			$wpdb->insert( $t_attempts, array(
				'quiz_id'       => $new_qid,
				'enrollment_id' => $new_eid,
				'user_id'       => $new_uid,
				'total_marks'   => (float) ( $att['total_marks'] ?? 0 ),
				'earned_marks'  => (float) ( $att['earned_marks'] ?? 0 ),
				'percentage'    => (float) ( $att['percentage'] ?? 0 ),
				'is_passed'     => (int) ( $att['is_passed'] ?? 0 ),
				'answers_json'  => $att['answers_json'] ?? null,
				'status'        => (string) ( $att['status'] ?? 'graded' ),
				'graded_by'     => $grader ?: null,
				'feedback'      => $att['feedback'] ?? null,
				'started_at'    => ! empty( $att['started_at'] ) ? sanitize_text_field( (string) $att['started_at'] ) : current_time( 'mysql' ),
				'finished_at'   => ! empty( $att['finished_at'] ) ? sanitize_text_field( (string) $att['finished_at'] ) : null,
			) );
		}

		// 11. Entregas de tareas y archivos físicos.
		foreach ( ( $payload['submissions'] ?? array() ) as $sub ) {
			$new_lid = $lesson_map[ (int) ( $sub['lesson_id'] ?? 0 ) ] ?? 0;
			$new_eid = $enrollment_map[ (int) ( $sub['enrollment_id'] ?? 0 ) ] ?? 0;
			$new_uid = $resolve_user( (string) ( $sub['user_login'] ?? '' ), (int) ( $sub['user_id'] ?? 0 ), 0 );
			if ( ! $new_lid || ! $new_eid || ! $new_uid ) {
				continue;
			}

			$new_cid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT course_id FROM `{$t_lessons}` WHERE id = %d LIMIT 1", $new_lid ) );
			$grader  = $resolve_user( (string) ( $sub['graded_by_login'] ?? '' ), (int) ( $sub['graded_by'] ?? 0 ), 0 );

			$restored_files = array();
			$exp_files      = ! empty( $sub['exported_files'] ) && is_array( $sub['exported_files'] ) ? $sub['exported_files'] : array();
			foreach ( $exp_files as $f_meta ) {
				if ( ! is_array( $f_meta ) ) {
					continue;
				}
				$zip_rel = ltrim( (string) ( $f_meta['zip_path'] ?? '' ), '/\\' );
				$zip_abs = $zip_rel ? ( $extract_dir . '/' . $zip_rel ) : '';
				if ( $zip_abs && file_exists( $zip_abs ) && class_exists( 'Aura_Academy_Assignments' ) ) {
					$orig   = sanitize_file_name( (string) ( $f_meta['original_filename'] ?? 'entrega' ) );
					$mime   = sanitize_mime_type( (string) ( $f_meta['mime_type'] ?? 'application/octet-stream' ) );
					$stored = Aura_Academy_Assignments::store_binary( $zip_abs, $orig, $mime, $new_cid, $new_lid, $new_uid );
					if ( ! is_wp_error( $stored ) ) {
						$restored_files[] = array_merge( $stored, array(
							'original_filename' => $orig,
							'mime_type'         => $mime,
							'file_size'         => (int) ( $f_meta['file_size'] ?? filesize( $zip_abs ) ),
						) );
						$stats['images']++;
						continue;
					}
				}
				unset( $f_meta['zip_path'] );
				$restored_files[] = $f_meta;
			}

			$files_json = ! empty( $restored_files )
				? wp_json_encode( $restored_files, JSON_UNESCAPED_UNICODE )
				: ( $sub['files_json'] ?? null );

			$wpdb->insert( $t_sub, array(
				'lesson_id'     => $new_lid,
				'enrollment_id' => $new_eid,
				'user_id'       => $new_uid,
				'content_text'  => $sub['content_text'] ?? null,
				'files_json'    => $files_json,
				'score'         => isset( $sub['score'] ) && '' !== (string) $sub['score'] ? (float) $sub['score'] : null,
				'max_score'     => (float) ( $sub['max_score'] ?? 100.0 ),
				'feedback'      => $sub['feedback'] ?? null,
				'graded_by'     => $grader ?: null,
				'status'        => (string) ( $sub['status'] ?? 'submitted' ),
				'submitted_at'  => ! empty( $sub['submitted_at'] ) ? sanitize_text_field( (string) $sub['submitted_at'] ) : current_time( 'mysql' ),
				'graded_at'     => ! empty( $sub['graded_at'] ) ? sanitize_text_field( (string) $sub['graded_at'] ) : null,
			) );
			if ( $wpdb->insert_id ) {
				$stats['submissions_imported']++;
			}
		}

		// 12. Q&A (dos pasadas para remapear parent_id).
		foreach ( ( $payload['qna'] ?? array() ) as $q ) {
			$old_qid = (int) ( $q['id'] ?? 0 );
			$new_cid = $course_map[ (int) ( $q['course_id'] ?? 0 ) ] ?? 0;
			$new_uid = $resolve_user( (string) ( $q['user_login'] ?? '' ), (int) ( $q['user_id'] ?? 0 ), 0 );
			if ( ! $new_cid || ! $new_uid ) {
				continue;
			}
			$new_lid   = ! empty( $q['lesson_id'] ) ? ( $lesson_map[ (int) $q['lesson_id'] ] ?? null ) : null;
			$old_pid   = (int) ( $q['parent_id'] ?? 0 );
			$new_pid   = $old_pid > 0 ? ( $qna_map[ $old_pid ] ?? 0 ) : 0;

			$wpdb->insert( $t_qna, array(
				'course_id'   => $new_cid,
				'lesson_id'   => $new_lid,
				'parent_id'   => $new_pid,
				'user_id'     => $new_uid,
				'message'     => (string) ( $q['message'] ?? '' ),
				'is_resolved' => (int) ( $q['is_resolved'] ?? 0 ),
				'created_at'  => ! empty( $q['created_at'] ) ? sanitize_text_field( (string) $q['created_at'] ) : current_time( 'mysql' ),
			) );
			if ( $wpdb->insert_id && $old_qid > 0 ) {
				$qna_map[ $old_qid ] = (int) $wpdb->insert_id;
			}
		}

		// 13. Reseñas.
		foreach ( ( $payload['reviews'] ?? array() ) as $rev ) {
			$new_cid = $course_map[ (int) ( $rev['course_id'] ?? 0 ) ] ?? 0;
			$new_uid = $resolve_user( (string) ( $rev['user_login'] ?? '' ), (int) ( $rev['user_id'] ?? 0 ), 0 );
			if ( ! $new_cid || ! $new_uid ) {
				continue;
			}
			$wpdb->replace( $t_reviews, array(
				'course_id'  => $new_cid,
				'user_id'    => $new_uid,
				'rating'     => max( 1, min( 5, (int) ( $rev['rating'] ?? 5 ) ) ),
				'comment'    => $rev['comment'] ?? null,
				'status'     => (string) ( $rev['status'] ?? 'approved' ),
				'created_at' => ! empty( $rev['created_at'] ) ? sanitize_text_field( (string) $rev['created_at'] ) : current_time( 'mysql' ),
			) );
		}

		// 14. Auditoría.
		foreach ( ( $payload['audit'] ?? array() ) as $aud ) {
			$op = sanitize_key( (string) ( $aud['operation'] ?? '' ) );
			if ( '' === $op ) {
				continue;
			}
			$uid = $resolve_user( (string) ( $aud['user_login'] ?? '' ), (int) ( $aud['user_id'] ?? 0 ), $current_uid );
			$wpdb->insert( $t_audit, array(
				'operation'   => $op,
				'entity_type' => sanitize_key( (string) ( $aud['entity_type'] ?? '' ) ) ?: null,
				'entity_id'   => ! empty( $aud['entity_id'] ) ? (int) $aud['entity_id'] : null,
				'user_id'     => $uid ?: null,
				'ip_address'  => sanitize_text_field( (string) ( $aud['ip_address'] ?? '' ) ) ?: null,
				'user_agent'  => $aud['user_agent'] ?? null,
				'details'     => $aud['details'] ?? null,
				'created_at'  => ! empty( $aud['created_at'] ) ? sanitize_text_field( (string) $aud['created_at'] ) : current_time( 'mysql' ),
			) );
		}

		// 15. Ajustes `aura_academy_*`.
		if ( ! empty( $payload['settings'] ) && is_array( $payload['settings'] ) ) {
			foreach ( self::$option_keys as $opt_key ) {
				if ( array_key_exists( $opt_key, $payload['settings'] ) ) {
					$val = $payload['settings'][ $opt_key ];
					if ( 'aura_academy_default_certificate_template_id' === $opt_key ) {
						$val = $resolve_cert_tpl( (int) $val, '' ) ?: 0;
					}
					update_option( $opt_key, $val );
				}
			}
		}

		if ( class_exists( 'Aura_Academy_Audit' ) ) {
			Aura_Academy_Audit::log( 'bundle_imported', 'module', 0, array(
				'mode'                 => $mode,
				'courses_created'      => $stats['courses_created'],
				'courses_updated'      => $stats['courses_updated'],
				'enrollments_imported' => $stats['enrollments_imported'],
				'images'               => $stats['images'],
			) );
		}

		$stats['summary_text'] = sprintf(
			/* translators: 1: creados, 2: actualizados, 3: lecciones, 4: matrículas, 5: archivos */
			__( '%1$d cursos creados, %2$d actualizados, %3$d lecciones, %4$d matrículas, %5$d archivos restaurados.', 'aura-suite' ),
			$stats['courses_created'],
			$stats['courses_updated'],
			$stats['lessons_imported'],
			$stats['enrollments_imported'],
			$stats['images']
		);

		return $stats;
	}
}
