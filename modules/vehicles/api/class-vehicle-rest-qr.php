<?php
/**
 * Aura Vehicle REST — QR
 * Endpoints para generar, consultar e invalidar el token QR de un vehículo.
 *
 * GET    /wp-json/aura/v1/vehicles/{id}/qr        → info del QR (token + URL pública)
 * POST   /wp-json/aura/v1/vehicles/{id}/qr        → genera token (idempotente: solo si no existe)
 * DELETE /wp-json/aura/v1/vehicles/{id}/qr        → invalida / regenera token
 * GET    /wp-json/aura/v1/vehicles/qr/{token}     → validar token (público) y retornar datos del vehículo
 *
 * @package    Aura_Business_Suite
 * @subpackage Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Aura_Vehicle_Rest_Qr {

    const NAMESPACE = 'aura/v1';

    public static function init(): void {
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );

        // Registrar query var ?vqr= para que WordPress lo reconozca
        add_filter( 'query_vars', array( __CLASS__, 'add_query_vars' ) );

        // Interceptar la petición y renderizar el template móvil
        add_action( 'template_redirect', array( __CLASS__, 'maybe_render_mobile_page' ) );
    }

    /** Agrega el query var al sistema de WordPress */
    public static function add_query_vars( array $vars ): array {
        $vars[] = 'vqr';
        return $vars;
    }

    /** Si la URL contiene ?vqr=, renderiza el template móvil sin caché y termina */
    public static function maybe_render_mobile_page(): void {
        $token = get_query_var( 'vqr', '' );
        if ( empty( $token ) ) {
            return;
        }

        // Evitar que LiteSpeed Cache / caches HTTP sirvan estado antiguo o nonces caducados
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
            define( 'DONOTCACHEOBJECT', true );
        }
        if ( ! defined( 'DONOTCACHEDB' ) ) {
            define( 'DONOTCACHEDB', true );
        }
        nocache_headers();
        if ( ! headers_sent() ) {
            header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
            header( 'Pragma: no-cache' );
        }

        $template = plugin_dir_path( __FILE__ ) . '../templates/vehicle-qr-mobile.php';
        if ( file_exists( $template ) ) {
            include $template;
            exit;
        }
    }

    public static function register_routes(): void {
        // GET/POST /vehicles/{id}/qr
        register_rest_route( self::NAMESPACE, '/vehicles/(?P<id>\d+)/qr', array(
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( __CLASS__, 'get_qr' ),
                'permission_callback' => array( __CLASS__, 'perm_manage' ),
                'args'                => array(
                    'id' => array( 'required' => true, 'sanitize_callback' => 'absint' ),
                ),
            ),
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( __CLASS__, 'generate_qr' ),
                'permission_callback' => array( __CLASS__, 'perm_manage' ),
                'args'                => array(
                    'id' => array( 'required' => true, 'sanitize_callback' => 'absint' ),
                ),
            ),
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( __CLASS__, 'invalidate_qr' ),
                'permission_callback' => array( __CLASS__, 'perm_manage' ),
                'args'                => array(
                    'id' => array( 'required' => true, 'sanitize_callback' => 'absint' ),
                ),
            ),
        ) );

        // GET /vehicles/qr/{token}  — PÚBLICO, sin auth (acepta tokens legacy 8 chars y nuevos 32+ chars)
        register_rest_route( self::NAMESPACE, '/vehicles/qr/(?P<token>[a-fA-F0-9]{8,64})', array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => array( __CLASS__, 'validate_token' ),
            'permission_callback' => '__return_true',
            'args'                => array(
                'token' => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
            ),
        ) );

        // POST /vehicles/qr/{token}/trip  — registrar salida / retorno (PÚBLICO)
        register_rest_route( self::NAMESPACE, '/vehicles/qr/(?P<token>[a-fA-F0-9]{8,64})/trip', array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => array( __CLASS__, 'register_trip_via_qr' ),
            'permission_callback' => '__return_true',
            'args'                => array(
                'token'       => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
                'action'      => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
                'driver_name' => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
            ),
        ) );

        // POST /vehicles/qr/{token}/documents — adjuntar recibo/comprobante al retornar vía QR
        register_rest_route( self::NAMESPACE, '/vehicles/qr/(?P<token>[a-fA-F0-9]{8,64})/documents', array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => array( __CLASS__, 'upload_document_via_qr' ),
            'permission_callback' => '__return_true',
            'args'                => array(
                'token' => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
            ),
        ) );
    }

    // ─────────────────────────────────────────────────────────────
    // PERMISOS
    // ─────────────────────────────────────────────────────────────

    public static function perm_manage(): bool {
        return current_user_can( 'aura_vehicles_edit' ) || current_user_can( 'manage_options' );
    }

    /** Usuario autenticado autorizado para registrar salidas de Renta vía QR */
    public static function can_create_rental(): bool {
        return is_user_logged_in() && (
            current_user_can( 'aura_vehicles_exits_create' )
            || current_user_can( 'manage_options' )
        );
    }

    /** Usuario autenticado autorizado para recibir / cerrar una Renta vía QR */
    public static function can_manage_rental_return(): bool {
        if ( ! is_user_logged_in() ) {
            return false;
        }
        return current_user_can( 'aura_vehicles_exits_edit_all' )
            || current_user_can( 'aura_vehicles_exits_edit_own' )
            || current_user_can( 'aura_vehicles_km_update' )
            || current_user_can( 'manage_options' );
    }

    // ─────────────────────────────────────────────────────────────
    // CALLBACKS
    // ─────────────────────────────────────────────────────────────

    /** GET /vehicles/{id}/qr */
    public static function get_qr( WP_REST_Request $req ): WP_REST_Response {
        $vehicle = self::get_vehicle( $req['id'] );
        if ( is_wp_error( $vehicle ) ) {
            return rest_ensure_response( $vehicle );
        }

        if ( empty( $vehicle->qr_token ) ) {
            return new WP_REST_Response( array(
                'has_qr'  => false,
                'message' => __( 'Este vehículo aún no tiene QR generado.', 'aura-suite' ),
            ), 200 );
        }

        return new WP_REST_Response( array(
            'has_qr'          => true,
            'qr_token'        => $vehicle->qr_token,
            'qr_generated_at' => $vehicle->qr_generated_at,
            'qr_url'          => self::build_url( $vehicle->qr_token ),
        ), 200 );
    }

    /** POST /vehicles/{id}/qr  — Idempotente: solo genera si no existe */
    public static function generate_qr( WP_REST_Request $req ): WP_REST_Response {
        global $wpdb;

        $vehicle = self::get_vehicle( $req['id'] );
        if ( is_wp_error( $vehicle ) ) {
            return rest_ensure_response( $vehicle );
        }

        // Si ya tiene token, devolver el existente sin tocar nada
        if ( ! empty( $vehicle->qr_token ) ) {
            return new WP_REST_Response( array(
                'generated'       => false,
                'qr_token'        => $vehicle->qr_token,
                'qr_generated_at' => $vehicle->qr_generated_at,
                'qr_url'          => self::build_url( $vehicle->qr_token ),
            ), 200 );
        }

        // Generar token único seguro de 32 chars hex (128 bits)
        $token = self::generate_unique_token();
        $now   = current_time( 'mysql' );

        $updated = $wpdb->update(
            $wpdb->prefix . 'aura_vehicles',
            array( 'qr_token' => $token, 'qr_generated_at' => $now ),
            array( 'id' => $req['id'] ),
            array( '%s', '%s' ),
            array( '%d' )
        );

        if ( false === $updated ) {
            return new WP_REST_Response( array( 'error' => __( 'Error al guardar el QR.', 'aura-suite' ) ), 500 );
        }

        Aura_Vehicle_Audit_Manager::log( 'qr_generated', 'vehicle', $req['id'], array(
            'plate' => $vehicle->plate,
        ) );

        return new WP_REST_Response( array(
            'generated'       => true,
            'qr_token'        => $token,
            'qr_generated_at' => $now,
            'qr_url'          => self::build_url( $token ),
        ), 201 );
    }

    /** DELETE /vehicles/{id}/qr  — Invalida y genera un token nuevo */
    public static function invalidate_qr( WP_REST_Request $req ): WP_REST_Response {
        global $wpdb;

        $vehicle = self::get_vehicle( $req['id'] );
        if ( is_wp_error( $vehicle ) ) {
            return rest_ensure_response( $vehicle );
        }

        $token = self::generate_unique_token();
        $now   = current_time( 'mysql' );

        $updated = $wpdb->update(
            $wpdb->prefix . 'aura_vehicles',
            array( 'qr_token' => $token, 'qr_generated_at' => $now ),
            array( 'id' => $req['id'] ),
            array( '%s', '%s' ),
            array( '%d' )
        );

        if ( false === $updated ) {
            return new WP_REST_Response( array( 'error' => __( 'Error al regenerar el QR.', 'aura-suite' ) ), 500 );
        }

        Aura_Vehicle_Audit_Manager::log( 'qr_invalidated', 'vehicle', $req['id'], array(
            'plate' => $vehicle->plate,
        ) );

        return new WP_REST_Response( array(
            'regenerated'     => true,
            'qr_token'        => $token,
            'qr_generated_at' => $now,
            'qr_url'          => self::build_url( $token ),
        ), 200 );
    }

    /**
     * GET /vehicles/qr/{token}
     * Público. Devuelve datos del vehículo + estado de salida activa.
     */
    public static function validate_token( WP_REST_Request $req ): WP_REST_Response {
        global $wpdb;

        $token   = strtolower( sanitize_text_field( $req['token'] ) );
        $vehicle = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, plate, brand, model, year, color, type, status, mileage, photo
               FROM {$wpdb->prefix}aura_vehicles
              WHERE qr_token = %s AND active = 1",
            $token
        ) );

        if ( ! $vehicle ) {
            return new WP_REST_Response( array(
                'valid'   => false,
                'message' => __( 'QR inválido, expirado o vehículo inactivo.', 'aura-suite' ),
            ), 404 );
        }

        // Salida activa para este vehículo
        $active_trip = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, trip_type, responsible_name, client_name, departure_datetime, departure_odometer, destination, purpose
               FROM {$wpdb->prefix}aura_vehicle_trips
              WHERE vehicle_id = %d AND status = 'active' AND deleted = 0
              ORDER BY departure_datetime DESC
              LIMIT 1",
            $vehicle->id
        ) );

        // URL de foto del vehículo (foto principal con respaldo a galería legacy)
        $photo_url = '';
        if ( class_exists( 'Aura_Vehicle_Manager' ) ) {
            $resolved_photo = Aura_Vehicle_Manager::resolve_photo_urls(
                (int) $vehicle->id,
                $vehicle->photo ?? '',
                $vehicle->photos ?? array()
            );
            $photo_url = $resolved_photo['thumb'] ?: $resolved_photo['full'];
        } elseif ( ! empty( $vehicle->photo ) ) {
            $photo_url = (string) ( wp_get_attachment_image_url( (int) $vehicle->photo, 'medium' ) ?: '' );
        }

        $type_labels = array(
            'sedan'      => __( 'Sedán', 'aura-suite' ),
            'suv'        => 'SUV',
            'pickup'     => 'Pickup',
            'van'        => 'Van',
            'bus'        => 'Bus',
            'motorcycle' => __( 'Moto', 'aura-suite' ),
            'truck'      => __( 'Camión', 'aura-suite' ),
            'other'      => __( 'Otro', 'aura-suite' ),
        );

        $active_trip_data = null;
        if ( $active_trip ) {
            $is_rental_locked = ( 'rental' === $active_trip->trip_type ) && ! self::can_manage_rental_return();
            $driver_label     = $active_trip->responsible_name ?: $active_trip->client_name;

            $active_trip_data = array(
                'id'                 => (int) $active_trip->id,
                'trip_type'          => $active_trip->trip_type,
                'is_rental_locked'   => $is_rental_locked,
                'driver_name'        => $is_rental_locked ? null : $driver_label,
                'responsible_name'   => $is_rental_locked ? null : $active_trip->responsible_name,
                'client_name'        => $is_rental_locked ? null : $active_trip->client_name,
                'departure_datetime' => $active_trip->departure_datetime,
                'destination'        => $is_rental_locked ? null : $active_trip->destination,
                'purpose'            => $is_rental_locked ? null : $active_trip->purpose,
            );
        }

        return new WP_REST_Response( array(
            'valid'      => true,
            'vehicle'    => array(
                'id'        => (int) $vehicle->id,
                'plate'     => $vehicle->plate,
                'brand'     => $vehicle->brand,
                'model'     => $vehicle->model,
                'year'      => $vehicle->year,
                'color'     => $vehicle->color,
                'type'      => $vehicle->type,
                'type_label'=> $type_labels[ $vehicle->type ] ?? $vehicle->type,
                'status'    => $vehicle->status,
                'mileage'   => (int) $vehicle->mileage,
                'photo_url' => $photo_url,
            ),
            'active_trip' => $active_trip_data,
        ), 200 );
    }

    // ─────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────

    /**
     * POST /vehicles/qr/{token}/trip
     * Registra una salida (checkout) o retorno (return) desde el QR móvil.
     */
    public static function register_trip_via_qr( WP_REST_Request $req ): WP_REST_Response {
        global $wpdb;

        $token  = strtolower( sanitize_text_field( $req['token'] ) );
        $action = sanitize_text_field( $req->get_param( 'action' ) );

        if ( ! in_array( $action, array( 'checkout', 'return' ), true ) ) {
            return new WP_REST_Response( array( 'message' => __( 'Acción no válida.', 'aura-suite' ) ), 400 );
        }

        // Rate limiting básico por IP + token (máx. 20 peticiones/min)
        $ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
        $rl_key = 'aura_vqr_rl_' . md5( $ip . '|' . $token );
        $hits   = (int) get_transient( $rl_key );
        if ( $hits >= 20 ) {
            return new WP_REST_Response( array( 'message' => __( 'Demasiadas solicitudes. Espera un momento e intenta de nuevo.', 'aura-suite' ) ), 429 );
        }
        set_transient( $rl_key, $hits + 1, MINUTE_IN_SECONDS );

        // Obtener vehículo por token
        $vehicle = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, plate, brand, model, mileage, rate_per_km, status
               FROM {$wpdb->prefix}aura_vehicles
              WHERE qr_token = %s AND active = 1",
            $token
        ) );

        if ( ! $vehicle ) {
            return new WP_REST_Response( array( 'message' => __( 'QR inválido o vehículo no encontrado.', 'aura-suite' ) ), 404 );
        }

        $driver_name = sanitize_text_field( $req->get_param( 'driver_name' ) );
        if ( empty( $driver_name ) ) {
            return new WP_REST_Response( array( 'message' => __( 'El nombre del conductor es obligatorio.', 'aura-suite' ) ), 400 );
        }

        $now = current_time( 'mysql' );

        if ( 'checkout' === $action ) {
            // Verificar que el vehículo esté disponible
            if ( 'available' !== $vehicle->status ) {
                return new WP_REST_Response( array( 'message' => __( 'El vehículo no está disponible para salida.', 'aura-suite' ) ), 409 );
            }

            // Verificar que no tenga salida activa
            $active = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}aura_vehicle_trips
                  WHERE vehicle_id = %d AND status = 'active' AND deleted = 0 LIMIT 1",
                $vehicle->id
            ) );
            if ( $active ) {
                return new WP_REST_Response( array( 'message' => __( 'Este vehículo ya tiene una salida activa.', 'aura-suite' ) ), 409 );
            }

            $purpose     = sanitize_text_field( $req->get_param( 'purpose' ) ?? '' );
            $raw_mileage = $req->get_param( 'mileage' );
            $req_mileage = ( null !== $raw_mileage && '' !== $raw_mileage ) ? absint( $raw_mileage ) : (int) $vehicle->mileage;

            if ( $req_mileage > 0 && $req_mileage < (int) $vehicle->mileage ) {
                return new WP_REST_Response(
                    array(
                        'message' => sprintf(
                            __( 'El kilometraje inicial (%s km) no puede ser menor al odómetro actual (%s km).', 'aura-suite' ),
                            number_format( $req_mileage ),
                            number_format( (int) $vehicle->mileage )
                        ),
                    ),
                    400
                );
            }
            $mileage = $req_mileage > 0 ? $req_mileage : (int) $vehicle->mileage;

            $allowed_types = array( 'rental', 'errand', 'maintenance', 'other' );
            $trip_type     = sanitize_text_field( $req->get_param( 'trip_type' ) ?? '' );
            if ( ! in_array( $trip_type, $allowed_types, true ) ) {
                $trip_type = 'errand';
            }

            // Renta requiere usuario registrado autenticado y con permiso estándar de creación de salidas
            if ( 'rental' === $trip_type ) {
                if ( ! is_user_logged_in() ) {
                    return new WP_REST_Response(
                        array( 'message' => __( 'Debes iniciar sesión con tu cuenta registrada para registrar una salida de Renta.', 'aura-suite' ) ),
                        401
                    );
                }
                if ( ! self::can_create_rental() ) {
                    return new WP_REST_Response(
                        array( 'message' => __( 'Tu usuario no tiene permisos para registrar salidas de Renta.', 'aura-suite' ) ),
                        403
                    );
                }
            }

            // Respetar bloqueo por mantenimiento vencido en salidas rental
            if ( 'rental' === $trip_type && class_exists( 'Aura_Vehicle_Alerts' ) && Aura_Vehicle_Alerts::is_blocked_for_rental( (int) $vehicle->id ) ) {
                return new WP_REST_Response(
                    array( 'message' => __( 'El vehículo tiene mantenimiento vencido y no puede salir como renta.', 'aura-suite' ) ),
                    409
                );
            }

            // Resolver área principal del vehículo (para trazabilidad y Puente Financiero)
            $primary_area_id = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT area_id FROM {$wpdb->prefix}aura_vehicle_area
                  WHERE vehicle_id = %d
                  ORDER BY assigned_at ASC
                  LIMIT 1",
                $vehicle->id
            ) );

            $rate_per_km = null;
            if ( 'rental' === $trip_type ) {
                $rate_per_km = (float) $vehicle->rate_per_km > 0
                    ? (float) $vehicle->rate_per_km
                    : (float) get_option( 'aura_vehicles_rate_per_km', 0 );
            }

            $new_vehicle_status = ( 'maintenance' === $trip_type ) ? 'maintenance' : 'rented';

            $insert_data = array(
                'vehicle_id'         => (int) $vehicle->id,
                'trip_type'          => $trip_type,
                'status'             => 'active',
                'responsible_name'   => $driver_name,
                'destination'        => $purpose,
                'purpose'            => $purpose,
                'departure_datetime' => $now,
                'departure_odometer' => $mileage,
                'created_by'         => get_current_user_id(),
                'created_at'         => $now,
                'updated_at'         => $now,
                'deleted'            => 0,
            );
            $insert_formats = array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%d' );

            if ( $primary_area_id > 0 ) {
                $insert_data['area_id'] = $primary_area_id;
                $insert_formats[]       = '%d';
            }
            if ( 'rental' === $trip_type ) {
                $insert_data['client_name'] = $driver_name;
                $insert_formats[]           = '%s';
                if ( null !== $rate_per_km ) {
                    $insert_data['rate_per_km'] = $rate_per_km;
                    $insert_formats[]           = '%f';
                }
            }

            $inserted = $wpdb->insert(
                $wpdb->prefix . 'aura_vehicle_trips',
                $insert_data,
                $insert_formats
            );

            if ( ! $inserted ) {
                return new WP_REST_Response( array( 'message' => __( 'Error al registrar la salida.', 'aura-suite' ) ), 500 );
            }

            $trip_id = (int) $wpdb->insert_id;

            // Actualizar estado y kilometraje del vehículo
            $wpdb->update(
                $wpdb->prefix . 'aura_vehicles',
                array( 'status' => $new_vehicle_status, 'mileage' => $mileage, 'updated_at' => $now ),
                array( 'id' => $vehicle->id ),
                array( '%s', '%d', '%s' ),
                array( '%d' )
            );

            if ( class_exists( 'Aura_Vehicle_Audit_Manager' ) ) {
                Aura_Vehicle_Audit_Manager::log( 'qr_checkout', 'trip', $trip_id, array(
                    'vehicle_id' => (int) $vehicle->id,
                    'trip_type'  => $trip_type,
                    'driver'     => $driver_name,
                    'mileage'    => $mileage,
                ) );
            }

            return new WP_REST_Response( array(
                'success' => true,
                'action'  => 'checkout',
                'trip_id' => $trip_id,
                'message' => __( 'Salida registrada correctamente.', 'aura-suite' ),
            ), 201 );

        } else {
            // RETURN — registrar retorno usando Aura_Vehicle_Trip_Manager::check_in()
            $trip_id = absint( $req->get_param( 'trip_id' ) ?? 0 );
            $notes   = sanitize_textarea_field( $req->get_param( 'notes' ) ?? '' );

            if ( $trip_id > 0 ) {
                $active_trip = $wpdb->get_row( $wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}aura_vehicle_trips
                      WHERE id = %d AND vehicle_id = %d AND status = 'active' AND deleted = 0
                      LIMIT 1",
                    $trip_id,
                    $vehicle->id
                ) );
            } else {
                $active_trip = null;
            }

            if ( ! $active_trip ) {
                $active_trip = $wpdb->get_row( $wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}aura_vehicle_trips
                      WHERE vehicle_id = %d AND status = 'active' AND deleted = 0
                      ORDER BY departure_datetime DESC
                      LIMIT 1",
                    $vehicle->id
                ) );
            }

            if ( ! $active_trip ) {
                return new WP_REST_Response( array( 'message' => __( 'No se encontró salida activa para este vehículo.', 'aura-suite' ) ), 404 );
            }

            // Si el viaje activo es de Renta, solo personal autenticado y autorizado puede recibir/cerrar el vehículo
            if ( 'rental' === $active_trip->trip_type ) {
                if ( ! is_user_logged_in() ) {
                    return new WP_REST_Response(
                        array( 'message' => __( 'Este vehículo está en Renta activa. Debes iniciar sesión con un usuario autorizado para registrar su devolución.', 'aura-suite' ) ),
                        401
                    );
                }
                if ( ! self::can_manage_rental_return() ) {
                    return new WP_REST_Response(
                        array( 'message' => __( 'Tu cuenta no tiene permisos para recibir vehículos de Renta.', 'aura-suite' ) ),
                        403
                    );
                }
            }

            $raw_mileage = $req->get_param( 'mileage' );
            $req_mileage = ( null !== $raw_mileage && '' !== $raw_mileage ) ? absint( $raw_mileage ) : 0;
            $min_odo     = max( (int) $vehicle->mileage, (int) $active_trip->departure_odometer );

            if ( $req_mileage > 0 && $req_mileage < $min_odo ) {
                return new WP_REST_Response(
                    array(
                        'message' => sprintf(
                            __( 'El kilometraje de retorno (%s km) no puede ser menor a %s km.', 'aura-suite' ),
                            number_format( $req_mileage ),
                            number_format( $min_odo )
                        ),
                    ),
                    400
                );
            }

            $return_odometer = $req_mileage > 0 ? $req_mileage : $min_odo;

            $checkin_data = array(
                'return_datetime' => $now,
                'return_odometer' => $return_odometer,
            );

            if ( '' !== $notes ) {
                if ( 'maintenance' === $active_trip->trip_type ) {
                    $checkin_data['maint_completion_notes'] = $notes;
                } else {
                    $existing_desc = trim( (string) ( $active_trip->trip_description ?? '' ) );
                    $qr_note       = '[Retorno QR - ' . $driver_name . ']: ' . $notes;
                    $new_desc      = $existing_desc ? ( $existing_desc . "\n" . $qr_note ) : $qr_note;
                    $wpdb->update(
                        $wpdb->prefix . 'aura_vehicle_trips',
                        array( 'trip_description' => $new_desc ),
                        array( 'id' => $active_trip->id ),
                        array( '%s' ),
                        array( '%d' )
                    );
                }
            }

            $result = Aura_Vehicle_Trip_Manager::check_in( (int) $active_trip->id, $checkin_data );
            if ( is_wp_error( $result ) ) {
                return new WP_REST_Response( array( 'message' => $result->get_error_message() ), 400 );
            }

            return new WP_REST_Response( array(
                'success' => true,
                'action'  => 'return',
                'trip_id' => (int) $active_trip->id,
                'message' => __( 'Retorno registrado correctamente.', 'aura-suite' ),
            ), 200 );
        }
    }

    /**
     * POST /vehicles/qr/{token}/documents — sube comprobantes desde la vista QR móvil
     * (prioriza Google Drive y usa almacenamiento local protegido como respaldo).
     */
    public static function upload_document_via_qr( WP_REST_Request $req ): WP_REST_Response {
        global $wpdb;

        if ( ! class_exists( 'Aura_Vehicle_Document_Manager' ) ) {
            return new WP_REST_Response( array( 'message' => __( 'Gestor documental no disponible.', 'aura-suite' ) ), 500 );
        }

        $token = strtolower( sanitize_text_field( $req['token'] ) );
        $vehicle = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, plate, status FROM {$wpdb->prefix}aura_vehicles WHERE qr_token = %s AND active = 1",
            $token
        ) );
        if ( ! $vehicle ) {
            return new WP_REST_Response( array( 'message' => __( 'Token QR no válido o vehículo inactivo.', 'aura-suite' ) ), 404 );
        }

        $body        = $req->get_body_params();
        $trip_id     = absint( $body['trip_id'] ?? 0 );
        $driver_name = sanitize_text_field( $body['driver_name'] ?? '' );

        if ( $trip_id <= 0 ) {
            return new WP_REST_Response( array( 'message' => __( 'Se requiere el ID de salida para adjuntar el comprobante.', 'aura-suite' ) ), 422 );
        }

        $trip = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, trip_type FROM {$wpdb->prefix}aura_vehicle_trips WHERE id = %d AND vehicle_id = %d AND deleted = 0 LIMIT 1",
            $trip_id,
            $vehicle->id
        ) );
        if ( ! $trip ) {
            return new WP_REST_Response( array( 'message' => __( 'Salida no encontrada para este vehículo.', 'aura-suite' ) ), 404 );
        }

        if ( 'rental' === $trip->trip_type ) {
            if ( ! is_user_logged_in() || ! self::can_manage_rental_return() ) {
                return new WP_REST_Response( array( 'message' => __( 'Sin permisos para adjuntar comprobantes de Renta.', 'aura-suite' ) ), 403 );
            }
        }

        $files = $req->get_file_params();
        $file  = $files['file'] ?? null;
        if ( ! $file || empty( $file['tmp_name'] ) ) {
            return new WP_REST_Response( array( 'message' => __( 'No se recibió ningún archivo.', 'aura-suite' ) ), 422 );
        }

        $meta = array(
            'category'      => $body['category'] ?? 'other',
            'title'         => $body['title'] ?? '',
            'document_date' => current_time( 'Y-m-d' ),
            'amount'        => $body['amount'] ?? '',
            'provider_name' => sanitize_text_field( $body['provider_name'] ?? '' ),
            'trip_id'       => (int) $trip->id,
            'description'   => $driver_name
                ? sprintf( __( 'Comprobante subido vía QR móvil por: %s', 'aura-suite' ), $driver_name )
                : __( 'Comprobante subido vía QR móvil', 'aura-suite' ),
        );

        $doc = Aura_Vehicle_Document_Manager::upload( (int) $vehicle->id, $file, $meta );
        if ( is_wp_error( $doc ) ) {
            return new WP_REST_Response( array( 'message' => $doc->get_error_message() ), 422 );
        }

        return new WP_REST_Response( array(
            'id'             => (int) $doc->id,
            'storage_driver' => $doc->storage_driver,
            'message'        => ( 'google_drive' === $doc->storage_driver )
                ? __( 'Comprobante subido a Google Drive.', 'aura-suite' )
                : __( 'Comprobante guardado en almacenamiento local.', 'aura-suite' ),
        ), 201 );
    }

    /** Genera un token hex de 32 chars verificando que no exista en wp_aura_vehicles */
    private static function generate_unique_token(): string {
        global $wpdb;
        $table = $wpdb->prefix . 'aura_vehicles';

        for ( $i = 0; $i < 5; $i++ ) {
            $candidate = bin2hex( random_bytes( 16 ) );
            $exists    = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM {$table} WHERE qr_token = %s LIMIT 1",
                $candidate
            ) );
            if ( ! $exists ) {
                return $candidate;
            }
        }

        return bin2hex( random_bytes( 16 ) );
    }

    private static function get_vehicle( int $id ) {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, plate, brand, model, qr_token, qr_generated_at, photo
               FROM {$wpdb->prefix}aura_vehicles
              WHERE id = %d AND active = 1",
            $id
        ) );

        if ( ! $row ) {
            return new WP_Error( 'not_found', __( 'Vehículo no encontrado.', 'aura-suite' ), array( 'status' => 404 ) );
        }
        return $row;
    }

    /** Construye la URL pública que se codifica en el QR */
    public static function build_url( string $token ): string {
        return add_query_arg( 'vqr', $token, home_url( '/' ) );
    }

    /**
     * AJAX handler: login desde la página móvil de QR.
     * Acepta usuario/pass y devuelve JSON {success, data}.
     * Sin sesión previa (wp_ajax_nopriv).
     */
    public static function ajax_qr_login(): void {
        // Limpiar output buffer para que el JSON no llegue contaminado con HTML/notices.
        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }

        // ── Verificar nonce ──────────────────────────────────────
        if ( ! check_ajax_referer( 'aura_qr_login', '_wpnonce', false ) ) {
            wp_send_json_error( __( 'Sesión expirada. Recarga la página e intenta de nuevo.', 'aura-suite' ), 403 );
            return;
        }

        // ── Leer credenciales ─────────────────────────────────────
        // sanitize_text_field conserva el valor intacto (a diferencia de
        // sanitize_user que puede eliminar caracteres); wp_unslash elimina
        // los magic-quotes que WordPress añade a $_POST.
        $log  = sanitize_text_field( wp_unslash( $_POST['log'] ?? '' ) );
        $pwd  = wp_unslash( $_POST['pwd'] ?? '' );

        if ( empty( $log ) || empty( $pwd ) ) {
            wp_send_json_error( __( 'Usuario y contraseña requeridos.', 'aura-suite' ) );
            return;
        }

        // ── Autenticar con wp_signon ──────────────────────────────
        // wp_signon() es el método oficial de WordPress para login programático:
        // verifica credenciales, establece cookies y dispara el hook wp_login.
        // El segundo parámetro (secure_cookie) usa HTTPS automáticamente cuando
        // la petición llega por SSL, evitando conflictos de cookies.
        $user = wp_signon(
            array(
                'user_login'    => $log,
                'user_password' => $pwd,
                'remember'      => false,
            ),
            is_ssl()
        );

        if ( is_wp_error( $user ) ) {
            // En modo debug se expone el mensaje real para diagnóstico;
            // en producción siempre se muestra el mensaje genérico.
            $msg = ( defined( 'WP_DEBUG' ) && WP_DEBUG )
                ? '[DEBUG] ' . $user->get_error_message()
                : __( 'Usuario o contraseña incorrectos.', 'aura-suite' );
            wp_send_json_error( $msg );
            return;
        }

        wp_send_json_success( array( 'display_name' => $user->display_name ) );
    }
}
