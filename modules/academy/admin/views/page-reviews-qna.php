<?php
/**
 * Vista: Q&A y Reseñas — Academia LMS
 * Pestañas de preguntas Q&A sin resolver y moderación de reseñas.
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Aura_Academy_Roles' ) && ! Aura_Academy_Roles::can_grade() && ! Aura_Academy_Roles::can_view() ) {
	wp_die( esc_html__( 'No tienes permisos para moderar Q&A y reseñas.', 'aura-suite' ) );
}

$dashboard_url = admin_url( 'admin.php?page=aura-academy' );
?>
<div class="aura-app-wrapper aura-academy-qna-page">
<div class="wrap aura-app-context aura-academy-qna" id="aura-aca-reviews-qna-page">

	<?php
	if ( class_exists( 'Aura_UI' ) ) {
		Aura_UI::render_page_header(
			array(
				'title'    => __( 'Q&A y Reseñas de Cursos', 'aura-suite' ),
				'subtitle' => __( 'Responde dudas de los estudiantes en lecciones y modera las valoraciones y reseñas publicadas.', 'aura-suite' ),
				'icon'     => 'dashicons-format-chat',
				'variant'  => 'glass',
				'badges'   => array(
					array(
						'label'   => __( 'Interacción Estudiantil', 'aura-suite' ),
						'variant' => 'indigo',
					),
				),
				'actions'  => array(
					array(
						'label' => __( 'Dashboard', 'aura-suite' ),
						'url'   => $dashboard_url,
						'icon'  => 'dashicons-dashboard',
						'class' => 'btn btn-glass btn-lift',
					),
				),
			)
		);
	}
	?>

	<!-- Pestañas -->
	<div class="aura-glass-card aura-aca-tab-bar" role="tablist">
		<button type="button" class="aura-aca-tab-btn is-active" data-qna-tab="qna" role="tab" aria-selected="true">
			<span class="dashicons dashicons-format-chat"></span>
			<span><?php esc_html_e( 'Q&A de Lecciones', 'aura-suite' ); ?></span>
		</button>
		<button type="button" class="aura-aca-tab-btn" data-qna-tab="reviews" role="tab" aria-selected="false">
			<span class="dashicons dashicons-star-filled"></span>
			<span><?php esc_html_e( 'Moderación de Reseñas', 'aura-suite' ); ?></span>
		</button>
	</div>

	<!-- PANEL Q&A -->
	<div id="aca-panel-qna">
		<div class="aura-glass-card aura-filters-card aura-aca-filters-bar">
			<div class="aura-aca-filters-grid">
				<div class="input-group">
					<span class="input-group-text">📚</span>
					<select id="aca-qna-filter-course" class="form-select">
						<option value="0"><?php esc_html_e( 'Todos los cursos', 'aura-suite' ); ?></option>
					</select>
				</div>
				<div class="input-group">
					<span class="input-group-text">🚦</span>
					<select id="aca-qna-filter-resolved" class="form-select">
						<option value="0" selected><?php esc_html_e( 'Sin resolver', 'aura-suite' ); ?></option>
						<option value="1"><?php esc_html_e( 'Resueltas', 'aura-suite' ); ?></option>
						<option value=""><?php esc_html_e( 'Todas', 'aura-suite' ); ?></option>
					</select>
				</div>
			</div>
			<div class="aura-aca-filters-actions">
				<button type="button" id="aca-qna-filter-apply" class="btn btn-primary btn-shimmer">
					<span class="dashicons dashicons-search"></span>
					<span><?php esc_html_e( 'Filtrar', 'aura-suite' ); ?></span>
				</button>
			</div>
		</div>

		<div class="aura-glass-card aura-aca-table-card">
			<div class="aura-dt-wrapper">
				<table id="aura-aca-qna-table" class="aura-table aura-aca-table table-row-hover-lift widefat display responsive nowrap" style="width:100%;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Alumno', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Curso / Lección', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Pregunta', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Respuestas', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Estado', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Fecha', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Acciones', 'aura-suite' ); ?></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
			</div>
		</div>
	</div>

	<!-- PANEL RESEÑAS -->
	<div id="aca-panel-reviews" style="display:none;">
		<div class="aura-glass-card aura-filters-card aura-aca-filters-bar">
			<div class="aura-aca-filters-grid">
				<div class="input-group">
					<span class="input-group-text">📚</span>
					<select id="aca-rev-filter-course" class="form-select">
						<option value="0"><?php esc_html_e( 'Todos los cursos', 'aura-suite' ); ?></option>
					</select>
				</div>
				<div class="input-group">
					<span class="input-group-text">🚦</span>
					<select id="aca-rev-filter-status" class="form-select">
						<option value=""><?php esc_html_e( 'Todos los estados', 'aura-suite' ); ?></option>
						<option value="pending"><?php esc_html_e( 'Pendientes', 'aura-suite' ); ?></option>
						<option value="approved"><?php esc_html_e( 'Aprobadas', 'aura-suite' ); ?></option>
						<option value="rejected"><?php esc_html_e( 'Rechazadas', 'aura-suite' ); ?></option>
					</select>
				</div>
			</div>
			<div class="aura-aca-filters-actions">
				<button type="button" id="aca-rev-filter-apply" class="btn btn-primary btn-shimmer">
					<span class="dashicons dashicons-search"></span>
					<span><?php esc_html_e( 'Filtrar', 'aura-suite' ); ?></span>
				</button>
			</div>
		</div>

		<div class="aura-glass-card aura-aca-table-card">
			<div class="aura-dt-wrapper">
				<table id="aura-aca-reviews-table" class="aura-table aura-aca-table table-row-hover-lift widefat display responsive nowrap" style="width:100%;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Alumno', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Curso', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Calificación', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Comentario', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Estado', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Fecha', 'aura-suite' ); ?></th>
							<th><?php esc_html_e( 'Acciones', 'aura-suite' ); ?></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>
			</div>
		</div>
	</div>

</div>
</div>

<!-- ══ Modal: Responder Q&A ═══════════════════════════════════════════════ -->
<div id="aura-aca-qna-reply-modal" class="aura-aca-modal" style="display:none;" aria-hidden="true">
	<div class="aura-aca-modal-overlay" data-close-modal="aura-aca-qna-reply-modal"></div>
	<div class="aura-aca-modal-content" role="dialog" aria-modal="true" aria-labelledby="aura-aca-qna-reply-title">
		<div class="aura-aca-modal-header">
			<h2 id="aura-aca-qna-reply-title">
				<span class="dashicons dashicons-format-chat"></span>
				<span><?php esc_html_e( 'Responder Consulta', 'aura-suite' ); ?></span>
			</h2>
			<button type="button" class="aura-aca-modal-close" data-close-modal="aura-aca-qna-reply-modal" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>
		<form id="aura-aca-qna-reply-form" autocomplete="off">
			<input type="hidden" id="aca-qna-parent-id" value="">
			<input type="hidden" id="aca-qna-course-id" value="">
			<input type="hidden" id="aca-qna-lesson-id" value="">
			<div class="aura-aca-modal-body">
				<div class="aura-aca-form-section">
					<div id="aca-qna-original-meta" class="aura-aca-field-hint" style="margin-bottom:6px;"></div>
					<div id="aca-qna-original-message" style="font-weight:600;"></div>
				</div>
				<div id="aca-qna-thread-list" style="margin-bottom:14px;"></div>
				<div class="aura-aca-form-field">
					<label for="aca-qna-reply-message"><?php esc_html_e( 'Tu respuesta', 'aura-suite' ); ?> <span class="aura-aca-required">*</span></label>
					<textarea id="aca-qna-reply-message" class="form-control" rows="4" required placeholder="<?php esc_attr_e( 'Escribe una respuesta clara para el estudiante…', 'aura-suite' ); ?>"></textarea>
				</div>
				<label class="aura-aca-toggle">
					<input type="checkbox" id="aca-qna-mark-resolved" checked>
					<span class="aura-aca-toggle__track"></span>
					<span><?php esc_html_e( 'Marcar consulta como resuelta al enviar', 'aura-suite' ); ?></span>
				</label>
			</div>
			<div class="aura-aca-modal-footer">
				<button type="button" class="btn btn-secondary" data-close-modal="aura-aca-qna-reply-modal"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
				<button type="submit" class="btn btn-indigo btn-shimmer">
					<span class="dashicons dashicons-yes"></span>
					<span><?php esc_html_e( 'Enviar Respuesta', 'aura-suite' ); ?></span>
				</button>
			</div>
		</form>
	</div>
</div>
