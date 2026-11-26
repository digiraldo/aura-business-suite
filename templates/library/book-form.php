<?php
/**
 * Template: Formulario de Libro (crear / editar) — Wizard 3 pasos
 *
 * Paso 1: Datos esenciales  (título, autor, Dewey, ISBN, editorial, año, idioma, páginas)
 * Paso 2: Clasificación, Ubicación & Inventario
 * Paso 3: Descripción, Palabras clave & Portada
 *
 * @package Aura_Business_Suite
 */

if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;
$areas = $wpdb->get_results(
    "SELECT id, name FROM {$wpdb->prefix}aura_areas WHERE status = 'active' ORDER BY name ASC"
) ?: [];

$dewey_classes = [
    '0' => __( '000 — Informática y Generalidades', 'aura-suite' ),
    '1' => __( '100 — Filosofía y Psicología', 'aura-suite' ),
    '2' => __( '200 — Religión', 'aura-suite' ),
    '3' => __( '300 — Ciencias Sociales', 'aura-suite' ),
    '4' => __( '400 — Lengua y Lingüística', 'aura-suite' ),
    '5' => __( '500 — Ciencias Puras', 'aura-suite' ),
    '6' => __( '600 — Tecnología Aplicada', 'aura-suite' ),
    '7' => __( '700 — Artes y Recreación', 'aura-suite' ),
    '8' => __( '800 — Literatura', 'aura-suite' ),
    '9' => __( '900 — Historia y Geografía', 'aura-suite' ),
];
?>
<form id="aura-lib-book-form" class="aura-lib-form" novalidate>
    <input type="hidden" id="aura-lib-book-id" name="id" value="0">

    <?php
    $aura_prompt_locales = class_exists( 'Aura_I18n' )
        ? Aura_I18n::get_available_locales()
        : [ 'es_ES' => [ 'code' => 'es_ES', 'short' => 'ES', 'native' => 'Español', 'label' => 'Español' ] ];
    $aura_active_prompt_locale = class_exists( 'Aura_I18n' ) ? Aura_I18n::get_active_locale() : 'es_ES';
    if ( ! isset( $aura_prompt_locales[ $aura_active_prompt_locale ] ) ) {
        $aura_active_prompt_locale = array_key_first( $aura_prompt_locales ) ?: 'es_ES';
    }
    ?>
    <!-- ══ BANNER: PROMPT IA ════════════════════════════════════════ -->
    <div class="aura-lib-ai-prompt-banner">
        <div class="aura-lib-ai-prompt-icon">🤖</div>
        <div class="aura-lib-ai-prompt-text">
            <strong><?php esc_html_e( '¿No tienes todos los datos? Usa IA para obtenerlos', 'aura-suite' ); ?></strong>
            <span><?php esc_html_e( 'Escribe el Título y Autor(es) abajo, elige el idioma de búsqueda, copia el prompt o ábrelo en tu IA favorita.', 'aura-suite' ); ?></span>
        </div>
        <div class="aura-lib-ai-prompt-actions">
            <select id="aura-lib-ai-lang-select" class="aura-lib-ai-lang-select"
                    aria-label="<?php esc_attr_e( 'Idioma de búsqueda para el prompt de IA', 'aura-suite' ); ?>"
                    title="<?php esc_attr_e( 'Idioma en que la IA buscará y responderá la ficha del libro', 'aura-suite' ); ?>">
                <?php foreach ( $aura_prompt_locales as $lcode => $lmeta ) : ?>
                    <option value="<?php echo esc_attr( $lcode ); ?>"
                            data-lang-name="<?php echo esc_attr( $lmeta['native'] ); ?>"
                            <?php selected( $aura_active_prompt_locale, $lcode ); ?>>
                        <?php echo esc_html( ( $lmeta['short'] ?? strtoupper( substr( $lcode, 0, 2 ) ) ) . ' · ' . $lmeta['native'] ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="button" id="aura-lib-copy-prompt-btn" class="aura-lib-ai-prompt-copy-btn">
                <span class="dashicons dashicons-clipboard"></span>
                <span><?php esc_html_e( 'Copiar prompt', 'aura-suite' ); ?></span>
            </button>
            <button type="button" id="aura-lib-open-ai-modal-btn" class="aura-lib-ai-prompt-ia-btn"
                    title="<?php esc_attr_e( 'Elegir IA y abrir con el prompt listo', 'aura-suite' ); ?>">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.8L20 11l-6.1 2.2L12 19l-1.9-5.8L4 11l6.1-2.2z"/></svg>
                <span><?php esc_html_e( 'IA', 'aura-suite' ); ?></span>
            </button>
        </div>
    </div>
    <textarea id="aura-lib-ai-prompt-text" style="position:absolute;left:-9999px;top:-9999px;" readonly
              aria-hidden="true"><?php echo esc_textarea( '[INSERTAR NOMBRE DEL LIBRO Y AUTOR AQUÍ]
Idioma de búsqueda y respuesta: [IDIOMA_BUSQUEDA]

Actúa como un bibliotecario experto. Proporcióname los datos del libro escrito anteriormente en el idioma [IDIOMA_BUSQUEDA], para ingresarlos en un sistema de inventario. Necesito la información organizada exactamente de la siguiente manera:

Título:

Subtítulo: (Si no tiene, indicar \'N/A\')

Autor(es):

Editorial:

Número Dewey:

ISBN-10 o ISBN-13:

Año: (De la edición más reciente o estándar en [IDIOMA_BUSQUEDA])

Idioma:

Edición (Prioriza la edición en [IDIOMA_BUSQUEDA] más conocida):

Páginas:

Categoría: (Ej: Literatura, Ciencia, Religión, etc.)

Subcategoría: (Ej: Novela, Física Cuántica, Vida Cristiana, etc.)

Descripción / Resumen: (Un párrafo conciso pero completo en [IDIOMA_BUSQUEDA])

Palabras clave: (Al menos 5 términos separados por comas en [IDIOMA_BUSQUEDA])

Por favor, asegúrate de que el Número Dewey sea el correcto según la clasificación temática del libro.
Responde todos los campos en [IDIOMA_BUSQUEDA] y busca la carátula del libro.' ); ?></textarea>

    <!-- ══ BANNER: ESCÁNER / BÚSQUEDA POR ISBN ═════════════════════ -->
    <div class="aura-lib-isbn-toolbar">
        <div class="aura-lib-isbn-toolbar-info">
            <span class="aura-lib-isbn-toolbar-icon">📷</span>
            <div>
                <strong><?php esc_html_e( 'Autocompletar desde ISBN o Código de Barras', 'aura-suite' ); ?></strong>
                <span><?php esc_html_e( 'Escanea el código de barras del libro o escribe su ISBN para llenar ficha, clasificación y portada.', 'aura-suite' ); ?></span>
            </div>
        </div>
        <div class="aura-lib-isbn-toolbar-actions">
            <div class="input-group aura-lib-isbn-quick-input-wrap">
                <span class="input-group-text" aria-hidden="true">🔢</span>
                <input type="text" id="aura-lib-quick-isbn" class="form-control aura-lib-quick-isbn-input"
                       placeholder="<?php esc_attr_e( 'ISBN o Título y Autor…', 'aura-suite' ); ?>"
                       autocomplete="off">
                <button type="button" id="aura-lib-btn-lookup-isbn" class="btn btn-emerald btn-sm aura-lib-btn-lookup">
                    <span class="dashicons dashicons-search"></span>
                    <span><?php esc_html_e( 'Buscar', 'aura-suite' ); ?></span>
                </button>
            </div>
            <button type="button" id="aura-lib-btn-scan-barcode" class="btn btn-emerald btn-sm btn-lift aura-lib-btn-scan">
                <span class="dashicons dashicons-camera"></span>
                <span><?php esc_html_e( 'Escanear código', 'aura-suite' ); ?></span>
            </button>
            <button type="button" id="aura-lib-btn-remote-scan" class="btn btn-blue btn-sm btn-lift aura-lib-btn-remote"
                    title="<?php esc_attr_e( 'Conecta tu celular (Samsung Galaxy / iPhone) por QR para escanear desde el teléfono', 'aura-suite' ); ?>">
                <span class="dashicons dashicons-smartphone"></span>
                <span><?php esc_html_e( 'Cámara del celular (QR)', 'aura-suite' ); ?></span>
            </button>
        </div>
    </div>

    <!-- Visor de Cámara para Escáner de Código de Barras -->
    <div id="aura-lib-scanner-panel" class="aura-lib-scanner-panel" style="display:none;">
        <div class="aura-lib-scanner-header">
            <span>📷 <?php esc_html_e( 'Apunta la cámara al código de barras (ISBN) del libro', 'aura-suite' ); ?></span>
            <button type="button" id="aura-lib-btn-close-scanner" class="aura-lib-scanner-close" aria-label="<?php esc_attr_e( 'Cerrar cámara', 'aura-suite' ); ?>">✕</button>
        </div>
        <div class="aura-lib-scanner-cam-bar" id="aura-lib-camera-select-wrap" style="display:none;">
            <label for="aura-lib-camera-select"><?php esc_html_e( 'Cámara:', 'aura-suite' ); ?></label>
            <select id="aura-lib-camera-select" class="aura-lib-camera-select"></select>
        </div>
        <div id="aura-lib-scanner-viewport" class="aura-lib-scanner-viewport">
            <div id="aura-lib-qr-reader" style="width:100%;"></div>
        </div>
        <div id="aura-lib-scanner-status" class="aura-lib-scanner-status">
            <?php esc_html_e( 'Iniciando cámara…', 'aura-suite' ); ?>
        </div>
    </div>

    <!-- Panel QR para Escanear Remotamente con Celular (Samsung / iPhone) -->
    <div id="aura-lib-remote-qr-panel" class="aura-lib-remote-qr-panel" style="display:none;">
        <div class="aura-lib-remote-qr-header">
            <span>📱 <?php esc_html_e( 'Escanea este QR con tu celular (Samsung Galaxy / iPhone)', 'aura-suite' ); ?></span>
            <button type="button" id="aura-lib-btn-close-remote-qr" class="aura-lib-scanner-close" aria-label="<?php esc_attr_e( 'Cerrar QR', 'aura-suite' ); ?>">✕</button>
        </div>
        <div class="aura-lib-remote-qr-body">
            <div id="aura-lib-remote-qr-box" class="aura-lib-remote-qr-box"></div>
            <div class="aura-lib-remote-qr-info">
                <p><strong><?php esc_html_e( '¿Cómo funciona?', 'aura-suite' ); ?></strong></p>
                <ol>
                    <li><?php esc_html_e( 'Abre la cámara de tu teléfono y escanea este código QR.', 'aura-suite' ); ?></li>
                    <li><?php esc_html_e( 'Apunta la cámara del celular al código de barras del libro.', 'aura-suite' ); ?></li>
                    <li><?php esc_html_e( 'Los datos, clasificación y portada se llenarán aquí automáticamente.', 'aura-suite' ); ?></li>
                </ol>
                <div class="aura-lib-remote-qr-status" id="aura-lib-remote-qr-status">
                    <span class="spinner is-active" style="float:none;margin:0 6px 0 0;"></span>
                    <?php esc_html_e( 'Esperando escaneo desde tu celular…', 'aura-suite' ); ?>
                </div>
                <div class="aura-lib-remote-qr-link-wrap">
                    <input type="text" id="aura-lib-remote-qr-url" class="widefat" readonly onclick="this.select();">
                </div>
            </div>
        </div>
    </div>

    <!-- ══ BARRA DE PROGRESO (Wizard) ══════════════════════════════ -->
    <div class="aura-lib-wizard-progress" aria-label="<?php esc_attr_e( 'Pasos del formulario', 'aura-suite' ); ?>">
        <div class="aura-lib-wizard-step active" data-step="1">
            <div class="aura-lib-wstep-circle">1</div>
            <span><?php esc_html_e( 'Datos esenciales', 'aura-suite' ); ?></span>
        </div>
        <div class="aura-lib-wizard-connector"></div>
        <div class="aura-lib-wizard-step" data-step="2">
            <div class="aura-lib-wstep-circle">2</div>
            <span><?php esc_html_e( 'Clasificación', 'aura-suite' ); ?></span>
        </div>
        <div class="aura-lib-wizard-connector"></div>
        <div class="aura-lib-wizard-step" data-step="3">
            <div class="aura-lib-wstep-circle">3</div>
            <span><?php esc_html_e( 'Descripción & Portada', 'aura-suite' ); ?></span>
        </div>
    </div>

    <!-- ══ PASO 1: DATOS ESENCIALES ════════════════════════════════ -->
    <div class="aura-lib-wstep-panel" id="aura-lib-wstep-1" style="display:block;">

        <div class="aura-lib-form-grid">

            <!-- Título -->
            <div class="aura-lib-form-row aura-lib-col-half">
                <label for="aura-lib-f-title">
                    <?php esc_html_e( 'Título', 'aura-suite' ); ?>
                    <span class="required">*</span>
                </label>
                <div class="aura-lib-input-wrap">
                    <input type="text" id="aura-lib-f-title" name="title" class="widefat"
                           maxlength="255" required autocomplete="off"
                           placeholder="<?php esc_attr_e( 'Título completo del libro', 'aura-suite' ); ?>">
                    <span class="aura-lib-field-icon"></span>
                </div>
                <span class="aura-lib-char-counter">0 / 255</span>
            </div>

            <!-- Subtítulo -->
            <div class="aura-lib-form-row aura-lib-col-half">
                <label for="aura-lib-f-subtitle"><?php esc_html_e( 'Subtítulo', 'aura-suite' ); ?></label>
                <div class="aura-lib-input-wrap">
                    <input type="text" id="aura-lib-f-subtitle" name="subtitle" class="widefat"
                           maxlength="255"
                           placeholder="<?php esc_attr_e( 'Opcional', 'aura-suite' ); ?>">
                </div>
            </div>

            <!-- Autor(es) -->
            <div class="aura-lib-form-row aura-lib-col-half">
                <label for="aura-lib-f-author">
                    <?php esc_html_e( 'Autor(es)', 'aura-suite' ); ?>
                    <span class="required">*</span>
                </label>
                <div class="aura-lib-input-wrap">
                    <input type="text" id="aura-lib-f-author" name="author" class="widefat"
                           maxlength="255" required autocomplete="off"
                           placeholder="<?php esc_attr_e( 'Ej: García Márquez, Gabriel', 'aura-suite' ); ?>">
                    <span class="aura-lib-field-icon"></span>
                </div>
            </div>

            <!-- Editorial -->
            <div class="aura-lib-form-row aura-lib-col-half">
                <label for="aura-lib-f-publisher"><?php esc_html_e( 'Editorial', 'aura-suite' ); ?></label>
                <div class="aura-lib-input-wrap">
                    <input type="text" id="aura-lib-f-publisher" name="publisher" class="widefat"
                           maxlength="150"
                           placeholder="<?php esc_attr_e( 'Nombre de la editorial', 'aura-suite' ); ?>">
                </div>
            </div>

            <!-- Número Dewey -->
            <div class="aura-lib-form-row aura-lib-col-full">
                <label for="aura-lib-f-dewey">
                    <?php esc_html_e( 'Número Dewey', 'aura-suite' ); ?>
                    <span class="aura-lib-hint"><?php esc_html_e( 'Ej: 220.5, 629.8, R92 GAR', 'aura-suite' ); ?></span>
                </label>
                <!-- Pills de clase rápida -->
                <div class="aura-lib-dewey-pills" role="group" aria-label="<?php esc_attr_e( 'Clase Dewey rápida', 'aura-suite' ); ?>">
                    <?php foreach ( $dewey_classes as $prefix => $label ) : ?>
                        <button type="button" class="aura-lib-dewey-pill" data-prefix="<?php echo esc_attr( $prefix * 100 ); ?>"
                                title="<?php echo esc_attr( $label ); ?>">
                            <?php echo esc_html( $prefix . '00' ); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <div class="aura-lib-input-wrap" style="max-width:200px;">
                    <input type="text" id="aura-lib-f-dewey" name="dewey_number" class="widefat"
                           maxlength="30" autocomplete="off"
                           placeholder="<?php esc_attr_e( 'xxx.x…', 'aura-suite' ); ?>">
                </div>
                <span id="aura-lib-dewey-label" class="aura-lib-dewey-desc"></span>
            </div>

            <!-- ISBN -->
            <div class="aura-lib-form-row aura-lib-col-third">
                <label for="aura-lib-f-isbn">
                    <?php esc_html_e( 'ISBN', 'aura-suite' ); ?>
                    <span class="aura-lib-hint"><?php esc_html_e( 'ISBN-10 o ISBN-13', 'aura-suite' ); ?></span>
                </label>
                <div class="aura-lib-input-wrap aura-lib-isbn-field-group">
                    <input type="text" id="aura-lib-f-isbn" name="isbn" class="widefat"
                           maxlength="30" autocomplete="off" inputmode="numeric"
                           placeholder="978-0-00-000000-0">
                    <button type="button" id="aura-lib-btn-lookup-isbn-inline" class="aura-lib-isbn-inline-btn"
                            title="<?php esc_attr_e( 'Autocompletar datos y portada por ISBN', 'aura-suite' ); ?>">
                        <span class="dashicons dashicons-search"></span>
                    </button>
                    <span class="aura-lib-field-icon" id="aura-lib-isbn-icon"></span>
                </div>
                <span class="aura-lib-isbn-error aura-lib-field-error" style="display:none;">
                    <?php esc_html_e( 'ISBN inválido — verifica el formato', 'aura-suite' ); ?>
                </span>
            </div>

            <!-- Año -->
            <div class="aura-lib-form-row aura-lib-col-sixth">
                <label for="aura-lib-f-year"><?php esc_html_e( 'Año', 'aura-suite' ); ?></label>
                <input type="number" id="aura-lib-f-year" name="year_published"
                       min="1800" max="<?php echo esc_attr( (string) ( (int) gmdate( 'Y' ) + 1 ) ); ?>"
                       class="small-text" placeholder="<?php echo esc_attr( gmdate( 'Y' ) ); ?>">
            </div>

            <!-- Idioma -->
            <div class="aura-lib-form-row aura-lib-col-quarter">
                <label for="aura-lib-f-language">
                    <?php esc_html_e( 'Idioma', 'aura-suite' ); ?>
                    <span class="required">*</span>
                </label>
                <select id="aura-lib-f-language" name="language" class="widefat">
                    <option value="Español"><?php   esc_html_e( 'Español',   'aura-suite' ); ?></option>
                    <option value="Inglés"><?php    esc_html_e( 'Inglés',    'aura-suite' ); ?></option>
                    <option value="Francés"><?php   esc_html_e( 'Francés',   'aura-suite' ); ?></option>
                    <option value="Portugués"><?php esc_html_e( 'Portugués', 'aura-suite' ); ?></option>
                    <option value="Alemán"><?php    esc_html_e( 'Alemán',    'aura-suite' ); ?></option>
                    <option value="Italiano"><?php  esc_html_e( 'Italiano',  'aura-suite' ); ?></option>
                    <option value="Otro"><?php      esc_html_e( 'Otro',      'aura-suite' ); ?></option>
                </select>
            </div>

            <!-- Edición / Páginas -->
            <div class="aura-lib-form-row aura-lib-col-sixth">
                <label for="aura-lib-f-edition"><?php esc_html_e( 'Edición', 'aura-suite' ); ?></label>
                <input type="text" id="aura-lib-f-edition" name="edition" class="widefat"
                       maxlength="50" placeholder="<?php esc_attr_e( '1ª ed.', 'aura-suite' ); ?>">
            </div>

            <div class="aura-lib-form-row aura-lib-col-sixth">
                <label for="aura-lib-f-pages"><?php esc_html_e( 'Páginas', 'aura-suite' ); ?></label>
                <input type="number" id="aura-lib-f-pages" name="pages" class="small-text"
                       min="1" max="9999" placeholder="0">
            </div>

        </div><!-- .aura-lib-form-grid -->

        <!-- Navegación paso 1 -->
        <div class="aura-lib-wizard-nav">
            <span class="aura-lib-required-note">
                <span class="required">*</span> <?php esc_html_e( 'Campo obligatorio', 'aura-suite' ); ?>
            </span>
            <button type="button" class="btn btn-shimmer btn-indigo btn-lift aura-lib-btn-next" data-from="1">
                <?php esc_html_e( 'Siguiente', 'aura-suite' ); ?> →
            </button>
        </div>

    </div><!-- #aura-lib-wstep-1 -->

    <!-- ══ PASO 2: CLASIFICACIÓN, UBICACIÓN & INVENTARIO ═══════════ -->
    <div class="aura-lib-wstep-panel" id="aura-lib-wstep-2" style="display:none;">

        <div class="aura-lib-form-grid">

            <!-- Categoría -->
            <div class="aura-lib-form-row aura-lib-col-third">
                <label for="aura-lib-f-category"><?php esc_html_e( 'Categoría', 'aura-suite' ); ?></label>
                <input type="text" id="aura-lib-f-category" name="category" class="widefat"
                       maxlength="100"
                       placeholder="<?php esc_attr_e( 'Ej: Literatura, Ciencia…', 'aura-suite' ); ?>">
            </div>

            <div class="aura-lib-form-row aura-lib-col-third">
                <label for="aura-lib-f-subcategory"><?php esc_html_e( 'Subcategoría', 'aura-suite' ); ?></label>
                <input type="text" id="aura-lib-f-subcategory" name="subcategory" class="widefat"
                       maxlength="100"
                       placeholder="<?php esc_attr_e( 'Ej: Novela, Física cuántica…', 'aura-suite' ); ?>">
            </div>

            <?php if ( ! empty( $areas ) ) : ?>
            <div class="aura-lib-form-row aura-lib-col-third aura-lib-manual-highlight" data-manual-field="area">
                <label for="aura-lib-f-area">
                    <?php esc_html_e( 'Área organizacional', 'aura-suite' ); ?>
                    <span class="aura-lib-manual-badge"><?php esc_html_e( 'Llenar manual', 'aura-suite' ); ?></span>
                </label>
                <select id="aura-lib-f-area" name="area_id" class="widefat aura-lib-manual-input">
                    <option value="0"><?php esc_html_e( '— Sin área (global) —', 'aura-suite' ); ?></option>
                    <?php foreach ( $areas as $area ) : ?>
                    <option value="<?php echo esc_attr( $area->id ); ?>"><?php echo esc_html( $area->name ); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php else : ?>
            <input type="hidden" id="aura-lib-f-area" name="area_id" value="0">
            <?php endif; ?>

            <!-- Sala / Estante -->
            <div class="aura-lib-form-row aura-lib-col-third aura-lib-manual-highlight" data-manual-field="location">
                <label for="aura-lib-f-location">
                    <?php esc_html_e( 'Sala / Ubicación física', 'aura-suite' ); ?>
                    <span class="aura-lib-manual-badge"><?php esc_html_e( 'Llenar manual', 'aura-suite' ); ?></span>
                </label>
                <input type="text" id="aura-lib-f-location" name="physical_location" class="widefat aura-lib-manual-input"
                       maxlength="100"
                       placeholder="<?php esc_attr_e( 'Ej: Sala Principal', 'aura-suite' ); ?>">
            </div>

            <div class="aura-lib-form-row aura-lib-col-quarter aura-lib-manual-highlight" data-manual-field="shelf">
                <label for="aura-lib-f-shelf">
                    <?php esc_html_e( 'Código de estante', 'aura-suite' ); ?>
                    <span class="aura-lib-manual-badge"><?php esc_html_e( 'Llenar manual', 'aura-suite' ); ?></span>
                </label>
                <input type="text" id="aura-lib-f-shelf" name="shelf_code" class="widefat aura-lib-manual-input"
                       maxlength="50"
                       placeholder="<?php esc_attr_e( 'Ej: A3-F2', 'aura-suite' ); ?>">
            </div>

        </div>

        <!-- Inventario — separado visualmente -->
        <div class="aura-lib-inventory-card">
            <div class="aura-lib-inventory-card-title">
                📦 <?php esc_html_e( 'Inventario', 'aura-suite' ); ?>
            </div>
            <div class="aura-lib-form-grid">

                <div class="aura-lib-form-row aura-lib-col-sixth">
                    <label for="aura-lib-f-copies">
                        <?php esc_html_e( 'Total ejemplares', 'aura-suite' ); ?>
                        <span class="required">*</span>
                    </label>
                    <div class="aura-lib-copies-stepper">
                        <button type="button" class="aura-lib-stepper-btn" id="aura-lib-copies-minus">−</button>
                        <input type="number" id="aura-lib-f-copies" name="total_copies"
                               class="small-text" min="1" value="1" required>
                        <button type="button" class="aura-lib-stepper-btn" id="aura-lib-copies-plus">+</button>
                    </div>
                </div>

                <div class="aura-lib-form-row aura-lib-col-third">
                    <label for="aura-lib-f-status">
                        <?php esc_html_e( 'Estado', 'aura-suite' ); ?>
                        <span class="required">*</span>
                    </label>
                    <select id="aura-lib-f-status" name="status" class="widefat" required>
                        <option value="available"><?php      esc_html_e( '✅ Disponible',    'aura-suite' ); ?></option>
                        <option value="unavailable"><?php    esc_html_e( '🔴 Sin stock',     'aura-suite' ); ?></option>
                        <option value="reference_only"><?php esc_html_e( '📖 Solo consulta', 'aura-suite' ); ?></option>
                        <option value="lost"><?php           esc_html_e( '⚠️ Perdido',       'aura-suite' ); ?></option>
                        <option value="withdrawn"><?php      esc_html_e( '🗄️ Retirado',      'aura-suite' ); ?></option>
                    </select>
                    <span id="aura-lib-status-hint" class="aura-lib-hint" style="margin-left:0;"></span>
                </div>

            </div>
        </div>

        <!-- Navegación paso 2 -->
        <div class="aura-lib-wizard-nav">
            <button type="button" class="btn btn-glass btn-lift aura-lib-btn-back" data-to="1">
                ← <?php esc_html_e( 'Anterior', 'aura-suite' ); ?>
            </button>
            <button type="button" class="btn btn-shimmer btn-indigo btn-lift aura-lib-btn-next" data-from="2">
                <?php esc_html_e( 'Siguiente', 'aura-suite' ); ?> →
            </button>
        </div>

    </div><!-- #aura-lib-wstep-2 -->

    <!-- ══ PASO 3: DESCRIPCIÓN, PALABRAS CLAVE & PORTADA ═══════════ -->
    <div class="aura-lib-wstep-panel" id="aura-lib-wstep-3" style="display:none;">

        <div class="aura-lib-form-grid">

            <!-- Descripción -->
            <div class="aura-lib-form-row aura-lib-col-full">
                <label for="aura-lib-f-description">
                    <?php esc_html_e( 'Descripción / Resumen', 'aura-suite' ); ?>
                </label>
                <textarea id="aura-lib-f-description" name="description" class="widefat"
                          rows="4" maxlength="2000"
                          placeholder="<?php esc_attr_e( 'Breve sinopsis o descripción del contenido del libro…', 'aura-suite' ); ?>"></textarea>
                <span class="aura-lib-char-counter" id="aura-lib-desc-counter">0 / 2000</span>
            </div>

            <!-- Palabras clave — Tag Chips -->
            <div class="aura-lib-form-row aura-lib-col-full">
                <label>
                    <?php esc_html_e( 'Palabras clave', 'aura-suite' ); ?>
                    <span class="aura-lib-hint"><?php esc_html_e( 'Escribe y presiona Enter o coma para agregar', 'aura-suite' ); ?></span>
                </label>
                <input type="hidden" id="aura-lib-f-keywords" name="keywords" value="">
                <div class="aura-lib-tags-container" id="aura-lib-tags-container" tabindex="0">
                    <input type="text" class="aura-lib-tags-input" id="aura-lib-tags-text"
                           placeholder="<?php esc_attr_e( 'Ej: historia, guerra, ficción…', 'aura-suite' ); ?>"
                           maxlength="60" autocomplete="off">
                </div>
            </div>

        </div>

        <!-- Portada — Zona drag & drop -->
        <div class="aura-lib-step3-cover">
            <label class="aura-lib-step3-label">
                <?php esc_html_e( 'Imagen de Portada', 'aura-suite' ); ?>
            </label>
            <input type="hidden" id="aura-lib-f-cover-id" name="cover_image_id" value="0">
            <input type="hidden" id="aura-lib-f-cover-url" name="cover_url" value="">
            <input type="hidden" id="aura-lib-f-discard-cover-ids" name="discard_cover_ids" value="">

            <div class="aura-lib-dropzone" id="aura-lib-dropzone">
                <div id="aura-lib-cover-preview" class="aura-lib-dz-preview-wrap">
                    <span class="dashicons dashicons-format-image aura-lib-cover-placeholder"></span>
                    <div class="aura-lib-dz-hint">
                        <strong><?php esc_html_e( 'Arrastra una imagen aquí', 'aura-suite' ); ?></strong>
                        <span><?php esc_html_e( 'o', 'aura-suite' ); ?></span>
                    </div>
                </div>
                <div class="aura-lib-dz-actions">
                    <button type="button" id="aura-lib-btn-select-cover" class="btn btn-glass btn-sm btn-lift">
                        <span class="dashicons dashicons-upload"></span>
                        <?php esc_html_e( 'Seleccionar imagen', 'aura-suite' ); ?>
                    </button>
                    <button type="button" id="aura-lib-btn-edit-cover" class="btn btn-indigo btn-sm btn-lift" style="display:none;">
                        <span class="dashicons dashicons-image-crop"></span>
                        <?php esc_html_e( 'Editar', 'aura-suite' ); ?>
                    </button>
                    <button type="button" id="aura-lib-btn-remove-cover" class="btn btn-rose btn-sm btn-lift" style="display:none;">
                        🗑️ <?php esc_html_e( 'Quitar portada', 'aura-suite' ); ?>
                    </button>
                </div>
            </div>
        </div>

        <!-- Navegación paso 3 + guardar -->
        <div class="aura-lib-wizard-nav">
            <button type="button" class="btn btn-glass btn-lift aura-lib-btn-back" data-to="2">
                ← <?php esc_html_e( 'Anterior', 'aura-suite' ); ?>
            </button>
            <div class="aura-lib-save-area">
                <span class="aura-lib-save-msg" style="display:none;"></span>
                <button type="submit" id="aura-lib-btn-save" class="btn btn-shimmer btn-violet btn-lift aura-lib-btn-save-main">
                    <span class="aura-lib-btn-label">💾 <?php esc_html_e( 'Guardar libro', 'aura-suite' ); ?></span>
                    <span class="aura-lib-btn-loading" style="display:none;">
                        <span class="spinner is-active" style="float:none;margin:0;vertical-align:middle;"></span>
                        <?php esc_html_e( 'Guardando…', 'aura-suite' ); ?>
                    </span>
                </button>
            </div>
        </div>

    </div><!-- #aura-lib-wstep-3 -->

</form><!-- #aura-lib-book-form -->
