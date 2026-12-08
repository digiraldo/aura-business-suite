<?php
/**
 * Importador de Tutor LMS → Academia LMS
 *
 * Lee paquetes exportados por Tutor LMS Pro (schema_version 2.0.0 en directorio
 * descomprimido, archivo .ZIP o JSON individual de curso) y migra:
 *  - Metadatos del curso, precios, nivel, categoría, portada (Media Library) y settings
 *  - Secciones (topics) y lecciones manteniendo exactamente el orden (`menu_order`)
 *  - Vídeos (YouTube, Vimeo, HTML5, External, Embedded y shortcodes `[videopress ...]`)
 *  - Quizzes, configuraciones, preguntas y opciones de respuesta
 *  - Modo opcional de matrículas/progreso (`enrollments.json` + `progress.json`)
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Tutor_Importer {

	/**
	 * Importa un paquete completo desde un directorio descomprimido de Tutor LMS
	 * (que contiene `courses/<id>/<id>.json` y opcionalmente `enrollments.json`).
	 *
	 * @param  string $dir     Ruta absoluta al directorio del paquete Tutor LMS.
	 * @param  array  $options Opciones: on_conflict ('update'|'skip'|'duplicate'), download_media (bool), import_enrollments (bool), primary_instructor_id (int), area_id (int|null).
	 * @return array|WP_Error  Resumen de importación o error.
	 */
	public static function import_from_directory( string $dir, array $options = array() ) {
		$dir = rtrim( str_replace( '\\', '/', $dir ), '/' );
		if ( ! is_dir( $dir ) ) {
			return new WP_Error( 'invalid_dir', __( 'El directorio de exportación de Tutor LMS no existe.', 'aura-suite' ) );
		}

		$course_files = self::discover_course_json_files( $dir );
		if ( empty( $course_files ) ) {
			return new WP_Error( 'no_courses', __( 'No se encontraron archivos JSON de cursos en el paquete de Tutor LMS.', 'aura-suite' ) );
		}

		$results = array(
			'courses'          => array(),
			'total_courses'    => 0,
			'total_sections'   => 0,
			'total_lessons'    => 0,
			'total_quizzes'    => 0,
			'total_questions'  => 0,
			'media_imported'   => 0,
			'enrollments_done' => 0,
			'warnings'         => array(),
		);

		foreach ( $course_files as $course_json_path ) {
			$raw = file_get_contents( $course_json_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $raw || '' === trim( $raw ) ) {
				continue;
			}
			$decoded = json_decode( $raw, true );
			if ( ! is_array( $decoded ) ) {
				$results['warnings'][] = sprintf( 'JSON inválido en %s', basename( $course_json_path ) );
				continue;
			}

			$course_dir = dirname( $course_json_path );
			$res        = self::import_decoded_payload( $decoded, $course_dir, $options );
			if ( is_wp_error( $res ) ) {
				$results['warnings'][] = $res->get_error_message();
				continue;
			}

			if ( ! empty( $options['import_enrollments'] ) && ! empty( $res['course_id'] ) ) {
				$enr_file = $course_dir . '/enrollments.json';
				if ( file_exists( $enr_file ) ) {
					$enr_cnt = self::import_enrollments_file( (int) $res['course_id'], $enr_file, $res['lesson_id_map'] ?? array() );
					$res['enrollments_imported'] = $enr_cnt;
					$results['enrollments_done'] += $enr_cnt;
				}
			}

			$results['courses'][]        = $res;
			$results['total_courses']++;
			$results['total_sections']  += (int) ( $res['sections_count'] ?? 0 );
			$results['total_lessons']   += (int) ( $res['lessons_count'] ?? 0 );
			$results['total_quizzes']   += (int) ( $res['quizzes_count'] ?? 0 );
			$results['total_questions'] += (int) ( $res['questions_count'] ?? 0 );
			$results['media_imported']  += (int) ( $res['media_count'] ?? 0 );
			if ( ! empty( $res['warnings'] ) ) {
				$results['warnings'] = array_merge( $results['warnings'], $res['warnings'] );
			}
		}

		if ( 0 === $results['total_courses'] ) {
			return new WP_Error( 'import_empty', __( 'No se pudo importar ningún curso del paquete proporcionado.', 'aura-suite' ) );
		}

		return $results;
	}

	/**
	 * Importa un archivo `.zip` o `.json` subido de Tutor LMS.
	 *
	 * @param  string $file_path Ruta temporal al archivo .zip o .json.
	 * @param  string $orig_name Nombre original del archivo.
	 * @param  array  $options   Opciones de importación.
	 * @return array|WP_Error
	 */
	public static function import_from_file( string $file_path, string $orig_name = '', array $options = array() ) {
		if ( ! file_exists( $file_path ) ) {
			return new WP_Error( 'file_missing', __( 'Archivo no encontrado.', 'aura-suite' ) );
		}

		$ext = strtolower( pathinfo( $orig_name ?: $file_path, PATHINFO_EXTENSION ) );

		if ( 'json' === $ext ) {
			$raw     = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$decoded = json_decode( (string) $raw, true );
			if ( ! is_array( $decoded ) ) {
				return new WP_Error( 'invalid_json', __( 'El archivo JSON no tiene un formato válido de Tutor LMS.', 'aura-suite' ) );
			}
			$single = self::import_decoded_payload( $decoded, dirname( $file_path ), $options );
			if ( is_wp_error( $single ) ) {
				return $single;
			}
			return array(
				'courses'          => array( $single ),
				'total_courses'    => 1,
				'total_sections'   => (int) ( $single['sections_count'] ?? 0 ),
				'total_lessons'    => (int) ( $single['lessons_count'] ?? 0 ),
				'total_quizzes'    => (int) ( $single['quizzes_count'] ?? 0 ),
				'total_questions'  => (int) ( $single['questions_count'] ?? 0 ),
				'media_imported'   => (int) ( $single['media_count'] ?? 0 ),
				'enrollments_done' => 0,
				'warnings'         => $single['warnings'] ?? array(),
			);
		}

		if ( 'zip' !== $ext ) {
			return new WP_Error( 'invalid_ext', __( 'Solo se admiten archivos .zip o .json de Tutor LMS.', 'aura-suite' ) );
		}

		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'no_zip', __( 'La extensión ZipArchive de PHP no está habilitada.', 'aura-suite' ) );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $file_path ) ) {
			return new WP_Error( 'zip_open_error', __( 'No se pudo abrir el archivo .ZIP.', 'aura-suite' ) );
		}

		$extract_dir = wp_normalize_path( trailingslashit( get_temp_dir() ) . 'aura_tutor_imp_' . uniqid() );
		wp_mkdir_p( $extract_dir );
		$zip->extractTo( $extract_dir );
		$zip->close();

		try {
			return self::import_from_directory( $extract_dir, $options );
		} finally {
			self::delete_dir( $extract_dir );
		}
	}

	/**
	 * Procesa un payload JSON decodificado de Tutor LMS (schema v2.0.0 o nodo `course`).
	 *
	 * @return array|WP_Error
	 */
	public static function import_decoded_payload( array $decoded, string $base_dir = '', array $options = array() ) {
		global $wpdb;

		$course_node = self::extract_course_node( $decoded );
		if ( ! $course_node || empty( $course_node['post_title'] ) ) {
			return new WP_Error( 'invalid_course_node', __( 'El JSON no contiene un nodo de curso válido de Tutor LMS.', 'aura-suite' ) );
		}

		$conflict_opt   = (string) ( $options['on_conflict'] ?? 'update' );
		$on_conflict    = in_array( $conflict_opt, array( 'update', 'skip', 'duplicate' ), true )
			? $conflict_opt
			: 'update';
		$download_media = array_key_exists( 'download_media', $options ) ? (bool) $options['download_media'] : true;
		$instructor_id  = ! empty( $options['primary_instructor_id'] ) ? absint( $options['primary_instructor_id'] ) : ( get_current_user_id() ?: 1 );
		$area_id        = isset( $options['area_id'] ) && (int) $options['area_id'] > 0 ? (int) $options['area_id'] : null;

		$title = sanitize_text_field( (string) $course_node['post_title'] );
		$slug  = sanitize_title( (string) ( $course_node['post_name'] ?: $title ) );
		$meta  = is_array( $course_node['meta'] ?? null ) ? $course_node['meta'] : array();
		$tax   = is_array( $course_node['taxonomies'] ?? null ) ? $course_node['taxonomies'] : array();

		$existing_course = Aura_Academy_Courses::get_by_slug( $slug, false );
		if ( $existing_course && 'skip' === $on_conflict ) {
			return array(
				'course_id'       => (int) $existing_course->id,
				'title'           => $existing_course->title,
				'slug'            => $existing_course->slug,
				'action'          => 'skipped',
				'sections_count'  => 0,
				'lessons_count'   => 0,
				'quizzes_count'   => 0,
				'questions_count' => 0,
				'media_count'     => 0,
				'warnings'        => array(),
			);
		}

		$warnings    = array();
		$media_count = 0;

		// 1. Portada del curso → Media Library de WordPress.
		$thumbnail_id = null;
		$cover_url    = null;
		$raw_thumb    = trim( (string) ( $course_node['thumbnail_url'] ?? '' ) );
		if ( '' !== $raw_thumb ) {
			if ( $download_media ) {
				$att = self::sideload_media_asset( $raw_thumb, $base_dir, $title );
				if ( is_wp_error( $att ) ) {
					$warnings[] = sprintf( __( 'No se pudo descargar la portada (%s): %s', 'aura-suite' ), $raw_thumb, $att->get_error_message() );
					$cover_url  = esc_url_raw( $raw_thumb );
				} else {
					$thumbnail_id = (int) $att;
					$cover_url    = wp_get_attachment_image_url( $thumbnail_id, 'large' ) ?: wp_get_attachment_url( $thumbnail_id );
					$media_count++;
				}
			} else {
				$cover_url = esc_url_raw( $raw_thumb );
			}
		}

		// 2. Mapear campos principales de curso.
		$course_settings = self::decode_maybe_array( $meta['_tutor_course_settings'] ?? array() );
		$price_type      = strtolower( trim( self::scalar_meta( $meta, '_tutor_course_price_type', 'free' ) ) );
		$is_public       = strtolower( trim( self::scalar_meta( $meta, '_tutor_is_public_course', 'no' ) ) ) === 'yes';
		$price_raw       = trim( self::scalar_meta( $meta, 'tutor_course_price', '' ) );
		$price           = ( '' !== $price_raw ) ? max( 0.0, (float) $price_raw ) : 0.0;
		$sale_raw        = trim( self::scalar_meta( $meta, 'tutor_course_sale_price', '' ) );
		$sale_price      = ( '' !== $sale_raw ) ? max( 0.0, (float) $sale_raw ) : null;

		if ( $is_public ) {
			$access_mode = 'open';
		} elseif ( 'paid' === $price_type && $price > 0 ) {
			$access_mode = 'paid';
		} else {
			$access_mode = 'free_enroll';
		}

		$level_map = array(
			'beginner'     => 'beginner',
			'intermediate' => 'intermediate',
			'expert'       => 'expert',
			'advanced'     => 'expert',
			'all_levels'   => 'all',
		);
		$raw_level = strtolower( trim( self::scalar_meta( $meta, '_tutor_course_level', 'all' ) ) );
		$level     = $level_map[ $raw_level ] ?? 'all';

		$drip_enabled = ! empty( $course_settings['enable_content_drip'] ) ? 1 : 0;
		$drip_map     = array(
			'unlock_by_date'              => 'unlock_by_date',
			'specific_days'               => 'specific_days',
			'unlock_sequentially'         => 'unlock_sequentially',
			'after_finishing_prerequisites' => 'after_finishing_prerequisites',
		);
		$raw_drip     = (string) ( $course_settings['content_drip_type'] ?? '' );
		$drip_type    = ( $drip_enabled && isset( $drip_map[ $raw_drip ] ) ) ? $drip_map[ $raw_drip ] : 'none';
		if ( 'none' === $drip_type ) {
			$drip_enabled = 0;
		}

		$category_name = '';
		if ( ! empty( $tax['categories'] ) && is_array( $tax['categories'] ) ) {
			$first_cat     = reset( $tax['categories'] );
			$category_name = sanitize_text_field( (string) ( $first_cat['name'] ?? '' ) );
		}

		$tag_names = array();
		if ( ! empty( $tax['tags'] ) && is_array( $tax['tags'] ) ) {
			foreach ( $tax['tags'] as $tg ) {
				if ( ! empty( $tg['name'] ) ) {
					$tag_names[] = sanitize_text_field( (string) $tg['name'] );
				}
			}
		}

		$raw_status = (string) ( $course_node['post_status'] ?? 'publish' );
		$status_map = array(
			'publish' => 'published',
			'draft'   => 'draft',
			'pending' => 'draft',
			'private' => 'draft',
			'future'  => 'scheduled',
		);
		$status     = $status_map[ $raw_status ] ?? 'draft';

		$raw_desc = (string) ( $course_node['post_content'] ?? '' );
		if ( $download_media && '' !== $raw_desc ) {
			$rewritten = self::localize_html_images( $raw_desc, $base_dir, $media_count );
			$raw_desc  = $rewritten;
		}

		$subtitle = trim( sanitize_text_field( (string) ( $course_node['post_excerpt'] ?? '' ) ) );
		if ( '' === $subtitle && '' !== $raw_desc ) {
			$subtitle = wp_trim_words( wp_strip_all_tags( $raw_desc ), 24, '…' );
		}

		$intro_video = self::parse_tutor_video( self::decode_maybe_array( $meta['_video'] ?? array() ) );
		$duration    = self::decode_maybe_array( $meta['_course_duration'] ?? array() );

		$settings_extra = array(
			'tutor_source_id'     => (int) ( $course_node['ID'] ?? 0 ),
			'intro_video'         => $intro_video,
			'course_duration'     => $duration,
			'benefits'            => sanitize_textarea_field( self::scalar_meta( $meta, '_tutor_course_benefits' ) ),
			'requirements'        => sanitize_textarea_field( self::scalar_meta( $meta, '_tutor_course_requirements' ) ),
			'target_audience'     => sanitize_textarea_field( self::scalar_meta( $meta, '_tutor_course_target_audience' ) ),
			'material_includes'   => sanitize_textarea_field( self::scalar_meta( $meta, '_tutor_course_material_includes' ) ),
			'tags'                => $tag_names,
			'enable_qa'           => strtolower( trim( self::scalar_meta( $meta, '_tutor_enable_qa', 'no' ) ) ) === 'yes',
			'tutor_raw_settings'  => $course_settings,
		);

		$course_data = array(
			'area_id'               => $area_id,
			'title'                 => $title,
			'subtitle'              => $subtitle ?: null,
			'description'           => $raw_desc,
			'thumbnail_id'          => $thumbnail_id,
			'cover_url'             => $cover_url,
			'level'                 => $level,
			'language'              => 'es',
			'category_name'         => $category_name ?: null,
			'access_mode'           => $access_mode,
			'price'                 => $price,
			'sale_price'            => $sale_price,
			'currency'              => sanitize_text_field( (string) get_option( 'aura_academy_default_currency', get_option( 'aura_currency', 'USD' ) ) ) ?: 'USD',
			'capacity'              => max( 0, (int) ( $course_settings['maximum_students'] ?? 0 ) ),
			'completion_mode'       => 'flexible',
			'autocomplete'          => 1,
			'drip_enabled'          => $drip_enabled,
			'drip_type'             => $drip_type,
			'status'                => $status,
			'primary_instructor_id' => $instructor_id,
			'settings'              => $settings_extra,
		);

		$action = 'created';
		if ( $existing_course && 'update' === $on_conflict ) {
			$course_id = (int) $existing_course->id;
			$upd       = Aura_Academy_Courses::update( $course_id, $course_data );
			if ( is_wp_error( $upd ) ) {
				return $upd;
			}
			// Reemplazar currículum previo para mantener orden exacto de secciones y lecciones sin duplicados.
			self::purge_course_curriculum( $course_id );
			$action = 'updated';
		} else {
			$course_data['slug'] = $slug;
			$res_id              = Aura_Academy_Courses::create( $course_data );
			if ( is_wp_error( $res_id ) ) {
				return $res_id;
			}
			$course_id = (int) $res_id;
		}

		// 3. Importar Secciones (`contents`) y Lecciones / Quizzes / Tareas (`children`).
		$contents = is_array( $course_node['contents'] ?? null ) ? $course_node['contents'] : array();
		usort( $contents, static function ( $a, $b ) {
			$oa = (int) ( $a['menu_order'] ?? 0 );
			$ob = (int) ( $b['menu_order'] ?? 0 );
			return $oa !== $ob ? ( $oa <=> $ob ) : ( (int) ( $a['ID'] ?? 0 ) <=> (int) ( $b['ID'] ?? 0 ) );
		} );

		$sections_count  = 0;
		$lessons_count   = 0;
		$quizzes_count   = 0;
		$questions_count = 0;
		$lesson_id_map   = array();

		foreach ( $contents as $s_idx => $topic ) {
			$sec_title = sanitize_text_field( (string) ( $topic['post_title'] ?? '' ) );
			if ( '' === trim( $sec_title ) ) {
				continue;
			}

			$topic_meta = is_array( $topic['meta'] ?? null ) ? $topic['meta'] : array();
			$topic_drip = self::normalize_drip_settings( self::decode_maybe_array( $topic_meta['_content_drip_settings'] ?? array() ) );

			$section_id = Aura_Academy_Courses::create_section( $course_id, array(
				'title'         => $sec_title,
				'summary'       => sanitize_textarea_field( (string) ( $topic['post_content'] ?? $topic['post_excerpt'] ?? '' ) ),
				'sort_order'    => $s_idx + 1,
				'drip_settings' => $topic_drip,
			) );

			if ( is_wp_error( $section_id ) ) {
				$warnings[] = $section_id->get_error_message();
				continue;
			}

			$sections_count++;

			$children = is_array( $topic['children'] ?? null ) ? $topic['children'] : array();
			usort( $children, static function ( $a, $b ) {
				$oa = (int) ( $a['menu_order'] ?? 0 );
				$ob = (int) ( $b['menu_order'] ?? 0 );
				return $oa !== $ob ? ( $oa <=> $ob ) : ( (int) ( $a['ID'] ?? 0 ) <=> (int) ( $b['ID'] ?? 0 ) );
			} );

			foreach ( $children as $l_idx => $child ) {
				$ch_title = sanitize_text_field( (string) ( $child['post_title'] ?? '' ) );
				if ( '' === trim( $ch_title ) ) {
					continue;
				}

				$ch_type  = (string) ( $child['post_type'] ?? 'lesson' );
				$ch_meta  = is_array( $child['meta'] ?? null ) ? $child['meta'] : array();
				$ch_html  = (string) ( $child['post_content'] ?? '' );
				$vid_info = self::parse_tutor_video( self::decode_maybe_array( $ch_meta['_video'] ?? array() ) );

				if ( $download_media && '' !== $ch_html ) {
					$ch_html = self::localize_html_images( $ch_html, $base_dir, $media_count );
				}

				// Adjuntos de lección/tarea.
				$attachments = self::extract_child_attachments( $child, $base_dir, $download_media, $media_count );

				if ( 'tutor_quiz' === $ch_type ) {
					$item_type = 'quiz';
				} elseif ( 'tutor_assignments' === $ch_type ) {
					$item_type = 'assignment';
				} elseif ( ! empty( $vid_info['url'] ) ) {
					$item_type = 'video';
				} else {
					$item_type = 'lesson';
				}

				$lesson_drip   = self::normalize_drip_settings( self::decode_maybe_array( $ch_meta['_content_drip_settings'] ?? array() ) );
				$preview_raw   = strtolower( trim( self::scalar_meta( $ch_meta, '_is_preview', '0' ) ) );
				$is_preview    = in_array( $preview_raw, array( '1', 'yes', 'true' ), true ) ? 1 : 0;
				$lesson_status = ( 'draft' === ( $child['post_status'] ?? 'publish' ) ) ? 'draft' : 'published';

				$lesson_id = Aura_Academy_Courses::create_lesson( $course_id, (int) $section_id, array(
					'item_type'      => $item_type,
					'title'          => $ch_title,
					'slug'           => sanitize_title( (string) ( $child['post_name'] ?? $ch_title ) ),
					'content_html'   => $ch_html,
					'video_provider' => $vid_info['provider'] ?: 'html5',
					'video_url'      => $vid_info['url'] ?: null,
					'duration_sec'   => (int) ( $vid_info['duration_sec'] ?? 0 ),
					'attachments'    => $attachments,
					'is_preview'     => $is_preview,
					'sort_order'     => $l_idx + 1,
					'drip_settings'  => $lesson_drip,
					'status'         => $lesson_status,
				) );

				if ( is_wp_error( $lesson_id ) ) {
					$warnings[] = $lesson_id->get_error_message();
					continue;
				}

				$lessons_count++;
				if ( ! empty( $child['ID'] ) ) {
					$lesson_id_map[ (int) $child['ID'] ] = (int) $lesson_id;
				}

				// Si es Quiz, configurar ajustes y preguntas/respuestas.
				if ( 'quiz' === $item_type && class_exists( 'Aura_Academy_Quizzes' ) ) {
					$quizzes_count++;
					$questions_count += self::import_tutor_quiz_details( (int) $lesson_id, $course_id, $child );
				}
			}
		}

		$course_obj = Aura_Academy_Courses::get( $course_id, false );

		if ( class_exists( 'Aura_Academy_Audit' ) ) {
			Aura_Academy_Audit::log( 'tutor_course_imported', 'course', $course_id, array(
				'action'         => $action,
				'tutor_id'       => (int) ( $course_node['ID'] ?? 0 ),
				'sections_count' => $sections_count,
				'lessons_count'  => $lessons_count,
				'quizzes_count'  => $quizzes_count,
				'media_count'    => $media_count,
			) );
		}

		return array(
			'course_id'       => $course_id,
			'title'           => $course_obj ? $course_obj->title : $title,
			'slug'            => $course_obj ? $course_obj->slug : $slug,
			'course_url'      => $course_obj ? $course_obj->course_url : Aura_Academy_Frontend::get_course_url( $slug ),
			'classroom_url'   => $course_obj ? $course_obj->classroom_url : Aura_Academy_Frontend::get_classroom_url( $slug ),
			'action'          => $action,
			'thumbnail_id'    => $thumbnail_id,
			'cover_url'       => $course_obj ? $course_obj->cover_url : $cover_url,
			'sections_count'  => $sections_count,
			'lessons_count'   => $lessons_count,
			'quizzes_count'   => $quizzes_count,
			'questions_count' => $questions_count,
			'media_count'     => $media_count,
			'lesson_id_map'   => $lesson_id_map,
			'warnings'        => $warnings,
		);
	}

	/**
	 * Parsea el bloque `_video` de Tutor LMS (incluyendo `[videopress GUID ...]`).
	 *
	 * @return array{provider:string, url:string, duration_sec:int}
	 */
	public static function parse_tutor_video( array $video ): array {
		$source = strtolower( trim( (string) ( $video['source'] ?? '' ) ) );
		$rt     = is_array( $video['runtime'] ?? null ) ? $video['runtime'] : array();
		$dur    = ( max( 0, (int) ( $rt['hours'] ?? 0 ) ) * 3600 )
			+ ( max( 0, (int) ( $rt['minutes'] ?? 0 ) ) * 60 )
			+ max( 0, (int) ( $rt['seconds'] ?? 0 ) );

		$provider = 'html5';
		$url      = '';

		switch ( $source ) {
			case 'youtube':
				$provider = 'youtube';
				$url      = trim( (string) ( $video['source_youtube'] ?? '' ) );
				break;

			case 'vimeo':
				$provider = 'vimeo';
				$url      = trim( (string) ( $video['source_vimeo'] ?? '' ) );
				break;

			case 'html5':
				$provider = 'html5';
				$url      = trim( (string) ( $video['source_html5'] ?? '' ) );
				break;

			case 'external_url':
				$provider = 'external';
				$url      = trim( (string) ( $video['source_external_url'] ?? '' ) );
				break;

			case 'embedded':
				$raw_emb = (string) ( $video['source_embedded'] ?? '' );
				if ( preg_match( '/src=["\']([^"\']+)["\']/i', $raw_emb, $m ) ) {
					$provider = 'external';
					$url      = trim( $m[1] );
				}
				break;

			case 'shortcode':
				$sc = trim( (string) ( $video['source_shortcode'] ?? '' ) );
				if ( preg_match( '/\[(?:videopress|wpvideo)\s+([A-Za-z0-9_-]+)/i', $sc, $m ) ) {
					$provider = 'external';
					$url      = 'https://videopress.com/embed/' . $m[1];
				} elseif ( preg_match( '/(https?:\/\/[^\s"\'\]]+)/i', $sc, $m ) ) {
					$candidate = trim( $m[1] );
					if ( false !== stripos( $candidate, 'youtu' ) ) {
						$provider = 'youtube';
					} elseif ( false !== stripos( $candidate, 'vimeo' ) ) {
						$provider = 'vimeo';
					} else {
						$provider = 'external';
					}
					$url = $candidate;
				}
				break;
		}

		// Fallback por si viene URL directa aunque source sea otro.
		if ( '' === $url ) {
			if ( ! empty( $video['source_youtube'] ) ) {
				$provider = 'youtube';
				$url      = trim( (string) $video['source_youtube'] );
			} elseif ( ! empty( $video['source_vimeo'] ) ) {
				$provider = 'vimeo';
				$url      = trim( (string) $video['source_vimeo'] );
			} elseif ( ! empty( $video['source_html5'] ) ) {
				$provider = 'html5';
				$url      = trim( (string) $video['source_html5'] );
			} elseif ( ! empty( $video['source_external_url'] ) ) {
				$provider = 'external';
				$url      = trim( (string) $video['source_external_url'] );
			}
		}

		return array(
			'provider'     => $provider,
			'url'          => $url ? esc_url_raw( $url ) : '',
			'duration_sec' => $dur,
		);
	}

	/**
	 * Importa opciones de Quiz y banco de preguntas (`question_answers`) desde un nodo Tutor LMS.
	 */
	private static function import_tutor_quiz_details( int $lesson_id, int $course_id, array $child ): int {
		$meta = is_array( $child['meta'] ?? null ) ? $child['meta'] : array();
		$opts = self::decode_maybe_array( $meta['tutor_quiz_option'] ?? array() );

		$time_limit = 0;
		if ( ! empty( $opts['time_limit']['time_value'] ) ) {
			$val  = (int) $opts['time_limit']['time_value'];
			$unit = strtolower( (string) ( $opts['time_limit']['time_type'] ?? 'minutes' ) );
			if ( 'hours' === $unit ) {
				$time_limit = $val * 60;
			} elseif ( 'seconds' === $unit ) {
				$time_limit = max( 1, (int) ceil( $val / 60 ) );
			} else {
				$time_limit = $val;
			}
		}

		$quiz = Aura_Academy_Quizzes::get_quiz_by_lesson( $lesson_id, false );
		if ( ! $quiz ) {
			$qid = Aura_Academy_Quizzes::create_quiz( $lesson_id, $course_id, array(
				'title' => sanitize_text_field( (string) ( $child['post_title'] ?? 'Quiz' ) ),
			) );
			if ( is_wp_error( $qid ) ) {
				return 0;
			}
			$quiz = Aura_Academy_Quizzes::get_quiz( (int) $qid, false );
		}

		if ( ! $quiz ) {
			return 0;
		}

		Aura_Academy_Quizzes::update_quiz( (int) $quiz->id, array(
			'title'                => sanitize_text_field( (string) ( $child['post_title'] ?? $quiz->title ) ),
			'description'          => (string) ( $child['post_content'] ?? '' ),
			'time_limit_min'       => $time_limit,
			'attempts_allowed'     => max( 0, (int) ( $opts['attempts_allowed'] ?? 0 ) ),
			'passing_grade'        => isset( $opts['passing_grade'] ) ? (float) $opts['passing_grade'] : 70.0,
			'randomize_questions'  => ( 'rand' === ( $opts['questions_order'] ?? '' ) ) ? 1 : 0,
			'show_correct_answers' => empty( $opts['hide_quiz_time_display'] ) ? 1 : 1,
		) );

		$qa_list = is_array( $child['question_answers'] ?? null ) ? $child['question_answers'] : array();
		$q_type_map = array(
			'single_choice'       => 'single_choice',
			'multiple_choice'     => 'multiple_choice',
			'true_false'          => 'true_false',
			'fill_in_the_blank'   => 'fill_blank',
			'matching'            => 'matching',
			'image_matching'      => 'matching',
			'ordering'            => 'ordering',
			'short_answer'        => 'short_answer',
			'open_ended'          => 'open_ended',
		);

		$count = 0;
		foreach ( $qa_list as $q_idx => $qa ) {
			$q_row = is_array( $qa['question'] ?? null ) ? $qa['question'] : $qa;
			$q_title = trim( wp_strip_all_tags( (string) ( $q_row['question_title'] ?? '' ) ) );
			if ( '' === $q_title ) {
				continue;
			}

			$raw_type = strtolower( (string) ( $q_row['question_type'] ?? 'single_choice' ) );
			$q_type   = $q_type_map[ $raw_type ] ?? 'single_choice';

			$answers     = array();
			$raw_answers = is_array( $qa['answers'] ?? null ) ? $qa['answers'] : array();
			foreach ( $raw_answers as $a_idx => $ans ) {
				$answers[] = array(
					'answer_title' => sanitize_text_field( (string) ( $ans['answer_title'] ?? '' ) ),
					'answer_match' => isset( $ans['answer_two_gap_match'] ) ? sanitize_text_field( (string) $ans['answer_two_gap_match'] ) : null,
					'is_correct'   => ! empty( $ans['is_correct'] ) ? 1 : 0,
					'sort_order'   => isset( $ans['answer_order'] ) ? (int) $ans['answer_order'] : ( $a_idx + 1 ),
				);
			}

			$saved = Aura_Academy_Quizzes::save_question( (int) $quiz->id, array(
				'question_type'        => $q_type,
				'question_title'       => $q_title,
				'question_description' => (string) ( $q_row['question_description'] ?? '' ),
				'points'               => isset( $q_row['question_mark'] ) ? max( 0.5, (float) $q_row['question_mark'] ) : 1.0,
				'sort_order'           => $q_idx + 1,
				'answers'              => $answers,
			) );

			if ( ! is_wp_error( $saved ) ) {
				$count++;
			}
		}

		return $count;
	}

	/**
	 * Descarga o vincula una imagen/recurso a la Biblioteca de Medios de WordPress sin rutas rotas.
	 *
	 * @return int|WP_Error Attachment ID o error.
	 */
	private static function sideload_media_asset( string $url_or_path, string $base_dir = '', string $title = '' ) {
		global $wpdb;

		$clean_url = esc_url_raw( $url_or_path );

		// Reutilizar attachment si ya fue importado previamente desde la misma URL origen.
		if ( '' !== $clean_url ) {
			$existing_att = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT post_id FROM `{$wpdb->postmeta}` WHERE meta_key = '_aura_tutor_source_url' AND meta_value = %s LIMIT 1",
				$clean_url
			) );
			if ( $existing_att > 0 && get_post( $existing_att ) && file_exists( (string) get_attached_file( $existing_att ) ) ) {
				return $existing_att;
			}
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$filename = basename( (string) wp_parse_url( $url_or_path, PHP_URL_PATH ) ) ?: ( 'academy-media-' . time() . '.png' );
		$tmp_file = '';
		$is_local = false;

		// 1. Buscar copia local dentro del paquete si existe.
		if ( '' !== $base_dir ) {
			$candidates = array(
				$base_dir . '/' . ltrim( $url_or_path, '/\\' ),
				$base_dir . '/media/' . $filename,
				dirname( $base_dir ) . '/media/' . $filename,
			);
			foreach ( $candidates as $cand ) {
				if ( file_exists( $cand ) && is_file( $cand ) ) {
					$tmp_file = wp_tempnam( $filename );
					@copy( $cand, $tmp_file );
					$is_local = true;
					break;
				}
			}
		}

		// 2. Si no existe localmente, descargar desde URL HTTP/HTTPS.
		if ( ! $is_local && '' !== $clean_url ) {
			$resp = wp_remote_get( $clean_url, array( 'timeout' => 20 ) );
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			$code = wp_remote_retrieve_response_code( $resp );
			$body = wp_remote_retrieve_body( $resp );
			if ( $code < 200 || $code >= 300 || '' === $body ) {
				return new WP_Error( 'http_download_failed', sprintf( 'HTTP %d al descargar recurso.', $code ) );
			}
			$tmp_file = wp_tempnam( $filename );
			file_put_contents( $tmp_file, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		if ( '' === $tmp_file || ! file_exists( $tmp_file ) || filesize( $tmp_file ) <= 0 ) {
			if ( $tmp_file && file_exists( $tmp_file ) ) {
				@unlink( $tmp_file );
			}
			return new WP_Error( 'empty_media', __( 'No se pudo obtener el archivo multimedia.', 'aura-suite' ) );
		}

		$file_array = array(
			'name'     => sanitize_file_name( $filename ),
			'tmp_name' => $tmp_file,
		);

		$att_id = media_handle_sideload( $file_array, 0, $title );
		if ( is_wp_error( $att_id ) ) {
			@unlink( $tmp_file );
			return $att_id;
		}

		if ( '' !== $clean_url ) {
			update_post_meta( (int) $att_id, '_aura_tutor_source_url', $clean_url );
		}

		return (int) $att_id;
	}

	/**
	 * Reescribe URLs de imágenes `<img src="...">` en HTML hacia la Biblioteca de Medios local.
	 */
	private static function localize_html_images( string $html, string $base_dir, int &$media_count ): string {
		if ( ! preg_match_all( '/<img[^>]+src=["\'](https?:\/\/[^"\']+)["\']/i', $html, $matches ) ) {
			return $html;
		}

		foreach ( array_unique( $matches[1] ) as $img_url ) {
			$att_id = self::sideload_media_asset( $img_url, $base_dir );
			if ( ! is_wp_error( $att_id ) && $att_id > 0 ) {
				$local_url = wp_get_attachment_url( $att_id );
				if ( $local_url ) {
					$html = str_replace( $img_url, $local_url, $html );
					$media_count++;
				}
			}
		}

		return $html;
	}

	/**
	 * Extrae y localiza adjuntos de una lección o tarea de Tutor LMS.
	 */
	private static function extract_child_attachments( array $child, string $base_dir, bool $download_media, int &$media_count ): array {
		$urls = array();
		foreach ( (array) ( $child['attachment_links'] ?? array() ) as $att ) {
			if ( is_string( $att ) && '' !== trim( $att ) ) {
				$urls[] = trim( $att );
			} elseif ( is_array( $att ) && ! empty( $att['url'] ) ) {
				$urls[] = trim( (string) $att['url'] );
			}
		}

		$out = array();
		foreach ( array_unique( $urls ) as $u ) {
			if ( $download_media ) {
				$att_id = self::sideload_media_asset( $u, $base_dir );
				if ( ! is_wp_error( $att_id ) && $att_id > 0 ) {
					$local = wp_get_attachment_url( $att_id );
					if ( $local ) {
						$out[] = array( 'name' => basename( $local ), 'url' => $local );
						$media_count++;
						continue;
					}
				}
			}
			$out[] = array( 'name' => basename( (string) wp_parse_url( $u, PHP_URL_PATH ) ) ?: 'recurso', 'url' => esc_url_raw( $u ) );
		}

		return $out;
	}

	/**
	 * Importación opcional de matrículas y progreso desde `enrollments.json`.
	 */
	private static function import_enrollments_file( int $course_id, string $file_path, array $lesson_id_map ): int {
		$raw = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$dec = json_decode( (string) $raw, true );
		if ( ! is_array( $dec ) ) {
			return 0;
		}

		$list = $dec['data'][0]['data']['enrollments'] ?? array();
		if ( ! is_array( $list ) ) {
			return 0;
		}

		$count = 0;
		foreach ( $list as $item ) {
			$stu   = $item['student']['data'] ?? array();
			$email = sanitize_email( (string) ( $stu['user_email'] ?? '' ) );
			if ( ! is_email( $email ) ) {
				continue;
			}

			$user = get_user_by( 'email', $email );
			if ( ! $user ) {
				$login = sanitize_user( (string) ( $stu['user_login'] ?? strstr( $email, '@', true ) ), true );
				if ( '' === $login ) {
					$login = 'alumno_' . wp_rand( 1000, 9999 );
				}
				$base_login = $login;
				$n          = 2;
				while ( username_exists( $login ) ) {
					$login = $base_login . $n++;
				}
				$uid = wp_insert_user( array(
					'user_login'   => $login,
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 16 ),
					'display_name' => sanitize_text_field( (string) ( $stu['display_name'] ?? $login ) ),
					'role'         => 'subscriber',
				) );
				if ( is_wp_error( $uid ) ) {
					continue;
				}
			} else {
				$uid = (int) $user->ID;
			}

			$enr_id = Aura_Academy_Enrollments::enroll( $course_id, $uid, array(
				'source'         => 'manual',
				'status'         => 'active',
				'check_capacity' => false,
			) );
			if ( is_wp_error( $enr_id ) ) {
				continue;
			}
			$count++;

			$smeta = is_array( $item['student_meta'] ?? null ) ? $item['student_meta'] : array();
			foreach ( $smeta as $mkey => $mvals ) {
				if ( 0 === strpos( (string) $mkey, '_tutor_completed_lesson_id_' ) ) {
					$old_lid = (int) str_replace( '_tutor_completed_lesson_id_', '', (string) $mkey );
					if ( ! empty( $lesson_id_map[ $old_lid ] ) ) {
						Aura_Academy_Progress::mark_lesson_completed( (int) $enr_id, (int) $lesson_id_map[ $old_lid ], $uid );
					}
				}
			}
		}

		return $count;
	}

	/**
	 * Descubre archivos JSON de cursos dentro de un paquete Tutor LMS.
	 *
	 * @return string[]
	 */
	private static function discover_course_json_files( string $dir ): array {
		$found = array();
		$courses_dir = $dir . '/courses';

		if ( is_dir( $courses_dir ) ) {
			foreach ( glob( $courses_dir . '/*', GLOB_ONLYDIR ) ?: array() as $sub ) {
				$id_name = basename( $sub );
				$main    = $sub . '/' . $id_name . '.json';
				if ( file_exists( $main ) ) {
					$found[] = $main;
					continue;
				}
				foreach ( glob( $sub . '/*.json' ) ?: array() as $jf ) {
					$bn = basename( $jf );
					if ( ! in_array( $bn, array( 'enrollments.json', 'orders.json', 'progress.json', 'reviews.json' ), true ) ) {
						$found[] = $jf;
					}
				}
			}
		}

		if ( empty( $found ) ) {
			foreach ( glob( $dir . '/*.json' ) ?: array() as $jf ) {
				$bn = basename( $jf );
				if ( ! in_array( $bn, array( 'settings.json', 'enrollments.json', 'orders.json', 'progress.json', 'reviews.json' ), true ) ) {
					$found[] = $jf;
				}
			}
		}

		return $found;
	}

	/**
	 * Extrae el nodo asociativo del curso desde JSON schema 2.0.0 o raíz directa.
	 */
	private static function extract_course_node( array $decoded ): ?array {
		if ( isset( $decoded['data'][0]['data']['course'] ) && is_array( $decoded['data'][0]['data']['course'] ) ) {
			return $decoded['data'][0]['data']['course'];
		}
		if ( isset( $decoded['course'] ) && is_array( $decoded['course'] ) ) {
			return $decoded['course'];
		}
		if ( isset( $decoded['post_title'] ) && ( 'courses' === ( $decoded['post_type'] ?? 'courses' ) || isset( $decoded['contents'] ) ) ) {
			return $decoded;
		}
		return null;
	}

	private static function purge_course_curriculum( int $course_id ): void {
		global $wpdb;
		$p     = $wpdb->prefix;
		$qids  = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `{$p}aura_academy_quizzes` WHERE course_id = %d", $course_id ) );
		foreach ( $qids as $qid ) {
			$qqids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `{$p}aura_academy_quiz_questions` WHERE quiz_id = %d", $qid ) );
			foreach ( $qqids as $qqid ) {
				$wpdb->delete( $p . 'aura_academy_quiz_answers', array( 'question_id' => $qqid ), array( '%d' ) );
			}
			$wpdb->delete( $p . 'aura_academy_quiz_questions', array( 'quiz_id' => $qid ), array( '%d' ) );
			$wpdb->delete( $p . 'aura_academy_quiz_attempts', array( 'quiz_id' => $qid ), array( '%d' ) );
		}
		$wpdb->delete( $p . 'aura_academy_quizzes', array( 'course_id' => $course_id ), array( '%d' ) );
		$wpdb->delete( $p . 'aura_academy_lessons', array( 'course_id' => $course_id ), array( '%d' ) );
		$wpdb->delete( $p . 'aura_academy_sections', array( 'course_id' => $course_id ), array( '%d' ) );
	}

	private static function normalize_drip_settings( array $raw ): array {
		$out = array();
		if ( ! empty( $raw['unlock_date'] ) ) {
			$out['unlock_date'] = sanitize_text_field( (string) $raw['unlock_date'] );
		}
		$days = $raw['days'] ?? $raw['days_after_enroll'] ?? 0;
		if ( (int) $days > 0 ) {
			$out['days_after_enroll'] = (int) $days;
		}
		return $out;
	}

	private static function unwrap_meta_value( $val ) {
		$depth = 0;
		while ( is_array( $val ) && 1 === count( $val ) && isset( $val[0] ) && array_keys( $val ) === array( 0 ) && $depth < 4 ) {
			$val = $val[0];
			$depth++;
		}
		return $val;
	}

	private static function scalar_meta( array $meta, string $key, string $default = '' ): string {
		if ( ! array_key_exists( $key, $meta ) ) {
			return $default;
		}
		$val = self::unwrap_meta_value( $meta[ $key ] );
		if ( is_array( $val ) ) {
			foreach ( $val as $item ) {
				if ( is_scalar( $item ) ) {
					return (string) $item;
				}
			}
			return $default;
		}
		if ( is_bool( $val ) ) {
			return $val ? '1' : '0';
		}
		return is_scalar( $val ) ? (string) $val : $default;
	}

	private static function decode_maybe_array( $val ): array {
		$val = self::unwrap_meta_value( $val );
		if ( is_array( $val ) ) {
			return $val;
		}
		if ( is_string( $val ) && '' !== trim( $val ) ) {
			$d = json_decode( $val, true );
			if ( is_array( $d ) ) {
				$d = self::unwrap_meta_value( $d );
				return is_array( $d ) ? $d : array();
			}
			$u = maybe_unserialize( $val );
			$u = self::unwrap_meta_value( $u );
			return is_array( $u ) ? $u : array();
		}
		return array();
	}

	private static function delete_dir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $item ) {
			$item->isDir() ? @rmdir( $item->getRealPath() ) : @unlink( $item->getRealPath() );
		}
		@rmdir( $dir );
	}
}
