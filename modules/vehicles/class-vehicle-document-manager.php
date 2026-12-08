<?php
/**
 * Aura Vehicle Document Manager
 * Gestiona comprobantes, facturas, imágenes y documentos de antecedentes de cada vehículo
 * (compras, accesorios, mantenimientos, reparaciones, pólizas, verificaciones, etc.),
 * priorizando el almacenamiento sincronizado en Google Drive con respaldo local protegido.
 *
 * @package    Aura_Business_Suite
 * @subpackage Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Aura_Vehicle_Document_Manager {

    const TABLE         = 'aura_vehicle_documents';
    const MAX_FILE_SIZE = 15728640; // 15 MB

    /**
     * Inicializa el proxy AJAX autenticado para previsualización/descarga segura.
     */
    public static function init(): void {
        add_action( 'wp_ajax_aura_veh_doc_file', array( __CLASS__, 'ajax_serve_file' ) );
    }

    /**
     * Categorías de documentos/comprobantes soportadas.
     *
     * @return array<string,string>
     */
    public static function get_categories(): array {
        return array(
            'fuel'         => __( 'Combustible', 'aura-suite' ),
            'toll'         => __( 'Peajes / Casetas', 'aura-suite' ),
            'purchase'     => __( 'Compra / Adquisición', 'aura-suite' ),
            'accessory'    => __( 'Accesorios / Equipamiento', 'aura-suite' ),
            'maintenance'  => __( 'Mantenimiento', 'aura-suite' ),
            'repair'       => __( 'Reparación / Taller', 'aura-suite' ),
            'invoice'      => __( 'Factura / Comprobante', 'aura-suite' ),
            'insurance'    => __( 'Seguro / Póliza', 'aura-suite' ),
            'registration' => __( 'Tenencia / Placas / Verificación', 'aura-suite' ),
            'other'        => __( 'Otro antecedente', 'aura-suite' ),
        );
    }

    /**
     * Extensiones y tipos MIME permitidos (imágenes y documentos).
     *
     * @return array<string,string>
     */
    public static function get_allowed_mimes(): array {
        return array(
            'jpg|jpeg|jpe' => 'image/jpeg',
            'png'          => 'image/png',
            'webp'         => 'image/webp',
            'gif'          => 'image/gif',
            'pdf'          => 'application/pdf',
            'doc'          => 'application/msword',
            'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls'          => 'application/vnd.ms-excel',
            'xlsx'         => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'csv'          => 'text/csv',
            'txt'          => 'text/plain',
            'xml'          => 'application/xml',
            'zip'          => 'application/zip',
        );
    }

    /**
     * Indica si el módulo tiene activado el uso prioritario de Google Drive.
     */
    public static function is_drive_enabled(): bool {
        return (bool) get_option( 'aura_vehicles_use_google_drive', true );
    }

    /**
     * Nombre de carpeta raíz en Google Drive para documentos de vehículos.
     */
    public static function get_drive_folder_name(): string {
        $name = sanitize_text_field( (string) get_option( 'aura_vehicles_drive_folder_name', 'Vehículos' ) );
        return '' !== trim( $name ) ? trim( $name ) : 'Vehículos';
    }

    /**
     * Comprueba si Google Drive está habilitado y listo para recibir archivos.
     */
    public static function is_drive_ready(): bool {
        if ( ! self::is_drive_enabled() || ! class_exists( 'Aura_Drive_Manager' ) ) {
            return false;
        }
        $drive = new Aura_Drive_Manager();
        return $drive->is_ready();
    }

    /**
     * Devuelve el estado actual de sincronización con Google Drive para mostrarlo en UI.
     *
     * @return array
     */
    public static function get_drive_status(): array {
        $enabled       = self::is_drive_enabled();
        $ready         = false;
        $drive_type    = '';
        $service_email = '';

        if ( class_exists( 'Aura_Drive_Manager' ) ) {
            $drive         = new Aura_Drive_Manager();
            $ready         = $enabled && $drive->is_ready();
            $drive_type    = (string) $drive->get_drive_type();
            $service_email = (string) $drive->get_service_account_email();
        }

        return array(
            'enabled'       => $enabled,
            'ready'         => $ready,
            'folder'        => self::get_drive_folder_name(),
            'drive_type'    => $drive_type,
            'service_email' => $service_email,
            'settings_url'  => admin_url( 'admin.php?page=aura-settings&tab=gdrive' ),
        );
    }

    /**
     * Garantiza el directorio local protegido por vehículo para almacenamiento fallback/portabilidad.
     */
    public static function ensure_protected_local_dir( int $vehicle_id ): string {
        $upload_dir = wp_upload_dir();
        $base_dir   = trailingslashit( $upload_dir['basedir'] ) . 'aura/vehicle-docs';
        $veh_dir    = $base_dir . '/' . $vehicle_id;

        wp_mkdir_p( $veh_dir );

        foreach ( array( $base_dir, $veh_dir ) as $dir ) {
            $htaccess = $dir . '/.htaccess';
            if ( ! file_exists( $htaccess ) ) {
                @file_put_contents( $htaccess, "Options -Indexes\nDeny from all\n" );
            }
            $index_php = $dir . '/index.php';
            if ( ! file_exists( $index_php ) ) {
                @file_put_contents( $index_php, "<?php\n// Silence is golden.\n" );
            }
        }

        return $veh_dir;
    }

    /**
     * Sube un documento o imagen para un vehículo, priorizando Google Drive sincronizado.
     *
     * @param  int        $vehicle_id
     * @param  array      $file       Elemento de $_FILES['file'].
     * @param  array      $meta       Metadatos (category, title, description, document_date, amount, provider_name, trip_id).
     * @return object|WP_Error
     */
    public static function upload( int $vehicle_id, array $file, array $meta = array() ) {
        global $wpdb;

        if ( $vehicle_id <= 0 ) {
            return new WP_Error( 'invalid_vehicle', __( 'Vehículo no válido.', 'aura-suite' ) );
        }

        $veh = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, plate, brand, model FROM `{$wpdb->prefix}aura_vehicles` WHERE id = %d AND active = 1",
            $vehicle_id
        ) );
        if ( ! $veh ) {
            return new WP_Error( 'vehicle_not_found', __( 'Vehículo no encontrado.', 'aura-suite' ) );
        }

        if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) ) {
            return new WP_Error( 'upload_error', __( 'No se recibió un archivo válido o superó el límite del servidor.', 'aura-suite' ) );
        }

        $file_size = (int) ( $file['size'] ?? 0 );
        if ( $file_size <= 0 || $file_size > self::MAX_FILE_SIZE ) {
            return new WP_Error( 'file_too_large', __( 'El archivo debe ser mayor a 0 bytes y máximo de 15 MB.', 'aura-suite' ) );
        }

        $orig_name     = sanitize_file_name( (string) ( $file['name'] ?? 'documento' ) );
        $allowed_mimes = self::get_allowed_mimes();
        $checked       = wp_check_filetype_and_ext( $file['tmp_name'], $orig_name, $allowed_mimes );
        $ext           = strtolower( (string) ( $checked['ext'] ?: pathinfo( $orig_name, PATHINFO_EXTENSION ) ) );

        $allowed_exts = array( 'jpg', 'jpeg', 'jpe', 'png', 'webp', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'xml', 'zip' );
        if ( empty( $ext ) || ! in_array( $ext, $allowed_exts, true ) ) {
            return new WP_Error( 'invalid_file_type', __( 'Formato no permitido. Usa JPG, PNG, WebP, GIF, PDF, Office (DOCX/XLSX), CSV, TXT, XML o ZIP.', 'aura-suite' ) );
        }

        $mime_type = (string) ( $checked['type'] ?? '' );
        if ( '' === $mime_type ) {
            $ext_fallback = array(
                'xml' => 'application/xml',
                'csv' => 'text/csv',
                'txt' => 'text/plain',
                'zip' => 'application/zip',
                'pdf' => 'application/pdf',
            );
            $mime_type = $ext_fallback[ $ext ] ?? sanitize_mime_type( (string) ( $file['type'] ?? 'application/octet-stream' ) );
        }

        $categories = self::get_categories();
        $category   = sanitize_key( (string) ( $meta['category'] ?? 'other' ) );
        if ( ! array_key_exists( $category, $categories ) ) {
            $category = 'other';
        }

        $raw_title = sanitize_text_field( (string) ( $meta['title'] ?? '' ) );
        $title     = '' !== $raw_title ? $raw_title : pathinfo( $orig_name, PATHINFO_FILENAME );
        if ( '' === $title ) {
            $title = $orig_name;
        }

        $description   = sanitize_textarea_field( (string) ( $meta['description'] ?? '' ) );
        $provider_name = sanitize_text_field( (string) ( $meta['provider_name'] ?? '' ) );

        $doc_date = sanitize_text_field( (string) ( $meta['document_date'] ?? '' ) );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $doc_date ) ) {
            $doc_date = current_time( 'Y-m-d' );
        }

        $amount = ( isset( $meta['amount'] ) && '' !== (string) $meta['amount'] && is_numeric( $meta['amount'] ) )
            ? round( (float) $meta['amount'], 2 )
            : null;

        $trip_id = ! empty( $meta['trip_id'] ) ? absint( $meta['trip_id'] ) : null;
        if ( $trip_id ) {
            $valid_trip = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM `{$wpdb->prefix}aura_vehicle_trips` WHERE id = %d AND vehicle_id = %d AND deleted = 0",
                $trip_id,
                $vehicle_id
            ) );
            if ( ! $valid_trip ) {
                $trip_id = null;
            }
        }

        $stored = self::store_binary(
            (string) $file['tmp_name'],
            $orig_name,
            $mime_type,
            $vehicle_id,
            (string) $veh->plate,
            $doc_date
        );

        if ( is_wp_error( $stored ) ) {
            return $stored;
        }

        $now     = current_time( 'mysql' );
        $user_id = (int) get_current_user_id() ?: 1;
        $table   = $wpdb->prefix . self::TABLE;

        $wpdb->insert(
            $table,
            array(
                'vehicle_id'         => $vehicle_id,
                'trip_id'            => $trip_id,
                'category'           => $category,
                'title'              => $title,
                'description'        => '' !== $description ? $description : null,
                'document_date'      => $doc_date,
                'amount'             => $amount,
                'provider_name'      => '' !== $provider_name ? $provider_name : null,
                'original_filename'  => $orig_name,
                'mime_type'          => $mime_type,
                'file_size'          => $file_size,
                'storage_driver'     => $stored['storage_driver'],
                'drive_file_id'      => $stored['drive_file_id'] ?: null,
                'drive_view_url'     => $stored['drive_view_url'] ?: null,
                'drive_preview_url'  => $stored['drive_preview_url'] ?: null,
                'drive_download_url' => $stored['drive_download_url'] ?: null,
                'local_rel_path'     => $stored['local_rel_path'] ?: null,
                'uploaded_by'        => $user_id,
                'created_at'         => $now,
                'updated_at'         => $now,
            )
        );

        $doc_id = (int) $wpdb->insert_id;
        if ( ! $doc_id ) {
            return new WP_Error( 'db_insert_failed', __( 'No se pudo registrar el documento en base de datos.', 'aura-suite' ) );
        }

        if ( class_exists( 'Aura_Vehicle_Audit_Manager' ) ) {
            Aura_Vehicle_Audit_Manager::log( 'document_uploaded', 'vehicle', $vehicle_id, array(
                'doc_id'         => $doc_id,
                'category'       => $category,
                'title'          => $title,
                'filename'       => $orig_name,
                'storage_driver' => $stored['storage_driver'],
                'trip_id'        => $trip_id,
            ) );
        }

        return self::get( $doc_id );
    }

    /**
     * Almacena el archivo binario priorizando Google Drive y usando almacenamiento local protegido como respaldo.
     *
     * @return array{storage_driver:string, drive_file_id:string, drive_view_url:string, drive_preview_url:string, drive_download_url:string, local_rel_path:string}|WP_Error
     */
    public static function store_binary( string $source_path, string $orig_name, string $mime_type, int $vehicle_id, string $plate = '', string $doc_date = '' ) {
        if ( ! file_exists( $source_path ) ) {
            return new WP_Error( 'missing_source', __( 'Archivo temporal no encontrado.', 'aura-suite' ) );
        }

        $res = array(
            'storage_driver'     => 'local',
            'drive_file_id'      => '',
            'drive_view_url'     => '',
            'drive_preview_url'  => '',
            'drive_download_url' => '',
            'local_rel_path'     => '',
        );

        // 1. PRIORIDAD: Subir a Google Drive sincronizado si está habilitado y configurado
        if ( self::is_drive_ready() ) {
            $drive      = new Aura_Drive_Manager();
            $folder     = self::get_drive_folder_name();
            $prefix     = $plate ? sanitize_file_name( $plate ) . '_' : ( 'veh-' . $vehicle_id . '_' );
            $drive_name = $prefix . sanitize_file_name( $orig_name );

            $drive_up = $drive->upload_file(
                $source_path,
                $drive_name,
                $mime_type,
                $folder,
                $doc_date ?: current_time( 'Y-m-d' ),
                false
            );

            if ( is_array( $drive_up ) && ! empty( $drive_up['file_id'] ) ) {
                $res['storage_driver']     = 'google_drive';
                $res['drive_file_id']      = (string) $drive_up['file_id'];
                $res['drive_view_url']     = (string) ( $drive_up['view_url'] ?? '' );
                $res['drive_preview_url']  = (string) ( $drive_up['preview_url'] ?? '' );
                $res['drive_download_url'] = (string) ( $drive_up['download_url'] ?? '' );
                return $res;
            }
        }

        // 2. RESPALDO LOCAL PROTEGIDO (si Google Drive no está configurado o falló)
        $veh_dir   = self::ensure_protected_local_dir( $vehicle_id );
        $safe_base = sanitize_file_name( $orig_name ) ?: 'documento';
        $dest_name = uniqid( 'vdoc_' ) . '_' . $safe_base;
        $dest_path = $veh_dir . '/' . $dest_name;

        $moved = @move_uploaded_file( $source_path, $dest_path );
        if ( ! $moved ) {
            $moved = @copy( $source_path, $dest_path );
        }
        if ( ! $moved || ! file_exists( $dest_path ) ) {
            return new WP_Error( 'local_save_failed', __( 'No se pudo guardar el archivo ni en Google Drive ni en el servidor local.', 'aura-suite' ) );
        }

        $res['local_rel_path'] = 'aura/vehicle-docs/' . $vehicle_id . '/' . $dest_name;
        return $res;
    }

    /**
     * Obtiene un documento hidratado por su ID.
     *
     * @return object|null
     */
    public static function get( int $doc_id ) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $doc_id ) );
        return $row ? self::format_row( $row ) : null;
    }

    /**
     * Lista documentos de un vehículo con filtros opcionales (trip_id, category).
     *
     * @param  int   $vehicle_id
     * @param  array $args
     * @return array
     */
    public static function get_by_vehicle( int $vehicle_id, array $args = array() ): array {
        global $wpdb;

        $table = $wpdb->prefix . self::TABLE;
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return array();
        }

        $where  = array( 'd.vehicle_id = %d' );
        $params = array( $vehicle_id );

        if ( ! empty( $args['trip_id'] ) ) {
            $where[]  = 'd.trip_id = %d';
            $params[] = absint( $args['trip_id'] );
        }
        if ( ! empty( $args['category'] ) ) {
            $where[]  = 'd.category = %s';
            $params[] = sanitize_key( (string) $args['category'] );
        }

        if ( empty( $args['skip_acl'] ) && is_user_logged_in() && class_exists( 'Aura_Vehicle_Manager' ) ) {
            if ( ! Aura_Vehicle_Manager::user_can_access_vehicle( $vehicle_id ) ) {
                return array();
            }
        }

        $where_sql = implode( ' AND ', $where );
        $t_trips   = $wpdb->prefix . 'aura_vehicle_trips';

        $sql = "SELECT d.*,
                       t.trip_type AS trip_type,
                       t.departure_datetime AS trip_departure,
                       t.destination AS trip_destination
                FROM `{$table}` d
                LEFT JOIN `{$t_trips}` t ON t.id = d.trip_id
                WHERE {$where_sql}
                ORDER BY COALESCE(d.document_date, DATE(d.created_at)) DESC, d.id DESC";

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) ?: array();

        return array_map( array( __CLASS__, 'format_row' ), $rows );
    }

    /**
     * Lista documentos vinculados a una salida/mantenimiento específica.
     */
    public static function get_by_trip( int $trip_id ): array {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return array();
        }
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM `{$table}` WHERE trip_id = %d ORDER BY id DESC",
            $trip_id
        ) ) ?: array();

        return array_map( array( __CLASS__, 'format_row' ), $rows );
    }

    /**
     * Elimina un documento tanto de BD como de Google Drive o disco local.
     *
     * @return bool|WP_Error
     */
    public static function delete( int $doc_id ) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $doc_id ) );
        if ( ! $row ) {
            return new WP_Error( 'not_found', __( 'Documento no encontrado.', 'aura-suite' ) );
        }

        if ( is_user_logged_in() && class_exists( 'Aura_Vehicle_Manager' ) && ! Aura_Vehicle_Manager::user_can_access_vehicle( (int) $row->vehicle_id ) ) {
            return new WP_Error( 'forbidden', __( 'No tienes acceso a este comprobante.', 'aura-suite' ), array( 'status' => 403 ) );
        }

        if ( 'google_drive' === $row->storage_driver && ! empty( $row->drive_file_id ) && class_exists( 'Aura_Drive_Manager' ) ) {
            Aura_Drive_Manager::delete_file( $row->drive_file_id );
        }

        if ( ! empty( $row->local_rel_path ) ) {
            $upload_dir = wp_upload_dir();
            $local_path = trailingslashit( $upload_dir['basedir'] ) . ltrim( (string) $row->local_rel_path, '/\\' );
            if ( file_exists( $local_path ) ) {
                @unlink( $local_path );
            }
        }

        $deleted = $wpdb->delete( $table, array( 'id' => $doc_id ), array( '%d' ) );
        if ( false === $deleted ) {
            return new WP_Error( 'db_delete_failed', __( 'No se pudo eliminar el documento.', 'aura-suite' ) );
        }

        if ( class_exists( 'Aura_Vehicle_Audit_Manager' ) ) {
            Aura_Vehicle_Audit_Manager::log( 'document_deleted', 'vehicle', (int) $row->vehicle_id, array(
                'doc_id'   => $doc_id,
                'title'    => $row->title,
                'filename' => $row->original_filename,
            ) );
        }

        return true;
    }

    /**
     * Lee el contenido binario de un documento (prioriza copia local si existe, si no descarga de Google Drive).
     * Utilizado tanto por el proxy seguro de UI como por el exportador .ZIP.
     *
     * @param  object|array $doc
     * @return string|false
     */
    public static function read_document_bytes( $doc ) {
        $doc_arr = is_object( $doc ) ? get_object_vars( $doc ) : (array) $doc;

        if ( ! empty( $doc_arr['local_rel_path'] ) ) {
            $upload_dir = wp_upload_dir();
            $local_path = trailingslashit( $upload_dir['basedir'] ) . ltrim( (string) $doc_arr['local_rel_path'], '/\\' );
            if ( file_exists( $local_path ) && is_readable( $local_path ) ) {
                $bytes = file_get_contents( $local_path );
                if ( false !== $bytes ) {
                    return $bytes;
                }
            }
        }

        if ( ! empty( $doc_arr['drive_file_id'] ) && class_exists( 'Aura_Drive_Manager' ) ) {
            $drive = new Aura_Drive_Manager();
            if ( $drive->is_ready() ) {
                $bytes = $drive->download_file_content( (string) $doc_arr['drive_file_id'] );
                if ( false !== $bytes && '' !== $bytes ) {
                    return $bytes;
                }
            }
        }

        return false;
    }

    /**
     * Proxy AJAX seguro para visualizar o descargar cualquier documento (Drive privado o local protegido).
     */
    public static function ajax_serve_file(): void {
        if ( ! is_user_logged_in() || ! Aura_Vehicle_Rest_Vehicles::can_view() ) {
            wp_die( esc_html__( 'Sin permisos para acceder a este documento.', 'aura-suite' ), 403 );
        }

        $doc_id = absint( $_GET['doc_id'] ?? 0 );
        $nonce  = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
        $mode   = sanitize_key( $_GET['mode'] ?? 'inline' );

        if ( ! $doc_id || ! wp_verify_nonce( $nonce, 'aura_veh_doc_' . $doc_id ) ) {
            wp_die( esc_html__( 'Enlace expirado o inválido.', 'aura-suite' ), 403 );
        }

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $doc_id ) );
        if ( ! $row ) {
            wp_die( esc_html__( 'Documento no encontrado.', 'aura-suite' ), 404 );
        }

        if ( class_exists( 'Aura_Vehicle_Manager' ) && ! Aura_Vehicle_Manager::user_can_access_vehicle( (int) $row->vehicle_id ) ) {
            wp_die( esc_html__( 'No tienes acceso a este comprobante.', 'aura-suite' ), 403 );
        }

        $bytes = self::read_document_bytes( $row );
        if ( false === $bytes ) {
            wp_die( esc_html__( 'No se pudo obtener el archivo desde su almacenamiento origen.', 'aura-suite' ), 404 );
        }

        $mime     = (string) ( $row->mime_type ?: 'application/octet-stream' );
        $filename = sanitize_file_name( (string) ( $row->original_filename ?: ( 'documento-' . $doc_id ) ) );
        $can_inline = ( 0 === strpos( $mime, 'image/' ) || 'application/pdf' === $mime || 'text/plain' === $mime );
        $disp       = ( 'download' === $mode || ! $can_inline ) ? 'attachment' : 'inline';

        if ( ob_get_level() ) {
            ob_end_clean();
        }
        nocache_headers();
        header( 'Content-Type: ' . $mime );
        header( 'Content-Length: ' . strlen( $bytes ) );
        header( 'Content-Disposition: ' . $disp . '; filename="' . $filename . '"' );
        echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }

    /**
     * Formatea e hidrata un registro de documento para REST/UI.
     */
    private static function format_row( object $row ): object {
        $cats     = self::get_categories();
        $doc_id   = (int) $row->id;
        $mime     = (string) ( $row->mime_type ?? '' );
        $is_image = ( 0 === strpos( $mime, 'image/' ) );
        $is_pdf   = ( 'application/pdf' === $mime );
        $nonce    = wp_create_nonce( 'aura_veh_doc_' . $doc_id );

        $base_proxy = admin_url( 'admin-ajax.php?action=aura_veh_doc_file&doc_id=' . $doc_id . '&_wpnonce=' . $nonce );

        $row->id              = $doc_id;
        $row->vehicle_id      = (int) $row->vehicle_id;
        $row->trip_id         = $row->trip_id ? (int) $row->trip_id : null;
        $row->amount          = ( null !== $row->amount && '' !== $row->amount ) ? (float) $row->amount : null;
        $row->file_size       = (int) $row->file_size;
        $row->file_size_human = size_format( $row->file_size );
        $row->category_label  = $cats[ $row->category ] ?? $row->category;
        $row->is_image        = $is_image;
        $row->is_pdf          = $is_pdf;
        $row->storage_label   = ( 'google_drive' === $row->storage_driver )
            ? __( 'Google Drive', 'aura-suite' )
            : __( 'Local protegido', 'aura-suite' );
        $row->preview_url     = $base_proxy . '&mode=inline';
        $row->download_url    = $base_proxy . '&mode=download';

        $u = ! empty( $row->uploaded_by ) ? get_user_by( 'id', (int) $row->uploaded_by ) : null;
        $row->uploaded_by_name = $u ? $u->display_name : '—';

        if ( ! empty( $row->trip_id ) && ! empty( $row->trip_departure ) ) {
            $row->trip_summary = sprintf(
                '#%d (%s · %s)',
                $row->trip_id,
                mysql2date( 'd/m/Y', $row->trip_departure ),
                (string) ( $row->trip_destination ?: $row->trip_type ?: '' )
            );
        } else {
            $row->trip_summary = '';
        }

        return $row;
    }
}
