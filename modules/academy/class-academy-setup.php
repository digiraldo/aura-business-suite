<?php
/**
 * Aura Academy Setup
 * Crea las tablas normalizadas del módulo Academia LMS y registra las rewrite rules.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Setup {

	const DB_VERSION        = '1.0.1';
	const DB_VERSION_OPTION = 'aura_academy_db_version';
	const REWRITE_OPTION    = 'aura_academy_rewrite_version';

	/**
	 * Engancha el setup en el ciclo de arranque de WordPress.
	 */
	public static function init(): void {
		if ( self::needs_update() ) {
			if ( is_admin() ) {
				add_action( 'admin_init', array( __CLASS__, 'create_tables' ) );
			} else {
				add_action( 'init', array( __CLASS__, 'maybe_upgrade_orders_schema' ), 5 );
			}
		}

		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrite' ), 20 );
	}

	/**
	 * Detecta si el esquema de base de datos necesita actualización.
	 *
	 * @return bool
	 */
	public static function needs_update(): bool {
		return version_compare(
			(string) get_option( self::DB_VERSION_OPTION, '0' ),
			self::DB_VERSION,
			'<'
		);
	}

	/**
	 * Registra las query vars públicas de curso y aula virtual.
	 *
	 * @param  array $vars Query vars actuales.
	 * @return array
	 */
	public static function register_query_vars( array $vars ): array {
		foreach ( array( 'aura_academy_course_slug', 'aura_academy_classroom_slug' ) as $qv ) {
			if ( ! in_array( $qv, $vars, true ) ) {
				$vars[] = $qv;
			}
		}
		return $vars;
	}

	/**
	 * Registra las reglas de reescritura limpias para /academia/curso/{slug}/ y /academia/aula/{slug}/.
	 */
	public static function register_rewrite_rules(): void {
		add_rewrite_rule(
			'^academia/curso/([^/]+)/?$',
			'index.php?aura_academy_course_slug=$matches[1]',
			'top'
		);
		add_rewrite_rule(
			'^academia/aula/([^/]+)/?$',
			'index.php?aura_academy_classroom_slug=$matches[1]',
			'top'
		);
		add_rewrite_rule(
			'^index\.php/academia/curso/([^/]+)/?$',
			'index.php?aura_academy_course_slug=$matches[1]',
			'top'
		);
		add_rewrite_rule(
			'^index\.php/academia/aula/([^/]+)/?$',
			'index.php?aura_academy_classroom_slug=$matches[1]',
			'top'
		);

		add_rewrite_tag( '%aura_academy_course_slug%', '([^/]+)' );
		add_rewrite_tag( '%aura_academy_classroom_slug%', '([^/]+)' );
	}

	/**
	 * Regenera rewrite rules si aún no están registradas en esta versión.
	 */
	public static function maybe_flush_rewrite(): void {
		$rules         = get_option( 'rewrite_rules' );
		$course_regex  = '^academia/curso/([^/]+)/?$';
		$class_regex   = '^academia/aula/([^/]+)/?$';
		$missing_rules = ! is_array( $rules ) || empty( $rules ) || ! isset( $rules[ $course_regex ] ) || ! isset( $rules[ $class_regex ] );

		if ( get_option( self::REWRITE_OPTION, '' ) !== self::DB_VERSION || $missing_rules ) {
			self::register_rewrite_rules();
			flush_rewrite_rules( false );
			update_option( self::REWRITE_OPTION, self::DB_VERSION, false );
		}
	}

	/**
	 * Crea o actualiza todas las tablas normalizadas de Academia LMS mediante dbDelta().
	 */
	public static function create_tables(): void {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$t_courses     = $wpdb->prefix . 'aura_academy_courses';
		$t_instructors = $wpdb->prefix . 'aura_academy_course_instructors';
		$t_prereqs     = $wpdb->prefix . 'aura_academy_prerequisites';
		$t_sections    = $wpdb->prefix . 'aura_academy_sections';
		$t_lessons     = $wpdb->prefix . 'aura_academy_lessons';
		$t_enrollments = $wpdb->prefix . 'aura_academy_enrollments';
		$t_progress    = $wpdb->prefix . 'aura_academy_progress';
		$t_quizzes     = $wpdb->prefix . 'aura_academy_quizzes';
		$t_questions   = $wpdb->prefix . 'aura_academy_quiz_questions';
		$t_answers     = $wpdb->prefix . 'aura_academy_quiz_answers';
		$t_attempts    = $wpdb->prefix . 'aura_academy_quiz_attempts';
		$t_submissions = $wpdb->prefix . 'aura_academy_submissions';
		$t_qna         = $wpdb->prefix . 'aura_academy_qna';
		$t_reviews     = $wpdb->prefix . 'aura_academy_reviews';
		$t_orders      = $wpdb->prefix . 'aura_academy_orders';
		$t_coupons     = $wpdb->prefix . 'aura_academy_coupons';
		$t_audit       = $wpdb->prefix . 'aura_academy_audit';

		$sql_courses = "CREATE TABLE {$t_courses} (
			id                       BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			area_id                  BIGINT(20) UNSIGNED DEFAULT NULL,
			slug                     VARCHAR(200) NOT NULL,
			title                    VARCHAR(255) NOT NULL,
			subtitle                 VARCHAR(300) DEFAULT NULL,
			description              LONGTEXT     DEFAULT NULL,
			thumbnail_id             BIGINT(20) UNSIGNED DEFAULT NULL,
			cover_url                VARCHAR(500) DEFAULT NULL,
			level                    VARCHAR(40)  NOT NULL DEFAULT 'all',
			language                 VARCHAR(20)  NOT NULL DEFAULT 'es',
			category_name            VARCHAR(120) DEFAULT NULL,
			access_mode              ENUM('open','free_enroll','paid','approval') NOT NULL DEFAULT 'free_enroll',
			price                    DECIMAL(12,2) NOT NULL DEFAULT '0.00',
			sale_price               DECIMAL(12,2) DEFAULT NULL,
			currency                 VARCHAR(10)  NOT NULL DEFAULT 'USD',
			capacity                 INT UNSIGNED NOT NULL DEFAULT 0,
			completion_mode          ENUM('strict','flexible') NOT NULL DEFAULT 'flexible',
			autocomplete             TINYINT(1)   NOT NULL DEFAULT 1,
			certificate_template_id  BIGINT(20) UNSIGNED DEFAULT NULL,
			drip_enabled             TINYINT(1)   NOT NULL DEFAULT 0,
			drip_type                ENUM('none','unlock_by_date','specific_days','unlock_sequentially','after_finishing_prerequisites') NOT NULL DEFAULT 'none',
			status                   ENUM('draft','published','scheduled','archived') NOT NULL DEFAULT 'draft',
			scheduled_at             DATETIME     DEFAULT NULL,
			linked_student_course_id BIGINT(20) UNSIGNED DEFAULT NULL,
			linked_cal_program_id    BIGINT(20) UNSIGNED DEFAULT NULL,
			primary_instructor_id    BIGINT(20) UNSIGNED DEFAULT NULL,
			settings_json            LONGTEXT     DEFAULT NULL,
			active                   TINYINT(1)   NOT NULL DEFAULT 1,
			created_at               DATETIME     NOT NULL,
			updated_at               DATETIME     DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_slug (slug),
			KEY idx_area (area_id),
			KEY idx_status (status),
			KEY idx_access (access_mode),
			KEY idx_instructor (primary_instructor_id),
			KEY idx_active (active)
		) {$charset_collate};";

		$sql_instructors = "CREATE TABLE {$t_instructors} (
			course_id        BIGINT(20) UNSIGNED NOT NULL,
			user_id          BIGINT(20) UNSIGNED NOT NULL,
			role             ENUM('lead','co_instructor') NOT NULL DEFAULT 'co_instructor',
			commission_type  ENUM('default','percent','fixed') NOT NULL DEFAULT 'default',
			commission_value DECIMAL(10,2) NOT NULL DEFAULT '0.00',
			assigned_at      DATETIME NOT NULL,
			PRIMARY KEY  (course_id, user_id),
			KEY idx_user (user_id)
		) {$charset_collate};";

		$sql_prereqs = "CREATE TABLE {$t_prereqs} (
			course_id          BIGINT(20) UNSIGNED NOT NULL,
			required_course_id BIGINT(20) UNSIGNED NOT NULL,
			PRIMARY KEY  (course_id, required_course_id),
			KEY idx_required (required_course_id)
		) {$charset_collate};";

		$sql_sections = "CREATE TABLE {$t_sections} (
			id                 BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			course_id          BIGINT(20) UNSIGNED NOT NULL,
			title              VARCHAR(255) NOT NULL,
			summary            TEXT DEFAULT NULL,
			sort_order         INT NOT NULL DEFAULT 0,
			drip_settings_json LONGTEXT DEFAULT NULL,
			created_at         DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_course_order (course_id, sort_order)
		) {$charset_collate};";

		$sql_lessons = "CREATE TABLE {$t_lessons} (
			id                 BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			course_id          BIGINT(20) UNSIGNED NOT NULL,
			section_id         BIGINT(20) UNSIGNED NOT NULL,
			item_type          ENUM('lesson','video','quiz','assignment','live_link') NOT NULL DEFAULT 'lesson',
			title              VARCHAR(255) NOT NULL,
			slug               VARCHAR(200) NOT NULL,
			content_html       LONGTEXT DEFAULT NULL,
			video_provider     ENUM('html5','youtube','vimeo','external') NOT NULL DEFAULT 'html5',
			video_url          VARCHAR(500) DEFAULT NULL,
			duration_sec       INT UNSIGNED NOT NULL DEFAULT 0,
			attachments_json   LONGTEXT DEFAULT NULL,
			is_preview         TINYINT(1) NOT NULL DEFAULT 0,
			sort_order         INT NOT NULL DEFAULT 0,
			drip_settings_json LONGTEXT DEFAULT NULL,
			status             VARCHAR(20) NOT NULL DEFAULT 'published',
			created_at         DATETIME NOT NULL,
			updated_at         DATETIME DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY idx_course (course_id),
			KEY idx_section_order (section_id, sort_order),
			KEY idx_type (item_type),
			KEY idx_slug (slug)
		) {$charset_collate};";

		$sql_enrollments = "CREATE TABLE {$t_enrollments} (
			id             BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			course_id      BIGINT(20) UNSIGNED NOT NULL,
			user_id        BIGINT(20) UNSIGNED NOT NULL,
			student_id     BIGINT(20) UNSIGNED DEFAULT NULL,
			source         ENUM('self','manual','csv','order','bridge') NOT NULL DEFAULT 'self',
			order_id       BIGINT(20) UNSIGNED DEFAULT NULL,
			status         ENUM('pending','active','completed','expired','cancelled') NOT NULL DEFAULT 'active',
			progress_pct   DECIMAL(5,2) NOT NULL DEFAULT '0.00',
			enrolled_at    DATETIME NOT NULL,
			expires_at     DATETIME DEFAULT NULL,
			completed_at   DATETIME DEFAULT NULL,
			certificate_id BIGINT(20) UNSIGNED DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_course_user (course_id, user_id),
			KEY idx_user (user_id),
			KEY idx_student (student_id),
			KEY idx_status (status),
			KEY idx_order (order_id)
		) {$charset_collate};";

		$sql_progress = "CREATE TABLE {$t_progress} (
			enrollment_id     BIGINT(20) UNSIGNED NOT NULL,
			lesson_id         BIGINT(20) UNSIGNED NOT NULL,
			user_id           BIGINT(20) UNSIGNED NOT NULL,
			status            ENUM('in_progress','completed') NOT NULL DEFAULT 'in_progress',
			watch_seconds     INT UNSIGNED NOT NULL DEFAULT 0,
			last_position_sec INT UNSIGNED NOT NULL DEFAULT 0,
			completed_at      DATETIME DEFAULT NULL,
			PRIMARY KEY  (enrollment_id, lesson_id),
			KEY idx_user (user_id),
			KEY idx_lesson (lesson_id)
		) {$charset_collate};";

		$sql_quizzes = "CREATE TABLE {$t_quizzes} (
			id                   BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			lesson_id            BIGINT(20) UNSIGNED NOT NULL,
			course_id            BIGINT(20) UNSIGNED NOT NULL,
			title                VARCHAR(255) NOT NULL,
			description          TEXT DEFAULT NULL,
			time_limit_min       INT UNSIGNED NOT NULL DEFAULT 0,
			attempts_allowed     INT UNSIGNED NOT NULL DEFAULT 0,
			passing_grade        DECIMAL(5,2) NOT NULL DEFAULT '70.00',
			randomize_questions  TINYINT(1) NOT NULL DEFAULT 0,
			show_correct_answers TINYINT(1) NOT NULL DEFAULT 1,
			settings_json        LONGTEXT DEFAULT NULL,
			created_at           DATETIME NOT NULL,
			updated_at           DATETIME DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY idx_lesson (lesson_id),
			KEY idx_course (course_id)
		) {$charset_collate};";

		$sql_questions = "CREATE TABLE {$t_questions} (
			id                   BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			quiz_id              BIGINT(20) UNSIGNED NOT NULL,
			question_type        ENUM('true_false','single_choice','multiple_choice','fill_blank','matching','ordering','open_ended','short_answer') NOT NULL DEFAULT 'single_choice',
			question_title       TEXT NOT NULL,
			question_description TEXT DEFAULT NULL,
			points               DECIMAL(6,2) NOT NULL DEFAULT '1.00',
			is_required          TINYINT(1) NOT NULL DEFAULT 1,
			sort_order           INT NOT NULL DEFAULT 0,
			settings_json        LONGTEXT DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY idx_quiz_order (quiz_id, sort_order)
		) {$charset_collate};";

		$sql_answers = "CREATE TABLE {$t_answers} (
			id           BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			question_id  BIGINT(20) UNSIGNED NOT NULL,
			answer_title TEXT NOT NULL,
			answer_match TEXT DEFAULT NULL,
			is_correct   TINYINT(1) NOT NULL DEFAULT 0,
			sort_order   INT NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY idx_question_order (question_id, sort_order)
		) {$charset_collate};";

		$sql_attempts = "CREATE TABLE {$t_attempts} (
			id            BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			quiz_id       BIGINT(20) UNSIGNED NOT NULL,
			enrollment_id BIGINT(20) UNSIGNED NOT NULL,
			user_id       BIGINT(20) UNSIGNED NOT NULL,
			total_marks   DECIMAL(8,2) NOT NULL DEFAULT '0.00',
			earned_marks  DECIMAL(8,2) NOT NULL DEFAULT '0.00',
			percentage    DECIMAL(5,2) NOT NULL DEFAULT '0.00',
			is_passed     TINYINT(1) NOT NULL DEFAULT 0,
			answers_json  LONGTEXT DEFAULT NULL,
			status        ENUM('in_progress','pending_review','graded') NOT NULL DEFAULT 'in_progress',
			graded_by     BIGINT(20) UNSIGNED DEFAULT NULL,
			feedback      TEXT DEFAULT NULL,
			started_at    DATETIME NOT NULL,
			finished_at   DATETIME DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY idx_quiz_user (quiz_id, user_id),
			KEY idx_enrollment (enrollment_id),
			KEY idx_status (status)
		) {$charset_collate};";

		$sql_submissions = "CREATE TABLE {$t_submissions} (
			id            BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			lesson_id     BIGINT(20) UNSIGNED NOT NULL,
			enrollment_id BIGINT(20) UNSIGNED NOT NULL,
			user_id       BIGINT(20) UNSIGNED NOT NULL,
			content_text  LONGTEXT DEFAULT NULL,
			files_json    LONGTEXT DEFAULT NULL,
			score         DECIMAL(6,2) DEFAULT NULL,
			max_score     DECIMAL(6,2) NOT NULL DEFAULT '100.00',
			feedback      TEXT DEFAULT NULL,
			graded_by     BIGINT(20) UNSIGNED DEFAULT NULL,
			status        ENUM('submitted','passed','failed','retry') NOT NULL DEFAULT 'submitted',
			submitted_at  DATETIME NOT NULL,
			graded_at     DATETIME DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY idx_lesson (lesson_id),
			KEY idx_enrollment (enrollment_id),
			KEY idx_user (user_id),
			KEY idx_status (status)
		) {$charset_collate};";

		$sql_qna = "CREATE TABLE {$t_qna} (
			id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			course_id   BIGINT(20) UNSIGNED NOT NULL,
			lesson_id   BIGINT(20) UNSIGNED DEFAULT NULL,
			parent_id   BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			user_id     BIGINT(20) UNSIGNED NOT NULL,
			message     TEXT NOT NULL,
			is_resolved TINYINT(1) NOT NULL DEFAULT 0,
			created_at  DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_course (course_id),
			KEY idx_lesson (lesson_id),
			KEY idx_parent (parent_id),
			KEY idx_resolved (is_resolved)
		) {$charset_collate};";

		$sql_reviews = "CREATE TABLE {$t_reviews} (
			id         BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			course_id  BIGINT(20) UNSIGNED NOT NULL,
			user_id    BIGINT(20) UNSIGNED NOT NULL,
			rating     TINYINT UNSIGNED NOT NULL DEFAULT 5,
			comment    TEXT DEFAULT NULL,
			status     ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_course_user_review (course_id, user_id),
			KEY idx_course (course_id),
			KEY idx_status (status)
		) {$charset_collate};";

		$sql_orders = "CREATE TABLE {$t_orders} (
			id              BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			course_id       BIGINT(20) UNSIGNED NOT NULL,
			user_id         BIGINT(20) UNSIGNED NOT NULL,
			amount          DECIMAL(12,2) NOT NULL DEFAULT '0.00',
			discount_amount DECIMAL(12,2) NOT NULL DEFAULT '0.00',
			coupon_code     VARCHAR(60) DEFAULT NULL,
			payment_method  VARCHAR(40) NOT NULL DEFAULT 'offline',
			status          ENUM('pending','paid','cancelled','refunded') NOT NULL DEFAULT 'pending',
			reference       VARCHAR(191) DEFAULT NULL,
			notes           TEXT DEFAULT NULL,
			approved_by     BIGINT(20) UNSIGNED DEFAULT NULL,
			created_at      DATETIME NOT NULL,
			paid_at         DATETIME DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY idx_course (course_id),
			KEY idx_user (user_id),
			KEY idx_status (status),
			KEY idx_reference (reference)
		) {$charset_collate};";

		$sql_coupons = "CREATE TABLE {$t_coupons} (
			id             BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			code           VARCHAR(60) NOT NULL,
			discount_type  ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
			discount_value DECIMAL(10,2) NOT NULL DEFAULT '0.00',
			course_id      BIGINT(20) UNSIGNED DEFAULT NULL,
			max_uses       INT UNSIGNED NOT NULL DEFAULT 0,
			used_count     INT UNSIGNED NOT NULL DEFAULT 0,
			expires_at     DATETIME DEFAULT NULL,
			active         TINYINT(1) NOT NULL DEFAULT 1,
			created_at     DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_code (code),
			KEY idx_course (course_id),
			KEY idx_active (active)
		) {$charset_collate};";

		$sql_audit = "CREATE TABLE {$t_audit} (
			id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			operation   VARCHAR(60)  NOT NULL,
			entity_type VARCHAR(30)  DEFAULT NULL,
			entity_id   BIGINT(20) UNSIGNED DEFAULT NULL,
			user_id     BIGINT(20) UNSIGNED DEFAULT NULL,
			ip_address  VARCHAR(45)  DEFAULT NULL,
			user_agent  VARCHAR(300) DEFAULT NULL,
			details     LONGTEXT     DEFAULT NULL,
			created_at  DATETIME     NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_operation (operation),
			KEY idx_entity (entity_type, entity_id),
			KEY idx_user (user_id),
			KEY idx_created (created_at)
		) {$charset_collate};";

		dbDelta( $sql_courses );
		dbDelta( $sql_instructors );
		dbDelta( $sql_prereqs );
		dbDelta( $sql_sections );
		dbDelta( $sql_lessons );
		dbDelta( $sql_enrollments );
		dbDelta( $sql_progress );
		dbDelta( $sql_quizzes );
		dbDelta( $sql_questions );
		dbDelta( $sql_answers );
		dbDelta( $sql_attempts );
		dbDelta( $sql_submissions );
		dbDelta( $sql_qna );
		dbDelta( $sql_reviews );
		dbDelta( $sql_orders );
		dbDelta( $sql_coupons );
		dbDelta( $sql_audit );

		self::maybe_upgrade_orders_schema( false );

		if ( class_exists( 'Aura_Academy_Financial_Bridge' ) && Aura_Academy_Financial_Bridge::is_financial_active() ) {
			Aura_Academy_Financial_Bridge::ensure_academy_enum_supported();
		}

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Migra `wp_aura_academy_orders` de ENUM cerrado a VARCHAR(40) para soportar Stripe
	 * y futuras pasarelas de pago sin pérdida de datos históricos.
	 */
	public static function maybe_upgrade_orders_schema( bool $update_version = true ): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		global $wpdb;
		$table = $wpdb->prefix . 'aura_academy_orders';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}

		$col_pm = $wpdb->get_row( "SHOW COLUMNS FROM `{$table}` LIKE 'payment_method'" );
		if ( $col_pm && isset( $col_pm->Type ) && false !== stripos( (string) $col_pm->Type, 'enum(' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( "ALTER TABLE `{$table}` MODIFY COLUMN `payment_method` VARCHAR(40) NOT NULL DEFAULT 'offline'" );
		}

		$col_ref = $wpdb->get_row( "SHOW COLUMNS FROM `{$table}` LIKE 'reference'" );
		if ( $col_ref && isset( $col_ref->Type ) && false === stripos( (string) $col_ref->Type, '191' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( "ALTER TABLE `{$table}` MODIFY COLUMN `reference` VARCHAR(191) DEFAULT NULL" );
		}

		$idx_ref = $wpdb->get_row( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'idx_reference'" );
		if ( ! $idx_ref ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( "ALTER TABLE `{$table}` ADD KEY `idx_reference` (`reference`)" );
		}

		if ( $update_version && version_compare( (string) get_option( self::DB_VERSION_OPTION, '0' ), self::DB_VERSION, '<' ) ) {
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
		}
	}
}
