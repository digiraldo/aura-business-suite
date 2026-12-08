<?php
/**
 * Aura Academy Assignments Manager
 * Entregas de tareas con subida prioritaria a Google Drive (Aura_Drive_Manager),
 * respaldo local protegido (.htaccess Deny from all + index.php),
 * proxy AJAX autenticado para descarga/previsualización y evaluación docente.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Assignments {

	const TABLE         = 'aura_academy_submissions';
	const MAX_FILE_SIZE = 20971520; // 20 MB
	const STATUSES      = array( 'submitted', 'passed', 'failed', 'retry' );

	/**
	 * Inicializa el proxy AJAX autenticado para descargar/ver archivos de entregas.
	 */
	public static function init(): void {
		add_action( 'wp_ajax_aura_academy_submission_file', array( __CLASS__, 'ajax_serve_file' ) );
	}

	/**
	 * Tipos MIME permitidos para entregas de tareas.
	 *
	 * @return array<string,string>
	 */
	public static function get_allowed_mimes(): array {
		return array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
			'gif'          => 'image/gif',
			'pdf'          => 'application/pdf',
			'doc'          => 'application/msword',
			'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xls'          => 'application/vnd.ms-excel',
			'xlsx'         => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'ppt'          => 'application/vnd.ms-powerpoint',
			'pptx'         => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			'csv'          => 'text/csv',
			'txt'          => 'text/plain',
			'zip'          => 'application/zip',
			'mp3'          => 'audio/mpeg',
			'mp4'          => 'video/mp4',
		);
	}

	public static function get_max_file_size(): int {
		$mb = max( 1, min( 100, (int) get_option( 'aura_academy_max_upload_mb', 10 ) ) );
		return $mb * 1048576;
	}

	public static function is_drive_enabled(): bool {
		return (bool) get_option( 'aura_academy_use_google_drive', true );
	}

	public static function get_drive_folder_name(): string {
		$name = sanitize_text_field( (string) get_option( 'aura_academy_drive_folder_name', 'Academia_LMS' ) );
		return '' !== trim( $name ) ? trim( $name ) : 'Academia_LMS';
	}

	public static function is_drive_ready(): bool {
		if ( ! self::is_drive_enabled() || ! class_exists( 'Aura_Drive_Manager' ) ) {
			return false;
		}
		$drive = new Aura_Drive_Manager();
		return $drive->is_ready();
	}

	/**
	 * Garantiza directorio local protegido para entregas (fallback cuando Drive no está listo).
	 */
	public static function ensure_protected_local_dir( int $course_id, int $lesson_id ): string {
		$upload_dir = wp_upload_dir();
		$base_dir   = trailingslashit( $upload_dir['basedir'] ) . 'aura/academy-submissions';
		$course_dir = $base_dir . '/' . $course_id;
		$lesson_dir = $course_dir . '/' . $lesson_id;

		wp_mkdir_p( $lesson_dir );

		foreach ( array( $base_dir, $course_dir, $lesson_dir ) as $dir ) {
			$htaccess = $dir . '/.htaccess';
			if ( ! file_exists( $htaccess ) ) {
				@file_put_contents( $htaccess, "Options -Indexes\nDeny from all\n" );
			}
			$index_php = $dir . '/index.php';
			if ( ! file_exists( $index_php ) ) {
				@file_put_contents( $index_php, "<?php\n// Silence is golden.\n" );
			}
		}

		return $lesson_dir;
	}

	/**
	 * Registra una entrega de tarea (texto y/o archivos adjuntos).
	 *
	 * @param  int    $lesson_id     ID de la lección tipo assignment.
	 * @param  int    $enrollment_id ID de la matrícula.
	 * @param  int    $user_id       ID del usuario (opcional, usa el de la matrícula si null).
	 * @param  string $content_text  Texto de respuesta.
	 * @param  array  $files         Array normalizado de archivos (uno o varios elementos tipo $_FILES['file']).
	 * @return object|WP_Error
	 */
	public static function submit(
		int    $lesson_id,
		int    $enrollment_id,
		?int   $user_id = null,
		string $content_text = '',
		array  $files = array()
	) {
		global $wpdb;

		$lesson = Aura_Academy_Courses::get_lesson( $lesson_id );
		if ( ! $lesson || 'assignment' !== $lesson->item_type ) {
			return new WP_Error( 'invalid_lesson', __( 'La lección de tarea no existe.', 'aura-suite' ) );
		}

		$enrollment = Aura_Academy_Enrollments::get( $enrollment_id );
		if ( ! $enrollment || (int) $enrollment->course_id !== (int) $lesson->course_id ) {
			return new WP_Error( 'invalid_enrollment', __( 'Matrícula inválida para este curso.', 'aura-suite' ) );
		}

		$uid = $user_id ?: (int) $enrollment->user_id;
		if ( (int) $enrollment->user_id !== $uid ) {
			return new WP_Error( 'forbidden', __( 'La matrícula pertenece a otro estudiante.', 'aura-suite' ) );
		}

		$normalized_files = self::normalize_files_input( $files );
		$clean_text       = wp_kses_post( $content_text );

		if ( '' === trim( wp_strip_all_tags( $clean_text ) ) && empty( $normalized_files ) ) {
			return new WP_Error( 'empty_submission', __( 'Debes incluir un texto o adjuntar al menos un archivo.', 'aura-suite' ) );
		}

		$stored_files  = array();
		$allowed_mimes = self::get_allowed_mimes();

		$max_bytes = self::get_max_file_size();
		foreach ( $normalized_files as $file ) {
			if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) ) {
				return new WP_Error( 'upload_error', __( 'Uno de los archivos no pudo subirse correctamente.', 'aura-suite' ) );
			}

			$file_size = (int) ( $file['size'] ?? 0 );
			if ( $file_size <= 0 || $file_size > $max_bytes ) {
				$max_mb = (int) round( $max_bytes / 1048576 );
				return new WP_Error( 'file_too_large', sprintf( __( 'Cada archivo debe pesar máximo %d MB.', 'aura-suite' ), $max_mb ) );
			}

			$orig_name = sanitize_file_name( (string) ( $file['name'] ?? 'entrega' ) );
			$checked   = wp_check_filetype_and_ext( $file['tmp_name'], $orig_name, $allowed_mimes );
			$ext       = strtolower( (string) ( $checked['ext'] ?: pathinfo( $orig_name, PATHINFO_EXTENSION ) ) );

			$allowed_exts = array( 'jpg', 'jpeg', 'jpe', 'png', 'webp', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'zip', 'mp3', 'mp4' );
			if ( empty( $ext ) || ! in_array( $ext, $allowed_exts, true ) ) {
				return new WP_Error( 'invalid_file_type', __( 'Tipo de archivo no permitido para entregas.', 'aura-suite' ) );
			}

			$mime_type = (string) ( $checked['type'] ?? '' );
			if ( '' === $mime_type ) {
				$mime_type = sanitize_mime_type( (string) ( $file['type'] ?? 'application/octet-stream' ) );
			}

			$stored = self::store_binary(
				(string) $file['tmp_name'],
				$orig_name,
				$mime_type,
				(int) $lesson->course_id,
				$lesson_id,
				$uid
			);

			if ( is_wp_error( $stored ) ) {
				return $stored;
			}

			$stored_files[] = array_merge( $stored, array(
				'original_filename' => $orig_name,
				'mime_type'         => $mime_type,
				'file_size'         => $file_size,
			) );
		}

		$now = current_time( 'mysql' );
		$res = $wpdb->insert(
			$wpdb->prefix . self::TABLE,
			array(
				'lesson_id'     => $lesson_id,
				'enrollment_id' => $enrollment_id,
				'user_id'       => $uid,
				'content_text'  => '' !== $clean_text ? $clean_text : null,
				'files_json'    => ! empty( $stored_files ) ? wp_json_encode( $stored_files, JSON_UNESCAPED_UNICODE ) : null,
				'max_score'     => 100.00,
				'status'        => 'submitted',
				'submitted_at'  => $now,
			)
		);

		if ( false === $res ) {
			return new WP_Error( 'db_error', __( 'No se pudo guardar la entrega.', 'aura-suite' ) );
		}

		$submission_id = (int) $wpdb->insert_id;

		Aura_Academy_Audit::log( 'assignment_submitted', 'submission', $submission_id, array(
			'lesson_id'     => $lesson_id,
			'enrollment_id' => $enrollment_id,
			'files_count'   => count( $stored_files ),
		) );

		do_action( 'aura_academy_assignment_submitted', $submission_id, $lesson_id, $uid );

		return self::get( $submission_id );
	}

	/**
	 * Almacena el archivo binario priorizando Google Drive con fallback local protegido.
	 *
	 * @return array|WP_Error
	 */
	public static function store_binary(
		string $source_path,
		string $orig_name,
		string $mime_type,
		int    $course_id,
		int    $lesson_id,
		int    $user_id
	) {
		if ( ! file_exists( $source_path ) ) {
			return new WP_Error( 'missing_source', __( 'Archivo temporal no encontrado.', 'aura-suite' ) );
		}

		$res = array(
			'storage_driver'     => 'local',
			'drive_file_id'      => '',
			'drive_view_url'     => '',
			'drive_preview_url'  => '',
			'drive_download_url' => '',
			'local_rel_path'     => '',
		);

		if ( self::is_drive_ready() ) {
			$drive      = new Aura_Drive_Manager();
			$folder     = self::get_drive_folder_name();
			$drive_name = 'C' . $course_id . '_L' . $lesson_id . '_U' . $user_id . '_' . sanitize_file_name( $orig_name );

			$drive_up = $drive->upload_file(
				$source_path,
				$drive_name,
				$mime_type,
				$folder,
				current_time( 'Y-m-d' ),
				false
			);

			if ( is_array( $drive_up ) && ! empty( $drive_up['file_id'] ) ) {
				$res['storage_driver']     = 'google_drive';
				$res['drive_file_id']      = (string) $drive_up['file_id'];
				$res['drive_view_url']     = (string) ( $drive_up['view_url'] ?? '' );
				$res['drive_preview_url']  = (string) ( $drive_up['preview_url'] ?? '' );
				$res['drive_download_url'] = (string) ( $drive_up['download_url'] ?? '' );
				return $res;
			}
		}

		$lesson_dir = self::ensure_protected_local_dir( $course_id, $lesson_id );
		$safe_base  = sanitize_file_name( $orig_name ) ?: 'entrega';
		$dest_name  = uniqid( 'sub_' . $user_id . '_' ) . '_' . $safe_base;
		$dest_path  = $lesson_dir . '/' . $dest_name;

		$moved = @move_uploaded_file( $source_path, $dest_path );
		if ( ! $moved ) {
			$moved = @copy( $source_path, $dest_path );
		}
		if ( ! $moved || ! file_exists( $dest_path ) ) {
			return new WP_Error( 'local_save_failed', __( 'No se pudo almacenar el archivo de entrega.', 'aura-suite' ) );
		}

		$res['local_rel_path'] = 'aura/academy-submissions/' . $course_id . '/' . $lesson_id . '/' . $dest_name;
		return $res;
	}

	/**
	 * Evalúa una entrega de tarea (docente) y marca la lección completada si es aprobada.
	 *
	 * @return object|WP_Error
	 */
	public static function grade(
		int    $submission_id,
		float  $score,
		float  $max_score = 100.0,
		string $status = 'passed',
		string $feedback = '',
		?int   $grader_id = null
	) {
		global $wpdb;

		$row = self::get( $submission_id );
		if ( ! $row ) {
			return new WP_Error( 'not_found', __( 'Entrega no encontrada.', 'aura-suite' ) );
		}

		if ( ! in_array( $status, array( 'passed', 'failed', 'retry' ), true ) ) {
			$status = 'passed';
		}

		$grader    = $grader_id ?: ( get_current_user_id() ?: null );
		$max_score = max( 1.0, round( $max_score, 2 ) );
		$score     = max( 0.0, min( $max_score, round( $score, 2 ) ) );

		$res = $wpdb->update(
			$wpdb->prefix . self::TABLE,
			array(
				'score'     => $score,
				'max_score' => $max_score,
				'status'    => $status,
				'feedback'  => sanitize_textarea_field( $feedback ) ?: null,
				'graded_by' => $grader,
				'graded_at' => current_time( 'mysql' ),
			),
			array( 'id' => $submission_id )
		);

		if ( false === $res ) {
			return new WP_Error( 'db_error', __( 'No se pudo calificar la entrega.', 'aura-suite' ) );
		}

		if ( 'passed' === $status && class_exists( 'Aura_Academy_Progress' ) ) {
			Aura_Academy_Progress::mark_lesson_completed( (int) $row->enrollment_id, (int) $row->lesson_id, (int) $row->user_id );
		}

		$updated = self::get( $submission_id );

		Aura_Academy_Audit::log( 'assignment_graded', 'submission', $submission_id, array(
			'lesson_id' => (int) $row->lesson_id,
			'status'    => $status,
			'score'     => $score,
			'graded_by' => $grader,
		) );

		do_action( 'aura_academy_assignment_graded', $submission_id, $updated );

		return $updated;
	}

	public static function get( int $submission_id ) {
		global $wpdb;
		$table     = $wpdb->prefix . self::TABLE;
		$t_lessons = $wpdb->prefix . 'aura_academy_lessons';
		$t_courses = $wpdb->prefix . 'aura_academy_courses';

		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT s.*, l.title AS lesson_title, l.course_id, c.title AS course_title,
					u.display_name AS user_name, u.user_email
			 FROM `{$table}` s
			 INNER JOIN `{$t_lessons}` l ON l.id = s.lesson_id
			 INNER JOIN `{$t_courses}` c ON c.id = l.course_id
			 LEFT JOIN `{$wpdb->users}` u ON u.ID = s.user_id
			 WHERE s.id = %d",
			$submission_id
		) );

		return $row ? self::hydrate_submission( $row ) : null;
	}

	public static function get_list( array $filters = array() ): array {
		global $wpdb;
		$table     = $wpdb->prefix . self::TABLE;
		$t_lessons = $wpdb->prefix . 'aura_academy_lessons';
		$t_courses = $wpdb->prefix . 'aura_academy_courses';

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['lesson_id'] ) ) {
			$where[]  = 's.lesson_id = %d';
			$params[] = absint( $filters['lesson_id'] );
		}
		if ( ! empty( $filters['enrollment_id'] ) ) {
			$where[]  = 's.enrollment_id = %d';
			$params[] = absint( $filters['enrollment_id'] );
		}
		if ( ! empty( $filters['user_id'] ) ) {
			$where[]  = 's.user_id = %d';
			$params[] = absint( $filters['user_id'] );
		}
		if ( ! empty( $filters['course_id'] ) ) {
			$where[]  = 'l.course_id = %d';
			$params[] = absint( $filters['course_id'] );
		}
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], self::STATUSES, true ) ) {
			$where[]  = 's.status = %s';
			$params[] = $filters['status'];
		}

		$where_sql = 'WHERE ' . implode( ' AND ', $where );
		$limit     = min( 100, max( 1, (int) ( $filters['limit'] ?? 50 ) ) );
		$params[]  = $limit;

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT s.*, l.title AS lesson_title, l.course_id, c.title AS course_title,
					u.display_name AS user_name, u.user_email
			 FROM `{$table}` s
			 INNER JOIN `{$t_lessons}` l ON l.id = s.lesson_id
			 INNER JOIN `{$t_courses}` c ON c.id = l.course_id
			 LEFT JOIN `{$wpdb->users}` u ON u.ID = s.user_id
			 {$where_sql}
			 ORDER BY s.id DESC
			 LIMIT %d",
			...$params
		) ) ?: array();

		return array_map( array( __CLASS__, 'hydrate_submission' ), $rows );
	}

	public static function get_user_submissions( int $enrollment_id, ?int $lesson_id = null ): array {
		$filters = array( 'enrollment_id' => $enrollment_id );
		if ( $lesson_id ) {
			$filters['lesson_id'] = $lesson_id;
		}
		return self::get_list( $filters );
	}

	/**
	 * Lee bytes de un archivo de entrega (local protegido o descarga privada desde Google Drive).
	 *
	 * @return string|false
	 */
	public static function read_file_bytes( array $file_meta ) {
		if ( ! empty( $file_meta['local_rel_path'] ) ) {
			$upload_dir = wp_upload_dir();
			$local_path = trailingslashit( $upload_dir['basedir'] ) . ltrim( (string) $file_meta['local_rel_path'], '/\\' );
			if ( file_exists( $local_path ) && is_readable( $local_path ) ) {
				$bytes = file_get_contents( $local_path );
				if ( false !== $bytes ) {
					return $bytes;
				}
			}
		}

		if ( ! empty( $file_meta['drive_file_id'] ) && class_exists( 'Aura_Drive_Manager' ) ) {
			$drive = new Aura_Drive_Manager();
			if ( $drive->is_ready() ) {
				$bytes = $drive->download_file_content( (string) $file_meta['drive_file_id'] );
				if ( false !== $bytes && '' !== $bytes ) {
					return $bytes;
				}
			}
		}

		return false;
	}

	/**
	 * Proxy AJAX seguro para previsualizar o descargar archivos de entregas.
	 */
	public static function ajax_serve_file(): void {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Debes iniciar sesión.', 'aura-suite' ), 403 );
		}

		$submission_id = absint( $_GET['submission_id'] ?? 0 );
		$file_index    = absint( $_GET['file_index'] ?? 0 );
		$nonce         = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
		$mode          = sanitize_key( $_GET['mode'] ?? 'inline' );

		if ( ! $submission_id || ! wp_verify_nonce( $nonce, 'aura_academy_sub_file_' . $submission_id ) ) {
			wp_die( esc_html__( 'Enlace expirado o inválido.', 'aura-suite' ), 403 );
		}

		$row = self::get( $submission_id );
		if ( ! $row ) {
			wp_die( esc_html__( 'Entrega no encontrada.', 'aura-suite' ), 404 );
		}

		$uid        = get_current_user_id();
		$can_access = ( (int) $row->user_id === $uid ) || Aura_Academy_Roles::user_can_grade_course( (int) $row->course_id, $uid );
		if ( ! $can_access ) {
			wp_die( esc_html__( 'No tienes permisos para ver este archivo.', 'aura-suite' ), 403 );
		}

		$file_meta = $row->files[ $file_index ] ?? null;
		if ( ! is_array( $file_meta ) ) {
			wp_die( esc_html__( 'Archivo no encontrado.', 'aura-suite' ), 404 );
		}

		$bytes = self::read_file_bytes( $file_meta );
		if ( false === $bytes ) {
			wp_die( esc_html__( 'No se pudo obtener el archivo desde su almacenamiento.', 'aura-suite' ), 404 );
		}

		$mime       = (string) ( $file_meta['mime_type'] ?? 'application/octet-stream' );
		$filename   = sanitize_file_name( (string) ( $file_meta['original_filename'] ?? ( 'entrega-' . $submission_id ) ) );
		$can_inline = ( 0 === strpos( $mime, 'image/' ) || 'application/pdf' === $mime || 'text/plain' === $mime );
		$disp       = ( 'download' === $mode || ! $can_inline ) ? 'attachment' : 'inline';

		if ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . strlen( $bytes ) );
		header( 'Content-Disposition: ' . $disp . '; filename="' . $filename . '"' );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	private static function normalize_files_input( array $files ): array {
		if ( empty( $files ) ) {
			return array();
		}

		// Caso $_FILES['file'] único.
		if ( isset( $files['tmp_name'] ) && is_string( $files['tmp_name'] ) ) {
			return '' !== $files['tmp_name'] ? array( $files ) : array();
		}

		// Caso $_FILES['files'] múltiple estándar de PHP.
		if ( isset( $files['tmp_name'] ) && is_array( $files['tmp_name'] ) ) {
			$out = array();
			foreach ( $files['tmp_name'] as $idx => $tmp ) {
				if ( empty( $tmp ) ) {
					continue;
				}
				$out[] = array(
					'name'     => $files['name'][ $idx ] ?? '',
					'type'     => $files['type'][ $idx ] ?? '',
					'tmp_name' => $tmp,
					'error'    => $files['error'][ $idx ] ?? 0,
					'size'     => $files['size'][ $idx ] ?? 0,
				);
			}
			return $out;
		}

		// Caso lista ya normalizada de archivos.
		$out = array();
		foreach ( $files as $f ) {
			if ( is_array( $f ) && ! empty( $f['tmp_name'] ) ) {
				$out[] = $f;
			}
		}
		return $out;
	}

	private static function hydrate_submission( object $row ): object {
		$row->id            = (int) $row->id;
		$row->lesson_id     = (int) $row->lesson_id;
		$row->enrollment_id = (int) $row->enrollment_id;
		$row->user_id       = (int) $row->user_id;
		$row->course_id     = isset( $row->course_id ) ? (int) $row->course_id : 0;
		$row->score         = ( null !== $row->score && '' !== $row->score ) ? (float) $row->score : null;
		$row->max_score     = (float) $row->max_score;
		$row->graded_by     = $row->graded_by ? (int) $row->graded_by : null;

		$files = ! empty( $row->files_json ) ? ( json_decode( $row->files_json, true ) ?: array() ) : array();
		$nonce = wp_create_nonce( 'aura_academy_sub_file_' . $row->id );

		foreach ( $files as $idx => &$f ) {
			$proxy             = admin_url( 'admin-ajax.php?action=aura_academy_submission_file&submission_id=' . $row->id . '&file_index=' . $idx . '&_wpnonce=' . $nonce );
			$f['preview_url']  = $proxy . '&mode=inline';
			$f['download_url'] = $proxy . '&mode=download';
			$f['size_human']   = size_format( (int) ( $f['file_size'] ?? 0 ) );
		}
		unset( $f );

		$row->files = $files;
		return $row;
	}
}
