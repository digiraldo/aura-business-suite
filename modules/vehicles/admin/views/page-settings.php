<?php
/**
 * Vista: Configuración del Módulo de Vehículos — Fase 9 + Catálogos UX
 *
 * @package Aura_Business_Suite\Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! current_user_can( 'aura_vehicles_settings' ) && ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'No tienes permiso para acceder a esta página.', 'aura-suite' ) );
}

// ── Leer opciones actuales ──────────────────────────────────────
$km_interval    = (int) get_option( 'aura_vehicles_km_before_maintenance', 5000 );
$block_rental   = (bool) get_option( 'aura_vehicles_block_with_pending_maint', false );
$alert_emails   = sanitize_textarea_field( get_option( 'aura_vehicles_alert_emails', '' ) );
$rate_per_km    = (float) get_option( 'aura_vehicles_rate_per_km', 0 );
$audit_days     = (int) get_option( 'aura_vehicles_audit_retention_days', 365 );
$module_name    = sanitize_text_field( get_option( 'aura_vehicles_module_name', '' ) );

// Expediente Digital / Google Drive
$use_gdrive       = (bool) get_option( 'aura_vehicles_use_google_drive', true );
$gdrive_folder    = sanitize_text_field( get_option( 'aura_vehicles_drive_folder_name', 'Vehículos' ) );
$gdrive_status    = class_exists( 'Aura_Vehicle_Document_Manager' ) ? Aura_Vehicle_Document_Manager::get_drive_status() : array( 'ready' => false, 'settings_url' => admin_url( 'admin.php?page=aura-settings&tab=gdrive' ) );

// Visibilidad granular y saltos de odómetro
$admin_bypass_restricted = (bool) get_option( 'aura_vehicles_admin_bypass_restricted', true );
$maint_gap_default_mode  = sanitize_key( (string) get_option( 'aura_vehicles_maint_gap_default_mode', 'direct_adjust' ) );
if ( ! in_array( $maint_gap_default_mode, array( 'direct_adjust', 'auto_prior_trip' ), true ) ) {
    $maint_gap_default_mode = 'direct_adjust';
}
$maint_gap_default_label = sanitize_text_field( (string) get_option( 'aura_vehicles_maint_gap_default_label', __( 'Uso previo sin registrar (previo a mantenimiento)', 'aura-suite' ) ) );

// Fase 10 — integración financiera
$fin_enabled      = (bool) get_option( 'aura_vehicles_fin_integration_enabled', false );
$fin_income_cat   = (int) get_option( 'aura_vehicles_fin_income_category_id', 0 );
$fin_expense_cat  = (int) get_option( 'aura_vehicles_fin_expense_category_id', 0 );
$fin_sync_exp     = (bool) get_option( 'aura_vehicles_fin_sync_trip_expenses', false );
$fin_available    = class_exists( 'Aura_Vehicle_Financial_Bridge' )
                    && Aura_Vehicle_Financial_Bridge::is_financial_active();
$dashboard_url = admin_url( 'admin.php?page=aura-vehicles' );
$trips_url     = admin_url( 'admin.php?page=aura-vehicles-trips' );
?>
<div class="aura-app-wrapper aura-vehicles-settings-page">
<div class="wrap aura-app-context aura-vehicles-settings" id="aura-veh-settings-wrap">

    <?php
    if ( class_exists( 'Aura_UI' ) ) {
        Aura_UI::render_page_header( array(
            'title'    => __( 'Configuración de Flota', 'aura-suite' ),
            'subtitle' => __( 'Ajusta los parámetros de operación, alertas de mantenimiento, integración financiera y catálogos del módulo de Vehículos.', 'aura-suite' ),
            'icon'     => 'dashicons-admin-settings',
            'variant'  => 'glass',
            'badges'   => array(
                array(
                    'label'   => __( 'Parámetros del Módulo', 'aura-suite' ),
                    'variant' => 'indigo',
                    'tooltip' => __( 'Cambios aplicados vía REST API con almacenamiento seguro en opciones de WordPress', 'aura-suite' ),
                ),
            ),
            'actions'  => array(
                array(
                    'label' => __( 'Dashboard', 'aura-suite' ),
                    'url'   => $dashboard_url,
                    'icon'  => 'dashicons-dashboard',
                    'class' => 'btn btn-glass btn-lift',
                ),
                array(
                    'label' => __( 'Salidas', 'aura-suite' ),
                    'url'   => $trips_url,
                    'icon'  => 'dashicons-migrate',
                    'class' => 'btn btn-glass btn-lift',
                ),
            ),
        ) );
    }
    ?>

    <!-- Mensaje de resultado -->
    <div id="aura-veh-settings-notice" class="aura-veh-stnot alert-card" style="display:none;"></div>

    <!-- ── Layout: sidebar + contenido ────────────────────────── -->
    <div class="aura-veh-settings-layout">

        <!-- ── Sidebar de navegación Glassmorphic ────────────── -->
        <nav class="aura-glass-card aura-veh-settings-sidebar" role="tablist" aria-label="<?php esc_attr_e( 'Secciones de configuración', 'aura-suite' ); ?>">
            <div class="aura-veh-settings-sidebar__group">
                <div class="aura-veh-settings-sidebar__label"><?php esc_html_e( 'Configuración', 'aura-suite' ); ?></div>
                <button type="button" role="tab" class="aura-veh-settings-tab is-active" data-tab="tab-general" aria-selected="true">
                    <span class="dashicons dashicons-admin-generic"></span>
                    <?php esc_html_e( 'General', 'aura-suite' ); ?>
                </button>
                <button type="button" role="tab" class="aura-veh-settings-tab" data-tab="tab-operation" aria-selected="false">
                    <span class="dashicons dashicons-car"></span>
                    <?php esc_html_e( 'Operación', 'aura-suite' ); ?>
                </button>
                <button type="button" role="tab" class="aura-veh-settings-tab" data-tab="tab-audit" aria-selected="false">
                    <span class="dashicons dashicons-clipboard"></span>
                    <?php esc_html_e( 'Auditoría', 'aura-suite' ); ?>
                </button>
                <button type="button" role="tab" class="aura-veh-settings-tab" data-tab="tab-notif" aria-selected="false">
                    <span class="dashicons dashicons-bell"></span>
                    <?php esc_html_e( 'Notificaciones', 'aura-suite' ); ?>
                </button>
                <button type="button" role="tab" class="aura-veh-settings-tab" data-tab="tab-financial" aria-selected="false">
                    <span class="dashicons dashicons-money-alt"></span>
                    <?php esc_html_e( 'Integración Financiera', 'aura-suite' ); ?>
                </button>
            </div>
            <div class="aura-veh-settings-sidebar__group">
                <div class="aura-veh-settings-sidebar__label"><?php esc_html_e( 'Catálogos', 'aura-suite' ); ?></div>
                <button type="button" role="tab" class="aura-veh-settings-tab aura-veh-tab-catalog" data-tab="tab-destinations" data-catalog-type="destination" aria-selected="false">
                    <span class="dashicons dashicons-location"></span>
                    <?php esc_html_e( 'Destinos', 'aura-suite' ); ?>
                </button>
                <button type="button" role="tab" class="aura-veh-settings-tab aura-veh-tab-catalog" data-tab="tab-purposes" data-catalog-type="purpose" aria-selected="false">
                    <span class="dashicons dashicons-editor-help"></span>
                    <?php esc_html_e( 'Propósitos', 'aura-suite' ); ?>
                </button>
                <button type="button" role="tab" class="aura-veh-settings-tab aura-veh-tab-catalog" data-tab="tab-expenses" data-catalog-type="expense" aria-selected="false">
                    <span class="dashicons dashicons-money-alt"></span>
                    <?php esc_html_e( 'Gastos de Vehículo', 'aura-suite' ); ?>
                </button>
            </div>
            <?php if ( class_exists( 'Aura_Portable_Bundle' ) ) : ?>
            <div class="aura-veh-settings-sidebar__group">
                <div class="aura-veh-settings-sidebar__label"><?php esc_html_e( 'Portabilidad', 'aura-suite' ); ?></div>
                <button type="button" role="tab" class="aura-veh-settings-tab" data-tab="tab-backup" aria-selected="false">
                    <span class="dashicons dashicons-database-export"></span>
                    <?php esc_html_e( 'Respaldos / Migración', 'aura-suite' ); ?>
                </button>
            </div>
            <?php endif; ?>
        </nav><!-- /.aura-veh-settings-sidebar -->

        <!-- ── Paneles de contenido ─────────────────────────── -->
        <div class="aura-veh-settings-main">

    <div class="aura-veh-settings-body">

            <!-- ══ TAB: General ══════════════════════════════════════ -->
            <div id="tab-general" class="aura-veh-settings-panel" role="tabpanel">
                <div class="aura-veh-stpanel-header">
                    <span class="dashicons dashicons-admin-generic"></span>
                    <div>
                        <h2><?php esc_html_e( 'Configuración General', 'aura-suite' ); ?></h2>
                        <p><?php esc_html_e( 'Identidad y datos generales del módulo de flota.', 'aura-suite' ); ?></p>
                    </div>
                </div>
                <div class="aura-glass-card aura-veh-stcard">
                    <div class="aura-veh-strow">
                        <label class="aura-veh-strow__label" for="veh_module_name">
                            <?php esc_html_e( 'Nombre del módulo', 'aura-suite' ); ?>
                        </label>
                        <div class="aura-veh-strow__control">
                            <input type="text"
                                   id="veh_module_name"
                                   name="aura_vehicles_module_name"
                                   class="regular-text"
                                   value="<?php echo esc_attr( $module_name ); ?>"
                                   placeholder="<?php esc_attr_e( 'Gestión de Flota', 'aura-suite' ); ?>">
                            <p class="description"><?php esc_html_e( 'Nombre que aparece en encabezados y correos del módulo.', 'aura-suite' ); ?></p>
                        </div>
                    </div>
                </div>
            </div><!-- /tab-general -->

            <!-- ══ TAB: Operación ════════════════════════════════════ -->
            <div id="tab-operation" class="aura-veh-settings-panel" role="tabpanel" style="display:none;">
                <div class="aura-veh-stpanel-header">
                    <span class="dashicons dashicons-car"></span>
                    <div>
                        <h2><?php esc_html_e( 'Operación de la Flota', 'aura-suite' ); ?></h2>
                        <p><?php esc_html_e( 'Parámetros que controlan el comportamiento de las salidas y el mantenimiento.', 'aura-suite' ); ?></p>
                    </div>
                </div>
                <div class="aura-glass-card aura-veh-stcard">
                    <div class="aura-veh-strow">
                        <label class="aura-veh-strow__label aura-veh-label-flex" for="veh_rate_per_km">
                            <span><?php esc_html_e( 'Tarifa global por km', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Se aplica por defecto en nuevas rentas cuando el vehículo no tiene una tarifa propia configurada.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <div class="aura-veh-strow__control">
                            <div class="aura-veh-input-affix">
                                <span class="aura-veh-input-affix__prefix">$</span>
                                <input type="number"
                                       id="veh_rate_per_km"
                                       name="aura_vehicles_rate_per_km"
                                       class="small-text"
                                       min="0" step="0.01"
                                       value="<?php echo esc_attr( number_format( $rate_per_km, 2, '.', '' ) ); ?>">
                                <span class="aura-veh-input-affix__suffix">/ km</span>
                            </div>
                            <p class="description"><?php esc_html_e( 'Tarifa predeterminada para salidas tipo rental (se puede sobrescribir por salida).', 'aura-suite' ); ?></p>
                        </div>
                    </div>
                    <div class="aura-veh-strow">
                        <label class="aura-veh-strow__label aura-veh-label-flex" for="veh_km_interval">
                            <span><?php esc_html_e( 'Km entre mantenimientos', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Umbral de kilometraje usado por el monitor diario para disparar alertas preventivas.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <div class="aura-veh-strow__control">
                            <div class="aura-veh-input-affix">
                                <input type="number"
                                       id="veh_km_interval"
                                       name="aura_vehicles_km_before_maintenance"
                                       class="small-text"
                                       min="100" step="100"
                                       value="<?php echo esc_attr( $km_interval ); ?>">
                                <span class="aura-veh-input-affix__suffix">km</span>
                            </div>
                            <p class="description"><?php esc_html_e( 'Intervalo de kilometraje para generar alertas de mantenimiento. Predeterminado: 5.000 km.', 'aura-suite' ); ?></p>
                        </div>
                    </div>
                    <div class="aura-veh-strow">
                        <div class="aura-veh-strow__label aura-veh-label-flex">
                            <span><?php esc_html_e( 'Bloquear rental con mantenimiento vencido', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Impide alquilar un vehículo si superó el intervalo de mantenimiento sin registrar revisión.', 'aura-suite' ); ?>">?</span>
                        </div>
                        <div class="aura-veh-strow__control">
                            <label class="aura-veh-toggle">
                                <input type="checkbox"
                                       id="veh_block_rental"
                                       name="aura_vehicles_block_with_pending_maint"
                                       value="1"
                                       <?php checked( $block_rental ); ?>>
                                <span class="aura-veh-toggle__track"></span>
                                <span class="aura-veh-toggle__label"><?php esc_html_e( 'No permitir registrar salidas tipo rental si el vehículo tiene mantenimiento vencido.', 'aura-suite' ); ?></span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Tarjeta: Expediente Digital y Almacenamiento en Nube (Google Drive) -->
                <div class="aura-glass-card aura-veh-stcard" style="margin-top:18px;">
                    <h3 class="aura-veh-stcard__title" style="margin-top:0;display:flex;align-items:center;gap:8px;">
                        <span class="dashicons dashicons-cloud-upload"></span>
                        <?php esc_html_e( 'Expediente Digital y Nube (Google Drive)', 'aura-suite' ); ?>
                        <?php if ( ! empty( $gdrive_status['ready'] ) ) : ?>
                            <span class="badge badge-emerald" style="margin-left:auto;"><?php esc_html_e( '☁️ Google Drive Conectado', 'aura-suite' ); ?></span>
                        <?php else : ?>
                            <span class="badge badge-amber" style="margin-left:auto;"><?php esc_html_e( 'Respaldo Local Activo', 'aura-suite' ); ?></span>
                        <?php endif; ?>
                    </h3>
                    <div class="aura-veh-strow">
                        <div class="aura-veh-strow__label aura-veh-label-flex">
                            <span><?php esc_html_e( 'Priorizar Google Drive', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Sube comprobantes de compras, accesorios, reparaciones y mantenimientos primero a Google Drive sincronizado; si no está disponible usa carpeta local protegida.', 'aura-suite' ); ?>">?</span>
                        </div>
                        <div class="aura-veh-strow__control">
                            <label class="aura-veh-toggle">
                                <input type="checkbox"
                                       id="veh_use_google_drive"
                                       name="aura_vehicles_use_google_drive"
                                       value="1"
                                       <?php checked( $use_gdrive ); ?>>
                                <span class="aura-veh-toggle__track"></span>
                                <span class="aura-veh-toggle__label"><?php esc_html_e( 'Priorizar almacenamiento en la nube de Google Drive sincronizada para comprobantes y documentos de vehículos.', 'aura-suite' ); ?></span>
                            </label>
                            <p class="description" style="margin-top:6px;">
                                <?php if ( ! empty( $gdrive_status['ready'] ) ) : ?>
                                    <?php esc_html_e( 'Estado global: Google Drive listo y autenticado.', 'aura-suite' ); ?>
                                <?php else : ?>
                                    <?php esc_html_e( 'Estado global: Google Drive aún no está configurado en AURA (se usará almacenamiento local protegido como respaldo).', 'aura-suite' ); ?>
                                <?php endif; ?>
                                <a href="<?php echo esc_url( $gdrive_status['settings_url'] ); ?>" style="margin-left:6px;font-weight:600;">
                                    <?php esc_html_e( 'Configurar Google Drive en AURA →', 'aura-suite' ); ?>
                                </a>
                            </p>
                        </div>
                    </div>
                    <div class="aura-veh-strow">
                        <label class="aura-veh-strow__label aura-veh-label-flex" for="veh_drive_folder_name">
                            <span><?php esc_html_e( 'Carpeta en Google Drive', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Subcarpeta raíz donde se organizarán automáticamente los documentos por Año/Mes.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <div class="aura-veh-strow__control">
                            <input type="text"
                                   id="veh_drive_folder_name"
                                   name="aura_vehicles_drive_folder_name"
                                   class="regular-text"
                                   maxlength="80"
                                   value="<?php echo esc_attr( $gdrive_folder ); ?>"
                                   placeholder="Vehículos">
                            <p class="description"><?php esc_html_e( 'Estructura en Drive: [Carpeta]/[Año]/[Mes]/PLACA_archivo. Predeterminado: Vehículos.', 'aura-suite' ); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Tarjeta: Mantenimientos, Odómetro y Visibilidad Privada -->
                <div class="aura-glass-card aura-veh-stcard" style="margin-top:18px;">
                    <h3 class="aura-veh-stcard__title" style="margin-top:0;display:flex;align-items:center;gap:8px;">
                        <span class="dashicons dashicons-shield"></span>
                        <?php esc_html_e( 'Odómetro en Mantenimientos y Visibilidad Granular', 'aura-suite' ); ?>
                    </h3>
                    <div class="aura-veh-strow">
                        <label class="aura-veh-strow__label aura-veh-label-flex" for="veh_maint_gap_default_mode">
                            <span><?php esc_html_e( 'Salto de odómetro predeterminado', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Opción preseleccionada cuando un mantenimiento tiene un kilometraje superior al último registrado sin salidas intermedias.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <div class="aura-veh-strow__control">
                            <select id="veh_maint_gap_default_mode" name="aura_vehicles_maint_gap_default_mode" class="regular-text">
                                <option value="direct_adjust" <?php selected( $maint_gap_default_mode, 'direct_adjust' ); ?>>
                                    <?php esc_html_e( 'Ajustar odómetro directamente (sin crear viajes artificiales — Recomendado)', 'aura-suite' ); ?>
                                </option>
                                <option value="auto_prior_trip" <?php selected( $maint_gap_default_mode, 'auto_prior_trip' ); ?>>
                                    <?php esc_html_e( 'Generar registro previo predeterminado (Salida cerrada "Otro")', 'aura-suite' ); ?>
                                </option>
                            </select>
                            <p class="description"><?php esc_html_e( 'El operador podrá confirmar o cambiar esta opción directamente en el modal de mantenimiento.', 'aura-suite' ); ?></p>
                        </div>
                    </div>
                    <div class="aura-veh-strow">
                        <label class="aura-veh-strow__label aura-veh-label-flex" for="veh_maint_gap_default_label">
                            <span><?php esc_html_e( 'Etiqueta del registro previo', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Descripción predeterminada cuando se elige generar una salida previa automática para cuadrar el odómetro.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <div class="aura-veh-strow__control">
                            <input type="text"
                                   id="veh_maint_gap_default_label"
                                   name="aura_vehicles_maint_gap_default_label"
                                   class="regular-text"
                                   maxlength="180"
                                   value="<?php echo esc_attr( $maint_gap_default_label ); ?>"
                                   placeholder="<?php esc_attr_e( 'Uso previo sin registrar (previo a mantenimiento)', 'aura-suite' ); ?>">
                        </div>
                    </div>
                    <div class="aura-veh-strow">
                        <div class="aura-veh-strow__label aura-veh-label-flex">
                            <span><?php esc_html_e( 'Super Admin ve vehículos privados', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Permite a usuarios con permiso manage_options ver todos los vehículos personales/restringidos para soporte o respaldo. Desactívalo si prefieres ocultar los vehículos privados en tu vista diaria.', 'aura-suite' ); ?>">?</span>
                        </div>
                        <div class="aura-veh-strow__control">
                            <label class="aura-veh-toggle">
                                <input type="checkbox"
                                       id="veh_admin_bypass_restricted"
                                       name="aura_vehicles_admin_bypass_restricted"
                                       value="1"
                                       <?php checked( $admin_bypass_restricted ); ?>>
                                <span class="aura-veh-toggle__track"></span>
                                <span class="aura-veh-toggle__label"><?php esc_html_e( 'Permitir a Super Administradores (manage_options) ver vehículos personales o de acceso restringido.', 'aura-suite' ); ?></span>
                            </label>
                        </div>
                    </div>
                </div>
            </div><!-- /tab-operation -->

            <!-- ══ TAB: Auditoría ════════════════════════════════════ -->
            <div id="tab-audit" class="aura-veh-settings-panel" role="tabpanel" style="display:none;">
                <div class="aura-veh-stpanel-header">
                    <span class="dashicons dashicons-clipboard"></span>
                    <div>
                        <h2><?php esc_html_e( 'Retención de Auditoría', 'aura-suite' ); ?></h2>
                        <p><?php esc_html_e( 'Define cuánto tiempo se conservan los registros de auditoría.', 'aura-suite' ); ?></p>
                    </div>
                </div>
                <div class="aura-glass-card aura-veh-stcard">
                    <div class="aura-veh-strow">
                        <label class="aura-veh-strow__label aura-veh-label-flex" for="veh_audit_days">
                            <span><?php esc_html_e( 'Retención de logs', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Antigüedad sugerida al depurar registros desde la pantalla de Auditoría.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <div class="aura-veh-strow__control">
                            <div class="aura-veh-input-affix">
                                <input type="number"
                                       id="veh_audit_days"
                                       name="aura_vehicles_audit_retention_days"
                                       class="small-text"
                                       min="30" max="3650" step="1"
                                       value="<?php echo esc_attr( $audit_days ); ?>">
                                <span class="aura-veh-input-affix__suffix"><?php esc_html_e( 'días', 'aura-suite' ); ?></span>
                            </div>
                            <p class="description"><?php esc_html_e( 'Los logs de auditoría más antiguos que este valor se podrán eliminar desde la página de Auditoría. Predeterminado: 365 días.', 'aura-suite' ); ?></p>
                        </div>
                    </div>
                </div>
                <div class="aura-veh-info-box" style="margin-top:16px;">
                    <strong><?php esc_html_e( 'Nota:', 'aura-suite' ); ?></strong>
                    <?php esc_html_e( 'La limpieza manual de logs se realiza desde la página de Auditoría usando el botón "Limpiar logs antiguos". Esta opción define el valor predeterminado que aparece en ese diálogo.', 'aura-suite' ); ?>
                </div>
            </div><!-- /tab-audit -->

            <!-- ══ TAB: Notificaciones ════════════════════════════════ -->
            <div id="tab-notif" class="aura-veh-settings-panel" role="tabpanel" style="display:none;">
                <div class="aura-veh-stpanel-header">
                    <span class="dashicons dashicons-bell"></span>
                    <div>
                        <h2><?php esc_html_e( 'Notificaciones de Mantenimiento', 'aura-suite' ); ?></h2>
                        <p><?php esc_html_e( 'Correos adicionales que recibirán alertas de mantenimiento (además de los usuarios con permiso <code>aura_vehicles_alerts</code>). Se incluirá automáticamente la información del próximo servicio estimado.', 'aura-suite' ); ?></p>
                    </div>
                </div>
                <div class="aura-glass-card aura-veh-stcard">
                    <div class="aura-veh-strow">
                        <label class="aura-veh-strow__label aura-veh-label-flex" for="veh_alert_emails">
                            <span><?php esc_html_e( 'Correos adicionales', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Destinatarios extra que recibirán correos de alertas de mantenimiento junto al personal autorizado.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <div class="aura-veh-strow__control">
                            <textarea id="veh_alert_emails"
                                      name="aura_vehicles_alert_emails"
                                      rows="4"
                                      class="form-control large-text"
                                      placeholder="correo1@ejemplo.com, correo2@ejemplo.com"><?php echo esc_textarea( $alert_emails ); ?></textarea>
                            <p class="description"><?php esc_html_e( 'Uno o varios correos separados por coma o salto de línea.', 'aura-suite' ); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Información sobre contenido de notificaciones -->
                <div class="alert-card alert-info aura-veh-stcard-info" style="margin-top:16px;display:block;">
                    <h3 class="aura-veh-stcard__title alert-title" style="margin-bottom:8px;">
                        <span class="dashicons dashicons-info-outline" style="vertical-align:middle;margin-right:6px;"></span>
                        <?php esc_html_e( 'Información en notificaciones', 'aura-suite' ); ?>
                    </h3>
                    <p class="description" style="margin:0;">
                        <?php esc_html_e( 'Las notificaciones de mantenimiento incluyen automáticamente:', 'aura-suite' ); ?>
                    </p>
                    <ul style="margin:8px 0 0 20px;list-style:disc;">
                        <li><?php esc_html_e( 'Información del vehículo (placa, marca, modelo)', 'aura-suite' ); ?></li>
                        <li><?php esc_html_e( 'Tipo y subtipo de mantenimiento', 'aura-suite' ); ?></li>
                        <li><?php esc_html_e( 'Odómetro actual (retorno)', 'aura-suite' ); ?></li>
                        <li><?php esc_html_e( 'Próximo servicio estimado (Odómetro retorno + Intervalo km)', 'aura-suite' ); ?></li>
                        <li><?php esc_html_e( 'Costo real del mantenimiento', 'aura-suite' ); ?></li>
                        <li><?php esc_html_e( 'Responsable y área asignada', 'aura-suite' ); ?></li>
                    </ul>
                </div>

                <!-- Prueba de alerta manual -->
                <div class="aura-glass-card aura-veh-stcard" style="margin-top:16px;">
                    <h3 class="aura-veh-stcard__title"><?php esc_html_e( 'Prueba de alerta', 'aura-suite' ); ?></h3>
                    <p class="description"><?php esc_html_e( 'Ejecuta la revisión de mantenimiento ahora mismo (equivale al cron diario).', 'aura-suite' ); ?></p>
                    <button type="button" id="aura-veh-run-alerts-now" class="btn btn-secondary btn-lift">
                        <span class="dashicons dashicons-controls-play"></span>
                        <span><?php esc_html_e( 'Ejecutar revisión ahora', 'aura-suite' ); ?></span>
                    </button>
                    <span id="aura-veh-alerts-result" class="aura-veh-alerts-result" style="margin-left:12px;font-style:italic;"></span>
                </div>
            </div><!-- /tab-notif -->

            <!-- ══ TAB: Integración Financiera ══════════════════════════ -->
            <div id="tab-financial" class="aura-veh-settings-panel" role="tabpanel" style="display:none;">
                <div class="aura-veh-stpanel-header">
                    <span class="dashicons dashicons-money-alt"></span>
                    <div>
                        <h2><?php esc_html_e( 'Integración con Módulo Financiero', 'aura-suite' ); ?></h2>
                        <p><?php esc_html_e( 'Sincroniza ingresos y costos de vehículos con el módulo Financial. Solo disponible si el módulo Financial está activo y configurado.', 'aura-suite' ); ?></p>
                    </div>
                </div>

                <?php if ( ! class_exists( 'Aura_Financial_Transactions' ) ) : ?>
                <div class="alert-card alert-warning" style="margin:0 0 20px;">
                    <span class="alert-icon">⚠️</span>
                    <p style="margin:0;"><?php esc_html_e( 'El módulo Financial no está disponible. Activa y configura el Módulo Financial de Aura Suite para habilitar esta integración.', 'aura-suite' ); ?></p>
                </div>
                <?php endif; ?>

                <div class="aura-glass-card aura-veh-stcard">
                    <div class="aura-veh-strow">
                        <div class="aura-veh-strow__label aura-veh-label-flex">
                            <span><?php esc_html_e( 'Habilitar integración', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Conecta el cierre de rentas, mantenimientos y gastos con las transacciones pendientes del Módulo Financiero.', 'aura-suite' ); ?>">?</span>
                        </div>
                        <div class="aura-veh-strow__control">
                            <label class="aura-veh-toggle">
                                <input type="checkbox"
                                       id="veh_fin_enabled"
                                       name="aura_vehicles_fin_integration_enabled"
                                       value="1"
                                       <?php checked( $fin_enabled ); ?>>
                                <span class="aura-veh-toggle__track"></span>
                                <span class="aura-veh-toggle__label"><?php esc_html_e( 'Crear automáticamente transacciones en el módulo Financial al cerrar salidas.', 'aura-suite' ); ?></span>
                            </label>
                        </div>
                    </div>
                    <div class="aura-veh-strow">
                        <label class="aura-veh-strow__label aura-veh-label-flex" for="veh_fin_income_cat">
                            <span><?php esc_html_e( 'Categoría de ingreso (rental)', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Categoría contable del Módulo Financiero donde se asentarán los cobros por renta.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <div class="aura-veh-strow__control">
                            <select id="veh_fin_income_cat"
                                    name="aura_vehicles_fin_income_category_id"
                                    class="regular-text">
                                <option value="0"><?php esc_html_e( '— Cargando... —', 'aura-suite' ); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e( 'Categoría que se usará al crear la transacción de ingreso cuando se cierra una salida tipo rental.', 'aura-suite' ); ?></p>
                        </div>
                    </div>
                    <div class="aura-veh-strow">
                        <label class="aura-veh-strow__label aura-veh-label-flex" for="veh_fin_expense_cat">
                            <span><?php esc_html_e( 'Categoría de egreso (gastos/mant.)', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Categoría contable usada para egresos por taller o gastos operativos de ruta.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <div class="aura-veh-strow__control">
                            <select id="veh_fin_expense_cat"
                                    name="aura_vehicles_fin_expense_category_id"
                                    class="regular-text">
                                <option value="0"><?php esc_html_e( '— Cargando... —', 'aura-suite' ); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e( 'Categoría que se usará al crear la transacción de egreso cuando se cierra una salida tipo mantenimiento.', 'aura-suite' ); ?></p>
                        </div>
                    </div>
                    <div class="aura-veh-strow">
                        <div class="aura-veh-strow__label"><?php esc_html_e( 'Sincronizar gastos del trip', 'aura-suite' ); ?></div>
                        <div class="aura-veh-strow__control">
                            <label class="aura-veh-toggle">
                                <input type="checkbox"
                                       id="veh_fin_sync_expenses"
                                       name="aura_vehicles_fin_sync_trip_expenses"
                                       value="1"
                                       <?php checked( $fin_sync_exp ); ?>>
                                <span class="aura-veh-toggle__track"></span>
                                <span class="aura-veh-toggle__label"><?php esc_html_e( 'Crear una transacción de egreso por cada gasto detallado registrado en la salida (combustible, peajes, etc.). Se usará la misma categoría de egreso configurada arriba.', 'aura-suite' ); ?></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="aura-veh-info-box" style="margin-top:16px;">
                    <strong><?php esc_html_e( 'Nota:', 'aura-suite' ); ?></strong>
                    <?php esc_html_e( 'Las transacciones se crean con estado pendiente para que sigan el flujo normal de aprobación del módulo Financial. Solo se crean si la categoría seleccionada existe y está activa.', 'aura-suite' ); ?>
                </div>
            </div><!-- /tab-financial -->

            <!-- ══ TAB: Destinos ═════════════════════════════════════ -->
            <div id="tab-destinations" class="aura-veh-settings-panel aura-veh-catalog-panel" role="tabpanel" style="display:none;" data-catalog-type="destination">
                <div class="aura-veh-stpanel-header">
                    <span class="dashicons dashicons-location"></span>
                    <div>
                        <h2><?php esc_html_e( 'Destinos', 'aura-suite' ); ?></h2>
                        <p><?php esc_html_e( 'Lista de destinos disponibles al registrar una salida de tipo Encargo – Diligencias/comisión o Uso general.', 'aura-suite' ); ?></p>
                    </div>
                </div>
                <div class="aura-veh-catalog-toolbar">
                    <button type="button" class="btn btn-indigo btn-shimmer btn-lift aura-veh-cat-add-btn" data-catalog-type="destination">
                        <span class="dashicons dashicons-plus-alt2"></span>
                        <span><?php esc_html_e( 'Nuevo Destino', 'aura-suite' ); ?></span>
                    </button>
                    <label class="aura-veh-catalog-filter">
                        <input type="checkbox" id="aura-veh-cat-show-inactive-destination">
                        <?php esc_html_e( 'Mostrar inactivos', 'aura-suite' ); ?>
                    </label>
                </div>
                <div class="aura-glass-card aura-veh-stcard aura-veh-catalog-container" id="aura-veh-cat-list-destination">
                    <div class="aura-veh-cat-loading">
                        <span class="spinner is-active" style="float:none;vertical-align:middle;"></span>
                        <?php esc_html_e( 'Cargando destinos…', 'aura-suite' ); ?>
                    </div>
                </div>
            </div><!-- /tab-destinations -->

            <!-- ══ TAB: Propósitos ═══════════════════════════════════ -->
            <div id="tab-purposes" class="aura-veh-settings-panel aura-veh-catalog-panel" role="tabpanel" style="display:none;" data-catalog-type="purpose">
                <div class="aura-veh-stpanel-header">
                    <span class="dashicons dashicons-editor-help"></span>
                    <div>
                        <h2><?php esc_html_e( 'Propósitos', 'aura-suite' ); ?></h2>
                        <p><?php esc_html_e( 'Motivos o propósitos de viaje para salidas de tipo Encargo – Diligencias/comisión y Uso general.', 'aura-suite' ); ?></p>
                    </div>
                </div>
                <div class="aura-veh-catalog-toolbar">
                    <button type="button" class="btn btn-indigo btn-shimmer btn-lift aura-veh-cat-add-btn" data-catalog-type="purpose">
                        <span class="dashicons dashicons-plus-alt2"></span>
                        <span><?php esc_html_e( 'Nuevo Propósito', 'aura-suite' ); ?></span>
                    </button>
                    <label class="aura-veh-catalog-filter">
                        <input type="checkbox" id="aura-veh-cat-show-inactive-purpose">
                        <?php esc_html_e( 'Mostrar inactivos', 'aura-suite' ); ?>
                    </label>
                </div>
                <div class="aura-glass-card aura-veh-stcard aura-veh-catalog-container" id="aura-veh-cat-list-purpose">
                    <div class="aura-veh-cat-loading">
                        <span class="spinner is-active" style="float:none;vertical-align:middle;"></span>
                        <?php esc_html_e( 'Cargando propósitos…', 'aura-suite' ); ?>
                    </div>
                </div>
            </div><!-- /tab-purposes -->

            <!-- ══ TAB: Gastos de Vehículo ═══════════════════════════ -->
            <div id="tab-expenses" class="aura-veh-settings-panel aura-veh-catalog-panel" role="tabpanel" style="display:none;" data-catalog-type="expense">
                <div class="aura-veh-stpanel-header">
                    <span class="dashicons dashicons-money-alt"></span>
                    <div>
                        <h2><?php esc_html_e( 'Gastos de Vehículo', 'aura-suite' ); ?></h2>
                        <p><?php esc_html_e( 'Conceptos de gasto disponibles para registrar consumos, peajes, parqueos, mantenimiento u otros costos asociados a una salida.', 'aura-suite' ); ?></p>
                    </div>
                </div>
                <div class="aura-veh-catalog-toolbar">
                    <button type="button" class="btn btn-indigo btn-shimmer btn-lift aura-veh-cat-add-btn" data-catalog-type="expense">
                        <span class="dashicons dashicons-plus-alt2"></span>
                        <span><?php esc_html_e( 'Nuevo Gasto', 'aura-suite' ); ?></span>
                    </button>
                    <label class="aura-veh-catalog-filter">
                        <input type="checkbox" id="aura-veh-cat-show-inactive-expense">
                        <?php esc_html_e( 'Mostrar inactivos', 'aura-suite' ); ?>
                    </label>
                </div>
                <div class="aura-glass-card aura-veh-stcard aura-veh-catalog-container" id="aura-veh-cat-list-expense">
                    <div class="aura-veh-cat-loading">
                        <span class="spinner is-active" style="float:none;vertical-align:middle;"></span>
                        <?php esc_html_e( 'Cargando gastos…', 'aura-suite' ); ?>
                    </div>
                </div>
            </div><!-- /tab-expenses -->

            <!-- ══ TAB: Respaldos y Migración (.ZIP) ══════════════════ -->
            <?php if ( class_exists( 'Aura_Portable_Bundle' ) ) :
                global $wpdb;
                $bk_vehicles = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->prefix}aura_vehicles` WHERE active = 1" );
                $bk_trips    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->prefix}aura_vehicle_trips` WHERE deleted = 0" );
                $bk_cats     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->prefix}aura_vehicle_catalogs` WHERE active = 1" );
                $bk_audit    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->prefix}aura_vehicle_audit`" );
                $bk_docs_tbl = $wpdb->prefix . 'aura_vehicle_documents';
                $bk_docs     = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $bk_docs_tbl ) ) === $bk_docs_tbl )
                    ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$bk_docs_tbl}`" )
                    : 0;
                $global_mig_url = admin_url( 'admin.php?page=aura-settings&tab=migration' );
            ?>
            <div id="tab-backup" class="aura-veh-settings-panel" role="tabpanel" style="display:none;">
                <div class="aura-veh-stpanel-header">
                    <span class="dashicons dashicons-database-export"></span>
                    <div>
                        <h2><?php esc_html_e( 'Respaldos y Migración de Flota (.ZIP)', 'aura-suite' ); ?></h2>
                        <p><?php esc_html_e( 'Genera una copia de seguridad autónoma o restaura toda la base de datos e imágenes del módulo de Vehículos sin perder relaciones ni enlaces de medios.', 'aura-suite' ); ?></p>
                    </div>
                </div>

                <div class="aura-glass-card aura-veh-stcard">
                    <div class="alert-card alert-info" style="margin:0 0 18px; display:flex; gap:12px; align-items:flex-start;">
                        <span class="dashicons dashicons-info" style="font-size:20px; color:var(--primary, #2563eb); flex-shrink:0;"></span>
                        <div style="font-size:13px; line-height:1.5;">
                            <strong><?php esc_html_e( 'Incluye en el paquete .ZIP:', 'aura-suite' ); ?></strong>
                            <?php esc_html_e( 'Vehículos (con QR, VIN, bajas, propiedad y visibilidad), áreas y usuarios autorizados (ACL), historial completo de salidas/mantenimientos con ajustes de odómetro, comprobantes/expediente, catálogos, auditoría, parámetros de configuración y galerías físicas.', 'aura-suite' ); ?>
                        </div>
                    </div>

                    <div class="aura-veh-view-kpis" style="margin-bottom:20px;">
                        <div class="aura-veh-view-kpi">
                            <span><?php esc_html_e( 'Vehículos activos', 'aura-suite' ); ?></span>
                            <strong><?php echo esc_html( number_format_i18n( $bk_vehicles ) ); ?></strong>
                        </div>
                        <div class="aura-veh-view-kpi">
                            <span><?php esc_html_e( 'Salidas registradas', 'aura-suite' ); ?></span>
                            <strong><?php echo esc_html( number_format_i18n( $bk_trips ) ); ?></strong>
                        </div>
                        <div class="aura-veh-view-kpi">
                            <span><?php esc_html_e( 'Ítems de catálogo', 'aura-suite' ); ?></span>
                            <strong><?php echo esc_html( number_format_i18n( $bk_cats ) ); ?></strong>
                        </div>
                        <div class="aura-veh-view-kpi">
                            <span><?php esc_html_e( 'Comprobantes / Docs', 'aura-suite' ); ?></span>
                            <strong><?php echo esc_html( number_format_i18n( $bk_docs ) ); ?></strong>
                        </div>
                        <div class="aura-veh-view-kpi">
                            <span><?php esc_html_e( 'Logs de auditoría', 'aura-suite' ); ?></span>
                            <strong><?php echo esc_html( number_format_i18n( $bk_audit ) ); ?></strong>
                        </div>
                    </div>

                    <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:center;">
                        <button type="button" class="btn btn-primary btn-shimmer btn-lift" onclick="openAuraBundleModal('export', { presetModule: 'vehicles' })">
                            <span class="dashicons dashicons-download"></span>
                            <span><?php esc_html_e( 'Exportar Respaldo de Vehículos (.ZIP)', 'aura-suite' ); ?></span>
                        </button>
                        <button type="button" class="btn btn-emerald btn-shimmer btn-lift" onclick="openAuraBundleModal('import', { presetModule: 'vehicles' })">
                            <span class="dashicons dashicons-upload"></span>
                            <span><?php esc_html_e( 'Importar / Restaurar Respaldo (.ZIP)', 'aura-suite' ); ?></span>
                        </button>
                        <a href="<?php echo esc_url( $global_mig_url ); ?>" class="btn btn-glass btn-lift" style="margin-left:auto;">
                            <span class="dashicons dashicons-admin-site-alt3"></span>
                            <span><?php esc_html_e( 'Migración Global AURA →', 'aura-suite' ); ?></span>
                        </a>
                    </div>
                </div>
            </div><!-- /tab-backup -->
            <?php endif; ?>

            <!-- ── Barra de guardado (solo paneles de configuración) ── -->
            <div class="aura-veh-settings-save-bar glass-frosted" id="aura-veh-settings-save-bar">
                <button type="button" id="aura-veh-save-settings" class="btn btn-primary btn-shimmer btn-lift">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <span><?php esc_html_e( 'Guardar cambios', 'aura-suite' ); ?></span>
                </button>
                <span class="spinner" id="aura-veh-settings-spinner" style="float:none;visibility:hidden;"></span>
                <span id="aura-veh-settings-msg" style="font-size:13px;"></span>
            </div>

        </div><!-- /.aura-veh-settings-body -->
        </div><!-- /.aura-veh-settings-main -->
    </div><!-- /.aura-veh-settings-layout -->

    <div class="adp-footer">
        <p><?php esc_html_e( 'Desarrollado con ❤️ por', 'aura-suite' ); ?> <strong><a href="https://github.com/digiraldo" target="_blank" rel="noopener noreferrer" class="adp-footer-link"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" class="adp-footer-link__icon"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61-.546-1.387-1.333-1.757-1.333-1.757-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222 0 1.606-.015 2.896-.015 3.286 0 .315.216.694.825.576C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg> Diego Giraldo</a></strong> &bull; <?php esc_html_e( 'Versión', 'aura-suite' ); ?> <?php echo esc_html( defined( 'AURA_VERSION' ) ? AURA_VERSION : '1.0.0' ); ?> &bull; Aura Business Suite &copy; <?php echo esc_html( date( 'Y' ) ); ?></p>
    </div>

</div><!-- /.wrap -->
</div><!-- .aura-app-wrapper -->

<!-- ══ Modal: Crear / Editar catálogo (desde settings) ════════════ -->
<div id="aura-veh-settings-cat-modal" class="aura-veh-modal" data-aura-skeleton-type="compact" style="display:none;" aria-hidden="true">
    <div class="aura-veh-modal-overlay" id="aura-veh-settings-cat-overlay"></div>
    <div class="aura-veh-modal-content" role="dialog" aria-modal="true" aria-labelledby="aura-veh-settings-cat-modal-title" style="max-width:480px;">
        <div class="aura-veh-modal-header aura-veh-modal-header--accent">
            <div class="aura-veh-modal-heading">
                <span class="aura-veh-modal-heading-icon"><span class="dashicons dashicons-tag"></span></span>
                <h2 id="aura-veh-settings-cat-modal-title"><?php esc_html_e( 'Nuevo ítem', 'aura-suite' ); ?></h2>
            </div>
            <button type="button" id="aura-veh-settings-cat-close" class="aura-veh-modal-close" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        <form id="aura-veh-settings-cat-form" autocomplete="off">
            <input type="hidden" id="aura-veh-scat-type" value="">
            <input type="hidden" id="aura-veh-scat-id" value="">
            <div class="aura-veh-modal-body">
                <div class="aura-veh-form-field">
                    <label for="aura-veh-scat-name">
                        <?php esc_html_e( 'Nombre', 'aura-suite' ); ?> <span class="required">*</span>
                    </label>
                    <div class="input-group">
                        <span class="input-group-text">🏷️</span>
                        <input type="text"
                               id="aura-veh-scat-name"
                               name="name"
                               class="form-control"
                               maxlength="150"
                               required
                               placeholder="<?php esc_attr_e( 'Ej. Aeropuerto Internacional', 'aura-suite' ); ?>">
                    </div>
                </div>
                <div class="aura-veh-form-field">
                    <label for="aura-veh-scat-description">
                        <?php esc_html_e( 'Descripción', 'aura-suite' ); ?>
                        <span class="aura-veh-field-hint">(<?php esc_html_e( 'opcional', 'aura-suite' ); ?>)</span>
                    </label>
                    <div class="input-group">
                        <span class="input-group-text">📝</span>
                        <input type="text"
                               id="aura-veh-scat-description"
                               name="description"
                               class="form-control"
                               maxlength="300"
                               placeholder="<?php esc_attr_e( 'Breve aclaración o nota', 'aura-suite' ); ?>">
                    </div>
                </div>
                <div class="aura-veh-form-field">
                    <label class="aura-veh-label-flex">
                        <span><?php esc_html_e( 'Estado', 'aura-suite' ); ?></span>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Desactiva un ítem para ocultarlo de los nuevos formularios sin borrar el historial.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <label class="aura-veh-toggle">
                        <input type="checkbox" id="aura-veh-scat-active" name="active" value="1" checked>
                        <span class="aura-veh-toggle__track"></span>
                        <span class="aura-veh-toggle__label"><?php esc_html_e( 'Activo', 'aura-suite' ); ?></span>
                    </label>
                </div>
                <div id="aura-veh-scat-error" class="aura-veh-scat-error alert-card alert-danger" style="display:none;"></div>
            </div>
            <div class="aura-veh-modal-footer">
                <button type="button" id="aura-veh-settings-cat-close-btn" class="btn btn-secondary">
                    <?php esc_html_e( 'Cancelar', 'aura-suite' ); ?>
                </button>
                <button type="submit" id="aura-veh-scat-submit" class="btn btn-primary btn-shimmer">
                    <?php esc_html_e( 'Guardar', 'aura-suite' ); ?>
                </button>
                <span class="spinner" id="aura-veh-scat-spinner" style="float:none;visibility:hidden;margin-left:8px;"></span>
            </div>
        </form>
    </div>
</div><!-- /#aura-veh-settings-cat-modal -->

<!-- Datos para JS -->
<input type="hidden" id="aura-veh-cfg-nonce"       value="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
<input type="hidden" id="aura-veh-cfg-rest-base"    value="<?php echo esc_url( rest_url( 'aura/v1/' ) ); ?>">
<input type="hidden" id="aura-veh-cfg-ajax-nonce"   value="<?php echo esc_attr( wp_create_nonce( 'aura_vehicles_nonce' ) ); ?>">
<input type="hidden" id="aura-veh-cfg-ajaxurl"      value="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
<input type="hidden" id="aura-veh-cfg-fin-income"   value="<?php echo esc_attr( $fin_income_cat ); ?>">
<input type="hidden" id="aura-veh-cfg-fin-expense"  value="<?php echo esc_attr( $fin_expense_cat ); ?>">

<?php
if ( class_exists( 'Aura_Portable_Bundle' ) && file_exists( AURA_PLUGIN_DIR . 'templates/common/portable-bundle-modal.php' ) ) {
    include AURA_PLUGIN_DIR . 'templates/common/portable-bundle-modal.php';
}
?>