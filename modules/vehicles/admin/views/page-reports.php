<?php
/**
 * Vista: Reportes Flota — Fase 6
 *
 * Selector de tipo de reporte, panel de filtros, botones de exportación
 * y zona de previsualización con DataTables.
 *
 * @package Aura_Business_Suite\Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! current_user_can( 'aura_vehicles_reports' ) && ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'No tienes permisos para acceder a los reportes.', 'aura-suite' ) );
}

global $wpdb;

$can_view_all = current_user_can( 'aura_vehicles_view_all' ) || current_user_can( 'manage_options' );

// Áreas disponibles para el filtro
$areas = array();
if ( $can_view_all ) {
    $areas = $wpdb->get_results(
        "SELECT id, name FROM {$wpdb->prefix}aura_areas WHERE status = 'active' ORDER BY name ASC"
    ) ?: array();
}

// Vehículos activos para el filtro (respeta visibilidad granular)
$vis_where_sql = Aura_Vehicle_Manager::get_visibility_where_sql( 'v' );
$vehicles = $wpdb->get_results(
    "SELECT v.id, CONCAT(v.brand, ' ', v.model, ' (', v.plate, ')') AS label
       FROM {$wpdb->prefix}aura_vehicles v
      WHERE v.active = 1 AND ({$vis_where_sql})
      ORDER BY v.brand, v.model ASC"
) ?: array();

$report_types = array(
    'trips'        => array( 'label' => __( 'Salidas', 'aura-suite' ),         'icon' => 'dashicons-car' ),
    'maintenances' => array( 'label' => __( 'Mantenimientos', 'aura-suite' ),  'icon' => 'dashicons-admin-tools' ),
    'costs'        => array( 'label' => __( 'Costos', 'aura-suite' ),          'icon' => 'dashicons-money-alt' ),
    'vehicles'     => array( 'label' => __( 'Flota', 'aura-suite' ),           'icon' => 'dashicons-database' ),
    'mileage'      => array( 'label' => __( 'Kilometraje', 'aura-suite' ),     'icon' => 'dashicons-chart-bar' ),
);
$dashboard_url = admin_url( 'admin.php?page=aura-vehicles' );
$trips_url     = admin_url( 'admin.php?page=aura-vehicles-trips' );
?>
<div class="aura-app-wrapper aura-vehicles-reports-page">
<div class="wrap aura-app-context aura-veh-reports-page" id="aura-veh-reports-app">

    <?php
    if ( class_exists( 'Aura_UI' ) ) {
        Aura_UI::render_page_header( array(
            'title'    => __( 'Reportes de Flota', 'aura-suite' ),
            'subtitle' => __( 'Genera vistas previas interactivas y exportaciones en CSV o PDF sobre salidas, mantenimientos, costos y kilometraje.', 'aura-suite' ),
            'icon'     => 'dashicons-chart-line',
            'variant'  => 'glass',
            'badges'   => array(
                array(
                    'label'   => __( 'CSV & PDF Listo', 'aura-suite' ),
                    'variant' => 'indigo',
                    'tooltip' => __( 'Previsualiza en DataTables y descarga en formato tabular CSV o documento PDF', 'aura-suite' ),
                ),
            ),
            'actions'  => array(
                array(
                    'label' => __( 'Salidas', 'aura-suite' ),
                    'url'   => $trips_url,
                    'icon'  => 'dashicons-migrate',
                    'class' => 'btn btn-glass btn-lift',
                ),
                array(
                    'label' => __( 'Dashboard', 'aura-suite' ),
                    'url'   => $dashboard_url,
                    'icon'  => 'dashicons-dashboard',
                    'class' => 'btn btn-glass btn-lift',
                ),
            ),
        ) );
    }
    ?>

    <!-- ── Selector de tipo de reporte (Tabs) ─────────────────────── -->
    <div class="aura-glass-card tabs-bar aura-rep-type-bar" role="tablist" aria-label="<?php esc_attr_e( 'Tipos de reporte', 'aura-suite' ); ?>">
        <?php foreach ( $report_types as $key => $info ) : ?>
        <button
            type="button"
            class="tab-btn aura-rep-type-btn<?php echo 'trips' === $key ? ' active is-active' : ''; ?>"
            data-type="<?php echo esc_attr( $key ); ?>"
            role="tab"
            aria-selected="<?php echo 'trips' === $key ? 'true' : 'false'; ?>"
        >
            <span class="dashicons <?php echo esc_attr( $info['icon'] ); ?>"></span>
            <span><?php echo esc_html( $info['label'] ); ?></span>
        </button>
        <?php endforeach; ?>
    </div>

    <!-- ── Panel de filtros Glassmorphic (BS 5.3 Input Groups) ───── -->
    <div class="aura-glass-card aura-filters-card aura-rep-filters-panel">
        <div class="aura-rep-filters-grid">

            <!-- Período -->
            <div class="aura-rep-filter-group">
                <label for="aura-rep-period" class="aura-veh-label-flex">
                    <span><?php esc_html_e( 'Período', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Rango de fechas para filtrar los registros del reporte o define un rango personalizado.', 'aura-suite' ); ?>">?</span>
                </label>
                <div class="input-group">
                    <span class="input-group-text">📅</span>
                    <select id="aura-rep-period" name="period" class="form-select">
                        <option value="7d"><?php esc_html_e( 'Últimos 7 días', 'aura-suite' ); ?></option>
                        <option value="30d" selected><?php esc_html_e( 'Últimos 30 días', 'aura-suite' ); ?></option>
                        <option value="90d"><?php esc_html_e( 'Últimos 90 días', 'aura-suite' ); ?></option>
                        <option value="year"><?php esc_html_e( 'Este año', 'aura-suite' ); ?></option>
                        <option value="custom"><?php esc_html_e( 'Personalizado…', 'aura-suite' ); ?></option>
                    </select>
                </div>
            </div>

            <!-- Rango personalizado (oculto until period=custom) -->
            <div class="aura-rep-filter-group aura-rep-custom-dates" id="aura-rep-custom-dates" style="display:none;">
                <label for="aura-rep-date-from"><?php esc_html_e( 'Desde', 'aura-suite' ); ?></label>
                <div class="input-group">
                    <span class="input-group-text">📆</span>
                    <input type="date" id="aura-rep-date-from" name="date_from" class="form-control" />
                </div>
            </div>
            <div class="aura-rep-filter-group aura-rep-custom-dates" id="aura-rep-custom-dates-to" style="display:none;">
                <label for="aura-rep-date-to"><?php esc_html_e( 'Hasta', 'aura-suite' ); ?></label>
                <div class="input-group">
                    <span class="input-group-text">📆</span>
                    <input type="date" id="aura-rep-date-to" name="date_to" class="form-control" />
                </div>
            </div>

            <?php if ( $can_view_all ) : ?>
            <!-- Área (solo si tiene view_all) -->
            <div class="aura-rep-filter-group">
                <label for="aura-rep-area" class="aura-veh-label-flex">
                    <span><?php esc_html_e( 'Área', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Filtra el reporte por un área específica o consolida toda la flota.', 'aura-suite' ); ?>">?</span>
                </label>
                <div class="input-group">
                    <span class="input-group-text">🗺️</span>
                    <select id="aura-rep-area" name="area_id" class="form-select">
                        <option value="0"><?php esc_html_e( 'Todas las áreas', 'aura-suite' ); ?></option>
                        <?php foreach ( $areas as $area ) : ?>
                        <option value="<?php echo esc_attr( $area->id ); ?>">
                            <?php echo esc_html( $area->name ); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <?php endif; ?>

            <!-- Vehículo -->
            <div class="aura-rep-filter-group">
                <label for="aura-rep-vehicle" class="aura-veh-label-flex">
                    <span><?php esc_html_e( 'Vehículo', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Limita el análisis a un vehículo puntual o muestra toda la flota.', 'aura-suite' ); ?>">?</span>
                </label>
                <div class="input-group">
                    <span class="input-group-text">🚗</span>
                    <select id="aura-rep-vehicle" name="vehicle_id" class="form-select">
                        <option value="0"><?php esc_html_e( 'Todos los vehículos', 'aura-suite' ); ?></option>
                        <?php foreach ( $vehicles as $veh ) : ?>
                        <option value="<?php echo esc_attr( $veh->id ); ?>">
                            <?php echo esc_html( $veh->label ); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Tipo de salida (solo visible para trips) -->
            <div class="aura-rep-filter-group" id="aura-rep-trip-type-wrap">
                <label for="aura-rep-trip-type" class="aura-veh-label-flex">
                    <span><?php esc_html_e( 'Tipo de salida', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Aplica solo al reporte de Salidas para filtrar por Alquiler, Encargo, Mantenimiento u Otro.', 'aura-suite' ); ?>">?</span>
                </label>
                <div class="input-group">
                    <span class="input-group-text">🏷️</span>
                    <select id="aura-rep-trip-type" name="trip_type" class="form-select">
                        <option value=""><?php esc_html_e( 'Todos', 'aura-suite' ); ?></option>
                        <option value="rental"><?php esc_html_e( 'Alquiler', 'aura-suite' ); ?></option>
                        <option value="errand"><?php esc_html_e( 'Encargo', 'aura-suite' ); ?></option>
                        <option value="maintenance"><?php esc_html_e( 'Mantenimiento', 'aura-suite' ); ?></option>
                        <option value="other"><?php esc_html_e( 'Otro', 'aura-suite' ); ?></option>
                    </select>
                </div>
            </div>

        </div><!-- /.aura-rep-filters-grid -->

        <!-- ── Botones de acción ────────────────────────────────── -->
        <div class="aura-rep-actions">
            <button type="button" id="aura-rep-preview-btn" class="btn btn-primary btn-shimmer">
                <span class="dashicons dashicons-visibility"></span>
                <span><?php esc_html_e( 'Vista previa', 'aura-suite' ); ?></span>
            </button>
            <button type="button" id="aura-rep-csv-btn" class="btn btn-emerald btn-lift" disabled>
                <span class="dashicons dashicons-download"></span>
                <span><?php esc_html_e( 'Descargar CSV', 'aura-suite' ); ?></span>
            </button>
            <button type="button" id="aura-rep-pdf-btn" class="btn btn-rose btn-lift" disabled>
                <span class="dashicons dashicons-pdf"></span>
                <span><?php esc_html_e( 'Descargar PDF', 'aura-suite' ); ?></span>
            </button>
            <span class="aura-rep-spinner spinner" id="aura-rep-spinner"></span>
        </div>
    </div><!-- /.aura-rep-filters-panel -->

    <!-- ── Notificaciones ───────────────────────────────────────── -->
    <div id="aura-rep-notice" class="aura-rep-notice alert-card" style="display:none;" role="alert" aria-live="polite"></div>

    <!-- ── Totales ─────────────────────────────────────────────── -->
    <div id="aura-rep-totals" class="aura-rep-totals-bar" style="display:none;"></div>

    <!-- ── Previsualización ─────────────────────────────────────── -->
    <div id="aura-rep-preview" class="aura-glass-card aura-rep-preview-container" style="display:none;">
        <div class="aura-rep-preview-header">
            <h2 id="aura-rep-preview-title" class="aura-rep-preview-title"></h2>
            <span id="aura-rep-row-count" class="badge badge-indigo aura-rep-row-count"></span>
        </div>
        <div class="aura-dt-wrapper aura-rep-table-wrap">
            <table id="aura-rep-table" class="aura-table table-row-hover-lift widefat aura-datatable">
                <thead><tr id="aura-rep-thead"></tr></thead>
                <tbody id="aura-rep-tbody"></tbody>
                <tfoot><tr id="aura-rep-tfoot"></tr></tfoot>
            </table>
        </div>
        <div class="empty-card aura-rep-no-data" id="aura-rep-no-data" style="display:none;">
            <div class="empty-icon">📊</div>
            <p><?php esc_html_e( 'No se encontraron registros para los filtros aplicados.', 'aura-suite' ); ?></p>
        </div>
    </div><!-- /#aura-rep-preview -->

    <!-- Nonce oculto para la REST API -->
    <input type="hidden" id="aura-rep-nonce" value="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
    <input type="hidden" id="aura-rep-rest-url" value="<?php echo esc_url( rest_url( 'aura/v1/vehicles/reports' ) ); ?>">

    <div class="adp-footer">
        <p><?php esc_html_e( 'Desarrollado con ❤️ por', 'aura-suite' ); ?> <strong><a href="https://github.com/digiraldo" target="_blank" rel="noopener noreferrer" class="adp-footer-link"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" class="adp-footer-link__icon"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61-.546-1.387-1.333-1.757-1.333-1.757-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222 0 1.606-.015 2.896-.015 3.286 0 .315.216.694.825.576C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg> Diego Giraldo</a></strong> &bull; <?php esc_html_e( 'Versión', 'aura-suite' ); ?> <?php echo esc_html( defined( 'AURA_VERSION' ) ? AURA_VERSION : '1.0.0' ); ?> &bull; Aura Business Suite &copy; <?php echo esc_html( date( 'Y' ) ); ?></p>
    </div>

</div><!-- /.wrap -->
</div><!-- .aura-app-wrapper -->
