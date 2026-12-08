<?php
/**
 * Plantilla: Aula Virtual Distraction-Free — Academia LMS
 * Usada por /academia/aula/{slug}/ y el shortcode [aura_academy_classroom].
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
if ( ! empty( $classroom_slug ) ) {
	$slug = sanitize_title( (string) $classroom_slug );
} elseif ( '' !== Aura_Academy_Frontend::get_route_slug() ) {
	$slug = Aura_Academy_Frontend::get_route_slug();
} else {
	$slug = sanitize_title( (string) get_query_var( 'aura_academy_classroom_slug' ) );
}

$uid    = get_current_user_id();
$course = '' !== $slug ? Aura_Academy_Courses::get_by_slug( $slug, true, $uid ?: null ) : null;
$is_staff = $course && $uid > 0 && ( Aura_Academy_Roles::is_admin( $uid ) || Aura_Academy_Roles::is_course_instructor( (int) $course->id, $uid ) );

if ( $course && 'published' !== $course->status && ! $is_staff ) {
	$course = null;
}

$enrollment = ( $course && $uid > 0 ) ? Aura_Academy_Enrollments::get_by_course_user( (int) $course->id, $uid ) : null;
$can_enter  = $course && (
	$is_staff
	|| 'open' === $course->access_mode
	|| ( $enrollment && in_array( $enrollment->status, array( 'active', 'completed' ), true ) )
);

$certificate = null;
if ( $enrollment && ! empty( $enrollment->certificate_id ) && class_exists( 'Aura_Academy_Certificates_Bridge' ) ) {
	$certificate = Aura_Academy_Certificates_Bridge::get_certificate_info( (int) $enrollment->certificate_id );
}

if ( $is_standalone ) :
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title><?php echo $course ? esc_html( $course->title . ' — ' . __( 'Aula Virtual', 'aura-suite' ) ) : esc_html__( 'Aula Virtual', 'aura-suite' ); ?></title>
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'aura-ac-classroom-page aura-system-page' ); ?>>
<?php
endif;

if ( ! $course ) : ?>
	<div class="aura-ac-classroom-root aura-ac-standalone-shell">
		<div class="aura-academy-app">
			<div class="aura-ac-topbar" style="margin-bottom:14px;justify-content:flex-end;">
				<?php if ( class_exists( 'Aura_Page_Manager' ) ) : ?>
					<?php echo Aura_Page_Manager::render_theme_toggle(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			</div>
			<div class="aura-ac-card" style="text-align:center;padding:48px 20px;margin-top:16px;">
				<h2><?php esc_html_e( 'Curso no encontrado', 'aura-suite' ); ?></h2>
				<p style="color:var(--ac-text-muted);"><?php esc_html_e( 'El aula solicitada no existe o el curso aún no está publicado.', 'aura-suite' ); ?></p>
				<a href="<?php echo esc_url( Aura_Academy_Frontend::get_catalog_url() ); ?>" class="aura-ac-btn aura-ac-btn-primary">
					← <?php esc_html_e( 'Ir al catálogo', 'aura-suite' ); ?>
				</a>
			</div>
		</div>
	</div>
<?php elseif ( ! $can_enter ) : ?>
	<div class="aura-ac-classroom-root aura-ac-standalone-shell" id="aura-academy-classroom-gate-shell">
		<div class="aura-academy-app" id="aura-academy-classroom-gate">
			<div class="aura-ac-card" style="max-width:480px;margin:48px auto;padding:28px;">
				<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
					<h2 style="margin:0;font-size:1.25rem;">🔒 <?php esc_html_e( 'Acceso al Aula Virtual', 'aura-suite' ); ?></h2>
					<?php if ( class_exists( 'Aura_Page_Manager' ) ) : ?>
						<?php echo Aura_Page_Manager::render_theme_toggle(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endif; ?>
				</div>
				<?php if ( 0 === $uid ) : ?>
					<p style="color:var(--ac-text-secondary);font-size:0.92rem;">
						<?php esc_html_e( 'Inicia sesión con tu cuenta de estudiante para ingresar a este curso.', 'aura-suite' ); ?>
					</p>
					<form id="aura-ac-quick-login-form" style="display:flex;flex-direction:column;gap:10px;margin-bottom:14px;">
						<input type="text" id="aura-ac-login-user" class="aura-ac-input" placeholder="<?php esc_attr_e( 'Usuario o correo', 'aura-suite' ); ?>" required />
						<input type="password" id="aura-ac-login-pass" class="aura-ac-input" placeholder="<?php esc_attr_e( 'Contraseña', 'aura-suite' ); ?>" required />
						<button type="submit" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-lg"><?php esc_html_e( 'Iniciar sesión', 'aura-suite' ); ?></button>
					</form>
				<?php else : ?>
					<p style="color:var(--ac-text-secondary);font-size:0.92rem;">
						<?php esc_html_e( 'Debes tener una matrícula activa para ingresar al Aula Virtual de este curso.', 'aura-suite' ); ?>
					</p>
				<?php endif; ?>
				<a href="<?php echo esc_url( Aura_Academy_Frontend::get_course_url( $course->slug ) ); ?>" class="aura-ac-btn aura-ac-btn-secondary aura-ac-btn-lg">
					← <?php esc_html_e( 'Ver ficha del curso', 'aura-suite' ); ?>
				</a>
			</div>
		</div>
	</div>
<?php else :
	$ordered_lessons  = array();
	$initial_lesson   = 0;
	$req_lesson_id    = absint( $_GET['leccion'] ?? $_GET['lesson'] ?? 0 );

	foreach ( ( $course->sections ?? array() ) as $sec ) {
		foreach ( ( $sec->lessons ?? array() ) as $les ) {
			if ( 'published' !== $les->status && ! $is_staff ) {
				continue;
			}
			$access = $les->drip_access ?? Aura_Academy_Courses::check_lesson_access( (int) $les->id, $uid );
			$les->drip_access = $access;
			$ordered_lessons[] = array(
				'id'           => (int) $les->id,
				'title'        => $les->title,
				'item_type'    => $les->item_type,
				'allowed'      => ! empty( $access['allowed'] ),
				'is_completed' => ! empty( $les->is_completed ),
			);
			if ( $req_lesson_id === (int) $les->id && ! empty( $access['allowed'] ) ) {
				$initial_lesson = (int) $les->id;
			}
			if ( 0 === $initial_lesson && ! empty( $access['allowed'] ) && empty( $les->is_completed ) ) {
				$initial_lesson = (int) $les->id;
			}
		}
	}
	if ( 0 === $initial_lesson && ! empty( $ordered_lessons ) ) {
		$initial_lesson = (int) $ordered_lessons[0]['id'];
	}

	$progress_pct   = $enrollment ? round( (float) $enrollment->progress_pct, 1 ) : 0;
	$is_completed   = $enrollment && 'completed' === $enrollment->status;
	$qna_enabled    = (bool) get_option( 'aura_academy_enable_qna', true );
	$course_url     = Aura_Academy_Frontend::get_course_url( $course->slug );

	$type_icons = array(
		'video'      => 'dashicons-video-alt3',
		'quiz'       => 'dashicons-forms',
		'assignment' => 'dashicons-media-document',
		'live_link'  => 'dashicons-admin-links',
		'lesson'     => 'dashicons-text-page',
	);

	$bootstrap = array(
		'courseId'        => (int) $course->id,
		'courseSlug'      => $course->slug,
		'courseTitle'     => $course->title,
		'accessMode'      => $course->access_mode,
		'completionMode'  => $course->completion_mode,
		'autocomplete'    => (bool) $course->autocomplete,
		'enrollmentId'    => $enrollment ? (int) $enrollment->id : 0,
		'enrollmentStatus'=> $enrollment ? $enrollment->status : '',
		'progressPct'     => $progress_pct,
		'isStaff'         => $is_staff,
		'qnaEnabled'      => $qna_enabled,
		'initialLessonId' => $initial_lesson,
		'orderedLessons'  => $ordered_lessons,
		'certificate'     => $certificate,
	);
	?>
	<div class="aura-ac-classroom-root" id="aura-academy-classroom">

		<!-- Header Distraction-Free -->
		<header class="aura-ac-player-header">
			<div class="aura-ac-player-header-left">
				<button type="button" id="aura-ac-toggle-sidebar" class="aura-ac-btn aura-ac-btn-ghost aura-ac-btn-sm" title="<?php esc_attr_e( 'Mostrar/ocultar temario', 'aura-suite' ); ?>">
					<span class="dashicons dashicons-menu-alt3"></span>
				</button>
				<a href="<?php echo esc_url( $course_url ); ?>" class="aura-ac-btn aura-ac-btn-ghost aura-ac-btn-sm">
					← <?php esc_html_e( 'Curso', 'aura-suite' ); ?>
				</a>
				<h1 class="aura-ac-player-course-title"><?php echo esc_html( $course->title ); ?></h1>
			</div>

			<div class="aura-ac-player-header-right">
				<?php if ( $enrollment || 'open' === $course->access_mode ) : ?>
					<div class="aura-ac-player-progress-pill">
						<div class="aura-ac-progress-track">
							<div class="aura-ac-progress-fill" id="aura-ac-progress-bar" style="width:<?php echo esc_attr( min( 100, max( 0, $progress_pct ) ) ); ?>%;"></div>
						</div>
						<span id="aura-ac-progress-pct"><?php echo esc_html( $progress_pct ); ?>%</span>
					</div>
				<?php endif; ?>
				<?php if ( class_exists( 'Aura_Page_Manager' ) ) : ?>
					<?php echo Aura_Page_Manager::render_theme_toggle(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			</div>
		</header>

		<div class="aura-ac-classroom-layout">

			<!-- Sidebar Temario (Drip & Progreso) -->
			<aside class="aura-ac-classroom-sidebar" id="aura-ac-classroom-sidebar" aria-label="<?php esc_attr_e( 'Temario del curso', 'aura-suite' ); ?>">
				<div class="aura-ac-sidebar-header">
					<span><?php esc_html_e( 'Contenido del curso', 'aura-suite' ); ?></span>
					<span style="font-size:0.78rem;color:var(--ac-text-muted);"><?php echo esc_html( count( $ordered_lessons ) . ' ' . __( 'clases', 'aura-suite' ) ); ?></span>
				</div>

				<?php foreach ( ( $course->sections ?? array() ) as $sec ) :
					$sec_lessons = array_filter( $sec->lessons ?? array(), fn( $l ) => 'published' === $l->status || $is_staff );
					if ( empty( $sec_lessons ) ) {
						continue;
					}
					?>
					<div class="aura-ac-sb-section">
						<div class="aura-ac-sb-section-title"><?php echo esc_html( $sec->title ); ?></div>
						<?php foreach ( $sec_lessons as $les ) :
							$lid       = (int) $les->id;
							$allowed   = ! empty( $les->drip_access['allowed'] );
							$done      = ! empty( $les->is_completed );
							$is_active = ( $lid === $initial_lesson );
							$icon      = $type_icons[ $les->item_type ] ?? 'dashicons-text-page';
							$dur       = Aura_Academy_Frontend::format_duration( (int) $les->duration_sec );
							$cls       = 'aura-ac-sb-lesson-btn';
							if ( $is_active ) {
								$cls .= ' is-active';
							}
							if ( $done ) {
								$cls .= ' is-completed';
							}
							if ( ! $allowed ) {
								$cls .= ' is-locked';
							}
							?>
							<button type="button"
							        class="<?php echo esc_attr( $cls ); ?>"
							        data-lesson-id="<?php echo esc_attr( $lid ); ?>"
							        data-allowed="<?php echo $allowed ? '1' : '0'; ?>"
							        <?php if ( ! $allowed ) : ?>
							            title="<?php echo esc_attr( $les->drip_access['reason'] ?? __( 'Bloqueado', 'aura-suite' ) ); ?>"
							        <?php endif; ?>>
								<span class="aura-ac-sb-status dashicons <?php echo ! $allowed ? 'dashicons-lock' : ( $done ? 'dashicons-yes-alt' : esc_attr( $icon ) ); ?>"></span>
								<span style="flex:1;min-width:0;">
									<span style="display:block;"><?php echo esc_html( $les->title ); ?></span>
									<span class="aura-ac-sb-lesson-meta">
										<?php if ( ! $allowed ) : ?>
											🔒 <?php echo esc_html( $les->drip_access['reason'] ?? __( 'Bloqueado por Drip', 'aura-suite' ) ); ?>
										<?php elseif ( $dur ) : ?>
											<?php echo esc_html( $dur ); ?>
										<?php endif; ?>
									</span>
								</span>
							</button>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
			</aside>

			<!-- Escenario Principal -->
			<main class="aura-ac-classroom-main">

				<!-- Banner de Certificado Obtenido (visible al 100% o si existe certificado) -->
				<div class="aura-ac-cert-banner" id="aura-ac-cert-banner" style="<?php echo ( $is_completed || $certificate || $progress_pct >= 100 ) ? '' : 'display:none;'; ?>">
					<div>
						<div style="font-weight:800;font-size:1.05rem;color:var(--ac-emerald-dark);">
							🎓 <?php esc_html_e( '¡Curso completado al 100%!', 'aura-suite' ); ?>
						</div>
						<div id="aura-ac-cert-meta" style="font-size:0.88rem;color:var(--ac-text-secondary);margin-top:2px;">
							<?php if ( $certificate ) : ?>
								<?php printf( esc_html__( 'Certificado emitido · Folio: %s', 'aura-suite' ), '<strong>' . esc_html( $certificate->folio ) . '</strong>' ); ?>
							<?php else : ?>
								<?php esc_html_e( 'Has cumplido los requisitos del curso.', 'aura-suite' ); ?>
							<?php endif; ?>
						</div>
					</div>
					<div style="display:flex;gap:8px;flex-wrap:wrap;" id="aura-ac-cert-actions">
						<?php if ( $certificate ) : ?>
							<a href="<?php echo esc_url( $certificate->download_url ); ?>" target="_blank" class="aura-ac-btn aura-ac-btn-emerald aura-ac-btn-sm">
								⬇ <?php esc_html_e( 'Descargar Certificado (PDF)', 'aura-suite' ); ?>
							</a>
							<?php if ( ! empty( $certificate->verify_url ) ) : ?>
								<a href="<?php echo esc_url( $certificate->verify_url ); ?>" target="_blank" class="aura-ac-btn aura-ac-btn-secondary aura-ac-btn-sm">
									🔍 <?php esc_html_e( 'Verificar QR', 'aura-suite' ); ?>
								</a>
							<?php endif; ?>
						<?php elseif ( ( $enrollment || ( 'open' === $course->access_mode && $uid > 0 ) ) && ! $is_completed ) : ?>
							<button type="button" id="aura-ac-complete-course-btn" class="aura-ac-btn aura-ac-btn-emerald aura-ac-btn-sm">
								🎓 <?php esc_html_e( 'Finalizar curso y generar certificado', 'aura-suite' ); ?>
							</button>
						<?php endif; ?>
					</div>
				</div>

				<!-- Estado de carga / bloqueo Drip -->
				<div id="aura-ac-lesson-loading" class="aura-ac-card" style="text-align:center;padding:42px;display:none;">
					<?php esc_html_e( 'Cargando lección…', 'aura-suite' ); ?>
				</div>

				<div id="aura-ac-lesson-locked-box" class="aura-ac-card" style="text-align:center;padding:42px;display:none;">
					<span class="dashicons dashicons-lock" style="font-size:44px;width:44px;height:44px;color:var(--ac-amber);"></span>
					<h2 style="margin:10px 0 6px;"><?php esc_html_e( 'Lección bloqueada', 'aura-suite' ); ?></h2>
					<p id="aura-ac-locked-reason" style="color:var(--ac-text-muted);margin:0;"></p>
				</div>

				<!-- Contenedor de Lección Activa -->
				<div id="aura-ac-lesson-workspace">
					<!-- Reproductor / Live Link -->
					<div id="aura-ac-media-stage"></div>

					<!-- Barra de acciones -->
					<div class="aura-ac-lesson-toolbar">
						<div>
							<h2 id="aura-ac-active-lesson-title" style="margin:0;font-size:1.25rem;"></h2>
							<span id="aura-ac-active-lesson-badge" class="aura-ac-badge aura-ac-badge-indigo" style="margin-top:4px;"></span>
						</div>
						<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
							<button type="button" id="aura-ac-prev-lesson" class="aura-ac-btn aura-ac-btn-secondary aura-ac-btn-sm">← <?php esc_html_e( 'Anterior', 'aura-suite' ); ?></button>
							<button type="button" id="aura-ac-complete-btn" class="aura-ac-btn aura-ac-btn-emerald aura-ac-btn-sm">
								✓ <?php esc_html_e( 'Completar lección', 'aura-suite' ); ?>
							</button>
							<button type="button" id="aura-ac-next-lesson" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm"><?php esc_html_e( 'Siguiente', 'aura-suite' ); ?> →</button>
						</div>
					</div>

					<!-- Pestañas de la Lección -->
					<div class="aura-ac-tabs-nav" role="tablist">
						<button type="button" class="aura-ac-tab-btn is-active" data-tab="content"><?php esc_html_e( 'Contenido', 'aura-suite' ); ?></button>
						<button type="button" class="aura-ac-tab-btn" data-tab="attachments" id="aura-ac-tab-btn-attachments" style="display:none;"><?php esc_html_e( 'Recursos adjuntos', 'aura-suite' ); ?></button>
						<button type="button" class="aura-ac-tab-btn" data-tab="quiz" id="aura-ac-tab-btn-quiz" style="display:none;"><?php esc_html_e( 'Cuestionario', 'aura-suite' ); ?></button>
						<button type="button" class="aura-ac-tab-btn" data-tab="assignment" id="aura-ac-tab-btn-assignment" style="display:none;"><?php esc_html_e( 'Entrega de tarea', 'aura-suite' ); ?></button>
						<?php if ( $qna_enabled ) : ?>
							<button type="button" class="aura-ac-tab-btn" data-tab="qna"><?php esc_html_e( 'Preguntas y Respuestas', 'aura-suite' ); ?></button>
						<?php endif; ?>
					</div>

					<div class="aura-ac-tab-panel is-active" id="aura-ac-panel-content">
						<div class="aura-ac-card" id="aura-ac-lesson-html"></div>
					</div>

					<div class="aura-ac-tab-panel" id="aura-ac-panel-attachments">
						<div class="aura-ac-card" id="aura-ac-attachments-list"></div>
					</div>

					<div class="aura-ac-tab-panel" id="aura-ac-panel-quiz">
						<div class="aura-ac-quiz-box" id="aura-ac-quiz-root"></div>
					</div>

					<div class="aura-ac-tab-panel" id="aura-ac-panel-assignment">
						<div class="aura-ac-card" id="aura-ac-assignment-root"></div>
					</div>

					<?php if ( $qna_enabled ) : ?>
						<div class="aura-ac-tab-panel" id="aura-ac-panel-qna">
							<div class="aura-ac-card">
								<form id="aura-ac-qna-form" style="margin-bottom:18px;">
									<label for="aura-ac-qna-message" style="display:block;font-weight:700;margin-bottom:6px;"><?php esc_html_e( '¿Tienes alguna duda sobre esta lección?', 'aura-suite' ); ?></label>
									<textarea id="aura-ac-qna-message" class="aura-ac-textarea" rows="3" placeholder="<?php esc_attr_e( 'Escribe tu pregunta para el docente…', 'aura-suite' ); ?>" required></textarea>
									<div style="margin-top:10px;">
										<button type="submit" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm"><?php esc_html_e( 'Publicar pregunta', 'aura-suite' ); ?></button>
									</div>
								</form>
								<div id="aura-ac-qna-list"></div>
							</div>
						</div>
					<?php endif; ?>
				</div>
			</main>
		</div>

		<script type="application/json" id="aura-ac-classroom-bootstrap"><?php echo wp_json_encode( $bootstrap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ); ?></script>
	</div>
<?php
endif;

if ( $is_standalone ) :
	wp_footer();
	?>
</body>
</html>
<?php
endif;
