<?php
/**
 * Template: Registrar / Editar Documento Verificable (Subida PDF + Sello QR + Consular)
 *
 * @package AuraBusinessSuite
 * @subpackage DocVerify
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$doc_id  = absint( $_GET['id'] ?? 0 );
if ( $doc_id > 0 ) {
    if ( ! current_user_can( 'aura_docverify_edit' ) && ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'No tienes permisos para editar documentos verificables.', 'aura-suite' ), 403 );
    }
} elseif ( ! current_user_can( 'aura_docverify_create' ) && ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'No tienes permisos para registrar documentos verificables.', 'aura-suite' ), 403 );
}

$doc     = $doc_id > 0 ? Aura_DocVerify_Manager::get_document( $doc_id ) : null;
$is_edit = ( $doc !== null );

$doc_types      = Aura_DocVerify_Settings::get_document_types();
$id_doc_types   = Aura_DocVerify_Settings::get_holder_doc_types();
$settings       = Aura_DocVerify_Settings::get_all();
$drive_ready    = Aura_DocVerify_Manager::is_drive_available();
$val = static function ( string $field, $default = '' ) use ( $doc ) {
    if ( $doc && isset( $doc->$field ) ) {
        return $doc->$field;
    }
    return $default;
};

$is_pending_pdf = ( $is_edit && (string) $doc->status === 'pending_pdf' );
$stamp_enforced = ! empty( $settings['enforce_stamp_mode'] );
$eff_stamp_mode = $stamp_enforced
    ? (string) ( $settings['default_stamp_mode'] ?? 'annex_page' )
    : (string) $val( 'stamp_mode', $settings['default_stamp_mode'] ?? 'annex_page' );
$eff_stamp_pos  = $stamp_enforced
    ? (string) ( $settings['default_stamp_pos'] ?? 'bottom_right' )
    : (string) $val( 'stamp_position', $settings['default_stamp_pos'] ?? 'bottom_right' );

$dv_tip = static function ( string $text ): string {
    return '<span class="aura-help-icon aura-tooltip-wrap" tabindex="0" data-tooltip="' . esc_attr( $text ) . '">?</span>';
};
?>
<div class="aura-app-wrapper aura-docverify-wrap" id="aura-docverify-form-page">
    <div class="wrap aura-app-context">

        <?php
        Aura_UI::render_page_header( [
            'title'    => $is_edit
                ? sprintf( __( 'Editar Documento — %s', 'aura-suite' ), $doc->folio )
                : __( 'Registrar y Sellar Documento PDF', 'aura-suite' ),
            'subtitle' => __( 'Sube un PDF ya firmado (carta de invitación, oficio o constancia), genera su folio/QR y guárdalo de forma segura en Google Drive', 'aura-suite' ),
            'icon'     => 'dashicons-upload',
            'actions'  => [
                [
                    'label' => __( 'Volver al Listado', 'aura-suite' ),
                    'url'   => admin_url( 'admin.php?page=aura-docverify-list' ),
                    'class' => 'btn btn-glass btn-sm btn-lift',
                    'icon'  => 'dashicons-arrow-left-alt',
                ],
            ],
        ] );
        ?>

        <form id="aura-docverify-register-form" enctype="multipart/form-data" class="aura-dv-form-layout"
              data-is-pending-pdf="<?php echo $is_pending_pdf ? '1' : '0'; ?>">
            <input type="hidden" name="id" value="<?php echo esc_attr( (string) ( $is_edit ? $doc->id : 0 ) ); ?>">
            <input type="hidden" id="aura-dv-reserve-only" name="reserve_only" value="0">

            <div class="aura-dv-form-main">
                <?php if ( ! $is_edit || $is_pending_pdf ) : ?>
                <!-- 1. Subida del PDF firmado o Reserva previa de Folio -->
                <div class="aura-glass-card aura-dv-section-card">
                    <div class="aura-dv-section-head">
                        <h3>1. <?php echo $is_pending_pdf
                            ? esc_html__( 'Subir PDF Firmado Definitivo (Completar Reserva)', 'aura-suite' )
                            : esc_html__( 'Archivo PDF Firmado o Reserva de Folio', 'aura-suite' ); ?>
                            <?php echo $dv_tip( __( 'Puedes subir el PDF ya firmado ahora, o reservar el Folio y QR antes de firmar el original físico para imprimir la Hoja de Certificación y subir el PDF escaneado después.', 'aura-suite' ) ); ?></h3>
                        <?php if ( $drive_ready ) : ?>
                            <span class="badge badge-cyan aura-tooltip-wrap" data-tooltip="<?php esc_attr_e( 'El PDF original y su versión sellada se guardarán de forma privada en Google Drive de AURA sin acceso público abierto.', 'aura-suite' ); ?>">☁️ <?php esc_html_e( 'Destino: Google Drive (Privado)', 'aura-suite' ); ?></span>
                        <?php else : ?>
                            <span class="badge badge-slate aura-tooltip-wrap" data-tooltip="<?php esc_attr_e( 'Google Drive no está configurado; el archivo se almacenará en la bóveda local protegida con .htaccess.', 'aura-suite' ); ?>">🔒 <?php esc_html_e( 'Destino: Bóveda Local (.htaccess)', 'aura-suite' ); ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if ( ! $is_edit ) : ?>
                        <div class="aura-dv-mode-switch" role="radiogroup" aria-label="<?php esc_attr_e( 'Modalidad de registro', 'aura-suite' ); ?>">
                            <label class="aura-dv-mode-option is-active">
                                <input type="radio" name="reg_mode" value="upload_now" checked>
                                <div>
                                    <strong>📄 <?php esc_html_e( 'Subir PDF firmado ahora', 'aura-suite' ); ?></strong>
                                    <small><?php esc_html_e( 'Calcula SHA-256, estampa QR/Hoja Anexa y guarda en la nube de inmediato.', 'aura-suite' ); ?></small>
                                </div>
                            </label>
                            <label class="aura-dv-mode-option">
                                <input type="radio" name="reg_mode" value="reserve_folio">
                                <div>
                                    <strong>🔖 <?php esc_html_e( 'Reservar Folio y QR previo a la firma física', 'aura-suite' ); ?></strong>
                                    <small><?php esc_html_e( 'Asigna Folio, QR y Hoja de Certificación para imprimir antes de firmar el papel y subir el PDF después.', 'aura-suite' ); ?></small>
                                </div>
                            </label>
                        </div>
                    <?php else : ?>
                        <div class="alert-card alert-warning" style="margin-bottom:14px;">
                            <span class="alert-icon">⏳</span>
                            <div>
                                <div class="alert-title"><?php esc_html_e( 'Folio reservado pendiente de archivo PDF firmado', 'aura-suite' ); ?></div>
                                <p style="margin:3px 0 0;"><?php esc_html_e( 'Al adjuntar el PDF ya firmado y guardar, este documento conservará su mismo folio, código y QR y pasará a estado VIGENTE con huella SHA-256 registrada.', 'aura-suite' ); ?></p>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div id="aura-dv-reserve-banner" class="alert-card alert-info" style="display:none;margin-bottom:14px;">
                        <span class="alert-icon">🔖</span>
                        <div>
                            <div class="alert-title"><?php esc_html_e( 'Modo Reserva Previa a Firma Física Activo', 'aura-suite' ); ?></div>
                            <p style="margin:3px 0 0;"><?php esc_html_e( 'No necesitas subir el PDF todavía. Al guardar se generará el Folio oficial, QR y la Hoja de Certificación para Original Físico; cuando firmes y escanees el documento, entra a editarlo y sube el PDF definitivo.', 'aura-suite' ); ?></p>
                        </div>
                    </div>

                    <div class="aura-bundle-dropzone aura-dv-dropzone" id="aura-dv-pdf-dropzone" tabindex="0">
                        <input type="file" id="aura-dv-pdf-input" name="signed_pdf" accept="application/pdf,.pdf" style="display:none;">
                        <div class="aura-dv-dropzone-empty" id="aura-dv-dz-empty">
                            <div class="aura-dv-dz-icon">📄</div>
                            <strong><?php esc_html_e( 'Arrastra aquí tu PDF firmado o haz clic para seleccionarlo', 'aura-suite' ); ?></strong>
                            <span>
                                <?php
                                printf(
                                    /* translators: %d = max MB */
                                    esc_html__( 'Solo formato PDF (%d MB máx.). Se calculará su huella criptográfica SHA-256.', 'aura-suite' ),
                                    (int) $settings['max_upload_mb']
                                );
                                ?>
                            </span>
                        </div>
                        <div class="aura-dv-dropzone-ready" id="aura-dv-dz-ready" style="display:none;">
                            <div class="aura-dv-dz-file-badge">✅ <strong id="aura-dv-dz-filename"></strong> <small id="aura-dv-dz-filesize"></small></div>
                            <div class="aura-dv-dz-sha"><span>SHA-256:</span> <code id="aura-dv-dz-sha256"><?php esc_html_e( 'Calculando…', 'aura-suite' ); ?></code></div>
                            <button type="button" class="btn btn-secondary btn-sm" id="aura-dv-dz-change"><?php esc_html_e( 'Cambiar archivo', 'aura-suite' ); ?></button>
                        </div>
                    </div>

                    <div class="aura-dv-grid-2" id="aura-dv-stamp-policy-row" style="margin-top:16px;">
                        <div>
                            <label class="aura-dv-label" for="aura-dv-stamp-mode">
                                <?php esc_html_e( 'Modo de Sellado / QR en PDF', 'aura-suite' ); ?>
                                <?php if ( $stamp_enforced ) : ?>
                                    <span class="badge badge-indigo badge-sm">🔒 <?php esc_html_e( 'Estándar Empresarial', 'aura-suite' ); ?></span>
                                <?php endif; ?>
                                <?php echo $dv_tip( __( 'Hoja Anexa Oficial añade una página final bilingüe sin tocar las páginas originales (ideal si ya trae firma digital certificada). Estampar QR pega el bloque de verificación en la última página. Solo QR conserva el PDF intacto.', 'aura-suite' ) ); ?>
                            </label>
                            <?php if ( $stamp_enforced ) : ?>
                                <input type="hidden" name="stamp_mode" value="<?php echo esc_attr( $eff_stamp_mode ); ?>">
                            <?php endif; ?>
                            <select id="aura-dv-stamp-mode" <?php echo $stamp_enforced ? 'disabled' : 'name="stamp_mode"'; ?> class="form-select form-control">
                                <option value="annex_page" <?php selected( $eff_stamp_mode, 'annex_page' ); ?>>
                                    <?php esc_html_e( 'Hoja Anexa Oficial ES/EN (Recomendado si el PDF tiene firma digital)', 'aura-suite' ); ?>
                                </option>
                                <option value="overlay_corner" <?php selected( $eff_stamp_mode, 'overlay_corner' ); ?>>
                                    <?php esc_html_e( 'Estampar Sello QR compacto sobre la última página', 'aura-suite' ); ?>
                                </option>
                                <option value="none" <?php selected( $eff_stamp_mode, 'none' ); ?>>
                                    <?php esc_html_e( 'No modificar el PDF (solo registrar SHA-256 y descargar QR PNG/SVG)', 'aura-suite' ); ?>
                                </option>
                            </select>
                            <?php if ( $stamp_enforced ) : ?>
                                <small class="aura-dv-subtext" style="display:block;margin-top:4px;">🔒 <?php esc_html_e( 'Definido de forma obligatoria en Configuración para unificar todos los documentos de la empresa.', 'aura-suite' ); ?></small>
                            <?php endif; ?>
                        </div>
                        <div id="aura-dv-stamp-pos-wrap" style="<?php echo $eff_stamp_mode === 'overlay_corner' ? '' : 'display:none;'; ?>">
                            <label class="aura-dv-label" for="aura-dv-stamp-pos">
                                <?php esc_html_e( 'Posición del Sello QR', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'Ubicación donde se estampará el cuadro con QR, Folio, Código de verificación y SHA-256 en la última página del PDF.', 'aura-suite' ) ); ?>
                            </label>
                            <?php if ( $stamp_enforced ) : ?>
                                <input type="hidden" name="stamp_position" value="<?php echo esc_attr( $eff_stamp_pos ); ?>">
                            <?php endif; ?>
                            <select id="aura-dv-stamp-pos" <?php echo $stamp_enforced ? 'disabled' : 'name="stamp_position"'; ?> class="form-select form-control">
                                <option value="bottom_right" <?php selected( $eff_stamp_pos, 'bottom_right' ); ?>><?php esc_html_e( 'Esquina inferior derecha', 'aura-suite' ); ?></option>
                                <option value="bottom_left" <?php selected( $eff_stamp_pos, 'bottom_left' ); ?>><?php esc_html_e( 'Esquina inferior izquierda', 'aura-suite' ); ?></option>
                                <option value="bottom_bar" <?php selected( $eff_stamp_pos, 'bottom_bar' ); ?>><?php esc_html_e( 'Franja horizontal inferior completa', 'aura-suite' ); ?></option>
                            </select>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- 2. Metadatos Institucionales y Consulares -->
                <div class="aura-glass-card aura-dv-section-card">
                    <div class="aura-dv-section-head">
                        <h3><?php echo $is_edit ? '1.' : '2.'; ?> <?php esc_html_e( 'Datos Institucionales y del Trámite', 'aura-suite' ); ?> <?php echo $dv_tip( __( 'Información oficial que verá la embajada, autoridad migratoria o entidad receptora al escanear el QR.', 'aura-suite' ) ); ?></h3>
                    </div>

                    <div class="aura-dv-grid-2">
                        <div>
                            <label class="aura-dv-label" for="aura-dv-doc-type">
                                <?php esc_html_e( 'Tipo de Documento *', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'Define la clasificación oficial y el prefijo automático del folio (INV para Visa/Embajada, MIG para Migración/Frontera sin visa, OFI para Oficios, CON para Constancias).', 'aura-suite' ) ); ?>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">📑</span>
                                <select id="aura-dv-doc-type" name="doc_type" class="form-select form-control">
                                    <?php foreach ( $doc_types as $tkey => $tlabel ) : ?>
                                        <option value="<?php echo esc_attr( $tkey ); ?>" <?php selected( $val( 'doc_type', 'invitation_letter' ), $tkey ); ?>><?php echo esc_html( $tlabel ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="aura-dv-label" for="aura-dv-doc-lang">
                                <?php esc_html_e( 'Idioma del Documento', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'Indica en qué idioma está redactado el PDF firmado. El verificador web público igual ofrece cambio instantáneo Español / English.', 'aura-suite' ) ); ?>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">🌐</span>
                                <select id="aura-dv-doc-lang" name="doc_language" class="form-select form-control">
                                    <option value="es" <?php selected( $val( 'doc_language', 'es' ), 'es' ); ?>><?php esc_html_e( 'Español', 'aura-suite' ); ?></option>
                                    <option value="en" <?php selected( $val( 'doc_language', 'es' ), 'en' ); ?>>English</option>
                                    <option value="bilingual" <?php selected( $val( 'doc_language', 'es' ), 'bilingual' ); ?>><?php esc_html_e( 'Bilingüe (ES / EN)', 'aura-suite' ); ?></option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div style="margin-top:14px;">
                        <label class="aura-dv-label" for="aura-dv-title">
                            <?php esc_html_e( 'Título / Asunto Oficial *', 'aura-suite' ); ?>
                            <?php echo $dv_tip( __( 'Nombre o asunto principal del documento tal como aparece en el encabezado del PDF firmado.', 'aura-suite' ) ); ?>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text">📝</span>
                            <input type="text" id="aura-dv-title" name="title_subject" class="form-control" required
                                   value="<?php echo esc_attr( (string) $val( 'title_subject' ) ); ?>"
                                   placeholder="<?php esc_attr_e( 'Ej: Carta de Invitación Institucional para Solicitud de Visa — Conferencia Anual 2026', 'aura-suite' ); ?>">
                        </div>
                    </div>

                    <div class="aura-dv-grid-2" style="margin-top:14px;">
                        <div>
                            <label class="aura-dv-label" for="aura-dv-recipient">
                                <?php esc_html_e( 'Entidad Destinataria / Embajada / Consulado', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'Institución ante la cual se presenta el documento (ej: Embajada, Consulado General, Autoridad Migratoria o entidad contratante).', 'aura-suite' ) ); ?>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">🏛️</span>
                                <input type="text" id="aura-dv-recipient" name="recipient_entity" class="form-control"
                                       value="<?php echo esc_attr( (string) $val( 'recipient_entity' ) ); ?>"
                                       placeholder="<?php esc_attr_e( 'Ej: Embajada de los Estados Unidos / Sección Consular', 'aura-suite' ); ?>">
                            </div>
                        </div>
                        <div>
                            <label class="aura-dv-label" for="aura-dv-country">
                                <?php esc_html_e( 'País de Destino / Jurisdicción', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'País de la embajada, puesto fronterizo o jurisdicción donde surtirá efecto el documento.', 'aura-suite' ) ); ?>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">🌍</span>
                                <input type="text" id="aura-dv-country" name="recipient_country" class="form-control"
                                       value="<?php echo esc_attr( (string) $val( 'recipient_country' ) ); ?>"
                                       placeholder="<?php esc_attr_e( 'Ej: Estados Unidos / España / Canadá', 'aura-suite' ); ?>">
                            </div>
                        </div>
                    </div>

                    <div style="margin-top:14px;">
                        <label class="aura-dv-label" for="aura-dv-purpose">
                            <?php esc_html_e( 'Propósito / Trámite', 'aura-suite' ); ?>
                            <?php echo $dv_tip( __( 'Describe brevemente el trámite o motivo del documento (ej: Visa B1/B2, ingreso migratorio por evento/misión, certificación laboral).', 'aura-suite' ) ); ?>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text">🎯</span>
                            <input type="text" id="aura-dv-purpose" name="purpose" class="form-control"
                                   value="<?php echo esc_attr( (string) $val( 'purpose' ) ); ?>"
                                   placeholder="<?php esc_attr_e( 'Ej: Trámite de Visa de Visitante B1/B2 — Participación en Seminario Internacional', 'aura-suite' ); ?>">
                        </div>
                    </div>
                </div>

                <!-- 3. Titular / Persona Invitada -->
                <div class="aura-glass-card aura-dv-section-card">
                    <div class="aura-dv-section-head">
                        <h3><?php echo $is_edit ? '2.' : '3.'; ?> <?php esc_html_e( 'Titular o Persona Invitada', 'aura-suite' ); ?> <?php echo $dv_tip( __( 'Persona a favor de quien se emite el documento o viajero invitado en cartas consulares/migratorias.', 'aura-suite' ) ); ?></h3>
                    </div>

                    <div class="aura-dv-grid-3">
                        <div>
                            <label class="aura-dv-label" for="aura-dv-holder-name">
                                <?php esc_html_e( 'Nombre Completo *', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'Escribe nombres y apellidos completos exactamente como figuran en el pasaporte o documento de identidad.', 'aura-suite' ) ); ?>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">👤</span>
                                <input type="text" id="aura-dv-holder-name" name="holder_name" class="form-control" required
                                       value="<?php echo esc_attr( (string) $val( 'holder_name' ) ); ?>"
                                       placeholder="<?php esc_attr_e( 'Nombre tal como figura en el pasaporte', 'aura-suite' ); ?>">
                            </div>
                        </div>
                        <div>
                            <label class="aura-dv-label" for="aura-dv-holder-doc-type">
                                <?php esc_html_e( 'Tipo de Identificación', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'Documento oficial internacional que acredita la identidad del titular en cualquier país (Pasaporte, Documento Nacional, Residencia, Fiscal, etc.).', 'aura-suite' ) ); ?>
                            </label>
                            <select id="aura-dv-holder-doc-type" name="holder_doc_type" class="form-select form-control">
                                <?php foreach ( $id_doc_types as $id_key => $id_label ) : ?>
                                    <option value="<?php echo esc_attr( $id_key ); ?>" <?php selected( $val( 'holder_doc_type', 'passport' ), $id_key ); ?>>
                                        <?php echo esc_html( $id_label ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="aura-dv-label" for="aura-dv-holder-doc-num">
                                <?php esc_html_e( 'Número (se enmascara en público)', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'Por privacidad y protección de datos, nunca se publica completo en la web: solo se muestran los últimos 4 caracteres (ej: *****4821) y su hash SHA-256 para desbloqueo autorizado.', 'aura-suite' ) ); ?>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">🪪</span>
                                <input type="text" id="aura-dv-holder-doc-num" name="holder_doc_number" class="form-control"
                                       placeholder="<?php echo $is_edit && $doc->holder_doc_masked ? esc_attr( sprintf( __( 'Actual: %s (dejar vacío para conservar)', 'aura-suite' ), $doc->holder_doc_masked ) ) : esc_attr__( 'Ej: AB9874821 / ID-1029384', 'aura-suite' ); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="aura-dv-grid-2" id="aura-dv-travel-dates" style="margin-top:14px;">
                        <div>
                            <label class="aura-dv-label" for="aura-dv-start">
                                <?php esc_html_e( 'Inicio de Evento / Estadía (Opcional)', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'Fecha de ingreso al país o inicio del evento/actividad que respalda la invitación.', 'aura-suite' ) ); ?>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">📅</span>
                                <input type="date" id="aura-dv-start" name="travel_or_event_start" class="form-control"
                                       value="<?php echo esc_attr( (string) $val( 'travel_or_event_start' ) ); ?>">
                            </div>
                        </div>
                        <div>
                            <label class="aura-dv-label" for="aura-dv-end">
                                <?php esc_html_e( 'Fin de Evento / Estadía (Opcional)', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'Fecha de salida prevista o clausura del evento. Muy solicitada en controles migratorios sin visa.', 'aura-suite' ) ); ?>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">📅</span>
                                <input type="date" id="aura-dv-end" name="travel_or_event_end" class="form-control"
                                       value="<?php echo esc_attr( (string) $val( 'travel_or_event_end' ) ); ?>">
                            </div>
                        </div>
                    </div>

                    <div style="margin-top:14px;">
                        <label class="aura-dv-label" for="aura-dv-stay-address">
                            <?php esc_html_e( 'Lugar / Dirección de Estadía o Respaldo en el País (Opcional — Migración)', 'aura-suite' ); ?>
                            <?php echo $dv_tip( __( 'Hotel, sede institucional o dirección física donde se hospedará el visitante junto con la entidad o persona anfitriona que lo respalda al ingresar por migración.', 'aura-suite' ) ); ?>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text">📍</span>
                            <input type="text" id="aura-dv-stay-address" name="stay_address" class="form-control"
                                   value="<?php echo esc_attr( (string) $val( 'stay_address' ) ); ?>"
                                   placeholder="<?php esc_attr_e( 'Ej: Sede Centro Mateo / Hotel / Dirección de hospedaje y contacto anfitrión', 'aura-suite' ); ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Columna lateral de firmante, vigencia y privacidad -->
            <div class="aura-dv-form-side">
                <div class="aura-glass-card aura-dv-section-card">
                    <h3><?php esc_html_e( 'Firmante y Vigencia', 'aura-suite' ); ?> <?php echo $dv_tip( __( 'Identifica quién autoriza y firma el documento y hasta qué fecha conserva validez oficial.', 'aura-suite' ) ); ?></h3>

                    <?php
                    $saved_signer_id    = absint( $val( 'signer_id', 0 ) );
                    $signer_user        = $saved_signer_id > 0 ? get_user_by( 'id', $saved_signer_id ) : null;
                    $signer_areas_names = [];
                    if ( $signer_user && class_exists( 'Aura_Areas_Setup' ) ) {
                        $u_areas = Aura_Areas_Setup::get_user_areas( $saved_signer_id );
                        foreach ( $u_areas as $ua ) {
                            if ( ! empty( $ua->name ) ) {
                                $signer_areas_names[] = $ua->name;
                            }
                        }
                    }
                    $signer_avatar = $signer_user ? get_avatar_url( $saved_signer_id, [ 'size' => 48 ] ) : '';
                    $has_chip      = ( $signer_user !== null ) || ( $saved_signer_id > 0 && trim( (string) $val( 'signer_name' ) ) !== '' );
                    ?>
                    <label class="aura-dv-label">
                        <?php esc_html_e( 'Seleccionar Firmante Autorizado (Modal por Permiso y Área)', 'aura-suite' ); ?>
                        <?php echo $dv_tip( __( 'Abre el directorio modal filtrado exclusivamente a usuarios con permiso "Firmar documentos oficiales" en Permisos y Roles (CBAC), con búsqueda por Área (ej. Área Administrativa).', 'aura-suite' ) ); ?>
                    </label>
                    <input type="hidden" id="aura-dv-signer-id" name="signer_id" value="<?php echo esc_attr( (string) $saved_signer_id ); ?>">

                    <div id="aura-dv-signer-preview" class="aura-dv-signer-chip" style="<?php echo $has_chip ? '' : 'display:none;'; ?>">
                        <?php if ( $signer_avatar ) : ?>
                            <img src="<?php echo esc_url( $signer_avatar ); ?>" alt="" class="aura-dv-signer-avatar">
                        <?php else : ?>
                            <div class="aura-dv-signer-avatar aura-dv-signer-avatar--placeholder"><span class="dashicons dashicons-admin-users"></span></div>
                        <?php endif; ?>
                        <div class="aura-dv-signer-chip-info">
                            <strong><?php echo esc_html( $signer_user ? $signer_user->display_name : (string) $val( 'signer_name' ) ); ?></strong>
                            <span><?php echo esc_html( (string) $val( 'signer_title' ) ?: ( $signer_user ? '@' . $signer_user->user_login : '' ) ); ?></span>
                            <?php if ( ! empty( $signer_areas_names ) ) : ?>
                                <small>🏢 <?php echo esc_html( implode( ' · ', $signer_areas_names ) ); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px;">
                        <button type="button" id="aura-dv-btn-signer-explorer" class="btn btn-glass btn-sm" style="flex:1;justify-content:center;">
                            <span class="dashicons dashicons-admin-users"></span>
                            <?php esc_html_e( 'Explorar Firmantes Autorizados', 'aura-suite' ); ?>
                        </button>
                        <button type="button" id="aura-dv-btn-signer-clear" class="btn btn-secondary btn-sm"
                                title="<?php esc_attr_e( 'Quitar firmante seleccionado', 'aura-suite' ); ?>"
                                style="<?php echo $saved_signer_id > 0 ? '' : 'display:none;'; ?>">&times;</button>
                    </div>

                    <?php if ( current_user_can( 'aura_admin_permissions_assign' ) || current_user_can( 'manage_options' ) ) : ?>
                        <p class="aura-dv-status-note" style="margin:-6px 0 12px;font-size:11.5px;">
                            <?php esc_html_e( '¿Necesitas habilitar un firmante o asignarlo al Área Administrativa?', 'aura-suite' ); ?>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=aura-permissions' ) ); ?>" target="_blank" rel="noopener noreferrer">
                                <?php esc_html_e( 'Configurar en Permisos y Áreas (CBAC) ↗', 'aura-suite' ); ?>
                            </a>
                        </p>
                    <?php endif; ?>

                    <label class="aura-dv-label" for="aura-dv-signer-name">
                        <?php esc_html_e( 'Nombre del Firmante', 'aura-suite' ); ?>
                        <?php echo $dv_tip( __( 'Persona con autoridad legal o institucional cuya firma aparece en el PDF subido.', 'aura-suite' ) ); ?>
                    </label>
                    <input type="text" id="aura-dv-signer-name" name="signer_name" class="form-control" style="margin-bottom:10px;"
                           value="<?php echo esc_attr( (string) $val( 'signer_name' ) ); ?>"
                           placeholder="<?php esc_attr_e( 'Ej: Dr. Carlos Méndez', 'aura-suite' ); ?>">

                    <label class="aura-dv-label" for="aura-dv-signer-title">
                        <?php esc_html_e( 'Cargo Institucional (Opcional)', 'aura-suite' ); ?>
                        <?php echo $dv_tip( __( 'Título o cargo oficial del firmante (se muestra en la Hoja Anexa y en la verificación pública).', 'aura-suite' ) ); ?>
                    </label>
                    <input type="text" id="aura-dv-signer-title" name="signer_title" class="form-control" style="margin-bottom:10px;"
                           value="<?php echo esc_attr( (string) $val( 'signer_title' ) ); ?>"
                           placeholder="<?php esc_attr_e( 'Ej: Director General / Representante Legal', 'aura-suite' ); ?>">

                    <label class="aura-dv-label" for="aura-dv-signer-email">
                        <?php esc_html_e( 'Correo de Confirmación Consular (Opcional)', 'aura-suite' ); ?>
                        <?php echo $dv_tip( __( 'Correo institucional visible en el pie del verificador por si la embajada o migración desea confirmar directamente.', 'aura-suite' ) ); ?>
                    </label>
                    <input type="email" id="aura-dv-signer-email" name="signer_email" class="form-control" style="margin-bottom:14px;"
                           value="<?php echo esc_attr( (string) $val( 'signer_email', $settings['consular_email'] ) ); ?>">

                    <div class="aura-dv-grid-2">
                        <div>
                            <label class="aura-dv-label" for="aura-dv-issued-at">
                                <?php esc_html_e( 'Fecha Emisión *', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'Fecha oficial en que se expidió y firmó el documento; define también la carpeta Año/Mes en Google Drive.', 'aura-suite' ) ); ?>
                            </label>
                            <input type="date" id="aura-dv-issued-at" name="issued_at" class="form-control" required
                                   value="<?php echo esc_attr( (string) $val( 'issued_at', current_time( 'Y-m-d' ) ) ); ?>">
                        </div>
                        <div>
                            <label class="aura-dv-label" for="aura-dv-expires-at">
                                <?php esc_html_e( 'Válido Hasta', 'aura-suite' ); ?>
                                <?php echo $dv_tip( __( 'Opcional. Si defines una fecha límite (recomendado en cartas de invitación/migración), pasada esa fecha el QR indicará automáticamente EXPIRADO.', 'aura-suite' ) ); ?>
                            </label>
                            <input type="date" id="aura-dv-expires-at" name="expires_at" class="form-control"
                                   value="<?php echo esc_attr( (string) $val( 'expires_at' ) ); ?>">
                        </div>
                    </div>
                </div>

                <div class="aura-glass-card aura-dv-section-card">
                    <h3><?php esc_html_e( 'Privacidad y Control Consular', 'aura-suite' ); ?> <?php echo $dv_tip( __( 'Controla qué información se muestra al escanear el QR y si requiere PIN o número de pasaporte para ver detalles completos o descargar el PDF.', 'aura-suite' ) ); ?></h3>

                    <label class="aura-dv-label" for="aura-dv-privacy">
                        <?php esc_html_e( 'Nivel de Visibilidad Pública', 'aura-suite' ); ?>
                        <?php echo $dv_tip( __( 'Estándar Institucional muestra datos clave con pasaporte enmascarado. Protegido con PIN oculta destino, propósito y estadía hasta ingresar el PIN o número completo de pasaporte.', 'aura-suite' ) ); ?>
                    </label>
                    <select id="aura-dv-privacy" name="privacy_mode" class="form-select form-control" style="margin-bottom:12px;">
                        <option value="standard_masked" <?php selected( $val( 'privacy_mode', $settings['default_privacy_mode'] ), 'standard_masked' ); ?>>
                            <?php esc_html_e( 'Estándar Institucional (ID/Pasaporte enmascarado)', 'aura-suite' ); ?>
                        </option>
                        <option value="pin_protected" <?php selected( $val( 'privacy_mode', $settings['default_privacy_mode'] ), 'pin_protected' ); ?>>
                            <?php esc_html_e( 'Protegido con PIN o Pasaporte para ver detalle completo', 'aura-suite' ); ?>
                        </option>
                        <option value="public_summary" <?php selected( $val( 'privacy_mode', $settings['default_privacy_mode'] ), 'public_summary' ); ?>>
                            <?php esc_html_e( 'Resumen Público Completo', 'aura-suite' ); ?>
                        </option>
                    </select>

                    <label class="aura-dv-label" for="aura-dv-pin">
                        <?php esc_html_e( 'PIN Opcional de Acceso Consular', 'aura-suite' ); ?>
                        <?php echo $dv_tip( __( 'Clave adicional (ej. código de cita consular o clave compartida con el invitado). Además del PIN, el sistema acepta el número completo de pasaporte si lo registraste arriba.', 'aura-suite' ) ); ?>
                    </label>
                    <div class="input-group" style="margin-bottom:12px;">
                        <span class="input-group-text">🔒</span>
                        <input type="text" id="aura-dv-pin" name="access_pin" class="form-control"
                               placeholder="<?php echo $is_edit && ! empty( $doc->access_pin_hash ) ? esc_attr__( 'PIN configurado (escribir para cambiar)', 'aura-suite' ) : esc_attr__( 'Opcional (ej. código de cita)', 'aura-suite' ); ?>">
                    </div>

                    <label class="aura-dv-check-row">
                        <input type="checkbox" name="allow_public_pdf" value="1" <?php checked( (int) $val( 'allow_public_pdf', 0 ), 1 ); ?>>
                        <span>
                            <?php esc_html_e( 'Permitir descargar PDF sellado desde verificación web (si tiene PIN lo requerirá primero)', 'aura-suite' ); ?>
                            <?php echo $dv_tip( __( 'Por defecto desactivado para proteger cartas confidenciales. Actívalo solo si deseas que la embajada o titular descargue la copia desde el enlace público.', 'aura-suite' ) ); ?>
                        </span>
                    </label>

                    <label class="aura-dv-label" for="aura-dv-notes" style="margin-top:12px;">
                        <?php esc_html_e( 'Notas Internas (Privadas)', 'aura-suite' ); ?>
                        <?php echo $dv_tip( __( 'Observaciones internas para el equipo administrativo. Nunca aparecen en el PDF ni en la página pública de verificación.', 'aura-suite' ) ); ?>
                    </label>
                    <textarea id="aura-dv-notes" name="internal_notes" class="form-control" rows="2"><?php echo esc_textarea( (string) $val( 'internal_notes' ) ); ?></textarea>

                    <div id="aura-dv-submit-progress" class="loading-bar loading-bar-thick" style="display:none;margin-top:14px;"></div>

                    <button type="submit" id="aura-dv-submit-btn" class="btn btn-primary btn-shimmer btn-lift" style="width:100%;margin-top:14px;justify-content:center;"
                            data-label-upload="<?php echo esc_attr__( 'Registrar, Generar QR y Subir a Nube', 'aura-suite' ); ?>"
                            data-label-reserve="<?php echo esc_attr__( 'Reservar Folio, QR y Hoja Física', 'aura-suite' ); ?>">
                        <span class="dashicons dashicons-yes-alt"></span>
                        <span class="aura-dv-submit-label">
                            <?php
                            if ( $is_pending_pdf ) {
                                esc_html_e( 'Completar Registro, Sellar y Subir PDF', 'aura-suite' );
                            } elseif ( $is_edit ) {
                                esc_html_e( 'Guardar Cambios', 'aura-suite' );
                            } else {
                                esc_html_e( 'Registrar, Generar QR y Subir a Nube', 'aura-suite' );
                            }
                            ?>
                        </span>
                    </button>
                </div>
            </div>
        </form>

        <div class="adp-footer">
            <p>
                <?php esc_html_e( 'Desarrollado con', 'aura-suite' ); ?> ❤️ <?php esc_html_e( 'por', 'aura-suite' ); ?>
                <strong><a href="https://github.com/digiraldo" target="_blank" rel="noopener noreferrer" class="adp-footer-link">DiGiraldo</a></strong>
                &nbsp;|&nbsp; © <?php echo esc_html( gmdate( 'Y' ) ); ?> AURA Business Suite
            </p>
        </div>
    </div>
</div>
