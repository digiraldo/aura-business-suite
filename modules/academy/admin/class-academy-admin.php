<?php
/**
 * Aura Academy Admin
 * Registra el menú principal del módulo Academia LMS, sus subpáginas,
 * capabilities virtuales de visibilidad y el encolado estricto de assets.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Aura_Academy_Admin {

	/** Slug del menú principal del módulo Academia LMS */
	const MENU_SLUG = 'aura-academy';

	/**
	 * Inicializar hooks de administración.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_virtual_caps' ), 10, 3 );
	}

	/**
	 * Lista de slugs válidos de páginas administrativas de Academia LMS.
	 *
	 * @return array
	 */
	public static function get_admin_slugs(): array {
		return array(
			'aura-academy',
			'aura-academy-courses',
			'aura-academy-enrollments',
			'aura-academy-instructors',
			'aura-academy-reviews-qna',
			'aura-academy-reports',
			'aura-academy-settings',
		);
	}

	/**
	 * Concede capabilities virtuales de visibilidad de menú cuando el usuario
	 * posee cualquiera de las capabilities operativas del módulo Academia LMS.
	 *
	 * @param array $allcaps Capabilities actuales del usuario.
	 * @param array $caps    Capabilities solicitadas.
	 * @param array $args    Argumentos extra de WordPress.
	 * @return array
	 */
	public static function grant_virtual_caps( array $allcaps, array $caps, array $args ): array {
		if ( in_array( 'aura_academy_access', $caps, true ) && empty( $allcaps['aura_academy_access'] ) ) {
			$admin_caps = array(
				'manage_options',
				'aura_academy_view',
				'aura_academy_manage_courses',
				'aura_academy_manage_students',
				'aura_academy_manage_instructors',
				'aura_academy_grade',
				'aura_academy_reports',
				'aura_academy_settings',
			);
			foreach ( $admin_caps as $cap ) {
				if ( ! empty( $allcaps[ $cap ] ) ) {
					$allcaps['aura_academy_access'] = true;
					break;
				}
			}
		}

		if ( in_array( 'aura_academy_qna_access', $caps, true ) && empty( $allcaps['aura_academy_qna_access'] ) ) {
			$qna_caps = array(
				'manage_options',
				'aura_academy_grade',
				'aura_academy_manage_courses',
				'aura_academy_view',
			);
			foreach ( $qna_caps as $cap ) {
				if ( ! empty( $allcaps[ $cap ] ) ) {
					$allcaps['aura_academy_qna_access'] = true;
					break;
				}
			}
		}

		return $allcaps;
	}

	/**
	 * Registrar menú principal y subpáginas de Academia LMS.
	 */
	public static function register_menus() {
		add_menu_page(
			__( 'Academia LMS — AURA', 'aura-suite' ),
			__( 'Academia LMS', 'aura-suite' ),
			'aura_academy_access',
			self::MENU_SLUG,
			array( __CLASS__, 'page_dashboard' ),
			'dashicons-welcome-learn-more',
			3.7
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Dashboard — Academia LMS', 'aura-suite' ),
			__( 'Dashboard', 'aura-suite' ),
			'aura_academy_access',
			self::MENU_SLUG,
			array( __CLASS__, 'page_dashboard' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Cursos y Currículum', 'aura-suite' ),
			__( 'Cursos y Currículum', 'aura-suite' ),
			'aura_academy_manage_courses',
			'aura-academy-courses',
			array( __CLASS__, 'page_courses' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Alumnos y Matrículas', 'aura-suite' ),
			__( 'Alumnos y Matrículas', 'aura-suite' ),
			'aura_academy_manage_students',
			'aura-academy-enrollments',
			array( __CLASS__, 'page_enrollments' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Instructores', 'aura-suite' ),
			__( 'Instructores', 'aura-suite' ),
			'aura_academy_manage_instructors',
			'aura-academy-instructors',
			array( __CLASS__, 'page_instructors' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Q&A y Reseñas', 'aura-suite' ),
			__( 'Q&A y Reseñas', 'aura-suite' ),
			'aura_academy_qna_access',
			'aura-academy-reviews-qna',
			array( __CLASS__, 'page_reviews_qna' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Reportes — Academia LMS', 'aura-suite' ),
			__( 'Reportes', 'aura-suite' ),
			'aura_academy_reports',
			'aura-academy-reports',
			array( __CLASS__, 'page_reports' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Configuración y Respaldos', 'aura-suite' ),
			__( 'Configuración y Respaldos', 'aura-suite' ),
			'aura_academy_settings',
			'aura-academy-settings',
			array( __CLASS__, 'page_settings' )
		);
	}

	/**
	 * Encolar CSS y JS estrictamente en las pantallas aura-academy*.
	 *
	 * @param string $hook Sufijo de pantalla actual.
	 */
	public static function enqueue_assets( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( ! in_array( $page, self::get_admin_slugs(), true ) ) {
			return;
		}

		$module_url = AURA_PLUGIN_URL . 'modules/academy/';
		$module_dir = AURA_PLUGIN_DIR . 'modules/academy/';
		$version    = defined( 'AURA_VERSION' ) ? AURA_VERSION : '1.0.0';

		// Garantizar Design System y Core UI si aún no están registrados.
		if ( ! wp_style_is( 'aura-design-system', 'registered' ) && file_exists( AURA_PLUGIN_DIR . 'assets/css/aura-design-system.css' ) ) {
			wp_register_style(
				'aura-design-system',
				AURA_PLUGIN_URL . 'assets/css/aura-design-system.css',
				array(),
				$version . '.' . filemtime( AURA_PLUGIN_DIR . 'assets/css/aura-design-system.css' )
			);
		}
		wp_enqueue_style( 'aura-design-system' );

		if ( ! wp_script_is( 'aura-ui-core', 'registered' ) && file_exists( AURA_PLUGIN_DIR . 'assets/js/aura-ui.js' ) ) {
			wp_register_script(
				'aura-ui-core',
				AURA_PLUGIN_URL . 'assets/js/aura-ui.js',
				array( 'jquery' ),
				$version . '.' . filemtime( AURA_PLUGIN_DIR . 'assets/js/aura-ui.js' ),
				true
			);
		}
		wp_enqueue_script( 'aura-ui-core' );

		$css_path = $module_dir . 'assets/css/academy-admin.css';
		$css_ver  = file_exists( $css_path ) ? $version . '.' . filemtime( $css_path ) : $version;

		wp_enqueue_style(
			'aura-academy-admin',
			$module_url . 'assets/css/academy-admin.css',
			array( 'aura-design-system' ),
			$css_ver
		);

		$js_deps = array( 'jquery', 'aura-ui-core', 'wp-i18n' );

		// DataTables 2.x en pantallas con listados tabulares.
		$dt_pages = array(
			'aura-academy',
			'aura-academy-courses',
			'aura-academy-enrollments',
			'aura-academy-instructors',
			'aura-academy-reviews-qna',
			'aura-academy-reports',
		);
		if ( in_array( $page, $dt_pages, true ) ) {
			if ( ! wp_style_is( 'datatables-css', 'registered' ) ) {
				wp_register_style( 'datatables-css', 'https://cdn.datatables.net/2.2.2/css/dataTables.dataTables.min.css', array(), '2.2.2' );
			}
			if ( ! wp_style_is( 'datatables-responsive-css', 'registered' ) ) {
				wp_register_style( 'datatables-responsive-css', 'https://cdn.datatables.net/responsive/3.0.4/css/responsive.dataTables.min.css', array( 'datatables-css' ), '3.0.4' );
			}
			if ( ! wp_script_is( 'datatables-js', 'registered' ) ) {
				wp_register_script( 'datatables-js', 'https://cdn.datatables.net/2.2.2/js/dataTables.min.js', array( 'jquery' ), '2.2.2', true );
			}
			if ( ! wp_script_is( 'datatables-responsive-js', 'registered' ) ) {
				wp_register_script( 'datatables-responsive-js', 'https://cdn.datatables.net/responsive/3.0.4/js/dataTables.responsive.min.js', array( 'datatables-js' ), '3.0.4', true );
			}
			wp_enqueue_style( 'datatables-css' );
			wp_enqueue_style( 'datatables-responsive-css' );
			wp_enqueue_script( 'datatables-js' );
			wp_enqueue_script( 'datatables-responsive-js' );
			$js_deps[] = 'datatables-responsive-js';
		}

		// Chart.js 4.x en Dashboard.
		if ( 'aura-academy' === $page ) {
			if ( ! wp_script_is( 'chartjs', 'registered' ) ) {
				wp_register_script( 'chartjs', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js', array(), '4.4.4', true );
			}
			wp_enqueue_script( 'chartjs' );
			$js_deps[] = 'chartjs';
		}

		// Media Library + SortableJS en Cursos y Currículum.
		if ( 'aura-academy-courses' === $page ) {
			wp_enqueue_media();
			if ( ! wp_script_is( 'sortablejs', 'registered' ) ) {
				wp_register_script( 'sortablejs', 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.3/Sortable.min.js', array(), '1.15.3', true );
			}
			wp_enqueue_script( 'sortablejs' );
			$js_deps[] = 'sortablejs';
		}

		$js_path = $module_dir . 'assets/js/academy-admin.js';
		$js_ver  = file_exists( $js_path ) ? $version . '.' . filemtime( $js_path ) : $version;

		wp_enqueue_script(
			'aura-academy-admin',
			$module_url . 'assets/js/academy-admin.js',
			$js_deps,
			$js_ver,
			true
		);

		wp_localize_script(
			'aura-academy-admin',
			'auraAcademyConfig',
			array(
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'apiBase'  => rest_url( 'aura/v1/academy/' ),
				'restRoot' => rest_url( 'aura/v1/' ),
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'adminUrl' => admin_url( 'admin.php' ),
				'siteUrl'  => get_site_url(),
				'page'     => $page,
				'currency' => sanitize_text_field( (string) get_option( 'aura_academy_default_currency', get_option( 'aura_currency', 'USD' ) ) ),
				'caps'     => array(
					'manageCourses'     => current_user_can( 'aura_academy_manage_courses' ) || current_user_can( 'manage_options' ),
					'manageStudents'    => current_user_can( 'aura_academy_manage_students' ) || current_user_can( 'manage_options' ),
					'manageInstructors' => current_user_can( 'aura_academy_manage_instructors' ) || current_user_can( 'manage_options' ),
					'grade'             => current_user_can( 'aura_academy_grade' ) || current_user_can( 'manage_options' ),
					'reports'           => current_user_can( 'aura_academy_reports' ) || current_user_can( 'manage_options' ),
					'settings'          => current_user_can( 'aura_academy_settings' ) || current_user_can( 'manage_options' ),
				),
				'i18n'     => array(
					'loading'        => __( 'Cargando…', 'aura-suite' ),
					'saveOk'         => __( 'Cambios guardados correctamente.', 'aura-suite' ),
					'errorGeneric'   => __( 'Ocurrió un error al procesar la solicitud.', 'aura-suite' ),
					'confirmDelete'  => __( '¿Seguro que deseas eliminar este elemento? Esta acción no se puede deshacer.', 'aura-suite' ),
					'confirmReset'   => __( '¿Seguro que deseas reiniciar el progreso de esta matrícula a 0%?', 'aura-suite' ),
					'confirmPay'     => __( '¿Confirmas el pago de esta orden offline y la activación de la matrícula?', 'aura-suite' ),
					'noData'         => __( 'No hay registros para mostrar.', 'aura-suite' ),
					'selectMedia'    => __( 'Seleccionar imagen del curso', 'aura-suite' ),
					'useMedia'       => __( 'Usar esta imagen', 'aura-suite' ),
				),
			)
		);
	}

	/**
	 * Renderizar vista Dashboard.
	 */
	public static function page_dashboard() {
		include AURA_PLUGIN_DIR . 'modules/academy/admin/views/page-dashboard.php';
	}

	/**
	 * Renderizar vista Cursos y Currículum.
	 */
	public static function page_courses() {
		include AURA_PLUGIN_DIR . 'modules/academy/admin/views/page-courses.php';
	}

	/**
	 * Renderizar vista Alumnos y Matrículas.
	 */
	public static function page_enrollments() {
		include AURA_PLUGIN_DIR . 'modules/academy/admin/views/page-enrollments.php';
	}

	/**
	 * Renderizar vista Instructores.
	 */
	public static function page_instructors() {
		include AURA_PLUGIN_DIR . 'modules/academy/admin/views/page-instructors.php';
	}

	/**
	 * Renderizar vista Q&A y Reseñas.
	 */
	public static function page_reviews_qna() {
		include AURA_PLUGIN_DIR . 'modules/academy/admin/views/page-reviews-qna.php';
	}

	/**
	 * Renderizar vista Reportes.
	 */
	public static function page_reports() {
		include AURA_PLUGIN_DIR . 'modules/academy/admin/views/page-reports.php';
	}

	/**
	 * Renderizar vista Configuración y Respaldos.
	 */
	public static function page_settings() {
		include AURA_PLUGIN_DIR . 'modules/academy/admin/views/page-settings.php';
	}
}
