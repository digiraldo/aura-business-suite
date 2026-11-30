<?php
/**
 * Motor PDF y QR del Módulo de Validación Documental
 *
 * Responsabilidades:
 *  - Validar cabeceras reales de archivos PDF (%PDF-) y calcular SHA-256
 *  - Generar códigos QR locales (PNG + SVG) con \chillerlan\QRCode\QRCode
 *  - Estampar sello de verificación o Hoja Anexa Oficial ES/EN vía FPDI + mPDF
 *
 * @package AuraBusinessSuite
 * @subpackage DocVerify
 * @since 1.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Aura_DocVerify_PDF {

    /**
     * Valida que un archivo sea un PDF auténtico y dentro del límite configurado.
     *
     * @param string $filepath
     * @return true|WP_Error
     */
    public static function validate_pdf_file( string $filepath ) {
        if ( ! file_exists( $filepath ) || ! is_file( $filepath ) ) {
            return new WP_Error( 'pdf_missing', __( 'No se pudo encontrar el archivo PDF subido.', 'aura-suite' ) );
        }

        $max_mb   = max( 2, (int) Aura_DocVerify_Settings::get( 'max_upload_mb', 15 ) );
        $max_bytes = $max_mb * 1024 * 1024;
        $size     = (int) filesize( $filepath );

        if ( $size <= 0 ) {
            return new WP_Error( 'pdf_empty', __( 'El archivo PDF está vacío.', 'aura-suite' ) );
        }

        if ( $size > $max_bytes ) {
            return new WP_Error(
                'pdf_too_large',
                sprintf(
                    /* translators: %d = límite MB */
                    __( 'El PDF supera el tamaño máximo permitido (%d MB).', 'aura-suite' ),
                    $max_mb
                )
            );
        }

        $handle = fopen( $filepath, 'rb' );
        if ( ! $handle ) {
            return new WP_Error( 'pdf_unreadable', __( 'Error al inspeccionar el archivo PDF.', 'aura-suite' ) );
        }
        $header = fread( $handle, 1024 );
        fclose( $handle );

        if ( ! is_string( $header ) || strpos( $header, '%PDF-' ) === false ) {
            return new WP_Error( 'pdf_invalid_magic', __( 'El archivo no tiene una firma binaria PDF válida (%PDF-).', 'aura-suite' ) );
        }

        return true;
    }

    /**
     * Calcula el hash criptográfico SHA-256 de un archivo local.
     */
    public static function compute_sha256( string $filepath ): string {
        if ( ! file_exists( $filepath ) || ! is_file( $filepath ) ) {
            return '';
        }
        $hash = @hash_file( 'sha256', $filepath );
        return is_string( $hash ) ? strtolower( $hash ) : '';
    }

    /**
     * Genera los archivos PNG y SVG del código QR para la URL de verificación.
     *
     * @param string $folio
     * @param string $verify_url
     * @return array{png_path:string, svg_path:string}
     */
    public static function generate_qr_files( string $folio, string $verify_url ): array {
        $result = [
            'png_path' => '',
            'svg_path' => '',
        ];

        $base   = Aura_DocVerify_Setup::ensure_protected_storage_dir();
        $qr_dir = $base . '/qr';
        $safe   = sanitize_file_name( $folio );
        $scale  = max( 4, min( 10, (int) Aura_DocVerify_Settings::get( 'qr_scale', 6 ) ) );

        $png_path = $qr_dir . '/qr-' . $safe . '.png';
        $svg_path = $qr_dir . '/qr-' . $safe . '.svg';
        $ecc_opt  = strtoupper( (string) Aura_DocVerify_Settings::get( 'qr_ecc', 'M' ) );
        $ecc      = ( $ecc_opt === 'H' ) ? Aura_DocVerify_QRCode::ECC_H : Aura_DocVerify_QRCode::ECC_M;

        // Motor nativo PHP ISO/IEC 18004 (cero dependencias externas)
        if ( class_exists( 'Aura_DocVerify_QRCode' ) ) {
            try {
                if ( Aura_DocVerify_QRCode::to_png_file( $verify_url, $png_path, $ecc, $scale, 2 ) ) {
                    $result['png_path'] = $png_path;
                }
            } catch ( \Throwable $e ) {
                error_log( 'Aura DocVerify QR PNG error: ' . $e->getMessage() );
            }

            try {
                $svg = Aura_DocVerify_QRCode::to_svg( $verify_url, $ecc, $scale, 2 );
                if ( $svg !== '' && @file_put_contents( $svg_path, $svg ) !== false && file_exists( $svg_path ) ) {
                    $result['svg_path'] = $svg_path;
                }
            } catch ( \Throwable $e ) {
                error_log( 'Aura DocVerify QR SVG error: ' . $e->getMessage() );
            }

            if ( $result['png_path'] !== '' || $result['svg_path'] !== '' ) {
                return $result;
            }
        }

        // Fallback opcional si existiera chillerlan/php-qrcode
        if ( class_exists( '\chillerlan\QRCode\QRCode' ) ) {
            try {
                $opts_png              = new \chillerlan\QRCode\QROptions();
                $opts_png->outputType  = \chillerlan\QRCode\Output\QROutputInterface::GDIMAGE_PNG;
                $opts_png->eccLevel    = ( $ecc_opt === 'H' ) ? \chillerlan\QRCode\QRCode::ECC_H : \chillerlan\QRCode\QRCode::ECC_M;
                $opts_png->imageBase64 = false;
                $opts_png->scale       = $scale;
                ( new \chillerlan\QRCode\QRCode( $opts_png ) )->render( $verify_url, $png_path );
                if ( file_exists( $png_path ) ) {
                    $result['png_path'] = $png_path;
                }
            } catch ( \Throwable $e ) {}
        }

        return $result;
    }

    /**
     * Genera un PDF sellado o con Hoja Anexa Oficial a partir del PDF firmado original.
     *
     * @param string $source_pdf Ruta del PDF firmado original.
     * @param string $dest_pdf   Ruta destino donde escribir el PDF resultante.
     * @param array  $doc_data   Metadatos del documento registrado.
     * @param string $mode       'annex_page' | 'overlay_corner'
     * @param string $position   'bottom_right' | 'bottom_left' | 'bottom_bar' (para overlay_corner)
     * @return true|WP_Error
     */
    public static function create_stamped_pdf(
        string $source_pdf,
        string $dest_pdf,
        array $doc_data,
        string $mode = 'annex_page',
        string $position = 'bottom_right'
    ) {
        if ( ! class_exists( '\Mpdf\Mpdf' ) ) {
            return new WP_Error( 'mpdf_missing', __( 'La librería mPDF no está disponible para sellar el PDF.', 'aura-suite' ) );
        }

        if ( ! file_exists( $source_pdf ) ) {
            return new WP_Error( 'source_missing', __( 'No se encontró el PDF base para sellar.', 'aura-suite' ) );
        }

        try {
            $mpdf = self::create_mpdf();
            if ( is_wp_error( $mpdf ) ) {
                return $mpdf;
            }

            $mpdf->SetTitle( (string) ( $doc_data['folio'] ?? '' ) . ' - ' . (string) ( $doc_data['title_subject'] ?? '' ) );
            $mpdf->SetAuthor( (string) Aura_DocVerify_Settings::get( 'org_name', get_bloginfo( 'name' ) ) );

            $page_count = $mpdf->setSourceFile( $source_pdf );
            if ( $page_count < 1 ) {
                return new WP_Error( 'pdf_no_pages', __( 'El PDF no contiene páginas importables.', 'aura-suite' ) );
            }

            $qr_path = self::resolve_qr_path( $doc_data );

            for ( $page_no = 1; $page_no <= $page_count; $page_no++ ) {
                $tpl_id = $mpdf->importPage( $page_no );
                $size   = $mpdf->getTemplateSize( $tpl_id );
                $w      = (float) ( $size['width'] ?? 215.9 );
                $h      = (float) ( $size['height'] ?? 279.4 );
                $orient = ( $w > $h ) ? 'L' : 'P';

                $mpdf->AddPageByArray( [
                    'orientation' => $orient,
                    'sheet-size'  => [ $w, $h ],
                    'margin-left'   => 0,
                    'margin-right'  => 0,
                    'margin-top'    => 0,
                    'margin-bottom' => 0,
                ] );

                $mpdf->useTemplate( $tpl_id, 0, 0, $w, $h );

                // Modo estampado en la última página del documento original
                if ( $mode === 'overlay_corner' && $page_no === $page_count ) {
                    self::render_overlay_stamp( $mpdf, $w, $h, $doc_data, $qr_path, $position );
                }
            }

            // Modo Hoja Anexa Oficial bilingüe ES/EN al final del PDF
            if ( $mode === 'annex_page' ) {
                self::render_annex_page( $mpdf, $doc_data, $qr_path );
            }

            wp_mkdir_p( dirname( $dest_pdf ) );
            $mpdf->Output( $dest_pdf, \Mpdf\Output\Destination::FILE );

            if ( ! file_exists( $dest_pdf ) ) {
                return new WP_Error( 'pdf_write_failed', __( 'No se pudo generar el archivo PDF sellado.', 'aura-suite' ) );
            }

            return true;
        } catch ( \Throwable $e ) {
            error_log( 'Aura DocVerify FPDI/mPDF error: ' . $e->getMessage() );
            return new WP_Error(
                'pdf_stamp_error',
                sprintf(
                    /* translators: %s = mensaje técnico */
                    __( 'No fue posible estampar este PDF automáticamente (%s). Puede usar el modo "Solo QR" e insertar el código QR manualmente antes de exportarlo.', 'aura-suite' ),
                    $e->getMessage()
                )
            );
        }
    }

    /**
     * Genera el PDF independiente "Hoja de Certificación para Original Físico" (1 página ES/EN)
     * lista para imprimir junto a un original firmado en papel o enviado por correo físico.
     *
     * @param array  $doc_data Datos del documento (activo o reservado previo a firma).
     * @param string $dest_pdf Ruta de salida del PDF.
     * @return true|WP_Error
     */
    public static function create_physical_cert_sheet_pdf( array $doc_data, string $dest_pdf ) {
        try {
            $qr_path = self::resolve_qr_path( $doc_data );

            $mpdf = self::create_mpdf();
            if ( is_wp_error( $mpdf ) ) {
                return $mpdf;
            }

            $folio = (string) ( $doc_data['folio'] ?? '' );
            $mpdf->SetTitle( $folio . ' - Certification Sheet' );
            $mpdf->SetAuthor( (string) Aura_DocVerify_Settings::get( 'org_name', get_bloginfo( 'name' ) ) );

            self::render_certification_sheet_page( $mpdf, $doc_data, $qr_path, true, false );

            // Si por textos muy largos desbordó a 2+ páginas, re-renderizar en densidad ultra-compacta para mantener 1 sola página.
            if ( count( $mpdf->pages ) > 1 ) {
                $mpdf_compact = self::create_mpdf();
                if ( ! is_wp_error( $mpdf_compact ) ) {
                    $mpdf_compact->SetTitle( $folio . ' - Certification Sheet' );
                    $mpdf_compact->SetAuthor( (string) Aura_DocVerify_Settings::get( 'org_name', get_bloginfo( 'name' ) ) );
                    self::render_certification_sheet_page( $mpdf_compact, $doc_data, $qr_path, true, true );
                    $mpdf = $mpdf_compact;
                }
            }

            wp_mkdir_p( dirname( $dest_pdf ) );
            $mpdf->Output( $dest_pdf, \Mpdf\Output\Destination::FILE );

            if ( ! file_exists( $dest_pdf ) ) {
                return new WP_Error( 'pdf_write_failed', __( 'No se pudo generar la hoja de certificación física.', 'aura-suite' ) );
            }

            return true;
        } catch ( \Throwable $e ) {
            error_log( 'Aura DocVerify Physical Cert Sheet error: ' . $e->getMessage() );
            return new WP_Error( 'pdf_sheet_error', $e->getMessage() );
        }
    }

    /**
     * Crea instancia mPDF configurada con el directorio temporal privado del módulo.
     *
     * @return \Mpdf\Mpdf|WP_Error
     */
    private static function create_mpdf() {
        if ( ! class_exists( '\Mpdf\Mpdf' ) ) {
            return new WP_Error( 'mpdf_missing', __( 'La librería mPDF no está disponible para generar el PDF.', 'aura-suite' ) );
        }

        $base    = Aura_DocVerify_Setup::ensure_protected_storage_dir();
        $tmp_dir = wp_normalize_path( $base . '/tmp' );
        wp_mkdir_p( $tmp_dir . '/mpdf' );

        $mpdf_config = [
            'default_font'     => 'dejavusans',
            'margin_left'      => 0,
            'margin_right'     => 0,
            'margin_top'       => 0,
            'margin_bottom'    => 0,
            'margin_header'    => 0,
            'margin_footer'    => 0,
            'autoScriptToLang' => true,
            'autoLangToFont'   => true,
        ];
        if ( is_writable( $tmp_dir . '/mpdf' ) ) {
            $mpdf_config['tempDir'] = $tmp_dir;
        }

        return new \Mpdf\Mpdf( $mpdf_config );
    }

    /**
     * Resuelve la ruta de imagen QR disponible (PNG o SVG).
     */
    private static function resolve_qr_path( array $doc_data ): string {
        $qr_path = (string) ( $doc_data['qr_png_path'] ?? '' );
        if ( $qr_path === '' || ! file_exists( $qr_path ) ) {
            $svg_fallback = (string) ( $doc_data['qr_svg_path'] ?? '' );
            if ( $svg_fallback !== '' && file_exists( $svg_fallback ) ) {
                return $svg_fallback;
            }
            return '';
        }
        return $qr_path;
    }

    /**
     * Dibuja el bloque de sello QR compacto sobre la última página del PDF.
     */
    private static function render_overlay_stamp(
        \Mpdf\Mpdf $mpdf,
        float $page_w,
        float $page_h,
        array $doc_data,
        string $qr_path,
        string $position
    ): void {
        $folio   = (string) ( $doc_data['folio'] ?? '' );
        $code    = (string) ( $doc_data['verification_code'] ?? '' );
        $sha     = (string) ( $doc_data['sha256_original'] ?? '' );
        $url     = (string) ( $doc_data['verify_url'] ?? '' );
        $org     = (string) Aura_DocVerify_Settings::get( 'org_name', get_bloginfo( 'name' ) );
        $sha_cut = $sha ? strtoupper( substr( $sha, 0, 16 ) ) . '…' : '';

        $qr_html = ( $qr_path && file_exists( $qr_path ) )
            ? '<img src="' . esc_attr( $qr_path ) . '" style="width:19mm;height:19mm;display:block;" />'
            : '';

        if ( $position === 'bottom_bar' ) {
            $box_w = max( 120.0, $page_w - 20.0 );
            $box_h = 22.0;
            $x     = 10.0;
            $y     = max( 8.0, $page_h - $box_h - 6.0 );
        } elseif ( $position === 'bottom_left' ) {
            $box_w = 88.0;
            $box_h = 23.0;
            $x     = 10.0;
            $y     = max( 8.0, $page_h - $box_h - 8.0 );
        } else {
            // bottom_right
            $box_w = 88.0;
            $box_h = 23.0;
            $x     = max( 10.0, $page_w - $box_w - 10.0 );
            $y     = max( 8.0, $page_h - $box_h - 8.0 );
        }

        $html = '
        <div style="border:0.35mm solid #0284c7;background:#ffffff;border-radius:2mm;padding:1.8mm 2.2mm;font-family:dejavusans,sans-serif;">
            <table style="width:100%;border-collapse:collapse;">
                <tr>
                    <td style="width:20mm;vertical-align:middle;padding-right:2mm;">' . $qr_html . '</td>
                    <td style="vertical-align:middle;font-size:6.8pt;line-height:1.32;color:#0f172a;">
                        <div style="font-weight:bold;color:#0369a1;font-size:7.2pt;">' . esc_html( $org ) . '</div>
                        <div><strong>Folio:</strong> ' . esc_html( $folio ) . ' &nbsp;|&nbsp; <strong>Code:</strong> ' . esc_html( $code ) . '</div>
                        ' . ( $sha_cut ? '<div style="color:#475569;font-size:6.1pt;"><strong>SHA-256:</strong> ' . esc_html( $sha_cut ) . '</div>' : '' ) . '
                        <div style="color:#0284c7;font-size:5.9pt;">Verify / Verificar: ' . esc_html( preg_replace( '#^https?://#', '', $url ) ) . '</div>
                    </td>
                </tr>
            </table>
        </div>';

        $mpdf->WriteFixedPosHTML( $html, $x, $y, $box_w, $box_h );
    }

    /**
     * Construye filas oficiales bilingües compartidas entre la Hoja Anexa y la Hoja para Original Físico.
     */
    private static function build_official_rows( array $doc_data ): array {
        $type_labels = Aura_DocVerify_Settings::get_document_type_labels( (string) ( $doc_data['doc_type'] ?? 'other' ) );
        $folio       = (string) ( $doc_data['folio'] ?? '' );
        $code        = (string) ( $doc_data['verification_code'] ?? '' );

        $rows = [
            [ 'Folio Institucional / Document Folio', $folio ],
            [ 'Código de Verificación / Verification Code', $code ],
            [ 'Tipo de Documento / Document Type', $type_labels['es'] . ' / ' . $type_labels['en'] ],
            [ 'Asunto / Subject', (string) ( $doc_data['title_subject'] ?? '' ) ],
            [ 'Titular o Invitado / Holder or Invitee', (string) ( $doc_data['holder_name'] ?? '—' ) ],
        ];

        if ( ! empty( $doc_data['holder_doc_masked'] ) ) {
            $id_type   = (string) ( $doc_data['holder_doc_type'] ?? 'other_id' );
            $id_labels = Aura_DocVerify_Settings::get_holder_doc_type_labels( $id_type );
            $val       = ( $id_type !== '' && $id_type !== 'none' )
                ? $id_labels['es'] . ' / ' . $id_labels['en'] . ': ' . (string) $doc_data['holder_doc_masked']
                : (string) $doc_data['holder_doc_masked'];
            $rows[] = [ 'Identificación / Masked ID', $val ];
        }
        if ( ! empty( $doc_data['recipient_entity'] ) ) {
            $dest = (string) $doc_data['recipient_entity'];
            if ( ! empty( $doc_data['recipient_country'] ) ) {
                $dest .= ' (' . $doc_data['recipient_country'] . ')';
            }
            $rows[] = [ 'Entidad Destinataria / Recipient Entity', $dest ];
        }
        if ( ! empty( $doc_data['purpose'] ) ) {
            $rows[] = [ 'Motivo / Purpose', (string) $doc_data['purpose'] ];
        }
        if ( ! empty( $doc_data['travel_or_event_start'] ) || ! empty( $doc_data['travel_or_event_end'] ) ) {
            $period = trim( (string) ( $doc_data['travel_or_event_start'] ?? '' ) . ' → ' . (string) ( $doc_data['travel_or_event_end'] ?? '' ), ' →' );
            $rows[] = [ 'Período / Event or Stay Period', $period ];
        }
        if ( ! empty( $doc_data['stay_address'] ) ) {
            $rows[] = [ 'Estadía / Host Address', (string) $doc_data['stay_address'] ];
        }
        if ( ! empty( $doc_data['signer_name'] ) ) {
            $signer = (string) $doc_data['signer_name'];
            if ( ! empty( $doc_data['signer_title'] ) ) {
                $signer .= ' — ' . $doc_data['signer_title'];
            }
            $rows[] = [ 'Firmante Autorizado / Authorized Signatory', $signer ];
        }
        $rows[] = [ 'Fecha de Emisión / Issue Date', (string) ( $doc_data['issued_at'] ?? '' ) ];
        $rows[] = [ 'Vigencia hasta / Valid Until', ! empty( $doc_data['expires_at'] ) ? (string) $doc_data['expires_at'] : 'Sin vencimiento / No expiration' ];

        return $rows;
    }

    /**
     * Añade una Hoja Anexa Oficial bilingüe ES/EN preservando intacto el documento original.
     */
    private static function render_annex_page( \Mpdf\Mpdf $mpdf, array $doc_data, string $qr_path ): void {
        self::render_certification_sheet_page( $mpdf, $doc_data, $qr_path, false );
    }

    /**
     * Renderiza la página oficial de certificación (modo Hoja Anexa de PDF o Hoja Independiente para Original Físico).
     */
    private static function render_certification_sheet_page(
        \Mpdf\Mpdf $mpdf,
        array $doc_data,
        string $qr_path,
        bool $is_physical_sheet = false,
        bool $ultra_compact = false
    ): void {
        $mpdf->AddPageByArray( [
            'orientation'   => 'P',
            'sheet-size'    => 'LETTER',
            'margin-left'   => $ultra_compact ? 11 : 13,
            'margin-right'  => $ultra_compact ? 11 : 13,
            'margin-top'    => $ultra_compact ? 7 : 9,
            'margin-bottom' => $ultra_compact ? 7 : 9,
        ] );

        $settings      = Aura_DocVerify_Settings::get_all();
        $org_name      = (string) $settings['org_name'];
        $org_tax_id    = (string) ( $settings['org_tax_id'] ?? '' );
        $org_address   = (string) ( $settings['org_address'] ?? '' );
        $org_country   = (string) ( $settings['org_country'] ?? '' );
        $consular_mail = (string) ( $settings['consular_email'] ?? '' );
        $consular_tel  = (string) ( $settings['consular_phone'] ?? '' );
        $org_logo      = self::resolve_local_logo_path( (string) ( $settings['org_logo_url'] ?? '' ) );

        $verify_url = (string) ( $doc_data['verify_url'] ?? '' );
        $sha256     = strtoupper( (string) ( $doc_data['sha256_original'] ?? '' ) );
        $status     = (string) ( $doc_data['status'] ?? 'active' );
        $signer_nom = (string) ( $doc_data['signer_name'] ?? '' );
        $signer_tit = (string) ( $doc_data['signer_title'] ?? '' );

        $logo_h   = $ultra_compact ? '11mm' : '13mm';
        $logo_w   = $ultra_compact ? '34mm' : '38mm';
        $qr_size  = $ultra_compact ? '23mm' : '27mm';
        $qr_col_w = $ultra_compact ? '28mm' : '33mm';
        $row_pad  = $ultra_compact ? '1.0mm 1.8mm' : '1.4mm 2.2mm';
        $lbl_fs   = $ultra_compact ? '6.8pt' : '7.5pt';
        $val_fs   = $ultra_compact ? '7.0pt' : '7.8pt';
        $sec_gap  = $ultra_compact ? '2mm' : '2.6mm';
        $box_h    = $ultra_compact ? '14mm' : '18mm';
        $sig_pt   = $ultra_compact ? '6mm' : '8.5mm';

        $logo_html = $org_logo
            ? '<img src="' . esc_attr( $org_logo ) . '" style="max-height:' . $logo_h . ';max-width:' . $logo_w . ';display:block;" />'
            : '';

        $qr_html = ( $qr_path && file_exists( $qr_path ) )
            ? '<img src="' . esc_attr( $qr_path ) . '" style="width:' . $qr_size . ';height:' . $qr_size . ';display:block;margin:0 auto;" />'
            : '';

        $rows  = self::build_official_rows( $doc_data );
        $tbody = '';
        foreach ( $rows as $idx => $r ) {
            $bg     = ( $idx % 2 === 0 ) ? '#f8fafc' : '#ffffff';
            $tbody .= '<tr style="background:' . $bg . ';">'
                . '<td style="padding:' . $row_pad . ';border-bottom:0.2mm solid #e2e8f0;font-weight:bold;color:#334155;width:39%;font-size:' . $lbl_fs . ';line-height:1.22;">' . esc_html( $r[0] ) . '</td>'
                . '<td style="padding:' . $row_pad . ';border-bottom:0.2mm solid #e2e8f0;color:#0f172a;font-size:' . $val_fs . ';line-height:1.22;">' . esc_html( $r[1] ) . '</td>'
                . '</tr>';
        }

        $org_meta_parts = array_filter( [
            $org_tax_id ? 'Tax / Entity ID: ' . $org_tax_id : '',
            $org_address,
            $org_country,
            $consular_tel ? 'Tel: ' . $consular_tel : '',
            $consular_mail ? 'Email: ' . $consular_mail : '',
        ] );

        if ( $is_physical_sheet ) {
            $title_es = 'HOJA DE CERTIFICACIÓN PARA ORIGINAL FÍSICO';
            $title_en = 'OFFICIAL CERTIFICATION SHEET FOR PHYSICAL ORIGINAL';
            $desc     = 'Constancia que acompaña al documento físico original para validar autenticidad, vigencia y firmante en tiempo real mediante QR.<br><em>Certification sheet accompanying the physical original to verify live authenticity, validity, and signatory via QR code.</em>';
        } else {
            $title_es = 'HOJA ANEXA DE AUTENTICIDAD DOCUMENTAL';
            $title_en = 'OFFICIAL DOCUMENT VERIFICATION &amp; INTEGRITY ANNEX';
            $desc     = 'Este anexo vincula el documento adjunto con el registro institucional oficial. Escanee el QR o ingrese folio y código en línea para validar vigencia e integridad SHA-256.<br><em>This annex binds the attached document to our official registry. Scan the QR or enter folio and code online to verify validity and SHA-256 integrity.</em>';
        }

        $sha_block = $sha256 !== ''
            ? '<div style="font-weight:bold;color:#0369a1;margin-bottom:0.8mm;font-size:' . $lbl_fs . ';">Huella Criptográfica Original / Original PDF SHA-256 Digest</div>
               <div style="word-break:break-all;font-family:dejavusansmono,monospace;font-size:6.4pt;background:#ffffff;border:0.2mm solid #cbd5e1;padding:1.3mm 1.6mm;color:#0f172a;">' . esc_html( $sha256 ) . '</div>'
            : '<div style="font-weight:bold;color:#b45309;margin-bottom:0.8mm;font-size:' . $lbl_fs . ';">Folio Reservado Previo a Firma Física / Pre-Signature Reserved Folio</div>
               <div style="font-size:6.8pt;line-height:1.25;background:#fffbeb;border:0.2mm solid #f59e0b;padding:1.3mm 1.6mm;color:#78350f;">' . esc_html( $status === 'pending_pdf' ? 'La huella SHA-256 quedará vinculada al digitalizar y cargar el documento firmado en plataforma. / Digital SHA-256 hash will be recorded once the signed original is scanned and uploaded.' : 'Sin huella digital asociada.' ) . '</div>';

        $physical_stamp_boxes = '';
        if ( $is_physical_sheet ) {
            $sig_caption  = trim( $signer_nom . ( $signer_tit ? ' — ' . $signer_tit : '' ) );
            $closing_mode = sanitize_key( (string) ( $settings['physical_sheet_closing'] ?? 'qr_only' ) );
            if ( ! array_key_exists( $closing_mode, Aura_DocVerify_Settings::get_physical_sheet_closing_modes() ) ) {
                $closing_mode = 'qr_only';
            }

            if ( $closing_mode === 'qr_only' ) {
                $physical_stamp_boxes = '
                <div style="margin-top:' . $sec_gap . ';border:0.3mm solid #cbd5e1;background:#f8fafc;padding:2mm 2.8mm;font-size:6.8pt;line-height:1.3;color:#334155;">
                    <strong style="color:#0369a1;">Autenticidad Jurídica y Verificación en Línea / Official Legal Authenticity &amp; Online Verification</strong><br>
                    Este certificado acompaña al ejemplar físico original firmado y no requiere sello húmedo adicional; vigencia y firmante se confirman en línea mediante QR y folio.
                    <em>(Accompanies the wet-signed physical original; validity and signatory are verified live online via QR and folio.)</em>
                </div>';
            } elseif ( $closing_mode === 'signature_digital_seal' ) {
                $org_seal      = self::resolve_local_logo_path( (string) ( $settings['org_seal_url'] ?? '' ) );
                $seal_img_h    = $ultra_compact ? '11mm' : '13mm';
                $seal_img_html = $org_seal
                    ? '<img src="' . esc_attr( $org_seal ) . '" style="max-height:' . $seal_img_h . ';max-width:44mm;display:block;margin:0 auto 0.8mm;" />'
                    : '<div style="border:0.35mm solid #0284c7;border-radius:1.5mm;padding:1.2mm 2.5mm;margin:0 auto 1mm;width:68%;font-size:6.8pt;font-weight:bold;color:#0369a1;background:#f0f9ff;">'
                        . esc_html( $org_name )
                        . ( $org_tax_id ? '<br><span style="font-weight:normal;font-size:6.2pt;color:#475569;">ID: ' . esc_html( $org_tax_id ) . '</span>' : '' )
                        . '</div>';

                $physical_stamp_boxes = '
                <table style="width:100%;border-collapse:separate;border-spacing:3.5mm 0;margin-top:' . $sec_gap . ';">
                    <tr>
                        <td style="width:46%;height:' . $box_h . ';border:0.3mm solid #94a3b8;background:#ffffff;vertical-align:bottom;text-align:center;padding:1.8mm;">
                            ' . $seal_img_html . '
                            <div style="border-top:0.25mm solid #cbd5e1;padding-top:1mm;font-size:6.7pt;font-weight:bold;color:#334155;">
                                SELLO DIGITAL INSTITUCIONAL<br>
                                <span style="font-weight:normal;color:#64748b;">Official Digital Institutional Seal</span>
                            </div>
                        </td>
                        <td style="width:54%;height:' . $box_h . ';border:0.35mm dashed #64748b;background:#ffffff;vertical-align:bottom;text-align:center;padding:1.8mm;">
                            <div style="border-top:0.25mm solid #94a3b8;padding-top:1mm;font-size:6.8pt;font-weight:bold;color:#334155;">
                                FIRMA AUTÓGRAFA Y FECHA DE EXPEDICIÓN<br>
                                <span style="font-weight:normal;color:#64748b;">Authorized Wet Signature &amp; Date' . ( $sig_caption !== '' ? ' · ' . esc_html( $sig_caption ) : '' ) . '</span>
                            </div>
                        </td>
                    </tr>
                </table>';
            } elseif ( $closing_mode === 'signature_physical_stamp' ) {
                $physical_stamp_boxes = '
                <table style="width:100%;border-collapse:separate;border-spacing:3.5mm 0;margin-top:' . $sec_gap . ';">
                    <tr>
                        <td style="width:50%;height:' . $box_h . ';border:0.35mm dashed #64748b;background:#ffffff;vertical-align:bottom;text-align:center;padding:1.8mm;">
                            <div style="border-top:0.25mm solid #94a3b8;padding-top:1mm;font-size:6.8pt;font-weight:bold;color:#334155;">
                                SELLO INSTITUCIONAL (HÚMEDO / SECO)<br>
                                <span style="font-weight:normal;color:#64748b;">Official Institutional Stamp</span>
                            </div>
                        </td>
                        <td style="width:50%;height:' . $box_h . ';border:0.35mm dashed #64748b;background:#ffffff;vertical-align:bottom;text-align:center;padding:1.8mm;">
                            <div style="border-top:0.25mm solid #94a3b8;padding-top:1mm;font-size:6.8pt;font-weight:bold;color:#334155;">
                                FIRMA AUTÓGRAFA Y FECHA DE EXPEDICIÓN<br>
                                <span style="font-weight:normal;color:#64748b;">Authorized Wet Signature &amp; Date' . ( $sig_caption !== '' ? ' · ' . esc_html( $sig_caption ) : '' ) . '</span>
                            </div>
                        </td>
                    </tr>
                </table>';
            } else {
                // Predeterminado: 'signature_only' (Solo Firma Autógrafa y Fecha, sin caja vacía de sello)
                $physical_stamp_boxes = '
                <div style="margin-top:' . $sec_gap . ';border:0.35mm dashed #64748b;background:#ffffff;padding:1.8mm 3.5mm;">
                    <table style="width:100%;border-collapse:collapse;">
                        <tr>
                            <td style="vertical-align:bottom;text-align:center;padding-top:' . $sig_pt . ';">
                                <div style="border-top:0.25mm solid #94a3b8;width:72%;margin:0 auto;padding-top:1mm;font-size:6.9pt;font-weight:bold;color:#334155;">
                                    FIRMA AUTÓGRAFA Y FECHA DE EXPEDICIÓN<br>
                                    <span style="font-weight:normal;color:#64748b;">Authorized Wet Signature &amp; Date' . ( $sig_caption !== '' ? ' · ' . esc_html( $sig_caption ) : '' ) . '</span>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
                <div style="margin-top:1.4mm;font-size:6.4pt;color:#64748b;text-align:center;">
                    La validez oficial de este documento se confirma en línea mediante el código QR y folio institucional (no requiere sello físico adicional). / Official validity is confirmed online via QR code and folio.
                </div>';
            }
        }

        $html = '
        <div style="font-family:dejavusans,sans-serif;color:#0f172a;">
            <table style="width:100%;border-bottom:0.6mm solid #0284c7;padding-bottom:2mm;margin-bottom:' . $sec_gap . ';">
                <tr>
                    <td style="width:24%;vertical-align:middle;">' . $logo_html . '</td>
                    <td style="vertical-align:middle;text-align:right;">
                        <div style="font-size:' . ( $ultra_compact ? '10.5pt' : '11.5pt' ) . ';font-weight:bold;color:#0369a1;">' . esc_html( $org_name ) . '</div>
                        <div style="font-size:' . ( $ultra_compact ? '6.6pt' : '7pt' ) . ';color:#475569;margin-top:0.5mm;">' . esc_html( implode( ' · ', $org_meta_parts ) ) . '</div>
                    </td>
                </tr>
            </table>

            <div style="background:#eff6ff;border-left:1.1mm solid #0284c7;padding:' . ( $ultra_compact ? '1.6mm 2.8mm' : '2.1mm 3.2mm' ) . ';margin-bottom:' . $sec_gap . ';">
                <div style="font-size:' . ( $ultra_compact ? '9.3pt' : '10pt' ) . ';font-weight:bold;color:#0f172a;">' . $title_es . '</div>
                <div style="font-size:' . ( $ultra_compact ? '7.6pt' : '8.2pt' ) . ';color:#0369a1;font-weight:bold;margin-top:0.2mm;">' . $title_en . '</div>
                <div style="font-size:' . ( $ultra_compact ? '6.4pt' : '6.9pt' ) . ';line-height:1.26;color:#475569;margin-top:0.8mm;">' . $desc . '</div>
            </div>

            <table style="width:100%;border-collapse:collapse;border:0.25mm solid #cbd5e1;margin-bottom:' . $sec_gap . ';">
                ' . $tbody . '
            </table>

            <table style="width:100%;border:0.35mm solid #0284c7;background:#f8fafc;border-collapse:collapse;">
                <tr>
                    <td style="width:' . $qr_col_w . ';padding:2.4mm;text-align:center;border-right:0.25mm solid #cbd5e1;background:#ffffff;">
                        ' . $qr_html . '
                        <div style="font-size:6.3pt;color:#475569;margin-top:0.8mm;">Scan to Verify / Escanear para Verificar</div>
                    </td>
                    <td style="padding:2.4mm 2.8mm;vertical-align:top;font-size:7.3pt;line-height:1.3;">
                        <div style="font-weight:bold;color:#0369a1;margin-bottom:0.8mm;">URL Oficial de Verificación / Official Verification URL</div>
                        <div style="word-break:break-all;background:#ffffff;border:0.2mm solid #cbd5e1;padding:1.3mm 1.6mm;font-size:6.8pt;color:#0f172a;margin-bottom:1.6mm;">' . esc_html( $verify_url ) . '</div>
                        ' . $sha_block . '
                    </td>
                </tr>
            </table>
            ' . $physical_stamp_boxes . '
        </div>';

        $mpdf->WriteHTML( $html );
    }

    /**
     * Convierte la URL del logo institucional a ruta física en disco si pertenece al sitio actual.
     */
    private static function resolve_local_logo_path( string $url ): string {
        if ( $url === '' ) {
            return '';
        }
        $upload = wp_upload_dir();
        if ( ! empty( $upload['baseurl'] ) && strpos( $url, $upload['baseurl'] ) === 0 ) {
            $rel  = substr( $url, strlen( $upload['baseurl'] ) );
            $path = wp_normalize_path( $upload['basedir'] . $rel );
            if ( file_exists( $path ) ) {
                return $path;
            }
        }
        if ( defined( 'AURA_PLUGIN_URL' ) && defined( 'AURA_PLUGIN_DIR' ) && strpos( $url, AURA_PLUGIN_URL ) === 0 ) {
            $rel  = substr( $url, strlen( AURA_PLUGIN_URL ) );
            $path = wp_normalize_path( AURA_PLUGIN_DIR . $rel );
            if ( file_exists( $path ) ) {
                return $path;
            }
        }
        return '';
    }
}
