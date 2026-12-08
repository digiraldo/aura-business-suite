<?php
/**
 * Plantilla: Panel LMS embebible para Portales (Alumno / Instructor)
 * Usado por [aura_academy_portal]
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$atts       = isset( $portal_atts ) && is_array( $portal_atts ) ? $portal_atts : array();
$embedded   = ( '1' === (string) ( $atts['embedded'] ?? '0' ) );
$req_tab    = sanitize_key( (string) ( $atts['tab'] ?? 'auto' ) );

if ( ! is_user_logged_in() ) : ?>
	<div class="aura-academy-app aura-portal-wrap">
		<div class="aura-ac-notice aura-ac-notice--warning">
			<span><?php esc_html_e( 'Debes iniciar sesión para ver tus cursos de Academia LMS.', 'aura-suite' ); ?></span>
			<a href="<?php echo esc_url( Aura_Academy_Frontend::get_login_url() ); ?>" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm">
				<?php esc_html_e( 'Iniciar sesión', 'aura-suite' ); ?>
			</a>
		</div>
	</div>
	<?php
	return;
endif;

$uid           = get_current_user_id();
$is_instructor = Aura_Academy_Roles::can_grade( $uid )
	|| Aura_Academy_Roles::can_manage_courses( $uid )
	|| ! empty( Aura_Academy_Instructors::get_instructor_courses( $uid ) );

$active_tab = ( 'instructor' === $req_tab && $is_instructor ) ? 'instructor' : 'courses';
if ( 'auto' === $req_tab && $is_instructor && empty( Aura_Academy_Enrollments::get_user_enrollments( $uid ) ) ) {
	$active_tab = 'instructor';
}

$my_enrollments = Aura_Academy_Enrollments::get_user_enrollments( $uid );
$completed_cnt  = 0;
$certs_cnt      = 0;
foreach ( $my_enrollments as $enr ) {
	if ( 'completed' === $enr->status ) {
		$completed_cnt++;
	}
	if ( ! empty( $enr->certificate_id ) ) {
		$certs_cnt++;
	}
}

$catalog_url = Aura_Academy_Frontend::get_catalog_url();
?>
<div class="aura-academy-app aura-portal-wrap aura-ac-portal-wrap" id="aura-academy-portal" data-is-instructor="<?php echo $is_instructor ? '1' : '0'; ?>">

	<?php if ( ! $embedded ) : ?>
		<div class="aura-ac-topbar" style="margin-bottom:8px;">
			<div>
				<h2 class="aura-ac-title" style="font-size:1.4rem;"><?php esc_html_e( 'Academia LMS', 'aura-suite' ); ?></h2>
				<p class="aura-ac-subtitle"><?php esc_html_e( 'Tus cursos en línea, avances y evaluaciones.', 'aura-suite' ); ?></p>
			</div>
			<div class="aura-ac-topbar-actions">
				<a href="<?php echo esc_url( $catalog_url ); ?>" class="aura-ac-btn aura-ac-btn-secondary aura-ac-btn-sm">
					<?php esc_html_e( 'Explorar catálogo', 'aura-suite' ); ?>
				</a>
				<?php if ( class_exists( 'Aura_Page_Manager' ) ) : ?>
					<?php echo Aura_Page_Manager::render_theme_toggle(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>

	<!-- Pestañas del Hub LMS -->
	<div class="aura-ac-tabs-nav" role="tablist">
		<button type="button"
		        class="aura-ac-tab-btn <?php echo 'courses' === $active_tab ? 'is-active' : ''; ?>"
		        data-portal-tab="courses">
			<span class="dashicons dashicons-welcome-learn-more"></span>
			<span><?php esc_html_e( 'Mis Cursos', 'aura-suite' ); ?></span>
			<span class="aura-ac-badge aura-ac-badge-indigo"><?php echo esc_html( count( $my_enrollments ) ); ?></span>
		</button>

		<?php if ( $is_instructor ) : ?>
			<button type="button"
			        class="aura-ac-tab-btn <?php echo 'instructor' === $active_tab ? 'is-active' : ''; ?>"
			        data-portal-tab="instructor">
				<span class="dashicons dashicons-welcome-write-blog"></span>
				<span><?php esc_html_e( 'Panel Docente', 'aura-suite' ); ?></span>
			</button>
		<?php endif; ?>
	</div>

	<!-- TAB 1: MIS CURSOS -->
	<div class="aura-ac-tab-panel <?php echo 'courses' === $active_tab ? 'is-active' : ''; ?>" id="aura-ac-portal-courses">
		<div class="aura-ac-kpi-row" style="margin-bottom:18px;">
			<div class="aura-ac-kpi-card">
				<div class="aura-ac-kpi-val"><?php echo esc_html( count( $my_enrollments ) ); ?></div>
				<div class="aura-ac-kpi-lbl"><?php esc_html_e( 'Cursos inscritos', 'aura-suite' ); ?></div>
			</div>
			<div class="aura-ac-kpi-card">
				<div class="aura-ac-kpi-val" style="color:var(--ac-emerald);"><?php echo esc_html( $completed_cnt ); ?></div>
				<div class="aura-ac-kpi-lbl"><?php esc_html_e( 'Cursos completados', 'aura-suite' ); ?></div>
			</div>
			<div class="aura-ac-kpi-card">
				<div class="aura-ac-kpi-val" style="color:var(--ac-primary);"><?php echo esc_html( $certs_cnt ); ?></div>
				<div class="aura-ac-kpi-lbl"><?php esc_html_e( 'Certificados obtenidos', 'aura-suite' ); ?></div>
			</div>
		</div>

		<?php if ( empty( $my_enrollments ) ) : ?>
			<div class="aura-ac-card" style="text-align:center;padding:36px 20px;">
				<p style="color:var(--ac-text-muted);margin-bottom:14px;"><?php esc_html_e( 'Aún no te has inscrito en ningún curso de la Academia.', 'aura-suite' ); ?></p>
				<a href="<?php echo esc_url( $catalog_url ); ?>" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm">
					<?php esc_html_e( 'Ver catálogo de cursos', 'aura-suite' ); ?>
				</a>
			</div>
		<?php else : ?>
			<div class="aura-ac-catalog-grid">
				<?php foreach ( $my_enrollments as $enr ) :
					$course = Aura_Academy_Courses::get( (int) $enr->course_id, false );
					if ( ! $course ) {
						continue;
					}
					$cert = ( ! empty( $enr->certificate_id ) && class_exists( 'Aura_Academy_Certificates_Bridge' ) )
						? Aura_Academy_Certificates_Bridge::get_certificate_info( (int) $enr->certificate_id )
						: null;
					$pct      = round( (float) $enr->progress_pct );
					$room_url = Aura_Academy_Frontend::get_classroom_url( $course->slug );
					$status_badges = array(
						'active'    => array( 'lbl' => __( 'Activo', 'aura-suite' ),     'cls' => 'aura-ac-badge-indigo' ),
						'completed' => array( 'lbl' => __( 'Completado', 'aura-suite' ), 'cls' => 'aura-ac-badge-emerald' ),
						'pending'   => array( 'lbl' => __( 'Pendiente', 'aura-suite' ),  'cls' => 'aura-ac-badge-amber' ),
						'expired'   => array( 'lbl' => __( 'Expirado', 'aura-suite' ),   'cls' => 'aura-ac-badge-red' ),
						'cancelled' => array( 'lbl' => __( 'Cancelado', 'aura-suite' ),  'cls' => 'aura-ac-badge-slate' ),
					);
					$st = $status_badges[ $enr->status ] ?? array( 'lbl' => ucfirst( $enr->status ), 'cls' => 'aura-ac-badge-slate' );
					?>
					<article class="aura-ac-course-card">
						<a href="<?php echo esc_url( in_array( $enr->status, array( 'active', 'completed' ), true ) ? $room_url : Aura_Academy_Frontend::get_course_url( $course->slug ) ); ?>" class="aura-ac-course-thumb">
							<?php if ( ! empty( $course->cover_url ) ) : ?>
								<img src="<?php echo esc_url( $course->cover_url ); ?>" alt="<?php echo esc_attr( $course->title ); ?>" loading="lazy" />
							<?php else : ?>
								<span class="dashicons dashicons-welcome-learn-more aura-ac-course-thumb-placeholder"></span>
							<?php endif; ?>
							<div class="aura-ac-course-thumb-badges">
								<span class="aura-ac-badge <?php echo esc_attr( $st['cls'] ); ?>"><?php echo esc_html( $st['lbl'] ); ?></span>
							</div>
						</a>
						<div class="aura-ac-course-body">
							<h3 class="aura-ac-course-title"><?php echo esc_html( $course->title ); ?></h3>
							<div>
								<div style="display:flex;justify-content:space-between;font-size:0.8rem;color:var(--ac-text-muted);margin-bottom:4px;">
									<span><?php esc_html_e( 'Avance', 'aura-suite' ); ?></span>
									<strong><?php echo esc_html( $pct ); ?>%</strong>
								</div>
								<div class="aura-ac-progress-track">
									<div class="aura-ac-progress-fill" style="width:<?php echo esc_attr( min( 100, max( 0, $pct ) ) ); ?>%;"></div>
								</div>
							</div>
						</div>
						<div class="aura-ac-course-footer" style="flex-wrap:wrap;">
							<?php if ( in_array( $enr->status, array( 'active', 'completed' ), true ) ) : ?>
								<a href="<?php echo esc_url( $room_url ); ?>" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm">
									<?php echo $pct > 0 ? esc_html__( 'Continuar', 'aura-suite' ) : esc_html__( 'Comenzar', 'aura-suite' ); ?> →
								</a>
							<?php endif; ?>
							<?php if ( $cert ) : ?>
								<a href="<?php echo esc_url( $cert->download_url ); ?>" target="_blank" class="aura-ac-btn aura-ac-btn-emerald aura-ac-btn-sm">
									🎓 <?php esc_html_e( 'Certificado', 'aura-suite' ); ?>
								</a>
							<?php endif; ?>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>

	<!-- TAB 2: PANEL DOCENTE -->
	<?php if ( $is_instructor ) : ?>
		<div class="aura-ac-tab-panel <?php echo 'instructor' === $active_tab ? 'is-active' : ''; ?>" id="aura-ac-portal-instructor">
			<div id="aura-ac-instructor-summary-loading" class="aura-ac-card" style="text-align:center;padding:30px;">
				<?php esc_html_e( 'Cargando panel docente…', 'aura-suite' ); ?>
			</div>
			<div id="aura-ac-instructor-summary-body" style="display:none;"></div>
		</div>

		<!-- Modal Evaluar Entrega de Tarea -->
		<div class="aura-ac-modal-overlay" id="aura-ac-grade-sub-modal" role="dialog" aria-modal="true">
			<div class="aura-ac-modal">
				<div class="aura-ac-modal-header">
					<h3 style="margin:0;"><?php esc_html_e( 'Evaluar entrega de tarea', 'aura-suite' ); ?></h3>
					<button type="button" class="aura-ac-btn aura-ac-btn-ghost aura-ac-btn-sm" data-close-modal="aura-ac-grade-sub-modal">✕</button>
				</div>
				<div id="aura-ac-grade-sub-details" style="margin-bottom:14px;"></div>
				<form id="aura-ac-grade-sub-form" style="display:flex;flex-direction:column;gap:12px;">
					<input type="hidden" id="aura-ac-grade-sub-id" value="" />
					<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
						<div>
							<label style="font-size:0.82rem;font-weight:600;"><?php esc_html_e( 'Nota obtenida', 'aura-suite' ); ?></label>
							<input type="number" step="0.5" min="0" id="aura-ac-grade-sub-score" class="aura-ac-input" value="100" required />
						</div>
						<div>
							<label style="font-size:0.82rem;font-weight:600;"><?php esc_html_e( 'Nota máxima', 'aura-suite' ); ?></label>
							<input type="number" step="0.5" min="1" id="aura-ac-grade-sub-max" class="aura-ac-input" value="100" required />
						</div>
						<div>
							<label style="font-size:0.82rem;font-weight:600;"><?php esc_html_e( 'Estado', 'aura-suite' ); ?></label>
							<select id="aura-ac-grade-sub-status" class="aura-ac-select">
								<option value="passed"><?php esc_html_e( 'Aprobada', 'aura-suite' ); ?></option>
								<option value="retry"><?php esc_html_e( 'Reenviar / Corregir', 'aura-suite' ); ?></option>
								<option value="failed"><?php esc_html_e( 'Reprobada', 'aura-suite' ); ?></option>
							</select>
						</div>
					</div>
					<div>
						<label style="font-size:0.82rem;font-weight:600;"><?php esc_html_e( 'Retroalimentación para el estudiante', 'aura-suite' ); ?></label>
						<textarea id="aura-ac-grade-sub-feedback" class="aura-ac-textarea" rows="3"></textarea>
					</div>
					<button type="submit" class="aura-ac-btn aura-ac-btn-primary"><?php esc_html_e( 'Guardar calificación', 'aura-suite' ); ?></button>
				</form>
			</div>
		</div>

		<!-- Modal Evaluar Intento de Quiz -->
		<div class="aura-ac-modal-overlay" id="aura-ac-grade-quiz-modal" role="dialog" aria-modal="true">
			<div class="aura-ac-modal">
				<div class="aura-ac-modal-header">
					<h3 style="margin:0;"><?php esc_html_e( 'Revisar intento de quiz', 'aura-suite' ); ?></h3>
					<button type="button" class="aura-ac-btn aura-ac-btn-ghost aura-ac-btn-sm" data-close-modal="aura-ac-grade-quiz-modal">✕</button>
				</div>
				<form id="aura-ac-grade-quiz-form" style="display:flex;flex-direction:column;gap:12px;">
					<input type="hidden" id="aura-ac-grade-attempt-id" value="" />
					<div id="aura-ac-grade-quiz-questions"></div>
					<div>
						<label style="font-size:0.82rem;font-weight:600;"><?php esc_html_e( 'Comentarios del docente', 'aura-suite' ); ?></label>
						<textarea id="aura-ac-grade-quiz-feedback" class="aura-ac-textarea" rows="2"></textarea>
					</div>
					<button type="submit" class="aura-ac-btn aura-ac-btn-primary"><?php esc_html_e( 'Finalizar calificación', 'aura-suite' ); ?></button>
				</form>
			</div>
		</div>
	<?php endif; ?>

</div>
