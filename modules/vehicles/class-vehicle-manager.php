<?php
/**
 * Aura Vehicle Manager — Fase 2
 * Capa de negocio: CRUD completo de vehículos, asignación de áreas,
 * manejo de fotos y cambios de estado.
 *
 * @package    Aura_Business_Suite
 * @subpackage Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Aura_Vehicle_Manager {

    const TABLE       = 'aura_vehicles';
    const TABLE_AREA  = 'aura_vehicle_area';
    const TABLE_USERS = 'aura_vehicle_users';
    const TABLE_TRIPS = 'aura_vehicle_trips';

    // ─────────────────────────────────────────────────────────────
    // CREAR
    // ─────────────────────────────────────────────────────────────

    /**
     * Crear un nuevo vehículo.
     *
     * @param  array $data Datos del vehículo (sin sanitizar).
     * @return int|WP_Error ID del nuevo vehículo o error.
     */
    public static function create( array $data ) {
        global $wpdb;

        if ( empty( $data['plate'] ) ) {
            return new WP_Error( 'missing_plate', __( 'La placa es obligatoria.', 'aura-suite' ) );
        }
        if ( empty( $data['brand'] ) ) {
            return new WP_Error( 'missing_brand', __( 'La marca es obligatoria.', 'aura-suite' ) );
        }
        if ( empty( $data['model'] ) ) {
            return new WP_Error( 'missing_model', __( 'El modelo es obligatorio.', 'aura-suite' ) );
        }

        $plate = strtoupper( sanitize_text_field( $data['plate'] ) );

        // Verificar unicidad de placa
        $exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}aura_vehicles WHERE plate = %s",
            $plate
        ) );
        if ( $exists ) {
            return new WP_Error( 'duplicate_plate', __( 'Ya existe un vehículo con esa placa.', 'aura-suite' ) );
        }

        $row               = self::sanitize_fields( $data );
        $row['plate']      = $plate;
        $row['active']     = 1;
        $row['created_at'] = current_time( 'mysql' );

        if ( ( $row['ownership_scope'] ?? 'company' ) === 'personal' ) {
            $row['visibility_mode'] = 'selected_only';
            if ( empty( $row['owner_user_id'] ) ) {
                $row['owner_user_id'] = get_current_user_id() ?: null;
            }
        }

        $result = $wpdb->insert( $wpdb->prefix . self::TABLE, $row );
        if ( false === $result ) {
            return new WP_Error( 'db_error', __( 'Error al guardar el vehículo.', 'aura-suite' ) );
        }

        $id = (int) $wpdb->insert_id;

        if ( ! empty( $data['authorized_user_ids'] ) && is_array( $data['authorized_user_ids'] ) ) {
            self::sync_vehicle_users( $id, $data['authorized_user_ids'] );
        }

        Aura_Vehicle_Audit_Manager::log( 'vehicle_created', 'vehicle', $id, array(
            'plate'           => $plate,
            'brand'           => $row['brand'],
            'model'           => $row['model'],
            'ownership_scope' => $row['ownership_scope'] ?? 'company',
            'visibility_mode' => $row['visibility_mode'] ?? 'inherit',
        ) );

        return $id;
    }

    // ─────────────────────────────────────────────────────────────
    // ACTUALIZAR
    // ─────────────────────────────────────────────────────────────

    /**
     * Actualizar un vehículo existente.
     *
     * @param  int   $id   ID del vehículo.
     * @param  array $data Datos a actualizar (parcial o completo).
     * @return bool|WP_Error
     */
    public static function update( int $id, array $data ) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $vehicle = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, plate FROM {$table} WHERE id = %d AND active = 1", $id
        ) );
        if ( ! $vehicle ) {
            return new WP_Error( 'not_found', __( 'Vehículo no encontrado.', 'aura-suite' ) );
        }

        // Si cambió la placa, verificar unicidad
        if ( ! empty( $data['plate'] ) ) {
            $new_plate = strtoupper( sanitize_text_field( $data['plate'] ) );
            if ( $new_plate !== $vehicle->plate ) {
                $conflict = $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM {$table} WHERE plate = %s AND id != %d",
                    $new_plate, $id
                ) );
                if ( $conflict ) {
                    return new WP_Error( 'duplicate_plate', __( 'Ya existe un vehículo con esa placa.', 'aura-suite' ) );
                }
            }
            $data['plate'] = $new_plate;
        }

        $row               = self::sanitize_fields( $data );
        $row['updated_at'] = current_time( 'mysql' );

        if ( ( $row['ownership_scope'] ?? '' ) === 'personal' ) {
            $row['visibility_mode'] = 'selected_only';
            if ( ! array_key_exists( 'owner_user_id', $row ) || empty( $row['owner_user_id'] ) ) {
                $existing_owner = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT owner_user_id FROM {$table} WHERE id = %d",
                    $id
                ) );
                if ( $existing_owner <= 0 ) {
                    $row['owner_user_id'] = get_current_user_id() ?: null;
                }
            }
        }

        $result = $wpdb->update( $table, $row, array( 'id' => $id ) );
        if ( false === $result ) {
            return new WP_Error( 'db_error', __( 'Error al actualizar el vehículo.', 'aura-suite' ) );
        }

        if ( array_key_exists( 'authorized_user_ids', $data ) && is_array( $data['authorized_user_ids'] ) ) {
            self::sync_vehicle_users( $id, $data['authorized_user_ids'] );
        }

        Aura_Vehicle_Audit_Manager::log( 'vehicle_updated', 'vehicle', $id, array(
            'changed_fields' => array_keys( $row ),
        ) );

        return true;
    }

    // ─────────────────────────────────────────────────────────────
    // ELIMINAR (soft delete)
    // ─────────────────────────────────────────────────────────────

    /**
     * Soft delete: marca el vehículo como inactivo.
     * Verifica que no tenga salidas activas.
     *
     * @param  int $id ID del vehículo.
     * @return bool|WP_Error
     */
    public static function delete( int $id ) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $vehicle = $wpdb->get_row( $wpdb->prepare(
            "SELECT id FROM {$table} WHERE id = %d AND active = 1", $id
        ) );
        if ( ! $vehicle ) {
            return new WP_Error( 'not_found', __( 'Vehículo no encontrado.', 'aura-suite' ) );
        }

        // Verificar que no tenga salidas activas
        $active_trips = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}aura_vehicle_trips
             WHERE vehicle_id = %d AND status = 'active' AND deleted = 0",
            $id
        ) );
        if ( $active_trips > 0 ) {
            return new WP_Error(
                'active_trips',
                __( 'El vehículo tiene salidas activas. Registra el retorno antes de eliminarlo.', 'aura-suite' )
            );
        }

        $wpdb->update(
            $table,
            array( 'active' => 0, 'updated_at' => current_time( 'mysql' ) ),
            array( 'id' => $id )
        );

        Aura_Vehicle_Audit_Manager::log( 'vehicle_deleted', 'vehicle', $id );

        return true;
    }

    // ─────────────────────────────────────────────────────────────
    // OBTENER UNO
    // ─────────────────────────────────────────────────────────────

    /**
     * Recuperar un vehículo con sus áreas asignadas y URLs de fotos.
     *
     * @param  int $id ID del vehículo.
     * @return object|null
     */
    public static function get( int $id ) {
        global $wpdb;

        $vehicle = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}aura_vehicles WHERE id = %d AND active = 1", $id
        ) );
        if ( ! $vehicle ) {
            return null;
        }

        $vehicle->areas             = self::get_vehicle_areas( $id );
        $vehicle->authorized_users  = self::get_vehicle_users( $id );
        $owner_id                   = ! empty( $vehicle->owner_user_id ) ? (int) $vehicle->owner_user_id : 0;
        $owner_obj                  = $owner_id > 0 ? get_userdata( $owner_id ) : null;
        $vehicle->owner_user_name   = $owner_obj ? ( $owner_obj->display_name ?: $owner_obj->user_login ) : null;
        $vehicle->owner_user_login  = $owner_obj ? $owner_obj->user_login : null;
        $vehicle->owner_user_email  = $owner_obj ? $owner_obj->user_email : null;
        $vehicle->owner_user_avatar = $owner_id > 0 ? self::get_user_avatar( $owner_id ) : '';
        $vehicle->photos_raw       = $vehicle->photos ? json_decode( $vehicle->photos, true ) : array();
        $crop_urls                = self::resolve_photo_urls( $id, $vehicle->photo ?? '', $vehicle->photos_raw );
        $vehicle->photo_urls      = $crop_urls['gallery'];
        $vehicle->photo_url       = $crop_urls['full'];
        $vehicle->photo_thumb_url = $crop_urls['thumb'];

        return $vehicle;
    }

    // ─────────────────────────────────────────────────────────────
    // LISTAR
    // ─────────────────────────────────────────────────────────────

    /**
     * Listar vehículos con filtros y paginación.
     * Aplica filtro CBAC: sin aura_vehicles_view_all, solo ve los de sus áreas.
     *
     * @param  array $filters Claves: page, per_page, search, status, type, area_id, sort_by, sort_dir.
     * @return array { items, total, page, per_page, total_pages }
     */
    public static function get_list( array $filters = array() ): array {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        $page     = max( 1, (int) ( $filters['page']     ?? 1 ) );
        $per_page = min( 100, max( 10, (int) ( $filters['per_page'] ?? 20 ) ) );
        $offset   = ( $page - 1 ) * $per_page;
        $search   = sanitize_text_field( $filters['search']  ?? '' );
        $status   = sanitize_text_field( $filters['status']  ?? '' );
        $type     = sanitize_text_field( $filters['type']    ?? '' );
        $area_id  = (int) ( $filters['area_id'] ?? 0 );

        $valid_statuses = array( 'available', 'rented', 'maintenance', 'unavailable' );
        $valid_types    = array( 'sedan', 'suv', 'pickup', 'van', 'bus', 'motorcycle', 'truck', 'other' );

        $where  = array( 'v.active = 1' );
        $params = array();

        // Visibilidad granular por vehículo (personal / selected_only / áreas / admin bypass)
        $where[] = '(' . self::get_visibility_where_sql( 'v' ) . ')';

        $ownership_scope = sanitize_text_field( $filters['ownership_scope'] ?? '' );
        if ( $ownership_scope && in_array( $ownership_scope, array( 'company', 'area', 'personal' ), true ) ) {
            $where[]  = 'v.ownership_scope = %s';
            $params[] = $ownership_scope;
        }

        if ( $search ) {
            $like    = '%' . $wpdb->esc_like( $search ) . '%';
            $where[] = '(v.plate LIKE %s OR v.brand LIKE %s OR v.model LIKE %s)';
            array_push( $params, $like, $like, $like );
        }
        if ( $status && in_array( $status, $valid_statuses, true ) ) {
            $where[] = 'v.status = %s';
            $params[] = $status;
        }
        if ( $type && in_array( $type, $valid_types, true ) ) {
            $where[] = 'v.type = %s';
            $params[] = $type;
        }
        if ( $area_id > 0 ) {
            $where[]  = "v.id IN (SELECT vehicle_id FROM {$wpdb->prefix}aura_vehicle_area WHERE area_id = %d)";
            $params[] = $area_id;
        }

        $where_sql = 'WHERE ' . implode( ' AND ', $where );

        $sort_allowed = array( 'plate', 'brand', 'model', 'status', 'mileage', 'created_at' );
        $sort_by  = in_array( $filters['sort_by'] ?? '', $sort_allowed, true ) ? $filters['sort_by'] : 'created_at';
        $sort_dir = strtoupper( $filters['sort_dir'] ?? 'DESC' ) === 'ASC' ? 'ASC' : 'DESC';

        // Total
        $count_sql = "SELECT COUNT(*) FROM {$table} v {$where_sql}";
        $total     = $params
            ? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) )
            : (int) $wpdb->get_var( $count_sql );

        // Datos paginados
        $data_params = array_merge( $params, array( $per_page, $offset ) );
        $data_sql    = "SELECT v.* FROM {$table} v {$where_sql} ORDER BY v.{$sort_by} {$sort_dir} LIMIT %d OFFSET %d";
        $rows        = $wpdb->get_results( $wpdb->prepare( $data_sql, ...$data_params ) );

        // Enriquecer registros
        $can_edit   = current_user_can( 'aura_vehicles_edit' )   || current_user_can( 'manage_options' );
        $can_delete = current_user_can( 'aura_vehicles_delete' ) || current_user_can( 'manage_options' );

        foreach ( $rows as &$row ) {
            $row->areas                 = self::get_vehicle_areas( (int) $row->id );
            $row->authorized_user_count = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}" . self::TABLE_USERS . " WHERE vehicle_id = %d",
                (int) $row->id
            ) );
            $row->owner_user_name       = ! empty( $row->owner_user_id ) ? self::get_user_display_name( (int) $row->owner_user_id ) : null;
            $row->owner_user_avatar     = ! empty( $row->owner_user_id ) ? self::get_user_avatar( (int) $row->owner_user_id ) : '';
            $photos_raw           = $row->photos ? json_decode( $row->photos, true ) : array();
            $resolved_photos      = self::resolve_photo_urls( (int) $row->id, $row->photo ?? '', $photos_raw );
            $row->photo_urls      = $resolved_photos['gallery'];
            $row->can_edit        = $can_edit;
            $row->can_delete      = $can_delete;

            // Foto principal via Cropper.js con respaldo automático a galería
            $row->photo_url       = $resolved_photos['full'];
            $row->photo_thumb_url = $resolved_photos['thumb'];
        }
        unset( $row );

        return array(
            'items'       => $rows,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $per_page,
            'total_pages' => (int) ceil( $total / $per_page ),
        );
    }

    // ─────────────────────────────────────────────────────────────
    // GESTIÓN DE ÁREAS
    // ─────────────────────────────────────────────────────────────

    /**
     * Asignar un área a un vehículo (idempotente).
     */
    public static function assign_area( int $vehicle_id, int $area_id ) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_AREA;

        $exists = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE vehicle_id = %d AND area_id = %d",
            $vehicle_id, $area_id
        ) );
        if ( $exists ) {
            return true; // Ya asignada
        }

        $result = $wpdb->insert( $table, array(
            'vehicle_id'  => $vehicle_id,
            'area_id'     => $area_id,
            'assigned_at' => current_time( 'mysql' ),
            'assigned_by' => get_current_user_id(),
        ), array( '%d', '%d', '%s', '%d' ) );

        if ( false === $result ) {
            return new WP_Error( 'db_error', __( 'Error al asignar el área.', 'aura-suite' ) );
        }

        Aura_Vehicle_Audit_Manager::log( 'vehicle_area_assigned', 'vehicle', $vehicle_id, array(
            'area_id' => $area_id,
        ) );

        return true;
    }

    /**
     * Desasignar un área de un vehículo.
     */
    public static function unassign_area( int $vehicle_id, int $area_id ) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE_AREA;

        $result = $wpdb->delete(
            $table,
            array( 'vehicle_id' => $vehicle_id, 'area_id' => $area_id ),
            array( '%d', '%d' )
        );

        if ( false === $result ) {
            return new WP_Error( 'db_error', __( 'Error al desasignar el área.', 'aura-suite' ) );
        }

        Aura_Vehicle_Audit_Manager::log( 'vehicle_area_unassigned', 'vehicle', $vehicle_id, array(
            'area_id' => $area_id,
        ) );

        return true;
    }

    // ─────────────────────────────────────────────────────────────
    // CAMBIOS DE ESTADO
    // ─────────────────────────────────────────────────────────────

    /**
     * Dar de baja un vehículo (status → unavailable) registrando el motivo.
     */
    public static function mark_unavailable( int $id, array $info ) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d AND active = 1", $id ) ) ) {
            return new WP_Error( 'not_found', __( 'Vehículo no encontrado.', 'aura-suite' ) );
        }

        $sanitized_info = array(
            'reason'  => sanitize_text_field( $info['reason'] ?? '' ),
            'notes'   => sanitize_textarea_field( $info['notes'] ?? '' ),
            'date'    => current_time( 'mysql' ),
            'user_id' => get_current_user_id(),
        );

        $result = $wpdb->update( $table, array(
            'status'           => 'unavailable',
            'unavailable_info' => wp_json_encode( $sanitized_info, JSON_UNESCAPED_UNICODE ),
            'updated_at'       => current_time( 'mysql' ),
        ), array( 'id' => $id ) );

        if ( false === $result ) {
            return new WP_Error( 'db_error', __( 'Error al actualizar el vehículo.', 'aura-suite' ) );
        }

        Aura_Vehicle_Audit_Manager::log( 'vehicle_marked_unavailable', 'vehicle', $id, $sanitized_info );

        return true;
    }

    /**
     * Restaurar un vehículo (status → available) y limpiar unavailable_info.
     */
    public static function restore( int $id ) {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d AND active = 1", $id ) ) ) {
            return new WP_Error( 'not_found', __( 'Vehículo no encontrado.', 'aura-suite' ) );
        }

        $result = $wpdb->update( $table, array(
            'status'           => 'available',
            'unavailable_info' => null,
            'updated_at'       => current_time( 'mysql' ),
        ), array( 'id' => $id ) );

        if ( false === $result ) {
            return new WP_Error( 'db_error', __( 'Error al restaurar el vehículo.', 'aura-suite' ) );
        }

        Aura_Vehicle_Audit_Manager::log( 'vehicle_restored', 'vehicle', $id );

        return true;
    }

    /**
     * Transferir un vehículo de un área a otra, registrando el historial.
     */
    public static function transfer( int $id, int $from_area, int $to_area ) {
        global $wpdb;
        $table      = $wpdb->prefix . self::TABLE;
        $area_table = $wpdb->prefix . self::TABLE_AREA;

        $vehicle = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, transfer_history FROM {$table} WHERE id = %d AND active = 1", $id
        ) );
        if ( ! $vehicle ) {
            return new WP_Error( 'not_found', __( 'Vehículo no encontrado.', 'aura-suite' ) );
        }

        // Quitar del área origen
        $wpdb->delete( $area_table, array( 'vehicle_id' => $id, 'area_id' => $from_area ), array( '%d', '%d' ) );

        // Agregar al área destino si no está ya
        $exists = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$area_table} WHERE vehicle_id = %d AND area_id = %d", $id, $to_area
        ) );
        if ( ! $exists ) {
            $wpdb->insert( $area_table, array(
                'vehicle_id'  => $id,
                'area_id'     => $to_area,
                'assigned_at' => current_time( 'mysql' ),
                'assigned_by' => get_current_user_id(),
            ), array( '%d', '%d', '%s', '%d' ) );
        }

        // Actualizar transfer_history
        $history = array();
        if ( $vehicle->transfer_history ) {
            $decoded = json_decode( $vehicle->transfer_history, true );
            if ( is_array( $decoded ) ) {
                $history = $decoded;
            }
        }
        $history[] = array(
            'from_area' => $from_area,
            'to_area'   => $to_area,
            'date'      => current_time( 'mysql' ),
            'user_id'   => get_current_user_id(),
        );

        $wpdb->update( $table, array(
            'transfer_history' => wp_json_encode( $history, JSON_UNESCAPED_UNICODE ),
            'updated_at'       => current_time( 'mysql' ),
        ), array( 'id' => $id ) );

        Aura_Vehicle_Audit_Manager::log( 'vehicle_transferred', 'vehicle', $id, array(
            'from_area' => $from_area,
            'to_area'   => $to_area,
        ) );

        return true;
    }

    // ─────────────────────────────────────────────────────────────
    // FOTOS
    // ─────────────────────────────────────────────────────────────

    /**
     * Subir una foto al vehículo.
     * Valida MIME real con finfo, peso máx 2MB y máx 10 fotos.
     *
     * @param  int   $vehicle_id ID del vehículo.
     * @param  array $file       Entrada $_FILES normalizada.
     * @return string|WP_Error   URL pública de la foto o error.
     */
    public static function upload_photo( int $vehicle_id, array $file ) {
        // Validar MIME real con finfo
        if ( ! function_exists( 'finfo_open' ) ) {
            return new WP_Error( 'finfo_missing', __( 'La validación de archivos no está disponible en este servidor.', 'aura-suite' ) );
        }

        $allowed_mimes = array( 'image/jpeg', 'image/png', 'image/webp' );
        $finfo = finfo_open( FILEINFO_MIME_TYPE );
        $mime  = finfo_file( $finfo, $file['tmp_name'] );
        finfo_close( $finfo );

        if ( ! in_array( $mime, $allowed_mimes, true ) ) {
            return new WP_Error( 'invalid_type', __( 'Solo se permiten imágenes JPG, PNG o WebP.', 'aura-suite' ) );
        }

        // Validar tamaño máximo (2 MB)
        if ( $file['size'] > 2 * 1024 * 1024 ) {
            return new WP_Error( 'file_too_large', __( 'La imagen no puede superar 2 MB.', 'aura-suite' ) );
        }

        // Verificar límite de 10 fotos
        global $wpdb;
        $current = $wpdb->get_var( $wpdb->prepare(
            "SELECT photos FROM {$wpdb->prefix}aura_vehicles WHERE id = %d", $vehicle_id
        ) );
        $photos = $current ? json_decode( $current, true ) : array();
        if ( ! is_array( $photos ) ) {
            $photos = array();
        }
        if ( count( $photos ) >= 10 ) {
            return new WP_Error( 'max_photos', __( 'El vehículo ya tiene el máximo de 10 fotos.', 'aura-suite' ) );
        }

        // Crear directorio de destino
        $upload_dir  = wp_upload_dir();
        $vehicle_dir = $upload_dir['basedir'] . '/aura/vehicles/' . $vehicle_id;
        if ( ! wp_mkdir_p( $vehicle_dir ) ) {
            return new WP_Error( 'dir_error', __( 'No se pudo crear el directorio de fotos.', 'aura-suite' ) );
        }

        // Proteger directorio contra índices y ejecución directa
        $htaccess = $vehicle_dir . '/.htaccess';
        if ( ! file_exists( $htaccess ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_put_contents
            file_put_contents( $htaccess, "Options -Indexes\n<FilesMatch \"\\.php$\">\nDeny from all\n</FilesMatch>\n" );
        }

        // Generar nombre de archivo seguro y único
        $ext_map  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );
        $ext      = $ext_map[ $mime ];
        $filename = sanitize_file_name(
            wp_unique_filename( $vehicle_dir, 'photo-' . time() . '.' . $ext )
        );
        $filepath = $vehicle_dir . '/' . $filename;

        if ( ! move_uploaded_file( $file['tmp_name'], $filepath ) ) {
            return new WP_Error( 'upload_error', __( 'Error al guardar la foto.', 'aura-suite' ) );
        }

        // Actualizar campo photos en la BD
        $photos[] = $filename;
        $wpdb->update(
            $wpdb->prefix . 'aura_vehicles',
            array(
                'photos'     => wp_json_encode( $photos, JSON_UNESCAPED_UNICODE ),
                'updated_at' => current_time( 'mysql' ),
            ),
            array( 'id' => $vehicle_id )
        );

        Aura_Vehicle_Audit_Manager::log( 'vehicle_photo_uploaded', 'vehicle', $vehicle_id, array(
            'filename' => $filename,
        ) );

        return $upload_dir['baseurl'] . '/aura/vehicles/' . $vehicle_id . '/' . $filename;
    }

    /**
     * Eliminar una foto del vehículo.
     *
     * @param  int    $vehicle_id ID del vehículo.
     * @param  string $filename   Nombre del archivo (sin ruta).
     * @return bool|WP_Error
     */
    public static function delete_photo( int $vehicle_id, string $filename ) {
        // Prevenir path traversal
        $filename = basename( $filename );
        if ( empty( $filename ) ) {
            return new WP_Error( 'invalid_filename', __( 'Nombre de archivo inválido.', 'aura-suite' ) );
        }

        global $wpdb;
        $vehicle = $wpdb->get_row( $wpdb->prepare(
            "SELECT photos FROM {$wpdb->prefix}aura_vehicles WHERE id = %d AND active = 1", $vehicle_id
        ) );
        if ( ! $vehicle ) {
            return new WP_Error( 'not_found', __( 'Vehículo no encontrado.', 'aura-suite' ) );
        }

        $photos = $vehicle->photos ? json_decode( $vehicle->photos, true ) : array();
        $photos = array_values( array_filter( $photos, function( $p ) use ( $filename ) {
            return $p !== $filename;
        } ) );

        // Borrar archivo físico
        $upload_dir = wp_upload_dir();
        $filepath   = $upload_dir['basedir'] . '/aura/vehicles/' . $vehicle_id . '/' . $filename;
        if ( file_exists( $filepath ) ) {
            wp_delete_file( $filepath );
        }

        $wpdb->update(
            $wpdb->prefix . 'aura_vehicles',
            array(
                'photos'     => wp_json_encode( $photos, JSON_UNESCAPED_UNICODE ),
                'updated_at' => current_time( 'mysql' ),
            ),
            array( 'id' => $vehicle_id )
        );

        Aura_Vehicle_Audit_Manager::log( 'vehicle_photo_deleted', 'vehicle', $vehicle_id, array(
            'filename' => $filename,
        ) );

        return true;
    }

    // ─────────────────────────────────────────────────────────────
    // FOTO PRINCIPAL — AJAX (Cropper.js)
    // ─────────────────────────────────────────────────────────────

    /**
     * AJAX: recortar y guardar la foto principal de un vehículo.
     * Acción: aura_vehicle_crop_photo
     */
    public static function ajax_crop_vehicle_photo(): void {
        check_ajax_referer( 'aura_vehicles_nonce', 'nonce' );

        if ( ! current_user_can( 'aura_vehicles_edit' ) && ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Sin permisos.', 'aura-suite' ) ) );
        }

        $attachment_id = absint( $_POST['attachment_id'] ?? 0 );
        $crop_x        = (int) round( (float) ( $_POST['x']      ?? 0 ) );
        $crop_y        = (int) round( (float) ( $_POST['y']      ?? 0 ) );
        $crop_w        = (int) round( (float) ( $_POST['width']  ?? 0 ) );
        $crop_h        = (int) round( (float) ( $_POST['height'] ?? 0 ) );

        if ( ! $attachment_id || $crop_w < 10 || $crop_h < 10 ) {
            wp_send_json_error( array( 'message' => __( 'Datos de recorte inválidos.', 'aura-suite' ) ) );
        }
        if ( ! wp_attachment_is_image( $attachment_id ) ) {
            wp_send_json_error( array( 'message' => __( 'El archivo seleccionado no es una imagen.', 'aura-suite' ) ) );
        }

        $original_path = get_attached_file( $attachment_id );
        if ( ! $original_path || ! file_exists( $original_path ) ) {
            wp_send_json_error( array( 'message' => __( 'Archivo original no encontrado.', 'aura-suite' ) ) );
        }

        $editor = wp_get_image_editor( $original_path );
        if ( is_wp_error( $editor ) ) {
            wp_send_json_error( array( 'message' => $editor->get_error_message() ) );
        }

        $crop_result = $editor->crop( $crop_x, $crop_y, $crop_w, $crop_h );
        if ( is_wp_error( $crop_result ) ) {
            wp_send_json_error( array( 'message' => $crop_result->get_error_message() ) );
        }

        // Redimensionar solo si la imagen supera 800×600. No usar crop=true porque
        // Cropper.js ya recortó en espacio original. Con crop=true, WP retorna
        // WP_Error cuando el recorte es más pequeño que el destino (false de
        // image_resize_dimensions), lo que causaba "Error al redimensionar".
        $current_size = $editor->get_size();
        if ( $current_size['width'] > 800 || $current_size['height'] > 600 ) {
            $resize_result = $editor->resize( 800, 600 );
            if ( is_wp_error( $resize_result ) ) {
                wp_send_json_error( array( 'message' => $resize_result->get_error_message() ) );
            }
        }

        // Preservar PNG para mantener transparencia; el resto → JPEG q80.
        $orig_mime = (string) ( get_post_mime_type( $attachment_id ) ?: 'image/jpeg' );
        $is_png    = ( 'image/png' === $orig_mime );
        $save_mime = $is_png ? 'image/png' : 'image/jpeg';
        $save_ext  = $is_png ? 'png' : 'jpg';

        if ( ! $is_png ) {
            $editor->set_quality( 80 );
        }

        $upload_dir = wp_upload_dir();
        $filename   = 'vehiculo-' . time() . '-' . wp_rand( 1000, 9999 ) . '.' . $save_ext;
        $save_path  = trailingslashit( $upload_dir['path'] ) . $filename;
        $saved      = $editor->save( $save_path, $save_mime );

        if ( is_wp_error( $saved ) ) {
            wp_send_json_error( array( 'message' => $saved->get_error_message() ) );
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';
        $attachment = array(
            'post_mime_type' => $save_mime,
            'post_title'     => sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) ),
            'post_content'   => '',
            'post_status'    => 'inherit',
        );
        $new_id = wp_insert_attachment( $attachment, $saved['path'] );
        if ( is_wp_error( $new_id ) ) {
            wp_send_json_error( array( 'message' => $new_id->get_error_message() ) );
        }

        $metadata = wp_generate_attachment_metadata( $new_id, $saved['path'] );
        wp_update_attachment_metadata( $new_id, $metadata );

        $urls = aura_get_equipment_photo_urls( (string) $new_id );
        wp_send_json_success( array(
            'attachment_id' => $new_id,
            'full_url'      => $urls['full'],
            'thumb_url'     => $urls['thumb'],
        ) );
    }

    // ─────────────────────────────────────────────────────────────
    // HELPERS PRIVADOS
    // ─────────────────────────────────────────────────────────────

    /**
     * Sanitizar y filtrar los campos permitidos de un vehículo.
     * Solo los campos que están en $data se incluyen en el resultado.
     */
    private static function sanitize_fields( array $data ): array {
        $valid_types    = array( 'sedan', 'suv', 'pickup', 'van', 'bus', 'motorcycle', 'truck', 'other' );
        $valid_statuses = array( 'available', 'rented', 'maintenance', 'unavailable' );
        $valid_fuels    = array( 'gasoline', 'diesel', 'electric', 'hybrid', 'gas' );
        $valid_trans    = array( 'manual', 'automatic' );

        $row = array();

        if ( array_key_exists( 'plate', $data ) ) {
            $row['plate'] = strtoupper( sanitize_text_field( $data['plate'] ) );
        }
        if ( array_key_exists( 'brand', $data ) ) {
            $row['brand'] = sanitize_text_field( $data['brand'] );
        }
        if ( array_key_exists( 'model', $data ) ) {
            $row['model'] = sanitize_text_field( $data['model'] );
        }
        if ( array_key_exists( 'year', $data ) ) {
            $row['year'] = ! empty( $data['year'] ) ? (int) $data['year'] : null;
        }
        if ( array_key_exists( 'color', $data ) ) {
            $row['color'] = sanitize_text_field( $data['color'] ) ?: null;
        }
        if ( array_key_exists( 'type', $data ) ) {
            $row['type'] = in_array( $data['type'], $valid_types, true ) ? $data['type'] : 'sedan';
        }
        if ( array_key_exists( 'vin', $data ) ) {
            $row['vin'] = sanitize_text_field( $data['vin'] ) ?: null;
        }
        if ( array_key_exists( 'status', $data ) ) {
            $row['status'] = in_array( $data['status'], $valid_statuses, true ) ? $data['status'] : 'available';
        }
        if ( array_key_exists( 'mileage', $data ) ) {
            $row['mileage'] = max( 0, (int) $data['mileage'] );
        }
        if ( array_key_exists( 'rate_per_km', $data ) ) {
            $row['rate_per_km'] = max( 0, (float) $data['rate_per_km'] );
        }
        if ( array_key_exists( 'fuel_type', $data ) ) {
            $row['fuel_type'] = in_array( $data['fuel_type'], $valid_fuels, true ) ? $data['fuel_type'] : 'gasoline';
        }
        if ( array_key_exists( 'transmission', $data ) ) {
            $row['transmission'] = in_array( $data['transmission'], $valid_trans, true ) ? $data['transmission'] : 'manual';
        }
        if ( array_key_exists( 'notes', $data ) ) {
            $row['notes'] = sanitize_textarea_field( $data['notes'] ) ?: null;
        }
        if ( array_key_exists( 'photo', $data ) ) {
            $row['photo'] = ! empty( $data['photo'] ) ? absint( $data['photo'] ) : null;
        }
        if ( array_key_exists( 'ownership_scope', $data ) ) {
            $valid_scopes           = array( 'company', 'area', 'personal' );
            $row['ownership_scope'] = in_array( $data['ownership_scope'], $valid_scopes, true ) ? $data['ownership_scope'] : 'company';
        }
        if ( array_key_exists( 'owner_user_id', $data ) ) {
            $row['owner_user_id'] = ! empty( $data['owner_user_id'] ) ? absint( $data['owner_user_id'] ) : null;
        }
        if ( array_key_exists( 'visibility_mode', $data ) ) {
            $valid_modes            = array( 'inherit', 'selected_only' );
            $row['visibility_mode'] = in_array( $data['visibility_mode'], $valid_modes, true ) ? $data['visibility_mode'] : 'inherit';
        }
        if ( ( $row['ownership_scope'] ?? '' ) === 'personal' ) {
            $row['visibility_mode'] = 'selected_only';
        }

        return $row;
    }

    // ─────────────────────────────────────────────────────────────
    // VISIBILIDAD GRANULAR Y USUARIOS AUTORIZADOS (ACL)
    // ─────────────────────────────────────────────────────────────

    /**
     * Indica si un Super Administrador (manage_options) tiene activo el bypass
     * para visualizar incluso vehículos personales o de acceso restringido.
     */
    public static function admin_bypasses_restricted_vehicles( ?int $user_id = null ): bool {
        $uid       = $user_id ?? get_current_user_id();
        $is_admin  = ( $user_id === null )
            ? current_user_can( 'manage_options' )
            : ( $uid > 0 && user_can( $uid, 'manage_options' ) );

        if ( ! $is_admin ) {
            return false;
        }

        return (bool) get_option( 'aura_vehicles_admin_bypass_restricted', true );
    }

    /**
     * Genera la cláusula SQL WHERE de visibilidad para una tabla/alias de `aura_vehicles`.
     *
     * Reglas estrictas:
     * - Si es Super Admin y `aura_vehicles_admin_bypass_restricted` está activo -> `1=1`.
     * - Vehículos `personal` o con `visibility_mode = 'selected_only'`: SOLO visibles para
     *   su `owner_user_id` o usuarios registrados en `aura_vehicle_users` (no aplica `view_all` ni áreas).
     * - Vehículos `company` o `area` con `visibility_mode = 'inherit'`: visibles para quienes
     *   tengan `aura_vehicles_view_all`/`manage_options`, pertenezcan a un área del vehículo,
     *   sean su propietario o estén en `aura_vehicle_users`.
     */
    public static function get_visibility_where_sql( string $alias = 'v', ?int $user_id = null ): string {
        global $wpdb;

        $uid = $user_id ?? get_current_user_id();
        if ( $uid <= 0 ) {
            return '1=0';
        }

        if ( self::admin_bypasses_restricted_vehicles( $uid ) ) {
            return '1=1';
        }

        $is_view_all = ( $user_id === null )
            ? ( current_user_can( 'aura_vehicles_view_all' ) || current_user_can( 'manage_options' ) )
            : ( user_can( $uid, 'aura_vehicles_view_all' ) || user_can( $uid, 'manage_options' ) );

        $t_vusers  = $wpdb->prefix . self::TABLE_USERS;
        $t_varea   = $wpdb->prefix . self::TABLE_AREA;
        $t_ausers  = $wpdb->prefix . 'aura_area_users';

        $explicit_access_sql = "(
            {$alias}.owner_user_id = {$uid}
            OR {$alias}.id IN (
                SELECT vu.vehicle_id FROM {$t_vusers} vu WHERE vu.user_id = {$uid}
            )
        )";

        $inherit_scope_sql = "({$alias}.ownership_scope IN ('company','area') AND {$alias}.visibility_mode = 'inherit')";

        if ( $is_view_all ) {
            return "(
                {$inherit_scope_sql}
                OR {$explicit_access_sql}
            )";
        }

        return "(
            {$explicit_access_sql}
            OR (
                {$inherit_scope_sql}
                AND {$alias}.id IN (
                    SELECT va.vehicle_id
                    FROM {$t_varea} va
                    INNER JOIN {$t_ausers} au ON au.area_id = va.area_id
                    WHERE au.user_id = {$uid}
                )
            )
        )";
    }

    /**
     * Verifica si el usuario tiene permiso para ver/operar un vehículo específico.
     */
    public static function user_can_access_vehicle( int $vehicle_id, ?int $user_id = null ): bool {
        global $wpdb;

        if ( $vehicle_id <= 0 ) {
            return false;
        }

        $vis_sql = self::get_visibility_where_sql( 'v', $user_id );
        $found   = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$wpdb->prefix}" . self::TABLE . " v
             WHERE v.id = %d AND v.active = 1 AND ( {$vis_sql} )",
            $vehicle_id
        ) );

        return $found > 0;
    }

    /**
     * Verifica si el usuario tiene acceso al menos a un área o a algún vehículo
     * (permite entrar al módulo aunque no pertenezca a un área si tiene un vehículo personal/asignado).
     */
    public static function user_has_any_vehicle_access( ?int $user_id = null ): bool {
        global $wpdb;

        $uid = $user_id ?? get_current_user_id();
        if ( $uid <= 0 ) {
            return false;
        }

        $has_global_cap = ( $user_id === null )
            ? ( current_user_can( 'aura_vehicles_view_all' ) || current_user_can( 'manage_options' ) )
            : ( user_can( $uid, 'aura_vehicles_view_all' ) || user_can( $uid, 'manage_options' ) );

        if ( $has_global_cap ) {
            return true;
        }

        $in_area = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}aura_area_users WHERE user_id = %d",
            $uid
        ) );
        if ( $in_area > 0 ) {
            return true;
        }

        $direct_vehicle = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$wpdb->prefix}" . self::TABLE . " v
             WHERE v.active = 1
               AND (v.owner_user_id = %d OR v.id IN (SELECT vehicle_id FROM {$wpdb->prefix}" . self::TABLE_USERS . " WHERE user_id = %d))",
            $uid,
            $uid
        ) );

        return $direct_vehicle > 0;
    }

    /**
     * Obtener los usuarios autorizados (ACL) de un vehículo.
     */
    public static function get_vehicle_users( int $vehicle_id ): array {
        global $wpdb;

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT vu.vehicle_id, vu.user_id, vu.access_level, vu.granted_at, vu.granted_by,
                    u.user_login, u.display_name, u.user_email
             FROM {$wpdb->prefix}" . self::TABLE_USERS . " vu
             INNER JOIN {$wpdb->users} u ON u.ID = vu.user_id
             WHERE vu.vehicle_id = %d
             ORDER BY u.display_name ASC, u.user_login ASC",
            $vehicle_id
        ) ) ?: array();

        foreach ( $rows as $row ) {
            $row->avatar_url = self::get_user_avatar( (int) $row->user_id );
        }

        return $rows;
    }

    /**
     * Reemplazar la lista completa de usuarios autorizados de un vehículo.
     * Acepta lista de IDs enteros o arrays [ 'user_id' => int, 'access_level' => string ].
     *
     * @return bool|WP_Error
     */
    public static function sync_vehicle_users( int $vehicle_id, array $users, string $default_level = 'operator' ) {
        global $wpdb;

        $exists = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}" . self::TABLE . " WHERE id = %d AND active = 1",
            $vehicle_id
        ) );
        if ( ! $exists ) {
            return new WP_Error( 'not_found', __( 'Vehículo no encontrado.', 'aura-suite' ) );
        }

        $valid_levels  = array( 'viewer', 'operator', 'manager' );
        $default_level = in_array( $default_level, $valid_levels, true ) ? $default_level : 'operator';
        $normalized    = array();

        foreach ( $users as $item ) {
            if ( is_array( $item ) ) {
                $uid   = absint( $item['user_id'] ?? $item['id'] ?? 0 );
                $level = sanitize_key( (string) ( $item['access_level'] ?? $default_level ) );
            } else {
                $uid   = absint( $item );
                $level = $default_level;
            }
            if ( $uid <= 0 || ! get_userdata( $uid ) ) {
                continue;
            }
            $normalized[ $uid ] = in_array( $level, $valid_levels, true ) ? $level : $default_level;
        }

        $t_vusers = $wpdb->prefix . self::TABLE_USERS;
        $wpdb->delete( $t_vusers, array( 'vehicle_id' => $vehicle_id ) );

        $now        = current_time( 'mysql' );
        $granted_by = get_current_user_id() ?: null;

        foreach ( $normalized as $uid => $level ) {
            $wpdb->insert( $t_vusers, array(
                'vehicle_id'   => $vehicle_id,
                'user_id'      => $uid,
                'access_level' => $level,
                'granted_at'   => $now,
                'granted_by'   => $granted_by,
            ) );
        }

        Aura_Vehicle_Audit_Manager::log( 'vehicle_users_synced', 'vehicle', $vehicle_id, array(
            'user_ids' => array_keys( $normalized ),
            'count'    => count( $normalized ),
        ) );

        return true;
    }

    /**
     * Asignar o actualizar un usuario autorizado en un vehículo.
     *
     * @return bool|WP_Error
     */
    public static function assign_user( int $vehicle_id, int $user_id, string $access_level = 'operator' ) {
        global $wpdb;

        if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
            return new WP_Error( 'invalid_user', __( 'Usuario no válido.', 'aura-suite' ) );
        }

        $valid_levels = array( 'viewer', 'operator', 'manager' );
        $access_level = in_array( $access_level, $valid_levels, true ) ? $access_level : 'operator';
        $t_vusers     = $wpdb->prefix . self::TABLE_USERS;

        $exists = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$t_vusers} WHERE vehicle_id = %d AND user_id = %d",
            $vehicle_id,
            $user_id
        ) );

        if ( $exists ) {
            $wpdb->update(
                $t_vusers,
                array( 'access_level' => $access_level ),
                array( 'vehicle_id' => $vehicle_id, 'user_id' => $user_id )
            );
        } else {
            $wpdb->insert( $t_vusers, array(
                'vehicle_id'   => $vehicle_id,
                'user_id'      => $user_id,
                'access_level' => $access_level,
                'granted_at'   => current_time( 'mysql' ),
                'granted_by'   => get_current_user_id() ?: null,
            ) );
        }

        Aura_Vehicle_Audit_Manager::log( 'vehicle_user_assigned', 'vehicle', $vehicle_id, array(
            'user_id'      => $user_id,
            'access_level' => $access_level,
        ) );

        return true;
    }

    /**
     * Quitar acceso a un usuario de la lista ACL de un vehículo.
     *
     * @return bool|WP_Error
     */
    public static function remove_user( int $vehicle_id, int $user_id ) {
        global $wpdb;

        $wpdb->delete(
            $wpdb->prefix . self::TABLE_USERS,
            array( 'vehicle_id' => $vehicle_id, 'user_id' => $user_id )
        );

        Aura_Vehicle_Audit_Manager::log( 'vehicle_user_removed', 'vehicle', $vehicle_id, array(
            'user_id' => $user_id,
        ) );

        return true;
    }

    /**
     * Obtener URL de avatar de perfil AURA / WordPress de un usuario.
     */
    public static function get_user_avatar( int $user_id ): string {
        if ( $user_id <= 0 ) {
            return '';
        }
        return (string) ( get_avatar_url( $user_id, array( 'size' => 96 ) ) ?: '' );
    }

    /**
     * Catálogo de usuarios WP elegibles para asignar propiedad o permisos en vehículos.
     */
    public static function get_eligible_users_catalog(): array {
        $users = get_users( array(
            'fields'  => array( 'ID', 'user_login', 'display_name', 'user_email' ),
            'orderby' => 'display_name',
            'order'   => 'ASC',
            'number'  => 250,
        ) );

        return array_map( function( $u ) {
            $uid = (int) $u->ID;
            return array(
                'id'           => $uid,
                'user_login'   => $u->user_login,
                'display_name' => $u->display_name ?: $u->user_login,
                'user_email'   => $u->user_email,
                'avatar_url'   => self::get_user_avatar( $uid ),
            );
        }, $users );
    }

    /**
     * Obtener el nombre visible de un usuario por ID.
     */
    public static function get_user_display_name( int $user_id ): ?string {
        if ( $user_id <= 0 ) {
            return null;
        }
        $user = get_userdata( $user_id );
        return $user ? ( $user->display_name ?: $user->user_login ) : null;
    }

    /**
     * Obtener las áreas asignadas a un vehículo.
     */
    public static function get_vehicle_areas( int $vehicle_id ): array {
        global $wpdb;

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT a.id, a.name, a.color
             FROM {$wpdb->prefix}aura_areas a
             INNER JOIN {$wpdb->prefix}aura_vehicle_area va ON va.area_id = a.id
             WHERE va.vehicle_id = %d
             ORDER BY a.name ASC",
            $vehicle_id
        ) ) ?: array();
    }

    /**
     * Construir array de URLs públicas de fotos.
     */
    public static function build_photo_urls( int $vehicle_id, array $filenames ): array {
        if ( empty( $filenames ) ) {
            return array();
        }
        $upload_dir = wp_upload_dir();
        $base_url   = $upload_dir['baseurl'] . '/aura/vehicles/' . $vehicle_id . '/';

        return array_map( function( $filename ) use ( $base_url ) {
            return array(
                'filename' => $filename,
                'url'      => $base_url . $filename,
            );
        }, $filenames );
    }

    /**
     * Resuelve las URLs de foto principal y miniatura de un vehículo con respaldo a galería.
     *
     * @param  int          $vehicle_id ID del vehículo.
     * @param  string|int   $photo      ID de adjunto o URL legacy.
     * @param  array|string $photos_raw Array o JSON string de nombres de archivo de galería.
     * @return array{full: string, thumb: string, gallery: array}
     */
    public static function resolve_photo_urls( int $vehicle_id, $photo, $photos_raw = array() ): array {
        if ( is_string( $photos_raw ) ) {
            $decoded    = json_decode( $photos_raw, true );
            $photos_raw = is_array( $decoded ) ? $decoded : array();
        } elseif ( ! is_array( $photos_raw ) ) {
            $photos_raw = array();
        }

        $gallery = self::build_photo_urls( $vehicle_id, $photos_raw );
        $full    = '';
        $thumb   = '';

        if ( ! empty( $photo ) && function_exists( 'aura_get_equipment_photo_urls' ) ) {
            $crop_urls = aura_get_equipment_photo_urls( (string) $photo );
            $full      = (string) ( $crop_urls['full'] ?? '' );
            $thumb     = (string) ( $crop_urls['thumb'] ?? '' );
        }

        if ( '' === $full && '' === $thumb && ! empty( $gallery[0]['url'] ) ) {
            $full  = (string) $gallery[0]['url'];
            $thumb = (string) $gallery[0]['url'];
        } elseif ( '' === $thumb && '' !== $full ) {
            $thumb = $full;
        } elseif ( '' === $full && '' !== $thumb ) {
            $full = $thumb;
        }

        return array(
            'full'    => $full,
            'thumb'   => $thumb,
            'gallery' => $gallery,
        );
    }
}
