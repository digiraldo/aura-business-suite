<?php
/**
 * Vista: Vehículos — Fase 2 (implementación completa)
 * Tabla DataTables + modales de crear/editar, áreas, baja y fotos.
 *
 * @package Aura_Business_Suite\Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Verificar acceso (incluye vehículos personales o por ACL aunque el usuario no pertenezca a un área)
if ( ! Aura_Vehicle_Manager::user_has_any_vehicle_access() ) {
    wp_die( esc_html__( 'No tienes permisos para ver esta página.', 'aura-suite' ) );
}

$can_create = current_user_can( 'aura_vehicles_create' ) || current_user_can( 'manage_options' );
$can_edit   = current_user_can( 'aura_vehicles_edit' )   || current_user_can( 'manage_options' );
$can_delete = current_user_can( 'aura_vehicles_delete' ) || current_user_can( 'manage_options' );

// Áreas para filtro
global $wpdb;
$areas = $wpdb->get_results(
    "SELECT id, name FROM {$wpdb->prefix}aura_areas WHERE status = 'active' ORDER BY name ASC"
) ?: array();
$dashboard_url = admin_url( 'admin.php?page=aura-vehicles' );
$trips_url     = admin_url( 'admin.php?page=aura-vehicles-trips' );

$header_actions = array();
if ( $can_create ) {
    $header_actions[] = array(
        'label' => __( 'Nuevo Vehículo', 'aura-suite' ),
        'url'   => '#',
        'icon'  => 'dashicons-plus-alt2',
        'class' => 'btn btn-indigo btn-shimmer btn-lift',
        'attr'  => 'id="aura-veh-btn-create"',
    );
}
if ( current_user_can( 'aura_vehicles_exits_create' ) || current_user_can( 'manage_options' ) ) {
    $header_actions[] = array(
        'label' => __( 'Salidas y Rentas', 'aura-suite' ),
        'url'   => $trips_url,
        'icon'  => 'dashicons-migrate',
        'class' => 'btn btn-glass btn-lift',
    );
}
$header_actions[] = array(
    'label' => __( 'Dashboard', 'aura-suite' ),
    'url'   => $dashboard_url,
    'icon'  => 'dashicons-dashboard',
    'class' => 'btn btn-glass btn-lift',
);
?>

<div class="aura-app-wrapper aura-vehicles-list-page">
<div class="wrap aura-app-context aura-vehicles-list">

    <?php
    if ( class_exists( 'Aura_UI' ) ) {
        Aura_UI::render_page_header( array(
            'title'    => __( 'Directorio de Vehículos', 'aura-suite' ),
            'subtitle' => __( 'Gestiona la flota institucional, fichas técnicas, fotos, áreas asignadas, kilometraje y códigos QR.', 'aura-suite' ),
            'icon'     => 'dashicons-car',
            'variant'  => 'glass',
            'badges'   => array(
                array(
                    'label'   => __( 'Flota Activa', 'aura-suite' ),
                    'variant' => 'indigo',
                    'tooltip' => __( 'Control operativo de disponibilidad, mantenimiento y asignaciones por área', 'aura-suite' ),
                ),
            ),
            'actions'  => $header_actions,
        ) );
    }
    ?>

    <!-- ── Barra de filtros Glassmorphic (BS 5.3 Input Groups) ── -->
    <div class="aura-glass-card aura-filters-card aura-veh-filters-bar">
        <div class="aura-veh-filters-grid">
            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Buscar por placa, marca o modelo', 'aura-suite' ); ?>">
                <span class="input-group-text">🔍</span>
                <input type="search" id="aura-veh-search" class="form-control"
                       placeholder="<?php esc_attr_e( 'Placa, marca, modelo…', 'aura-suite' ); ?>">
            </div>

            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Filtrar por estado operativo', 'aura-suite' ); ?>">
                <span class="input-group-text">🚦</span>
                <select id="aura-veh-filter-status" class="form-select">
                    <option value=""><?php esc_html_e( 'Todos los estados', 'aura-suite' ); ?></option>
                    <option value="available"><?php esc_html_e( 'Disponible', 'aura-suite' ); ?></option>
                    <option value="rented"><?php esc_html_e( 'En uso / Alquiler', 'aura-suite' ); ?></option>
                    <option value="maintenance"><?php esc_html_e( 'Mantenimiento', 'aura-suite' ); ?></option>
                    <option value="unavailable"><?php esc_html_e( 'Fuera de servicio', 'aura-suite' ); ?></option>
                </select>
            </div>

            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Filtrar por tipo de carrocería', 'aura-suite' ); ?>">
                <span class="input-group-text">🚙</span>
                <select id="aura-veh-filter-type" class="form-select">
                    <option value=""><?php esc_html_e( 'Todos los tipos', 'aura-suite' ); ?></option>
                    <option value="sedan"><?php esc_html_e( 'Sedán', 'aura-suite' ); ?></option>
                    <option value="suv">SUV</option>
                    <option value="pickup">Pickup</option>
                    <option value="van">Van</option>
                    <option value="bus">Bus</option>
                    <option value="motorcycle"><?php esc_html_e( 'Moto', 'aura-suite' ); ?></option>
                    <option value="truck"><?php esc_html_e( 'Camión', 'aura-suite' ); ?></option>
                    <option value="other"><?php esc_html_e( 'Otro', 'aura-suite' ); ?></option>
                </select>
            </div>

            <?php if ( ! empty( $areas ) ) : ?>
            <div class="input-group" data-tooltip="<?php esc_attr_e( 'Filtrar por área asignada', 'aura-suite' ); ?>">
                <span class="input-group-text">🗺️</span>
                <select id="aura-veh-filter-area" class="form-select">
                    <option value="0"><?php esc_html_e( 'Todas las áreas', 'aura-suite' ); ?></option>
                    <?php foreach ( $areas as $area ) : ?>
                    <option value="<?php echo esc_attr( $area->id ); ?>"><?php echo esc_html( $area->name ); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </div>

        <div class="aura-veh-filters-actions">
            <button type="button" id="aura-veh-filter-apply" class="btn btn-primary btn-shimmer">
                <span class="dashicons dashicons-search"></span>
                <span><?php esc_html_e( 'Filtrar', 'aura-suite' ); ?></span>
            </button>
            <button type="button" id="aura-veh-filter-clear" class="btn btn-secondary">
                <span><?php esc_html_e( 'Limpiar', 'aura-suite' ); ?></span>
            </button>
        </div>
    </div>

    <!-- ── Tabla en tarjeta Glassmorphic ─────────────────────── -->
    <div class="aura-glass-card aura-veh-table-card">
        <div class="aura-dt-wrapper">
            <table id="aura-veh-table" class="aura-table table-row-hover-lift widefat">
                <thead>
                    <tr>
                        <th style="width:70px;">
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Foto', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Miniatura principal del vehículo; haz clic para abrir la galería.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Placa', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Matrícula única de identificación vehicular.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Vehículo', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Marca, modelo, año y color registrados en la ficha.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Estado', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Disponible, En uso, Mantenimiento o Fuera de servicio.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Tipo', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Clasificación de carrocería y combustible.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'KM', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Kilometraje acumulado actual y alertas de mantenimiento.', 'aura-suite' ); ?>">?</span>
                            </span>
                        </th>
                        <th>
                            <span class="aura-th-flex">
                                <?php esc_html_e( 'Áreas', 'aura-suite' ); ?>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Áreas a las que pertenece el vehículo (la primera es el área principal).', 'aura-suite' ); ?>">?</span>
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
// ── DataTables CDN (core + Responsive) ──────────────────────────
wp_enqueue_style( 'datatables-css', 'https://cdn.datatables.net/2.2.2/css/dataTables.dataTables.min.css', array(), '2.2.2' );
wp_enqueue_style( 'datatables-responsive-css', 'https://cdn.datatables.net/responsive/3.0.4/css/responsive.dataTables.min.css', array( 'datatables-css' ), '3.0.4' );
wp_enqueue_script( 'datatables-js',  'https://cdn.datatables.net/2.2.2/js/dataTables.min.js', array( 'jquery' ), '2.2.2', true );
wp_enqueue_script( 'datatables-responsive-js', 'https://cdn.datatables.net/responsive/3.0.4/js/dataTables.responsive.min.js', array( 'datatables-js' ), '3.0.4', true );

// ── Cropper.js CDN ───────────────────────────────────────────────
wp_enqueue_style( 'cropperjs', 'https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css', array(), '1.6.2' );
wp_enqueue_script( 'cropperjs', 'https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js', array(), '1.6.2', true );

// ── QRCode.js CDN ────────────────────────────────────────────────
wp_enqueue_script( 'qrcodejs', 'https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js', array(), '1.0.0', true );

// ── Media Library ────────────────────────────────────────────────
wp_enqueue_media();

$module_url     = AURA_PLUGIN_URL . 'modules/vehicles/';
$module_dir     = AURA_PLUGIN_DIR . 'modules/vehicles/';
$eligible_users = Aura_Vehicle_Manager::get_eligible_users_catalog();
$current_uid    = get_current_user_id();
wp_enqueue_script(
    'aura-veh-vehicles',
    $module_url . 'assets/js/vehicle-vehicles.js',
    array( 'jquery', 'aura-ui-core', 'datatables-responsive-js', 'cropperjs', 'qrcodejs' ),
    filemtime( $module_dir . 'assets/js/vehicle-vehicles.js' ),
    true
);

// Inyectar configuración PHP → JS
$veh_cfg = wp_json_encode( array(
    'apiBase'   => rest_url( 'aura/v1/' ),
    'nonce'     => wp_create_nonce( 'wp_rest' ),
    'ajaxurl'   => admin_url( 'admin-ajax.php' ),
    'tripsUrl'  => admin_url( 'admin.php?page=aura-vehicles-trips' ),
    'currency'  => function_exists( 'aura_get_currency_symbol' ) ? aura_get_currency_symbol() : '$',
    'qrIconUrl' => AURA_PLUGIN_URL . 'assets/images/qr.svg',
    'vehNonce'      => wp_create_nonce( 'aura_vehicles_nonce' ),
    'canCreate'     => $can_create,
    'canEdit'       => $can_edit,
    'canDelete'     => $can_delete,
    'currentUid'    => $current_uid,
    'eligibleUsers' => $eligible_users,
    'driveStatus'   => class_exists( 'Aura_Vehicle_Document_Manager' ) ? Aura_Vehicle_Document_Manager::get_drive_status() : array( 'ready' => false, 'folder' => 'Vehículos', 'settings_url' => admin_url( 'admin.php?page=aura-settings&tab=gdrive' ) ),
    'docCategories' => class_exists( 'Aura_Vehicle_Document_Manager' ) ? Aura_Vehicle_Document_Manager::get_categories() : array(),
    'txt'       => array(
        'loading'          => __( 'Cargando…', 'aura-suite' ),
        'no_results'       => __( 'No se encontraron vehículos.', 'aura-suite' ),
        'confirm_delete'   => __( '¿Eliminar este vehículo? Esta acción no se puede deshacer.', 'aura-suite' ),
        'error'            => __( 'Error al procesar la solicitud.', 'aura-suite' ),
        'saved'            => __( 'Vehículo guardado correctamente.', 'aura-suite' ),
        'deleted'          => __( 'Vehículo eliminado.', 'aura-suite' ),
        'area_assigned'    => __( 'Área asignada.', 'aura-suite' ),
        'area_unassigned'  => __( 'Área desasignada.', 'aura-suite' ),
        'unavailable_done' => __( 'Vehículo dado de baja.', 'aura-suite' ),
        'restored'         => __( 'Vehículo restaurado.', 'aura-suite' ),
        'transferred'      => __( 'Vehículo transferido.', 'aura-suite' ),
        'photo_uploaded'   => __( 'Foto subida.', 'aura-suite' ),
        'photo_deleted'    => __( 'Foto eliminada.', 'aura-suite' ),
        'status' => array(
            'available'   => __( 'Disponible', 'aura-suite' ),
            'rented'      => __( 'En uso', 'aura-suite' ),
            'maintenance' => __( 'Mantenimiento', 'aura-suite' ),
            'unavailable' => __( 'Fuera de servicio', 'aura-suite' ),
        ),
        'type' => array(
            'sedan'      => __( 'Sedán', 'aura-suite' ),  'suv'        => 'SUV',    'pickup' => 'Pickup',
            'van'        => 'Van',    'bus'        => 'Bus',    'motorcycle' => __( 'Moto', 'aura-suite' ),
            'truck'      => __( 'Camión', 'aura-suite' ), 'other'      => __( 'Otro', 'aura-suite' ),
        ),
        'fuel' => array(
            'gasoline' => __( 'Gasolina', 'aura-suite' ), 'diesel'  => __( 'Diésel', 'aura-suite' ),
            'electric' => __( 'Eléctrico', 'aura-suite' ),'hybrid'  => __( 'Híbrido', 'aura-suite' ), 'gas' => __( 'Gas', 'aura-suite' ),
        ),
        'transmission' => array(
            'manual' => __( 'Manual', 'aura-suite' ), 'automatic' => __( 'Automático', 'aura-suite' ),
        ),
    ),
), JSON_UNESCAPED_UNICODE );
?>
<script>var auraVehiclesListCfg = <?php echo $veh_cfg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;</script>

    <div class="adp-footer">
        <p><?php esc_html_e( 'Desarrollado con ❤️ por', 'aura-suite' ); ?> <strong><a href="https://github.com/digiraldo" target="_blank" rel="noopener noreferrer" class="adp-footer-link"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" class="adp-footer-link__icon"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61-.546-1.387-1.333-1.757-1.333-1.757-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222 0 1.606-.015 2.896-.015 3.286 0 .315.216.694.825.576C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg> Diego Giraldo</a></strong> &bull; <?php esc_html_e( 'Versión', 'aura-suite' ); ?> <?php echo esc_html( defined( 'AURA_VERSION' ) ? AURA_VERSION : '1.0.0' ); ?> &bull; Aura Business Suite &copy; <?php echo esc_html( date( 'Y' ) ); ?></p>
    </div>

</div><!-- .wrap -->
</div><!-- .aura-app-wrapper -->


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Ver detalle de vehículo
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-view" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-view-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-large aura-veh-view-modal-content">

        <div class="aura-veh-modal-header aura-veh-view-header">
            <h2 id="aura-veh-modal-view-title">
                <span class="dashicons dashicons-visibility" style="vertical-align:middle;"></span>
                <?php esc_html_e( 'Detalle del Vehículo', 'aura-suite' ); ?>
            </h2>
            <div id="aura-veh-view-header-actions" class="aura-veh-view-header-actions"></div>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div id="aura-veh-view-body" class="aura-veh-modal-body aura-veh-view-body"></div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Usuarios autorizados (Visibilidad granular / ACL)
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-users" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-users-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-modal-users-title">
                <span class="dashicons dashicons-admin-users" style="vertical-align:middle;"></span>
                <?php esc_html_e( 'Usuarios Autorizados del Vehículo', 'aura-suite' ); ?>
            </h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-veh-users-vehicle-id" value="">
            <div id="aura-veh-users-scope-summary" style="margin-bottom:10px;font-size:12.5px;color:var(--aura-text-muted);"></div>
            <p class="description"><?php esc_html_e( 'Usuarios con acceso directo a toda la información de este vehículo:', 'aura-suite' ); ?></p>
            <div id="aura-veh-current-users" style="min-height:36px;margin-bottom:14px;"></div>

            <hr>
            <p class="description"><?php esc_html_e( 'Agregar usuario autorizado:', 'aura-suite' ); ?></p>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <select id="aura-veh-user-select" class="form-select" style="flex:2 1 200px;">
                    <option value=""><?php esc_html_e( '— Seleccionar usuario —', 'aura-suite' ); ?></option>
                    <?php foreach ( $eligible_users as $eu ) : ?>
                    <option value="<?php echo esc_attr( $eu['id'] ); ?>">
                        <?php echo esc_html( $eu['display_name'] . ' (@' . $eu['user_login'] . ')' ); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <select id="aura-veh-user-level" class="form-select" style="flex:1 1 130px;">
                    <option value="operator"><?php esc_html_e( 'Operador', 'aura-suite' ); ?></option>
                    <option value="viewer"><?php esc_html_e( 'Solo lectura', 'aura-suite' ); ?></option>
                    <option value="manager"><?php esc_html_e( 'Gestor', 'aura-suite' ); ?></option>
                </select>
                <button type="button" id="aura-veh-user-assign-btn" class="btn btn-primary btn-shimmer">
                    <?php esc_html_e( 'Agregar', 'aura-suite' ); ?>
                </button>
            </div>
            <div id="aura-veh-users-msg" style="margin-top:8px;"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Lightbox foto de vehículo
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-lightbox" class="aura-veh-modal aura-veh-lightbox" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-lightbox-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-lightbox-content">
        <div class="aura-veh-modal-header aura-veh-lightbox-header">
            <h2 id="aura-veh-lightbox-title"><?php esc_html_e( 'Vista completa', 'aura-suite' ); ?></h2>
            <div class="aura-veh-lightbox-toolbar">
                <button type="button" class="btn btn-secondary btn-sm" id="aura-veh-lightbox-prev" aria-label="<?php esc_attr_e( 'Foto anterior', 'aura-suite' ); ?>">&larr;</button>
                <span id="aura-veh-lightbox-counter" aria-live="polite">1 / 1</span>
                <button type="button" class="btn btn-secondary btn-sm" id="aura-veh-lightbox-next" aria-label="<?php esc_attr_e( 'Foto siguiente', 'aura-suite' ); ?>">&rarr;</button>
            </div>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>
        <div class="aura-veh-modal-body aura-veh-lightbox-body">
            <img id="aura-veh-lightbox-img" src="" alt="">
        </div>
        <div id="aura-veh-lightbox-thumbs" class="aura-veh-lightbox-thumbs"></div>
    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Crear / Editar vehículo
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-form" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-form-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-large">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-modal-form-title"><?php esc_html_e( 'Vehículo', 'aura-suite' ); ?></h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <form id="aura-veh-form" novalidate>
                <input type="hidden" id="aura-veh-form-id" value="">

                <div class="aura-veh-form-layout">
                <div class="aura-veh-form-main">

                <!-- Sección: Identificación -->
                <div class="aura-veh-form-section">
                <div class="aura-veh-form-section-title">
                    <span class="dashicons dashicons-id"></span>
                    <?php esc_html_e( 'Identificación', 'aura-suite' ); ?>
                </div>

                <!-- Fila 1: placa / marca / modelo -->
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="veh-plate"><strong><?php esc_html_e( 'Placa *', 'aura-suite' ); ?></strong></label>
                        <input type="text" id="veh-plate" name="plate" class="regular-text" placeholder="ABC-123" maxlength="20" required>
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="veh-brand"><strong><?php esc_html_e( 'Marca *', 'aura-suite' ); ?></strong></label>
                        <input type="text" id="veh-brand" name="brand" class="regular-text" placeholder="Toyota" maxlength="50" required>
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="veh-model"><strong><?php esc_html_e( 'Modelo *', 'aura-suite' ); ?></strong></label>
                        <input type="text" id="veh-model" name="model" class="regular-text" placeholder="Hilux" maxlength="50" required>
                    </div>
                </div>

                <!-- Fila 2: año / color / VIN -->
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="veh-year"><?php esc_html_e( 'Año', 'aura-suite' ); ?></label>
                        <input type="number" id="veh-year" name="year" class="small-text" min="1900" max="2099" placeholder="2020">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="veh-color"><?php esc_html_e( 'Color', 'aura-suite' ); ?></label>
                        <input type="text" id="veh-color" name="color" class="regular-text" placeholder="Blanco" maxlength="30">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="veh-vin" class="aura-veh-label-flex">
                            <span>VIN</span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Número de identificación vehicular (17 caracteres alfanuméricos del chasis).', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="text" id="veh-vin" name="vin" class="regular-text" placeholder="17 caracteres" maxlength="17">
                    </div>
                </div>

                </div><!-- /section identificación -->

                <!-- Sección: Características técnicas -->
                <div class="aura-veh-form-section">
                <div class="aura-veh-form-section-title">
                    <span class="dashicons dashicons-admin-tools"></span>
                    <?php esc_html_e( 'Características técnicas', 'aura-suite' ); ?>
                </div>

                <!-- Fila 3: tipo / combustible / transmisión -->
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="veh-type"><?php esc_html_e( 'Tipo', 'aura-suite' ); ?></label>
                        <select id="veh-type" name="type">
                            <option value="sedan"><?php esc_html_e( 'Sedán', 'aura-suite' ); ?></option>
                            <option value="suv">SUV</option>
                            <option value="pickup">Pickup</option>
                            <option value="van">Van</option>
                            <option value="bus">Bus</option>
                            <option value="motorcycle"><?php esc_html_e( 'Moto', 'aura-suite' ); ?></option>
                            <option value="truck"><?php esc_html_e( 'Camión', 'aura-suite' ); ?></option>
                            <option value="other"><?php esc_html_e( 'Otro', 'aura-suite' ); ?></option>
                        </select>
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="veh-fuel_type"><?php esc_html_e( 'Combustible', 'aura-suite' ); ?></label>
                        <select id="veh-fuel_type" name="fuel_type">
                            <option value="gasoline"><?php esc_html_e( 'Gasolina', 'aura-suite' ); ?></option>
                            <option value="diesel">Diesel</option>
                            <option value="electric"><?php esc_html_e( 'Eléctrico', 'aura-suite' ); ?></option>
                            <option value="hybrid"><?php esc_html_e( 'Híbrido', 'aura-suite' ); ?></option>
                            <option value="gas">Gas</option>
                        </select>
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="veh-transmission"><?php esc_html_e( 'Transmisión', 'aura-suite' ); ?></label>
                        <select id="veh-transmission" name="transmission">
                            <option value="manual"><?php esc_html_e( 'Manual', 'aura-suite' ); ?></option>
                            <option value="automatic"><?php esc_html_e( 'Automático', 'aura-suite' ); ?></option>
                        </select>
                    </div>
                </div>

                </div><!-- /section técnicas -->

                <!-- Sección: Datos operativos -->
                <div class="aura-veh-form-section">
                <div class="aura-veh-form-section-title">
                    <span class="dashicons dashicons-chart-bar"></span>
                    <?php esc_html_e( 'Datos operativos', 'aura-suite' ); ?>
                </div>

                <!-- Fila 4: km / tarifa / estado -->
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col">
                        <label for="veh-mileage" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Kilometraje actual', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Odómetro base actual; las salidas posteriores usan el valor mayor entre este campo y el último retorno.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="number" id="veh-mileage" name="mileage" class="regular-text" min="0" value="0">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="veh-rate_per_km" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Tarifa por km', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Tarifa sugerida para salidas tipo Renta de este vehículo. Si es 0 se usará la tarifa global.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <input type="number" id="veh-rate_per_km" name="rate_per_km" class="regular-text" min="0" step="0.01" value="0.00">
                    </div>
                    <div class="aura-veh-form-col">
                        <label for="veh-status" class="aura-veh-label-flex">
                            <span><?php esc_html_e( 'Estado', 'aura-suite' ); ?></span>
                            <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Controla si el vehículo aparece disponible para nuevas salidas o rentas.', 'aura-suite' ); ?>">?</span>
                        </label>
                        <select id="veh-status" name="status">
                            <option value="available"><?php esc_html_e( 'Disponible', 'aura-suite' ); ?></option>
                            <option value="maintenance"><?php esc_html_e( 'Mantenimiento', 'aura-suite' ); ?></option>
                            <option value="unavailable"><?php esc_html_e( 'Fuera de servicio', 'aura-suite' ); ?></option>
                        </select>
                    </div>
                </div>

                <!-- Notas -->
                <div class="aura-veh-form-row">
                    <div class="aura-veh-form-col" style="flex:1 1 100%;">
                        <label for="veh-notes"><?php esc_html_e( 'Notas', 'aura-suite' ); ?></label>
                        <textarea id="veh-notes" name="notes" rows="3" class="large-text"></textarea>
                    </div>
                </div>
                </div><!-- /section operativos -->

                <!-- Propiedad y Visibilidad Granular (ACL) -->
                <div class="aura-veh-form-section">
                    <div class="aura-veh-form-section-title">
                        <span class="dashicons dashicons-lock"></span>
                        <?php esc_html_e( 'Propiedad y Visibilidad (Control de Acceso)', 'aura-suite' ); ?>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Define si el vehículo es de empresa, de área o personal, y quiénes pueden ver toda su información.', 'aura-suite' ); ?>">?</span>
                    </div>
                    <div class="aura-veh-form-row">
                        <div class="aura-veh-form-col">
                            <label for="veh-ownership_scope" class="aura-veh-label-flex">
                                <span><?php esc_html_e( 'Propiedad / Alcance', 'aura-suite' ); ?></span>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Los vehículos personales quedan restringidos estrictamente al propietario y usuarios seleccionados.', 'aura-suite' ); ?>">?</span>
                            </label>
                            <select id="veh-ownership_scope" name="ownership_scope">
                                <option value="company"><?php esc_html_e( 'Empresa (Flota corporativa)', 'aura-suite' ); ?></option>
                                <option value="area"><?php esc_html_e( 'Asociado a Área(s)', 'aura-suite' ); ?></option>
                                <option value="personal"><?php esc_html_e( 'Personal / Privado', 'aura-suite' ); ?></option>
                            </select>
                        </div>
                        <div class="aura-veh-form-col">
                            <label for="veh-owner_user_id" class="aura-veh-label-flex">
                                <span><?php esc_html_e( 'Usuario propietario / responsable', 'aura-suite' ); ?></span>
                            </label>
                            <select id="veh-owner_user_id" name="owner_user_id">
                                <option value=""><?php esc_html_e( '— Ninguno / Institucional —', 'aura-suite' ); ?></option>
                                <?php foreach ( $eligible_users as $eu ) : ?>
                                <option value="<?php echo esc_attr( $eu['id'] ); ?>">
                                    <?php echo esc_html( $eu['display_name'] . ' (@' . $eu['user_login'] . ')' ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="aura-veh-form-col">
                            <label for="veh-visibility_mode" class="aura-veh-label-flex">
                                <span><?php esc_html_e( 'Modo de visibilidad', 'aura-suite' ); ?></span>
                                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'En "Solo usuarios seleccionados", ni siquiera usuarios de áreas o coordinadores globales verán el vehículo si no están en la lista.', 'aura-suite' ); ?>">?</span>
                            </label>
                            <select id="veh-visibility_mode" name="visibility_mode">
                                <option value="inherit"><?php esc_html_e( 'Según áreas / coordinadores (Heredado)', 'aura-suite' ); ?></option>
                                <option value="selected_only"><?php esc_html_e( 'Solo usuarios seleccionados y propietario (Estricto)', 'aura-suite' ); ?></option>
                            </select>
                        </div>
                    </div>
                    <div id="veh-visibility-hint" class="aura-veh-visibility-hint" style="display:none;">
                        <span class="dashicons dashicons-privacy"></span>
                        <span><?php esc_html_e( 'Modo estricto activo: únicamente el propietario y los usuarios seleccionados abajo tendrán acceso completo en Listado, Dashboard, Salidas, Comprobantes, Reportes y Auditoría.', 'aura-suite' ); ?></span>
                    </div>
                    <div class="aura-veh-form-row" style="margin-top:8px;">
                        <div class="aura-veh-form-col" style="flex:1 1 100%;">
                            <label><?php esc_html_e( 'Usuarios seleccionados con acceso completo a este vehículo:', 'aura-suite' ); ?></label>
                            <div id="veh-authorized-users-checklist" class="aura-veh-acl-checklist">
                                <?php foreach ( $eligible_users as $eu ) : ?>
                                <label class="aura-veh-acl-chip">
                                    <input type="checkbox" class="veh-auth-user-cb" value="<?php echo esc_attr( $eu['id'] ); ?>">
                                    <span><?php echo esc_html( $eu['display_name'] ); ?></span>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div><!-- /section propiedad y visibilidad -->

                </div><!-- .aura-veh-form-main -->

                <!-- Sidebar: foto principal -->
                <div class="aura-veh-form-sidebar">
                <div class="aura-veh-form-section">
                <div class="aura-veh-form-section-title">
                    <span class="dashicons dashicons-format-image"></span>
                    <?php esc_html_e( 'Foto principal', 'aura-suite' ); ?>
                    <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Imagen principal mostrada en la tabla, el selector visual de salidas y el detalle del vehículo.', 'aura-suite' ); ?>">?</span>
                </div>
                <input type="hidden" id="veh-photo" value="">
                <div id="aura-veh-photo-preview" style="margin-bottom:10px;min-height:80px;border-radius:4px;overflow:hidden;background:#f0f0f0;"></div>
                <div style="display:flex;flex-direction:column;gap:6px;">
                    <button type="button" id="aura-veh-photo-select-btn" class="btn btn-secondary btn-sm" style="width:100%;display:flex;align-items:center;justify-content:center;gap:6px;">
                        <span class="dashicons dashicons-format-image"></span>
                        <?php esc_html_e( 'Seleccionar / Cambiar Foto', 'aura-suite' ); ?>
                    </button>
                    <button type="button" id="aura-veh-photo-remove-btn" class="btn btn-rose btn-sm" style="display:none;width:100%;text-align:center;">
                        <?php esc_html_e( 'Quitar foto', 'aura-suite' ); ?>
                    </button>
                </div>
                <p class="description" style="margin-top:8px;font-size:11px;"><?php esc_html_e( 'Proporción 4:3. Se recortará al guardar.', 'aura-suite' ); ?></p>
                </div><!-- /section foto -->
                </div><!-- .aura-veh-form-sidebar -->

                </div><!-- .aura-veh-form-layout -->

                <div id="aura-veh-form-error" class="notice notice-error" style="display:none;margin:10px 0;padding:8px 12px;"></div>
            </form>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
            <button type="button" id="aura-veh-form-submit" class="btn btn-primary btn-shimmer">
                <?php esc_html_e( 'Guardar', 'aura-suite' ); ?>
            </button>
        </div>

    </div><!-- .aura-veh-modal-content -->
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Gestión de áreas
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-areas" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-areas-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-modal-areas-title"><?php esc_html_e( 'Gestión de Áreas', 'aura-suite' ); ?></h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-veh-areas-vehicle-id" value="">
            <p class="description aura-veh-label-flex">
                <span><?php esc_html_e( 'Áreas asignadas actualmente:', 'aura-suite' ); ?></span>
                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'La primera área asignada actúa como Área Principal (define su color de énfasis y etiquetas QR).', 'aura-suite' ); ?>">?</span>
            </p>
            <div id="aura-veh-current-areas"></div>

            <hr>
            <p class="description"><?php esc_html_e( 'Asignar nueva área:', 'aura-suite' ); ?></p>
            <div style="display:flex;gap:8px;align-items:center;">
                <select id="aura-veh-area-select" class="form-select" style="flex:1;">
                    <option value=""><?php esc_html_e( '— Seleccionar área —', 'aura-suite' ); ?></option>
                </select>
                <button type="button" id="aura-veh-area-assign-btn" class="btn btn-primary btn-shimmer">
                    <?php esc_html_e( 'Asignar', 'aura-suite' ); ?>
                </button>
            </div>
            <div id="aura-veh-areas-msg" style="margin-top:8px;"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Usuarios autorizados (Visibilidad granular / ACL)
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-users" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-users-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-modal-users-title">
                <span class="dashicons dashicons-admin-users" style="vertical-align:middle;"></span>
                <?php esc_html_e( 'Usuarios Autorizados del Vehículo', 'aura-suite' ); ?>
            </h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-veh-users-vehicle-id" value="">
            <div id="aura-veh-users-scope-summary" style="margin-bottom:10px;font-size:12.5px;color:var(--aura-text-muted);"></div>
            <p class="description"><?php esc_html_e( 'Usuarios con acceso directo a toda la información de este vehículo:', 'aura-suite' ); ?></p>
            <div id="aura-veh-current-users" style="min-height:36px;margin-bottom:14px;"></div>

            <hr>
            <p class="description"><?php esc_html_e( 'Agregar usuario autorizado:', 'aura-suite' ); ?></p>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <select id="aura-veh-user-select" class="form-select" style="flex:2 1 200px;">
                    <option value=""><?php esc_html_e( '— Seleccionar usuario —', 'aura-suite' ); ?></option>
                    <?php foreach ( $eligible_users as $eu ) : ?>
                    <option value="<?php echo esc_attr( $eu['id'] ); ?>">
                        <?php echo esc_html( $eu['display_name'] . ' (@' . $eu['user_login'] . ')' ); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <select id="aura-veh-user-level" class="form-select" style="flex:1 1 130px;">
                    <option value="operator"><?php esc_html_e( 'Operador', 'aura-suite' ); ?></option>
                    <option value="viewer"><?php esc_html_e( 'Solo lectura', 'aura-suite' ); ?></option>
                    <option value="manager"><?php esc_html_e( 'Gestor', 'aura-suite' ); ?></option>
                </select>
                <button type="button" id="aura-veh-user-assign-btn" class="btn btn-primary btn-shimmer">
                    <?php esc_html_e( 'Agregar', 'aura-suite' ); ?>
                </button>
            </div>
            <div id="aura-veh-users-msg" style="margin-top:8px;"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Dar de baja
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-unavailable" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-unavailable-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-modal-unavailable-title"><?php esc_html_e( 'Dar de Baja', 'aura-suite' ); ?></h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-veh-unavail-vehicle-id" value="">
            <div class="aura-veh-form-row">
                <div class="aura-veh-form-col" style="flex:1 1 100%;">
                    <label for="aura-veh-unavail-reason"><strong><?php esc_html_e( 'Motivo *', 'aura-suite' ); ?></strong></label>
                    <input type="text" id="aura-veh-unavail-reason" class="large-text"
                           placeholder="<?php esc_attr_e( 'Ej.: Accidente, retiro definitivo…', 'aura-suite' ); ?>">
                </div>
            </div>
            <div class="aura-veh-form-row">
                <div class="aura-veh-form-col" style="flex:1 1 100%;">
                    <label for="aura-veh-unavail-notes"><?php esc_html_e( 'Observaciones', 'aura-suite' ); ?></label>
                    <textarea id="aura-veh-unavail-notes" rows="3" class="large-text"></textarea>
                </div>
            </div>
            <div id="aura-veh-unavail-msg" style="margin-top:8px;"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
            <button type="button" id="aura-veh-unavail-submit" class="btn btn-amber btn-shimmer">
                <?php esc_html_e( 'Dar de Baja', 'aura-suite' ); ?>
            </button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Transferir
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-transfer" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-transfer-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-modal-transfer-title"><?php esc_html_e( 'Transferir Vehículo', 'aura-suite' ); ?></h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-veh-transfer-vehicle-id" value="">
            <div class="aura-veh-form-row">
                <div class="aura-veh-form-col">
                    <label for="aura-veh-transfer-from" class="aura-veh-label-flex">
                        <strong><?php esc_html_e( 'Área origen *', 'aura-suite' ); ?></strong>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Área actual desde la que se retirará el vehículo al completar la transferencia.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <select id="aura-veh-transfer-from" class="form-select" style="width:100%;"></select>
                </div>
                <div class="aura-veh-form-col">
                    <label for="aura-veh-transfer-to" class="aura-veh-label-flex">
                        <strong><?php esc_html_e( 'Área destino *', 'aura-suite' ); ?></strong>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Nueva área operativa que asumirá el vehículo.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <select id="aura-veh-transfer-to" class="form-select" style="width:100%;"></select>
                </div>
            </div>
            <div id="aura-veh-transfer-msg" style="margin-top:8px;"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
            <button type="button" id="aura-veh-transfer-submit" class="btn btn-primary btn-shimmer">
                <?php esc_html_e( 'Transferir', 'aura-suite' ); ?>
            </button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Fotos
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-photos" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-photos-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-large">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-modal-photos-title"><?php esc_html_e( 'Fotos', 'aura-suite' ); ?></h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-veh-photos-vehicle-id" value="">
            <div id="aura-veh-photos-gallery" class="aura-veh-photos-gallery"></div>

            <?php if ( $can_edit ) : ?>
            <hr>
            <p class="description aura-veh-label-flex">
                <span><?php esc_html_e( 'Añadir fotos (máx 10, 2 MB, JPG/PNG/WebP):', 'aura-suite' ); ?></span>
                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Las fotografías de galería se muestran al abrir el modal de detalle y permiten navegación en Lightbox.', 'aura-suite' ); ?>">?</span>
            </p>
            <div class="aura-veh-photo-upload-wrap">
                <label for="aura-veh-photo-file" class="btn btn-secondary btn-sm">
                    <span class="dashicons dashicons-upload"></span>
                    <?php esc_html_e( 'Seleccionar imagen', 'aura-suite' ); ?>
                </label>
                <input type="file" id="aura-veh-photo-file" accept=".jpg,.jpeg,.png,.webp" style="display:none;">
                <span id="aura-veh-photo-filename" style="margin-left:8px;"></span>
                <button type="button" id="aura-veh-photo-upload-btn" class="btn btn-primary btn-sm btn-shimmer" style="display:none;">
                    <?php esc_html_e( 'Subir', 'aura-suite' ); ?>
                </button>
            </div>
            <div id="aura-veh-photos-msg" style="margin-top:8px;"></div>
            <?php endif; ?>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Usuarios autorizados (Visibilidad granular / ACL)
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-users" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-users-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-modal-users-title">
                <span class="dashicons dashicons-admin-users" style="vertical-align:middle;"></span>
                <?php esc_html_e( 'Usuarios Autorizados del Vehículo', 'aura-suite' ); ?>
            </h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-veh-users-vehicle-id" value="">
            <div id="aura-veh-users-scope-summary" style="margin-bottom:10px;font-size:12.5px;color:var(--aura-text-muted);"></div>
            <p class="description"><?php esc_html_e( 'Usuarios con acceso directo a toda la información de este vehículo:', 'aura-suite' ); ?></p>
            <div id="aura-veh-current-users" style="min-height:36px;margin-bottom:14px;"></div>

            <hr>
            <p class="description"><?php esc_html_e( 'Agregar usuario autorizado:', 'aura-suite' ); ?></p>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <select id="aura-veh-user-select" class="form-select" style="flex:2 1 200px;">
                    <option value=""><?php esc_html_e( '— Seleccionar usuario —', 'aura-suite' ); ?></option>
                    <?php foreach ( $eligible_users as $eu ) : ?>
                    <option value="<?php echo esc_attr( $eu['id'] ); ?>">
                        <?php echo esc_html( $eu['display_name'] . ' (@' . $eu['user_login'] . ')' ); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <select id="aura-veh-user-level" class="form-select" style="flex:1 1 130px;">
                    <option value="operator"><?php esc_html_e( 'Operador', 'aura-suite' ); ?></option>
                    <option value="viewer"><?php esc_html_e( 'Solo lectura', 'aura-suite' ); ?></option>
                    <option value="manager"><?php esc_html_e( 'Gestor', 'aura-suite' ); ?></option>
                </select>
                <button type="button" id="aura-veh-user-assign-btn" class="btn btn-primary btn-shimmer">
                    <?php esc_html_e( 'Agregar', 'aura-suite' ); ?>
                </button>
            </div>
            <div id="aura-veh-users-msg" style="margin-top:8px;"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Expediente Digital y Comprobantes (Google Drive / Local)
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-documents" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-docs-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-large aura-veh-view-modal-content">

        <div class="aura-veh-modal-header aura-veh-view-header">
            <h2 id="aura-veh-modal-docs-title">
                <span class="dashicons dashicons-media-document" style="vertical-align:middle;"></span>
                <?php esc_html_e( 'Expediente Digital y Comprobantes', 'aura-suite' ); ?>
                <span id="aura-veh-docs-veh-badge" class="badge badge-indigo" style="margin-left:8px;"></span>
            </h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-veh-docs-vehicle-id" value="">

            <div id="aura-veh-docs-drive-banner" class="alert-card alert-info aura-veh-docs-banner"></div>

            <?php if ( $can_edit ) : ?>
            <div class="aura-veh-docs-upload-box">
                <h4>
                    <span class="dashicons dashicons-cloud-upload"></span>
                    <?php esc_html_e( 'Subir comprobante, factura, compra o antecedente', 'aura-suite' ); ?>
                </h4>
                <form id="aura-veh-doc-upload-form" autocomplete="off">
                    <div class="aura-veh-form-row">
                        <div class="aura-veh-form-col">
                            <label for="aura-veh-doc-category"><strong><?php esc_html_e( 'Categoría *', 'aura-suite' ); ?></strong></label>
                            <select id="aura-veh-doc-category" name="category" required>
                                <?php
                                $doc_cats = class_exists( 'Aura_Vehicle_Document_Manager' ) ? Aura_Vehicle_Document_Manager::get_categories() : array();
                                foreach ( $doc_cats as $ckey => $clabel ) :
                                ?>
                                <option value="<?php echo esc_attr( $ckey ); ?>"><?php echo esc_html( $clabel ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="aura-veh-form-col" style="flex:2 1 240px;">
                            <label for="aura-veh-doc-title"><strong><?php esc_html_e( 'Título / Concepto *', 'aura-suite' ); ?></strong></label>
                            <input type="text" id="aura-veh-doc-title" name="title" class="regular-text" maxlength="180" required placeholder="<?php esc_attr_e( 'Ej.: Factura compra llantas / Póliza seguro 2026', 'aura-suite' ); ?>">
                        </div>
                        <div class="aura-veh-form-col">
                            <label for="aura-veh-doc-date"><?php esc_html_e( 'Fecha documento', 'aura-suite' ); ?></label>
                            <input type="date" id="aura-veh-doc-date" name="document_date" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
                        </div>
                    </div>

                    <div class="aura-veh-form-row">
                        <div class="aura-veh-form-col">
                            <label for="aura-veh-doc-provider"><?php esc_html_e( 'Proveedor / Taller / Emisor', 'aura-suite' ); ?></label>
                            <input type="text" id="aura-veh-doc-provider" name="provider_name" class="regular-text" maxlength="150" placeholder="<?php esc_attr_e( 'Ej.: Agencia, Refaccionaria, Aseguradora', 'aura-suite' ); ?>">
                        </div>
                        <div class="aura-veh-form-col">
                            <label for="aura-veh-doc-amount"><?php esc_html_e( 'Monto (opcional)', 'aura-suite' ); ?></label>
                            <input type="number" id="aura-veh-doc-amount" name="amount" class="small-text" min="0" step="0.01" placeholder="0.00">
                        </div>
                        <div class="aura-veh-form-col" style="flex:2 1 240px;">
                            <label for="aura-veh-doc-trip"><?php esc_html_e( 'Vincular a salida / mantenimiento (opcional)', 'aura-suite' ); ?></label>
                            <select id="aura-veh-doc-trip" name="trip_id">
                                <option value="0"><?php esc_html_e( '— General del vehículo (sin salida específica) —', 'aura-suite' ); ?></option>
                            </select>
                        </div>
                    </div>

                    <div class="aura-veh-form-row">
                        <div class="aura-veh-form-col" style="flex:2 1 320px;">
                            <label for="aura-veh-doc-desc"><?php esc_html_e( 'Notas / Antecedentes', 'aura-suite' ); ?></label>
                            <input type="text" id="aura-veh-doc-desc" name="description" class="large-text" placeholder="<?php esc_attr_e( 'Garantía, número de factura, observaciones…', 'aura-suite' ); ?>">
                        </div>
                        <div class="aura-veh-form-col" style="flex:1 1 260px;">
                            <label for="aura-veh-doc-file"><strong><?php esc_html_e( 'Archivo (Imagen, PDF, Office, XML — máx. 15 MB) *', 'aura-suite' ); ?></strong></label>
                            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                <label for="aura-veh-doc-file" class="btn btn-secondary btn-sm">
                                    <span class="dashicons dashicons-paperclip"></span>
                                    <?php esc_html_e( 'Elegir archivo', 'aura-suite' ); ?>
                                </label>
                                <input type="file" id="aura-veh-doc-file" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.xml,.zip" style="display:none;">
                                <span id="aura-veh-doc-filename" style="font-size:12px;color:var(--aura-text-muted);max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>
                            </div>
                        </div>
                    </div>

                    <div style="display:flex;justify-content:flex-end;gap:10px;align-items:center;margin-top:8px;">
                        <span id="aura-veh-docs-msg" style="font-size:12.5px;"></span>
                        <button type="submit" id="aura-veh-doc-upload-btn" class="btn btn-primary btn-sm btn-shimmer">
                            <span class="dashicons dashicons-cloud-upload"></span>
                            <?php esc_html_e( 'Subir Comprobante', 'aura-suite' ); ?>
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <div class="aura-veh-docs-toolbar">
                <strong style="font-size:13.5px;"><?php esc_html_e( 'Archivos registrados', 'aura-suite' ); ?></strong>
                <div style="display:flex;gap:8px;align-items:center;">
                    <select id="aura-veh-docs-filter-cat" class="form-select" style="min-width:200px;">
                        <option value=""><?php esc_html_e( 'Todas las categorías', 'aura-suite' ); ?></option>
                        <?php foreach ( $doc_cats as $ckey => $clabel ) : ?>
                        <option value="<?php echo esc_attr( $ckey ); ?>"><?php echo esc_html( $clabel ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div id="aura-veh-docs-list" class="aura-dt-wrapper"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Usuarios autorizados (Visibilidad granular / ACL)
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-users" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-users-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-modal-users-title">
                <span class="dashicons dashicons-admin-users" style="vertical-align:middle;"></span>
                <?php esc_html_e( 'Usuarios Autorizados del Vehículo', 'aura-suite' ); ?>
            </h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-veh-users-vehicle-id" value="">
            <div id="aura-veh-users-scope-summary" style="margin-bottom:10px;font-size:12.5px;color:var(--aura-text-muted);"></div>
            <p class="description"><?php esc_html_e( 'Usuarios con acceso directo a toda la información de este vehículo:', 'aura-suite' ); ?></p>
            <div id="aura-veh-current-users" style="min-height:36px;margin-bottom:14px;"></div>

            <hr>
            <p class="description"><?php esc_html_e( 'Agregar usuario autorizado:', 'aura-suite' ); ?></p>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <select id="aura-veh-user-select" class="form-select" style="flex:2 1 200px;">
                    <option value=""><?php esc_html_e( '— Seleccionar usuario —', 'aura-suite' ); ?></option>
                    <?php foreach ( $eligible_users as $eu ) : ?>
                    <option value="<?php echo esc_attr( $eu['id'] ); ?>">
                        <?php echo esc_html( $eu['display_name'] . ' (@' . $eu['user_login'] . ')' ); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <select id="aura-veh-user-level" class="form-select" style="flex:1 1 130px;">
                    <option value="operator"><?php esc_html_e( 'Operador', 'aura-suite' ); ?></option>
                    <option value="viewer"><?php esc_html_e( 'Solo lectura', 'aura-suite' ); ?></option>
                    <option value="manager"><?php esc_html_e( 'Gestor', 'aura-suite' ); ?></option>
                </select>
                <button type="button" id="aura-veh-user-assign-btn" class="btn btn-primary btn-shimmer">
                    <?php esc_html_e( 'Agregar', 'aura-suite' ); ?>
                </button>
            </div>
            <div id="aura-veh-users-msg" style="margin-top:8px;"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Visor de Documento (PDF / Vista previa)
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-doc-preview" class="aura-veh-modal aura-veh-modal--nested" data-nested-modal="true" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-doc-preview-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-large aura-veh-view-modal-content">
        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-doc-preview-title"><?php esc_html_e( 'Vista previa de documento', 'aura-suite' ); ?></h2>
            <a id="aura-veh-doc-preview-download" href="#" class="btn btn-sm btn-glass" target="_blank" rel="noopener" style="margin-left:auto;margin-right:8px;">
                <span class="dashicons dashicons-download"></span>
                <?php esc_html_e( 'Descargar', 'aura-suite' ); ?>
            </a>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>
        <div class="aura-veh-modal-body" id="aura-veh-doc-preview-body"></div>
    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Recortar foto (Cropper.js)
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-crop-modal" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-crop-modal-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-large">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-crop-modal-title"><?php esc_html_e( 'Ajustar Foto', 'aura-suite' ); ?></h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body" style="text-align:center;">
            <div style="max-height:420px;overflow:hidden;background:#000;display:flex;align-items:center;justify-content:center;">
                <img id="aura-veh-crop-img" src="" alt="" style="max-width:100%;display:block;">
            </div>
            <p class="description" style="margin-top:8px;"><?php esc_html_e( 'Ajusta el área de recorte (proporción 4:3). Luego haz clic en "Aplicar".', 'aura-suite' ); ?></p>
            <div id="aura-veh-crop-msg" style="margin-top:8px;display:none;"></div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
            <button type="button" id="aura-veh-crop-apply" class="btn btn-primary btn-shimmer">
                <?php esc_html_e( 'Aplicar recorte', 'aura-suite' ); ?>
            </button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Confirmar eliminación
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-delete" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-delete-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-sm">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-modal-delete-title"><?php esc_html_e( 'Confirmar eliminación', 'aura-suite' ); ?></h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body">
            <input type="hidden" id="aura-veh-delete-vehicle-id" value="">
            <p><?php esc_html_e( '¿Eliminar este vehículo? Esta acción no se puede deshacer.', 'aura-suite' ); ?></p>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
            <button type="button" id="aura-veh-delete-confirm" class="btn btn-rose btn-shimmer">
                <?php esc_html_e( 'Eliminar', 'aura-suite' ); ?>
            </button>
        </div>

    </div>
</div>


<!-- ══════════════════════════════════════════════════════════════
     MODAL: Código QR del vehículo
══════════════════════════════════════════════════════════════ -->
<div id="aura-veh-modal-qr" class="aura-veh-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="aura-veh-modal-qr-title">
    <div class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content aura-veh-modal-sm">

        <div class="aura-veh-modal-header">
            <h2 id="aura-veh-modal-qr-title">
                <span class="dashicons dashicons-share" style="vertical-align:middle;"></span>
                <?php esc_html_e( 'Código QR', 'aura-suite' ); ?>
                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Permite imprimir etiquetas en hoja Carta a color para despachar o recibir el vehículo desde el móvil.', 'aura-suite' ); ?>">?</span>
            </h2>
            <button type="button" class="aura-veh-modal-close dashicons dashicons-no-alt" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>"></button>
        </div>

        <div class="aura-veh-modal-body" style="text-align:center;padding:20px;">
            <input type="hidden" id="aura-veh-qr-vehicle-id" value="">
            <p id="aura-veh-qr-vehicle-name" style="font-weight:600;font-size:15px;margin:0 0 12px;"></p>

            <!-- Loader -->
            <div id="aura-veh-qr-loader" style="padding:30px 0;">
                <span class="spinner is-active" style="float:none;margin:0 auto;display:block;"></span>
            </div>

            <!-- Contenedor QR (se inyecta dinámicamente) -->
            <div id="aura-veh-qr-canvas-wrap" style="display:none;">
                <div id="aura-veh-qr-canvas" style="display:inline-block;padding:12px;background:#fff;border:1px solid #ddd;border-radius:8px;"></div>
                <p class="description" style="margin-top:10px;font-size:12px;word-break:break-all;" id="aura-veh-qr-url-text"></p>
            </div>

            <!-- Sin QR -->
            <div id="aura-veh-qr-empty" style="display:none;padding:20px 0;">
                <span class="dashicons dashicons-share" style="font-size:40px;color:#ccc;display:block;margin:0 auto 10px;"></span>
                <p style="color:#666;"><?php esc_html_e( 'Este vehículo aún no tiene QR. Haz clic en "Generar QR".', 'aura-suite' ); ?></p>
            </div>

            <!-- Mensaje error/éxito -->
            <div id="aura-veh-qr-msg" style="margin-top:10px;display:none;"></div>

            <!-- Botones de acción QR -->
            <div id="aura-veh-qr-actions" style="display:none;margin-top:16px;display:flex;flex-wrap:wrap;gap:8px;justify-content:center;">
                <button type="button" id="aura-veh-qr-download" class="btn btn-secondary btn-sm">
                    <span class="dashicons dashicons-download" style="vertical-align:middle;"></span>
                    <?php esc_html_e( 'Descargar PNG', 'aura-suite' ); ?>
                </button>
                <button type="button" id="aura-veh-qr-copy" class="btn btn-secondary btn-sm">
                    <span class="dashicons dashicons-clipboard" style="vertical-align:middle;"></span>
                    <?php esc_html_e( 'Copiar URL', 'aura-suite' ); ?>
                </button>
                <button type="button" id="aura-veh-qr-print" class="btn btn-emerald btn-sm btn-shimmer aura-veh-qr-print-btn" title="<?php esc_attr_e( 'Genera una hoja tamaño Carta a color con varios tipos de etiquetas para recortar', 'aura-suite' ); ?>">
                    <span class="dashicons dashicons-printer" style="vertical-align:middle;"></span>
                    <?php esc_html_e( 'Imprimir etiqueta', 'aura-suite' ); ?>
                </button>
                <?php if ( $can_edit ) : ?>
                <button type="button" id="aura-veh-qr-invalidate" class="btn btn-rose btn-sm">
                    <span class="dashicons dashicons-update" style="vertical-align:middle;"></span>
                    <?php esc_html_e( 'Regenerar QR', 'aura-suite' ); ?>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="aura-veh-modal-footer">
            <button type="button" id="aura-veh-qr-generate" class="btn btn-primary btn-shimmer" style="display:none;">
                <span class="dashicons dashicons-share" style="vertical-align:middle;"></span>
                <?php esc_html_e( 'Generar QR', 'aura-suite' ); ?>
            </button>
            <button type="button" class="btn btn-secondary aura-veh-modal-close"><?php esc_html_e( 'Cerrar', 'aura-suite' ); ?></button>
        </div>

    </div>
</div>
