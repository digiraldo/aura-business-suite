<?php
/**
 * Aura Academy Frontend Controller
 * Shortcodes públicos/privados, rutas limpias (/academia/curso/{slug}/ y /academia/aula/{slug}/),
 * encolado de assets Dual-Theme con filemtime() y utilidades de plantilla.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Frontend {

	/** @var string Modo actual de ruta limpia ('course'|'classroom'|'') */
	private static $route_mode = '';

	/** @var string Slug resuelto desde rewrite rule */
	private static $route_slug = '';

	/** @var bool Controla si ya se encolaron los assets en esta petición */
	private static $assets_enqueued = false;

	/**
	 * Registra shortcodes y hooks de frontend.
	 */
	public static function init(): void {
		add_shortcode( 'aura_academy_catalog',   array( __CLASS__, 'shortcode_catalog' ) );
		add_shortcode( 'aura_academy_course',    array( __CLASS__, 'shortcode_course' ) );
		add_shortcode( 'aura_academy_classroom', array( __CLASS__, 'shortcode_classroom' ) );
		add_shortcode( 'aura_academy_portal',    array( __CLASS__, 'shortcode_portal' ) );

		add_filter( 'request',            array( __CLASS__, 'inject_route_query_vars' ), 5 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'prevent_canonical_redirect' ), 10, 2 );
		add_action( 'template_redirect',  array( __CLASS__, 'handle_route_status' ), 5 );
		add_filter( 'template_include',   array( __CLASS__, 'handle_template_include' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_assets' ), 1000 );
	}

	// ─────────────────────────────────────────────────────────────
	// RUTAS LIMPIAS Y TEMPLATE_INCLUDE
	// ─────────────────────────────────────────────────────────────

	/**
	 * Resuelve modo y slug desde query_vars o directamente desde REQUEST_URI
	 * (evita 404 intermitentes si otro plugin limpia rewrite_rules o en enlaces /index.php/).
	 *
	 * @return array{mode:string,slug:string}
	 */
	public static function resolve_route_target(): array {
		$classroom_qv = function_exists( 'get_query_var' ) ? sanitize_title( (string) get_query_var( 'aura_academy_classroom_slug' ) ) : '';
		if ( '' !== $classroom_qv ) {
			return array( 'mode' => 'classroom', 'slug' => $classroom_qv );
		}

		$course_qv = function_exists( 'get_query_var' ) ? sanitize_title( (string) get_query_var( 'aura_academy_course_slug' ) ) : '';
		if ( '' !== $course_qv ) {
			return array( 'mode' => 'course', 'slug' => $course_qv );
		}

		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return array( 'mode' => '', 'slug' => '' );
		}

		$req_path  = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
		$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$rel_path  = trim( $req_path, '/' );
		if ( '' !== $home_path && 0 === stripos( $rel_path, $home_path . '/' ) ) {
			$rel_path = substr( $rel_path, strlen( $home_path ) + 1 );
		}

		if ( preg_match( '#^(?:index\.php/)?academia/(curso|aula)/([^/]+)/?$#i', $rel_path, $m ) ) {
			$mode = ( 'aula' === strtolower( $m[1] ) ) ? 'classroom' : 'course';
			$slug = sanitize_title( rawurldecode( $m[2] ) );
			if ( '' !== $slug ) {
				return array( 'mode' => $mode, 'slug' => $slug );
			}
		}

		return array( 'mode' => '', 'slug' => '' );
	}

	/**
	 * Inyecta query vars antes de WP_Query cuando REQUEST_URI coincide con una ruta limpia.
	 */
	public static function inject_route_query_vars( array $query_vars ): array {
		if ( ! empty( $query_vars['aura_academy_course_slug'] ) || ! empty( $query_vars['aura_academy_classroom_slug'] ) ) {
			return $query_vars;
		}
		$target = self::resolve_route_target();
		if ( '' === $target['slug'] ) {
			return $query_vars;
		}
		$qv_key = ( 'classroom' === $target['mode'] ) ? 'aura_academy_classroom_slug' : 'aura_academy_course_slug';
		return array( $qv_key => $target['slug'] );
	}

	/**
	 * Evita que redirect_canonical() redirija las rutas virtuales de cursos o aulas.
	 *
	 * @param string|false $redirect_url
	 * @param string       $requested_url
	 * @return string|false
	 */
	public static function prevent_canonical_redirect( $redirect_url, $requested_url ) {
		$target = self::resolve_route_target();
		if ( '' !== $target['slug'] ) {
			return false;
		}
		return $redirect_url;
	}

	/**
	 * Asegura código HTTP correcto en rutas virtuales /academia/curso/{slug}/ y /academia/aula/{slug}/.
	 */
	public static function handle_route_status(): void {
		global $wp_query;

		$target = self::resolve_route_target();
		if ( '' === $target['slug'] ) {
			return;
		}

		$qv_key = ( 'classroom' === $target['mode'] ) ? 'aura_academy_classroom_slug' : 'aura_academy_course_slug';
		if ( '' === (string) get_query_var( $qv_key ) ) {
			set_query_var( $qv_key, $target['slug'] );
		}

		$course = class_exists( 'Aura_Academy_Courses' )
			? Aura_Academy_Courses::get_by_slug( $target['slug'], false )
			: null;

		if ( $course && 'published' !== $course->status && ! Aura_Academy_Roles::user_can_view_course_admin( (int) $course->id ) ) {
			$course = null;
		}

		if ( $wp_query ) {
			$wp_query->is_404  = ( null === $course );
			$wp_query->is_home = false;
			$wp_query->is_page = true;
		}

		status_header( $course ? 200 : 404 );
	}

	/**
	 * Intercepta template_include para las rutas limpias del módulo.
	 */
	public static function handle_template_include( string $template ): string {
		$target = self::resolve_route_target();
		if ( 'classroom' === $target['mode'] && '' !== $target['slug'] ) {
			self::$route_mode = 'classroom';
			self::$route_slug = $target['slug'];
			$file             = AURA_PLUGIN_DIR . 'templates/academy/classroom-player.php';
			if ( file_exists( $file ) ) {
				return $file;
			}
		}

		if ( 'course' === $target['mode'] && '' !== $target['slug'] ) {
			self::$route_mode = 'course';
			self::$route_slug = $target['slug'];
			$file             = AURA_PLUGIN_DIR . 'templates/academy/single-course.php';
			if ( file_exists( $file ) ) {
				return $file;
			}
		}

		return $template;
	}

	public static function get_route_slug(): string {
		return self::$route_slug;
	}

	public static function get_route_mode(): string {
		return self::$route_mode;
	}

	// ─────────────────────────────────────────────────────────────
	// ENCOLADO DE ASSETS FRONTEND + DARK MODE AURA
	// ─────────────────────────────────────────────────────────────

	public static function enqueue_frontend_assets(): void {
		global $post;

		$target = self::resolve_route_target();
		$has_route = ( '' !== $target['slug'] );

		$has_sc       = false;
		$needs_player = $has_route;

		if ( $post && is_a( $post, 'WP_Post' ) ) {
			$has_catalog = has_shortcode( $post->post_content, 'aura_academy_catalog' );
			$has_course  = has_shortcode( $post->post_content, 'aura_academy_course' );
			$has_class   = has_shortcode( $post->post_content, 'aura_academy_classroom' );
			$has_portal  = has_shortcode( $post->post_content, 'aura_academy_portal' )
				|| has_shortcode( $post->post_content, 'aura_portal' )
				|| has_shortcode( $post->post_content, 'aura_student_portal' )
				|| has_shortcode( $post->post_content, 'aura_teacher_portal' );

			$has_sc = ( $has_catalog || $has_course || $has_class || $has_portal );
			if ( $has_course || $has_class ) {
				$needs_player = true;
			}
		}

		if ( ! $has_sc && ! $has_route ) {
			return;
		}

		self::enqueue_assets( $needs_player );
	}

	/**
	 * Encola estilos y scripts de Academia LMS con cache-busting filemtime().
	 */
	public static function enqueue_assets( bool $load_player = false ): void {
		$plugin_dir = defined( 'AURA_PLUGIN_DIR' ) ? AURA_PLUGIN_DIR : dirname( __DIR__, 2 ) . '/';
		$plugin_url = defined( 'AURA_PLUGIN_URL' ) ? AURA_PLUGIN_URL : plugin_dir_url( $plugin_dir . 'aura-business-suite.php' );
		$base_ver   = defined( 'AURA_VERSION' ) ? AURA_VERSION : '1.0.0';

		if ( ! wp_style_is( 'dashicons', 'enqueued' ) ) {
			wp_enqueue_style( 'dashicons' );
		}

		$ds_path = $plugin_dir . 'assets/css/aura-design-system.css';
		$ds_ver  = file_exists( $ds_path ) ? $base_ver . '.' . filemtime( $ds_path ) : $base_ver;
		if ( ! wp_style_is( 'aura-design-system', 'enqueued' ) ) {
			wp_enqueue_style(
				'aura-design-system',
				$plugin_url . 'assets/css/aura-design-system.css',
				array( 'dashicons' ),
				$ds_ver
			);
		}

		if ( class_exists( 'Aura_Page_Manager' ) ) {
			Aura_Page_Manager::enqueue_theme_assets( array( 'dashicons', 'aura-design-system' ) );
		}

		$css_path = $plugin_dir . 'modules/academy/assets/css/academy-frontend.css';
		$css_ver  = file_exists( $css_path ) ? $base_ver . '.' . filemtime( $css_path ) : $base_ver;
		$deps     = wp_style_is( 'aura-frontend-dark-mode', 'enqueued' )
			? array( 'dashicons', 'aura-design-system', 'aura-frontend-dark-mode' )
			: array( 'dashicons', 'aura-design-system' );

		wp_enqueue_style(
			'aura-academy-frontend',
			$plugin_url . 'modules/academy/assets/css/academy-frontend.css',
			$deps,
			$css_ver
		);

		$js_path = $plugin_dir . 'modules/academy/assets/js/academy-frontend.js';
		$js_ver  = file_exists( $js_path ) ? $base_ver . '.' . filemtime( $js_path ) : $base_ver;

		wp_enqueue_script(
			'aura-academy-frontend',
			$plugin_url . 'modules/academy/assets/js/academy-frontend.js',
			array( 'jquery' ),
			$js_ver,
			true
		);

		if ( ! self::$assets_enqueued ) {
			self::$assets_enqueued = true;
			$_scheme               = is_ssl() ? 'https' : 'http';
			wp_localize_script( 'aura-academy-frontend', 'auraAcademyFrontend', array(
				'restUrl'       => esc_url_raw( set_url_scheme( rest_url( 'aura/v1/academy' ), $_scheme ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'ajaxUrl'       => esc_url_raw( set_url_scheme( admin_url( 'admin-ajax.php' ), $_scheme ) ),
				'loginNonce'    => wp_create_nonce( 'aura_academy_login_nonce' ),
				'isLoggedIn'    => is_user_logged_in(),
				'currentUserId' => get_current_user_id(),
				'maxUploadMb'   => max( 1, min( 100, (int) get_option( 'aura_academy_max_upload_mb', 10 ) ) ),
				'catalogUrl'    => self::get_catalog_url(),
				'loginUrl'      => self::get_login_url(),
				'strings'       => array(
					'loading'            => __( 'Cargando…', 'aura-suite' ),
					'error'              => __( 'Ocurrió un error al procesar la solicitud.', 'aura-suite' ),
					'noCourses'          => __( 'No se encontraron cursos con los filtros seleccionados.', 'aura-suite' ),
					'free'               => __( 'Gratis', 'aura-suite' ),
					'openAccess'         => __( 'Acceso libre', 'aura-suite' ),
					'approvalRequired'   => __( 'Requiere aprobación', 'aura-suite' ),
					'enrolled'           => __( 'Inscrito', 'aura-suite' ),
					'continueCourse'     => __( 'Ir al Aula', 'aura-suite' ),
					'viewCourse'         => __( 'Ver curso', 'aura-suite' ),
					'enrollSuccess'      => __( '¡Inscripción realizada con éxito!', 'aura-suite' ),
					'orderCreated'       => __( 'Orden de pago creada. Queda pendiente de confirmación administrativa.', 'aura-suite' ),
					'pendingApproval'    => __( 'Solicitud enviada. Queda pendiente de aprobación.', 'aura-suite' ),
					'couponValid'        => __( 'Cupón aplicado correctamente.', 'aura-suite' ),
					'lessonCompleted'    => __( 'Lección completada.', 'aura-suite' ),
					'courseCompleted'    => __( '¡Felicitaciones! Has completado el curso.', 'aura-suite' ),
					'quizSubmitConfirm'  => __( '¿Deseas enviar tus respuestas ahora?', 'aura-suite' ),
					'timeUp'             => __( '¡Tiempo agotado! Enviando respuestas…', 'aura-suite' ),
					'uploadRequired'     => __( 'Debes escribir una respuesta o adjuntar al menos un archivo.', 'aura-suite' ),
					'submissionSaved'    => __( 'Tarea entregada correctamente.', 'aura-suite' ),
					'qnaPosted'          => __( 'Consulta publicada.', 'aura-suite' ),
					'reviewPosted'       => __( 'Reseña enviada correctamente.', 'aura-suite' ),
					'gradeSaved'         => __( 'Evaluación guardada correctamente.', 'aura-suite' ),
					'lockedLesson'       => __( 'Esta lección se encuentra bloqueada por Content Drip.', 'aura-suite' ),
					'preview'            => __( 'Vista previa', 'aura-suite' ),
					'lessons'            => __( 'lecciones', 'aura-suite' ),
					'students'           => __( 'alumnos', 'aura-suite' ),
					'noLessons'          => __( 'Este curso aún no tiene lecciones publicadas.', 'aura-suite' ),
					'noMoreLessons'      => __( 'No hay más lecciones disponibles por ahora.', 'aura-suite' ),
					'prev'               => __( 'Anterior', 'aura-suite' ),
					'next'               => __( 'Siguiente', 'aura-suite' ),
					'allLevels'          => __( 'Todos', 'aura-suite' ),
					'levelBeginner'      => __( 'Básico', 'aura-suite' ),
					'levelIntermediate'  => __( 'Intermedio', 'aura-suite' ),
					'levelAdvanced'      => __( 'Avanzado', 'aura-suite' ),
				),
			) );
		}

		if ( $load_player ) {
			$player_path = $plugin_dir . 'modules/academy/assets/js/academy-player.js';
			$player_ver  = file_exists( $player_path ) ? $base_ver . '.' . filemtime( $player_path ) : $base_ver;
			wp_enqueue_script(
				'aura-academy-player',
				$plugin_url . 'modules/academy/assets/js/academy-player.js',
				array( 'jquery', 'aura-academy-frontend' ),
				$player_ver,
				true
			);
		}
	}

	// ─────────────────────────────────────────────────────────────
	// SHORTCODES
	// ─────────────────────────────────────────────────────────────

	/**
	 * [aura_academy_catalog]
	 */
	public static function shortcode_catalog( $atts = array() ): string {
		self::enqueue_assets( false );

		$atts = shortcode_atts( array(
			'per_page'    => 12,
			'category'    => '',
			'area_id'     => 0,
			'level'       => '',
			'access_mode' => '',
			'title'       => __( 'Catálogo de Cursos', 'aura-suite' ),
		), (array) $atts, 'aura_academy_catalog' );

		$is_standalone = false;
		$catalog_atts  = $atts;

		ob_start();
		include AURA_PLUGIN_DIR . 'templates/academy/archive-courses.php';
		return (string) ob_get_clean();
	}

	/**
	 * [aura_academy_course slug="..."]
	 */
	public static function shortcode_course( $atts = array() ): string {
		self::enqueue_assets( true );

		$atts = shortcode_atts( array(
			'slug' => '',
		), (array) $atts, 'aura_academy_course' );

		$course_slug = sanitize_title( (string) ( $atts['slug'] ?: ( $_GET['curso'] ?? $_GET['course'] ?? get_query_var( 'aura_academy_course_slug' ) ) ) );
		$is_standalone = false;

		ob_start();
		include AURA_PLUGIN_DIR . 'templates/academy/single-course.php';
		return (string) ob_get_clean();
	}

	/**
	 * [aura_academy_classroom slug="..."]
	 */
	public static function shortcode_classroom( $atts = array() ): string {
		self::enqueue_assets( true );

		$atts = shortcode_atts( array(
			'slug' => '',
		), (array) $atts, 'aura_academy_classroom' );

		$classroom_slug = sanitize_title( (string) ( $atts['slug'] ?: ( $_GET['curso'] ?? $_GET['course'] ?? get_query_var( 'aura_academy_classroom_slug' ) ) ) );
		$is_standalone  = false;

		ob_start();
		include AURA_PLUGIN_DIR . 'templates/academy/classroom-player.php';
		return (string) ob_get_clean();
	}

	/**
	 * [aura_academy_portal tab="auto|courses|instructor" embedded="0|1"]
	 */
	public static function shortcode_portal( $atts = array() ): string {
		self::enqueue_assets( false );

		$atts = shortcode_atts( array(
			'tab'      => 'auto',
			'embedded' => '0',
		), (array) $atts, 'aura_academy_portal' );

		$portal_atts = $atts;

		ob_start();
		include AURA_PLUGIN_DIR . 'templates/academy/portal-tab-lms.php';
		return (string) ob_get_clean();
	}

	// ─────────────────────────────────────────────────────────────
	// HELPERS DE URL Y FORMATO PARA PLANTILLAS
	// ─────────────────────────────────────────────────────────────

	public static function get_catalog_url(): string {
		if ( class_exists( 'Aura_Page_Manager' ) ) {
			$pid = Aura_Page_Manager::get_id( 'academy_catalog' );
			if ( $pid > 0 && 'publish' === get_post_status( $pid ) ) {
				return (string) get_permalink( $pid );
			}
		}
		return home_url( '/academia/' );
	}

	public static function get_course_url( string $slug ): string {
		return home_url( '/academia/curso/' . sanitize_title( $slug ) . '/' );
	}

	public static function get_classroom_url( string $slug ): string {
		return home_url( '/academia/aula/' . sanitize_title( $slug ) . '/' );
	}

	public static function get_login_url( string $redirect = '' ): string {
		$url = '';
		if ( class_exists( 'Aura_Page_Manager' ) ) {
			$pid = Aura_Page_Manager::get_id( 'student_login' );
			if ( $pid > 0 && 'publish' === get_post_status( $pid ) ) {
				$url = (string) get_permalink( $pid );
			}
		}
		if ( '' === $url ) {
			return wp_login_url( $redirect ?: home_url( add_query_arg( array() ) ) );
		}
		return $redirect ? add_query_arg( 'redirect_to', rawurlencode( $redirect ), $url ) : $url;
	}

	public static function format_duration( int $seconds ): string {
		if ( $seconds <= 0 ) {
			return '';
		}
		$hours = (int) floor( $seconds / 3600 );
		$mins  = (int) floor( ( $seconds % 3600 ) / 60 );
		$secs  = $seconds % 60;

		if ( $hours > 0 ) {
			return sprintf( '%dh %02dm', $hours, $mins );
		}
		if ( $mins > 0 ) {
			return sprintf( '%d min', $mins );
		}
		return sprintf( '%d s', $secs );
	}

	public static function format_price( float $amount, string $currency = 'USD' ): string {
		if ( $amount <= 0 ) {
			return __( 'Gratis', 'aura-suite' );
		}
		return '$' . number_format( $amount, 2 ) . ' ' . strtoupper( $currency ?: 'USD' );
	}

	public static function get_level_label( string $level ): string {
		$map = array(
			'all'          => __( 'Todos los niveles', 'aura-suite' ),
			'beginner'     => __( 'Básico', 'aura-suite' ),
			'intermediate' => __( 'Intermedio', 'aura-suite' ),
			'advanced'     => __( 'Avanzado', 'aura-suite' ),
		);
		return $map[ $level ] ?? ucfirst( $level );
	}

	public static function get_access_label( string $mode ): string {
		$map = array(
			'open'        => __( 'Acceso libre', 'aura-suite' ),
			'free_enroll' => __( 'Inscripción gratuita', 'aura-suite' ),
			'paid'        => __( 'De pago', 'aura-suite' ),
			'approval'    => __( 'Con aprobación', 'aura-suite' ),
		);
		return $map[ $mode ] ?? ucfirst( $mode );
	}

	/**
	 * Convierte una URL de YouTube/Vimeo en URL embebible segura.
	 */
	public static function get_embed_url( string $provider, string $url ): string {
		if ( '' === trim( $url ) ) {
			return '';
		}
		if ( 'youtube' === $provider || false !== strpos( $url, 'youtube.com' ) || false !== strpos( $url, 'youtu.be' ) ) {
			if ( preg_match( '/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/', $url, $m ) ) {
				return 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?rel=0&modestbranding=1&enablejsapi=1';
			}
		}
		if ( 'vimeo' === $provider || false !== strpos( $url, 'vimeo.com' ) ) {
			if ( preg_match( '/vimeo\.com\/(?:video\/)?(\d+)/', $url, $m ) ) {
				return 'https://player.vimeo.com/video/' . $m[1] . '?dnt=1';
			}
		}
		return esc_url_raw( $url );
	}
}
