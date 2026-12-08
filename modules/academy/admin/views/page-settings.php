<?php
/**
 * Vista: Configuración y Respaldos — Academia LMS
 * Ajustes generales, certificado por defecto, integración Finanzas AURA,
 * Google Drive para entregas y pestaña de Respaldos .ZIP (Aura_Portable_Bundle).
 *
 * @package    Aura_Business_Suite
 * @subpackage Academy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Aura_Academy_Roles' ) && ! Aura_Academy_Roles::can_settings() ) {
	wp_die( esc_html__( 'No tienes permisos para configurar Academia LMS.', 'aura-suite' ) );
}

global $wpdb;

// Opciones actuales
$module_name         = sanitize_text_field( (string) get_option( 'aura_academy_module_name', __( 'Academia LMS', 'aura-suite' ) ) );
$default_currency    = sanitize_text_field( (string) get_option( 'aura_academy_default_currency', get_option( 'aura_currency', 'USD' ) ) );
$default_comm_raw    = get_option( 'aura_academy_default_commission_pct', 70 );
$instructor_comm_raw = get_option( 'aura_academy_instructor_commission_pct', false );
$commission_pct      = (float) ( false !== $instructor_comm_raw ? $instructor_comm_raw : $default_comm_raw );
$enable_reviews      = (bool) get_option( 'aura_academy_enable_reviews', true );
$auto_approve_review = (bool) get_option( 'aura_academy_auto_approve_reviews', true );
$enable_qna          = (bool) get_option( 'aura_academy_enable_qna', true );
$audit_days          = (int) get_option( 'aura_academy_audit_retention_days', 365 );

$default_cert_tpl    = (int) get_option( 'aura_academy_default_certificate_template_id', 0 );
$auto_issue_cert     = (bool) get_option( 'aura_academy_auto_issue_certificate', true );

$fin_enabled         = (bool) get_option( 'aura_academy_fin_integration_enabled', false );
$fin_income_cat      = (int) get_option( 'aura_academy_fin_income_category_id', 0 );
$fin_expense_cat     = (int) get_option( 'aura_academy_fin_expense_category_id', 0 );
$fin_available       = class_exists( 'Aura_Academy_Financial_Bridge' ) && method_exists( 'Aura_Academy_Financial_Bridge', 'is_financial_active' )
	? Aura_Academy_Financial_Bridge::is_financial_active()
	: ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'aura_finance_transactions' ) ) === $wpdb->prefix . 'aura_finance_transactions' );

$use_gdrive          = (bool) get_option( 'aura_academy_use_google_drive', true );
$gdrive_folder       = sanitize_text_field( (string) get_option( 'aura_academy_drive_folder_name', 'Academia_LMS' ) );
$max_upload_mb       = (int) get_option( 'aura_academy_max_upload_mb', 10 );
$gdrive_ready        = class_exists( 'Aura_Drive_Manager' ) ? (bool) ( new Aura_Drive_Manager() )->is_ready() : false;
$gdrive_settings_url = admin_url( 'admin.php?page=aura-settings&tab=gdrive' );

$gw_allow_offline    = (bool) get_option( 'aura_academy_gateways_allow_offline', true );
$stripe_enabled      = (bool) get_option( 'aura_academy_stripe_enabled', false );
$stripe_mode         = sanitize_key( (string) get_option( 'aura_academy_stripe_mode', 'test' ) );
if ( ! in_array( $stripe_mode, array( 'test', 'live' ), true ) ) {
	$stripe_mode = 'test';
}
$stripe_test_pk      = trim( (string) get_option( 'aura_academy_stripe_test_publishable_key', '' ) );
$stripe_test_sk_mask = class_exists( 'Aura_Academy_Gateways_Manager' )
	? Aura_Academy_Gateways_Manager::mask_secret( (string) get_option( 'aura_academy_stripe_test_secret_key', '' ) )
	: '';
$stripe_test_wh_mask = class_exists( 'Aura_Academy_Gateways_Manager' )
	? Aura_Academy_Gateways_Manager::mask_secret( (string) get_option( 'aura_academy_stripe_test_webhook_secret', '' ) )
	: '';
$stripe_live_pk      = trim( (string) get_option( 'aura_academy_stripe_live_publishable_key', '' ) );
$stripe_live_sk_mask = class_exists( 'Aura_Academy_Gateways_Manager' )
	? Aura_Academy_Gateways_Manager::mask_secret( (string) get_option( 'aura_academy_stripe_live_secret_key', '' ) )
	: '';
$stripe_live_wh_mask = class_exists( 'Aura_Academy_Gateways_Manager' )
	? Aura_Academy_Gateways_Manager::mask_secret( (string) get_option( 'aura_academy_stripe_live_webhook_secret', '' ) )
	: '';
$stripe_webhook_url  = esc_url_raw( rest_url( 'aura/v1/academy/payments/stripe/webhook' ) );
$stripe_gw_ready     = class_exists( 'Aura_Academy_Gateways_Manager' ) && ( $gw_s = Aura_Academy_Gateways_Manager::get( 'stripe' ) ) ? $gw_s->is_ready() : false;

$cert_templates = array();
$t_cert_tpl = $wpdb->prefix . 'aura_certificate_templates';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_cert_tpl ) ) === $t_cert_tpl ) {
	$cert_templates = $wpdb->get_results( "SELECT id, name, is_default FROM `{$t_cert_tpl}` WHERE is_active = 1 ORDER BY is_default DESC, name ASC" ) ?: array();
}

$dashboard_url  = admin_url( 'admin.php?page=aura-academy' );
$global_mig_url = admin_url( 'admin.php?page=aura-settings&tab=migration' );

// Conteos para tab de Respaldos
$bk_courses     = 0;
$bk_lessons     = 0;
$bk_enrollments = 0;
$bk_orders      = 0;
$bk_submissions = 0;

if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'aura_academy_courses' ) ) === $wpdb->prefix . 'aura_academy_courses' ) {
	$bk_courses     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->prefix}aura_academy_courses` WHERE active = 1" );
	$bk_lessons     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->prefix}aura_academy_lessons`" );
	$bk_enrollments = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->prefix}aura_academy_enrollments`" );
	$bk_orders      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->prefix}aura_academy_orders`" );
	$bk_submissions = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->prefix}aura_academy_submissions`" );
}
?>
<div class="aura-app-wrapper aura-academy-settings-page">
<div class="wrap aura-app-context aura-academy-settings" id="aura-aca-settings-page">

	<?php
	if ( class_exists( 'Aura_UI' ) ) {
		Aura_UI::render_page_header(
			array(
				'title'    => __( 'Configuración y Respaldos — Academia LMS', 'aura-suite' ),
				'subtitle' => __( 'Configura parámetros académicos, certificados por defecto, integración financiera, entregas en Google Drive y copias de seguridad .ZIP.', 'aura-suite' ),
				'icon'     => 'dashicons-admin-settings',
				'variant'  => 'glass',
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

	<div class="aura-aca-settings-layout">
		<nav class="aura-glass-card aura-aca-settings-sidebar" role="tablist" aria-label="<?php esc_attr_e( 'Secciones de configuración', 'aura-suite' ); ?>">
			<div>
				<div class="aura-aca-settings-sidebar__label"><?php esc_html_e( 'Ajustes LMS', 'aura-suite' ); ?></div>
				<button type="button" role="tab" class="aura-aca-settings-tab is-active" data-aca-stab="tab-general" aria-selected="true">
					<span class="dashicons dashicons-admin-generic"></span>
					<span><?php esc_html_e( 'General', 'aura-suite' ); ?></span>
				</button>
				<button type="button" role="tab" class="aura-aca-settings-tab" data-aca-stab="tab-certificates" aria-selected="false">
					<span class="dashicons dashicons-awards"></span>
					<span><?php esc_html_e( 'Certificados', 'aura-suite' ); ?></span>
				</button>
				<button type="button" role="tab" class="aura-aca-settings-tab" data-aca-stab="tab-financial" aria-selected="false">
					<span class="dashicons dashicons-money-alt"></span>
					<span><?php esc_html_e( 'Finanzas AURA', 'aura-suite' ); ?></span>
				</button>
				<button type="button" role="tab" class="aura-aca-settings-tab" data-aca-stab="tab-payments" aria-selected="false">
					<span class="dashicons dashicons-cart"></span>
					<span><?php esc_html_e( 'Pasarelas de Pago', 'aura-suite' ); ?></span>
				</button>
				<button type="button" role="tab" class="aura-aca-settings-tab" data-aca-stab="tab-drive" aria-selected="false">
					<span class="dashicons dashicons-cloud-upload"></span>
					<span><?php esc_html_e( 'Google Drive y Entregas', 'aura-suite' ); ?></span>
				</button>
			</div>

			<?php if ( class_exists( 'Aura_Portable_Bundle' ) ) : ?>
			<div>
				<div class="aura-aca-settings-sidebar__label"><?php esc_html_e( 'Portabilidad', 'aura-suite' ); ?></div>
				<button type="button" role="tab" class="aura-aca-settings-tab" data-aca-stab="tab-backup" aria-selected="false">
					<span class="dashicons dashicons-database-export"></span>
					<span><?php esc_html_e( 'Respaldos .ZIP', 'aura-suite' ); ?></span>
				</button>
			</div>
			<?php endif; ?>
		</nav>

		<div class="aura-aca-settings-main">
			<form id="aura-aca-settings-form" autocomplete="off">

				<!-- TAB: General -->
				<div id="tab-general" class="aura-aca-settings-panel" role="tabpanel">
					<div class="aura-aca-stpanel-header">
						<span class="dashicons dashicons-admin-generic"></span>
						<div>
							<h2><?php esc_html_e( 'Configuración General de Academia', 'aura-suite' ); ?></h2>
							<p><?php esc_html_e( 'Identidad del módulo, moneda predeterminada, comisiones e interacción estudiantil.', 'aura-suite' ); ?></p>
						</div>
					</div>
					<div class="aura-glass-card aura-aca-stcard">
						<div class="aura-aca-strow">
							<label class="aura-aca-strow__label" for="aca_module_name"><?php esc_html_e( 'Nombre del módulo', 'aura-suite' ); ?></label>
							<div class="aura-aca-strow__control">
								<input type="text" id="aca_module_name" name="aura_academy_module_name" class="form-control" value="<?php echo esc_attr( $module_name ); ?>">
								<p class="description"><?php esc_html_e( 'Título visible en portales y notificaciones de Academia LMS.', 'aura-suite' ); ?></p>
							</div>
						</div>
						<div class="aura-aca-strow">
							<label class="aura-aca-strow__label" for="aca_default_currency"><?php esc_html_e( 'Moneda predeterminada', 'aura-suite' ); ?></label>
							<div class="aura-aca-strow__control">
								<input type="text" id="aca_default_currency" name="aura_academy_default_currency" class="form-control" style="max-width:160px;" value="<?php echo esc_attr( $default_currency ); ?>">
							</div>
						</div>
						<div class="aura-aca-strow">
							<label class="aura-aca-strow__label" for="aca_commission_pct"><?php esc_html_e( 'Comisión global de instructor (%)', 'aura-suite' ); ?></label>
							<div class="aura-aca-strow__control">
								<input type="number" id="aca_commission_pct" name="aura_academy_instructor_commission_pct" class="form-control" style="max-width:160px;" min="0" max="100" step="0.5" value="<?php echo esc_attr( $commission_pct ); ?>">
								<p class="description"><?php esc_html_e( 'Porcentaje aplicado por defecto cuando el co-instructor/instructor usa la comisión global.', 'aura-suite' ); ?></p>
							</div>
						</div>
						<div class="aura-aca-strow">
							<div class="aura-aca-strow__label"><?php esc_html_e( 'Habilitar Q&A en lecciones', 'aura-suite' ); ?></div>
							<div class="aura-aca-strow__control">
								<label class="aura-aca-toggle">
									<input type="checkbox" id="aca_enable_qna" name="aura_academy_enable_qna" value="1" <?php checked( $enable_qna ); ?>>
									<span class="aura-aca-toggle__track"></span>
									<span><?php esc_html_e( 'Permitir preguntas y respuestas dentro del Aula Virtual.', 'aura-suite' ); ?></span>
								</label>
							</div>
						</div>
						<div class="aura-aca-strow">
							<div class="aura-aca-strow__label"><?php esc_html_e( 'Habilitar Reseñas', 'aura-suite' ); ?></div>
							<div class="aura-aca-strow__control">
								<label class="aura-aca-toggle">
									<input type="checkbox" id="aca_enable_reviews" name="aura_academy_enable_reviews" value="1" <?php checked( $enable_reviews ); ?>>
									<span class="aura-aca-toggle__track"></span>
									<span><?php esc_html_e( 'Permitir calificaciones con estrellas y comentarios en cursos.', 'aura-suite' ); ?></span>
								</label>
							</div>
						</div>
						<div class="aura-aca-strow">
							<div class="aura-aca-strow__label"><?php esc_html_e( 'Auto-aprobar reseñas', 'aura-suite' ); ?></div>
							<div class="aura-aca-strow__control">
								<label class="aura-aca-toggle">
									<input type="checkbox" id="aca_auto_approve_reviews" name="aura_academy_auto_approve_reviews" value="1" <?php checked( $auto_approve_review ); ?>>
									<span class="aura-aca-toggle__track"></span>
									<span><?php esc_html_e( 'Si está desactivado, las reseñas pasan a cola de moderación en Q&A y Reseñas.', 'aura-suite' ); ?></span>
								</label>
							</div>
						</div>
						<div class="aura-aca-strow">
							<label class="aura-aca-strow__label" for="aca_audit_days"><?php esc_html_e( 'Retención de auditoría (días)', 'aura-suite' ); ?></label>
							<div class="aura-aca-strow__control">
								<input type="number" id="aca_audit_days" name="aura_academy_audit_retention_days" class="form-control" style="max-width:160px;" min="30" max="3650" value="<?php echo esc_attr( $audit_days ); ?>">
							</div>
						</div>
					</div>
				</div>

				<!-- TAB: Certificados -->
				<div id="tab-certificates" class="aura-aca-settings-panel" role="tabpanel" style="display:none;">
					<div class="aura-aca-stpanel-header">
						<span class="dashicons dashicons-awards"></span>
						<div>
							<h2><?php esc_html_e( 'Certificados Automáticos', 'aura-suite' ); ?></h2>
							<p><?php esc_html_e( 'Vinculación con el motor oficial de Certificados AURA (mPDF + QR verificable).', 'aura-suite' ); ?></p>
						</div>
					</div>
					<div class="aura-glass-card aura-aca-stcard">
						<div class="aura-aca-strow">
							<div class="aura-aca-strow__label"><?php esc_html_e( 'Emisión automática al 100%', 'aura-suite' ); ?></div>
							<div class="aura-aca-strow__control">
								<label class="aura-aca-toggle">
									<input type="checkbox" id="aca_auto_issue_cert" name="aura_academy_auto_issue_certificate" value="1" <?php checked( $auto_issue_cert ); ?>>
									<span class="aura-aca-toggle__track"></span>
									<span><?php esc_html_e( 'Emitir diploma oficial automáticamente cuando el alumno completa el curso.', 'aura-suite' ); ?></span>
								</label>
							</div>
						</div>
						<div class="aura-aca-strow">
							<label class="aura-aca-strow__label" for="aca_default_cert_tpl"><?php esc_html_e( 'Plantilla de certificado por defecto', 'aura-suite' ); ?></label>
							<div class="aura-aca-strow__control">
								<select id="aca_default_cert_tpl" name="aura_academy_default_certificate_template_id" class="form-select">
									<option value="0"><?php esc_html_e( '— Usar plantilla predeterminada de Certificados —', 'aura-suite' ); ?></option>
									<?php foreach ( $cert_templates as $tpl ) : ?>
									<option value="<?php echo esc_attr( $tpl->id ); ?>" <?php selected( $default_cert_tpl, (int) $tpl->id ); ?>>
										<?php echo esc_html( $tpl->name . ( ! empty( $tpl->is_default ) ? ' (' . __( 'Predeterminada', 'aura-suite' ) . ')' : '' ) ); ?>
									</option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Se usa cuando un curso no define una plantilla específica.', 'aura-suite' ); ?></p>
							</div>
						</div>
					</div>
				</div>

				<!-- TAB: Finanzas AURA -->
				<div id="tab-financial" class="aura-aca-settings-panel" role="tabpanel" style="display:none;">
					<div class="aura-aca-stpanel-header">
						<span class="dashicons dashicons-money-alt"></span>
						<div>
							<h2><?php esc_html_e( 'Integración con Finanzas AURA', 'aura-suite' ); ?></h2>
							<p><?php esc_html_e( 'Registra ingresos de matrículas pagadas y comisiones de instructores en el libro contable.', 'aura-suite' ); ?></p>
						</div>
					</div>
					<div class="aura-glass-card aura-aca-stcard">
						<div class="alert-card <?php echo $fin_available ? 'alert-success' : 'alert-warning'; ?>" style="margin-bottom:16px;">
							<?php if ( $fin_available ) : ?>
								<span><?php esc_html_e( 'Módulo Finanzas AURA detectado y listo para recibir movimientos automáticos.', 'aura-suite' ); ?></span>
							<?php else : ?>
								<span><?php esc_html_e( 'La tabla de transacciones financieras no está disponible todavía.', 'aura-suite' ); ?></span>
							<?php endif; ?>
						</div>
						<div class="aura-aca-strow">
							<div class="aura-aca-strow__label"><?php esc_html_e( 'Activar puente financiero', 'aura-suite' ); ?></div>
							<div class="aura-aca-strow__control">
								<label class="aura-aca-toggle">
									<input type="checkbox" id="aca_fin_enabled" name="aura_academy_fin_integration_enabled" value="1" <?php checked( $fin_enabled ); ?>>
									<span class="aura-aca-toggle__track"></span>
									<span><?php esc_html_e( 'Sincronizar órdenes pagadas con wp_aura_finance_transactions.', 'aura-suite' ); ?></span>
								</label>
							</div>
						</div>
						<div class="aura-aca-strow">
							<label class="aura-aca-strow__label" for="aca_fin_income_cat"><?php esc_html_e( 'Categoría de Ingresos (Cursos)', 'aura-suite' ); ?></label>
							<div class="aura-aca-strow__control">
								<select id="aca_fin_income_cat" name="aura_academy_fin_income_category_id" class="form-select" data-selected="<?php echo esc_attr( $fin_income_cat ); ?>">
									<option value="0"><?php esc_html_e( '— Seleccionar categoría de ingreso —', 'aura-suite' ); ?></option>
								</select>
							</div>
						</div>
						<div class="aura-aca-strow">
							<label class="aura-aca-strow__label" for="aca_fin_expense_cat"><?php esc_html_e( 'Categoría de Egresos (Comisiones)', 'aura-suite' ); ?></label>
							<div class="aura-aca-strow__control">
								<select id="aca_fin_expense_cat" name="aura_academy_fin_expense_category_id" class="form-select" data-selected="<?php echo esc_attr( $fin_expense_cat ); ?>">
									<option value="0"><?php esc_html_e( '— Sin registro automático de comisión —', 'aura-suite' ); ?></option>
								</select>
							</div>
						</div>
					</div>
				</div>

				<!-- TAB: Pasarelas de Pago -->
				<div id="tab-payments" class="aura-aca-settings-panel" role="tabpanel" style="display:none;">
					<div class="aura-aca-stpanel-header">
						<span class="dashicons dashicons-cart"></span>
						<div>
							<h2><?php esc_html_e( 'Pasarelas de Pago Online', 'aura-suite' ); ?></h2>
							<p><?php esc_html_e( 'Cobra automáticamente la inscripción a cursos mediante Stripe Checkout (en USD u otra moneda del curso) con activación instantánea e integración con Finanzas AURA.', 'aura-suite' ); ?></p>
						</div>
					</div>

					<div class="aura-glass-card aura-aca-stcard" style="margin-bottom:18px;">
						<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;flex-wrap:wrap;">
							<div style="display:flex;align-items:center;gap:10px;">
								<strong style="font-size:1.05rem;">💳 <?php esc_html_e( 'Stripe Checkout (Nativo)', 'aura-suite' ); ?></strong>
								<?php if ( $stripe_gw_ready ) : ?>
									<span class="badge badge-emerald"><?php echo 'live' === $stripe_mode ? esc_html__( 'Activo · Producción', 'aura-suite' ) : esc_html__( 'Activo · Pruebas', 'aura-suite' ); ?></span>
								<?php else : ?>
									<span class="badge badge-amber"><?php esc_html_e( 'Inactivo o pendiente de Secret Key', 'aura-suite' ); ?></span>
								<?php endif; ?>
							</div>
							<button type="button" id="aca_stripe_test_btn" class="btn btn-glass btn-sm">
								<span class="dashicons dashicons-yes"></span>
								<span><?php esc_html_e( 'Probar conexión Stripe', 'aura-suite' ); ?></span>
							</button>
						</div>

						<div class="aura-aca-strow">
							<div class="aura-aca-strow__label"><?php esc_html_e( 'Activar Stripe Checkout', 'aura-suite' ); ?></div>
							<div class="aura-aca-strow__control">
								<label class="aura-aca-toggle">
									<input type="checkbox" id="aca_stripe_enabled" name="aura_academy_stripe_enabled" value="1" <?php checked( $stripe_enabled ); ?>>
									<span class="aura-aca-toggle__track"></span>
									<span><?php esc_html_e( 'Habilitar botón de pago con tarjeta (Stripe) en la ficha de cursos de pago.', 'aura-suite' ); ?></span>
								</label>
							</div>
						</div>

						<div class="aura-aca-strow">
							<label class="aura-aca-strow__label" for="aca_stripe_mode"><?php esc_html_e( 'Entorno de Stripe', 'aura-suite' ); ?></label>
							<div class="aura-aca-strow__control">
								<select id="aca_stripe_mode" name="aura_academy_stripe_mode" class="form-select" style="max-width:260px;">
									<option value="test" <?php selected( $stripe_mode, 'test' ); ?>><?php esc_html_e( 'Pruebas (Test / Sandbox)', 'aura-suite' ); ?></option>
									<option value="live" <?php selected( $stripe_mode, 'live' ); ?>><?php esc_html_e( 'Producción (Live)', 'aura-suite' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Alterna entre credenciales de prueba y producción sin perder las llaves guardadas de cada entorno.', 'aura-suite' ); ?></p>
							</div>
						</div>

						<!-- Credenciales Test -->
						<div id="aca-stripe-box-test" style="<?php echo 'test' === $stripe_mode ? '' : 'display:none;'; ?>padding:14px;border-radius:10px;border:1px dashed var(--aura-border,#cbd5e1);margin:10px 0;">
							<div style="font-weight:700;margin-bottom:10px;">🧪 <?php esc_html_e( 'Credenciales de Prueba (Test / Sandbox)', 'aura-suite' ); ?></div>
							<div class="aura-aca-strow">
								<label class="aura-aca-strow__label" for="aca_stripe_test_pk"><?php esc_html_e( 'Publishable Key (Test)', 'aura-suite' ); ?></label>
								<div class="aura-aca-strow__control">
									<input type="text" id="aca_stripe_test_pk" class="form-control" placeholder="pk_test_..." value="<?php echo esc_attr( $stripe_test_pk ); ?>">
								</div>
							</div>
							<div class="aura-aca-strow">
								<label class="aura-aca-strow__label" for="aca_stripe_test_sk"><?php esc_html_e( 'Secret Key (Test)', 'aura-suite' ); ?></label>
								<div class="aura-aca-strow__control">
									<input type="password" id="aca_stripe_test_sk" class="form-control" autocomplete="new-password" placeholder="sk_test_..." value="<?php echo esc_attr( $stripe_test_sk_mask ); ?>">
								</div>
							</div>
							<div class="aura-aca-strow" style="margin-bottom:0;">
								<label class="aura-aca-strow__label" for="aca_stripe_test_wh"><?php esc_html_e( 'Webhook Signing Secret (Test)', 'aura-suite' ); ?></label>
								<div class="aura-aca-strow__control">
									<input type="password" id="aca_stripe_test_wh" class="form-control" autocomplete="new-password" placeholder="whsec_..." value="<?php echo esc_attr( $stripe_test_wh_mask ); ?>">
								</div>
							</div>
						</div>

						<!-- Credenciales Live -->
						<div id="aca-stripe-box-live" style="<?php echo 'live' === $stripe_mode ? '' : 'display:none;'; ?>padding:14px;border-radius:10px;border:1px solid rgba(16,185,129,0.4);margin:10px 0;">
							<div style="font-weight:700;margin-bottom:10px;">🚀 <?php esc_html_e( 'Credenciales de Producción (Live)', 'aura-suite' ); ?></div>
							<div class="aura-aca-strow">
								<label class="aura-aca-strow__label" for="aca_stripe_live_pk"><?php esc_html_e( 'Publishable Key (Live)', 'aura-suite' ); ?></label>
								<div class="aura-aca-strow__control">
									<input type="text" id="aca_stripe_live_pk" class="form-control" placeholder="pk_live_..." value="<?php echo esc_attr( $stripe_live_pk ); ?>">
								</div>
							</div>
							<div class="aura-aca-strow">
								<label class="aura-aca-strow__label" for="aca_stripe_live_sk"><?php esc_html_e( 'Secret Key (Live)', 'aura-suite' ); ?></label>
								<div class="aura-aca-strow__control">
									<input type="password" id="aca_stripe_live_sk" class="form-control" autocomplete="new-password" placeholder="sk_live_..." value="<?php echo esc_attr( $stripe_live_sk_mask ); ?>">
								</div>
							</div>
							<div class="aura-aca-strow" style="margin-bottom:0;">
								<label class="aura-aca-strow__label" for="aca_stripe_live_wh"><?php esc_html_e( 'Webhook Signing Secret (Live)', 'aura-suite' ); ?></label>
								<div class="aura-aca-strow__control">
									<input type="password" id="aca_stripe_live_wh" class="form-control" autocomplete="new-password" placeholder="whsec_..." value="<?php echo esc_attr( $stripe_live_wh_mask ); ?>">
								</div>
							</div>
						</div>

						<div class="aura-aca-strow" style="margin-top:14px;">
							<label class="aura-aca-strow__label" for="aca_stripe_webhook_url"><?php esc_html_e( 'Endpoint Webhook de Stripe', 'aura-suite' ); ?></label>
							<div class="aura-aca-strow__control">
								<div style="display:flex;gap:8px;align-items:center;">
									<input type="text" id="aca_stripe_webhook_url" class="form-control" readonly value="<?php echo esc_attr( $stripe_webhook_url ); ?>" style="font-family:monospace;font-size:12px;">
									<button type="button" id="aca_copy_stripe_webhook_btn" class="btn btn-glass btn-sm" style="white-space:nowrap;">
										<span class="dashicons dashicons-admin-page"></span>
										<span><?php esc_html_e( 'Copiar URL', 'aura-suite' ); ?></span>
									</button>
								</div>
								<p class="description">
									<?php esc_html_e( 'Copia esta URL en Stripe → Developers → Webhooks y suscríbete al menos al evento checkout.session.completed (y checkout.session.async_payment_succeeded).', 'aura-suite' ); ?>
								</p>
							</div>
						</div>
					</div>

					<div class="aura-glass-card aura-aca-stcard">
						<div class="aura-aca-strow">
							<div class="aura-aca-strow__label"><?php esc_html_e( 'Convivencia con pagos offline', 'aura-suite' ); ?></div>
							<div class="aura-aca-strow__control">
								<label class="aura-aca-toggle">
									<input type="checkbox" id="aca_gateways_allow_offline" name="aura_academy_gateways_allow_offline" value="1" <?php checked( $gw_allow_offline ); ?>>
									<span class="aura-aca-toggle__track"></span>
									<span><?php esc_html_e( 'Permitir también pagos offline (transferencia bancaria / efectivo) en la ficha del curso cuando haya una pasarela online activa.', 'aura-suite' ); ?></span>
								</label>
								<p class="description"><?php esc_html_e( 'Arquitectura extensible lista para conectar futuras pasarelas (Mercado Pago, PayPal o Wompi) mediante Aura_Academy_Gateway_Interface.', 'aura-suite' ); ?></p>
							</div>
						</div>
					</div>
				</div>

				<!-- TAB: Google Drive y Entregas -->
				<div id="tab-drive" class="aura-aca-settings-panel" role="tabpanel" style="display:none;">
					<div class="aura-aca-stpanel-header">
						<span class="dashicons dashicons-cloud-upload"></span>
						<div>
							<h2><?php esc_html_e( 'Google Drive y Entregas de Tareas', 'aura-suite' ); ?></h2>
							<p><?php esc_html_e( 'Almacenamiento de archivos enviados por alumnos en tareas del Aula Virtual.', 'aura-suite' ); ?></p>
						</div>
					</div>
					<div class="aura-glass-card aura-aca-stcard">
						<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;flex-wrap:wrap;">
							<?php if ( $gdrive_ready ) : ?>
								<span class="badge badge-emerald"><?php esc_html_e( '☁️ Google Drive Conectado', 'aura-suite' ); ?></span>
							<?php else : ?>
								<span class="badge badge-amber"><?php esc_html_e( 'Respaldo Local Protegido Activo', 'aura-suite' ); ?></span>
							<?php endif; ?>
							<a href="<?php echo esc_url( $gdrive_settings_url ); ?>" class="btn btn-glass btn-sm">
								<span class="dashicons dashicons-admin-links"></span>
								<span><?php esc_html_e( 'Configurar Google Drive Global', 'aura-suite' ); ?></span>
							</a>
						</div>
						<div class="aura-aca-strow">
							<div class="aura-aca-strow__label"><?php esc_html_e( 'Priorizar Google Drive', 'aura-suite' ); ?></div>
							<div class="aura-aca-strow__control">
								<label class="aura-aca-toggle">
									<input type="checkbox" id="aca_use_gdrive" name="aura_academy_use_google_drive" value="1" <?php checked( $use_gdrive ); ?>>
									<span class="aura-aca-toggle__track"></span>
									<span><?php esc_html_e( 'Subir entregas de tareas a Google Drive cuando la conexión esté lista (con fallback local seguro).', 'aura-suite' ); ?></span>
								</label>
							</div>
						</div>
						<div class="aura-aca-strow">
							<label class="aura-aca-strow__label" for="aca_gdrive_folder"><?php esc_html_e( 'Carpeta raíz en Google Drive', 'aura-suite' ); ?></label>
							<div class="aura-aca-strow__control">
								<input type="text" id="aca_gdrive_folder" name="aura_academy_drive_folder_name" class="form-control" style="max-width:280px;" value="<?php echo esc_attr( $gdrive_folder ); ?>">
							</div>
						</div>
						<div class="aura-aca-strow">
							<label class="aura-aca-strow__label" for="aca_max_upload_mb"><?php esc_html_e( 'Tamaño máximo por entrega (MB)', 'aura-suite' ); ?></label>
							<div class="aura-aca-strow__control">
								<input type="number" id="aca_max_upload_mb" name="aura_academy_max_upload_mb" class="form-control" style="max-width:160px;" min="1" max="100" value="<?php echo esc_attr( $max_upload_mb ); ?>">
							</div>
						</div>
					</div>
				</div>

				<!-- TAB: Respaldos .ZIP -->
				<?php if ( class_exists( 'Aura_Portable_Bundle' ) ) : ?>
				<div id="tab-backup" class="aura-aca-settings-panel" role="tabpanel" style="display:none;">
					<div class="aura-aca-stpanel-header">
						<span class="dashicons dashicons-database-export"></span>
						<div>
							<h2><?php esc_html_e( 'Respaldos y Migración de Academia LMS (.ZIP)', 'aura-suite' ); ?></h2>
							<p><?php esc_html_e( 'Exporta o restaura cursos, lecciones, quizzes, matrículas, entregas, órdenes, Q&A, reseñas y adjuntos en un paquete .ZIP autónomo.', 'aura-suite' ); ?></p>
						</div>
					</div>

					<div class="aura-glass-card aura-aca-stcard">
						<div class="aura-aca-backup-kpis">
							<div class="aura-aca-backup-kpi">
								<span><?php esc_html_e( 'Cursos activos', 'aura-suite' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $bk_courses ) ); ?></strong>
							</div>
							<div class="aura-aca-backup-kpi">
								<span><?php esc_html_e( 'Ítems / Lecciones', 'aura-suite' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $bk_lessons ) ); ?></strong>
							</div>
							<div class="aura-aca-backup-kpi">
								<span><?php esc_html_e( 'Matrículas', 'aura-suite' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $bk_enrollments ) ); ?></strong>
							</div>
							<div class="aura-aca-backup-kpi">
								<span><?php esc_html_e( 'Órdenes', 'aura-suite' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $bk_orders ) ); ?></strong>
							</div>
							<div class="aura-aca-backup-kpi">
								<span><?php esc_html_e( 'Entregas de tareas', 'aura-suite' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $bk_submissions ) ); ?></strong>
							</div>
						</div>

						<div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
							<button type="button" class="btn btn-primary btn-shimmer btn-lift" onclick="openAuraBundleModal('export', { presetModule: 'academy' })">
								<span class="dashicons dashicons-download"></span>
								<span><?php esc_html_e( 'Exportar Respaldo de Academia (.ZIP)', 'aura-suite' ); ?></span>
							</button>
							<button type="button" class="btn btn-emerald btn-shimmer btn-lift" onclick="openAuraBundleModal('import', { presetModule: 'academy' })">
								<span class="dashicons dashicons-upload"></span>
								<span><?php esc_html_e( 'Importar / Restaurar Respaldo (.ZIP)', 'aura-suite' ); ?></span>
							</button>
							<a href="<?php echo esc_url( $global_mig_url ); ?>" class="btn btn-glass btn-lift" style="margin-left:auto;">
								<span class="dashicons dashicons-admin-site-alt3"></span>
								<span><?php esc_html_e( 'Migración Global AURA →', 'aura-suite' ); ?></span>
							</a>
						</div>
					</div>

					<div class="aura-glass-card aura-aca-stcard" style="margin-top:18px;">
						<div class="aura-aca-stpanel-header" style="margin-bottom:12px;">
							<span class="dashicons dashicons-migrate"></span>
							<div>
								<h3 style="margin:0;"><?php esc_html_e( 'Importador Directo desde Tutor LMS (.ZIP / .JSON)', 'aura-suite' ); ?></h3>
								<p style="margin:4px 0 0;"><?php esc_html_e( 'Migra cursos, temas, lecciones, vídeos (YouTube/Vimeo/HTML5/VideoPress), portadas a la Biblioteca de Medios y quizzes desde un paquete exportado de Tutor LMS.', 'aura-suite' ); ?></p>
							</div>
						</div>
						<div class="aura-aca-form-grid">
							<div class="aura-aca-form-field">
								<label for="aca_tutor_import_file"><?php esc_html_e( 'Paquete .ZIP o archivo .JSON de curso', 'aura-suite' ); ?></label>
								<input type="file" id="aca_tutor_import_file" class="form-control" accept=".zip,.json">
							</div>
							<div class="aura-aca-form-field">
								<label for="aca_tutor_conflict"><?php esc_html_e( 'Si el curso ya existe (mismo slug)', 'aura-suite' ); ?></label>
								<select id="aca_tutor_conflict" class="form-select">
									<option value="update"><?php esc_html_e( 'Actualizar curso y currículum', 'aura-suite' ); ?></option>
									<option value="skip"><?php esc_html_e( 'Omitir si ya existe', 'aura-suite' ); ?></option>
									<option value="duplicate"><?php esc_html_e( 'Crear copia nueva', 'aura-suite' ); ?></option>
								</select>
							</div>
						</div>
						<div style="display:flex;gap:18px;flex-wrap:wrap;margin:10px 0 14px;">
							<label class="aura-aca-toggle">
								<input type="checkbox" id="aca_tutor_download_media" value="1" checked>
								<span class="aura-aca-toggle__track"></span>
								<span><?php esc_html_e( 'Descargar e importar imágenes/portadas a Biblioteca de Medios', 'aura-suite' ); ?></span>
							</label>
							<label class="aura-aca-toggle">
								<input type="checkbox" id="aca_tutor_import_enrollments" value="1">
								<span class="aura-aca-toggle__track"></span>
								<span><?php esc_html_e( 'Importar también alumnos y avance (enrollments.json)', 'aura-suite' ); ?></span>
							</label>
						</div>
						<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
							<button type="button" id="aura-aca-tutor-import-btn" class="btn btn-indigo btn-shimmer btn-lift">
								<span class="dashicons dashicons-database-import"></span>
								<span><?php esc_html_e( 'Importar desde Tutor LMS', 'aura-suite' ); ?></span>
							</button>
							<span class="spinner" id="aura-aca-tutor-import-spinner" style="float:none;"></span>
						</div>
						<div id="aura-aca-tutor-import-result" class="alert-card alert-success" style="display:none;margin-top:14px;"></div>
					</div>
				</div>
				<?php endif; ?>

				<!-- Barra de guardado -->
				<div class="aura-aca-settings-save-bar glass-frosted" id="aura-aca-settings-save-bar">
					<button type="submit" id="aura-aca-save-settings-btn" class="btn btn-indigo btn-shimmer btn-lift">
						<span class="dashicons dashicons-yes-alt"></span>
						<span><?php esc_html_e( 'Guardar Configuración', 'aura-suite' ); ?></span>
					</button>
					<span class="spinner" id="aura-aca-settings-spinner" style="float:none;"></span>
				</div>

			</form>
		</div>
	</div>

</div>
</div>

<?php
if ( class_exists( 'Aura_Portable_Bundle' ) && file_exists( AURA_PLUGIN_DIR . 'templates/common/portable-bundle-modal.php' ) ) {
	include AURA_PLUGIN_DIR . 'templates/common/portable-bundle-modal.php';
}
?>
