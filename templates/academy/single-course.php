<?php
/**
 * Plantilla: Ficha de Curso — Academia LMS
 * Usada por la ruta limpia /academia/curso/{slug}/ y el shortcode [aura_academy_course].
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$is_standalone = isset( $is_standalone ) ? (bool) $is_standalone : true;
if ( $is_standalone ) {
	if ( did_action( 'wp_enqueue_scripts' ) ) {
		Aura_Academy_Frontend::enqueue_assets( true );
	} else {
		add_action( 'wp_enqueue_scripts', static function () {
			Aura_Academy_Frontend::enqueue_assets( true );
		}, 1000 );
	}
}

$slug = '';
if ( ! empty( $course_slug ) ) {
	$slug = sanitize_title( (string) $course_slug );
} elseif ( '' !== Aura_Academy_Frontend::get_route_slug() ) {
	$slug = Aura_Academy_Frontend::get_route_slug();
} else {
	$slug = sanitize_title( (string) get_query_var( 'aura_academy_course_slug' ) );
}

$uid    = get_current_user_id();
$course = '' !== $slug ? Aura_Academy_Courses::get_by_slug( $slug, true, $uid ?: null ) : null;

if ( $course && 'published' !== $course->status && ! Aura_Academy_Roles::user_can_view_course_admin( (int) $course->id ) ) {
	$course = null;
}

if ( $is_standalone && function_exists( 'get_header' ) ) {
	get_header();
	echo '<div id="main-content" class="aura-ac-standalone-shell">';
}

if ( ! $course ) : ?>
	<div class="aura-academy-app">
		<div class="aura-ac-topbar" style="margin-bottom:14px;justify-content:flex-end;">
			<?php if ( class_exists( 'Aura_Page_Manager' ) ) : ?>
				<?php echo Aura_Page_Manager::render_theme_toggle(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>
		</div>
		<div class="aura-ac-card" style="text-align:center;padding:48px 20px;">
			<span class="dashicons dashicons-warning" style="font-size:44px;width:44px;height:44px;color:var(--ac-amber);"></span>
			<h2 style="margin:12px 0 6px;"><?php esc_html_e( 'Curso no encontrado', 'aura-suite' ); ?></h2>
			<p style="color:var(--ac-text-muted);margin-bottom:20px;"><?php esc_html_e( 'El curso solicitado no existe o no se encuentra publicado actualmente.', 'aura-suite' ); ?></p>
			<a href="<?php echo esc_url( Aura_Academy_Frontend::get_catalog_url() ); ?>" class="aura-ac-btn aura-ac-btn-primary">
				← <?php esc_html_e( 'Volver al catálogo', 'aura-suite' ); ?>
			</a>
		</div>
	</div>
	<?php
	if ( $is_standalone ) {
		echo '</div>';
		if ( function_exists( 'get_footer' ) ) {
			get_footer();
		}
	}
	return;
endif;

global $wpdb;
$payment_return_notice = null;
$payment_cancel_notice = ! empty( $_GET['aura_payment_cancel'] );

// Doble verificación server-to-server si regresa desde pasarela online (ej. Stripe Checkout success_url).
if ( $uid > 0 && ! empty( $_GET['aura_gateway'] ) && ! empty( $_GET['order_id'] ) && class_exists( 'Aura_Academy_Rest_Enroll' ) ) {
	$ret_gw    = sanitize_key( (string) wp_unslash( $_GET['aura_gateway'] ) );
	$ret_oid   = absint( $_GET['order_id'] );
	$ret_check = Aura_Academy_Rest_Enroll::confirm_gateway_return_for_order( $ret_gw, $ret_oid, $uid, wp_unslash( $_GET ) );
	if ( is_wp_error( $ret_check ) ) {
		$payment_return_notice = array( 'type' => 'warning', 'message' => $ret_check->get_error_message() );
	} elseif ( ! empty( $ret_check['paid'] ) ) {
		$payment_return_notice = array( 'type' => 'success', 'message' => __( '¡Pago confirmado! Tu matrícula ya está activa.', 'aura-suite' ) );
	}
}

$enrollment   = $uid > 0 ? Aura_Academy_Enrollments::get_by_course_user( (int) $course->id, $uid ) : null;
$is_staff     = $uid > 0 && ( Aura_Academy_Roles::is_admin( $uid ) || Aura_Academy_Roles::is_course_instructor( (int) $course->id, $uid ) );
$is_enrolled       = $enrollment && in_array( $enrollment->status, array( 'active', 'completed' ), true );
$is_pending        = $enrollment && 'pending' === $enrollment->status;
$pending_order     = null;
if ( $uid > 0 && ! $is_enrolled && ! $is_pending && 'paid' === $course->access_mode ) {
	$t_orders      = $wpdb->prefix . 'aura_academy_orders';
	// Solo bloquea el checkout si existe una orden OFFLINE pendiente; órdenes abandonadas de pasarela online permiten reintentar.
	$pending_order = $wpdb->get_row( $wpdb->prepare(
		"SELECT id, amount, payment_method, created_at
		 FROM `{$t_orders}`
		 WHERE course_id = %d AND user_id = %d AND status = 'pending'
		   AND payment_method IN ('offline','transfer','cash','other')
		 ORDER BY id DESC LIMIT 1",
		(int) $course->id,
		$uid
	) );
}
$available_gateways = class_exists( 'Aura_Academy_Gateways_Manager' ) ? Aura_Academy_Gateways_Manager::get_available() : array();
$allow_offline_pay  = ! class_exists( 'Aura_Academy_Gateways_Manager' ) || Aura_Academy_Gateways_Manager::allow_offline_fallback();
$prereq_check = $uid > 0
	? Aura_Academy_Courses::check_prerequisites_met( (int) $course->id, $uid )
	: array( 'met' => empty( $course->prerequisites ), 'missing' => $course->prerequisites );

$total_duration = 0;
$total_lessons  = 0;
$preview_map    = array();
foreach ( ( $course->sections ?? array() ) as $sec ) {
	foreach ( ( $sec->lessons ?? array() ) as $les ) {
		if ( 'published' !== $les->status && ! $is_staff ) {
			continue;
		}
		$total_lessons++;
		$total_duration += (int) $les->duration_sec;
		if ( ! empty( $les->is_preview ) ) {
			$preview_map[ (int) $les->id ] = array(
				'id'             => (int) $les->id,
				'title'          => $les->title,
				'item_type'      => $les->item_type,
				'video_provider' => $les->video_provider,
				'video_url'      => $les->video_url,
				'embed_url'      => Aura_Academy_Frontend::get_embed_url( (string) $les->video_provider, (string) ( $les->video_url ?? '' ) ),
				'content_html'   => wp_kses_post( (string) ( $les->content_html ?? '' ) ),
			);
		}
	}
}

$t_rev   = $wpdb->prefix . 'aura_academy_reviews';
$reviews = $wpdb->get_results( $wpdb->prepare(
	"SELECT r.*, u.display_name AS user_name
	 FROM `{$t_rev}` r
	 LEFT JOIN `{$wpdb->users}` u ON u.ID = r.user_id
	 WHERE r.course_id = %d AND r.status = 'approved'
	 ORDER BY r.id DESC
	 LIMIT 30",
	(int) $course->id
) ) ?: array();

$avg_rating = 0.0;
if ( ! empty( $reviews ) ) {
	$sum = 0;
	foreach ( $reviews as $rv ) {
		$sum += (int) $rv->rating;
	}
	$avg_rating = round( $sum / count( $reviews ), 1 );
}

$is_full       = $course->capacity > 0 && (int) $course->enrolled_count >= (int) $course->capacity;
$classroom_url = Aura_Academy_Frontend::get_classroom_url( $course->slug );
$catalog_url   = Aura_Academy_Frontend::get_catalog_url();
$has_sale      = ( 'paid' === $course->access_mode && null !== $course->sale_price && (float) $course->sale_price < (float) $course->price );
$reviews_on    = (bool) get_option( 'aura_academy_enable_reviews', true );

$type_icons = array(
	'video'      => 'dashicons-video-alt3',
	'quiz'       => 'dashicons-forms',
	'assignment' => 'dashicons-media-document',
	'live_link'  => 'dashicons-admin-links',
	'lesson'     => 'dashicons-text-page',
);
?>
<div class="aura-academy-app"
     id="aura-academy-single-course"
     data-course-id="<?php echo esc_attr( (int) $course->id ); ?>"
     data-course-slug="<?php echo esc_attr( $course->slug ); ?>"
     data-classroom-url="<?php echo esc_url( $classroom_url ); ?>">

	<div class="aura-ac-topbar" style="margin-bottom:14px;">
		<a href="<?php echo esc_url( $catalog_url ); ?>" class="aura-ac-btn aura-ac-btn-ghost aura-ac-btn-sm">
			← <?php esc_html_e( 'Todos los cursos', 'aura-suite' ); ?>
		</a>
		<?php if ( class_exists( 'Aura_Page_Manager' ) ) : ?>
			<?php echo Aura_Page_Manager::render_theme_toggle(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php endif; ?>
	</div>

	<!-- Hero Banner -->
	<section class="aura-ac-hero">
		<nav class="aura-ac-breadcrumb" aria-label="Breadcrumb">
			<a href="<?php echo esc_url( $catalog_url ); ?>"><?php esc_html_e( 'Academia', 'aura-suite' ); ?></a>
			<?php if ( ! empty( $course->category_name ) ) : ?>
				<span>/</span>
				<span><?php echo esc_html( $course->category_name ); ?></span>
			<?php endif; ?>
			<span>/</span>
			<span><?php echo esc_html( $course->title ); ?></span>
		</nav>

		<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
			<span class="aura-ac-badge aura-ac-badge-indigo"><?php echo esc_html( Aura_Academy_Frontend::get_level_label( (string) $course->level ) ); ?></span>
			<?php if ( ! empty( $course->area_name ) ) : ?>
				<span class="aura-ac-badge aura-ac-badge-slate"><?php echo esc_html( $course->area_name ); ?></span>
			<?php endif; ?>
			<?php if ( $course->drip_enabled ) : ?>
				<span class="aura-ac-badge aura-ac-badge-amber"><?php esc_html_e( 'Contenido dosificado', 'aura-suite' ); ?></span>
			<?php endif; ?>
		</div>

		<h1 style="margin:0;font-size:clamp(1.6rem,3vw,2.3rem);font-weight:800;color:#fff;"><?php echo esc_html( $course->title ); ?></h1>
		<?php if ( ! empty( $course->subtitle ) ) : ?>
			<p style="margin:10px 0 0;font-size:1.05rem;color:rgba(255,255,255,0.88);max-width:780px;"><?php echo esc_html( $course->subtitle ); ?></p>
		<?php endif; ?>

		<div class="aura-ac-hero-meta">
			<?php if ( ! empty( $course->instructor_name ) ) : ?>
				<span><span class="dashicons dashicons-admin-users"></span> <?php echo esc_html( $course->instructor_name ); ?></span>
			<?php endif; ?>
			<span><span class="dashicons dashicons-list-view"></span> <?php echo esc_html( $total_lessons . ' ' . __( 'lecciones', 'aura-suite' ) ); ?></span>
			<?php if ( $total_duration > 0 ) : ?>
				<span><span class="dashicons dashicons-clock"></span> <?php echo esc_html( Aura_Academy_Frontend::format_duration( $total_duration ) ); ?></span>
			<?php endif; ?>
			<span><span class="dashicons dashicons-groups"></span> <?php echo esc_html( (int) $course->enrolled_count . ' ' . __( 'alumnos', 'aura-suite' ) ); ?></span>
			<span><span class="dashicons dashicons-translation"></span> <?php echo esc_html( strtoupper( (string) ( $course->language ?: 'ES' ) ) ); ?></span>
			<?php if ( ! empty( $reviews ) ) : ?>
				<span>★ <?php echo esc_html( $avg_rating . ' (' . count( $reviews ) . ')' ); ?></span>
			<?php endif; ?>
		</div>
	</section>

	<div class="aura-ac-single-layout">

		<!-- Columna Principal -->
		<div class="aura-ac-single-main">

			<!-- Descripción -->
			<?php if ( ! empty( $course->description ) ) : ?>
				<div class="aura-ac-card">
					<h2 style="margin-top:0;font-size:1.25rem;"><?php esc_html_e( 'Acerca de este curso', 'aura-suite' ); ?></h2>
					<div class="aura-ac-rich-content">
						<?php echo wp_kses_post( wpautop( $course->description ) ); ?>
					</div>
				</div>
			<?php endif; ?>

			<?php
			$c_settings = is_array( $course->settings ?? null ) ? $course->settings : array();
			$benefits   = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) ( $c_settings['benefits'] ?? '' ) ) ) ) );
			$reqs_list  = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) ( $c_settings['requirements'] ?? '' ) ) ) ) );
			$audience   = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) ( $c_settings['target_audience'] ?? '' ) ) ) ) );
			if ( ! empty( $benefits ) || ! empty( $reqs_list ) || ! empty( $audience ) ) :
				?>
				<div class="aura-ac-card">
					<?php if ( ! empty( $benefits ) ) : ?>
						<h2 style="margin-top:0;font-size:1.15rem;"><?php esc_html_e( '¿Qué aprenderás?', 'aura-suite' ); ?></h2>
						<ul style="margin:0 0 16px;padding-left:18px;display:flex;flex-direction:column;gap:6px;">
							<?php foreach ( $benefits as $bf ) : ?>
								<li><?php echo esc_html( $bf ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( ! empty( $reqs_list ) ) : ?>
						<h3 style="margin:0 0 8px;font-size:1.05rem;"><?php esc_html_e( 'Requisitos', 'aura-suite' ); ?></h3>
						<ul style="margin:0 0 16px;padding-left:18px;display:flex;flex-direction:column;gap:4px;">
							<?php foreach ( $reqs_list as $rq ) : ?>
								<li><?php echo esc_html( $rq ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( ! empty( $audience ) ) : ?>
						<h3 style="margin:0 0 8px;font-size:1.05rem;"><?php esc_html_e( '¿A quién va dirigido?', 'aura-suite' ); ?></h3>
						<ul style="margin:0;padding-left:18px;display:flex;flex-direction:column;gap:4px;">
							<?php foreach ( $audience as $au ) : ?>
								<li><?php echo esc_html( $au ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<!-- Prerrequisitos -->
			<?php if ( ! empty( $course->prerequisites ) ) : ?>
				<div class="aura-ac-card">
					<h2 style="margin-top:0;font-size:1.15rem;"><?php esc_html_e( 'Requisitos previos', 'aura-suite' ); ?></h2>
					<p style="color:var(--ac-text-muted);font-size:0.9rem;margin-top:0;">
						<?php esc_html_e( 'Para cursar este programa debes haber completado:', 'aura-suite' ); ?>
					</p>
					<ul style="list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:8px;">
						<?php
						$missing_ids = array_map( fn( $m ) => (int) $m->id, $prereq_check['missing'] ?? array() );
						foreach ( $course->prerequisites as $pre ) :
							$done = $uid > 0 && ! in_array( (int) $pre->id, $missing_ids, true );
							?>
							<li style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid var(--ac-border);border-radius:8px;">
								<a href="<?php echo esc_url( Aura_Academy_Frontend::get_course_url( $pre->slug ) ); ?>" style="font-weight:600;color:var(--ac-primary);text-decoration:none;">
									<?php echo esc_html( $pre->title ); ?>
								</a>
								<?php if ( $uid > 0 ) : ?>
									<span class="aura-ac-badge <?php echo $done ? 'aura-ac-badge-emerald' : 'aura-ac-badge-amber'; ?>">
										<?php echo $done ? esc_html__( 'Completado', 'aura-suite' ) : esc_html__( 'Pendiente', 'aura-suite' ); ?>
									</span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<!-- Temario Acordeón -->
			<div class="aura-ac-card">
				<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
					<h2 style="margin:0;font-size:1.25rem;"><?php esc_html_e( 'Contenido del curso', 'aura-suite' ); ?></h2>
					<span style="font-size:0.86rem;color:var(--ac-text-muted);">
						<?php echo esc_html( count( $course->sections ?? array() ) . ' ' . __( 'secciones', 'aura-suite' ) . ' · ' . $total_lessons . ' ' . __( 'lecciones', 'aura-suite' ) ); ?>
					</span>
				</div>

				<?php if ( empty( $course->sections ) ) : ?>
					<p style="color:var(--ac-text-muted);margin:0;"><?php esc_html_e( 'El temario estará disponible próximamente.', 'aura-suite' ); ?></p>
				<?php else : ?>
					<div class="aura-ac-accordion" id="aura-ac-curriculum-accordion">
						<?php foreach ( $course->sections as $idx => $sec ) :
							$sec_lessons = array_filter( $sec->lessons ?? array(), fn( $l ) => 'published' === $l->status || $is_staff );
							?>
							<div class="aura-ac-section-box <?php echo $idx > 0 ? 'is-collapsed' : ''; ?>">
								<button type="button" class="aura-ac-section-header" aria-expanded="<?php echo 0 === $idx ? 'true' : 'false'; ?>">
									<span><?php echo esc_html( $sec->title ); ?></span>
									<span style="font-size:0.8rem;color:var(--ac-text-muted);font-weight:500;">
										<?php echo esc_html( count( $sec_lessons ) . ' ' . __( 'clases', 'aura-suite' ) ); ?> ▾
									</span>
								</button>
								<ul class="aura-ac-section-lessons">
									<?php foreach ( $sec_lessons as $les ) :
										$icon = $type_icons[ $les->item_type ] ?? 'dashicons-text-page';
										$dur  = Aura_Academy_Frontend::format_duration( (int) $les->duration_sec );
										?>
										<li class="aura-ac-lesson-row">
											<div class="aura-ac-lesson-row-left">
												<span class="dashicons <?php echo esc_attr( $icon ); ?>" style="color:var(--ac-primary);"></span>
												<span><?php echo esc_html( $les->title ); ?></span>
											</div>
											<div class="aura-ac-lesson-row-right">
												<?php if ( $dur ) : ?>
													<span><?php echo esc_html( $dur ); ?></span>
												<?php endif; ?>
												<?php if ( ! empty( $les->is_preview ) ) : ?>
													<button type="button"
													        class="aura-ac-btn aura-ac-btn-ghost aura-ac-btn-sm aura-ac-preview-btn"
													        data-lesson-id="<?php echo esc_attr( (int) $les->id ); ?>">
														👁 <?php esc_html_e( 'Vista previa', 'aura-suite' ); ?>
													</button>
												<?php elseif ( ! $is_enrolled && ! $is_staff && 'open' !== $course->access_mode ) : ?>
													<span class="dashicons dashicons-lock" title="<?php esc_attr_e( 'Requiere matrícula', 'aura-suite' ); ?>"></span>
												<?php endif; ?>
											</div>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<!-- Instructores -->
			<?php if ( ! empty( $course->instructors ) ) : ?>
				<div class="aura-ac-card">
					<h2 style="margin-top:0;font-size:1.2rem;"><?php esc_html_e( 'Instructores', 'aura-suite' ); ?></h2>
					<?php foreach ( $course->instructors as $inst ) :
						$inst_name = $inst->display_name ?? $inst->user_login ?? __( 'Instructor', 'aura-suite' );
						$initial   = mb_strtoupper( mb_substr( (string) $inst_name, 0, 1 ) );
						?>
						<div class="aura-ac-instructor-item">
							<?php if ( ! empty( $inst->avatar_url ) ) : ?>
								<img src="<?php echo esc_url( $inst->avatar_url ); ?>" alt="<?php echo esc_attr( $inst_name ); ?>" class="aura-ac-avatar" />
							<?php else : ?>
								<div class="aura-ac-avatar"><?php echo esc_html( $initial ); ?></div>
							<?php endif; ?>
							<div>
								<div style="font-weight:700;color:var(--ac-text);"><?php echo esc_html( $inst_name ); ?></div>
								<div style="font-size:0.82rem;color:var(--ac-text-muted);">
									<?php echo ( 'lead' === ( $inst->role ?? '' ) ) ? esc_html__( 'Instructor principal', 'aura-suite' ) : esc_html__( 'Co-instructor', 'aura-suite' ); ?>
								</div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<!-- Reseñas -->
			<?php if ( $reviews_on ) : ?>
				<div class="aura-ac-card" id="aura-ac-reviews-section">
					<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
						<h2 style="margin:0;font-size:1.2rem;"><?php esc_html_e( 'Reseñas de estudiantes', 'aura-suite' ); ?></h2>
						<?php if ( ! empty( $reviews ) ) : ?>
							<span class="aura-ac-badge aura-ac-badge-amber">★ <?php echo esc_html( $avg_rating . ' / 5 (' . count( $reviews ) . ')' ); ?></span>
						<?php endif; ?>
					</div>

					<?php if ( $is_enrolled ) : ?>
						<form id="aura-ac-review-form" style="margin-bottom:18px;padding:14px;border:1px solid var(--ac-border);border-radius:10px;background:var(--ac-surface-alt);">
							<div style="font-weight:700;margin-bottom:8px;"><?php esc_html_e( 'Deja tu valoración', 'aura-suite' ); ?></div>
							<div style="display:flex;gap:10px;align-items:center;margin-bottom:10px;flex-wrap:wrap;">
								<label for="aura-ac-review-rating" style="font-size:0.86rem;"><?php esc_html_e( 'Calificación:', 'aura-suite' ); ?></label>
								<select id="aura-ac-review-rating" class="aura-ac-select" style="width:auto;">
									<option value="5">★★★★★ (5)</option>
									<option value="4">★★★★☆ (4)</option>
									<option value="3">★★★☆☆ (3)</option>
									<option value="2">★★☆☆☆ (2)</option>
									<option value="1">★☆☆☆☆ (1)</option>
								</select>
							</div>
							<textarea id="aura-ac-review-comment" class="aura-ac-textarea" rows="3" placeholder="<?php esc_attr_e( 'Cuéntanos tu experiencia en este curso…', 'aura-suite' ); ?>"></textarea>
							<div style="margin-top:10px;">
								<button type="submit" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm"><?php esc_html_e( 'Publicar reseña', 'aura-suite' ); ?></button>
							</div>
						</form>
					<?php endif; ?>

					<div id="aura-ac-reviews-list">
						<?php if ( empty( $reviews ) ) : ?>
							<p style="color:var(--ac-text-muted);margin:0;"><?php esc_html_e( 'Aún no hay reseñas publicadas para este curso.', 'aura-suite' ); ?></p>
						<?php else : ?>
							<?php foreach ( $reviews as $rv ) : ?>
								<div class="aura-ac-review-item">
									<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
										<strong><?php echo esc_html( $rv->user_name ?: __( 'Estudiante', 'aura-suite' ) ); ?></strong>
										<span class="aura-ac-stars"><?php echo esc_html( str_repeat( '★', (int) $rv->rating ) . str_repeat( '☆', max( 0, 5 - (int) $rv->rating ) ) ); ?></span>
									</div>
									<?php if ( ! empty( $rv->comment ) ) : ?>
										<p style="margin:6px 0 0;color:var(--ac-text-secondary);font-size:0.9rem;"><?php echo esc_html( $rv->comment ); ?></p>
									<?php endif; ?>
									<div style="font-size:0.76rem;color:var(--ac-text-muted);margin-top:4px;"><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $rv->created_at ) ) ); ?></div>
								</div>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>

		<!-- Sidebar Sticky de Matrícula -->
		<aside class="aura-ac-single-sidebar">
			<div class="aura-ac-card">
				<?php if ( ! empty( $course->cover_url ) ) : ?>
					<div class="aura-ac-sidebar-thumb">
						<img src="<?php echo esc_url( $course->cover_url ); ?>" alt="<?php echo esc_attr( $course->title ); ?>" />
					</div>
				<?php endif; ?>

				<div style="margin-bottom:14px;">
					<?php if ( 'paid' === $course->access_mode ) : ?>
						<div style="font-size:1.7rem;font-weight:800;color:var(--ac-text);" id="aura-ac-display-price">
							<?php if ( $has_sale ) : ?>
								<span class="aura-ac-price-strike" style="font-size:1rem;"><?php echo esc_html( Aura_Academy_Frontend::format_price( (float) $course->price, (string) $course->currency ) ); ?></span>
							<?php endif; ?>
							<span><?php echo esc_html( Aura_Academy_Frontend::format_price( (float) $course->effective_price, (string) $course->currency ) ); ?></span>
						</div>
					<?php else : ?>
						<div style="font-size:1.35rem;font-weight:800;color:var(--ac-emerald-dark);">
							<?php echo esc_html( Aura_Academy_Frontend::get_access_label( (string) $course->access_mode ) ); ?>
						</div>
					<?php endif; ?>
				</div>

				<!-- Estado de Matrícula / Acciones -->
				<div id="aura-ac-enroll-box">
					<?php if ( ! empty( $payment_return_notice ) ) : ?>
						<div class="aura-ac-notice aura-ac-notice--<?php echo 'success' === $payment_return_notice['type'] ? 'success' : 'warning'; ?>" style="margin-bottom:12px;font-size:0.86rem;">
							<span><?php echo 'success' === $payment_return_notice['type'] ? '✅ ' : '⚠️ '; ?><?php echo esc_html( $payment_return_notice['message'] ); ?></span>
						</div>
					<?php elseif ( $payment_cancel_notice && ! $is_enrolled ) : ?>
						<div class="aura-ac-notice aura-ac-notice--warning" style="margin-bottom:12px;font-size:0.86rem;">
							<span><?php esc_html_e( 'El pago fue cancelado. Puedes intentarlo nuevamente cuando estés listo.', 'aura-suite' ); ?></span>
						</div>
					<?php endif; ?>

					<?php if ( $is_enrolled || $is_staff ) : ?>
						<?php if ( $enrollment ) : ?>
							<div style="margin-bottom:14px;">
								<div style="display:flex;justify-content:space-between;font-size:0.84rem;margin-bottom:5px;">
									<span><?php esc_html_e( 'Progreso actual', 'aura-suite' ); ?></span>
									<strong><?php echo esc_html( round( (float) $enrollment->progress_pct ) ); ?>%</strong>
								</div>
								<div class="aura-ac-progress-track">
									<div class="aura-ac-progress-fill" style="width:<?php echo esc_attr( min( 100, max( 0, (float) $enrollment->progress_pct ) ) ); ?>%;"></div>
								</div>
							</div>
						<?php endif; ?>
						<a href="<?php echo esc_url( $classroom_url ); ?>" class="aura-ac-btn aura-ac-btn-emerald aura-ac-btn-lg">
							<span class="dashicons dashicons-controls-play"></span>
							<span><?php esc_html_e( 'Ir al Aula Virtual', 'aura-suite' ); ?></span>
						</a>

					<?php elseif ( $is_pending || $pending_order ) : ?>
						<div class="aura-ac-notice aura-ac-notice--warning" style="margin-bottom:12px;">
							<span>⏳ <?php
							if ( $pending_order ) {
								printf(
									/* translators: 1: ID de orden, 2: monto formateado */
									esc_html__( 'Tu orden de pago #%1$d (%2$s) está pendiente de confirmación.', 'aura-suite' ),
									(int) $pending_order->id,
									esc_html( Aura_Academy_Frontend::format_price( (float) $pending_order->amount, (string) $course->currency ) )
								);
							} else {
								esc_html_e( 'Tu matrícula está pendiente de aprobación.', 'aura-suite' );
							}
							?></span>
						</div>

					<?php elseif ( 'open' === $course->access_mode ) : ?>
						<a href="<?php echo esc_url( $classroom_url ); ?>" class="aura-ac-btn aura-ac-btn-emerald aura-ac-btn-lg">
							<span class="dashicons dashicons-controls-play"></span>
							<span><?php esc_html_e( 'Entrar al Aula (Acceso libre)', 'aura-suite' ); ?></span>
						</a>

					<?php elseif ( 0 === $uid ) : ?>
						<div class="aura-ac-notice aura-ac-notice--info" style="margin-bottom:12px;font-size:0.86rem;">
							<span><?php esc_html_e( 'Inicia sesión con tu cuenta para inscribirte en este curso.', 'aura-suite' ); ?></span>
						</div>
						<form id="aura-ac-quick-login-form" style="display:flex;flex-direction:column;gap:8px;">
							<input type="text" id="aura-ac-login-user" class="aura-ac-input" placeholder="<?php esc_attr_e( 'Usuario o correo', 'aura-suite' ); ?>" required />
							<input type="password" id="aura-ac-login-pass" class="aura-ac-input" placeholder="<?php esc_attr_e( 'Contraseña', 'aura-suite' ); ?>" required />
							<button type="submit" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-lg">
								<?php esc_html_e( 'Iniciar sesión para inscribirme', 'aura-suite' ); ?>
							</button>
						</form>

					<?php elseif ( empty( $prereq_check['met'] ) ) : ?>
						<div class="aura-ac-notice aura-ac-notice--warning">
							<span>🔒 <?php esc_html_e( 'Debes completar los cursos prerrequisito antes de inscribirte.', 'aura-suite' ); ?></span>
						</div>

					<?php elseif ( $is_full ) : ?>
						<div class="aura-ac-notice aura-ac-notice--error">
							<span><?php esc_html_e( 'Cupos agotados para este curso.', 'aura-suite' ); ?></span>
						</div>

					<?php elseif ( 'paid' === $course->access_mode ) : ?>
						<div style="display:flex;flex-direction:column;gap:10px;">
							<?php if ( ! empty( $available_gateways ) || $allow_offline_pay ) : ?>
								<div style="display:flex;gap:6px;">
									<input type="text" id="aura-ac-coupon-code" class="aura-ac-input" placeholder="<?php esc_attr_e( 'Código de cupón', 'aura-suite' ); ?>" />
									<button type="button" id="aura-ac-apply-coupon" class="aura-ac-btn aura-ac-btn-secondary aura-ac-btn-sm"><?php esc_html_e( 'Aplicar', 'aura-suite' ); ?></button>
								</div>
								<div id="aura-ac-coupon-feedback" style="font-size:0.82rem;display:none;"></div>
							<?php endif; ?>

							<?php if ( ! empty( $available_gateways ) ) : ?>
								<div style="display:flex;flex-direction:column;gap:8px;">
									<?php foreach ( $available_gateways as $gw ) : ?>
										<button type="button"
										        class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-lg aura-ac-gateway-checkout-btn"
										        data-gateway="<?php echo esc_attr( $gw->get_id() ); ?>">
											<span class="dashicons dashicons-lock"></span>
											<span><?php echo esc_html( $gw->get_button_label() ); ?></span>
										</button>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>

							<?php if ( $allow_offline_pay ) : ?>
								<?php if ( ! empty( $available_gateways ) ) : ?>
									<button type="button"
									        id="aura-ac-toggle-offline-box"
									        class="aura-ac-btn aura-ac-btn-ghost aura-ac-btn-sm"
									        style="margin-top:4px;justify-content:center;width:100%;">
										<?php esc_html_e( '¿Prefieres pagar por transferencia bancaria o efectivo?', 'aura-suite' ); ?>
									</button>
								<?php endif; ?>

								<form id="aura-ac-enroll-form" style="display:<?php echo empty( $available_gateways ) ? 'flex' : 'none'; ?>;flex-direction:column;gap:10px;margin-top:4px;">
									<label style="font-size:0.82rem;font-weight:600;color:var(--ac-text-secondary);"><?php esc_html_e( 'Método de pago offline', 'aura-suite' ); ?></label>
									<select id="aura-ac-payment-method" class="aura-ac-select">
										<option value="transfer"><?php esc_html_e( 'Transferencia bancaria', 'aura-suite' ); ?></option>
										<option value="cash"><?php esc_html_e( 'Efectivo / Caja', 'aura-suite' ); ?></option>
										<option value="offline"><?php esc_html_e( 'Otro pago offline', 'aura-suite' ); ?></option>
									</select>

									<input type="text" id="aura-ac-payment-ref" class="aura-ac-input" placeholder="<?php esc_attr_e( 'Número de referencia o comprobante', 'aura-suite' ); ?>" />
									<textarea id="aura-ac-payment-notes" class="aura-ac-textarea" rows="2" placeholder="<?php esc_attr_e( 'Notas adicionales (opcional)', 'aura-suite' ); ?>"></textarea>

									<button type="submit" class="aura-ac-btn aura-ac-btn-secondary aura-ac-btn-lg" id="aura-ac-enroll-submit">
										<?php esc_html_e( 'Solicitar pago offline e inscripción', 'aura-suite' ); ?>
									</button>
								</form>
							<?php endif; ?>
						</div>

					<?php else : ?>
						<button type="button" id="aura-ac-enroll-free-btn" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-lg">
							<?php echo ( 'approval' === $course->access_mode ) ? esc_html__( 'Solicitar inscripción', 'aura-suite' ) : esc_html__( 'Inscribirme gratis ahora', 'aura-suite' ); ?>
						</button>
					<?php endif; ?>
				</div>

				<ul class="aura-ac-sidebar-features">
					<li><span class="dashicons dashicons-list-view"></span> <span><?php echo esc_html( $total_lessons . ' ' . __( 'lecciones incluidas', 'aura-suite' ) ); ?></span></li>
					<?php if ( $total_duration > 0 ) : ?>
						<li><span class="dashicons dashicons-clock"></span> <span><?php echo esc_html( Aura_Academy_Frontend::format_duration( $total_duration ) . ' ' . __( 'de contenido', 'aura-suite' ) ); ?></span></li>
					<?php endif; ?>
					<li><span class="dashicons dashicons-awards"></span> <span><?php esc_html_e( 'Certificado oficial verificable al completar', 'aura-suite' ); ?></span></li>
					<?php if ( $course->capacity > 0 ) : ?>
						<li><span class="dashicons dashicons-groups"></span> <span><?php echo esc_html( sprintf( __( 'Cupo: %d / %d alumnos', 'aura-suite' ), (int) $course->enrolled_count, (int) $course->capacity ) ); ?></span></li>
					<?php endif; ?>
				</ul>
			</div>
		</aside>
	</div>

	<!-- Modal de Vista Previa -->
	<div class="aura-ac-modal-overlay" id="aura-ac-preview-modal" role="dialog" aria-modal="true" aria-labelledby="aura-ac-preview-title">
		<div class="aura-ac-modal">
			<div class="aura-ac-modal-header">
				<h3 id="aura-ac-preview-title" style="margin:0;font-size:1.1rem;"><?php esc_html_e( 'Vista previa de lección', 'aura-suite' ); ?></h3>
				<button type="button" class="aura-ac-btn aura-ac-btn-ghost aura-ac-btn-sm" id="aura-ac-preview-close">✕</button>
			</div>
			<div id="aura-ac-preview-body"></div>
		</div>
	</div>

	<script type="application/json" id="aura-ac-preview-data"><?php echo wp_json_encode( $preview_map, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ); ?></script>
</div>
<?php
if ( $is_standalone ) {
	echo '</div>';
	if ( function_exists( 'get_footer' ) ) {
		get_footer();
	}
}
