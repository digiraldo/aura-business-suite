<?php
/**
 * Vista: Catálogos — Fase 4
 * Gestión de destinos, propósitos y gastos configurables de la flota.
 *
 * @package Aura_Business_Suite\Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! current_user_can( 'aura_vehicles_edit' ) && ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'No tienes permisos para acceder a los catálogos.', 'aura-suite' ) );
}

$can_manage = current_user_can( 'aura_vehicles_edit' ) || current_user_can( 'manage_options' );

// Áreas activas para el selector en el modal
global $wpdb;
$areas = $wpdb->get_results(
    "SELECT id, name FROM {$wpdb->prefix}aura_areas WHERE status = 'active' ORDER BY name ASC"
) ?: array();

// Iconos dashicons disponibles para catálogos
$available_icons = array(
    // Ubicación / destino
    'dashicons-location'        => __( 'Ubicación', 'aura-suite' ),
    'dashicons-location-alt'    => __( 'Marcador', 'aura-suite' ),
    'dashicons-admin-home'      => __( 'Casa', 'aura-suite' ),
    'dashicons-building'        => __( 'Edificio', 'aura-suite' ),
    'dashicons-store'           => __( 'Tienda', 'aura-suite' ),
    'dashicons-airplane'        => __( 'Avión', 'aura-suite' ),
    // Transporte
    'dashicons-car'             => __( 'Auto', 'aura-suite' ),
    'dashicons-carrot'          => __( 'Ruta', 'aura-suite' ),
    'dashicons-cart'            => __( 'Carga', 'aura-suite' ),
    // Trabajo / propósito
    'dashicons-businessman'     => __( 'Persona', 'aura-suite' ),
    'dashicons-groups'          => __( 'Grupo', 'aura-suite' ),
    'dashicons-clipboard'       => __( 'Portapapeles', 'aura-suite' ),
    'dashicons-media-document'  => __( 'Documento', 'aura-suite' ),
    'dashicons-hammer'          => __( 'Herramienta', 'aura-suite' ),
    'dashicons-admin-tools'     => __( 'Herramientas', 'aura-suite' ),
    'dashicons-chart-bar'       => __( 'Gráfico', 'aura-suite' ),
    'dashicons-megaphone'       => __( 'Anuncio', 'aura-suite' ),
    'dashicons-calendar-alt'    => __( 'Calendario', 'aura-suite' ),
    // Finanzas / gastos
    'dashicons-money-alt'       => __( 'Dinero', 'aura-suite' ),
    'dashicons-tag'             => __( 'Etiqueta', 'aura-suite' ),
    'dashicons-tickets-alt'     => __( 'Ticket', 'aura-suite' ),
    'dashicons-admin-generic'   => __( 'Genérico', 'aura-suite' ),
    // Mantenimiento
    'dashicons-admin-settings'  => __( 'Configuración', 'aura-suite' ),
    'dashicons-update'          => __( 'Actualizar', 'aura-suite' ),
    'dashicons-welcome-widgets-menus' => __( 'Lista', 'aura-suite' ),
    // Otros
    'dashicons-star-filled'     => __( 'Estrella', 'aura-suite' ),
    'dashicons-info'            => __( 'Info', 'aura-suite' ),
    'dashicons-marker'          => __( 'Marcador 2', 'aura-suite' ),
    'dashicons-plus-alt'        => __( 'Plus', 'aura-suite' ),
);

$tabs = array(
    'destination' => array( 'label' => __( 'Destinos', 'aura-suite' ),    'icon' => 'dashicons-location',  'singular' => __( 'Destino', 'aura-suite' ) ),
    'purpose'     => array( 'label' => __( 'Propósitos', 'aura-suite' ),  'icon' => 'dashicons-clipboard',  'singular' => __( 'Propósito', 'aura-suite' ) ),
    'expense'     => array( 'label' => __( 'Gastos', 'aura-suite' ),      'icon' => 'dashicons-money-alt',  'singular' => __( 'Gasto', 'aura-suite' ) ),
);
$settings_url = admin_url( 'admin.php?page=aura-vehicles-settings' );
$trips_url    = admin_url( 'admin.php?page=aura-vehicles-trips' );

$cat_colors = array(
    '#2271b1', '#4f46e5', '#7c3aed', '#0891b2', '#059669',
    '#10b981', '#f59e0b', '#f97316', '#ef4444', '#ec4899', '#64748b',
);
?>

<div class="aura-app-wrapper aura-vehicles-catalogs-page">
<div class="wrap aura-app-context aura-vehicles-catalogs" id="aura-catalogs-page">

    <?php
    if ( class_exists( 'Aura_UI' ) ) {
        Aura_UI::render_page_header( array(
            'title'    => __( 'Catálogos de Flota', 'aura-suite' ),
            'subtitle' => __( 'Configura destinos, propósitos de viaje y conceptos de gasto reutilizables en salidas y check-in.', 'aura-suite' ),
            'icon'     => 'dashicons-category',
            'variant'  => 'glass',
            'badges'   => array(
                array(
                    'label'   => __( 'Drag & Drop Activo', 'aura-suite' ),
                    'variant' => 'indigo',
                    'tooltip' => __( 'Arrastra las tarjetas para definir el orden en que aparecen en los formularios', 'aura-suite' ),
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
                    'label' => __( 'Configuración', 'aura-suite' ),
                    'url'   => $settings_url,
                    'icon'  => 'dashicons-admin-settings',
                    'class' => 'btn btn-glass btn-lift',
                ),
            ),
        ) );
    }
    ?>

    <!-- ── Aviso de notificaciones ────────────────────────── -->
    <div id="aura-cat-notice" class="notice alert-card" style="display:none;margin:12px 0;">
        <p class="aura-cat-notice-text"></p>
    </div>

    <!-- ═══════════════════════════════════════════════════════
         PESTAÑAS
    ═══════════════════════════════════════════════════════ -->
    <nav class="aura-cat-tabs tabs-bar" role="tablist">
        <?php foreach ( $tabs as $type => $tab ) : ?>
        <button
            type="button"
            class="tab-btn aura-cat-tab<?php echo 'destination' === $type ? ' active is-active' : ''; ?>"
            data-type="<?php echo esc_attr( $type ); ?>"
            role="tab"
            aria-selected="<?php echo 'destination' === $type ? 'true' : 'false'; ?>"
        >
            <span class="dashicons <?php echo esc_attr( $tab['icon'] ); ?>"></span>
            <span><?php echo esc_html( $tab['label'] ); ?></span>
            <span id="aura-cat-count-<?php echo esc_attr( $type ); ?>" class="badge badge-indigo aura-cat-tab-count">0</span>
        </button>
        <?php endforeach; ?>
    </nav>

    <!-- ═══════════════════════════════════════════════════════
         PANELES (Tarjetas con SortableJS)
    ═══════════════════════════════════════════════════════ -->
    <?php foreach ( $tabs as $type => $tab ) : ?>
    <div
        id="aura-cat-panel-<?php echo esc_attr( $type ); ?>"
        class="aura-glass-card aura-cat-panel"
        <?php echo 'destination' !== $type ? 'style="display:none"' : ''; ?>
    >
        <div class="aura-cat-panel-header">
            <p class="aura-cat-panel-desc aura-veh-label-flex">
                <span>
                    <?php
                    $descriptions = array(
                        'destination' => __( 'Lista de destinos disponibles para registrar en salidas de tipo Encargo. Las áreas pueden tener sus propios destinos adicionales.', 'aura-suite' ),
                        'purpose'     => __( 'Propósitos o motivos de viaje para salidas de tipo Encargo. Se ven en el formulario de nueva salida.', 'aura-suite' ),
                        'expense'     => __( 'Tipos de gastos que pueden registrarse al hacer el check-in de una salida. El total se suma automáticamente.', 'aura-suite' ),
                    );
                    echo esc_html( $descriptions[ $type ] );
                    ?>
                </span>
                <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Arrastra el ícono de orden en cada tarjeta para reorganizar cómo aparecen en los formularios de salida y check-in.', 'aura-suite' ); ?>">?</span>
            </p>
            <?php if ( $can_manage ) : ?>
            <button type="button" class="btn btn-indigo btn-shimmer btn-lift aura-cat-btn-new" data-type="<?php echo esc_attr( $type ); ?>">
                <span class="dashicons dashicons-plus-alt2"></span>
                <span><?php echo esc_html( sprintf( __( 'Nuevo %s', 'aura-suite' ), $tab['singular'] ) ); ?></span>
            </button>
            <?php endif; ?>
        </div>

        <div id="aura-cat-grid-<?php echo esc_attr( $type ); ?>" class="aura-cat-grid">
            <div class="aura-cat-empty-state">
                <span class="spinner is-active" style="float:none;vertical-align:middle;"></span>
                <?php esc_html_e( 'Cargando…', 'aura-suite' ); ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <div class="adp-footer">
        <p><?php esc_html_e( 'Desarrollado con ❤️ por', 'aura-suite' ); ?> <strong><a href="https://github.com/digiraldo" target="_blank" rel="noopener noreferrer" class="adp-footer-link"><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" class="adp-footer-link__icon"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61-.546-1.387-1.333-1.757-1.333-1.757-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222 0 1.606-.015 2.896-.015 3.286 0 .315.216.694.825.576C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg> Diego Giraldo</a></strong> &bull; <?php esc_html_e( 'Versión', 'aura-suite' ); ?> <?php echo esc_html( defined( 'AURA_VERSION' ) ? AURA_VERSION : '1.0.0' ); ?> &bull; Aura Business Suite &copy; <?php echo esc_html( date( 'Y' ) ); ?></p>
    </div>

</div><!-- .wrap -->
</div><!-- .aura-app-wrapper -->


<!-- ═══════════════════════════════════════════════════════════
     MODAL CREAR / EDITAR
═══════════════════════════════════════════════════════════ -->
<div id="aura-cat-modal" class="aura-veh-modal" data-aura-skeleton-type="default" style="display:none;">
    <div id="aura-cat-modal-overlay" class="aura-veh-modal-overlay"></div>
    <div class="aura-veh-modal-content" role="dialog" aria-modal="true" aria-labelledby="aura-cat-modal-title">

        <div class="aura-veh-modal-header aura-veh-modal-header--accent">
            <div class="aura-veh-modal-heading">
                <span class="aura-veh-modal-heading-icon"><span class="dashicons dashicons-category"></span></span>
                <h2 id="aura-cat-modal-title"><?php esc_html_e( 'Nuevo Destino', 'aura-suite' ); ?></h2>
            </div>
            <button type="button" class="aura-veh-modal-close aura-cat-modal-close" aria-label="<?php esc_attr_e( 'Cerrar', 'aura-suite' ); ?>">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>

        <form id="aura-cat-form" autocomplete="off">
            <input type="hidden" id="aura-cat-field-type" name="type">

            <div class="aura-veh-modal-body">

                <!-- Nombre -->
                <div class="aura-veh-form-field">
                    <label for="aura-cat-name" class="aura-veh-label-flex">
                        <span><?php esc_html_e( 'Nombre', 'aura-suite' ); ?> <span class="required">*</span></span>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Texto corto visible en los selectores de Salidas y Check-in.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <div class="input-group">
                        <span class="input-group-text">🏷️</span>
                        <input
                            type="text"
                            id="aura-cat-name"
                            name="name"
                            class="form-control"
                            maxlength="150"
                            required
                            placeholder="<?php esc_attr_e( 'Ej. Aeropuerto Internacional', 'aura-suite' ); ?>"
                        >
                    </div>
                </div>

                <!-- Descripción -->
                <div class="aura-veh-form-field">
                    <label for="aura-cat-description" class="aura-veh-label-flex">
                        <span><?php esc_html_e( 'Descripción', 'aura-suite' ); ?>
                            <span class="aura-veh-field-hint"><?php esc_html_e( '(opcional)', 'aura-suite' ); ?></span>
                        </span>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Detalle o aclaración interna visible en la tarjeta del catálogo.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <div class="input-group">
                        <span class="input-group-text">📝</span>
                        <input
                            type="text"
                            id="aura-cat-description"
                            name="description"
                            class="form-control"
                            maxlength="300"
                            placeholder="<?php esc_attr_e( 'Breve aclaración o nota', 'aura-suite' ); ?>"
                        >
                    </div>
                </div>

                <!-- Color de acento (Estándar Halo Ring + Active Dot Item 17) -->
                <div class="aura-veh-form-field">
                    <label class="aura-veh-label-flex">
                        <span><?php esc_html_e( 'Color de énfasis', 'aura-suite' ); ?></span>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Identificador visual del ítem dentro del catálogo.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <input type="hidden" id="aura-cat-color" name="color" value="#2271b1">
                    <div class="aura-cat-color-palette">
                        <?php foreach ( $cat_colors as $hex ) : ?>
                        <button type="button"
                                class="aura-color-swatch<?php echo '#2271b1' === $hex ? ' is-selected' : ''; ?>"
                                data-color="<?php echo esc_attr( $hex ); ?>"
                                style="--swatch-color: <?php echo esc_attr( $hex ); ?>;"
                                aria-label="<?php echo esc_attr( $hex ); ?>"></button>
                        <?php endforeach; ?>
                        <label class="aura-color-custom-btn" data-tooltip="<?php esc_attr_e( 'Elegir color personalizado', 'aura-suite' ); ?>" title="<?php esc_attr_e( 'Elegir color personalizado', 'aura-suite' ); ?>">
                            <span class="dashicons dashicons-admin-customizer"></span>
                            <input type="color" id="aura-cat-color-picker" value="#2271b1" aria-label="<?php esc_attr_e( 'Color personalizado', 'aura-suite' ); ?>">
                        </label>
                    </div>
                </div>

                <!-- Ícono -->
                <div class="aura-veh-form-field">
                    <label class="aura-veh-label-flex">
                        <span><?php esc_html_e( 'Ícono', 'aura-suite' ); ?></span>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Ícono visual mostrado en la tarjeta de catálogo.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <input type="hidden" id="aura-cat-icon" name="icon">
                    <div class="aura-cat-icon-grid">
                        <button type="button" class="aura-icon-option aura-icon-none" data-icon="" title="<?php esc_attr_e( 'Sin ícono', 'aura-suite' ); ?>">
                            <span class="dashicons dashicons-minus"></span>
                            <small><?php esc_html_e( 'Ninguno', 'aura-suite' ); ?></small>
                        </button>
                        <?php foreach ( $available_icons as $dashicon => $label ) : ?>
                        <button type="button" class="aura-icon-option" data-icon="<?php echo esc_attr( $dashicon ); ?>" title="<?php echo esc_attr( $label ); ?>">
                            <span class="dashicons <?php echo esc_attr( $dashicon ); ?>"></span>
                            <small><?php echo esc_html( $label ); ?></small>
                        </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Ámbito (global vs área) -->
                <div class="aura-veh-form-field">
                    <label class="aura-veh-label-flex">
                        <span><?php esc_html_e( 'Ámbito', 'aura-suite' ); ?></span>
                        <span class="aura-help-icon" tabindex="0" data-tooltip="<?php esc_attr_e( 'Define si la opción aparece en todas las áreas o solo al seleccionar un área específica en Salidas.', 'aura-suite' ); ?>">?</span>
                    </label>
                    <div class="aura-cat-radio-group">
                        <label class="aura-cat-radio-option">
                            <input type="radio" id="aura-cat-area-type" name="area_type" value="global" checked>
                            <span class="dashicons dashicons-networking"></span>
                            <span><?php esc_html_e( 'Global — visible en todas las áreas', 'aura-suite' ); ?></span>
                        </label>
                        <?php if ( ! empty( $areas ) ) : ?>
                        <label class="aura-cat-radio-option">
                            <input type="radio" name="area_type" id="aura-cat-area-type-area" value="area">
                            <span class="dashicons dashicons-groups"></span>
                            <span><?php esc_html_e( 'Específico de un área', 'aura-suite' ); ?></span>
                        </label>
                        <?php endif; ?>
                    </div>

                    <?php if ( ! empty( $areas ) ) : ?>
                    <div id="aura-cat-area-selector" style="display:none;margin-top:8px;">
                        <select id="aura-cat-area-id" name="area_id" class="form-select regular-text">
                            <option value=""><?php esc_html_e( '— Seleccionar área —', 'aura-suite' ); ?></option>
                            <?php foreach ( $areas as $area ) : ?>
                            <option value="<?php echo esc_attr( $area->id ); ?>">
                                <?php echo esc_html( $area->name ); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php else : ?>
                    <p class="description" style="margin-top:6px;">
                        <?php esc_html_e( 'No hay áreas configuradas. Todos los ítems serán globales.', 'aura-suite' ); ?>
                    </p>
                    <?php endif; ?>
                </div>

            </div><!-- .aura-veh-modal-body -->

            <div class="aura-veh-modal-footer">
                <button type="button" class="btn btn-secondary aura-cat-modal-close"><?php esc_html_e( 'Cancelar', 'aura-suite' ); ?></button>
                <button type="submit" class="btn btn-primary btn-shimmer"><?php esc_html_e( 'Guardar', 'aura-suite' ); ?></button>
            </div>
        </form>
    </div><!-- .aura-veh-modal-content -->
</div><!-- #aura-cat-modal -->
