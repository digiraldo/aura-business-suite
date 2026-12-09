<?php
/**
 * Vista: Auditoría de Flota — Fase 7
 *
 * Muestra el log de operaciones con filtros (operación, usuario, fechas, IP),
 * paginación, opción de expandir detalles JSON, exportación CSV y
 * limpieza de logs antiguos.
 *
 * Solo accesible para usuarios con `manage_options`.
 *
 * @package Aura_Business_Suite\Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! current_user_can( 'aura_vehicles_audit' ) && ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'No tienes permisos para ver la auditoría.', 'aura-suite' ) );
}

global $wpdb;

// Usuarios para el filtro (solo los que tienen registros en la tabla)
$audit_users = $wpdb->get_results(
    "SELECT DISTINCT u.ID, u.display_name
       FROM {$wpdb->prefix}aura_vehicle_audit a
       JOIN {$wpdb->prefix}users u ON u.ID = a.user_id
      ORDER BY u.display_name ASC
      LIMIT 200"
) ?: array();

// Operaciones agrupadas por categoría para el <optgroup>
$operation_groups = array(
    __( 'Vehículos', 'aura-suite' ) => array(
        'vehicle_created'          => __( 'Vehículo creado', 'aura-suite' ),
        'vehicle_updated'          => __( 'Vehículo actualizado', 'aura-suite' ),
        'vehicle_deleted'          => __( 'Vehículo eliminado', 'aura-suite' ),
        'vehicle_area_assigned'    => __( 'Área asignada', 'aura-suite' ),
        'vehicle_area_unassigned'  => __( 'Área desasignada', 'aura-suite' ),
        'vehicle_marked_unavailable' => __( 'Marcado no disponible', 'aura-suite' ),
        'vehicle_restored'         => __( 'Vehículo restaurado', 'aura-suite' ),
        'vehicle_transferred'      => __( 'Vehículo transferido', 'aura-suite' ),
        'vehicle_photo_uploaded'   => __( 'Foto cargada', 'aura-suite' ),
        'vehicle_photo_deleted'    => __( 'Foto eliminada', 'aura-suite' ),
    ),
    __( 'Salidas', 'aura-suite' ) => array(
        'trip_create'  => __( 'Salida registrada', 'aura-suite' ),
        'trip_checkin' => __( 'Check-in realizado', 'aura-suite' ),
        'trip_cancel'  => __( 'Salida cancelada', 'aura-suite' ),
        'trip_update'  => __( 'Salida actualizada', 'aura-suite' ),
        'trip_delete'  => __( 'Salida eliminada', 'aura-suite' ),
    ),
    __( 'Catálogos', 'aura-suite' ) => array(
        'catalog_create' => __( 'Catálogo creado', 'aura-suite' ),
        'catalog_update' => __( 'Catálogo actualizado', 'aura-suite' ),
        'catalog_delete' => __( 'Catálogo eliminado', 'aura-suite' ),
        'catalog_reorder' => __( 'Catálogos reordenados', 'aura-suite' ),
    ),
    __( 'Reportes', 'aura-suite' ) => array(
        'report_export' => __( 'Exportación de reporte', 'aura-suite' ),
    ),
    __( 'Auditoría', 'aura-suite' ) => array(
        'audit_export_csv' => __( 'Exportación log CSV', 'aura-suite' ),
        'audit_cleanup'    => __( 'Limpieza de logs', 'aura-suite' ),
    ),
);

// Labels de operaciones (mapa plano para badges)
$op_labels = array();
foreach ( $operation_groups as $ops ) {
    foreach ( $ops as $key => $label ) {
        $op_labels[ $key ] = $label;
    }
}
$dashboard_url = admin_url( 'admin.php?page=aura-vehicles' );
$settings_url  = admin_url( 'admin.php?page=aura-vehicles-settings' );
?>
<div class="aura-app-wrapper aura-vehicles-audit-page">
<div class="wrap aura-app-context aura-veh-audit-page" id="aura-veh-audit-app">

    <?php
    if ( class_exists( 'Aura_UI' ) ) {
        Aura_UI::render_page_header( array(
            'title'    => __( 'Auditoría de Flota', 'aura-suite' ),
            'subtitle' => __( 'Bitácora cronológica de altas, ediciones, transferencias, salidas, retornos, fotos y exportaciones.', 'aura-suite' ),
            'icon'     => 'dashicons-list-view',
            'variant'  => 'glass',
            'badges'   => array(
                array(
                    'label'   => __( 'Trazabilidad Segura', 'aura-suite' ),
                    'variant' => 'indigo',
                    'tooltip' => __( 'Registro inmutable de operaciones con usuario, fecha, IP y carga JSON', 'aura-suite' ),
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
                    'label' => __( 'Configuración', 'aura-suite' ),
                    'url'   => $settings_url,
                    'icon'  => 'dashicons-admin-settings',
                    'class' => 'btn btn-glass btn-lift',
                ),
            ),
        ) );
    }
    ?>

    <!-- ── Filtros Glassmorphic (BS 5.3 Input Groups) ──────────── -->
    <div class="aura-glass-card aura-filters-card aura-audit-filters" id="aura-audit-filters">
        <div class="aura-audit-filters-grid">

            <!-- Operación -->
            <div class="aura-audit-filter-group">
                <label for="aura-aud-op" class="aura-veh-label-flex">
                    <span><?php esc_html_e( 'Operación', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Tipo de evento auditado: alta, edición, salida, retorno, fotos o exportación.', 'aura-suite' ); ?>">?</span>
                </label>
                <div class="input-group">
                    <span class="input-group-text">⚙️</span>
                    <select id="aura-aud-op" class="form-select">
                        <option value=""><?php esc_html_e( 'Todas', 'aura-suite' ); ?></option>
                        <?php foreach ( $operation_groups as $group => $ops ) : ?>
                        <optgroup label="<?php echo esc_attr( $group ); ?>">
                            <?php foreach ( $ops as $key => $label ) : ?>
                            <option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Usuario -->
            <div class="aura-audit-filter-group">
                <label for="aura-aud-user" class="aura-veh-label-flex">
                    <span><?php esc_html_e( 'Usuario', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Filtra las acciones ejecutadas por un usuario específico de WordPress.', 'aura-suite' ); ?>">?</span>
                </label>
                <div class="input-group">
                    <span class="input-group-text">👤</span>
                    <select id="aura-aud-user" class="form-select">
                        <option value="0"><?php esc_html_e( 'Todos', 'aura-suite' ); ?></option>
                        <?php foreach ( $audit_users as $u ) : ?>
                        <option value="<?php echo esc_attr( $u->ID ); ?>"><?php echo esc_html( $u->display_name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Desde -->
            <div class="aura-audit-filter-group">
                <label for="aura-aud-from"><?php esc_html_e( 'Desde', 'aura-suite' ); ?></label>
                <div class="input-group">
                    <span class="input-group-text">📅</span>
                    <input type="date" id="aura-aud-from" class="form-control">
                </div>
            </div>

            <!-- Hasta -->
            <div class="aura-audit-filter-group">
                <label for="aura-aud-to"><?php esc_html_e( 'Hasta', 'aura-suite' ); ?></label>
                <div class="input-group">
                    <span class="input-group-text">📅</span>
                    <input type="date" id="aura-aud-to" class="form-control">
                </div>
            </div>

            <!-- IP -->
            <div class="aura-audit-filter-group">
                <label for="aura-aud-ip"><?php esc_html_e( 'Dirección IP', 'aura-suite' ); ?></label>
                <div class="input-group">
                    <span class="input-group-text">🌐</span>
                    <input type="text" id="aura-aud-ip" class="form-control" placeholder="192.168.1.1">
                </div>
            </div>

            <!-- Búsqueda libre -->
            <div class="aura-audit-filter-group">
                <label for="aura-aud-search"><?php esc_html_e( 'Búsqueda', 'aura-suite' ); ?></label>
                <div class="input-group">
                    <span class="input-group-text">🔍</span>
                    <input type="text" id="aura-aud-search" class="form-control" placeholder="<?php esc_attr_e( 'Buscar en operación / detalles…', 'aura-suite' ); ?>">
                </div>
            </div>

        </div>

        <div class="aura-audit-actions">
            <button type="button" id="aura-aud-search-btn" class="btn btn-primary btn-shimmer">
                <span class="dashicons dashicons-search"></span>
                <span><?php esc_html_e( 'Buscar', 'aura-suite' ); ?></span>
            </button>
            <button type="button" id="aura-aud-reset-btn" class="btn btn-secondary">
                <span><?php esc_html_e( 'Limpiar filtros', 'aura-suite' ); ?></span>
            </button>
            <button type="button" id="aura-aud-csv-btn" class="btn btn-emerald btn-lift">
                <span class="dashicons dashicons-download"></span>
                <span><?php esc_html_e( 'Exportar CSV', 'aura-suite' ); ?></span>
            </button>
            <button type="button" id="aura-aud-cleanup-btn" class="btn btn-rose btn-lift aura-aud-btn-danger">
                <span class="dashicons dashicons-trash"></span>
                <span><?php esc_html_e( 'Limpiar logs antiguos…', 'aura-suite' ); ?></span>
            </button>
            <span class="spinner" id="aura-aud-spinner"></span>
        </div>
    </div><!-- /.aura-audit-filters -->

    <!-- ── Totalizador ─────────────────────────────────────────── -->
    <div class="aura-audit-summary live-chip live-primary" id="aura-aud-summary" style="display:none;">
        <span class="pulse-dot dot-indigo"></span>
        <span id="aura-aud-total-text"></span>
    </div>

    <!-- ── Tabla de registros Glassmorphic ──────────────────────── -->
    <div class="aura-glass-card aura-audit-table-wrap">
        <div class="aura-dt-wrapper">
            <table class="aura-table table-row-hover-lift widefat" id="aura-aud-table">
                <thead>
                    <tr>
                        <th style="width:140px;">
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Fecha / Hora', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Marca temporal exacta en que se registró el evento.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th style="width:180px;">
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Operación', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Acción realizada dentro del módulo de Vehículos.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th style="width:140px;"><?php esc_html_e( 'Usuario', 'aura-suite' ); ?></th>
                        <th style="width:100px;">
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Entidad', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Objeto afectado (vehículo, salida, mantenimiento, catálogo, reporte).', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th style="width:60px;"><?php esc_html_e( 'ID', 'aura-suite' ); ?></th>
                        <th style="width:110px;">
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'IP', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Dirección IP de origen desde la que se ejecutó la solicitud.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Detalles', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Resumen e inspector JSON completo con los datos anteriores/nuevos.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                    </tr>
                </thead>
                <tbody id="aura-aud-tbody">
                    <tr>
                        <td colspan="7" style="text-align:center;padding:20px;">
                            <?php esc_html_e( 'Aplica los filtros y haz clic en Buscar para cargar el log.', 'aura-suite' ); ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── Paginación ──────────────────────────────────────────── -->
    <div class="aura-audit-pagination" id="aura-aud-pagination" style="display:none;">
        <div class="aura-audit-pag-info" id="aura-aud-pag-info"></div>
        <div class="aura-audit-pag-btns">
            <button type="button" id="aura-aud-prev" class="btn btn-secondary btn-sm" disabled>&#8249; <?php esc_html_e( 'Anterior', 'aura-suite' ); ?></button>
            <span id="aura-aud-page-indicator"></span>
            <button type="button" id="aura-aud-next" class="btn btn-secondary btn-sm" disabled><?php esc_html_e( 'Siguiente', 'aura-suite' ); ?> &#8250;</button>
        </div>
    </div>

    <!-- ── Modal: detalles JSON ────────────────────────────────── -->
    <div id="aura-aud-detail-modal" class="aura-modal-overlay" data-aura-skeleton-type="view" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-aud-detail-title">
        <div class="aura-modal-container" style="max-width:640px;">
            <div class="aura-modal-header">
                <h2 class="aura-modal-title" id="aura-aud-detail-title"><?php esc_html_e( 'Detalles del registro', 'aura-suite' ); ?></h2>
                <button type="button" class="aura-modal-close" id="aura-aud-detail-close" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">&times;</button>
            </div>
            <div class="aura-modal-body">
                <table class="aura-table widefat" id="aura-aud-detail-table">
                    <tbody></tbody>
                </table>
                <details style="margin-top:12px;">
                    <summary style="cursor:pointer;font-size:12px;" class="aura-aud-json-summary"><?php esc_html_e( 'JSON completo', 'aura-suite' ); ?></summary>
                    <pre id="aura-aud-detail-json" class="aura-aud-json-pre"></pre>
                </details>
            </div>
            <div class="aura-modal-footer">
                <button type="button" id="aura-aud-detail-close-btn" class="btn btn-secondary aura-modal-close"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
            </div>
        </div>
    </div>

    <!-- ── Modal: limpieza de logs ─────────────────────────────── -->
    <div id="aura-aud-cleanup-modal" class="aura-modal-overlay" data-aura-skeleton-type="compact" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-aud-cleanup-title">
        <div class="aura-modal-container" style="max-width:440px;">
            <div class="aura-modal-header">
                <h2 class="aura-modal-title" id="aura-aud-cleanup-title"><?php esc_html_e( 'Limpiar logs antiguos', 'aura-suite' ); ?></h2>
                <button type="button" class="aura-modal-close" id="aura-aud-cleanup-close" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">&times;</button>
            </div>
            <div class="aura-modal-body">
                <p><?php esc_html_e( 'Se eliminarán permanentemente todos los registros de auditoría anteriores al período indicado.', 'aura-suite' ); ?></p>
                <div class="aura-audit-filter-group" style="margin:14px 0;">
                    <label for="aura-aud-cleanup-days" class="aura-veh-label-flex">
                        <strong><?php esc_html_e( 'Eliminar registros anteriores a:', 'aura-suite' ); ?></strong>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'El valor predeterminado proviene de la retención configurada en Configuración > Auditoría.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <div class="input-group" style="max-width:200px;margin-top:6px;">
                        <input type="number" id="aura-aud-cleanup-days" class="form-control" value="90" min="7" max="3650">
                        <span class="input-group-text"><?php esc_html_e( 'días', 'aura-suite' ); ?></span>
                    </div>
                </div>
                <div class="alert-card alert-danger aura-audit-warning">
                    <span class="dashicons dashicons-warning"></span>
                    <span><?php esc_html_e( 'Esta acción no se puede deshacer.', 'aura-suite' ); ?></span>
                </div>
            </div>
            <div class="aura-modal-footer">
                <button type="button" id="aura-aud-cleanup-cancel" class="btn btn-secondary"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
                <button type="button" id="aura-aud-cleanup-confirm" class="btn btn-rose btn-shimmer">
                    <span class="dashicons dashicons-trash"></span>
                    <span><?php esc_html_e( 'Eliminar logs', 'aura-suite' ); ?></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Hidden inputs -->
    <input type="hidden" id="aura-aud-nonce" value="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
    <input type="hidden" id="aura-aud-rest-base" value="<?php echo esc_url( rest_url( 'aura/v1/vehicles/audit' ) ); ?>">
    <!-- Labels de operaciones para el JS -->
    <script type="application/json" id="aura-aud-op-labels">
    <?php echo wp_json_encode( $op_labels ); ?>
    </script>

    <div class="adp-footer">
        <p><?php esc_html_e( 'Desarrollado con ❤️ por', 'aura-suite' ); ?> <strong><a href="https://github.com/digiraldo" target="_blank" rel="noopener noreferrer" class="adp-footer-link"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" class="adp-footer-link__icon"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61-.546-1.387-1.333-1.757-1.333-1.757-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222 0 1.606-.015 2.896-.015 3.286 0 .315.216.694.825.576C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg> Diego Giraldo</a></strong> &bull; <?php esc_html_e( 'Versión', 'aura-suite' ); ?> <?php echo esc_html( defined( 'AURA_VERSION' ) ? AURA_VERSION : '1.0.0' ); ?> &bull; Aura Business Suite &copy; <?php echo esc_html( date( 'Y' ) ); ?></p>
    </div>

</div><!-- /.wrap -->
</div><!-- .aura-app-wrapper -->
