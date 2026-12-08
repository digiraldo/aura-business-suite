<?php
/**
 * Plantilla: Catálogo Público de Cursos — Academia LMS
 * Usado por [aura_academy_catalog]
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;

$atts = isset( $catalog_atts ) && is_array( $catalog_atts ) ? $catalog_atts : array();
$per_page      = max( 1, min( 48, absint( $atts['per_page'] ?? 12 ) ) );
$init_cat      = sanitize_text_field( (string) ( $_GET['categoria'] ?? $atts['category'] ?? '' ) );
$init_area     = absint( $_GET['area_id'] ?? $atts['area_id'] ?? 0 );
$init_level    = sanitize_key( (string) ( $_GET['nivel'] ?? $atts['level'] ?? '' ) );
$init_access   = sanitize_key( (string) ( $_GET['acceso'] ?? $atts['access_mode'] ?? '' ) );
$init_search   = sanitize_text_field( (string) ( $_GET['q'] ?? '' ) );
$init_page     = max( 1, absint( $_GET['pag'] ?? 1 ) );
$catalog_title = (string) ( $atts['title'] ?? __( 'Catálogo de Cursos', 'aura-suite' ) );

$initial = Aura_Academy_Courses::get_list( array(
	'public_only'   => true,
	'page'          => $init_page,
	'per_page'      => $per_page,
	'category_name' => $init_cat,
	'area_id'       => $init_area,
	'level'         => $init_level,
	'access_mode'   => $init_access,
	'search'        => $init_search,
) );

$uid            = get_current_user_id();
$categories     = Aura_Academy_Courses::get_categories();
$areas          = array();
$t_areas        = $wpdb->prefix . 'aura_areas';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_areas ) ) === $t_areas ) {
	$areas = $wpdb->get_results( "SELECT id, name, color FROM `{$t_areas}` WHERE status = 'active' ORDER BY name ASC" ) ?: array();
}

$portal_url = '';
if ( class_exists( 'Aura_Page_Manager' ) ) {
	$pid = Aura_Page_Manager::get_id( 'student_portal' );
	if ( $pid > 0 && 'publish' === get_post_status( $pid ) ) {
		$portal_url = (string) get_permalink( $pid );
	}
}
?>
<div class="aura-academy-app aura-portal-wrap" id="aura-academy-catalog" data-per-page="<?php echo esc_attr( $per_page ); ?>">

	<div class="aura-ac-topbar">
		<div>
			<h1 class="aura-ac-title"><?php echo esc_html( $catalog_title ); ?></h1>
			<p class="aura-ac-subtitle"><?php esc_html_e( 'Explora nuestros programas de formación y aprende a tu propio ritmo.', 'aura-suite' ); ?></p>
		</div>
		<div class="aura-ac-topbar-actions">
			<?php if ( $uid > 0 && $portal_url ) : ?>
				<a href="<?php echo esc_url( $portal_url ); ?>" class="aura-ac-btn aura-ac-btn-secondary aura-ac-btn-sm">
					<span class="dashicons dashicons-welcome-learn-more"></span>
					<span><?php esc_html_e( 'Mi Portal', 'aura-suite' ); ?></span>
				</a>
			<?php endif; ?>
			<?php if ( class_exists( 'Aura_Page_Manager' ) ) : ?>
				<?php echo Aura_Page_Manager::render_theme_toggle(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>
		</div>
	</div>

	<!-- Barra de Filtros -->
	<form class="aura-ac-filters-bar" id="aura-ac-catalog-filters" onsubmit="return false;">
		<div class="aura-ac-search-wrap">
			<span class="dashicons dashicons-search"></span>
			<input type="search"
			       id="aura-ac-filter-search"
			       class="aura-ac-input"
			       value="<?php echo esc_attr( $init_search ); ?>"
			       placeholder="<?php esc_attr_e( 'Buscar curso por título o tema…', 'aura-suite' ); ?>" />
		</div>

		<select id="aura-ac-filter-category" class="aura-ac-select" aria-label="<?php esc_attr_e( 'Categoría', 'aura-suite' ); ?>">
			<option value=""><?php esc_html_e( 'Todas las categorías', 'aura-suite' ); ?></option>
			<?php foreach ( $categories as $cat ) : ?>
				<option value="<?php echo esc_attr( $cat->name ); ?>" <?php selected( $init_cat, $cat->name ); ?>>
					<?php echo esc_html( $cat->name . ' (' . (int) $cat->count . ')' ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<select id="aura-ac-filter-area" class="aura-ac-select" aria-label="<?php esc_attr_e( 'Área', 'aura-suite' ); ?>">
			<option value=""><?php esc_html_e( 'Todas las áreas', 'aura-suite' ); ?></option>
			<?php foreach ( $areas as $area ) : ?>
				<option value="<?php echo esc_attr( $area->id ); ?>" <?php selected( $init_area, (int) $area->id ); ?>>
					<?php echo esc_html( $area->name ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<select id="aura-ac-filter-level" class="aura-ac-select" aria-label="<?php esc_attr_e( 'Nivel', 'aura-suite' ); ?>">
			<option value=""><?php esc_html_e( 'Todos los niveles', 'aura-suite' ); ?></option>
			<option value="beginner" <?php selected( $init_level, 'beginner' ); ?>><?php esc_html_e( 'Básico', 'aura-suite' ); ?></option>
			<option value="intermediate" <?php selected( $init_level, 'intermediate' ); ?>><?php esc_html_e( 'Intermedio', 'aura-suite' ); ?></option>
			<option value="advanced" <?php selected( $init_level, 'advanced' ); ?>><?php esc_html_e( 'Avanzado', 'aura-suite' ); ?></option>
		</select>

		<select id="aura-ac-filter-access" class="aura-ac-select" aria-label="<?php esc_attr_e( 'Acceso', 'aura-suite' ); ?>">
			<option value=""><?php esc_html_e( 'Cualquier acceso', 'aura-suite' ); ?></option>
			<option value="open" <?php selected( $init_access, 'open' ); ?>><?php esc_html_e( 'Acceso libre', 'aura-suite' ); ?></option>
			<option value="free_enroll" <?php selected( $init_access, 'free_enroll' ); ?>><?php esc_html_e( 'Inscripción gratuita', 'aura-suite' ); ?></option>
			<option value="paid" <?php selected( $init_access, 'paid' ); ?>><?php esc_html_e( 'De pago', 'aura-suite' ); ?></option>
			<option value="approval" <?php selected( $init_access, 'approval' ); ?>><?php esc_html_e( 'Con aprobación', 'aura-suite' ); ?></option>
		</select>

		<button type="button" id="aura-ac-filter-reset" class="aura-ac-btn aura-ac-btn-ghost aura-ac-btn-sm">
			<span class="dashicons dashicons-image-rotate"></span>
			<span><?php esc_html_e( 'Limpiar', 'aura-suite' ); ?></span>
		</button>
	</form>

	<div class="aura-ac-catalog-meta">
		<span id="aura-ac-catalog-count">
			<?php
			printf(
				/* translators: %d: número total de cursos */
				esc_html( _n( '%d curso disponible', '%d cursos disponibles', (int) $initial['total'], 'aura-suite' ) ),
				(int) $initial['total']
			);
			?>
		</span>
		<span id="aura-ac-catalog-loading" style="display:none;"><?php esc_html_e( 'Actualizando catálogo…', 'aura-suite' ); ?></span>
	</div>

	<!-- Grid de Cursos -->
	<div class="aura-ac-catalog-grid" id="aura-ac-catalog-grid">
		<?php if ( empty( $initial['items'] ) ) : ?>
			<div class="aura-ac-card" style="grid-column:1/-1;text-align:center;padding:42px 20px;">
				<span class="dashicons dashicons-book" style="font-size:40px;width:40px;height:40px;color:var(--ac-text-muted);"></span>
				<h3 style="margin:10px 0 4px;"><?php esc_html_e( 'No hay cursos disponibles en este momento', 'aura-suite' ); ?></h3>
				<p style="margin:0;color:var(--ac-text-muted);"><?php esc_html_e( 'Intenta ajustar los filtros o vuelve más tarde.', 'aura-suite' ); ?></p>
			</div>
		<?php else : ?>
			<?php foreach ( $initial['items'] as $course ) :
				$enr         = $uid > 0 ? Aura_Academy_Enrollments::get_by_course_user( (int) $course->id, $uid ) : null;
				$is_enrolled = $enr && in_array( $enr->status, array( 'active', 'completed' ), true );
				$course_url  = Aura_Academy_Frontend::get_course_url( $course->slug );
				$room_url    = Aura_Academy_Frontend::get_classroom_url( $course->slug );
				$price_label = ( 'paid' === $course->access_mode )
					? Aura_Academy_Frontend::format_price( (float) $course->effective_price, (string) $course->currency )
					: Aura_Academy_Frontend::get_access_label( (string) $course->access_mode );
				?>
				<article class="aura-ac-course-card">
					<a href="<?php echo esc_url( $course_url ); ?>" class="aura-ac-course-thumb">
						<?php if ( ! empty( $course->cover_url ) ) : ?>
							<img src="<?php echo esc_url( $course->cover_url ); ?>" alt="<?php echo esc_attr( $course->title ); ?>" loading="lazy" />
						<?php else : ?>
							<span class="dashicons dashicons-welcome-learn-more aura-ac-course-thumb-placeholder"></span>
						<?php endif; ?>
						<div class="aura-ac-course-thumb-badges">
							<span class="aura-ac-badge aura-ac-badge-indigo"><?php echo esc_html( Aura_Academy_Frontend::get_level_label( (string) $course->level ) ); ?></span>
							<?php if ( $is_enrolled ) : ?>
								<span class="aura-ac-badge aura-ac-badge-emerald"><?php esc_html_e( 'Inscrito', 'aura-suite' ); ?></span>
							<?php elseif ( ! empty( $course->area_name ) ) : ?>
								<span class="aura-ac-badge aura-ac-badge-slate"><?php echo esc_html( $course->area_name ); ?></span>
							<?php endif; ?>
						</div>
					</a>

					<div class="aura-ac-course-body">
						<?php if ( ! empty( $course->category_name ) ) : ?>
							<div class="aura-ac-course-category"><?php echo esc_html( $course->category_name ); ?></div>
						<?php endif; ?>

						<h2 class="aura-ac-course-title">
							<a href="<?php echo esc_url( $course_url ); ?>"><?php echo esc_html( $course->title ); ?></a>
						</h2>

						<?php if ( ! empty( $course->subtitle ) ) : ?>
							<p class="aura-ac-course-excerpt"><?php echo esc_html( $course->subtitle ); ?></p>
						<?php endif; ?>

						<?php if ( $is_enrolled ) : ?>
							<div style="margin-top:6px;">
								<div style="display:flex;justify-content:space-between;font-size:0.78rem;color:var(--ac-text-muted);margin-bottom:4px;">
									<span><?php esc_html_e( 'Tu progreso', 'aura-suite' ); ?></span>
									<strong><?php echo esc_html( round( (float) $enr->progress_pct ) ); ?>%</strong>
								</div>
								<div class="aura-ac-progress-track">
									<div class="aura-ac-progress-fill" style="width:<?php echo esc_attr( min( 100, max( 0, (float) $enr->progress_pct ) ) ); ?>%;"></div>
								</div>
							</div>
						<?php endif; ?>

						<div class="aura-ac-course-stats">
							<?php if ( ! empty( $course->instructor_name ) ) : ?>
								<span><span class="dashicons dashicons-admin-users"></span> <?php echo esc_html( $course->instructor_name ); ?></span>
							<?php endif; ?>
							<span><span class="dashicons dashicons-list-view"></span> <?php echo esc_html( (int) $course->lessons_count . ' ' . __( 'lecciones', 'aura-suite' ) ); ?></span>
							<?php if ( (int) $course->reviews_count > 0 ) : ?>
								<span>★ <?php echo esc_html( number_format( (float) $course->avg_rating, 1 ) . ' (' . (int) $course->reviews_count . ')' ); ?></span>
							<?php endif; ?>
						</div>
					</div>

					<div class="aura-ac-course-footer">
						<div class="aura-ac-price-tag">
							<?php if ( 'paid' === $course->access_mode && null !== $course->sale_price && (float) $course->sale_price < (float) $course->price ) : ?>
								<span class="aura-ac-price-strike"><?php echo esc_html( Aura_Academy_Frontend::format_price( (float) $course->price, (string) $course->currency ) ); ?></span>
							<?php endif; ?>
							<span><?php echo esc_html( $price_label ); ?></span>
						</div>

						<?php if ( $is_enrolled ) : ?>
							<a href="<?php echo esc_url( $room_url ); ?>" class="aura-ac-btn aura-ac-btn-emerald aura-ac-btn-sm">
								<?php esc_html_e( 'Ir al Aula', 'aura-suite' ); ?> →
							</a>
						<?php else : ?>
							<a href="<?php echo esc_url( $course_url ); ?>" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm">
								<?php esc_html_e( 'Ver curso', 'aura-suite' ); ?>
							</a>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>

	<!-- Paginación -->
	<div class="aura-ac-pagination" id="aura-ac-catalog-pagination" data-total-pages="<?php echo esc_attr( (int) $initial['total_pages'] ); ?>" data-page="<?php echo esc_attr( (int) $initial['page'] ); ?>">
		<?php if ( (int) $initial['total_pages'] > 1 ) : ?>
			<?php for ( $p = 1; $p <= (int) $initial['total_pages']; $p++ ) : ?>
				<button type="button"
				        class="aura-ac-btn aura-ac-btn-sm <?php echo $p === (int) $initial['page'] ? 'aura-ac-btn-primary' : 'aura-ac-btn-secondary'; ?> aura-ac-page-btn"
				        data-page="<?php echo esc_attr( $p ); ?>">
					<?php echo esc_html( $p ); ?>
				</button>
			<?php endfor; ?>
		<?php endif; ?>
	</div>

</div>
