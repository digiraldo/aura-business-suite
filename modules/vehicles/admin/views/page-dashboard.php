<?php
/**
 * Vista: Dashboard Flota — Fase 5: Dashboard y KPIs
 *
 * Muestra KPIs en tiempo real y 5 gráficas vía REST API + Chart.js.
 * Los datos se cargan asincrónicamente al iniciar la página y se
 * actualizan al cambiar el período o el área seleccionada.
 *
 * @package Aura_Business_Suite\Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;

$can_view_all = current_user_can( 'aura_vehicles_view_all' ) || current_user_can( 'manage_options' );

// Cargar áreas disponibles para el selector (solo si tiene view_all)
$areas = array();
if ( $can_view_all ) {
    $areas = $wpdb->get_results(
        "SELECT id, name FROM {$wpdb->prefix}aura_areas WHERE status = 'active' ORDER BY name ASC"
    );
}
$trips_url    = admin_url( 'admin.php?page=aura-vehicles-trips' );
$vehicles_url = admin_url( 'admin.php?page=aura-vehicles-list' );
$reports_url  = admin_url( 'admin.php?page=aura-vehicles-reports' );

$header_actions = array();
if ( current_user_can( 'aura_vehicles_exits_create' ) || current_user_can( 'manage_options' ) ) {
    $header_actions[] = array(
        'label' => __( 'Salidas y Rentas', 'aura-suite' ),
        'url'   => $trips_url,
        'icon'  => 'dashicons-migrate',
        'class' => 'btn btn-indigo btn-shimmer btn-lift',
    );
}
$header_actions[] = array(
    'label' => __( 'Directorio de Flota', 'aura-suite' ),
    'url'   => $vehicles_url,
    'icon'  => 'dashicons-car',
    'class' => 'btn btn-glass btn-lift',
);
if ( current_user_can( 'aura_vehicles_reports' ) || current_user_can( 'manage_options' ) ) {
    $header_actions[] = array(
        'label' => __( 'Reportes', 'aura-suite' ),
        'url'   => $reports_url,
        'icon'  => 'dashicons-chart-bar',
        'class' => 'btn btn-glass btn-lift',
    );
}
?>
<div class="aura-app-wrapper aura-vehicles-dashboard">
<div class="wrap aura-app-context" id="aura-veh-dashboard-page">

    <?php
    if ( class_exists( 'Aura_UI' ) ) {
        Aura_UI::render_page_header( array(
            'title'    => __( 'Dashboard — Flota Vehicular', 'aura-suite' ),
            'subtitle' => __( 'Monitoreo en tiempo real del estado de vehículos, salidas, kilometraje acumulado, ingresos y costos operativos.', 'aura-suite' ),
            'icon'     => 'dashicons-car',
            'variant'  => 'wow-vip',
            'badges'   => array(
                array(
                    'label'   => __( 'Telemetría Flota en Vivo', 'aura-suite' ),
                    'variant' => 'emerald',
                    'tooltip' => __( 'KPIs y gráficas calculados en vivo desde la base de datos de vehículos y salidas', 'aura-suite' ),
                ),
            ),
            'actions'  => $header_actions,
        ) );
    }
    ?>

    <div id="aura-dash-notice" class="aura-dash-notice alert-card" style="display:none;" role="status" aria-live="polite"></div>

    <!-- ── Barra de controles Glassmorphic ───────────────────────── -->
    <div class="aura-glass-card aura-dash-controls">
        <div class="aura-dash-period-group">
            <span class="aura-dash-controls-label">
                <span class="dashicons dashicons-calendar-alt"></span>
                <?php esc_html_e( 'Período:', 'aura-suite' ); ?>
                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Define el rango de fechas usado para calcular los KPIs de actividad y las gráficas del período.', 'aura-suite' ); ?>">?</span>
            </span>
            <div class="aura-dash-period-btns aura-quick-date-chips">
                <button type="button" class="aura-chip-btn aura-dash-period-btn" data-period="7d">
                    <?php esc_html_e( '7 días', 'aura-suite' ); ?>
                </button>
                <button type="button" class="aura-chip-btn aura-dash-period-btn is-active" data-period="30d">
                    <?php esc_html_e( '30 días', 'aura-suite' ); ?>
                </button>
                <button type="button" class="aura-chip-btn aura-dash-period-btn" data-period="90d">
                    <?php esc_html_e( '90 días', 'aura-suite' ); ?>
                </button>
                <button type="button" class="aura-chip-btn aura-dash-period-btn" data-period="year">
                    <?php esc_html_e( 'Año actual', 'aura-suite' ); ?>
                </button>
            </div>
        </div>

        <?php if ( $can_view_all && ! empty( $areas ) ) : ?>
        <div class="aura-dash-area-group">
            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Filtra vehículos, salidas, costos e ingresos por el área asignada o solicitante.', 'aura-suite' ); ?>">
                <span class="input-group-text">🗺️</span>
                <select id="aura-dash-area-filter" class="form-select aura-dash-area-select">
                    <option value="0"><?php esc_html_e( '— Todas las áreas —', 'aura-suite' ); ?></option>
                    <?php foreach ( $areas as $area ) : ?>
                    <option value="<?php echo esc_attr( $area->id ); ?>">
                        <?php echo esc_html( $area->name ); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <span class="input-group-text">
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Filtra las métricas y gráficas de flota por una área específica o consulta todas en conjunto.', 'aura-suite' ); ?>">?</span>
                </span>
            </div>
        </div>
        <?php endif; ?>

        <div class="aura-dash-refresh-wrap">
            <span id="aura-dash-last-update" class="live-chip live-primary aura-dash-last-update" style="display:none;">
                <span class="pulse-dot dot-indigo"></span>
                <span class="aura-dash-last-update-text"></span>
            </span>
            <button type="button" id="aura-dash-refresh" class="btn btn-secondary btn-lift">
                <span class="dashicons dashicons-update"></span>
                <span><?php esc_html_e( 'Actualizar', 'aura-suite' ); ?></span>
            </button>
        </div>
    </div>

    <!-- ── Spinner / Barra de carga ─────────────────────────────── -->
    <div id="aura-dash-loader" class="aura-dash-loader" style="display:none;">
        <div class="loading-bar loading-bar-thin"></div>
        <span class="aura-dash-loader-text"><?php esc_html_e( 'Cargando métricas de flota…', 'aura-suite' ); ?></span>
    </div>

    <!-- ── Fila 1: KPIs de flota ─────────────────────────────── -->
    <div class="aura-dash-section-title">
        <span class="dashicons dashicons-car"></span>
        <span><?php esc_html_e( 'Estado de Flota', 'aura-suite' ); ?></span>
        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Distribución actual en tiempo real de todos los vehículos activos según su disponibilidad.', 'aura-suite' ); ?>">?</span>
    </div>
    <div class="aura-stats-grid aura-dash-kpis" id="aura-dash-kpis-fleet">
        <div class="aura-stat-card income kpi-card card-lift aura-dash-kpi-card aura-dash-kpi-available">
            <div class="aura-stat-icon-wrap aura-dash-kpi-icon"><span class="dashicons dashicons-yes-alt"></span></div>
            <div class="aura-stat-body">
                <span class="aura-stat-label-wrap">
                    <span class="aura-stat-label aura-dash-kpi-label"><?php esc_html_e( 'Disponibles', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Vehículos operativos listos para asignarse a una nueva salida o renta.', 'aura-suite' ); ?>">?</span>
                </span>
                <span class="aura-stat-value aura-dash-kpi-value" id="kpi-available">—</span>
            </div>
        </div>
        <div class="aura-stat-card capital kpi-card card-lift aura-dash-kpi-card aura-dash-kpi-rented">
            <div class="aura-stat-icon-wrap aura-dash-kpi-icon"><span class="dashicons dashicons-car"></span></div>
            <div class="aura-stat-body">
                <span class="aura-stat-label-wrap">
                    <span class="aura-stat-label aura-dash-kpi-label"><?php esc_html_e( 'En Uso', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Vehículos actualmente asignados a una ruta, encargo o renta activa.', 'aura-suite' ); ?>">?</span>
                </span>
                <span class="aura-stat-value aura-dash-kpi-value" id="kpi-rented">—</span>
            </div>
        </div>
        <div class="aura-stat-card pending kpi-card card-lift aura-dash-kpi-card aura-dash-kpi-maintenance">
            <div class="aura-stat-icon-wrap aura-dash-kpi-icon"><span class="dashicons dashicons-admin-tools"></span></div>
            <div class="aura-stat-body">
                <span class="aura-stat-label-wrap">
                    <span class="aura-stat-label aura-dash-kpi-label"><?php esc_html_e( 'En Mantenimiento', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Vehículos ingresados en taller o con salida de mantenimiento en curso.', 'aura-suite' ); ?>">?</span>
                </span>
                <span class="aura-stat-value aura-dash-kpi-value" id="kpi-maintenance">—</span>
            </div>
        </div>
        <div class="aura-stat-card expense kpi-card card-lift aura-dash-kpi-card aura-dash-kpi-unavailable">
            <div class="aura-stat-icon-wrap aura-dash-kpi-icon"><span class="dashicons dashicons-dismiss"></span></div>
            <div class="aura-stat-body">
                <span class="aura-stat-label-wrap">
                    <span class="aura-stat-label aura-dash-kpi-label"><?php esc_html_e( 'No Disponibles', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Vehículos dados de baja temporal o definitiva fuera de servicio.', 'aura-suite' ); ?>">?</span>
                </span>
                <span class="aura-stat-value aura-dash-kpi-value" id="kpi-unavailable">—</span>
            </div>
        </div>
    </div>

    <!-- ── Fila 2: KPIs de actividad del período ─────────────── -->
    <div class="aura-dash-section-title">
        <span class="dashicons dashicons-chart-bar"></span>
        <span id="aura-dash-period-label"><?php esc_html_e( 'Actividad del Período', 'aura-suite' ); ?></span>
        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Métricas operativas y financieras filtradas según el período y área seleccionados.', 'aura-suite' ); ?>">?</span>
    </div>
    <div class="aura-stats-grid aura-dash-kpis" id="aura-dash-kpis-activity">
        <div class="aura-stat-card balance kpi-card card-lift aura-dash-kpi-card aura-dash-kpi-active-trips">
            <div class="aura-stat-icon-wrap aura-dash-kpi-icon"><span class="dashicons dashicons-location-alt"></span></div>
            <div class="aura-stat-body">
                <span class="aura-stat-label-wrap">
                    <span class="aura-stat-label aura-dash-kpi-label"><?php esc_html_e( 'Salidas Activas', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Salidas actualmente abiertas cuyo retorno aún no ha sido registrado.', 'aura-suite' ); ?>">?</span>
                </span>
                <span class="aura-stat-value aura-dash-kpi-value" id="kpi-active-trips">—</span>
            </div>
        </div>
        <div class="aura-stat-card count kpi-card card-lift aura-dash-kpi-card aura-dash-kpi-trips-today">
            <div class="aura-stat-icon-wrap aura-dash-kpi-icon"><span class="dashicons dashicons-calendar-alt"></span></div>
            <div class="aura-stat-body">
                <span class="aura-stat-label-wrap">
                    <span class="aura-stat-label aura-dash-kpi-label"><?php esc_html_e( 'Salidas Hoy', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Total de salidas registradas con fecha de despacho del día actual.', 'aura-suite' ); ?>">?</span>
                </span>
                <span class="aura-stat-value aura-dash-kpi-value" id="kpi-trips-today">—</span>
            </div>
        </div>
        <div class="aura-stat-card capital kpi-card card-lift aura-dash-kpi-card aura-dash-kpi-km">
            <div class="aura-stat-icon-wrap aura-dash-kpi-icon"><span class="dashicons dashicons-dashboard"></span></div>
            <div class="aura-stat-body">
                <span class="aura-stat-label-wrap">
                    <span class="aura-stat-label aura-dash-kpi-label"><?php esc_html_e( 'KM del Período', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Distancia total recorrida sumando las salidas cerradas dentro del período.', 'aura-suite' ); ?>">?</span>
                </span>
                <span class="aura-stat-value aura-dash-kpi-value" id="kpi-km-total">—</span>
            </div>
        </div>
        <div class="aura-stat-card income kpi-card card-lift aura-dash-kpi-card aura-dash-kpi-income">
            <div class="aura-stat-icon-wrap aura-dash-kpi-icon"><span class="dashicons dashicons-money-alt"></span></div>
            <div class="aura-stat-body">
                <span class="aura-stat-label-wrap">
                    <span class="aura-stat-label aura-dash-kpi-label"><?php esc_html_e( 'Ingresos', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Total facturado por alquileres/rentas vehiculares cerradas en el período.', 'aura-suite' ); ?>">?</span>
                </span>
                <span class="aura-stat-value aura-dash-kpi-value" id="kpi-income">—</span>
            </div>
        </div>
        <div class="aura-stat-card expense kpi-card card-lift aura-dash-kpi-card aura-dash-kpi-costs">
            <div class="aura-stat-icon-wrap aura-dash-kpi-icon"><span class="dashicons dashicons-calculator"></span></div>
            <div class="aura-stat-body">
                <span class="aura-stat-label-wrap">
                    <span class="aura-stat-label aura-dash-kpi-label"><?php esc_html_e( 'Costos', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Suma de gastos operativos de viaje y costos reales de mantenimiento en el período.', 'aura-suite' ); ?>">?</span>
                </span>
                <span class="aura-stat-value aura-dash-kpi-value" id="kpi-costs">—</span>
            </div>
        </div>
    </div>

    <!-- ── Fila de gráficas 1: Estado flota + KM por vehículo ── -->
    <div class="aura-dash-charts-row">
        <div class="aura-glass-card aura-dash-chart-box aura-dash-chart-sm glow-on-hover">
            <div class="aura-dash-chart-header">
                <span class="dashicons dashicons-chart-pie"></span>
                <h3>
                    <?php esc_html_e( 'Estado de Flota', 'aura-suite' ); ?>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Distribución porcentual de vehículos activos por estado operativo actual.', 'aura-suite' ); ?>">?</span>
                </h3>
            </div>
            <div class="aura-dash-chart-wrap" id="wrap-fleet-status">
                <canvas id="chart-fleet-status"></canvas>
            </div>
        </div>
        <div class="aura-glass-card aura-dash-chart-box aura-dash-chart-lg glow-on-hover">
            <div class="aura-dash-chart-header">
                <span class="dashicons dashicons-chart-bar"></span>
                <h3>
                    <?php esc_html_e( 'KM por Vehículo (Top 10)', 'aura-suite' ); ?>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Ranking de los 10 vehículos con mayor kilometraje recorrido dentro del período.', 'aura-suite' ); ?>">?</span>
                </h3>
            </div>
            <div class="aura-dash-chart-wrap" id="wrap-km-by-vehicle">
                <canvas id="chart-km-by-vehicle"></canvas>
            </div>
        </div>
    </div>

    <!-- ── Fila de gráficas 2: Uso por área + Actividad diaria ─ -->
    <div class="aura-dash-charts-row">
        <div class="aura-glass-card aura-dash-chart-box glow-on-hover">
            <div class="aura-dash-chart-header">
                <span class="dashicons dashicons-groups"></span>
                <h3>
                    <?php esc_html_e( 'Salidas por Área', 'aura-suite' ); ?>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Cantidad de salidas registradas por cada área solicitante en el período seleccionado.', 'aura-suite' ); ?>">?</span>
                </h3>
            </div>
            <div class="aura-dash-chart-wrap" id="wrap-usage-by-area">
                <canvas id="chart-usage-by-area"></canvas>
            </div>
        </div>
        <div class="aura-glass-card aura-dash-chart-box glow-on-hover">
            <div class="aura-dash-chart-header">
                <span class="dashicons dashicons-chart-line"></span>
                <h3>
                    <?php esc_html_e( 'Actividad Diaria (Salidas)', 'aura-suite' ); ?>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Evolución diaria del número de salidas vehiculares iniciadas en el rango elegido.', 'aura-suite' ); ?>">?</span>
                </h3>
            </div>
            <div class="aura-dash-chart-wrap" id="wrap-monthly-activity">
                <canvas id="chart-monthly-activity"></canvas>
            </div>
        </div>
    </div>

    <!-- ── Fila de gráficas 3: Costos vs Ingresos ────────────── -->
    <div class="aura-dash-charts-row">
        <div class="aura-glass-card aura-dash-chart-box aura-dash-chart-full glow-on-hover">
            <div class="aura-dash-chart-header">
                <span class="dashicons dashicons-analytics"></span>
                <h3>
                    <?php esc_html_e( 'Costos vs Ingresos (últimos 6 meses)', 'aura-suite' ); ?>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Comparativa mensual de ingresos por renta frente a gastos de viaje y mantenimiento.', 'aura-suite' ); ?>">?</span>
                </h3>
            </div>
            <div class="aura-dash-chart-wrap aura-dash-chart-wrap-wide" id="wrap-cost-vs-income">
                <canvas id="chart-cost-vs-income"></canvas>
            </div>
        </div>
    </div>

    <div class="adp-footer">
        <p><?php esc_html_e( 'Desarrollado con ❤️ por', 'aura-suite' ); ?> <strong><a href="https://github.com/digiraldo" target="_blank" rel="noopener noreferrer" class="adp-footer-link"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" class="adp-footer-link__icon"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61-.546-1.387-1.333-1.757-1.333-1.757-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222 0 1.606-.015 2.896-.015 3.286 0 .315.216.694.825.576C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg> Diego Giraldo</a></strong> &bull; <?php esc_html_e( 'Versión', 'aura-suite' ); ?> <?php echo esc_html( defined( 'AURA_VERSION' ) ? AURA_VERSION : '1.0.0' ); ?> &bull; Aura Business Suite &copy; <?php echo esc_html( date( 'Y' ) ); ?></p>
    </div>

</div><!-- #aura-veh-dashboard-page -->
</div><!-- .aura-app-wrapper -->
