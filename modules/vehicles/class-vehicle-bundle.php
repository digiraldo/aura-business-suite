<?php
/**
 * Aura Vehicle Bundle Provider — Fase 2 de Migración Modular
 * Conecta el módulo de Vehículos y Flota al orquestador Aura_Portable_Bundle (.ZIP).
 *
 * Exporta, inspecciona y restaura de forma íntegra:
 * - Las 5 tablas SQL del módulo (vehículos, áreas asignadas, salidas, catálogos, auditoría)
 * - Ajustes del módulo (wp_options `aura_vehicles_*`)
 * - Fotos principales (Media Library) y galerías legacy (`uploads/aura/vehicles/{id}/`)
 * - Remapeo completo de IDs de vehículos, áreas, usuarios de WordPress y contactos
 *
 * @package    Aura_Business_Suite
 * @subpackage Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Aura_Vehicle_Bundle {

    const PROVIDER_ID = 'vehicles';

    /** Claves permitidas de configuración del módulo */
    private static $option_keys = array(
        'aura_vehicles_module_name',
        'aura_vehicles_rate_per_km',
        'aura_vehicles_km_before_maintenance',
        'aura_vehicles_block_with_pending_maint',
        'aura_vehicles_audit_retention_days',
        'aura_vehicles_alert_emails',
        'aura_vehicles_fin_integration_enabled',
        'aura_vehicles_fin_income_category_id',
        'aura_vehicles_fin_expense_category_id',
        'aura_vehicles_fin_sync_trip_expenses',
        'aura_vehicles_use_google_drive',
        'aura_vehicles_drive_folder_name',
        'aura_vehicles_admin_bypass_restricted',
        'aura_vehicles_maint_gap_default_mode',
        'aura_vehicles_maint_gap_default_label',
    );

    /**
     * Registra el hook del provider ante Aura_Portable_Bundle.
     */
    public static function init(): void {
        add_filter( 'aura_portable_bundle_providers', array( __CLASS__, 'register_provider' ) );
    }

    /**
     * Registra la definición del proveedor modular de Vehículos.
     *
     * @param  array $providers
     * @return array
     */
    public static function register_provider( array $providers ): array {
        $providers[ self::PROVIDER_ID ] = array(
            'id'               => self::PROVIDER_ID,
            'label'            => __( 'Vehículos y Flota', 'aura-suite' ),
            'description'      => __( 'Flota completa, QR, historial de salidas/mantenimientos, áreas asignadas, catálogos, bitácora, ajustes, fotos y expediente digital (Drive/Local).', 'aura-suite' ),
            'icon'             => '🚗',
            'required_cap'     => 'aura_vehicles_settings',
            'dependencies'     => array( 'areas', 'users' ),
            'export_callback'  => array( __CLASS__, 'export' ),
            'inspect_callback' => array( __CLASS__, 'inspect' ),
            'import_callback'  => array( __CLASS__, 'import' ),
        );

        return $providers;
    }

    /**
     * Exporta toda la data y archivos físicos del módulo de Vehículos dentro del ZIP.
     *
     * @param  ZipArchive $zip
     * @param  array      $context
     * @return array
     */
    public static function export( ZipArchive $zip, array $context = array() ): array {
        global $wpdb;

        $t_vehicles = $wpdb->prefix . 'aura_vehicles';
        $t_var      = $wpdb->prefix . 'aura_vehicle_area';
        $t_vusers   = $wpdb->prefix . 'aura_vehicle_users';
        $t_trips    = $wpdb->prefix . 'aura_vehicle_trips';
        $t_cats     = $wpdb->prefix . 'aura_vehicle_catalogs';
        $t_audit    = $wpdb->prefix . 'aura_vehicle_audit';
        $t_docs     = $wpdb->prefix . 'aura_vehicle_documents';
        $t_areas    = $wpdb->prefix . 'aura_areas';
        $t_contacts = $wpdb->prefix . 'aura_contacts';

        $upload_dir  = wp_upload_dir();
        $media_count = 0;

        // Cache de logins por user_id
        $login_cache = array();
        $resolve_login = function ( int $uid ) use ( &$login_cache ): string {
            if ( $uid <= 0 ) {
                return '';
            }
            if ( ! array_key_exists( $uid, $login_cache ) ) {
                $u = get_user_by( 'id', $uid );
                $login_cache[ $uid ] = $u ? $u->user_login : '';
            }
            return $login_cache[ $uid ];
        };

        // 1. Vehículos + fotos principales + galerías legacy
        $vehicles = array();
        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_vehicles}'" ) === $t_vehicles ) {
            $rows = $wpdb->get_results( "SELECT * FROM `{$t_vehicles}` ORDER BY id ASC", ARRAY_A ) ?: array();
            foreach ( $rows as $row ) {
                $vid        = (int) $row['id'];
                $safe_plate = sanitize_title( $row['plate'] ?: ( 'veh-' . $vid ) );

                // Foto principal (Media Library)
                $primary_rel = '';
                $photo_id    = (int) ( $row['photo'] ?? 0 );
                if ( $photo_id > 0 ) {
                    $src = get_attached_file( $photo_id );
                    if ( $src && file_exists( $src ) ) {
                        $ext      = strtolower( pathinfo( $src, PATHINFO_EXTENSION ) ) ?: 'jpg';
                        $zip_path = "media/modules/vehicles/primary/veh_{$vid}_{$safe_plate}.{$ext}";
                        if ( $zip->addFile( $src, $zip_path ) ) {
                            $primary_rel = $zip_path;
                            $media_count++;
                        }
                    }
                }
                $row['primary_media_path'] = $primary_rel;

                // Galería legacy (uploads/aura/vehicles/{id}/)
                $gallery_paths = array();
                $legacy_list   = ! empty( $row['photos'] ) ? json_decode( (string) $row['photos'], true ) : array();
                if ( is_array( $legacy_list ) && ! empty( $legacy_list ) ) {
                    $veh_dir = trailingslashit( $upload_dir['basedir'] ) . 'aura/vehicles/' . $vid . '/';
                    foreach ( $legacy_list as $fname ) {
                        $base = basename( (string) $fname );
                        $src  = $veh_dir . $base;
                        if ( $base && file_exists( $src ) ) {
                            $zip_path = "media/modules/vehicles/gallery/veh_{$vid}/{$base}";
                            if ( $zip->addFile( $src, $zip_path ) ) {
                                $gallery_paths[] = array(
                                    'filename' => $base,
                                    'zip_path' => $zip_path,
                                );
                                $media_count++;
                            }
                        }
                    }
                }
                $row['gallery_media_paths'] = $gallery_paths;
                $row['owner_user_login']    = $resolve_login( (int) ( $row['owner_user_id'] ?? 0 ) );

                $vehicles[] = $row;
            }
        }

        // 2. Relación vehículos <-> áreas
        $vehicle_areas = array();
        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_var}'" ) === $t_var ) {
            $has_areas = ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_areas}'" ) === $t_areas );
            $sql       = $has_areas
                ? "SELECT va.*, a.slug AS area_slug, a.name AS area_name FROM `{$t_var}` va LEFT JOIN `{$t_areas}` a ON a.id = va.area_id ORDER BY va.vehicle_id ASC, va.area_id ASC"
                : "SELECT va.*, '' AS area_slug, '' AS area_name FROM `{$t_var}` va ORDER BY va.vehicle_id ASC, va.area_id ASC";
            $rows = $wpdb->get_results( $sql, ARRAY_A ) ?: array();
            foreach ( $rows as $r ) {
                $r['assigned_by_login'] = $resolve_login( (int) ( $r['assigned_by'] ?? 0 ) );
                $vehicle_areas[]        = $r;
            }
        }

        // 2b. Relación vehículos <-> usuarios autorizados (ACL)
        $vehicle_users = array();
        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_vusers}'" ) === $t_vusers ) {
            $rows = $wpdb->get_results( "SELECT * FROM `{$t_vusers}` ORDER BY vehicle_id ASC, user_id ASC", ARRAY_A ) ?: array();
            foreach ( $rows as $r ) {
                $r['user_login']       = $resolve_login( (int) ( $r['user_id'] ?? 0 ) );
                $r['granted_by_login'] = $resolve_login( (int) ( $r['granted_by'] ?? 0 ) );
                $vehicle_users[]       = $r;
            }
        }

        // 3. Salidas / Trips
        $trips = array();
        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_trips}'" ) === $t_trips ) {
            $has_areas    = ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_areas}'" ) === $t_areas );
            $has_contacts = ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_contacts}'" ) === $t_contacts );

            $select = 't.*';
            $joins  = '';
            if ( $has_areas ) {
                $select .= ', a.slug AS area_slug, a.name AS area_name';
                $joins  .= " LEFT JOIN `{$t_areas}` a ON a.id = t.area_id";
            }
            if ( $has_contacts ) {
                $select .= ", c.email_primary AS contact_email, COALESCE(NULLIF(TRIM(CONCAT(COALESCE(c.first_name,''), ' ', COALESCE(c.last_name,''))), ''), c.organization) AS contact_name";
                $joins  .= " LEFT JOIN `{$t_contacts}` c ON c.id = t.contact_id";
            }

            $rows = $wpdb->get_results( "SELECT {$select} FROM `{$t_trips}` t {$joins} ORDER BY t.id ASC", ARRAY_A ) ?: array();
            foreach ( $rows as $r ) {
                $r['assigned_to_login'] = $resolve_login( (int) ( $r['assigned_to'] ?? 0 ) );
                $r['created_by_login']  = $resolve_login( (int) ( $r['created_by'] ?? 0 ) );
                $trips[]                = $r;
            }
        }

        // 4. Catálogos de salidas
        $catalogs = array();
        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_cats}'" ) === $t_cats ) {
            $catalogs = $wpdb->get_results( "SELECT * FROM `{$t_cats}` ORDER BY type ASC, sort_order ASC, id ASC", ARRAY_A ) ?: array();
        }

        // 5. Bitácora de auditoría
        $audit = array();
        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_audit}'" ) === $t_audit ) {
            $rows = $wpdb->get_results( "SELECT * FROM `{$t_audit}` ORDER BY id ASC", ARRAY_A ) ?: array();
            foreach ( $rows as $r ) {
                $r['user_login'] = $resolve_login( (int) ( $r['user_id'] ?? 0 ) );
                $audit[]         = $r;
            }
        }

        // 5b. Expediente digital / Comprobantes (descarga desde Drive o disco local para que el .ZIP sea autónomo)
        $documents = array();
        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_docs}'" ) === $t_docs ) {
            $rows = $wpdb->get_results( "SELECT * FROM `{$t_docs}` ORDER BY id ASC", ARRAY_A ) ?: array();
            foreach ( $rows as $r ) {
                $doc_id = (int) $r['id'];
                $r['uploaded_by_login'] = $resolve_login( (int) ( $r['uploaded_by'] ?? 0 ) );
                $r['document_zip_path'] = '';

                if ( class_exists( 'Aura_Vehicle_Document_Manager' ) ) {
                    $bytes = Aura_Vehicle_Document_Manager::read_document_bytes( $r );
                    if ( false !== $bytes && '' !== $bytes ) {
                        $safe_orig = sanitize_file_name( (string) ( $r['original_filename'] ?: ( 'doc-' . $doc_id ) ) );
                        $zip_path  = "media/modules/vehicles/documents/doc_{$doc_id}_{$safe_orig}";
                        if ( $zip->addFromString( $zip_path, $bytes ) ) {
                            $r['document_zip_path'] = $zip_path;
                            $media_count++;
                        }
                    }
                }
                $documents[] = $r;
            }
        }

        // 6. Opciones de configuración
        $settings = array();
        foreach ( self::$option_keys as $opt_key ) {
            $val = get_option( $opt_key, '__AURA_NOT_SET__' );
            if ( '__AURA_NOT_SET__' !== $val ) {
                $settings[ $opt_key ] = $val;
            }
        }

        $summary_counts = array(
            'vehicles'      => array( 'label' => __( 'Vehículos', 'aura-suite' ),    'count' => count( $vehicles ) ),
            'vehicle_users' => array( 'label' => __( 'Usuarios ACL', 'aura-suite' ), 'count' => count( $vehicle_users ) ),
            'trips'         => array( 'label' => __( 'Salidas', 'aura-suite' ),      'count' => count( $trips ) ),
            'documents'     => array( 'label' => __( 'Comprobantes', 'aura-suite' ), 'count' => count( $documents ) ),
            'catalogs'      => array( 'label' => __( 'Catálogos', 'aura-suite' ),    'count' => count( $catalogs ) ),
            'audit'         => array( 'label' => __( 'Auditoría', 'aura-suite' ),    'count' => count( $audit ) ),
        );

        return array(
            'media_count'    => $media_count,
            'summary_counts' => $summary_counts,
            'data'           => array(
                'meta'          => array(
                    'label'      => __( 'Vehículos y Flota', 'aura-suite' ),
                    'db_version' => Aura_Vehicle_Setup::DB_VERSION,
                ),
                'vehicles'      => $vehicles,
                'vehicle_areas' => $vehicle_areas,
                'vehicle_users' => $vehicle_users,
                'trips'         => $trips,
                'documents'     => $documents,
                'catalogs'      => $catalogs,
                'audit'         => $audit,
                'settings'      => $settings,
            ),
        );
    }

    /**
     * Inspecciona los datos del módulo dentro del paquete ZIP antes de importar.
     *
     * @param  array  $payload
     * @param  string $extract_dir
     * @return array
     */
    public static function inspect( array $payload, string $extract_dir ): array {
        $veh_cnt   = count( $payload['vehicles'] ?? array() );
        $vu_cnt    = count( $payload['vehicle_users'] ?? array() );
        $trip_cnt  = count( $payload['trips'] ?? array() );
        $doc_cnt   = count( $payload['documents'] ?? array() );
        $cat_cnt   = count( $payload['catalogs'] ?? array() );
        $audit_cnt = count( $payload['audit'] ?? array() );
        $photo_cnt = 0;

        foreach ( ( $payload['vehicles'] ?? array() ) as $v ) {
            if ( ! empty( $v['primary_media_path'] ) && file_exists( $extract_dir . '/' . ltrim( $v['primary_media_path'], '/\\' ) ) ) {
                $photo_cnt++;
            }
            if ( ! empty( $v['gallery_media_paths'] ) && is_array( $v['gallery_media_paths'] ) ) {
                $photo_cnt += count( $v['gallery_media_paths'] );
            }
        }
        foreach ( ( $payload['documents'] ?? array() ) as $doc ) {
            if ( ! empty( $doc['document_zip_path'] ) && file_exists( $extract_dir . '/' . ltrim( $doc['document_zip_path'], '/\\' ) ) ) {
                $photo_cnt++;
            }
        }

        return array(
            'vehicles'      => array( 'label' => __( 'Vehículos', 'aura-suite' ),      'count' => $veh_cnt ),
            'vehicle_users' => array( 'label' => __( 'Usuarios ACL', 'aura-suite' ),   'count' => $vu_cnt ),
            'trips'         => array( 'label' => __( 'Salidas', 'aura-suite' ),        'count' => $trip_cnt ),
            'documents' => array( 'label' => __( 'Comprobantes', 'aura-suite' ),   'count' => $doc_cnt ),
            'catalogs'  => array( 'label' => __( 'Catálogos', 'aura-suite' ),      'count' => $cat_cnt ),
            'audit'     => array( 'label' => __( 'Auditoría', 'aura-suite' ),      'count' => $audit_cnt ),
            'photos'    => array( 'label' => __( 'Archivos/Fotos', 'aura-suite' ), 'count' => $photo_cnt ),
        );
    }

    /**
     * Importa/restaura el módulo de Vehículos con remapeo de IDs e imágenes reales.
     *
     * @param  array  $payload
     * @param  string $extract_dir
     * @param  array  $id_map
     * @param  string $mode        'merge' | 'replace'
     * @return array
     */
    public static function import( array $payload, string $extract_dir, array $id_map, string $mode = 'merge' ): array {
        global $wpdb;

        if ( class_exists( 'Aura_Vehicle_Setup' ) ) {
            Aura_Vehicle_Setup::create_tables();
        }
        if ( class_exists( 'Aura_Vehicle_Trip_Manager' ) ) {
            Aura_Vehicle_Trip_Manager::maybe_add_contact_id_column();
        }

        $t_vehicles = $wpdb->prefix . 'aura_vehicles';
        $t_var      = $wpdb->prefix . 'aura_vehicle_area';
        $t_vusers   = $wpdb->prefix . 'aura_vehicle_users';
        $t_trips    = $wpdb->prefix . 'aura_vehicle_trips';
        $t_cats     = $wpdb->prefix . 'aura_vehicle_catalogs';
        $t_audit    = $wpdb->prefix . 'aura_vehicle_audit';
        $t_docs     = $wpdb->prefix . 'aura_vehicle_documents';
        $t_areas    = $wpdb->prefix . 'aura_areas';
        $t_contacts = $wpdb->prefix . 'aura_contacts';

        $stats = array(
            'label'                => __( 'Vehículos y Flota', 'aura-suite' ),
            'vehicles_created'     => 0,
            'vehicles_updated'     => 0,
            'vehicle_users_synced' => 0,
            'trips_imported'       => 0,
            'documents_imported'   => 0,
            'catalogs_synced'      => 0,
            'audit_imported'       => 0,
            'images'               => 0,
        );

        // Si el modo es 'replace', vaciar primero las tablas de Vehículos en orden seguro
        if ( 'replace' === $mode ) {
            $wpdb->query( "DELETE FROM `{$t_docs}`" );
            $wpdb->query( "DELETE FROM `{$t_audit}`" );
            $wpdb->query( "DELETE FROM `{$t_trips}`" );
            if ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_vusers}'" ) === $t_vusers ) {
                $wpdb->query( "DELETE FROM `{$t_vusers}`" );
            }
            $wpdb->query( "DELETE FROM `{$t_var}`" );
            $wpdb->query( "DELETE FROM `{$t_cats}`" );
            $wpdb->query( "DELETE FROM `{$t_vehicles}`" );
        }

        $resolve_user = function ( string $login, int $old_id, int $fallback = 0 ) use ( $id_map ): int {
            if ( $login && isset( $id_map['users_by_login'][ $login ] ) ) {
                return (int) $id_map['users_by_login'][ $login ];
            }
            if ( $login ) {
                $u = get_user_by( 'login', $login );
                if ( $u ) {
                    return (int) $u->ID;
                }
            }
            if ( $old_id > 0 && isset( $id_map['users_old_to_new'][ $old_id ] ) ) {
                return (int) $id_map['users_old_to_new'][ $old_id ];
            }
            if ( $old_id > 0 && get_user_by( 'id', $old_id ) ) {
                return $old_id;
            }
            return $fallback;
        };

        $resolve_area = function ( int $old_aid, string $slug, string $name = '' ) use ( $id_map, $wpdb, $t_areas ): ?int {
            if ( $old_aid > 0 && isset( $id_map['areas_old_to_new'][ $old_aid ] ) ) {
                return (int) $id_map['areas_old_to_new'][ $old_aid ];
            }
            if ( $slug && isset( $id_map['areas_by_slug'][ $slug ] ) ) {
                return (int) $id_map['areas_by_slug'][ $slug ];
            }
            if ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_areas}'" ) === $t_areas ) {
                if ( $slug ) {
                    $found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t_areas}` WHERE slug = %s LIMIT 1", $slug ) );
                    if ( $found > 0 ) {
                        return $found;
                    }
                }
                if ( $name ) {
                    $found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t_areas}` WHERE name = %s LIMIT 1", $name ) );
                    if ( $found > 0 ) {
                        return $found;
                    }
                }
            }
            return null;
        };

        $has_contacts_tbl = ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_contacts}'" ) === $t_contacts );
        $resolve_contact  = function ( string $email, string $name ) use ( $wpdb, $t_contacts, $has_contacts_tbl ): ?int {
            if ( ! $has_contacts_tbl ) {
                return null;
            }
            if ( $email ) {
                $cid = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM `{$t_contacts}` WHERE email_primary = %s OR email_secondary = %s LIMIT 1",
                    $email,
                    $email
                ) );
                if ( $cid > 0 ) {
                    return $cid;
                }
            }
            if ( $name ) {
                $cid = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM `{$t_contacts}` WHERE TRIM(CONCAT(COALESCE(first_name,''), ' ', COALESCE(last_name,''))) = %s OR organization = %s LIMIT 1",
                    $name,
                    $name
                ) );
                if ( $cid > 0 ) {
                    return $cid;
                }
            }
            return null;
        };

        $upload_dir          = wp_upload_dir();
        $vehicle_old_to_new  = array();
        $trip_old_to_new     = array();
        $current_uid         = get_current_user_id() ?: 1;

        // 1. Restaurar vehículos y sus imágenes
        foreach ( ( $payload['vehicles'] ?? array() ) as $v_row ) {
            $old_vid = (int) ( $v_row['id'] ?? 0 );
            $plate   = strtoupper( sanitize_text_field( $v_row['plate'] ?? '' ) );
            if ( empty( $plate ) ) {
                continue;
            }

            // Buscar existente en merge por placa o qr_token
            $existing_vid = 0;
            if ( 'merge' === $mode ) {
                $existing_vid = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM `{$t_vehicles}` WHERE plate = %s LIMIT 1",
                    $plate
                ) );
                if ( ! $existing_vid && ! empty( $v_row['qr_token'] ) ) {
                    $existing_vid = (int) $wpdb->get_var( $wpdb->prepare(
                        "SELECT id FROM `{$t_vehicles}` WHERE qr_token = %s LIMIT 1",
                        sanitize_text_field( $v_row['qr_token'] )
                    ) );
                }
            }

            // Restaurar foto principal en Media Library si viene en el ZIP
            $new_photo_id = null;
            if ( ! empty( $v_row['primary_media_path'] ) ) {
                $label_photo  = trim( ( $v_row['brand'] ?? '' ) . ' ' . ( $v_row['model'] ?? '' ) . ' (' . $plate . ')' );
                $attach_id    = Aura_Portable_Bundle::import_media_attachment( $v_row['primary_media_path'], $extract_dir, $label_photo );
                if ( $attach_id > 0 ) {
                    $new_photo_id = $attach_id;
                    $stats['images']++;
                }
            }

            $ownership_scope = sanitize_key( (string) ( $v_row['ownership_scope'] ?? 'company' ) );
            $ownership_scope = in_array( $ownership_scope, array( 'company', 'area', 'personal' ), true ) ? $ownership_scope : 'company';
            $visibility_mode = sanitize_key( (string) ( $v_row['visibility_mode'] ?? 'inherit' ) );
            $visibility_mode = in_array( $visibility_mode, array( 'inherit', 'selected_only' ), true ) ? $visibility_mode : 'inherit';
            if ( 'personal' === $ownership_scope ) {
                $visibility_mode = 'selected_only';
            }
            $raw_owner_id    = (int) ( $v_row['owner_user_id'] ?? 0 );
            $raw_owner_login = (string) ( $v_row['owner_user_login'] ?? '' );
            $mapped_owner    = ( $raw_owner_id > 0 || '' !== $raw_owner_login ) ? $resolve_user( $raw_owner_login, $raw_owner_id, 0 ) : 0;

            $veh_data = array(
                'plate'                  => $plate,
                'brand'                  => sanitize_text_field( $v_row['brand'] ?? '' ),
                'model'                  => sanitize_text_field( $v_row['model'] ?? '' ),
                'year'                   => ! empty( $v_row['year'] ) ? (int) $v_row['year'] : null,
                'color'                  => isset( $v_row['color'] ) && '' !== $v_row['color'] ? sanitize_text_field( $v_row['color'] ) : null,
                'type'                   => sanitize_key( $v_row['type'] ?? 'sedan' ) ?: 'sedan',
                'vin'                    => isset( $v_row['vin'] ) && '' !== $v_row['vin'] ? sanitize_text_field( $v_row['vin'] ) : null,
                'status'                 => sanitize_key( $v_row['status'] ?? 'available' ) ?: 'available',
                'mileage'                => max( 0, (int) ( $v_row['mileage'] ?? 0 ) ),
                'rate_per_km'            => max( 0, (float) ( $v_row['rate_per_km'] ?? 0 ) ),
                'fuel_type'              => sanitize_key( $v_row['fuel_type'] ?? 'gasoline' ) ?: 'gasoline',
                'transmission'           => sanitize_key( $v_row['transmission'] ?? 'manual' ) ?: 'manual',
                'notes'                  => isset( $v_row['notes'] ) ? sanitize_textarea_field( $v_row['notes'] ) : null,
                'qr_token'               => ! empty( $v_row['qr_token'] ) ? sanitize_text_field( $v_row['qr_token'] ) : null,
                'qr_generated_at'        => ! empty( $v_row['qr_generated_at'] ) ? sanitize_text_field( $v_row['qr_generated_at'] ) : null,
                'next_maintenance_km'    => ! empty( $v_row['next_maintenance_km'] ) ? (int) $v_row['next_maintenance_km'] : null,
                'maintenance_alert_sent' => (int) ( $v_row['maintenance_alert_sent'] ?? 0 ),
                'unavailable_info'       => $v_row['unavailable_info'] ?? null,
                'transfer_history'       => $v_row['transfer_history'] ?? null,
                'ownership_scope'        => $ownership_scope,
                'owner_user_id'          => $mapped_owner > 0 ? $mapped_owner : null,
                'visibility_mode'        => $visibility_mode,
                'active'                 => isset( $v_row['active'] ) ? (int) $v_row['active'] : 1,
                'updated_at'             => ! empty( $v_row['updated_at'] ) ? sanitize_text_field( $v_row['updated_at'] ) : current_time( 'mysql' ),
            );

            if ( $new_photo_id ) {
                $veh_data['photo'] = $new_photo_id;
            }

            if ( $existing_vid > 0 ) {
                $wpdb->update( $t_vehicles, $veh_data, array( 'id' => $existing_vid ) );
                $new_vid = $existing_vid;
                $stats['vehicles_updated']++;
            } else {
                $veh_data['created_at'] = ! empty( $v_row['created_at'] ) ? sanitize_text_field( $v_row['created_at'] ) : current_time( 'mysql' );
                // Evitar colisión de unique qr_token si hubiera duplicado en BD
                if ( ! empty( $veh_data['qr_token'] ) ) {
                    $qr_conflict = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t_vehicles}` WHERE qr_token = %s LIMIT 1", $veh_data['qr_token'] ) );
                    if ( $qr_conflict > 0 ) {
                        $veh_data['qr_token'] = null;
                    }
                }
                $wpdb->insert( $t_vehicles, $veh_data );
                $new_vid = (int) $wpdb->insert_id;
                if ( $new_vid > 0 ) {
                    $stats['vehicles_created']++;
                }
            }

            if ( $new_vid > 0 ) {
                if ( $old_vid > 0 ) {
                    $vehicle_old_to_new[ $old_vid ] = $new_vid;
                }

                // Restaurar fotos de galería legacy en uploads/aura/vehicles/{new_vid}/
                if ( ! empty( $v_row['gallery_media_paths'] ) && is_array( $v_row['gallery_media_paths'] ) ) {
                    $veh_dir = trailingslashit( $upload_dir['basedir'] ) . 'aura/vehicles/' . $new_vid;
                    wp_mkdir_p( $veh_dir );
                    $htaccess = $veh_dir . '/.htaccess';
                    if ( ! file_exists( $htaccess ) ) {
                        @file_put_contents( $htaccess, "Options -Indexes\n<FilesMatch \"\\.php$\">\nDeny from all\n</FilesMatch>\n" );
                    }
                    $restored_gallery = array();
                    foreach ( $v_row['gallery_media_paths'] as $g_item ) {
                        $src = $extract_dir . '/' . ltrim( $g_item['zip_path'] ?? '', '/\\' );
                        $fn  = basename( (string) ( $g_item['filename'] ?? '' ) );
                        if ( $fn && file_exists( $src ) && @copy( $src, $veh_dir . '/' . $fn ) ) {
                            $restored_gallery[] = $fn;
                            $stats['images']++;
                        }
                    }
                    if ( ! empty( $restored_gallery ) ) {
                        $wpdb->update(
                            $t_vehicles,
                            array( 'photos' => wp_json_encode( $restored_gallery, JSON_UNESCAPED_UNICODE ) ),
                            array( 'id' => $new_vid )
                        );
                    }
                }
            }
        }

        // 2. Restaurar relación vehículos <-> áreas
        foreach ( ( $payload['vehicle_areas'] ?? array() ) as $va ) {
            $old_vid = (int) ( $va['vehicle_id'] ?? 0 );
            $new_vid = $vehicle_old_to_new[ $old_vid ] ?? 0;
            $new_aid = $resolve_area(
                (int) ( $va['area_id'] ?? 0 ),
                sanitize_title( $va['area_slug'] ?? '' ),
                sanitize_text_field( $va['area_name'] ?? '' )
            );
            if ( ! $new_vid || ! $new_aid ) {
                continue;
            }
            $assigned_by = $resolve_user( (string) ( $va['assigned_by_login'] ?? '' ), (int) ( $va['assigned_by'] ?? 0 ), $current_uid );
            $exists_rel  = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM `{$t_var}` WHERE vehicle_id = %d AND area_id = %d",
                $new_vid,
                $new_aid
            ) );
            if ( ! $exists_rel ) {
                $wpdb->insert( $t_var, array(
                    'vehicle_id'  => $new_vid,
                    'area_id'     => $new_aid,
                    'assigned_at' => ! empty( $va['assigned_at'] ) ? sanitize_text_field( $va['assigned_at'] ) : current_time( 'mysql' ),
                    'assigned_by' => $assigned_by ?: null,
                ) );
            }
        }

        // 2b. Restaurar relación vehículos <-> usuarios autorizados (ACL)
        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$t_vusers}'" ) === $t_vusers ) {
            foreach ( ( $payload['vehicle_users'] ?? array() ) as $vu ) {
                $old_vid = (int) ( $vu['vehicle_id'] ?? 0 );
                $new_vid = $vehicle_old_to_new[ $old_vid ] ?? 0;
                $new_uid = $resolve_user( (string) ( $vu['user_login'] ?? '' ), (int) ( $vu['user_id'] ?? 0 ), 0 );
                if ( ! $new_vid || ! $new_uid ) {
                    continue;
                }
                $granted_by   = $resolve_user( (string) ( $vu['granted_by_login'] ?? '' ), (int) ( $vu['granted_by'] ?? 0 ), $current_uid );
                $access_level = sanitize_key( (string) ( $vu['access_level'] ?? 'operator' ) );
                if ( ! in_array( $access_level, array( 'viewer', 'operator', 'manager' ), true ) ) {
                    $access_level = 'operator';
                }

                $exists_vu = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(*) FROM `{$t_vusers}` WHERE vehicle_id = %d AND user_id = %d",
                    $new_vid,
                    $new_uid
                ) );

                if ( $exists_vu ) {
                    $wpdb->update(
                        $t_vusers,
                        array( 'access_level' => $access_level ),
                        array( 'vehicle_id' => $new_vid, 'user_id' => $new_uid )
                    );
                } else {
                    $wpdb->insert( $t_vusers, array(
                        'vehicle_id'   => $new_vid,
                        'user_id'      => $new_uid,
                        'access_level' => $access_level,
                        'granted_at'   => ! empty( $vu['granted_at'] ) ? sanitize_text_field( $vu['granted_at'] ) : current_time( 'mysql' ),
                        'granted_by'   => $granted_by ?: null,
                    ) );
                }
                $stats['vehicle_users_synced']++;
            }
        }

        // 3. Restaurar catálogos
        foreach ( ( $payload['catalogs'] ?? array() ) as $cat ) {
            $ctype = sanitize_key( $cat['type'] ?? '' );
            $cname = sanitize_text_field( $cat['name'] ?? '' );
            if ( empty( $ctype ) || empty( $cname ) ) {
                continue;
            }
            $ex_cat = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM `{$t_cats}` WHERE type = %s AND name = %s LIMIT 1",
                $ctype,
                $cname
            ) );
            $cat_data = array(
                'type'       => $ctype,
                'name'       => $cname,
                'is_system'  => (int) ( $cat['is_system'] ?? 0 ),
                'sort_order' => (int) ( $cat['sort_order'] ?? 0 ),
                'active'     => isset( $cat['active'] ) ? (int) $cat['active'] : 1,
            );
            if ( $ex_cat > 0 ) {
                $wpdb->update( $t_cats, $cat_data, array( 'id' => $ex_cat ) );
            } else {
                $cat_data['created_at'] = ! empty( $cat['created_at'] ) ? sanitize_text_field( $cat['created_at'] ) : current_time( 'mysql' );
                $wpdb->insert( $t_cats, $cat_data );
            }
            $stats['catalogs_synced']++;
        }

        // 4. Restaurar salidas / trips
        foreach ( ( $payload['trips'] ?? array() ) as $tr ) {
            $old_tid = (int) ( $tr['id'] ?? 0 );
            $old_vid = (int) ( $tr['vehicle_id'] ?? 0 );
            $new_vid = $vehicle_old_to_new[ $old_vid ] ?? 0;
            if ( ! $new_vid ) {
                continue;
            }

            $new_aid = ! empty( $tr['area_id'] ) || ! empty( $tr['area_slug'] )
                ? $resolve_area( (int) ( $tr['area_id'] ?? 0 ), sanitize_title( $tr['area_slug'] ?? '' ), sanitize_text_field( $tr['area_name'] ?? '' ) )
                : null;
            $new_contact_id = $resolve_contact(
                sanitize_email( $tr['contact_email'] ?? '' ),
                sanitize_text_field( $tr['contact_name'] ?? '' )
            );

            $assigned_to = $resolve_user( (string) ( $tr['assigned_to_login'] ?? '' ), (int) ( $tr['assigned_to'] ?? 0 ), 0 );
            $created_by  = $resolve_user( (string) ( $tr['created_by_login'] ?? '' ), (int) ( $tr['created_by'] ?? 0 ), $current_uid );

            $dep_dt    = sanitize_text_field( $tr['departure_datetime'] ?? '' );
            $trip_type = sanitize_key( $tr['trip_type'] ?? 'errand' ) ?: 'errand';
            $t_status  = sanitize_key( $tr['status'] ?? 'active' ) ?: 'active';

            if ( 'merge' === $mode && $dep_dt ) {
                $dup_tid = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM `{$t_trips}` WHERE vehicle_id = %d AND departure_datetime = %s AND trip_type = %s AND deleted = 0 LIMIT 1",
                    $new_vid,
                    $dep_dt,
                    $trip_type
                ) );
                if ( $dup_tid > 0 ) {
                    if ( $old_tid > 0 ) {
                        $trip_old_to_new[ $old_tid ] = $dup_tid;
                    }
                    continue;
                }
            }

            $trip_row = array(
                'vehicle_id'             => $new_vid,
                'area_id'                => $new_aid,
                'contact_id'             => $new_contact_id,
                'trip_type'              => $trip_type,
                'status'                 => $t_status,
                'client_name'            => $tr['client_name'] ?? null,
                'client_phone'           => $tr['client_phone'] ?? null,
                'client_email'           => $tr['client_email'] ?? null,
                'client_document'        => $tr['client_document'] ?? null,
                'rate_per_km'            => isset( $tr['rate_per_km'] ) ? (float) $tr['rate_per_km'] : null,
                'responsible_name'       => $tr['responsible_name'] ?? null,
                'destination'            => $tr['destination'] ?? null,
                'purpose'                => $tr['purpose'] ?? null,
                'trip_description'       => $tr['trip_description'] ?? null,
                'maint_subtype'          => $tr['maint_subtype'] ?? null,
                'maint_priority'         => $tr['maint_priority'] ?? null,
                'maint_description'      => $tr['maint_description'] ?? null,
                'maint_provider'         => $tr['maint_provider'] ?? null,
                'maint_contact'          => $tr['maint_contact'] ?? null,
                'maint_estimated_cost'   => isset( $tr['maint_estimated_cost'] ) ? (float) $tr['maint_estimated_cost'] : null,
                'maint_actual_cost'      => isset( $tr['maint_actual_cost'] ) ? (float) $tr['maint_actual_cost'] : null,
                'maint_completion_notes' => $tr['maint_completion_notes'] ?? null,
                'odometer_gap_km'        => max( 0, (int) ( $tr['odometer_gap_km'] ?? 0 ) ),
                'odometer_gap_mode'      => in_array( (string) ( $tr['odometer_gap_mode'] ?? 'none' ), array( 'none', 'direct_adjust', 'auto_prior_trip' ), true ) ? (string) $tr['odometer_gap_mode'] : 'none',
                'departure_datetime'     => $dep_dt ?: current_time( 'mysql' ),
                'departure_odometer'     => max( 0, (int) ( $tr['departure_odometer'] ?? 0 ) ),
                'departure_fuel'         => max( 0, min( 100, (int) ( $tr['departure_fuel'] ?? 100 ) ) ),
                'return_datetime'        => ! empty( $tr['return_datetime'] ) ? sanitize_text_field( $tr['return_datetime'] ) : null,
                'return_odometer'        => max( 0, (int) ( $tr['return_odometer'] ?? 0 ) ),
                'return_fuel'            => ( null !== ( $tr['return_fuel'] ?? null ) && '' !== $tr['return_fuel'] ) ? (int) $tr['return_fuel'] : null,
                'km_traveled'            => max( 0, (int) ( $tr['km_traveled'] ?? 0 ) ),
                'total_amount'           => (float) ( $tr['total_amount'] ?? 0 ),
                'additional_charges'     => (float) ( $tr['additional_charges'] ?? 0 ),
                'discounts'              => (float) ( $tr['discounts'] ?? 0 ),
                'total_expenses'         => (float) ( $tr['total_expenses'] ?? 0 ),
                'expenses_detail'        => $tr['expenses_detail'] ?? null,
                'cancellation_reason'    => $tr['cancellation_reason'] ?? null,
                'assigned_to'            => $assigned_to ?: null,
                'created_by'             => $created_by ?: $current_uid,
                'created_at'             => ! empty( $tr['created_at'] ) ? sanitize_text_field( $tr['created_at'] ) : current_time( 'mysql' ),
                'updated_at'             => ! empty( $tr['updated_at'] ) ? sanitize_text_field( $tr['updated_at'] ) : null,
                'deleted'                => (int) ( $tr['deleted'] ?? 0 ),
            );

            $wpdb->insert( $t_trips, $trip_row );
            if ( $wpdb->insert_id ) {
                $stats['trips_imported']++;
                if ( $old_tid > 0 ) {
                    $trip_old_to_new[ $old_tid ] = (int) $wpdb->insert_id;
                }
            }
        }

        // 4b. Restaurar expediente digital y comprobantes (sube a Google Drive si está listo o guarda local protegido)
        foreach ( ( $payload['documents'] ?? array() ) as $doc ) {
            $old_vid = (int) ( $doc['vehicle_id'] ?? 0 );
            $new_vid = $vehicle_old_to_new[ $old_vid ] ?? 0;
            if ( ! $new_vid ) {
                continue;
            }

            $old_tid     = ! empty( $doc['trip_id'] ) ? (int) $doc['trip_id'] : 0;
            $new_trip_id = ( $old_tid > 0 && isset( $trip_old_to_new[ $old_tid ] ) ) ? (int) $trip_old_to_new[ $old_tid ] : null;

            $orig_fn  = sanitize_file_name( (string) ( $doc['original_filename'] ?? 'documento' ) );
            $title    = sanitize_text_field( (string) ( $doc['title'] ?? $orig_fn ) );
            $doc_date = sanitize_text_field( (string) ( $doc['document_date'] ?? '' ) );
            $drive_id = sanitize_text_field( (string) ( $doc['drive_file_id'] ?? '' ) );

            if ( 'merge' === $mode ) {
                $dup_doc = 0;
                if ( $drive_id ) {
                    $dup_doc = (int) $wpdb->get_var( $wpdb->prepare(
                        "SELECT id FROM `{$t_docs}` WHERE vehicle_id = %d AND drive_file_id = %s LIMIT 1",
                        $new_vid,
                        $drive_id
                    ) );
                }
                if ( ! $dup_doc ) {
                    $dup_doc = (int) $wpdb->get_var( $wpdb->prepare(
                        "SELECT id FROM `{$t_docs}` WHERE vehicle_id = %d AND original_filename = %s AND title = %s LIMIT 1",
                        $new_vid,
                        $orig_fn,
                        $title
                    ) );
                }
                if ( $dup_doc > 0 ) {
                    continue;
                }
            }

            $storage_driver    = sanitize_key( (string) ( $doc['storage_driver'] ?? 'local' ) ) ?: 'local';
            $drive_file_id     = $drive_id;
            $drive_view_url    = esc_url_raw( (string) ( $doc['drive_view_url'] ?? '' ) );
            $drive_preview_url = esc_url_raw( (string) ( $doc['drive_preview_url'] ?? '' ) );
            $drive_dl_url      = esc_url_raw( (string) ( $doc['drive_download_url'] ?? '' ) );
            $local_rel_path    = '';

            $zip_doc_rel = ltrim( (string) ( $doc['document_zip_path'] ?? '' ), '/\\' );
            $zip_doc_abs = $zip_doc_rel ? ( $extract_dir . '/' . $zip_doc_rel ) : '';

            if ( $zip_doc_abs && file_exists( $zip_doc_abs ) && class_exists( 'Aura_Vehicle_Document_Manager' ) ) {
                $dest_plate = (string) ( $wpdb->get_var( $wpdb->prepare( "SELECT plate FROM `{$t_vehicles}` WHERE id = %d", $new_vid ) ) ?: '' );
                $stored     = Aura_Vehicle_Document_Manager::store_binary(
                    $zip_doc_abs,
                    $orig_fn,
                    sanitize_mime_type( (string) ( $doc['mime_type'] ?? 'application/octet-stream' ) ),
                    $new_vid,
                    $dest_plate,
                    $doc_date
                );
                if ( ! is_wp_error( $stored ) ) {
                    $storage_driver    = $stored['storage_driver'];
                    $drive_file_id     = $stored['drive_file_id'];
                    $drive_view_url    = $stored['drive_view_url'];
                    $drive_preview_url = $stored['drive_preview_url'];
                    $drive_dl_url      = $stored['drive_download_url'];
                    $local_rel_path    = $stored['local_rel_path'];
                    $stats['images']++;
                }
            }

            $uploaded_by = $resolve_user( (string) ( $doc['uploaded_by_login'] ?? '' ), (int) ( $doc['uploaded_by'] ?? 0 ), $current_uid );
            $wpdb->insert( $t_docs, array(
                'vehicle_id'         => $new_vid,
                'trip_id'            => $new_trip_id,
                'category'           => sanitize_key( (string) ( $doc['category'] ?? 'other' ) ) ?: 'other',
                'title'              => $title,
                'description'        => $doc['description'] ?? null,
                'document_date'      => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $doc_date ) ? $doc_date : null,
                'amount'             => ( isset( $doc['amount'] ) && '' !== (string) $doc['amount'] ) ? (float) $doc['amount'] : null,
                'provider_name'      => $doc['provider_name'] ?? null,
                'original_filename'  => $orig_fn,
                'mime_type'          => sanitize_mime_type( (string) ( $doc['mime_type'] ?? 'application/octet-stream' ) ),
                'file_size'          => max( 0, (int) ( $doc['file_size'] ?? 0 ) ),
                'storage_driver'     => $storage_driver,
                'drive_file_id'      => $drive_file_id ?: null,
                'drive_view_url'     => $drive_view_url ?: null,
                'drive_preview_url'  => $drive_preview_url ?: null,
                'drive_download_url' => $drive_dl_url ?: null,
                'local_rel_path'     => $local_rel_path ?: null,
                'uploaded_by'        => $uploaded_by ?: $current_uid,
                'created_at'         => ! empty( $doc['created_at'] ) ? sanitize_text_field( (string) $doc['created_at'] ) : current_time( 'mysql' ),
                'updated_at'         => ! empty( $doc['updated_at'] ) ? sanitize_text_field( (string) $doc['updated_at'] ) : null,
            ) );
            if ( $wpdb->insert_id ) {
                $stats['documents_imported']++;
            }
        }

        // 5. Restaurar auditoría
        foreach ( ( $payload['audit'] ?? array() ) as $aud ) {
            $op          = sanitize_key( $aud['operation'] ?? '' );
            $entity_type = sanitize_key( $aud['entity_type'] ?? '' );
            $old_eid     = (int) ( $aud['entity_id'] ?? 0 );
            $created_at  = sanitize_text_field( $aud['created_at'] ?? '' );

            if ( empty( $op ) ) {
                continue;
            }

            $new_eid = $old_eid;
            if ( 'vehicle' === $entity_type && isset( $vehicle_old_to_new[ $old_eid ] ) ) {
                $new_eid = $vehicle_old_to_new[ $old_eid ];
            } elseif ( 'trip' === $entity_type && isset( $trip_old_to_new[ $old_eid ] ) ) {
                $new_eid = $trip_old_to_new[ $old_eid ];
            }

            if ( 'merge' === $mode && $created_at ) {
                $dup_aud = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM `{$t_audit}` WHERE operation = %s AND entity_type = %s AND entity_id = %d AND created_at = %s LIMIT 1",
                    $op,
                    $entity_type,
                    $new_eid,
                    $created_at
                ) );
                if ( $dup_aud > 0 ) {
                    continue;
                }
            }

            $uid = $resolve_user( (string) ( $aud['user_login'] ?? '' ), (int) ( $aud['user_id'] ?? 0 ), $current_uid );
            $wpdb->insert( $t_audit, array(
                'operation'   => $op,
                'entity_type' => $entity_type,
                'entity_id'   => $new_eid,
                'user_id'     => $uid,
                'ip_address'  => sanitize_text_field( $aud['ip_address'] ?? '' ),
                'details'     => $aud['details'] ?? null,
                'created_at'  => $created_at ?: current_time( 'mysql' ),
            ) );
            if ( $wpdb->insert_id ) {
                $stats['audit_imported']++;
            }
        }

        // 6. Restaurar ajustes wp_options
        if ( ! empty( $payload['settings'] ) && is_array( $payload['settings'] ) ) {
            foreach ( self::$option_keys as $opt_key ) {
                if ( array_key_exists( $opt_key, $payload['settings'] ) ) {
                    update_option( $opt_key, $payload['settings'][ $opt_key ] );
                }
            }
        }

        if ( class_exists( 'Aura_Vehicle_Audit_Manager' ) ) {
            Aura_Vehicle_Audit_Manager::log( 'bundle_imported', 'module', 0, array(
                'mode'             => $mode,
                'vehicles_created' => $stats['vehicles_created'],
                'vehicles_updated' => $stats['vehicles_updated'],
                'trips_imported'   => $stats['trips_imported'],
                'images'           => $stats['images'],
            ) );
        }

        $stats['summary_text'] = sprintf(
            /* translators: 1: creados, 2: actualizados, 3: salidas, 4: comprobantes, 5: fotos/archivos */
            __( '%1$d creados, %2$d actualizados, %3$d salidas, %4$d comprobantes, %5$d archivos vinculados.', 'aura-suite' ),
            $stats['vehicles_created'],
            $stats['vehicles_updated'],
            $stats['trips_imported'],
            $stats['documents_imported'],
            $stats['images']
        );

        return $stats;
    }
}
