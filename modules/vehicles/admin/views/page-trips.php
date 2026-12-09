<?php
/**
 * Vista: Salidas / Trips — Fase 3 (implementación completa)
 * Tabla DataTables + modales de nueva salida, check-in y cancelación.
 *
 * @package Aura_Business_Suite\Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Verificar acceso mínimo
if ( ! current_user_can( 'aura_vehicles_exits_create' )
    && ! Aura_Vehicle_Manager::user_has_any_vehicle_access() ) {
    wp_die( esc_html__( 'No tienes permisos para ver esta página.', 'aura-suite' ) );
}

$can_create   = current_user_can( 'aura_vehicles_exits_create' )  || current_user_can( 'manage_options' );
$can_edit_all = current_user_can( 'aura_vehicles_exits_edit_all' ) || current_user_can( 'manage_options' );
$can_edit_own = current_user_can( 'aura_vehicles_exits_edit_own' );
$can_delete_all = current_user_can( 'aura_vehicles_exits_delete_all' )
    || current_user_can( 'aura_vehicles_delete' )
    || current_user_can( 'manage_options' );
$can_delete_own = current_user_can( 'aura_vehicles_exits_delete_own' );

// Áreas y Vehículos accesibles para filtros
global $wpdb;
$areas = $wpdb->get_results(
    "SELECT id, name, color FROM {$wpdb->prefix}aura_areas WHERE status = 'active' ORDER BY name ASC"
) ?: array();

$req_vehicle_id  = absint( $_GET['vehicle_id'] ?? 0 );
$vis_where_sql   = Aura_Vehicle_Manager::get_visibility_where_sql( 'v' );
$veh_filter_sql  = "SELECT v.id, v.plate, v.brand, v.model, v.year, v.status, v.mileage
                   FROM {$wpdb->prefix}aura_vehicles v
                   WHERE v.active = 1 AND ({$vis_where_sql})
                   ORDER BY v.brand ASC, v.model ASC, v.plate ASC";
$filter_vehicles = $wpdb->get_results( $veh_filter_sql ) ?: array();

if ( class_exists( 'Aura_Contact_Selector' ) ) {
    Aura_Contact_Selector::enqueue_assets();
}
$dashboard_url = admin_url( 'admin.php?page=aura-vehicles' );
$vehicles_url  = admin_url( 'admin.php?page=aura-vehicles-list' );

$header_actions = array();
if ( $can_create ) {
    $header_actions[] = array(
        'label' => __( 'Nueva Salida', 'aura-suite' ),
        'url'   => '#',
        'icon'  => 'dashicons-plus-alt2',
        'class' => 'btn btn-indigo btn-shimmer btn-lift',
        'attr'  => 'id="aura-trips-btn-create"',
    );
}
$header_actions[] = array(
    'label' => __( 'Directorio de Flota', 'aura-suite' ),
    'url'   => $vehicles_url,
    'icon'  => 'dashicons-car',
    'class' => 'btn btn-glass btn-lift',
);
$header_actions[] = array(
    'label' => __( 'Dashboard', 'aura-suite' ),
    'url'   => $dashboard_url,
    'icon'  => 'dashicons-dashboard',
    'class' => 'btn btn-glass btn-lift',
);
?>

<div class="aura-app-wrapper aura-vehicles-trips-page">
<div class="wrap aura-app-context aura-vehicles-trips">

    <?php
    if ( class_exists( 'Aura_UI' ) ) {
        Aura_UI::render_page_header( array(
            'title'    => __( 'Salidas y Rentas', 'aura-suite' ),
            'subtitle' => __( 'Registra salidas, encargos, rentas y mantenimientos, controla odómetro, combustible y retornos.', 'aura-suite' ),
            'icon'     => 'dashicons-migrate',
            'variant'  => 'glass',
            'badges'   => array(
                array(
                    'label'   => __( 'Bitácora Activa', 'aura-suite' ),
                    'variant' => 'indigo',
                    'tooltip' => __( 'Control operativo de salidas vehiculares, check-in y gastos de ruta', 'aura-suite' ),
                ),
            ),
            'actions'  => $header_actions,
        ) );
    }
    ?>

    <!-- ── Barra de filtros Glassmorphic (BS 5.3 Input Groups) ── -->
    <div class="aura-glass-card aura-filters-card aura-veh-filters-bar">
        <div class="aura-trips-filters-grid">
            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Ver salidas, rentas y mantenimientos de un solo vehículo', 'aura-suite' ); ?>">
                <span class="input-group-text">🚗</span>
                <select id="aura-trips-filter-vehicle" class="form-select">
                    <option value="0"><?php esc_html_e( 'Todos los vehículos', 'aura-suite' ); ?></option>
                    <?php foreach ( $filter_vehicles as $fv ) :
                        $fv_label = trim( $fv->plate . ' — ' . $fv->brand . ' ' . $fv->model . ( $fv->year ? ' (' . $fv->year . ')' : '' ) );
                    ?>
                    <option value="<?php echo esc_attr( $fv->id ); ?>" <?php selected( $req_vehicle_id, (int) $fv->id ); ?>><?php echo esc_html( $fv_label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Filtrar por tipo de salida', 'aura-suite' ); ?>">
                <span class="input-group-text">🏷️</span>
                <select id="aura-trips-filter-type" class="form-select">
                    <option value=""><?php esc_html_e( 'Todos los tipos', 'aura-suite' ); ?></option>
                    <option value="rental"><?php esc_html_e( 'Renta', 'aura-suite' ); ?></option>
                    <option value="errand"><?php esc_html_e( 'Encargo', 'aura-suite' ); ?></option>
                    <option value="maintenance"><?php esc_html_e( 'Mantenimiento', 'aura-suite' ); ?></option>
                    <option value="other"><?php esc_html_e( 'Otro', 'aura-suite' ); ?></option>
                </select>
            </div>

            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Filtrar por estado de la salida', 'aura-suite' ); ?>">
                <span class="input-group-text">🚦</span>
                <select id="aura-trips-filter-status" class="form-select">
                    <option value=""><?php esc_html_e( 'Todos los estados', 'aura-suite' ); ?></option>
                    <option value="active"><?php esc_html_e( 'Activa', 'aura-suite' ); ?></option>
                    <option value="returned"><?php esc_html_e( 'Retornada', 'aura-suite' ); ?></option>
                    <option value="cancelled"><?php esc_html_e( 'Cancelada', 'aura-suite' ); ?></option>
                </select>
            </div>

            <?php if ( ! empty( $areas ) ) : ?>
            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Filtrar por área solicitante', 'aura-suite' ); ?>">
                <span class="input-group-text">🗺️</span>
                <select id="aura-trips-filter-area" class="form-select">
                    <option value="0"><?php esc_html_e( 'Todas las áreas', 'aura-suite' ); ?></option>
                    <?php foreach ( $areas as $area ) : ?>
                    <option value="<?php echo esc_attr( $area->id ); ?>"><?php echo esc_html( $area->name ); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Fecha inicial', 'aura-suite' ); ?>">
                <span class="input-group-text">📅</span>
                <input type="date" id="aura-trips-filter-from" class="form-control" title="<?php esc_attr_e( 'Desde', 'aura-suite' ); ?>">
            </div>

            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Fecha final', 'aura-suite' ); ?>">
                <span class="input-group-text">📅</span>
                <input type="date" id="aura-trips-filter-to" class="form-control" title="<?php esc_attr_e( 'Hasta', 'aura-suite' ); ?>">
            </div>

            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Buscar por placa, persona o destino', 'aura-suite' ); ?>">
                <span class="input-group-text">🔍</span>
                <input type="search" id="aura-trips-search" class="form-control"
                       placeholder="<?php esc_attr_e( 'Buscar…', 'aura-suite' ); ?>">
            </div>
        </div>

        <div class="aura-veh-filters-actions">
            <button type="button" id="aura-trips-filter-apply" class="btn btn-primary btn-shimmer">
                <span class="dashicons dashicons-search"></span>
                <span><?php esc_html_e( 'Filtrar', 'aura-suite' ); ?></span>
            </button>
            <button type="button" id="aura-trips-filter-clear" class="btn btn-secondary">
                <span><?php esc_html_e( 'Limpiar', 'aura-suite' ); ?></span>
            </button>
        </div>
    </div>

    <!-- ── Resumen enfocado cuando hay un solo vehículo seleccionado ── -->
    <div id="aura-trips-vehicle-focus-banner" class="aura-glass-card" style="display:none;margin-bottom:16px;padding:16px 20px;"></div>

    <!-- ── Tabla en tarjeta Glassmorphic ───────────────────── -->
    <div class="aura-glass-card aura-trips-table-wrapper">
        <div class="aura-dt-wrapper">
            <table id="aura-trips-table" class="aura-table table-row-hover-lift widefat aura-trips-table-structured">
                <thead>
                    <tr>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Vehículo', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Placa, marca y modelo del vehículo asignado a la salida.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Tipo', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Modalidad de salida: Renta externa, Encargo, Mantenimiento u Otro.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Responsable / Cliente', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Persona, usuario o cliente responsable del vehículo durante el trayecto.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Destino', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Lugar de destino o descripción resumida del trabajo/mantenimiento.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Salida', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Fecha y hora en que se despachó el vehículo.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Retorno', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Fecha y hora en que regresó o fue cerrado el registro.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'KM', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Kilómetros recorridos calculados entre el odómetro de retorno y salida.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Estado', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Activa (en curso), Retornada (finalizada) o Cancelada.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th><?php esc_html_e( 'Acciones', 'aura-suite' ); ?></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>

<?php
// ── Assets (DataTables core + Responsive) ───────────────────────
wp_enqueue_style( 'datatables-css', 'https://cdn.datatables.net/2.2.2/css/dataTables.dataTables.min.css', array(), '2.2.2' );
wp_enqueue_style( 'datatables-responsive-css', 'https://cdn.datatables.net/responsive/3.0.4/css/responsive.dataTables.min.css', array( 'datatables-css' ), '3.0.4' );
wp_enqueue_script( 'datatables-js',  'https://cdn.datatables.net/2.2.2/js/dataTables.min.js', array( 'jquery' ), '2.2.2', true );
wp_enqueue_script( 'datatables-responsive-js', 'https://cdn.datatables.net/responsive/3.0.4/js/dataTables.responsive.min.js', array( 'datatables-js' ), '3.0.4', true );

$module_url = AURA_PLUGIN_URL . 'modules/vehicles/';
$module_dir = AURA_PLUGIN_DIR . 'modules/vehicles/';

$trips_deps = array( 'jquery', 'aura-ui-core', 'datatables-responsive-js' );
if ( wp_script_is( 'aura-third-party-selector', 'registered' ) ) {
    $trips_deps[] = 'aura-third-party-selector';
}

wp_enqueue_script(
    'aura-veh-trips',
    $module_url . 'assets/js/vehicle-trips.js',
    $trips_deps,
    filemtime( $module_dir . 'assets/js/vehicle-trips.js' ),
    true
);

// Config PHP → JS
$trips_cfg = wp_json_encode( array(
    'apiBase'    => rest_url( 'aura/v1/' ),
    'nonce'      => wp_create_nonce( 'wp_rest' ),
    'currency'   => function_exists( 'aura_get_currency_symbol' ) ? aura_get_currency_symbol() : '$',
    'currentUid' => get_current_user_id(),
    'canCreate'  => $can_create,
    'canEditAll' => $can_edit_all,
    'canEditOwn' => $can_edit_own,
    'canDeleteAll' => $can_delete_all,
    'canDeleteOwn' => $can_delete_own,
    'canEdit'    => ( current_user_can( 'aura_vehicles_edit' ) || current_user_can( 'manage_options' ) ),
    'driveStatus'=> class_exists( 'Aura_Vehicle_Document_Manager' ) ? Aura_Vehicle_Document_Manager::get_drive_status() : array( 'ready' => false ),
    'docCategories' => class_exists( 'Aura_Vehicle_Document_Manager' ) ? Aura_Vehicle_Document_Manager::get_categories() : array(),
    'maintGapDefaultMode'  => get_option( 'aura_vehicles_maint_gap_default_mode', 'direct_adjust' ),
    'maintGapDefaultLabel' => get_option( 'aura_vehicles_maint_gap_default_label', __( 'Uso previo sin registrar (previo a mantenimiento)', 'aura-suite' ) ),
    'txt'        => array(
        'loading'          => __( 'Cargando…', 'aura-suite' ),
        'no_results'       => __( 'No se encontraron salidas.', 'aura-suite' ),
        'error'            => __( 'Error al procesar la solicitud.', 'aura-suite' ),
        'saved'            => __( 'Salida registrada correctamente.', 'aura-suite' ),
        'updated'          => __( 'Salida actualizada.', 'aura-suite' ),
        'checked_in'       => __( 'Retorno registrado correctamente.', 'aura-suite' ),
        'cancelled'        => __( 'Salida cancelada.', 'aura-suite' ),
        'deleted'          => __( 'Salida eliminada.', 'aura-suite' ),
        'status' => array(
            'active'    => __( 'Activa', 'aura-suite' ),
            'returned'  => __( 'Retornada', 'aura-suite' ),
            'cancelled' => __( 'Cancelada', 'aura-suite' ),
        ),
        'type' => array(
            'rental'      => __( 'Renta', 'aura-suite' ),
            'errand'      => __( 'Encargo', 'aura-suite' ),
            'maintenance' => __( 'Mantenimiento', 'aura-suite' ),
            'other'       => __( 'Otro', 'aura-suite' ),
        ),
        'maint_subtype' => array(
            'preventive'  => __( 'Preventivo', 'aura-suite' ),
            'corrective'  => __( 'Correctivo', 'aura-suite' ),
            'inspection'  => __( 'Inspección', 'aura-suite' ),
        ),
        'maint_priority' => array(
            'low'      => __( 'Baja', 'aura-suite' ),
            'medium'   => __( 'Media', 'aura-suite' ),
            'high'     => __( 'Alta', 'aura-suite' ),
            'critical' => __( 'Crítico', 'aura-suite' ),
        ),
    ),
), JSON_UNESCAPED_UNICODE );
?>
<script>var auraTripsListCfg = <?php echo $trips_cfg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;</script>

    <div class="adp-footer">
        <p><?php esc_html_e( 'Desarrollado con ❤️ por', 'aura-suite' ); ?> <strong><a href="https://github.com/digiraldo" target="_blank" rel="noopener noreferrer" class="adp-footer-link"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" class="adp-footer-link__icon"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61-.546-1.387-1.333-1.757-1.333-1.757-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222 0 1.606-.015 2.896-.015 3.286 0 .315.216.694.825.576C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg> Diego Giraldo</a></strong> &bull; <?php esc_html_e( 'Versión', 'aura-suite' ); ?> <?php echo esc_html( defined( 'AURA_VERSION' ) ? AURA_VERSION : '1.0.0' ); ?> &bull; Aura Business Suite &copy; <?php echo esc_html( date( 'Y' ) ); ?></p>
    </div>

</div><!-- .wrap -->
</div><!-- .aura-app-wrapper -->


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Nueva / Editar salida
══════════════════════════════════════════════════════════════ -->
<div id="aura-trips-modal-form" class="aura-veh-modal" data-aura-skeleton-type="default" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-trips-form-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-large">

        <div class="aura-veh-modal-header aura-veh-modal-header--accent">
            <div class="aura-veh-modal-heading">
                <span class="aura-veh-modal-heading-icon"><span class="dashicons dashicons-location-alt"></span></span>
                <h2 id="aura-trips-form-title"><?php esc_html_e( 'Nueva Salida', 'aura-suite' ); ?></h2>
            </div>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-trips-form-id" value="">
            <input type="hidden" id="trip-contact_id" name="contact_id" value="">

            <!-- Sección: Datos de la salida -->
            <div class="aura-veh-form-section">
            <div class="aura-veh-form-section-title">
                <span class="dashicons dashicons-car"></span>
                <?php esc_html_e( 'Datos de la salida', 'aura-suite' ); ?>
                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Información base del despacho: vehículo, área que lo utiliza, horario, odómetro y combustible.', 'aura-suite' ); ?>">?</span>
            </div>
            <div class="aura-veh-form-row">
                <div class="aura-veh-form-col" style="flex:2 1 260px;">
                    <label for="trip-vehicle-picker-trigger" class="aura-veh-label-flex">
                        <strong><?php esc_html_e( 'Vehículo *', 'aura-suite' ); ?></strong>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Abre el selector visual con fotografía, placa, último odómetro y color del área principal del vehículo.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <select id="trip-vehicle_id" name="vehicle_id" required style="display:none;" aria-hidden="true" tabindex="-1">
                        <option value=""><?php esc_html_e( '— Seleccionar —', 'aura-suite' ); ?></option>
                    </select>
                    <button type="button" id="trip-vehicle-picker-trigger" class="aura-trips-vpick-trigger is-empty" aria-haspopup="dialog" aria-controls="aura-trips-modal-vehicle-picker">
                        <span class="aura-trips-vpick-trigger__thumb">
                            <span class="dashicons dashicons-car"></span>
                        </span>
                        <span class="aura-trips-vpick-trigger__body">
                            <span class="aura-trips-vpick-trigger__title"><?php esc_html_e( 'Seleccionar vehículo…', 'aura-suite' ); ?></span>
                            <span class="aura-trips-vpick-trigger__meta"><?php esc_html_e( 'Toca para ver tarjetas con foto, placa, km y área', 'aura-suite' ); ?></span>
                        </span>
                        <span class="aura-trips-vpick-trigger__cta">
                            <span class="dashicons dashicons-grid-view"></span>
                            <span><?php esc_html_e( 'Elegir', 'aura-suite' ); ?></span>
                        </span>
                    </button>
                    <div id="trip-vehicle-info" class="aura-trips-vehicle-info" style="display:none;"></div>
                </div>
                <div class="aura-veh-form-col" style="flex:1 1 220px;">
                    <label for="trip-area_id" class="aura-veh-label-flex">
                        <strong><?php esc_html_e( 'Área que usa el vehículo', 'aura-suite' ); ?></strong>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Indica qué área solicita o utilizará el vehículo en esta salida (puede ser distinta al área a la que pertenece).', 'aura-suite' ); ?>">?</span>
                    </label>
                    <div class="aura-trips-area-select-wrap">
                        <span id="trip-area-color-dot" class="aura-trips-area-color-dot" style="background-color:#94a3b8;" aria-hidden="true"></span>
                        <select id="trip-area_id" name="area_id">
                            <option value="0" data-color="#94a3b8"><?php esc_html_e( '— Uso general / Sin área específica —', 'aura-suite' ); ?></option>
                            <?php foreach ( $areas as $area ) :
                                $area_color = ! empty( $area->color ) ? $area->color : '#2271b1';
                            ?>
                            <option value="<?php echo esc_attr( $area->id ); ?>" data-color="<?php echo esc_attr( $area_color ); ?>"><?php echo esc_html( $area->name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <small class="aura-veh-field-hint"><?php esc_html_e( 'Área solicitante o que utilizará el vehículo en esta salida (independiente del área a la que pertenece).', 'aura-suite' ); ?></small>
                </div>
            </div>
            <div class="aura-veh-form-row">
                <div class="aura-veh-form-col">
                    <label for="trip-departure_datetime" class="aura-veh-label-flex">
                        <strong><?php esc_html_e( 'Fecha / hora de salida *', 'aura-suite' ); ?></strong>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Momento exacto en que el vehículo inicia la salida.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <input type="datetime-local" id="trip-departure_datetime" name="departure_datetime" required>
                </div>
                <div class="aura-veh-form-col">
                    <label for="trip-departure_odometer" class="aura-veh-label-flex">
                        <strong><?php esc_html_e( 'Odómetro salida *', 'aura-suite' ); ?></strong>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Se precarga automáticamente con el mayor kilometraje registrado entre el vehículo y su último retorno.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <div class="aura-trips-input-unit-wrap">
                        <input type="number" id="trip-departure_odometer" name="departure_odometer" min="0" step="1" inputmode="numeric" value="0">
                        <span class="aura-trips-input-unit">km</span>
                    </div>
                    <small id="trip-odometer-hint" class="aura-veh-field-hint"><?php esc_html_e( 'Se completará automáticamente con el último kilometraje registrado.', 'aura-suite' ); ?></small>
                    <div id="trip-odometer-gap-box" class="aura-trips-odometer-gap-box" style="display:none;">
                        <div class="aura-trips-odometer-gap-head">
                            <span class="dashicons dashicons-warning"></span>
                            <div>
                                <strong><?php esc_html_e( 'Salto de odómetro detectado', 'aura-suite' ); ?></strong>
                                <p id="trip-gap-summary"></p>
                            </div>
                        </div>
                        <div class="aura-trips-odometer-gap-options">
                            <label class="aura-trips-gap-radio">
                                <input type="radio" name="odometer_gap_mode" value="direct_adjust" checked>
                                <div>
                                    <strong><?php esc_html_e( 'Ajustar odómetro directamente al mantenimiento (Recomendado)', 'aura-suite' ); ?></strong>
                                    <small><?php esc_html_e( 'Actualiza el odómetro del vehículo sin crear viajes artificiales que alteren tus estadísticas de rutas.', 'aura-suite' ); ?></small>
                                </div>
                            </label>
                            <label class="aura-trips-gap-radio">
                                <input type="radio" name="odometer_gap_mode" value="auto_prior_trip">
                                <div>
                                    <strong><?php esc_html_e( 'Generar registro previo predeterminado', 'aura-suite' ); ?></strong>
                                    <small><?php esc_html_e( 'Crea automáticamente una salida cerrada de tipo "Otro" cubriendo los kilómetros intermedios.', 'aura-suite' ); ?></small>
                                </div>
                            </label>
                            <div id="trip-gap-label-wrap" class="aura-trips-gap-label-wrap" style="display:none;">
                                <label for="trip-odometer_gap_label"><?php esc_html_e( 'Etiqueta del registro previo:', 'aura-suite' ); ?></label>
                                <input type="text" id="trip-odometer_gap_label" maxlength="200" class="regular-text">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="aura-veh-form-col">
                    <label for="trip-departure_fuel" class="aura-veh-label-flex">
                        <strong><?php esc_html_e( 'Nivel de combustible salida', 'aura-suite' ); ?></strong>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Nivel aproximado del tanque al entregar el vehículo para compararlo en el check-in.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <select id="trip-departure_fuel" name="departure_fuel">
                        <option value="0"><?php esc_html_e( 'Vacío', 'aura-suite' ); ?></option>
                        <option value="25"><?php esc_html_e( '1/4', 'aura-suite' ); ?></option>
                        <option value="50"><?php esc_html_e( '1/2', 'aura-suite' ); ?></option>
                        <option value="75"><?php esc_html_e( '3/4', 'aura-suite' ); ?></option>
                        <option value="100" selected><?php esc_html_e( 'Lleno', 'aura-suite' ); ?></option>
                    </select>
                    <div class="aura-trips-fuel-gauge" id="trip-fuel-gauge" data-value="100" aria-hidden="true">
                        <div class="aura-trips-fuel-gauge__head">
                            <span class="aura-trips-fuel-gauge__label"><?php esc_html_e( 'Indicador', 'aura-suite' ); ?></span>
                            <span class="aura-trips-fuel-gauge__state" id="trip-fuel-gauge-state"><?php esc_html_e( 'Lleno', 'aura-suite' ); ?></span>
                        </div>
                        <div class="aura-trips-fuel-gauge__track" role="img" aria-label="Indicador de combustible">
                            <span class="aura-trips-fuel-gauge__mark aura-trips-fuel-gauge__mark--e">E</span>
                            <div class="aura-trips-fuel-gauge__bar">
                                <span class="aura-trips-fuel-gauge__fill" id="trip-fuel-gauge-fill" style="width:100%;"></span>
                            </div>
                            <span class="aura-trips-fuel-gauge__mark aura-trips-fuel-gauge__mark--f">F</span>
                        </div>
                    </div>
                </div>
            </div>
            </div><!-- /section datos salida -->

            <!-- Sección: Tipo de salida (tarjetas visuales) -->
            <div class="aura-veh-form-section">
            <div class="aura-veh-form-section-title">
                <span class="dashicons dashicons-tag"></span>
                <?php esc_html_e( 'Tipo de salida', 'aura-suite' ); ?>
                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'El tipo seleccionado determina los campos requeridos y si el QR permite operación pública o solo usuarios con sesión.', 'aura-suite' ); ?>">?</span>
            </div>
            <div class="aura-trips-type-cards">
                <button type="button" class="aura-trips-type-card" data-type="rental">
                    <span class="dashicons dashicons-money-alt"></span>
                    <span><?php esc_html_e( 'Renta', 'aura-suite' ); ?></span>
                    <small><?php esc_html_e( 'Alquiler externo', 'aura-suite' ); ?></small>
                </button>
                <button type="button" class="aura-trips-type-card" data-type="errand">
                    <span class="dashicons dashicons-clipboard"></span>
                    <span><?php esc_html_e( 'Encargo', 'aura-suite' ); ?></span>
                    <small><?php esc_html_e( 'Diligencias / comisión', 'aura-suite' ); ?></small>
                </button>
                <button type="button" class="aura-trips-type-card" data-type="maintenance">
                    <span class="dashicons dashicons-admin-tools"></span>
                    <span><?php esc_html_e( 'Mantenimiento', 'aura-suite' ); ?></span>
                    <small><?php esc_html_e( 'Preventivo / correctivo', 'aura-suite' ); ?></small>
                </button>
                <button type="button" class="aura-trips-type-card" data-type="other">
                    <span class="dashicons dashicons-marker"></span>
                    <span><?php esc_html_e( 'Otro', 'aura-suite' ); ?></span>
                    <small><?php esc_html_e( 'Uso general', 'aura-suite' ); ?></small>
                </button>
            </div>
            <select id="trip-trip_type" name="trip_type" style="display:none;" required>
                <option value=""></option>
                <option value="rental"><?php esc_html_e( 'Renta (externo)', 'aura-suite' ); ?></option>
                <option value="errand"><?php esc_html_e( 'Encargo', 'aura-suite' ); ?></option>
                <option value="maintenance"><?php esc_html_e( 'Mantenimiento', 'aura-suite' ); ?></option>
                <option value="other"><?php esc_html_e( 'Otro', 'aura-suite' ); ?></option>
            </select>
            </div><!-- /section tipo salida -->

            <!-- Campos tipo: RENTAL ──────────────────────── -->
            <div id="trip-section-rental" class="aura-trips-type-section aura-veh-form-section" style="display:none;">
                <div class="aura-veh-form-section-title">
                    <span class="dashicons dashicons-businessman"></span>
                    <?php esc_html_e( 'Datos del cliente (Renta)', 'aura-suite' ); ?>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Alquiler externo con tarifa por km. Requiere sesión iniciada al recibir la devolución por QR.', 'aura-suite' ); ?>">?</span>
                </div>

                <div class="aura-veh-form-row" style="margin-bottom:12px;">
                    <div class="aura-veh-form-col" style="flex:1 1 100%;">
                        <div class="aura-veh-label-with-action">
                            <label class="aura-veh-label-flex">
                                <strong><?php esc_html_e( 'Buscar Cliente en Contactos o Terceros', 'aura-suite' ); ?></strong>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Busca rápidamente un contacto CRM o abre el explorador visual de Terceros para autorellenar datos del cliente.', 'aura-suite' ); ?>">?</span>
                            </label>
                            <button type="button" id="trip-btn-client-explorer" class="btn btn-glass btn-xs aura-veh-trigger-tp-explorer"
                                    data-tooltip="<?php esc_attr_e( 'Abrir explorador de Terceros, Clientes o Usuarios para seleccionar', 'aura-suite' ); ?>">
                                <span class="dashicons dashicons-groups"></span>
                                <span><?php esc_html_e( 'Explorar Directorio', 'aura-suite' ); ?></span>
                            </button>
                        </div>
                        <?php if ( class_exists( 'Aura_Contact_Selector' ) ) : ?>
                        <?php
                        Aura_Contact_Selector::render( array(
                            'id'          => 'trip-client-contact-selector',
                            'name'        => 'client_contact_id',
                            'placeholder' => __( 'Buscar cliente por nombre, empresa o teléfono…', 'aura-suite' ),
                            'category'    => 'cliente',
                            'sync_fields' => array(
                                'name'     => '#trip-client_name',
                                'phone'    => '#trip-client_phone',
                                'email'    => '#trip-client_email',
                                'document' => '#trip-client_document',
                            ),
                        ) );
                        ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="trip-client_name" class="aura-veh-label-flex">
                            <strong><?php esc_html_e( 'Cliente *', 'aura-suite' ); ?></strong>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Nombre completo o razón social del arrendatario.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="text" id="trip-client_name" name="client_name" class="regular-text" maxlength="150" placeholder="<?php esc_attr_e( 'Nombre del cliente', 'aura-suite' ); ?>">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="trip-client_phone" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Teléfono', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Número de contacto o WhatsApp del cliente durante la renta.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="text" id="trip-client_phone" name="client_phone" class="regular-text" maxlength="20" placeholder="<?php esc_attr_e( 'Ej: +57 300 123 4567', 'aura-suite' ); ?>">
                    </div>
                </div>
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="trip-client_email"><?php esc_html_e( 'Email', 'aura-suite' ); ?></label>
                        <input type="email" id="trip-client_email" name="client_email" class="regular-text" maxlength="150">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="trip-client_document" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Documento', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Cédula, NIT o documento de identificación del cliente.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="text" id="trip-client_document" name="client_document" class="regular-text" maxlength="50">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="trip-rate_per_km" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Tarifa por km', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Valor cobrado por kilómetro recorrido; se precarga desde la tarifa del vehículo o configuración global.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="number" id="trip-rate_per_km" name="rate_per_km" min="0" step="0.01" value="0.00" class="small-text">
                    </div>
                </div>
            </div>

            <!-- Campos tipo: ERRAND / OTHER ────────────── -->
            <div id="trip-section-errand" class="aura-trips-type-section aura-veh-form-section" style="display:none;">
                <div class="aura-veh-form-section-title">
                    <span id="trip-section-errand-icon" class="dashicons dashicons-clipboard"></span>
                    <span id="trip-section-errand-title"><?php esc_html_e( 'Datos del encargo', 'aura-suite' ); ?></span>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Asigna el conductor o usuario responsable, destino y motivo del desplazamiento.', 'aura-suite' ); ?>">?</span>
                </div>

                <?php if ( class_exists( 'Aura_Contact_Selector' ) ) : ?>
                <div class="aura-veh-form-row" style="margin-bottom:12px;">
                    <div class="aura-veh-form-col" style="flex:1 1 100%;">
                        <label class="aura-veh-label-flex">
                            <strong><?php esc_html_e( 'Buscar Responsable / Conductor en Contactos', 'aura-suite' ); ?></strong>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Selecciona un contacto registrado para completar automáticamente su nombre y usuario asociado.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <?php
                        Aura_Contact_Selector::render( array(
                            'id'          => 'trip-responsible-contact-selector',
                            'name'        => 'responsible_contact_id',
                            'placeholder' => __( 'Buscar conductor o responsable…', 'aura-suite' ),
                            'sync_fields' => array(
                                'name'    => '#trip-responsible_name',
                                'user_id' => '#trip-assigned_to',
                            ),
                        ) );
                        ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="trip-responsible_name" class="aura-veh-label-flex">
                            <strong><?php esc_html_e( 'Responsable *', 'aura-suite' ); ?></strong>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Nombre de la persona a cargo del vehículo durante este encargo o salida.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="text" id="trip-responsible_name" name="responsible_name" class="regular-text" maxlength="150" placeholder="<?php esc_attr_e( 'Nombre del responsable', 'aura-suite' ); ?>">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="trip-assigned_to" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Usuario asignado', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Usuario de WordPress asignado a la salida. Usa el botón Explorar Usuarios para buscar por rol, área o nombre.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <div class="input-group aura-veh-user-input-group">
                            <select id="trip-assigned_to" name="assigned_to" class="form-select">
                                <option value="0"><?php esc_html_e( '— Sin asignar —', 'aura-suite' ); ?></option>
                            </select>
                            <button type="button" id="trip-btn-user-explorer" class="btn btn-glass aura-veh-trigger-user-explorer"
                                    data-tooltip="<?php esc_attr_e( 'Abrir explorador visual de usuarios con filtros por rol y área', 'aura-suite' ); ?>">
                                <span class="dashicons dashicons-admin-users"></span>
                                <span><?php esc_html_e( 'Explorar', 'aura-suite' ); ?></span>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="trip-destination" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Destino', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Destinos parametrizados globalmente y por el área seleccionada arriba.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <select id="trip-destination" name="destination" class="regular-text">
                            <option value=""><?php esc_html_e( '— Seleccionar destino —', 'aura-suite' ); ?></option>
                        </select>
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="trip-purpose" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Propósito', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Motivo operativo de la salida cargado desde Catálogos.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <select id="trip-purpose" name="purpose" class="regular-text">
                            <option value=""><?php esc_html_e( '— Seleccionar propósito —', 'aura-suite' ); ?></option>
                        </select>
                    </div>
                </div>
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col" style="flex:1 1 100%;">
                        <label for="trip-trip_description" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Descripción', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Observaciones o instrucciones adicionales de ruta.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <textarea id="trip-trip_description" name="trip_description" rows="2" class="large-text"></textarea>
                    </div>
                </div>
            </div>

            <!-- Campos tipo: MAINTENANCE ────────────────── -->
            <div id="trip-section-maintenance" class="aura-trips-type-section aura-veh-form-section" style="display:none;">
                <div class="aura-veh-form-section-title">
                    <span class="dashicons dashicons-admin-tools"></span>
                    <?php esc_html_e( 'Datos de mantenimiento', 'aura-suite' ); ?>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Registra un ingreso activo a taller o un antecedente ya concluido con su costo real y comprobantes.', 'aura-suite' ); ?>">?</span>
                </div>

                <!-- Modalidad: Salida activa vs Antecedente histórico -->
                <div class="aura-veh-form-row" style="margin-bottom:14px;">
                    <div class="aura-veh-form-col" style="flex:1 1 100%;">
                        <label class="aura-veh-label-flex">
                            <strong><?php esc_html_e( 'Modalidad de registro', 'aura-suite' ); ?></strong>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Elige "Antecedente / Ya realizado" para cargar mantenimientos pasados o hechos sin registrar salidas previas.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <div class="aura-trips-maint-mode-group">
                            <label class="aura-trips-maint-mode-pill is-active">
                                <input type="radio" name="maint_record_mode" value="active" checked>
                                <span class="dashicons dashicons-hammer"></span>
                                <div>
                                    <strong><?php esc_html_e( 'Salida activa a taller', 'aura-suite' ); ?></strong>
                                    <small><?php esc_html_e( 'El vehículo ingresa hoy a taller y queda En Mantenimiento hasta el Check-in.', 'aura-suite' ); ?></small>
                                </div>
                            </label>
                            <label class="aura-trips-maint-mode-pill">
                                <input type="radio" name="maint_record_mode" value="historical">
                                <span class="dashicons dashicons-backup"></span>
                                <div>
                                    <strong><?php esc_html_e( 'Antecedente / Ya realizado', 'aura-suite' ); ?></strong>
                                    <small><?php esc_html_e( 'Registra el mantenimiento cerrado con fecha, costo real y próximo servicio sin cambiar disponibilidad.', 'aura-suite' ); ?></small>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="aura-veh-form-row" style="margin-bottom:12px;">
                    <div class="aura-veh-form-col" style="flex:1 1 100%;">
                        <div class="aura-veh-label-with-action">
                            <label class="aura-veh-label-flex">
                                <strong><?php esc_html_e( 'Buscar Proveedor / Taller en Contactos o Terceros', 'aura-suite' ); ?></strong>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Busca el taller en Contactos CRM o ábrelo desde el Explorador de Terceros.', 'aura-suite' ); ?>">?</span>
                            </label>
                            <button type="button" id="trip-btn-provider-explorer" class="btn btn-glass btn-xs aura-veh-trigger-provider-explorer"
                                    data-tooltip="<?php esc_attr_e( 'Abrir explorador de empresas y proveedores en Terceros', 'aura-suite' ); ?>">
                                <span class="dashicons dashicons-building"></span>
                                <span><?php esc_html_e( 'Explorar Proveedores', 'aura-suite' ); ?></span>
                            </button>
                        </div>
                        <?php if ( class_exists( 'Aura_Contact_Selector' ) ) : ?>
                        <?php
                        Aura_Contact_Selector::render( array(
                            'id'          => 'trip-provider-contact-selector',
                            'name'        => 'provider_contact_id',
                            'placeholder' => __( 'Buscar taller o proveedor…', 'aura-suite' ),
                            'category'    => 'proveedor',
                            'sync_fields' => array(
                                'name'  => '#trip-maint_provider',
                                'phone' => '#trip-maint_contact',
                            ),
                        ) );
                        ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="trip-maint_subtype" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Subtipo', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Preventivo (rutina programada), Correctivo (falla/reparación) o Inspección.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <select id="trip-maint_subtype" name="maint_subtype">
                            <option value="preventive"><?php esc_html_e( 'Preventivo', 'aura-suite' ); ?></option>
                            <option value="corrective"><?php esc_html_e( 'Correctivo', 'aura-suite' ); ?></option>
                            <option value="inspection"><?php esc_html_e( 'Inspección', 'aura-suite' ); ?></option>
                        </select>
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="trip-maint_priority" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Prioridad', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Nivel de urgencia operativa de la intervención en taller.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <select id="trip-maint_priority" name="maint_priority">
                            <option value="low"><?php esc_html_e( 'Baja', 'aura-suite' ); ?></option>
                            <option value="medium" selected><?php esc_html_e( 'Media', 'aura-suite' ); ?></option>
                            <option value="high"><?php esc_html_e( 'Alta', 'aura-suite' ); ?></option>
                            <option value="critical"><?php esc_html_e( 'Crítico / Urgente', 'aura-suite' ); ?></option>
                        </select>
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="trip-maint_estimated_cost" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Costo estimado', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Presupuesto referencial antes de liquidar el costo real en el check-in.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="number" id="trip-maint_estimated_cost" name="maint_estimated_cost" min="0" step="0.01" value="0.00" class="small-text">
                    </div>
                </div>
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="trip-maint_provider"><?php esc_html_e( 'Proveedor', 'aura-suite' ); ?></label>
                        <input type="text" id="trip-maint_provider" name="maint_provider" class="regular-text" maxlength="150" placeholder="<?php esc_attr_e( 'Nombre del taller o proveedor', 'aura-suite' ); ?>">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="trip-maint_contact"><?php esc_html_e( 'Contacto', 'aura-suite' ); ?></label>
                        <input type="text" id="trip-maint_contact" name="maint_contact" class="regular-text" maxlength="50">
                    </div>
                </div>
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col" style="flex:1 1 100%;">
                        <label for="trip-maint_description" class="aura-veh-label-flex">
                            <strong><?php esc_html_e( 'Descripción del trabajo *', 'aura-suite' ); ?></strong>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Detalla los trabajos solicitados, repuestos o diagnóstico requerido.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <textarea id="trip-maint_description" name="maint_description" rows="2" class="large-text"></textarea>
                    </div>
                </div>

                <!-- Campos exclusivos cuando Modalidad = Antecedente / Ya realizado -->
                <div id="trip-maint-historical-fields" class="aura-trips-maint-historical-box" style="display:none;">
                    <div class="aura-trips-maint-historical-title">
                        <span class="dashicons dashicons-yes-alt"></span>
                        <?php esc_html_e( 'Liquidación y Cierre del Antecedente', 'aura-suite' ); ?>
                    </div>
                    <div class="aura-veh-form-row">
                        <div class="aura-veh-form-col">
                            <label for="trip-return_datetime"><?php esc_html_e( 'Fecha / hora de finalización', 'aura-suite' ); ?></label>
                            <input type="datetime-local" id="trip-return_datetime" name="return_datetime">
                        </div>
                        <div class="aura-veh-form-col">
                            <label for="trip-return_odometer"><?php esc_html_e( 'Odómetro al finalizar (km)', 'aura-suite' ); ?></label>
                            <input type="number" id="trip-return_odometer" name="return_odometer" min="0" step="1" inputmode="numeric" placeholder="<?php esc_attr_e( 'Igual o mayor al ingreso', 'aura-suite' ); ?>">
                        </div>
                        <div class="aura-veh-form-col">
                            <label for="trip-maint_actual_cost"><?php esc_html_e( 'Costo real pagado ($)', 'aura-suite' ); ?></label>
                            <input type="number" id="trip-maint_actual_cost" name="maint_actual_cost" min="0" step="0.01" value="0.00" class="small-text">
                        </div>
                        <div class="aura-veh-form-col">
                            <label for="trip-next_service_interval_km"><?php esc_html_e( 'Próximo servicio en (+km)', 'aura-suite' ); ?></label>
                            <input type="number" id="trip-next_service_interval_km" name="next_service_interval_km" min="0" step="500" placeholder="<?php esc_attr_e( 'Ej: 10000', 'aura-suite' ); ?>">
                        </div>
                    </div>
                    <div class="aura-veh-form-row">
                        <div class="aura-veh-form-col" style="flex:1 1 100%;">
                            <label for="trip-maint_completion_notes"><?php esc_html_e( 'Notas finales / Piezas reemplazadas', 'aura-suite' ); ?></label>
                            <textarea id="trip-maint_completion_notes" name="maint_completion_notes" rows="2" class="large-text" placeholder="<?php esc_attr_e( 'Detalles de factura, garantía o recomendaciones del taller…', 'aura-suite' ); ?>"></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Sección opcional: Comprobante / Evidencia inicial (Google Drive prioritario) -->
            <div class="aura-veh-form-section">
                <div class="aura-veh-form-section-title">
                    <span class="dashicons dashicons-cloud-upload"></span>
                    <?php esc_html_e( 'Comprobante o Evidencia (opcional — Google Drive prioritario)', 'aura-suite' ); ?>
                </div>
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="trip-doc-category"><?php esc_html_e( 'Categoría', 'aura-suite' ); ?></label>
                        <select id="trip-doc-category">
                            <?php
                            $trip_doc_cats = class_exists( 'Aura_Vehicle_Document_Manager' ) ? Aura_Vehicle_Document_Manager::get_categories() : array();
                            foreach ( $trip_doc_cats as $ckey => $clabel ) :
                            ?>
                            <option value="<?php echo esc_attr( $ckey ); ?>" <?php selected( $ckey, 'maintenance' ); ?>><?php echo esc_html( $clabel ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="trip-doc-title"><?php esc_html_e( 'Título del comprobante', 'aura-suite' ); ?></label>
                        <input type="text" id="trip-doc-title" class="regular-text" placeholder="<?php esc_attr_e( 'Ej.: Orden de servicio / Factura / Foto', 'aura-suite' ); ?>">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="trip-doc-file"><?php esc_html_e( 'Archivo (Imagen, PDF, Office — máx. 15 MB)', 'aura-suite' ); ?></label>
                        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                            <label for="trip-doc-file" class="btn btn-secondary btn-sm">
                                <span class="dashicons dashicons-paperclip"></span>
                                <?php esc_html_e( 'Adjuntar archivo', 'aura-suite' ); ?>
                            </label>
                            <input type="file" id="trip-doc-file" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.xml,.zip" style="display:none;">
                            <span id="trip-doc-filename" style="font-size:12px;color:var(--aura-text-muted);"></span>
                        </div>
                    </div>
                </div>
            </div>

            <div id="aura-trips-form-error" class="notice notice-error" style="display:none;margin:10px 0;padding:8px 12px;"></div>
        </div><!-- .modal-body -->

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
            <button type="button" id="aura-trips-form-submit" class="btn btn-primary btn-shimmer">
                <?php esc_html_e( 'Registrar Salida', 'aura-suite' ); ?>
            </button>
        </div>
    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Registrar retorno (Check-in)
══════════════════════════════════════════════════════════════ -->
<div id="aura-trips-modal-checkin" class="aura-veh-modal" data-aura-skeleton-type="default" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-trips-checkin-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-large">

        <div class="aura-veh-modal-header aura-veh-modal-header--accent">
            <div class="aura-veh-modal-heading">
                <span class="aura-veh-modal-heading-icon"><span class="dashicons dashicons-yes-alt"></span></span>
                <h2 id="aura-trips-checkin-title"><?php esc_html_e( 'Registrar Retorno', 'aura-suite' ); ?></h2>
            </div>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-checkin-trip-id" value="">
            <input type="hidden" id="aura-checkin-vehicle-id" value="">
            <input type="hidden" id="aura-checkin-trip-type" value="">
            <input type="hidden" id="aura-checkin-departure-odometer" value="0">
            <input type="hidden" id="aura-checkin-rate-per-km" value="0">

            <!-- Resumen de la salida -->
            <div id="aura-checkin-summary" class="aura-trips-checkin-summary"></div>

            <div class="aura-veh-form-row">
                <div class="aura-veh-form-col">
                    <label for="checkin-return_datetime" class="aura-veh-label-flex">
                        <strong><?php esc_html_e( 'Fecha / hora de retorno *', 'aura-suite' ); ?></strong>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Fecha y hora en que regresa el vehículo y se cierra la salida.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <input type="datetime-local" id="checkin-return_datetime" name="return_datetime" required>
                </div>
                <div class="aura-veh-form-col">
                    <label for="checkin-return_odometer" class="aura-veh-label-flex">
                        <strong><?php esc_html_e( 'Odómetro retorno *', 'aura-suite' ); ?></strong>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Kilometraje actual al recibir el vehículo; debe ser mayor o igual al odómetro de salida.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <input type="number" id="checkin-return_odometer" name="return_odometer" min="0" value="0">
                </div>
                <div class="aura-veh-form-col">
                    <label for="checkin-return_fuel" class="aura-veh-label-flex">
                        <strong><?php esc_html_e( 'Nivel de combustible retorno', 'aura-suite' ); ?></strong>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Estado actual del combustible al recibir el vehículo.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <select id="checkin-return_fuel" name="return_fuel">
                        <option value=""><?php esc_html_e( '— Seleccionar —', 'aura-suite' ); ?></option>
                        <option value="0"><?php esc_html_e( 'Vacío', 'aura-suite' ); ?></option>
                        <option value="25"><?php esc_html_e( '1/4', 'aura-suite' ); ?></option>
                        <option value="50"><?php esc_html_e( '1/2', 'aura-suite' ); ?></option>
                        <option value="75"><?php esc_html_e( '3/4', 'aura-suite' ); ?></option>
                        <option value="100"><?php esc_html_e( 'Lleno', 'aura-suite' ); ?></option>
                    </select>
                    <div class="aura-trips-fuel-gauge" id="checkin-fuel-gauge" data-value="0" aria-hidden="true">
                        <div class="aura-trips-fuel-gauge__head">
                            <span class="aura-trips-fuel-gauge__label"><?php esc_html_e( 'Indicador', 'aura-suite' ); ?></span>
                            <span class="aura-trips-fuel-gauge__state" id="checkin-fuel-gauge-state"><?php esc_html_e( '—', 'aura-suite' ); ?></span>
                        </div>
                        <div class="aura-trips-fuel-gauge__track" role="img" aria-label="Indicador de combustible">
                            <span class="aura-trips-fuel-gauge__mark aura-trips-fuel-gauge__mark--e">E</span>
                            <div class="aura-trips-fuel-gauge__bar">
                                <span class="aura-trips-fuel-gauge__fill" id="checkin-fuel-gauge-fill" style="width:0%;"></span>
                            </div>
                            <span class="aura-trips-fuel-gauge__mark aura-trips-fuel-gauge__mark--f">F</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Preview KM + total (para rental) -->
            <div id="aura-checkin-preview" class="alert-card alert-info aura-checkin-preview-card" style="margin:8px 0;display:none;">
                <strong><?php esc_html_e( 'Preview:', 'aura-suite' ); ?></strong>
                <?php esc_html_e( 'KM recorridos:', 'aura-suite' ); ?> <span id="preview-km">—</span> &nbsp;|&nbsp;
                <?php esc_html_e( 'Total:', 'aura-suite' ); ?> <span id="preview-total">—</span>
            </div>

            <!-- Campos adicionales para rental -->
            <div id="checkin-section-rental" style="display:none;">
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="checkin-additional_charges" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Cargos adicionales', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Valores extra facturables en la renta (lavado, combustible faltante, peajes).', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="number" id="checkin-additional_charges" name="additional_charges" min="0" step="0.01" value="0.00" class="small-text">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="checkin-discounts" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Descuentos', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Deducciones aplicadas al total calculado de la renta.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="number" id="checkin-discounts" name="discounts" min="0" step="0.01" value="0.00" class="small-text">
                    </div>
                </div>
            </div>

            <!-- Campos adicionales para mantenimiento -->
            <div id="checkin-section-maintenance" style="display:none;">
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="checkin-maint_actual_cost" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Costo real', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Monto final facturado por el taller; si el puente financiero está activo creará un egreso.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="number" id="checkin-maint_actual_cost" name="maint_actual_cost" min="0" step="0.01" value="0.00" class="small-text">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="checkin-next_service_interval_km" class="aura-veh-label-flex">
                            <strong><?php esc_html_e( 'Próximo servicio por km', 'aura-suite' ); ?></strong>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Indique cada cuántos km se debe realizar el próximo servicio. Se suma al odómetro de retorno ingresado arriba.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="number" id="checkin-next_service_interval_km" name="next_service_interval_km" min="0" step="1" value="0" class="small-text">
                        <!-- Cálculo dinámico de próximo servicio -->
                        <!-- Cálculo dinámico de próximo servicio con tooltip mejorado -->
                        <div class="aura-checkin-next-service-calc" id="checkin-next-service-calc" style="display:none;">
                            <div class="aura-checkin-next-service-calc__row">
                                <div class="aura-checkin-next-service-calc__item">
                                    <label><?php esc_html_e( 'Odómetro retorno', 'aura-suite' ); ?></label>
                                    <span id="calc-odometer-value" class="aura-calc-value">—</span>
                                </div>
                                <div class="aura-checkin-next-service-calc__op">+</div>
                                <div class="aura-checkin-next-service-calc__item">
                                    <label><?php esc_html_e( 'Intervalo km', 'aura-suite' ); ?></label>
                                    <span id="calc-interval-value" class="aura-calc-value">—</span>
                                </div>
                                <div class="aura-checkin-next-service-calc__op">=</div>
                                <div class="aura-checkin-next-service-calc__result">
                                    <div class="aura-checkin-next-service-calc__result-label"><?php esc_html_e( 'PRÓXIMO', 'aura-suite' ); ?></div>
                                    <span id="calc-result-value" class="aura-calc-result">—</span>
                                </div>
                            </div>
                            <!-- Tooltip de información -->
                            <div class="aura-checkin-next-service-tooltip" title="<?php esc_attr_e( 'Próximo servicio estimado basado en odómetro', 'aura-suite' ); ?>">
                                <span class="dashicons dashicons-info-outline"></span>
                                <div class="aura-tooltip-content">
                                    <strong><?php esc_html_e( 'Próximo servicio', 'aura-suite' ); ?></strong><br>
                                    <span id="tooltip-next-km">—</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="aura-veh-form-col" style="flex:2 1 300px;">
                        <label for="checkin-maint_completion_notes"><?php esc_html_e( 'Notas de finalización', 'aura-suite' ); ?></label>
                        <textarea id="checkin-maint_completion_notes" rows="2" class="large-text"></textarea>
                    </div>
                </div>
            </div>

            <!-- Gastos para errand / maintenance / other -->
            <div id="checkin-section-expenses" style="display:none;">
                <hr>
                <p class="description aura-veh-label-flex">
                    <strong><?php esc_html_e( 'Gastos del viaje', 'aura-suite' ); ?></strong>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Registra combustible, peajes o parqueos; si está habilitado el puente financiero se sincronizan como egresos.', 'aura-suite' ); ?>">?</span>
                </p>
                <div id="checkin-expenses-lines"></div>
                <button type="button" id="checkin-add-expense" class="btn btn-secondary btn-sm">
                    + <?php esc_html_e( 'Agregar gasto', 'aura-suite' ); ?>
                </button>
                <div class="aura-veh-form-row" style="margin-top:8px;">
                    <div class="aura-veh-form-col">
                        <label><?php esc_html_e( 'Total gastos:', 'aura-suite' ); ?> <strong id="checkin-total-expenses">0.00</strong></label>
                    </div>
                </div>
            </div>

            <!-- Adjuntar múltiples comprobantes / recibos de retorno (Google Drive prioritario) -->
            <div class="aura-veh-form-section" style="margin-top:12px;">
                <div class="aura-veh-form-section-title" style="justify-content:space-between;flex-wrap:wrap;gap:8px;">
                    <span style="display:inline-flex;align-items:center;gap:6px;">
                        <span class="dashicons dashicons-cloud-upload"></span>
                        <?php esc_html_e( 'Comprobantes y Recibos de Retorno (opcional — Google Drive prioritario)', 'aura-suite' ); ?>
                    </span>
                    <button type="button" id="checkin-add-doc" class="btn btn-secondary btn-sm">
                        + <?php esc_html_e( 'Agregar comprobante', 'aura-suite' ); ?>
                    </button>
                </div>
                <p class="description" style="margin:0 0 8px;">
                    <?php esc_html_e( 'Anexa tantos recibos como necesites en este retorno (casetas/peajes, combustible, accesorios, entrega de taller o facturas).', 'aura-suite' ); ?>
                </p>
                <div id="checkin-docs-lines"></div>
            </div>

            <div id="aura-checkin-error" class="notice notice-error" style="display:none;margin:10px 0;padding:8px 12px;"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
            <button type="button" id="aura-checkin-submit" class="btn btn-emerald btn-shimmer">
                <?php esc_html_e( 'Registrar Retorno', 'aura-suite' ); ?>
            </button>
        </div>
    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Cancelar salida
══════════════════════════════════════════════════════════════ -->
<div id="aura-trips-modal-cancel" class="aura-veh-modal" data-aura-skeleton-type="compact" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-trips-cancel-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-sm">

        <div class="aura-veh-modal-header aura-veh-modal-header--warning">
            <div class="aura-veh-modal-heading">
                <span class="aura-veh-modal-heading-icon"><span class="dashicons dashicons-dismiss"></span></span>
                <h2 id="aura-trips-cancel-title"><?php esc_html_e( 'Cancelar Salida', 'aura-suite' ); ?></h2>
            </div>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-cancel-trip-id" value="">
            <div class="aura-veh-form-row">
                <div class="aura-veh-form-col" style="flex:1 1 100%;">
                    <label for="aura-cancel-reason"><strong><?php esc_html_e( 'Motivo de cancelación *', 'aura-suite' ); ?></strong></label>
                    <textarea id="aura-cancel-reason" rows="3" class="form-control large-text"
                              placeholder="<?php esc_attr_e( 'Describa el motivo…', 'aura-suite' ); ?>"></textarea>
                </div>
            </div>
            <div id="aura-cancel-error" class="notice notice-error" style="display:none;margin:8px 0;padding:8px 12px;"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Volver', 'aura-suite' ); ?></button>
            <button type="button" id="aura-cancel-submit" class="btn btn-rose btn-shimmer">
                <?php esc_html_e( 'Cancelar Salida', 'aura-suite' ); ?>
            </button>
        </div>
    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Eliminar salida (confirmar)
══════════════════════════════════════════════════════════════ -->
<div id="aura-trips-modal-delete" class="aura-veh-modal" data-aura-skeleton-type="compact" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-trips-delete-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-sm">

        <div class="aura-veh-modal-header aura-veh-modal-header--danger">
            <div class="aura-veh-modal-heading">
                <span class="aura-veh-modal-heading-icon"><span class="dashicons dashicons-trash"></span></span>
                <h2 id="aura-trips-delete-title"><?php esc_html_e( 'Confirmar eliminación', 'aura-suite' ); ?></h2>
            </div>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-delete-trip-id" value="">
            <div class="alert-card alert-danger" style="margin:0;">
                <span class="dashicons dashicons-warning"></span>
                <p style="margin:0;"><?php esc_html_e( '¿Eliminar esta salida? Esta acción no se puede deshacer.', 'aura-suite' ); ?></p>
            </div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
            <button type="button" id="aura-delete-trip-confirm" class="btn btn-rose btn-shimmer">
                <?php esc_html_e( 'Eliminar', 'aura-suite' ); ?>
            </button>
        </div>
    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Detalle de la salida (solo lectura)
══════════════════════════════════════════════════════════════ -->
<div id="aura-trips-modal-detail" class="aura-veh-modal" data-aura-skeleton-type="view" data-async-modal="true" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-trips-detail-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-large aura-veh-view-modal-content">

        <div class="aura-veh-modal-header aura-veh-view-header">
            <h2 id="aura-trips-detail-title">
                <span class="dashicons dashicons-visibility" style="vertical-align:middle;"></span>
                <?php esc_html_e( 'Detalle de Salida', 'aura-suite' ); ?>
            </h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <div id="aura-trips-detail-content"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
     MODAL SECUNDARIO: Selector visual de vehículo
══════════════════════════════════════════════════════════════ -->
<div id="aura-trips-modal-vehicle-picker" class="aura-veh-modal aura-veh-modal--nested" data-nested-modal="true" data-aura-skeleton-type="list" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-trips-vpick-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-large aura-trips-vpick-modal-content">

        <div class="aura-veh-modal-header">
            <div class="aura-trips-vpick-header-title">
                <h2 id="aura-trips-vpick-title">
                    <span class="dashicons dashicons-car"></span>
                    <?php esc_html_e( 'Seleccionar Vehículo', 'aura-suite' ); ?>
                </h2>
                <small><?php esc_html_e( 'El color de énfasis corresponde al área principal a la que pertenece el vehículo.', 'aura-suite' ); ?></small>
            </div>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-trips-vpick-toolbar">
            <div class="aura-trips-vpick-search-wrap">
                <span class="dashicons dashicons-search" aria-hidden="true"></span>
                <input type="search" id="aura-trips-vpick-search" autocomplete="off"
                       placeholder="<?php esc_attr_e( 'Buscar por placa, marca, modelo o área…', 'aura-suite' ); ?>">
                <button type="button" id="aura-trips-vpick-search-clear" class="aura-trips-vpick-search-clear" style="display:none;" aria-label="<?php esc_attr_e( 'Limpiar búsqueda', 'aura-suite' ); ?>">
                    <span class="dashicons dashicons-dismiss"></span>
                </button>
            </div>
            <div class="aura-trips-vpick-toolbar-bottom">
                <div id="aura-trips-vpick-area-chips" class="aura-trips-vpick-area-chips" role="tablist" aria-label="<?php esc_attr_e( 'Filtrar por área principal', 'aura-suite' ); ?>"></div>
                <span id="aura-trips-vpick-count" class="aura-trips-vpick-count"></span>
            </div>
        </div>

        <div class="aura-veh-modal-body aura-trips-vpick-body">
            <div id="aura-trips-vpick-grid" class="aura-trips-vpick-grid"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
        </div>
    </div>
</div>
