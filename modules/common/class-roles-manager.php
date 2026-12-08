<?php
/**
 * Gestor de Roles y Capabilities (CBAC)
 * 
 * Sistema de permisos granulares basado en capabilities individuales por usuario
 * No usa roles fijos predefinidos, sino capabilities asignadas directamente
 *
 * @package AuraBusinessSuite
 * @subpackage Common
 */

// Prevenir acceso directo
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Clase para gestionar capabilities granulares por módulo
 */
class Aura_Roles_Manager {
    
    /**
     * Inicializar el gestor de roles
     */
    public static function init() {
        // Hook para agregar capabilities a la instalación (basado en versión)
        add_action('init', array(__CLASS__, 'maybe_add_capabilities'));

        // Garantizar que el administrador tenga TODAS las capabilities en cada carga
        // del admin (solo escribe a BD cuando falta alguna, no genera sobrecarga)
        add_action('admin_init', array(__CLASS__, 'ensure_admin_capabilities'));
        
        // Hook para restringir acceso en el admin
        add_action('admin_init', array(__CLASS__, 'restrict_admin_access'));

        // Asegurar que los usuarios con permisos de Aura lleguen al dashboard
        // después de iniciar sesión, aunque WooCommerce u otro plugin intente
        // mandarlos a /mi-cuenta/.
        add_filter('login_redirect', array(__CLASS__, 'redirect_aura_users_to_admin'), 999, 3);
        add_filter('woocommerce_login_redirect', array(__CLASS__, 'redirect_aura_users_to_admin_wc'), 999, 2);
        add_filter('woocommerce_prevent_admin_access', array(__CLASS__, 'allow_aura_users_admin_access'));
        add_action('template_redirect', array(__CLASS__, 'maybe_redirect_aura_users_from_account_page'), 1);

        // Conceder upload_files dinámicamente a usuarios con caps de módulos que manejan imágenes
        add_filter('user_has_cap', array(__CLASS__, 'grant_upload_cap_for_media_modules'), 10, 4);

        // Conceder manage_dashboard y read a usuarios Aura para que puedan
        // acceder a wp-admin (WP lo exige aunque el usuario sea suscriptor).
        add_filter('user_has_cap', array(__CLASS__, 'grant_admin_dashboard_cap'), 5, 4);

        // Permitir ver todos los medios del sistema (no solo los propios) a esos mismos usuarios
        add_filter('ajax_query_attachments_args', array(__CLASS__, 'allow_view_all_media_for_modules'));

        // Ocultar la barra superior de WordPress (#wpadminbar) en el frontend según permisos y contexto de portal
        if ( ! is_admin() ) {
            add_filter( 'show_admin_bar', array( __CLASS__, 'filter_frontend_admin_bar' ), 999 );
        }

        // Hook AJAX para aplicar plantillas de perfiles predefinidos
        add_action('wp_ajax_aura_apply_profile_template', array(__CLASS__, 'ajax_apply_profile_template'));
    }
    
    /**
     * Registrar todas las capabilities en el sistema
     */
    public static function register_all_capabilities() {
        $capabilities = self::get_all_capabilities();
        
        // Agregar capabilities al rol de Administrador (solo las que aún no tiene)
        $admin_role = get_role('administrator');
        
        if ($admin_role) {
            foreach ($capabilities as $module => $caps) {
                foreach ($caps as $cap => $description) {
                    if ( ! isset( $admin_role->capabilities[ $cap ] ) ) {
                        $admin_role->add_cap( $cap );
                    }
                }
            }
        }
    }

    /**
     * Forzar asignación de capabilities faltantes al administrador,
     * independientemente del número de versión almacenado.
     * Se llama en cada carga del plugin para garantizar que nuevas
     * capabilities añadidas en actualizaciones siempre se registren.
     */
    public static function ensure_admin_capabilities() {
        $capabilities = self::get_all_capabilities();
        $admin_role   = get_role( 'administrator' );

        if ( ! $admin_role ) {
            return;
        }

        foreach ( $capabilities as $module => $caps ) {
            foreach ( $caps as $cap => $description ) {
                if ( ! isset( $admin_role->capabilities[ $cap ] ) ) {
                    $admin_role->add_cap( $cap );
                }
            }
        }
    }

    /**
     * Obtener la etiqueta legible de un rol en español
     *
     * @param string $role Nombre o slug del rol
     * @return string Etiqueta legible
     */
    public static function get_role_label( string $role ): string {
        $role = sanitize_key( $role );

        $role_labels = [
            'administrator'                 => __( 'Administrador', 'aura-suite' ),
            'editor'                        => __( 'Editor', 'aura-suite' ),
            'author'                        => __( 'Autor', 'aura-suite' ),
            'contributor'                   => __( 'Colaborador', 'aura-suite' ),
            'subscriber'                    => __( 'Suscriptor', 'aura-suite' ),
            // Roles y perfiles personalizados de Aura
            'aura_director'                 => __( 'Director', 'aura-suite' ),
            'aura_tesorero'                 => __( 'Tesorero', 'aura-suite' ),
            'aura_contador'                 => __( 'Contador', 'aura-suite' ),
            'aura_auditor'                  => __( 'Auditor', 'aura-suite' ),
            'aura_coordinador'              => __( 'Coordinador de Área', 'aura-suite' ),
            'aura_responsable'              => __( 'Responsable de Área', 'aura-suite' ),
            'aura_colaborador'              => __( 'Colaborador', 'aura-suite' ),
            'aura_operador'                 => __( 'Operador', 'aura-suite' ),
            'aura_viewer'                   => __( 'Observador', 'aura-suite' ),
            'treasury_assistant'            => __( 'Auxiliar Contable', 'aura-suite' ),
            'treasurer'                     => __( 'Tesorero / Administrador Financiero', 'aura-suite' ),
            'director'                      => __( 'Director General / Gerente', 'aura-suite' ),
            'auditor'                       => __( 'Auditor / Revisor Fiscal', 'aura-suite' ),
            'project_leader'                => __( 'Líder de Área / Coordinador', 'aura-suite' ),
            'logistics_manager'             => __( 'Coordinador de Logística y Flota', 'aura-suite' ),
            'academic_coordinator'          => __( 'Coordinador Académico', 'aura-suite' ),
            'academic_teacher'              => __( 'Profesor / Docente', 'aura-suite' ),
            'academic_schedule_coordinator' => __( 'Coordinador de Horarios y Aulas', 'aura-suite' ),
            'academic_director'             => __( 'Director Académico', 'aura-suite' ),
            'academic_student'              => __( 'Estudiante / Alumno', 'aura-suite' ),
            'student'                       => __( 'Estudiante', 'aura-suite' ),
            'librarian'                     => __( 'Bibliotecario / Documental', 'aura-suite' ),
            'docverify_administrator'       => __( 'Secretario General / Administrador Documental', 'aura-suite' ),
            'docverify_issuer'              => __( 'Emisor / Operador de Cartas y QR', 'aura-suite' ),
            'docverify_auditor'             => __( 'Verificador y Auditor Documental', 'aura-suite' ),
            'field_operator'                => __( 'Operador de Campo', 'aura-suite' ),
            'volunteer'                     => __( 'Voluntario', 'aura-suite' ),
            'intern'                        => __( 'Pasante / Practicante', 'aura-suite' ),
            'participant'                   => __( 'Participante', 'aura-suite' ),
        ];

        if ( isset( $role_labels[ $role ] ) ) {
            return $role_labels[ $role ];
        }

        // Si WordPress conoce el rol mediante translate_user_role
        global $wp_roles;
        if ( isset( $wp_roles->role_names[ $role ] ) ) {
            return translate_user_role( $wp_roles->role_names[ $role ] );
        }

        return ucwords( str_replace( [ 'aura_', 'academic_', '_', '-' ], [ '', '', ' ', ' ' ], $role ) );
    }
    
    /**
     * Verificar y agregar capabilities si es necesario
     */
    public static function maybe_add_capabilities() {
        $version_option = 'aura_capabilities_version';
        $current_version = get_option($version_option, '0');
        
        // Solo agregar si no se han registrado o si hay nueva versión
        if (version_compare($current_version, AURA_VERSION, '<')) {
            self::register_all_capabilities();
            update_option($version_option, AURA_VERSION);
        }
    }
    
    /**
     * Obtener todas las capabilities organizadas por módulo
     * 
     * @return array Array de capabilities por módulo
     */
    public static function get_all_capabilities() {
        return array(
            'finance' => array(
                'aura_finance_create'      => __('Crear transacciones financieras', 'aura-suite'),
                'aura_finance_edit_own'    => __('Editar propias transacciones', 'aura-suite'),
                'aura_finance_edit_all'    => __('Editar todas las transacciones', 'aura-suite'),
                'aura_finance_delete_own'  => __('Eliminar propias transacciones', 'aura-suite'),
                'aura_finance_delete_all'  => __('Eliminar cualquier transacción', 'aura-suite'),
                'aura_finance_approve'     => __('Aprobar/rechazar gastos', 'aura-suite'),
                'aura_finance_view_own'    => __('Ver solo transacciones propias', 'aura-suite'),
                'aura_finance_view_all'    => __('Ver todas las transacciones', 'aura-suite'),
                'aura_finance_charts'      => __('Ver gráficos financieros', 'aura-suite'),
                'aura_finance_export'      => __('Exportar reportes financieros', 'aura-suite'),
                'aura_finance_category_manage' => __('Gestionar categorías de gastos/ingresos (ej: Suministros, Salarios)', 'aura-suite'),
                'aura_finance_bulk_edit'       => __('Edición masiva de transacciones (cambiar en lote área, método de pago, vinculado, creador o categoría)', 'aura-suite'),
                // Fase 6: Vinculación de Usuarios
                'aura_finance_link_user'           => __('Vincular usuario del sistema a una transacción', 'aura-suite'),
                'aura_finance_user_ledger'         => __('Ver libro mayor agrupado por usuario', 'aura-suite'),
                'aura_finance_view_user_summary'   => __('Ver propio dashboard financiero personal', 'aura-suite'),
                'aura_finance_view_others_summary' => __('Ver dashboard financiero de otros usuarios', 'aura-suite'),
                // Herramientas Avanzadas, Auditoría e Integraciones Contables
                'aura_finance_integrations'        => __('Gestionar integraciones contables (QuickBooks, SAP, Contabilidad MX, Excel XML)', 'aura-suite'),
                'aura_finance_audit'               => __('Ver y auditar logs de trazabilidad financiera', 'aura-suite'),
                'aura_finance_import'              => __('Importar transacciones desde archivos CSV / Excel', 'aura-suite'),
                'aura_finance_budgets'             => __('Gestionar presupuestos y techos de gasto por área', 'aura-suite'),
                'aura_finance_tags'                => __('Gestionar y fusionar etiquetas de transacciones', 'aura-suite'),
                'aura_finance_accounts_manage'     => __('Gestionar cuentas bancarias, números de cuenta y cajas', 'aura-suite'),
                'aura_finance_accounts_view_balances' => __('Ver saldos y totales de cuentas bancarias y cajas', 'aura-suite'),
                'aura_finance_petty_cash_approve'  => __('Aprobar / rechazar gastos de caja chica', 'aura-suite'),
                // Operaciones y Auditoría de Cambio de Divisas (Compra y Venta)
                'aura_finance_exchange_view'       => __('Ver historial y auditoría de cambio de divisas', 'aura-suite'),
                'aura_finance_exchange_create'     => __('Realizar y registrar operaciones de cambio de divisas', 'aura-suite'),
                'aura_finance_exchange_edit'       => __('Editar notas y referencias de operaciones de cambio de divisas', 'aura-suite'),
                'aura_finance_exchange_delete'     => __('Anular y revertir operaciones de cambio de divisas', 'aura-suite'),
            ),
            'vehicles' => array(
                'aura_vehicles_create'          => __('Crear/registrar vehículos', 'aura-suite'),
                'aura_vehicles_edit'            => __('Editar vehículos', 'aura-suite'),
                'aura_vehicles_delete'          => __('Eliminar vehículos', 'aura-suite'),
                'aura_vehicles_exits_create'    => __('Registrar salidas', 'aura-suite'),
                'aura_vehicles_exits_edit_own'  => __('Editar propias salidas', 'aura-suite'),
                'aura_vehicles_exits_edit_all'  => __('Editar todas las salidas', 'aura-suite'),
                'aura_vehicles_exits_delete_own'=> __('Eliminar propias salidas', 'aura-suite'),
                'aura_vehicles_exits_delete_all'=> __('Eliminar todas las salidas', 'aura-suite'),
                'aura_vehicles_km_update'       => __('Actualizar kilometraje', 'aura-suite'),
                'aura_vehicles_view_all'        => __('Ver todos los vehículos', 'aura-suite'),
                'aura_vehicles_reports'         => __('Ver reportes de vehículos', 'aura-suite'),
                'aura_vehicles_alerts'          => __('Recibir alertas de mantenimiento', 'aura-suite'),
                'aura_vehicles_audit'           => __('Ver auditoría de vehículos', 'aura-suite'),
                'aura_vehicles_settings'        => __('Configurar módulo de vehículos', 'aura-suite'),
            ),
            'forms' => array(
                'aura_forms_submit'             => __('Llenar formularios', 'aura-suite'),
                'aura_forms_create'             => __('Crear formularios', 'aura-suite'),
                'aura_forms_edit'               => __('Editar formularios', 'aura-suite'),
                'aura_forms_delete'             => __('Eliminar formularios', 'aura-suite'),
                'aura_forms_view_responses_own' => __('Ver respuestas propias', 'aura-suite'),
                'aura_forms_view_responses_all' => __('Ver todas las respuestas', 'aura-suite'),
                'aura_forms_export'             => __('Exportar respuestas', 'aura-suite'),
                'aura_forms_analytics'          => __('Ver análisis y gráficos de encuestas', 'aura-suite'),
                'aura_forms_assign'             => __('Asignar encuestas a estudiantes', 'aura-suite'),
                'aura_forms_enrollment_review'  => __('Revisar postulantes de inscripción', 'aura-suite'),
                'aura_forms_settings'           => __('Configurar el módulo de formularios', 'aura-suite'),
                'aura_forms_reports'            => __('Ver reportes de formularios', 'aura-suite'),
            ),
            'electricity' => array(
                'aura_electric_reading_create'     => __('Registrar lecturas', 'aura-suite'),
                'aura_electric_reading_edit_own'   => __('Editar propias lecturas', 'aura-suite'),
                'aura_electric_reading_edit_all'   => __('Editar todas las lecturas', 'aura-suite'),
                'aura_electric_reading_delete'     => __('Eliminar lecturas', 'aura-suite'),
                'aura_electric_view_dashboard'     => __('Ver dashboard de consumo', 'aura-suite'),
                'aura_electric_view_charts'        => __('Ver gráficos de tendencias', 'aura-suite'),
                'aura_electric_alerts_receive'     => __('Recibir alertas de consumo alto', 'aura-suite'),
                'aura_electric_thresholds_config'  => __('Configurar umbrales de alerta', 'aura-suite'),
                'aura_electric_export'             => __('Exportar datos de consumo', 'aura-suite'),
            ),
            // Módulo de Biblioteca
            'library' => array(
                'aura_library_access'           => __('Acceder al módulo de biblioteca', 'aura-suite'),
                'aura_library_create'           => __('Agregar libros al catálogo', 'aura-suite'),
                'aura_library_edit'             => __('Editar información de libros', 'aura-suite'),
                'aura_library_delete'           => __('Eliminar libros del catálogo', 'aura-suite'),
                'aura_library_view_catalog'     => __('Ver catálogo completo de libros', 'aura-suite'),
                'aura_library_loan_create'      => __('Registrar préstamo de libro', 'aura-suite'),
                'aura_library_loan_return'      => __('Registrar devolución de libro', 'aura-suite'),
                'aura_library_loan_extend'      => __('Extender plazo de préstamo', 'aura-suite'),
                'aura_library_loan_edit'        => __('Editar datos de un préstamo', 'aura-suite'),
                'aura_library_loan_delete'      => __('Cancelar/eliminar un préstamo', 'aura-suite'),
                'aura_library_view_loans_own'   => __('Ver solo préstamos propios', 'aura-suite'),
                'aura_library_view_loans_all'   => __('Ver todos los préstamos activos', 'aura-suite'),
                'aura_library_reports'          => __('Ver reportes de biblioteca', 'aura-suite'),
                'aura_library_alerts'           => __('Recibir alertas de devoluciones vencidas', 'aura-suite'),
                'aura_library_settings'         => __('Configurar módulo de biblioteca', 'aura-suite'),
                'aura_library_audit'            => __('Ver auditoría de biblioteca', 'aura-suite'),
            ),
            'admin' => array(
                'aura_admin_users_create'       => __('Crear nuevos usuarios (como suscriptor)', 'aura-suite'),
                'aura_admin_users_manage'       => __('Gestionar usuarios existentes', 'aura-suite'),
                'aura_admin_permissions_assign' => __('Asignar permisos a usuarios', 'aura-suite'),
                'aura_admin_settings'           => __('Configurar sistema', 'aura-suite'),
                'aura_admin_gdrive_config'      => __('Configurar y probar conexión con Google Drive', 'aura-suite'),
                'aura_admin_notifications_view' => __('Ver centro de notificaciones y alertas globales', 'aura-suite'),
                'aura_admin_modules_enable'     => __('Activar/desactivar módulos', 'aura-suite'),
                'aura_admin_backup'             => __('Gestionar backups', 'aura-suite'),
                'aura_admin_logs'               => __('Ver logs de auditoría', 'aura-suite'),
            ),
            // Directorio Maestro de Terceros y Empresas
            'third_parties' => array(
                'aura_third_parties_view'           => __('Ver directorio de terceros y empresas', 'aura-suite'),
                'aura_third_parties_create'         => __('Registrar nuevos terceros y empresas', 'aura-suite'),
                'aura_third_parties_edit'           => __('Editar terceros y empresas', 'aura-suite'),
                'aura_third_parties_delete'         => __('Eliminar/desactivar terceros y empresas', 'aura-suite'),
                'aura_third_parties_create_wp_user' => __('Crear usuarios de WordPress (Suscriptor) desde Terceros', 'aura-suite'),
            ),
            // Fase 7 — Módulo de Áreas y Programas
            'areas' => array(
                'aura_areas_manage'             => __('Gestionar áreas y programas', 'aura-suite'),
                'aura_areas_types_manage'       => __('Gestionar tipos de área', 'aura-suite'),
                'aura_areas_view_all'           => __('Ver todas las áreas', 'aura-suite'),
                'aura_areas_view_own'           => __('Ver solo área asignada como responsable', 'aura-suite'),
                'aura_areas_budget_manage'      => __('Gestionar presupuesto de área', 'aura-suite'),
                'aura_areas_budget_view'        => __('Ver presupuesto de área', 'aura-suite'),
                'aura_areas_assign_user'        => __('Asignar responsable a área', 'aura-suite'),
                'aura_areas_forms_manage'       => __('Crear formularios propios del área', 'aura-suite'),
                'aura_areas_enrollment_manage'  => __('Gestionar inscripciones del área', 'aura-suite'),
            ),
            // Módulo de Inventario y Mantenimientos
            'inventory' => array(
                'aura_inventory_create'               => __('Crear/registrar equipos y herramientas', 'aura-suite'),
                'aura_inventory_edit'                 => __('Editar datos de equipos', 'aura-suite'),
                'aura_inventory_delete'               => __('Eliminar equipos del inventario', 'aura-suite'),
                'aura_inventory_view_all'             => __('Ver todo el inventario', 'aura-suite'),
                'aura_inventory_checkout'             => __('Registrar préstamo/salida de equipos', 'aura-suite'),
                'aura_inventory_checkin'              => __('Registrar devolución de equipos', 'aura-suite'),
                'aura_inventory_loan_edit'             => __('Editar registros de préstamos', 'aura-suite'),
                'aura_inventory_loan_delete'           => __('Eliminar registros de préstamos', 'aura-suite'),
                'aura_inventory_maintenance_create'   => __('Registrar mantenimiento realizado', 'aura-suite'),
                'aura_inventory_maintenance_edit'     => __('Editar registros de mantenimiento', 'aura-suite'),
                'aura_inventory_maintenance_delete'   => __('Eliminar registros de mantenimiento', 'aura-suite'),
                'aura_inventory_maintenance_schedule' => __('Configurar calendarios de mantenimiento', 'aura-suite'),
                'aura_inventory_maintenance_view'     => __('Ver historial de mantenimientos', 'aura-suite'),
                'aura_inventory_maintenance_alerts'   => __('Recibir notificaciones de mantenimientos', 'aura-suite'),
                'aura_inventory_maintenance_external' => __('Registrar servicios en talleres externos', 'aura-suite'),
                'aura_inventory_stock_min'            => __('Configurar stock mínimo y alertas', 'aura-suite'),
                'aura_inventory_reports'              => __('Ver reportes de disponibilidad y uso', 'aura-suite'),
                'aura_inventory_categories'           => __('Gestionar categorías de inventario', 'aura-suite'),
                'aura_inventory_cost_tracking'        => __('Ver costos de mantenimiento por equipo', 'aura-suite'),
                'aura_inventory_lifecycle'            => __('Ver vida útil y depreciación de equipos', 'aura-suite'),
            ),
            // Módulo de Certificados y Diplomas
            'certificates' => array(
                'aura_cert_template_view'     => __('Ver plantillas de certificados', 'aura-suite'),
                'aura_cert_template_create'   => __('Crear nuevas plantillas de diseño', 'aura-suite'),
                'aura_cert_template_edit'     => __('Editar plantillas existentes', 'aura-suite'),
                'aura_cert_template_delete'   => __('Eliminar plantillas (solo admin)', 'aura-suite'),
                'aura_cert_issue'             => __('Emitir certificados a estudiantes', 'aura-suite'),
                'aura_cert_revoke'            => __('Revocar certificados emitidos (solo admin)', 'aura-suite'),
                'aura_cert_view_all'          => __('Ver listado completo de certificados emitidos', 'aura-suite'),
                'aura_cert_download_any'      => __('Descargar PDF de cualquier estudiante', 'aura-suite'),
                'aura_cert_download_own'      => __('Descargar solo el propio certificado (estudiante)', 'aura-suite'),
                'aura_cert_signatures_manage' => __('Gestionar firmantes y sus firmas', 'aura-suite'),
                'aura_cert_verify_public'     => __('Verificar autenticidad vía página pública', 'aura-suite'),
                'aura_cert_settings'          => __('Configurar el módulo de certificados', 'aura-suite'),
                'aura_cert_reports'           => __('Ver reportes de certificados emitidos', 'aura-suite'),
            ),
            // Módulo de Validación Documental (Documentos Oficiales, Cartas de Invitación y QR)
            'docverify' => array(
                'aura_docverify_view_all'     => __('Ver listado completo de documentos verificables', 'aura-suite'),
                'aura_docverify_create'       => __('Registrar documentos y subir PDFs firmados', 'aura-suite'),
                'aura_docverify_edit'         => __('Editar vigencia y metadatos de documentos', 'aura-suite'),
                'aura_docverify_sign'         => __('Firmar documentos oficiales (Firmante autorizado en Validación Documental)', 'aura-suite'),
                'aura_docverify_download_pdf' => __('Descargar PDFs privados (original y sellado)', 'aura-suite'),
                'aura_docverify_revoke'       => __('Revocar o reactivar autenticidad de documentos', 'aura-suite'),
                'aura_docverify_delete'       => __('Eliminar registros documentales (solo admin)', 'aura-suite'),
                'aura_docverify_audit'        => __('Ver historial de auditoría y verificaciones QR', 'aura-suite'),
                'aura_docverify_settings'     => __('Configurar el módulo de validación documental', 'aura-suite'),
            ),
            // Módulo de Estudiantes e Inscripciones
            'students' => array(
                'aura_students_create'              => __('Crear/registrar estudiantes manualmente', 'aura-suite'),
                'aura_students_edit'                => __('Editar información de estudiantes', 'aura-suite'),
                'aura_students_delete'              => __('Eliminar estudiantes (solo admin)', 'aura-suite'),
                'aura_students_view_all'            => __('Ver todos los estudiantes', 'aura-suite'),
                'aura_students_view_own'            => __('Ver solo información propia (estudiante)', 'aura-suite'),
                'aura_students_approve'             => __('Aprobar/rechazar solicitudes de inscripción', 'aura-suite'),
                'aura_students_enrollments_manage'  => __('Gestionar inscripciones a cursos', 'aura-suite'),
                'aura_students_scholarships_view'   => __('Ver becas asignadas', 'aura-suite'),
                'aura_students_scholarships_assign' => __('Asignar/modificar becas', 'aura-suite'),
                'aura_students_payments_register'   => __('Registrar pagos de estudiantes', 'aura-suite'),
                'aura_students_payments_view_all'   => __('Ver estado de pagos de todos', 'aura-suite'),
                'aura_students_payments_view_own'   => __('Ver solo pagos propios (estudiante)', 'aura-suite'),
                'aura_students_quotas_config'       => __('Configurar esquemas de cuotas', 'aura-suite'),
                'aura_students_status_view'         => __('Ver estado paz y salvo', 'aura-suite'),
                'aura_students_courses_manage'      => __('Crear y gestionar cursos/programas', 'aura-suite'),
                'aura_students_reports'             => __('Ver reportes de inscripciones y pagos', 'aura-suite'),
                'aura_students_settings'            => __('Configurar el módulo de estudiantes', 'aura-suite'),
            ),
            // Módulo de Calendario y Horarios Académicos
            'calendar' => array(
                'aura_cal_view_calendar'    => __('Ver calendario de clases y actividades', 'aura-suite'),
                'aura_cal_manage_calendar'  => __('Crear y editar clases y eventos del calendario', 'aura-suite'),
                'aura_cal_create_events'    => __('Crear y programar eventos del calendario', 'aura-suite'),
                'aura_cal_delete_events'    => __('Eliminar eventos del calendario (solo admin)', 'aura-suite'),
                'aura_cal_manage_programs'  => __('Crear y gestionar programas de capacitación y materias', 'aura-suite'),
                'aura_cal_view_programs'    => __('Ver programas de capacitación y materias', 'aura-suite'),
                'aura_cal_delete_programs'  => __('Eliminar programas y materias académicas', 'aura-suite'),
                'aura_cal_sync_gcal'        => __('Sincronizar eventos con Google Calendar', 'aura-suite'),
                'aura_cal_view_attendance'  => __('Ver registros de asistencia', 'aura-suite'),
                'aura_cal_take_attendance'  => __('Tomar y actualizar asistencia de estudiantes', 'aura-suite'),
                'aura_cal_view_grades'      => __('Ver calificaciones y notas de estudiantes', 'aura-suite'),
                'aura_cal_manage_grades'    => __('Calificar y registrar notas de estudiantes', 'aura-suite'),
                'aura_cal_delete_grades'    => __('Eliminar calificaciones y notas registradas', 'aura-suite'),
                'aura_cal_view_tasks'       => __('Ver tareas y asignaciones académicas', 'aura-suite'),
                'aura_cal_manage_tasks'     => __('Crear y gestionar tareas y asignaciones', 'aura-suite'),
                'aura_cal_delete_tasks'     => __('Eliminar tareas y asignaciones académicas', 'aura-suite'),
                'aura_cal_submit_tasks'     => __('Entregar tareas académicas (estudiantes)', 'aura-suite'),
                'aura_cal_grade_tasks'      => __('Revisar y calificar entregas de tareas', 'aura-suite'),
                'aura_cal_view_own'         => __('Ver únicamente clases/eventos propios asignados', 'aura-suite'),
                'aura_cal_portal_view_all'  => __('Portal Docente: Alternar entre todo el calendario y solo mis clases', 'aura-suite'),
                'aura_cal_manage_settings'  => __('Configurar módulo de calendario y sincronización GCal', 'aura-suite'),
            ),
            // Módulo de Contactos y Directorio Maestro
            'contacts' => array(
                'aura_contacts_view'           => __('Ver directorio de contactos', 'aura-suite'),
                'aura_contacts_create'         => __('Crear nuevos contactos', 'aura-suite'),
                'aura_contacts_edit'           => __('Editar contactos existentes', 'aura-suite'),
                'aura_contacts_delete'         => __('Eliminar/archivar contactos', 'aura-suite'),
                'aura_contacts_sync_google'    => __('Iniciar sincronización con Google Contacts', 'aura-suite'),
                'aura_contacts_manage_google'  => __('Conectar/desconectar cuenta de Google y credenciales OAuth', 'aura-suite'),
                'aura_contacts_import'         => __('Importar contactos desde CSV o Google', 'aura-suite'),
                'aura_contacts_export'         => __('Exportar directorio de contactos a CSV o vCard', 'aura-suite'),
                'aura_contacts_view_financial' => __('Ver historial financiero vinculado del contacto', 'aura-suite'),
                'aura_contacts_merge'          => __('Fusionar contactos duplicados', 'aura-suite'),
            ),
            // Módulo de Academia LMS (E-Learning)
            'academy' => array(
                'aura_academy_view'               => __('Ver cursos y catálogo de Academia LMS', 'aura-suite'),
                'aura_academy_manage_courses'     => __('Crear y gestionar cursos, secciones, lecciones y contenido LMS', 'aura-suite'),
                'aura_academy_manage_students'    => __('Gestionar matrículas, progreso y aprobaciones de alumnos en Academia LMS', 'aura-suite'),
                'aura_academy_manage_instructors' => __('Gestionar instructores, aprobaciones y comisiones en Academia LMS', 'aura-suite'),
                'aura_academy_grade'              => __('Calificar tareas, quizzes y evaluaciones en Academia LMS', 'aura-suite'),
                'aura_academy_reports'            => __('Ver y exportar reportes analíticos de Academia LMS', 'aura-suite'),
                'aura_academy_settings'           => __('Configurar el módulo Academia LMS', 'aura-suite'),
                'aura_academy_learn'              => __('Acceder al Aula Virtual y cursar lecciones como estudiante', 'aura-suite'),
            ),
        );
    }
    
    /**
     * Obtener capabilities agrupadas para la UI de permisos
     * 
     * @return array Array con información detallada de capabilities
     */
    public static function get_capabilities_for_ui() {
        return array(
            // ═══════════════════════════════════════════════════════════════
            // GRUPO 1: 👑 ADMINISTRACIÓN Y GOBIERNO GLOBAL
            // ═══════════════════════════════════════════════════════════════
            array(
                'group'        => 'admin',
                'module'       => 'admin',
                'icon'         => '⚙️',
                'title'        => __('MÓDULO: ADMINISTRACIÓN Y SISTEMA', 'aura-suite'),
                'capabilities' => array(
                    'aura_admin_users_manage'       => array('label' => __('Gestionar usuarios existentes', 'aura-suite'), 'code' => 'users_manage'),
                    'aura_admin_users_create'       => array('label' => __('Crear nuevos usuarios (suscriptor)', 'aura-suite'), 'code' => 'users_create', 'star' => true),
                    'aura_admin_permissions_assign' => array('label' => __('Asignar permisos a usuarios', 'aura-suite'), 'code' => 'permissions_assign', 'star' => true),
                    'aura_admin_settings'           => array('label' => __('Configuración general del sistema', 'aura-suite'), 'code' => 'settings'),
                    'aura_admin_gdrive_config'      => array('label' => __('Configurar y probar Google Drive', 'aura-suite'), 'code' => 'gdrive_config', 'star' => true),
                    'aura_admin_notifications_view' => array('label' => __('Centro de notificaciones y alertas', 'aura-suite'), 'code' => 'notifications_view'),
                    'aura_admin_modules_enable'     => array('label' => __('Activar / desactivar módulos', 'aura-suite'), 'code' => 'modules_enable', 'star' => true),
                    'aura_admin_backup'             => array('label' => __('Gestionar copias de seguridad (backups)', 'aura-suite'), 'code' => 'backup', 'star' => true),
                    'aura_admin_logs'               => array('label' => __('Ver logs de auditoría global', 'aura-suite'), 'code' => 'logs'),
                ),
            ),
            array(
                'group'        => 'admin',
                'module'       => 'areas',
                'icon'         => '🏛️',
                'title'        => __('MÓDULO: ÁREAS Y PROGRAMAS', 'aura-suite'),
                'capabilities' => array(
                    'aura_areas_view_own'          => array('label' => __('Ver solo área asignada como responsable', 'aura-suite'), 'code' => 'view_own'),
                    'aura_areas_view_all'          => array('label' => __('Ver todas las áreas y programas', 'aura-suite'), 'code' => 'view_all'),
                    'aura_areas_budget_view'       => array('label' => __('Ver presupuesto del área', 'aura-suite'), 'code' => 'budget_view'),
                    'aura_areas_forms_manage'      => array('label' => __('Crear formularios propios del área', 'aura-suite'), 'code' => 'forms_manage'),
                    'aura_areas_enrollment_manage' => array('label' => __('Gestionar inscripciones del área', 'aura-suite'), 'code' => 'enrollment_manage'),
                    'aura_areas_assign_user'       => array('label' => __('Asignar responsable / director a área', 'aura-suite'), 'code' => 'assign_user'),
                    'aura_areas_budget_manage'     => array('label' => __('Gestionar presupuesto de área', 'aura-suite'), 'code' => 'budget_manage'),
                    'aura_areas_types_manage'      => array('label' => __('Gestionar tipos y sedes de área', 'aura-suite'), 'code' => 'types_manage'),
                    'aura_areas_manage'            => array('label' => __('Administración total de áreas y programas', 'aura-suite'), 'code' => 'manage', 'star' => true),
                ),
            ),
            array(
                'group'        => 'admin',
                'module'       => 'third_parties',
                'icon'         => '👥',
                'title'        => __('MÓDULO: TERCEROS Y EMPRESAS', 'aura-suite'),
                'capabilities' => array(
                    'aura_third_parties_view'   => array('label' => __('Ver directorio de terceros y empresas', 'aura-suite'), 'code' => 'view_all'),
                    'aura_third_parties_create' => array('label' => __('Crear/registrar terceros y empresas', 'aura-suite'), 'code' => 'create'),
                    'aura_third_parties_edit'   => array('label' => __('Editar terceros y empresas', 'aura-suite'), 'code' => 'edit'),
                    'aura_third_parties_delete'         => array('label' => __('Eliminar/desactivar terceros y empresas', 'aura-suite'), 'code' => 'delete', 'star' => true),
                    'aura_third_parties_create_wp_user' => array('label' => __('Crear usuarios de WordPress (Suscriptor) desde Terceros', 'aura-suite'), 'code' => 'create_wp_user', 'star' => true),
                ),
            ),

            // ═══════════════════════════════════════════════════════════════
            // GRUPO 2: 💰 GESTIÓN FINANCIERA Y CONTABLE
            // ═══════════════════════════════════════════════════════════════
            array(
                'group'        => 'finance',
                'module'       => 'finance',
                'icon'         => '💰',
                'title'        => __('MÓDULO: FINANZAS Y TESORERÍA', 'aura-suite'),
                'capabilities' => array(
                    'aura_finance_view_own'            => array('label' => __('Ver solo transacciones propias', 'aura-suite'), 'code' => 'view_own'),
                    'aura_finance_view_all'            => array('label' => __('Ver todas las transacciones', 'aura-suite'), 'code' => 'view_all'),
                    'aura_finance_view_user_summary'   => array('label' => __('Ver mi dashboard financiero personal', 'aura-suite'), 'code' => 'view_user_summary'),
                    'aura_finance_view_others_summary' => array('label' => __('Ver dashboard financiero de otros usuarios', 'aura-suite'), 'code' => 'view_others_summary', 'star' => true),
                    'aura_finance_charts'              => array('label' => __('Ver gráficos financieros', 'aura-suite'), 'code' => 'charts'),
                    'aura_finance_export'              => array('label' => __('Exportar reportes contables', 'aura-suite'), 'code' => 'export'),
                    'aura_finance_user_ledger'         => array('label' => __('Ver libro mayor por usuario', 'aura-suite'), 'code' => 'user_ledger'),
                    'aura_finance_create'              => array('label' => __('Registrar nuevas transacciones', 'aura-suite'), 'code' => 'create'),
                    'aura_finance_link_user'           => array('label' => __('Vincular usuario a transacción', 'aura-suite'), 'code' => 'link_user'),
                    'aura_finance_edit_own'            => array('label' => __('Editar transacciones propias', 'aura-suite'), 'code' => 'edit_own'),
                    'aura_finance_edit_all'            => array('label' => __('Editar todas las transacciones', 'aura-suite'), 'code' => 'edit_all'),
                    'aura_finance_bulk_edit'           => array('label' => __('Edición masiva de transacciones (en lote)', 'aura-suite'), 'code' => 'bulk_edit'),
                    'aura_finance_approve'             => array('label' => __('Aprobar / rechazar gastos', 'aura-suite'), 'code' => 'approve', 'star' => true),
                    'aura_finance_category_manage'     => array('label' => __('Gestionar categorías de gastos/ingresos', 'aura-suite'), 'code' => 'category_manage'),
                    'aura_finance_integrations'        => array('label' => __('Integraciones contables (QuickBooks, SAP, MX, Excel)', 'aura-suite'), 'code' => 'integrations', 'star' => true),
                    'aura_finance_audit'               => array('label' => __('Ver trazabilidad y auditoría contable', 'aura-suite'), 'code' => 'audit', 'star' => true),
                    'aura_finance_import'              => array('label' => __('Importar transacciones desde CSV / Excel', 'aura-suite'), 'code' => 'import', 'star' => true),
                    'aura_finance_budgets'             => array('label' => __('Gestionar presupuestos y techos de gasto', 'aura-suite'), 'code' => 'budgets'),
                    'aura_finance_tags'                => array('label' => __('Gestionar etiquetas clasificatorias', 'aura-suite'), 'code' => 'tags'),
                    'aura_finance_accounts_view_balances' => array('label' => __('Ver saldos y totales de cuentas bancarias y cajas', 'aura-suite'), 'code' => 'accounts_view_balances', 'star' => true),
                    'aura_finance_accounts_manage'     => array('label' => __('Gestionar cuentas bancarias y cajas', 'aura-suite'), 'code' => 'accounts_manage', 'star' => true),
                    'aura_finance_petty_cash_approve'  => array('label' => __('Aprobar / rechazar gastos de caja chica', 'aura-suite'), 'code' => 'petty_cash_approve', 'star' => true),
                    'aura_finance_delete_own'          => array('label' => __('Eliminar transacciones propias', 'aura-suite'), 'code' => 'delete_own'),
                    'aura_finance_delete_all'          => array('label' => __('Eliminar cualquier transacción', 'aura-suite'), 'code' => 'delete_all', 'star' => true),
                ),
            ),

            // ═══════════════════════════════════════════════════════════════
            // GRUPO 3: 🎓 ACADÉMICO, INSCRIPCIONES Y FORMULARIOS
            // ═══════════════════════════════════════════════════════════════
            array(
                'group'        => 'academic',
                'module'       => 'students',
                'icon'         => '🎓',
                'title'        => __('MÓDULO: ESTUDIANTES E INSCRIPCIONES', 'aura-suite'),
                'capabilities' => array(
                    'aura_students_view_own'            => array('label' => __('Ver solo información propia (estudiante)', 'aura-suite'), 'code' => 'view_own'),
                    'aura_students_view_all'            => array('label' => __('Ver todos los estudiantes', 'aura-suite'), 'code' => 'view_all'),
                    'aura_students_status_view'         => array('label' => __('Ver estado y paz y salvo', 'aura-suite'), 'code' => 'status_view'),
                    'aura_students_scholarships_view'   => array('label' => __('Ver becas asignadas', 'aura-suite'), 'code' => 'scholarships_view'),
                    'aura_students_payments_view_own'   => array('label' => __('Ver solo pagos propios', 'aura-suite'), 'code' => 'payments_view_own'),
                    'aura_students_payments_view_all'   => array('label' => __('Ver pagos de todos los estudiantes', 'aura-suite'), 'code' => 'payments_view_all'),
                    'aura_students_reports'             => array('label' => __('Ver reportes de inscripciones y pagos', 'aura-suite'), 'code' => 'reports'),
                    'aura_students_create'              => array('label' => __('Registrar nuevos estudiantes', 'aura-suite'), 'code' => 'create'),
                    'aura_students_payments_register'   => array('label' => __('Registrar pagos de estudiantes', 'aura-suite'), 'code' => 'payments_register'),
                    'aura_students_enrollments_manage'  => array('label' => __('Gestionar inscripciones a cursos', 'aura-suite'), 'code' => 'enrollments_manage'),
                    'aura_students_courses_manage'      => array('label' => __('Gestionar cursos y programas', 'aura-suite'), 'code' => 'courses_manage'),
                    'aura_students_edit'                => array('label' => __('Editar información de estudiantes', 'aura-suite'), 'code' => 'edit'),
                    'aura_students_approve'             => array('label' => __('Aprobar / rechazar solicitudes', 'aura-suite'), 'code' => 'approve', 'star' => true),
                    'aura_students_scholarships_assign' => array('label' => __('Asignar / modificar becas', 'aura-suite'), 'code' => 'scholarships_assign', 'star' => true),
                    'aura_students_quotas_config'       => array('label' => __('Configurar esquemas de cuotas', 'aura-suite'), 'code' => 'quotas_config', 'star' => true),
                    'aura_students_settings'            => array('label' => __('Configurar el módulo de estudiantes', 'aura-suite'), 'code' => 'settings', 'star' => true),
                    'aura_students_delete'              => array('label' => __('Eliminar estudiantes', 'aura-suite'), 'code' => 'delete', 'star' => true),
                ),
            ),
            array(
                'group'        => 'academic',
                'module'       => 'calendar',
                'icon'         => '📅',
                'title'        => __('MÓDULO: CALENDARIO, CLASES Y HORARIOS', 'aura-suite'),
                'capabilities' => array(
                    'aura_cal_view_calendar'   => array('label' => __('Ver calendario de clases y actividades', 'aura-suite'), 'code' => 'view_calendar'),
                    'aura_cal_view_own'         => array('label' => __('Ver solo clases/eventos propios asignados', 'aura-suite'), 'code' => 'view_own'),
                    'aura_cal_portal_view_all'  => array('label' => __('Portal Docente: Alternar entre todo el calendario y solo mis clases', 'aura-suite'), 'code' => 'portal_view_all'),
                    'aura_cal_create_events'    => array('label' => __('Crear y programar eventos del calendario', 'aura-suite'), 'code' => 'create_events'),
                    'aura_cal_manage_calendar' => array('label' => __('Crear y programar clases y eventos', 'aura-suite'), 'code' => 'manage_calendar'),
                    'aura_cal_delete_events'   => array('label' => __('Eliminar clases y eventos', 'aura-suite'), 'code' => 'delete_events', 'star' => true),
                    'aura_cal_view_programs'   => array('label' => __('Ver programas y materias académicas', 'aura-suite'), 'code' => 'view_programs'),
                    'aura_cal_manage_programs' => array('label' => __('Gestionar programas y materias', 'aura-suite'), 'code' => 'manage_programs'),
                    'aura_cal_delete_programs' => array('label' => __('Eliminar programas y materias', 'aura-suite'), 'code' => 'delete_programs', 'star' => true),
                    'aura_cal_view_attendance' => array('label' => __('Consultar registros de asistencia', 'aura-suite'), 'code' => 'view_attendance'),
                    'aura_cal_take_attendance' => array('label' => __('Tomar asistencia de estudiantes', 'aura-suite'), 'code' => 'take_attendance'),
                    'aura_cal_view_grades'     => array('label' => __('Ver calificaciones y notas', 'aura-suite'), 'code' => 'view_grades'),
                    'aura_cal_manage_grades'   => array('label' => __('Registrar y editar calificaciones', 'aura-suite'), 'code' => 'manage_grades'),
                    'aura_cal_delete_grades'   => array('label' => __('Eliminar calificaciones y notas', 'aura-suite'), 'code' => 'delete_grades', 'star' => true),
                    'aura_cal_view_tasks'      => array('label' => __('Ver tareas y asignaciones', 'aura-suite'), 'code' => 'view_tasks'),
                    'aura_cal_manage_tasks'    => array('label' => __('Crear y gestionar tareas', 'aura-suite'), 'code' => 'manage_tasks'),
                    'aura_cal_delete_tasks'    => array('label' => __('Eliminar tareas y asignaciones', 'aura-suite'), 'code' => 'delete_tasks', 'star' => true),
                    'aura_cal_submit_tasks'    => array('label' => __('Subir entregas de tareas (estudiantes)', 'aura-suite'), 'code' => 'submit_tasks'),
                    'aura_cal_grade_tasks'     => array('label' => __('Revisar y calificar tareas de alumnos', 'aura-suite'), 'code' => 'grade_tasks'),
                    'aura_cal_sync_gcal'       => array('label' => __('Sincronizar con Google Calendar', 'aura-suite'), 'code' => 'sync_gcal', 'star' => true),
                    'aura_cal_manage_settings' => array('label' => __('Configuración del módulo de calendario', 'aura-suite'), 'code' => 'settings', 'star' => true),
                ),
            ),
            array(
                'group'        => 'academic',
                'module'       => 'certificates',
                'icon'         => '🏅',
                'title'        => __('MÓDULO: CERTIFICADOS Y DIPLOMAS', 'aura-suite'),
                'capabilities' => array(
                    'aura_cert_view_all'          => array('label' => __('Ver listado de certificados emitidos', 'aura-suite'), 'code' => 'view_all'),
                    'aura_cert_download_own'      => array('label' => __('Descargar certificado propio', 'aura-suite'), 'code' => 'download_own'),
                    'aura_cert_download_any'      => array('label' => __('Descargar PDF de cualquier estudiante', 'aura-suite'), 'code' => 'download_any'),
                    'aura_cert_template_view'     => array('label' => __('Ver plantillas de diseño', 'aura-suite'), 'code' => 'template_view'),
                    'aura_cert_reports'           => array('label' => __('Ver reportes de certificados', 'aura-suite'), 'code' => 'reports'),
                    'aura_cert_template_create'   => array('label' => __('Crear nuevas plantillas', 'aura-suite'), 'code' => 'template_create'),
                    'aura_cert_template_edit'     => array('label' => __('Editar plantillas de certificados', 'aura-suite'), 'code' => 'template_edit'),
                    'aura_cert_issue'             => array('label' => __('Emitir certificados a estudiantes', 'aura-suite'), 'code' => 'issue', 'star' => true),
                    'aura_cert_signatures_manage' => array('label' => __('Gestionar firmantes y sellos', 'aura-suite'), 'code' => 'signatures_manage', 'star' => true),
                    'aura_cert_settings'          => array('label' => __('Configuración del módulo de certificados', 'aura-suite'), 'code' => 'settings', 'star' => true),
                    'aura_cert_revoke'            => array('label' => __('Revocar certificados emitidos', 'aura-suite'), 'code' => 'revoke', 'star' => true),
                    'aura_cert_template_delete'   => array('label' => __('Eliminar plantillas', 'aura-suite'), 'code' => 'template_delete', 'star' => true),
                ),
            ),
            array(
                'group'        => 'academic',
                'module'       => 'forms',
                'icon'         => '📝',
                'title'        => __('MÓDULO: FORMULARIOS Y POSTULACIONES', 'aura-suite'),
                'capabilities' => array(
                    'aura_forms_submit'             => array('label' => __('Llenar formularios habilitados', 'aura-suite'), 'code' => 'submit'),
                    'aura_forms_view_responses_all' => array('label' => __('Ver todas las respuestas recibidas', 'aura-suite'), 'code' => 'view_all'),
                    'aura_forms_analytics'          => array('label' => __('Ver análisis y métricas de formularios', 'aura-suite'), 'code' => 'analytics'),
                    'aura_forms_export'             => array('label' => __('Exportar respuestas (Excel / CSV)', 'aura-suite'), 'code' => 'export'),
                    'aura_forms_reports'            => array('label' => __('Ver reportes de formularios', 'aura-suite'), 'code' => 'reports'),
                    'aura_forms_create'             => array('label' => __('Crear nuevos formularios', 'aura-suite'), 'code' => 'create'),
                    'aura_forms_edit'               => array('label' => __('Editar formularios existentes', 'aura-suite'), 'code' => 'edit'),
                    'aura_forms_assign'             => array('label' => __('Asignar encuestas a estudiantes/usuarios', 'aura-suite'), 'code' => 'assign'),
                    'aura_forms_enrollment_review'  => array('label' => __('Revisar postulantes de admisión', 'aura-suite'), 'code' => 'enrollment_review', 'star' => true),
                    'aura_forms_settings'           => array('label' => __('Configuración general del módulo', 'aura-suite'), 'code' => 'settings', 'star' => true),
                    'aura_forms_delete'             => array('label' => __('Eliminar formularios', 'aura-suite'), 'code' => 'delete', 'star' => true),
                ),
            ),
            array(
                'group'        => 'academic',
                'module'       => 'academy',
                'icon'         => '🏫',
                'title'        => __('MÓDULO: ACADEMIA LMS (E-LEARNING)', 'aura-suite'),
                'capabilities' => array(
                    'aura_academy_view'               => array('label' => __('Ver cursos y catálogo de Academia LMS', 'aura-suite'), 'code' => 'view'),
                    'aura_academy_learn'              => array('label' => __('Acceder al Aula Virtual y cursar lecciones', 'aura-suite'), 'code' => 'learn'),
                    'aura_academy_manage_courses'     => array('label' => __('Crear y gestionar cursos, currículum y lecciones', 'aura-suite'), 'code' => 'manage_courses', 'star' => true),
                    'aura_academy_manage_students'    => array('label' => __('Gestionar matrículas, progreso y aprobaciones', 'aura-suite'), 'code' => 'manage_students', 'star' => true),
                    'aura_academy_manage_instructors' => array('label' => __('Gestionar instructores y comisiones docentes', 'aura-suite'), 'code' => 'manage_instructors', 'star' => true),
                    'aura_academy_grade'              => array('label' => __('Calificar tareas, quizzes y evaluaciones', 'aura-suite'), 'code' => 'grade'),
                    'aura_academy_reports'            => array('label' => __('Ver y exportar reportes de Academia LMS', 'aura-suite'), 'code' => 'reports'),
                    'aura_academy_settings'           => array('label' => __('Configurar módulo Academia LMS', 'aura-suite'), 'code' => 'settings', 'star' => true),
                ),
            ),

            // ═══════════════════════════════════════════════════════════════
            // GRUPO 3B: 🛡️ VALIDACIÓN DOCUMENTAL, QR Y CONSULAR
            // ═══════════════════════════════════════════════════════════════
            array(
                'group'        => 'institutional',
                'module'       => 'docverify',
                'icon'         => '🛡️',
                'title'        => __('MÓDULO: VALIDACIÓN DOCUMENTAL (QR & CONSULAR)', 'aura-suite'),
                'capabilities' => array(
                    'aura_docverify_view_all'     => array('label' => __('Ver listado completo de documentos verificables', 'aura-suite'), 'code' => 'view_all'),
                    'aura_docverify_create'       => array('label' => __('Subir PDFs firmados y emitir QR/Folio', 'aura-suite'), 'code' => 'create', 'star' => true),
                    'aura_docverify_sign'         => array('label' => __('Firmar documentos oficiales (aparece como Firmante Autorizado)', 'aura-suite'), 'code' => 'sign', 'star' => true),
                    'aura_docverify_edit'         => array('label' => __('Editar metadatos, estadía y vigencia consular', 'aura-suite'), 'code' => 'edit'),
                    'aura_docverify_download_pdf' => array('label' => __('Descargar PDFs privados (original y sellado)', 'aura-suite'), 'code' => 'download_pdf'),
                    'aura_docverify_audit'        => array('label' => __('Ver auditoría de consultas QR y cotejos SHA-256', 'aura-suite'), 'code' => 'audit'),
                    'aura_docverify_revoke'       => array('label' => __('Revocar o reactivar autenticidad de documentos', 'aura-suite'), 'code' => 'revoke', 'star' => true),
                    'aura_docverify_settings'     => array('label' => __('Configurar Validación Documental (Drive, Folios y Sellos)', 'aura-suite'), 'code' => 'settings', 'star' => true),
                    'aura_docverify_delete'       => array('label' => __('Eliminar registros documentales (solo admin)', 'aura-suite'), 'code' => 'delete', 'star' => true),
                ),
            ),

            // ═══════════════════════════════════════════════════════════════
            // GRUPO 4: 📦 OPERACIONES, LOGÍSTICA Y RECURSOS
            // ═══════════════════════════════════════════════════════════════
            array(
                'group'        => 'operations',
                'module'       => 'inventory',
                'icon'         => '📦',
                'title'        => __('MÓDULO: INVENTARIO Y MANTENIMIENTOS', 'aura-suite'),
                'capabilities' => array(
                    'aura_inventory_view_all'             => array('label' => __('Ver todo el catálogo de inventario', 'aura-suite'), 'code' => 'view_all'),
                    'aura_inventory_maintenance_view'     => array('label' => __('Ver historial de mantenimientos', 'aura-suite'), 'code' => 'maint_view'),
                    'aura_inventory_cost_tracking'        => array('label' => __('Ver costos de mantenimiento por equipo', 'aura-suite'), 'code' => 'cost_tracking'),
                    'aura_inventory_lifecycle'            => array('label' => __('Ver vida útil y depreciación', 'aura-suite'), 'code' => 'lifecycle'),
                    'aura_inventory_reports'              => array('label' => __('Ver reportes de disponibilidad y uso', 'aura-suite'), 'code' => 'reports'),
                    'aura_inventory_maintenance_alerts'   => array('label' => __('Recibir alertas de mantenimiento', 'aura-suite'), 'code' => 'maint_alerts'),
                    'aura_inventory_create'               => array('label' => __('Registrar nuevos equipos y herramientas', 'aura-suite'), 'code' => 'create'),
                    'aura_inventory_checkout'             => array('label' => __('Registrar préstamo / salida de equipos', 'aura-suite'), 'code' => 'checkout'),
                    'aura_inventory_checkin'              => array('label' => __('Registrar devolución de equipos', 'aura-suite'), 'code' => 'checkin'),
                    'aura_inventory_loan_edit'            => array('label' => __('Editar registros de préstamos', 'aura-suite'), 'code' => 'loan_edit'),
                    'aura_inventory_maintenance_create'   => array('label' => __('Registrar mantenimiento realizado', 'aura-suite'), 'code' => 'maint_create'),
                    'aura_inventory_maintenance_edit'     => array('label' => __('Editar registros de mantenimiento', 'aura-suite'), 'code' => 'maint_edit'),
                    'aura_inventory_maintenance_external' => array('label' => __('Registrar servicios en talleres externos', 'aura-suite'), 'code' => 'maint_external'),
                    'aura_inventory_edit'                 => array('label' => __('Editar datos y fichas de equipos', 'aura-suite'), 'code' => 'edit'),
                    'aura_inventory_stock_min'            => array('label' => __('Configurar stock mínimo y alertas', 'aura-suite'), 'code' => 'stock_min'),
                    'aura_inventory_maintenance_schedule' => array('label' => __('Configurar calendarios de mantenimiento', 'aura-suite'), 'code' => 'maint_schedule', 'star' => true),
                    'aura_inventory_categories'           => array('label' => __('Gestionar categorías de inventario', 'aura-suite'), 'code' => 'categories', 'star' => true),
                    'aura_inventory_loan_delete'          => array('label' => __('Cancelar / eliminar préstamos', 'aura-suite'), 'code' => 'loan_delete'),
                    'aura_inventory_maintenance_delete'   => array('label' => __('Eliminar registros de mantenimiento', 'aura-suite'), 'code' => 'maint_delete'),
                    'aura_inventory_delete'               => array('label' => __('Eliminar equipos del inventario', 'aura-suite'), 'code' => 'delete', 'star' => true),
                ),
            ),
            array(
                'group'        => 'operations',
                'module'       => 'vehicles',
                'icon'         => '🚗',
                'title'        => __('MÓDULO: VEHÍCULOS Y FLOTA', 'aura-suite'),
                'capabilities' => array(
                    'aura_vehicles_view_all'         => array('label' => __('Ver todos los vehículos', 'aura-suite'), 'code' => 'view_all'),
                    'aura_vehicles_reports'          => array('label' => __('Ver reportes y estadísticas de flota', 'aura-suite'), 'code' => 'reports'),
                    'aura_vehicles_alerts'           => array('label' => __('Recibir alertas de mantenimiento', 'aura-suite'), 'code' => 'alerts'),
                    'aura_vehicles_create'           => array('label' => __('Crear/registrar vehículos', 'aura-suite'), 'code' => 'create'),
                    'aura_vehicles_exits_create'     => array('label' => __('Registrar salidas de vehículos', 'aura-suite'), 'code' => 'exits_create'),
                    'aura_vehicles_km_update'        => array('label' => __('Actualizar kilometraje y bitácora', 'aura-suite'), 'code' => 'km_update'),
                    'aura_vehicles_exits_edit_own'   => array('label' => __('Editar propias salidas registradas', 'aura-suite'), 'code' => 'exits_edit_own'),
                    'aura_vehicles_exits_edit_all'   => array('label' => __('Editar todas las salidas', 'aura-suite'), 'code' => 'exits_edit_all'),
                    'aura_vehicles_edit'             => array('label' => __('Editar información de vehículos', 'aura-suite'), 'code' => 'edit'),
                    'aura_vehicles_audit'            => array('label' => __('Ver auditoría y trazabilidad', 'aura-suite'), 'code' => 'audit', 'star' => true),
                    'aura_vehicles_settings'         => array('label' => __('Configurar módulo de vehículos', 'aura-suite'), 'code' => 'settings', 'star' => true),
                    'aura_vehicles_exits_delete_own' => array('label' => __('Eliminar propias salidas', 'aura-suite'), 'code' => 'exits_delete_own'),
                    'aura_vehicles_exits_delete_all' => array('label' => __('Eliminar cualquier salida', 'aura-suite'), 'code' => 'exits_delete_all', 'star' => true),
                    'aura_vehicles_delete'           => array('label' => __('Eliminar vehículos', 'aura-suite'), 'code' => 'delete', 'star' => true),
                ),
            ),
            array(
                'group'        => 'operations',
                'module'       => 'library',
                'icon'         => '📚',
                'title'        => __('MÓDULO: BIBLIOTECA Y PRÉSTAMOS', 'aura-suite'),
                'capabilities' => array(
                    'aura_library_access'         => array('label' => __('Acceder al módulo de biblioteca', 'aura-suite'), 'code' => 'access'),
                    'aura_library_view_catalog'   => array('label' => __('Ver catálogo bibliográfico', 'aura-suite'), 'code' => 'view_catalog'),
                    'aura_library_view_loans_own' => array('label' => __('Ver mis préstamos propios', 'aura-suite'), 'code' => 'view_loans_own'),
                    'aura_library_view_loans_all' => array('label' => __('Ver todos los préstamos activos', 'aura-suite'), 'code' => 'view_loans_all'),
                    'aura_library_reports'        => array('label' => __('Ver reportes de biblioteca', 'aura-suite'), 'code' => 'reports'),
                    'aura_library_alerts'         => array('label' => __('Recibir alertas de préstamos vencidos', 'aura-suite'), 'code' => 'alerts'),
                    'aura_library_create'         => array('label' => __('Agregar libros al catálogo', 'aura-suite'), 'code' => 'create'),
                    'aura_library_loan_create'    => array('label' => __('Registrar préstamos de libros', 'aura-suite'), 'code' => 'loan_create'),
                    'aura_library_loan_return'    => array('label' => __('Registrar devolución de libros', 'aura-suite'), 'code' => 'loan_return'),
                    'aura_library_loan_extend'    => array('label' => __('Extender plazo de préstamo', 'aura-suite'), 'code' => 'loan_extend'),
                    'aura_library_loan_edit'      => array('label' => __('Editar datos de un préstamo', 'aura-suite'), 'code' => 'loan_edit', 'star' => true),
                    'aura_library_edit'           => array('label' => __('Editar información de libros', 'aura-suite'), 'code' => 'edit'),
                    'aura_library_audit'          => array('label' => __('Ver auditoría de biblioteca', 'aura-suite'), 'code' => 'audit', 'star' => true),
                    'aura_library_settings'       => array('label' => __('Configurar módulo de biblioteca', 'aura-suite'), 'code' => 'settings', 'star' => true),
                    'aura_library_loan_delete'    => array('label' => __('Cancelar / eliminar préstamos', 'aura-suite'), 'code' => 'loan_delete', 'star' => true),
                    'aura_library_delete'         => array('label' => __('Eliminar libros del catálogo', 'aura-suite'), 'code' => 'delete', 'star' => true),
                ),
            ),
            array(
                'group'        => 'operations',
                'module'       => 'electricity',
                'icon'         => '⚡',
                'title'        => __('MÓDULO: ELECTRICIDAD Y CONSUMOS', 'aura-suite'),
                'capabilities' => array(
                    'aura_electric_view_dashboard'    => array('label' => __('Ver dashboard de consumo', 'aura-suite'), 'code' => 'view_dashboard'),
                    'aura_electric_view_charts'       => array('label' => __('Ver gráficos de tendencias', 'aura-suite'), 'code' => 'view_charts'),
                    'aura_electric_alerts_receive'    => array('label' => __('Recibir alertas de consumo alto', 'aura-suite'), 'code' => 'alerts_receive'),
                    'aura_electric_export'            => array('label' => __('Exportar datos de consumo', 'aura-suite'), 'code' => 'export'),
                    'aura_electric_reading_create'    => array('label' => __('Registrar lecturas de contador', 'aura-suite'), 'code' => 'reading_create'),
                    'aura_electric_reading_edit_own'  => array('label' => __('Editar propias lecturas', 'aura-suite'), 'code' => 'reading_edit_own'),
                    'aura_electric_reading_edit_all'  => array('label' => __('Editar todas las lecturas', 'aura-suite'), 'code' => 'reading_edit_all'),
                    'aura_electric_thresholds_config' => array('label' => __('Configurar umbrales de alerta', 'aura-suite'), 'code' => 'thresholds_config', 'star' => true),
                    'aura_electric_reading_delete'    => array('label' => __('Eliminar lecturas registradas', 'aura-suite'), 'code' => 'reading_delete', 'star' => true),
                ),
            ),
            array(
                'group'        => 'stakeholders',
                'module'       => 'contacts',
                'icon'         => '📇',
                'title'        => __('MÓDULO: CONTACTOS Y GOOGLE SYNC', 'aura-suite'),
                'capabilities' => array(
                    'aura_contacts_view'           => array('label' => __('Ver directorio maestro de contactos', 'aura-suite'), 'code' => 'contacts_view'),
                    'aura_contacts_create'         => array('label' => __('Crear nuevos contactos', 'aura-suite'), 'code' => 'contacts_create', 'star' => true),
                    'aura_contacts_edit'           => array('label' => __('Editar contactos existentes', 'aura-suite'), 'code' => 'contacts_edit', 'star' => true),
                    'aura_contacts_delete'         => array('label' => __('Eliminar / archivar contactos', 'aura-suite'), 'code' => 'contacts_delete'),
                    'aura_contacts_sync_google'    => array('label' => __('Sincronizar con Google Contacts (Push/Pull)', 'aura-suite'), 'code' => 'sync_google', 'star' => true),
                    'aura_contacts_manage_google'  => array('label' => __('Conectar cuenta de Google y OAuth2', 'aura-suite'), 'code' => 'manage_google', 'star' => true),
                    'aura_contacts_import'         => array('label' => __('Importar contactos desde CSV o Google', 'aura-suite'), 'code' => 'import'),
                    'aura_contacts_export'         => array('label' => __('Exportar contactos a CSV o vCard', 'aura-suite'), 'code' => 'export'),
                    'aura_contacts_view_financial' => array('label' => __('Ver historial financiero del contacto', 'aura-suite'), 'code' => 'view_financial'),
                    'aura_contacts_merge'          => array('label' => __('Fusionar contactos duplicados', 'aura-suite'), 'code' => 'merge'),
                ),
            ),
        );
    }
    
    /**
     * Obtener plantillas de perfiles predefinidos
     * 
     * @return array Array de plantillas
     */
    public static function get_profile_templates() {
        return array(
            'treasury_assistant' => array(
                'name'          => __('Auxiliar Contable / Digitador', 'aura-suite'),
                'category'      => __('Finanzas & Captura', 'aura-suite'),
                'category_slug' => 'finance',
                'badge_class'   => 'aura-pill--info',
                'icon'          => 'dashicons-edit-page',
                'color'         => '#0284c7',
                'description'   => __('Ingreso de transacciones operativas sin acceso a saldos bancarios, totales de cuentas ni reportes de la organización.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Registrar transacciones e imputar conceptos', 'aura-suite'),
                    __('✅ Vincular usuarios y seleccionar o crear terceros', 'aura-suite'),
                    __('✅ Asignar etiquetas operativas a los gastos ingresados', 'aura-suite'),
                    __('✅ Ver y editar exclusivamente sus propios registros', 'aura-suite'),
                    __('🔒 Sin acceso a saldos bancarios, totales ni análisis globales', 'aura-suite'),
                    __('🔒 Sin permisos de aprobación ni conciliación', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_finance_create',
                    'aura_finance_edit_own',
                    'aura_finance_delete_own',
                    'aura_finance_view_own',
                    'aura_finance_link_user',
                    'aura_finance_tags',
                    'aura_third_parties_view',
                    'aura_third_parties_create',
                ),
            ),
            'treasurer' => array(
                'name'          => __('Tesorero / Administrador Financiero', 'aura-suite'),
                'category'      => __('Finanzas & Tesorería', 'aura-suite'),
                'category_slug' => 'finance',
                'badge_class'   => 'aura-pill--success',
                'icon'          => 'dashicons-vault',
                'color'         => '#059669',
                'description'   => __('Control total del flujo de caja, conciliaciones, cuentas bancarias, libro mayor, categorías, integraciones contables y aprobación.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Control total de transacciones, edición masiva y libro mayor', 'aura-suite'),
                    __('✅ Integraciones contables (QuickBooks, SAP, MX, Excel) y trazabilidad', 'aura-suite'),
                    __('✅ Cuentas bancarias, cajas chicas, saldos y presupuestos por área', 'aura-suite'),
                    __('✅ Importaciones masivas, categorías, terceros y auditoría contable', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_finance_create',
                    'aura_finance_edit_own',
                    'aura_finance_edit_all',
                    'aura_finance_bulk_edit',
                    'aura_finance_delete_own',
                    'aura_finance_delete_all',
                    'aura_finance_approve',
                    'aura_finance_view_own',
                    'aura_finance_view_all',
                    'aura_finance_charts',
                    'aura_finance_export',
                    'aura_finance_category_manage',
                    'aura_finance_integrations',
                    'aura_finance_audit',
                    'aura_finance_import',
                    'aura_finance_budgets',
                    'aura_finance_tags',
                    'aura_finance_accounts_manage',
                    'aura_finance_accounts_view_balances',
                    'aura_finance_petty_cash_approve',
                    'aura_finance_exchange_view',
                    'aura_finance_exchange_create',
                    'aura_finance_exchange_edit',
                    'aura_finance_exchange_delete',
                    'aura_finance_link_user',
                    'aura_finance_user_ledger',
                    'aura_finance_view_user_summary',
                    'aura_finance_view_others_summary',
                    'aura_third_parties_view',
                    'aura_third_parties_create',
                    'aura_third_parties_edit',
                    'aura_third_parties_delete',
                    'aura_areas_view_all',
                    'aura_areas_budget_view',
                    'aura_areas_budget_manage',
                ),
            ),
            'director' => array(
                'name'          => __('Director General / Gerente', 'aura-suite'),
                'category'      => __('Dirección & Gobierno', 'aura-suite'),
                'category_slug' => 'direction',
                'badge_class'   => 'aura-pill--primary',
                'icon'          => 'dashicons-businessman',
                'color'         => '#4f46e5',
                'description'   => __('Visión ejecutiva 360°, aprobación de gastos de alto nivel, analíticas e informes consolidados de todos los módulos.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Aprobación ejecutiva de gastos y transacciones', 'aura-suite'),
                    __('✅ Tableros analíticos, presupuestos e informes consolidados', 'aura-suite'),
                    __('✅ Supervisión global de áreas, flota, inventario y cursos', 'aura-suite'),
                    __('✅ Consulta de libros mayores, trazabilidad y respuestas de encuestas', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_finance_approve',
                    'aura_finance_view_all',
                    'aura_finance_accounts_view_balances',
                    'aura_finance_charts',
                    'aura_finance_export',
                    'aura_finance_user_ledger',
                    'aura_finance_view_others_summary',
                    'aura_finance_audit',
                    'aura_finance_budgets',
                    'aura_finance_petty_cash_approve',
                    'aura_finance_exchange_view',
                    'aura_admin_notifications_view',
                    'aura_third_parties_view',
                    'aura_areas_view_all',
                    'aura_areas_budget_view',
                    'aura_vehicles_view_all',
                    'aura_vehicles_reports',
                    'aura_electric_view_dashboard',
                    'aura_electric_view_charts',
                    'aura_forms_view_responses_all',
                    'aura_forms_analytics',
                    'aura_forms_reports',
                    'aura_inventory_view_all',
                    'aura_inventory_reports',
                    'aura_cert_view_all',
                    'aura_cert_reports',
                    'aura_docverify_view_all',
                    'aura_docverify_create',
                    'aura_docverify_sign',
                    'aura_docverify_edit',
                    'aura_docverify_download_pdf',
                    'aura_docverify_revoke',
                    'aura_docverify_audit',
                    'aura_students_view_all',
                    'aura_students_reports',
                    'aura_cal_view_calendar',
                    'aura_cal_view_programs',
                    'aura_cal_portal_view_all',
                    'aura_cal_view_attendance',
                    'aura_cal_view_grades',
                    'aura_cal_view_tasks',
                    'aura_library_view_catalog',
                    'aura_library_reports',
                    'aura_contacts_view',
                    'aura_contacts_create',
                    'aura_contacts_edit',
                    'aura_contacts_delete',
                    'aura_contacts_sync_google',
                    'aura_contacts_manage_google',
                    'aura_contacts_import',
                    'aura_contacts_export',
                    'aura_contacts_view_financial',
                    'aura_contacts_merge',
                ),
            ),
            'auditor' => array(
                'name'          => __('Auditor / Revisor Fiscal', 'aura-suite'),
                'category'      => __('Auditoría & Control', 'aura-suite'),
                'category_slug' => 'audit',
                'badge_class'   => 'aura-pill--warning',
                'icon'          => 'dashicons-visibility',
                'color'         => '#d97706',
                'description'   => __('Acceso irrestricto de solo lectura a auditorías, libros mayores, integraciones contables, inventario y trazabilidad del sistema.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Lectura de todas las transacciones, cuentas y libros mayores', 'aura-suite'),
                    __('✅ Trazabilidad completa y auditoría de finanzas, vehículos y biblioteca', 'aura-suite'),
                    __('✅ Integraciones contables (QuickBooks, SAP, XML) y exportación fiscal', 'aura-suite'),
                    __('🔒 Estricto solo lectura: sin modificación ni borrado', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_finance_view_all',
                    'aura_finance_accounts_view_balances',
                    'aura_finance_charts',
                    'aura_finance_export',
                    'aura_finance_user_ledger',
                    'aura_finance_view_others_summary',
                    'aura_finance_audit',
                    'aura_finance_integrations',
                    'aura_finance_budgets',
                    'aura_finance_tags',
                    'aura_finance_exchange_view',
                    'aura_third_parties_view',
                    'aura_areas_view_all',
                    'aura_areas_budget_view',
                    'aura_vehicles_view_all',
                    'aura_vehicles_reports',
                    'aura_vehicles_audit',
                    'aura_electric_view_dashboard',
                    'aura_electric_view_charts',
                    'aura_electric_export',
                    'aura_forms_view_responses_all',
                    'aura_forms_export',
                    'aura_forms_analytics',
                    'aura_forms_reports',
                    'aura_inventory_view_all',
                    'aura_inventory_reports',
                    'aura_inventory_cost_tracking',
                    'aura_inventory_lifecycle',
                    'aura_cert_view_all',
                    'aura_cert_reports',
                    'aura_docverify_view_all',
                    'aura_docverify_download_pdf',
                    'aura_docverify_audit',
                    'aura_students_view_all',
                    'aura_students_reports',
                    'aura_students_payments_view_all',
                    'aura_cal_view_calendar',
                    'aura_cal_view_attendance',
                    'aura_cal_view_grades',
                    'aura_cal_view_tasks',
                    'aura_library_view_catalog',
                    'aura_library_reports',
                    'aura_library_audit',
                    'aura_admin_logs',
                    'aura_contacts_view',
                    'aura_contacts_view_financial',
                ),
            ),
            'project_leader' => array(
                'name'          => __('Líder de Área / Coordinador', 'aura-suite'),
                'category'      => __('Proyectos & Áreas', 'aura-suite'),
                'category_slug' => 'projects',
                'badge_class'   => 'aura-pill--primary',
                'icon'          => 'dashicons-building',
                'color'         => '#7c3aed',
                'description'   => __('Gestión descentralizada del área asignada: ejecución de presupuesto, registro de gastos e inscripciones de su programa.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Consulta del presupuesto de su área asignada', 'aura-suite'),
                    __('✅ Registro de transacciones y etiquetas imputadas a su programa', 'aura-suite'),
                    __('✅ Formularios e inscripciones propios de su área', 'aura-suite'),
                    __('✅ Calendario y eventos de capacitación de su área', 'aura-suite'),
                    __('🔒 Acceso acotado a su área de responsabilidad', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_finance_create',
                    'aura_finance_edit_own',
                    'aura_finance_view_own',
                    'aura_finance_view_user_summary',
                    'aura_finance_tags',
                    'aura_finance_budgets',
                    'aura_third_parties_view',
                    'aura_third_parties_create',
                    'aura_contacts_view',
                    'aura_contacts_create',
                    'aura_contacts_edit',
                    'aura_contacts_export',
                    'aura_areas_view_own',
                    'aura_areas_budget_view',
                    'aura_areas_budget_manage',
                    'aura_areas_forms_manage',
                    'aura_areas_enrollment_manage',
                    'aura_students_courses_manage',
                    'aura_cal_view_calendar',
                    'aura_cal_view_own',
                    'aura_cal_manage_calendar',
                    'aura_cal_view_attendance',
                    'aura_cal_view_grades',
                    'aura_cal_view_tasks',
                    'aura_forms_submit',
                    'aura_forms_view_responses_all',
                ),
            ),
            'logistics_manager' => array(
                'name'          => __('Coordinador de Logística y Flota', 'aura-suite'),
                'category'      => __('Logística & Activos', 'aura-suite'),
                'category_slug' => 'logistics',
                'badge_class'   => 'aura-pill--warning',
                'icon'          => 'dashicons-car',
                'color'         => '#ea580c',
                'description'   => __('Administración completa de vehículos, salidas, kilometrajes, mantenimiento de equipos y consumo eléctrico.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Control total de vehículos, salidas y odómetros', 'aura-suite'),
                    __('✅ Préstamos, devoluciones y mantenimiento de herramientas', 'aura-suite'),
                    __('✅ Registro de lecturas eléctricas y alertas operativas', 'aura-suite'),
                    __('✅ Registro de compras y gastos menores de mantenimiento con etiquetas', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_vehicles_create',
                    'aura_vehicles_edit',
                    'aura_vehicles_exits_create',
                    'aura_vehicles_exits_edit_own',
                    'aura_vehicles_exits_edit_all',
                    'aura_vehicles_km_update',
                    'aura_vehicles_view_all',
                    'aura_vehicles_reports',
                    'aura_vehicles_alerts',
                    'aura_vehicles_audit',
                    'aura_inventory_create',
                    'aura_inventory_edit',
                    'aura_inventory_view_all',
                    'aura_inventory_checkout',
                    'aura_inventory_checkin',
                    'aura_inventory_loan_edit',
                    'aura_inventory_maintenance_create',
                    'aura_inventory_maintenance_edit',
                    'aura_inventory_maintenance_view',
                    'aura_inventory_maintenance_alerts',
                    'aura_inventory_maintenance_external',
                    'aura_inventory_reports',
                    'aura_electric_reading_create',
                    'aura_electric_reading_edit_own',
                    'aura_electric_view_dashboard',
                    'aura_third_parties_view',
                    'aura_third_parties_create',
                    'aura_finance_create',
                    'aura_finance_edit_own',
                    'aura_finance_view_own',
                    'aura_finance_tags',
                ),
            ),
            'academic_coordinator' => array(
                'name'          => __('Coordinador Académico & Estudiantes', 'aura-suite'),
                'category'      => __('Educación & Cursos', 'aura-suite'),
                'category_slug' => 'education',
                'badge_class'   => 'aura-pill--info',
                'icon'          => 'dashicons-welcome-learn-more',
                'color'         => '#0891b2',
                'description'   => __('Gestión de postulaciones estudiantiles, cursos, becas, cobro de cuotas educativas y emisión de diplomas certificados.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Registro, revisión y aprobación de estudiantes y cursos', 'aura-suite'),
                    __('✅ Asignación de becas y registro de pagos de cuotas', 'aura-suite'),
                    __('✅ Control de horarios, calendarios, notas, tareas y asistencias', 'aura-suite'),
                    __('✅ Emisión, firma y descarga de certificados oficiales', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_students_create',
                    'aura_students_edit',
                    'aura_students_view_all',
                    'aura_students_approve',
                    'aura_students_enrollments_manage',
                    'aura_students_scholarships_view',
                    'aura_students_scholarships_assign',
                    'aura_students_payments_register',
                    'aura_students_payments_view_all',
                    'aura_students_quotas_config',
                    'aura_students_status_view',
                    'aura_students_courses_manage',
                    'aura_students_reports',
                    'aura_cal_view_calendar',
                    'aura_cal_view_programs',
                    'aura_cal_portal_view_all',
                    'aura_cal_create_events',
                    'aura_cal_manage_calendar',
                    'aura_cal_manage_programs',
                    'aura_cal_sync_gcal',
                    'aura_cal_view_attendance',
                    'aura_cal_take_attendance',
                    'aura_cal_view_grades',
                    'aura_cal_manage_grades',
                    'aura_cal_view_tasks',
                    'aura_cal_manage_tasks',
                    'aura_cal_grade_tasks',
                    'aura_areas_view_all',
                    'aura_cert_template_view',
                    'aura_cert_template_create',
                    'aura_cert_template_edit',
                    'aura_cert_issue',
                    'aura_cert_view_all',
                    'aura_cert_download_any',
                    'aura_cert_signatures_manage',
                    'aura_cert_reports',
                    'aura_forms_assign',
                    'aura_forms_enrollment_review',
                    'aura_forms_view_responses_all',
                    'aura_forms_analytics',
                    'aura_academy_view',
                    'aura_academy_manage_courses',
                    'aura_academy_manage_students',
                    'aura_academy_manage_instructors',
                    'aura_academy_grade',
                    'aura_academy_reports',
                ),
            ),
            'academic_teacher' => array(
                'name'          => __('Profesor / Docente de Capacitación', 'aura-suite'),
                'category'      => __('Educación & Cursos', 'aura-suite'),
                'category_slug' => 'education',
                'badge_class'   => 'aura-pill--info',
                'icon'          => 'dashicons-id-alt',
                'color'         => '#0284c7',
                'description'   => __('Impartición de clases asignadas, pase de lista de asistencia, registro de calificaciones y creación/evaluación de tareas para sus estudiantes.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Ver calendario de sus clases y materias asignadas', 'aura-suite'),
                    __('✅ Tomar y actualizar asistencia de estudiantes en tiempo real', 'aura-suite'),
                    __('✅ Registrar y editar calificaciones y reportes de notas', 'aura-suite'),
                    __('✅ Crear asignaciones académicas y calificar entregas de tareas', 'aura-suite'),
                    __('🔒 Acceso acotado a sus clases, sin permisos de borrado de eventos', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_cal_view_calendar',
                    'aura_cal_view_programs',
                    'aura_cal_view_own',
                    'aura_cal_view_attendance',
                    'aura_cal_take_attendance',
                    'aura_cal_view_grades',
                    'aura_cal_manage_grades',
                    'aura_cal_view_tasks',
                    'aura_cal_manage_tasks',
                    'aura_cal_grade_tasks',
                    'aura_students_view_all',
                    'aura_cert_view_all',
                    'aura_library_view_catalog',
                    'aura_forms_submit',
                    'aura_academy_view',
                    'aura_academy_manage_courses',
                    'aura_academy_grade',
                ),
            ),
            'academic_schedule_coordinator' => array(
                'name'          => __('Coordinador de Horarios y Aulas', 'aura-suite'),
                'category'      => __('Educación & Cursos', 'aura-suite'),
                'category_slug' => 'education',
                'badge_class'   => 'aura-pill--primary',
                'icon'          => 'dashicons-calendar-alt',
                'color'         => '#4f46e5',
                'description'   => __('Programación de horarios, asignación de aulas, gestión de eventos académicos, materias, programas de formación y sincronización con Google Calendar.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Creación y edición integral de eventos, clases y horarios', 'aura-suite'),
                    __('✅ Gestión de programas de capacitación y asignación de materias', 'aura-suite'),
                    __('✅ Sincronización de eventos con Google Calendar', 'aura-suite'),
                    __('✅ Consulta de asistencias, notas y tareas en todos los programas', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_cal_view_calendar',
                    'aura_cal_view_programs',
                    'aura_cal_create_events',
                    'aura_cal_manage_calendar',
                    'aura_cal_manage_programs',
                    'aura_cal_sync_gcal',
                    'aura_cal_view_attendance',
                    'aura_cal_view_grades',
                    'aura_cal_view_tasks',
                    'aura_students_view_all',
                    'aura_students_courses_manage',
                    'aura_areas_view_all',
                ),
            ),
            'academic_director' => array(
                'name'          => __('Director Académico / Decano', 'aura-suite'),
                'category'      => __('Educación & Cursos', 'aura-suite'),
                'category_slug' => 'education',
                'badge_class'   => 'aura-pill--success',
                'icon'          => 'dashicons-awards',
                'color'         => '#059669',
                'description'   => __('Supervisión total de la oferta académica: programas, horarios, asistencia global, cuadro de honor de calificaciones, tareas y auditoría de clases.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Control total de calendarios, programas y eventos académicos', 'aura-suite'),
                    __('✅ Supervisión y aprobación de notas, tareas y asistencias globales', 'aura-suite'),
                    __('✅ Emisión de certificados y gestión de cursos y becas', 'aura-suite'),
                    __('✅ Reportes analíticos de rendimiento docente y estudiantil', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_cal_view_calendar',
                    'aura_cal_view_programs',
                    'aura_cal_portal_view_all',
                    'aura_cal_create_events',
                    'aura_cal_manage_calendar',
                    'aura_cal_delete_events',
                    'aura_cal_manage_programs',
                    'aura_cal_delete_programs',
                    'aura_cal_sync_gcal',
                    'aura_cal_view_attendance',
                    'aura_cal_take_attendance',
                    'aura_cal_view_grades',
                    'aura_cal_manage_grades',
                    'aura_cal_delete_grades',
                    'aura_cal_view_tasks',
                    'aura_cal_manage_tasks',
                    'aura_cal_delete_tasks',
                    'aura_cal_grade_tasks',
                    'aura_cal_manage_settings',
                    'aura_students_view_all',
                    'aura_students_approve',
                    'aura_students_courses_manage',
                    'aura_students_scholarships_view',
                    'aura_students_scholarships_assign',
                    'aura_students_reports',
                    'aura_cert_view_all',
                    'aura_cert_issue',
                    'aura_cert_reports',
                    'aura_forms_view_responses_all',
                    'aura_forms_analytics',
                    'aura_areas_view_all',
                    'aura_academy_view',
                    'aura_academy_manage_courses',
                    'aura_academy_manage_students',
                    'aura_academy_manage_instructors',
                    'aura_academy_grade',
                    'aura_academy_reports',
                    'aura_academy_settings',
                ),
            ),
            'academic_student' => array(
                'name'          => __('Estudiante / Alumno', 'aura-suite'),
                'category'      => __('Educación & Cursos', 'aura-suite'),
                'category_slug' => 'education',
                'badge_class'   => 'aura-pill--muted',
                'icon'          => 'dashicons-id',
                'color'         => '#6366f1',
                'description'   => __('Portal del estudiante para consulta de horarios de clases, revisión de calificaciones personales, consulta y entrega de tareas académicas.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Ver calendario de sus clases y materias matriculadas', 'aura-suite'),
                    __('✅ Consultar sus calificaciones y retroalimentación docente', 'aura-suite'),
                    __('✅ Consultar asignaciones académicas y subir entregas de tareas', 'aura-suite'),
                    __('✅ Descargar sus propios certificados aprobados y biblioteca', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_cal_view_calendar',
                    'aura_cal_view_own',
                    'aura_cal_view_grades',
                    'aura_cal_view_tasks',
                    'aura_cal_submit_tasks',
                    'aura_students_view_own',
                    'aura_students_payments_view_own',
                    'aura_cert_download_own',
                    'aura_library_view_catalog',
                    'aura_library_view_loans_own',
                    'aura_forms_submit',
                    'aura_academy_view',
                    'aura_academy_learn',
                ),
            ),
            'librarian' => array(
                'name'          => __('Bibliotecario / Gestor Documental', 'aura-suite'),
                'category'      => __('Biblioteca & Acervo', 'aura-suite'),
                'category_slug' => 'library',
                'badge_class'   => 'aura-pill--muted',
                'icon'          => 'dashicons-book-alt',
                'color'         => '#16a34a',
                'description'   => __('Gestión integral del catálogo bibliográfico, control de préstamos a estudiantes/docentes, devoluciones y alertas de mora.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Catálogo completo de libros, fichas y categorías', 'aura-suite'),
                    __('✅ Registro de préstamos, renovaciones y devoluciones', 'aura-suite'),
                    __('✅ Alertas automáticas de préstamos vencidos', 'aura-suite'),
                    __('✅ Reportes estadísticos de lectura y circulación', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_library_access',
                    'aura_library_create',
                    'aura_library_edit',
                    'aura_library_delete',
                    'aura_library_view_catalog',
                    'aura_library_loan_create',
                    'aura_library_loan_return',
                    'aura_library_loan_extend',
                    'aura_library_loan_edit',
                    'aura_library_loan_delete',
                    'aura_library_view_loans_all',
                    'aura_library_reports',
                    'aura_library_alerts',
                    'aura_library_settings',
                    'aura_library_audit',
                ),
            ),
            'library_cataloger' => array(
                'name'          => __('Registrador / Catalogador de Libros', 'aura-suite'),
                'category'      => __('Biblioteca & Catalogación', 'aura-suite'),
                'category_slug' => 'library',
                'badge_class'   => 'aura-pill--info',
                'icon'          => 'dashicons-book',
                'color'         => '#0d9488',
                'description'   => __('Perfil enfocado exclusivamente en registrar, catalogar (ISBN/escáner) y actualizar libros y portadas en la biblioteca.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Acceso al módulo de Biblioteca y consulta completa del catálogo', 'aura-suite'),
                    __('✅ Registrar libros nuevos, búsqueda ISBN/escáner y subir portadas', 'aura-suite'),
                    __('✅ Editar información y fichas bibliográficas existentes', 'aura-suite'),
                    __('🔒 Sin eliminación de libros ni gestión de préstamos, reportes o finanzas', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_library_access',
                    'aura_library_view_catalog',
                    'aura_library_create',
                    'aura_library_edit',
                ),
            ),
            'docverify_administrator' => array(
                'name'          => __('Secretario General / Gestor Documental & QR', 'aura-suite'),
                'category'      => __('Documental & Consular', 'aura-suite'),
                'category_slug' => 'docverify',
                'badge_class'   => 'aura-pill--success',
                'icon'          => 'dashicons-shield',
                'color'         => '#059669',
                'description'   => __('Gobierno integral de Validación Documental: emisión de cartas de invitación (embajadas y migración), oficios con QR, sellado FPDI, revocación, trazabilidad SHA-256 y configuración del módulo.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Subir PDFs firmados y generar QR/folio para cartas consulares y de migración', 'aura-suite'),
                    __('✅ Editar metadatos, estadía, PIN y descargar originales/sellados de Drive', 'aura-suite'),
                    __('✅ Revocar o reactivar documentos y revisar auditoría criptográfica SHA-256', 'aura-suite'),
                    __('✅ Configurar datos institucionales, prefijos de folios, sellos y Drive', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_docverify_view_all',
                    'aura_docverify_create',
                    'aura_docverify_sign',
                    'aura_docverify_edit',
                    'aura_docverify_download_pdf',
                    'aura_docverify_revoke',
                    'aura_docverify_delete',
                    'aura_docverify_audit',
                    'aura_docverify_settings',
                ),
            ),
            'docverify_issuer' => array(
                'name'          => __('Emisor / Operador de Cartas y QR', 'aura-suite'),
                'category'      => __('Documental & Consular', 'aura-suite'),
                'category_slug' => 'docverify',
                'badge_class'   => 'aura-pill--info',
                'icon'          => 'dashicons-media-document',
                'color'         => '#0284c7',
                'description'   => __('Perfil operativo para registrar PDFs firmados, emitir cartas de invitación (visas/migración) y constancias con QR, actualizar vigencias y entregar ejemplares certificados.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Subir PDFs firmados y generar códigos QR y folios INV / MIG / OFI', 'aura-suite'),
                    __('✅ Editar vigencia consular, dirección de estadía y PIN de privacidad', 'aura-suite'),
                    __('✅ Descargar PDFs originales y certificados con anexo QR para envío', 'aura-suite'),
                    __('🔒 Sin permiso para revocar, eliminar registros ni modificar Google Drive o prefijos', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_docverify_view_all',
                    'aura_docverify_create',
                    'aura_docverify_edit',
                    'aura_docverify_download_pdf',
                ),
            ),
            'docverify_auditor' => array(
                'name'          => __('Verificador y Auditor Documental', 'aura-suite'),
                'category'      => __('Documental & Consular', 'aura-suite'),
                'category_slug' => 'docverify',
                'badge_class'   => 'aura-pill--warning',
                'icon'          => 'dashicons-visibility',
                'color'         => '#d97706',
                'description'   => __('Acceso de solo lectura al registro de documentos verificables, descarga de PDFs para cotejo y trazabilidad completa de escaneos QR y validaciones SHA-256.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Consultar listado maestro de documentos, estados y vigencias', 'aura-suite'),
                    __('✅ Auditar escaneos QR, búsquedas públicas, PINs y cotejos SHA-256', 'aura-suite'),
                    __('✅ Descargar PDFs originales y sellados para verificación interna', 'aura-suite'),
                    __('🔒 Estricto solo lectura: sin emisión, edición, revocación ni borrado', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_docverify_view_all',
                    'aura_docverify_download_pdf',
                    'aura_docverify_audit',
                ),
            ),
            'field_operator' => array(
                'name'          => __('Operador de Campo / Técnico', 'aura-suite'),
                'category'      => __('Operación de Campo', 'aura-suite'),
                'category_slug' => 'field',
                'badge_class'   => 'aura-pill--muted',
                'icon'          => 'dashicons-location-alt',
                'color'         => '#64748b',
                'description'   => __('Operación básica para conductores y técnicos: registro de salidas vehiculares, odómetros, lecturas eléctricas y encuestas.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Registrar salidas vehiculares y actualizar odómetros', 'aura-suite'),
                    __('✅ Toma de lecturas de contadores eléctricos', 'aura-suite'),
                    __('✅ Diligenciar formularios y solicitudes en campo', 'aura-suite'),
                    __('🔒 Sin acceso a información contable ni datos sensibles', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_vehicles_exits_create',
                    'aura_vehicles_km_update',
                    'aura_vehicles_view_all',
                    'aura_electric_reading_create',
                    'aura_electric_view_dashboard',
                    'aura_forms_submit',
                    'aura_inventory_view_all',
                    'aura_inventory_checkout',
                    'aura_inventory_checkin',
                ),
            ),
            'system_admin' => array(
                'name'          => __('Administrador de Sistemas & TI', 'aura-suite'),
                'category'      => __('Tecnología & Seguridad', 'aura-suite'),
                'category_slug' => 'admin',
                'badge_class'   => 'aura-pill--danger',
                'icon'          => 'dashicons-shield-alt',
                'color'         => '#dc2626',
                'description'   => __('Gestión técnica de usuarios, asignación de permisos CBAC, copias de seguridad, logs de auditoría, integraciones y activación de módulos.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Creación de usuarios y asignación de permisos CBAC granulares', 'aura-suite'),
                    __('✅ Gobierno de integraciones contables, Google Drive y módulos', 'aura-suite'),
                    __('✅ Copias de seguridad y logs de auditoría técnica y de seguridad', 'aura-suite'),
                    __('✅ Configuración maestra y administración global de la plataforma', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_admin_users_create',
                    'aura_admin_users_manage',
                    'aura_admin_permissions_assign',
                    'aura_admin_settings',
                    'aura_admin_gdrive_config',
                    'aura_admin_notifications_view',
                    'aura_admin_modules_enable',
                    'aura_admin_backup',
                    'aura_admin_logs',
                    'aura_finance_integrations',
                    'aura_finance_audit',
                    'aura_docverify_audit',
                    'aura_docverify_settings',
                    'aura_docverify_delete',
                    'aura_areas_manage',
                ),
            ),
            'area_budget_operator' => array(
                'name'          => __('Gestor de Presupuesto de Área / Proyecto', 'aura-suite'),
                'category'      => __('Presupuestos & Áreas', 'aura-suite'),
                'category_slug' => 'projects',
                'badge_class'   => 'aura-pill--primary',
                'icon'          => 'dashicons-chart-pie',
                'color'         => '#0284c7',
                'description'   => __('Permite registrar y justificar transacciones imputadas única y exclusivamente al presupuesto del área o proyecto asignado al usuario, con consulta en tiempo real del saldo disponible sin acceso a otras áreas ni a cuentas globales.', 'aura-suite'),
                'highlights'    => array(
                    __('✅ Registro de transacciones acotado al presupuesto de su área asignada', 'aura-suite'),
                    __('✅ Consulta del techo presupuestal y saldo restante de su proyecto', 'aura-suite'),
                    __('✅ Gestión y edición exclusiva de sus propios comprobantes y gastos', 'aura-suite'),
                    __('🔒 Restricción jerárquica: no puede ver ni cargar gastos a otras áreas', 'aura-suite'),
                    __('🔒 Sin acceso a cuentas bancarias de la empresa, libro mayor ni auditoría', 'aura-suite'),
                ),
                'capabilities'  => array(
                    'aura_finance_create',
                    'aura_finance_edit_own',
                    'aura_finance_view_own',
                    'aura_finance_view_user_summary',
                    'aura_finance_tags',
                    'aura_areas_view_own',
                    'aura_areas_budget_view',
                    'aura_third_parties_view',
                    'aura_third_parties_create',
                ),
            ),
        );
    }
    
    /**
     * Asignar plantilla de perfil a usuario
     * 
     * @param int    $user_id     ID del usuario
     * @param string $template_id ID de la plantilla
     * @param bool   $replace     Si se deben remover primero las capabilities previas de Aura
     * @return bool
     */
    public static function assign_template_to_user($user_id, $template_id, $replace = true) {
        $templates = self::get_profile_templates();
        
        if (!isset($templates[$template_id])) {
            return false;
        }
        
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return false;
        }
        
        $capabilities = $templates[$template_id]['capabilities'];
        
        // Si se solicita reemplazo, remover primero todas las capabilities de Aura del usuario
        if ($replace) {
            $all_caps = self::get_all_capabilities();
            foreach ($all_caps as $module => $caps) {
                foreach ($caps as $cap => $desc) {
                    $user->remove_cap($cap);
                }
            }
        }
        
        foreach ($capabilities as $cap) {
            $user->add_cap($cap);
        }

        update_user_meta( $user_id, 'aura_cbac_profile_template', $template_id );
        
        // Si la plantilla asignada es de estudiante, sincronizar automáticamente en wp_aura_students
        if ( $template_id === 'academic_student' ) {
            self::sync_student_record_from_user( $user_id );
        }

        return true;
    }

    /**
     * Asegura o sincroniza un registro en wp_aura_students vinculado al usuario de WP.
     *
     * @param int $user_id ID del usuario en WordPress
     * @return int|false ID del estudiante en wp_aura_students o false
     */
    public static function sync_student_record_from_user( int $user_id ) {
        global $wpdb;
        $table = $wpdb->prefix . 'aura_students';

        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
            return false;
        }

        $user = get_user_by( 'id', $user_id );
        if ( ! $user ) {
            return false;
        }

        // Buscar si ya existe por wp_user_id
        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, status FROM {$table} WHERE wp_user_id = %d AND deleted_at IS NULL",
            $user_id
        ) );

        if ( $existing ) {
            return (int) $existing->id;
        }

        // Buscar si ya existe por email (ej. postulante previo no vinculado)
        $by_email = $wpdb->get_row( $wpdb->prepare(
            "SELECT id, wp_user_id FROM {$table} WHERE email = %s AND deleted_at IS NULL",
            $user->user_email
        ) );

        if ( $by_email ) {
            // Vincularlo y activar
            $wpdb->update(
                $table,
                [
                    'wp_user_id' => $user_id,
                    'status'     => 'active',
                    'updated_at' => current_time( 'mysql' ),
                ],
                [ 'id' => $by_email->id ]
            );
            return (int) $by_email->id;
        }

        // Crear registro nuevo en wp_aura_students
        $first_name = $user->first_name ?: $user->display_name;
        $last_name  = $user->last_name ?: '';
        if ( empty( $last_name ) && strpos( $first_name, ' ' ) !== false ) {
            $parts = explode( ' ', $first_name, 2 );
            $first_name = $parts[0];
            $last_name  = $parts[1];
        }

        $photo_url = get_avatar_url( $user_id, [ 'size' => 192 ] );

        $inserted = $wpdb->insert(
            $table,
            [
                'wp_user_id'   => $user_id,
                'profile_type' => 'student',
                'first_name'   => $first_name,
                'last_name'    => $last_name ?: $user->user_login,
                'email'        => $user->user_email,
                'photo_url'    => $photo_url,
                'status'       => 'active',
                'created_by'   => get_current_user_id() ?: $user_id,
                'created_at'   => current_time( 'mysql' ),
                'updated_at'   => current_time( 'mysql' ),
            ]
        );

        return $inserted ? (int) $wpdb->insert_id : false;
    }

    /**
     * Endpoint AJAX para aplicar una plantilla de perfil predefinido a un usuario
     */
    public static function ajax_apply_profile_template() {
        check_ajax_referer('aura_permissions_nonce', 'nonce');

        if (!current_user_can('aura_admin_permissions_assign') && !current_user_can('manage_options')) {
            wp_send_json_error(array(
                'message' => __('No tienes permisos suficientes para asignar capabilities a usuarios.', 'aura-suite')
            ));
        }

        $user_id     = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        $template_id = isset($_POST['template_id']) ? sanitize_key($_POST['template_id']) : '';

        if (!$user_id || empty($template_id)) {
            wp_send_json_error(array(
                'message' => __('Identificador de usuario o plantilla no proporcionado.', 'aura-suite')
            ));
        }

        $user = get_user_by('id', $user_id);
        if (!$user) {
            wp_send_json_error(array(
                'message' => __('El usuario especificado no existe en el sistema.', 'aura-suite')
            ));
        }

        $templates = self::get_profile_templates();
        if (!isset($templates[$template_id])) {
            wp_send_json_error(array(
                'message' => __('La plantilla de perfil seleccionada no existe.', 'aura-suite')
            ));
        }

        $success = self::assign_template_to_user($user_id, $template_id, true);

        if ($success) {
            $tpl = $templates[$template_id];
            $caps_count = count($tpl['capabilities']);
            wp_send_json_success(array(
                'message'       => sprintf(
                    __('¡Plantilla "%s" (%d permisos) aplicada y guardada exitosamente para %s!', 'aura-suite'),
                    $tpl['name'],
                    $caps_count,
                    $user->display_name
                ),
                'user_id'       => $user_id,
                'user_name'     => $user->display_name,
                'template_id'   => $template_id,
                'template_name' => $tpl['name'],
                'capabilities'  => $tpl['capabilities'],
                'redirect_url'  => add_query_arg(array(
                    'page'    => 'aura-permissions',
                    'user_id' => $user_id,
                    'updated' => 'true',
                    'tab'     => 'user-permissions'
                ), admin_url('admin.php'))
            ));
        } else {
            wp_send_json_error(array(
                'message' => __('Ocurrió un error al guardar la plantilla para este usuario.', 'aura-suite')
            ));
        }
    }
    
    /**
     * Restringir acceso al admin según capabilities
     */
    public static function restrict_admin_access() {
        // admin-ajax.php también ejecuta admin_init; no debe bloquear los flujos
        // frontend que usan wp_ajax_nopriv_* (QR, estudiantes, formularios, etc.).
        if ( wp_doing_ajax() ) {
            return;
        }

        $current_user = wp_get_current_user();
        
        // Permitir acceso a administradores y usuarios con alguna capability de Aura
        if (current_user_can('administrator') || self::user_has_any_aura_capability()) {
            return;
        }
        
        // Redirigir usuarios sin permisos
        if (!current_user_can('read')) {
            wp_redirect(home_url());
            exit;
        }
    }

    /**
     * Redirigir usuarios Aura al dashboard de WordPress después del login.
     *
     * @param string           $redirect_to           URL de destino por defecto.
     * @param string           $requested_redirect_to  URL solicitada.
     * @param WP_User|WP_Error $user                  Usuario autenticado.
     * @return string
     */
    public static function redirect_aura_users_to_admin( $redirect_to, $requested_redirect_to, $user ) {
        if ( is_wp_error( $user ) || ! ( $user instanceof WP_User ) ) {
            return $redirect_to;
        }

        $access = self::get_user_portal_access( $user );

        if ( $access['can_admin'] ) {
            return admin_url();
        }

        if ( $access['is_teacher'] && ! empty( $access['teacher_portal_url'] ) ) {
            return $access['teacher_portal_url'];
        }

        if ( $access['is_student'] && ! empty( $access['student_portal_url'] ) ) {
            return $access['student_portal_url'];
        }

        return $redirect_to;
    }

    /**
     * Versión para el filtro de WooCommerce `woocommerce_login_redirect`.
     *
     * @param string  $redirect URL de destino.
     * @param WP_User $user     Usuario autenticado.
     * @return string
     */
    public static function redirect_aura_users_to_admin_wc( $redirect, $user ) {
        if ( ! ( $user instanceof WP_User ) ) {
            return $redirect;
        }

        $access = self::get_user_portal_access( $user );

        if ( $access['can_admin'] ) {
            return admin_url();
        }

        if ( $access['is_teacher'] && ! empty( $access['teacher_portal_url'] ) ) {
            return $access['teacher_portal_url'];
        }

        if ( $access['is_student'] && ! empty( $access['student_portal_url'] ) ) {
            return $access['student_portal_url'];
        }

        return $redirect;
    }

    /**
     * Evitar que WooCommerce bloquee el acceso al wp-admin para usuarios Aura.
     *
     * @param bool $prevent Si WooCommerce quiere bloquear acceso.
     * @return bool
     */
    public static function allow_aura_users_admin_access( $prevent ) {
        if ( ! $prevent ) {
            return false;
        }

        if ( self::user_has_any_aura_capability() ) {
            return false;
        }

        return $prevent;
    }

    /**
     * Si un usuario Aura aterriza en la página de cuenta de WooCommerce,
     * mandarlo al wp-admin para evitar la experiencia de "me envía a mi-cuenta".
     */
    public static function maybe_redirect_aura_users_from_account_page() {
        if ( ! is_user_logged_in() ) {
            return;
        }

        if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return;
        }

        if ( ! self::user_has_any_aura_capability() ) {
            return;
        }

        $is_my_account = false;

        if ( function_exists( 'is_account_page' ) && is_account_page() ) {
            $is_my_account = true;
        }

        if ( ! $is_my_account ) {
            $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
            $request_uri = strtolower( $request_uri );

            if ( false !== strpos( $request_uri, '/mi-cuenta/' ) || false !== strpos( $request_uri, '/my-account/' ) ) {
                $is_my_account = true;
            }
        }

        if ( $is_my_account ) {
            wp_safe_redirect( admin_url() );
            exit;
        }
    }

    /**
     * Controla la visibilidad de la barra superior de WordPress (#wpadminbar) en el frontend:
     *  - Visitantes sin sesión o usuarios sin acceso administrativo (estudiantes, suscriptores,
     *    usuarios solo portal): siempre oculta.
     *  - Páginas del sistema / portales frontend de AURA (portales, certificados, verificación
     *    documental, formularios): siempre oculta para mantener la interfaz limpia tipo app.
     *  - Resto de páginas públicas del sitio: visible solo para personal con acceso admin (`can_admin`).
     *
     * @param bool $show Estado actual calculado por WordPress.
     * @return bool
     */
    public static function filter_frontend_admin_bar( $show ) {
        if ( is_admin() ) {
            return (bool) $show;
        }

        if ( ! $show || ! is_user_logged_in() ) {
            return false;
        }

        // Ocultar siempre en páginas de portales / verificación del sistema AURA
        if ( class_exists( 'Aura_Page_Manager' ) && Aura_Page_Manager::is_current_system_page() ) {
            return false;
        }

        // En el resto del sitio público, mostrar solo a personal con acceso administrativo/staff
        $access = self::get_user_portal_access();
        if ( empty( $access['can_admin'] ) ) {
            return false;
        }

        return (bool) $show;
    }

    /**
     * Verifica si un usuario concreto tiene alguna capability de Aura.
     *
     * @param WP_User $user Usuario a evaluar.
     * @return bool
     */
    public static function user_has_any_aura_capability_for_user( $user ) {
        if ( ! ( $user instanceof WP_User ) ) {
            return false;
        }

        $all_caps = self::get_all_capabilities();

        foreach ( $all_caps as $module => $caps ) {
            foreach ( $caps as $cap => $description ) {
                if ( $user->has_cap( $cap ) ) {
                    return true;
                }
            }
        }

        return false;
    }
    
    /**
     * Verificar si el usuario tiene alguna capability de Aura
     * 
     * @return bool
     */
    public static function user_has_any_aura_capability() {
        $all_caps = self::get_all_capabilities();
        
        foreach ($all_caps as $module => $caps) {
            foreach ($caps as $cap => $description) {
                if (current_user_can($cap)) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    /**
     * Verificar si el usuario puede ver un módulo específico
     * 
     * @param string $module Nombre del módulo
     * @return bool
     */
    public static function user_can_view_module($module) {
        $all_caps = self::get_all_capabilities();
        
        if (!isset($all_caps[$module])) {
            return false;
        }
        
        foreach ($all_caps[$module] as $cap => $description) {
            if (current_user_can($cap)) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * Conceder dinámicamente `manage_dashboard` y `read` a cualquier usuario
     * que tenga al menos una capability de Aura Suite.
     *
     * WordPress exige `manage_dashboard` para acceder a wp-admin/index.php y
     * muestra "No tienes permisos" si esa cap falta, incluso si WooCommerce
     * ya permite el acceso al admin. Esta función resuelve ese bloqueo sin
     * escribir nada en la base de datos.
     *
     * @param bool[]   $allcaps Capabilities actuales del usuario.
     * @param string[] $caps    Capabilities requeridas en la comprobación.
     * @param array    $args    Argumentos adicionales.
     * @param WP_User  $user    Objeto del usuario.
     * @return bool[] Capabilities modificadas.
     */
    public static function grant_admin_dashboard_cap( $allcaps, $caps, $args, $user ) {
        // Si ya tiene manage_dashboard no hay nada que hacer.
        if ( ! empty( $allcaps['manage_dashboard'] ) ) {
            return $allcaps;
        }

        // Solo actuar cuando WordPress comprueba manage_dashboard o read.
        if ( ! in_array( 'manage_dashboard', (array) $caps, true )
             && ! in_array( 'read', (array) $caps, true ) ) {
            return $allcaps;
        }

        // Verificar si el usuario tiene al menos una capability de Aura.
        $aura_caps = self::get_all_capabilities();
        foreach ( $aura_caps as $module => $module_caps ) {
            foreach ( $module_caps as $cap => $description ) {
                if ( ! empty( $allcaps[ $cap ] ) ) {
                    // Usuario Aura → conceder acceso al admin dashboard.
                    $allcaps['manage_dashboard'] = true;
                    $allcaps['read']             = true;
                    return $allcaps;
                }
            }
        }

        return $allcaps;
    }

    /**
     * Conceder la capability nativa upload_files a usuarios que tienen permisos
     * de inventario o vehículos que implican gestión de imágenes.
     *
     * WordPress exige upload_files para cualquier subida vía async-upload.php
     * y para acceder al modal de la Biblioteca de Medios.
     *
     * @param bool[]   $allcaps Capabilities actuales del usuario.
     * @param string[] $caps    Capabilities requeridas en la comprobación.
     * @param array    $args    Argumentos adicionales (cap solicitada, user_id, ...).
     * @param WP_User  $user    Objeto del usuario.
     * @return bool[] Capabilities modificadas.
     */
    public static function grant_upload_cap_for_media_modules( $allcaps, $caps, $args, $user ) {
        // Si ya tiene la capability, no es necesario hacer nada
        if ( ! empty( $allcaps['upload_files'] ) ) {
            return $allcaps;
        }

        // Caps de módulos que requieren subida/gestión de imágenes y archivos
        $media_required_caps = [
            'aura_inventory_create',
            'aura_inventory_edit',
            'aura_vehicles_create',
            'aura_vehicles_edit',
            'aura_third_parties_create',
            'aura_third_parties_edit',
            'aura_cal_manage_calendar',
            'aura_cal_manage_programs',
            'aura_cal_manage_tasks',
            'aura_cal_submit_tasks',
            'aura_library_create',
            'aura_library_edit',
            'aura_docverify_settings',
            'aura_academy_manage_courses',
            'aura_academy_manage_instructors',
        ];

        foreach ( $media_required_caps as $cap ) {
            if ( ! empty( $allcaps[ $cap ] ) ) {
                $allcaps['upload_files'] = true;
                break;
            }
        }

        return $allcaps;
    }

    /**
     * Permitir que usuarios con caps de módulos de imágenes vean todos los adjuntos
     * en la Biblioteca de Medios, no solo los suyos propios.
     *
     * WordPress restringe la vista a los propios uploads cuando el usuario no
     * tiene edit_posts; esta función elimina esa restricción para los módulos
     * de inventario y vehículos.
     *
     * @param array $query Argumentos de consulta WP_Query para la media library.
     * @return array Argumentos modificados.
     */
    public static function allow_view_all_media_for_modules( $query ) {
        $user = wp_get_current_user();
        if ( ! $user || ! $user->ID || $user->has_cap( 'administrator' ) ) {
            return $query;
        }

        $media_required_caps = [
            'aura_inventory_create',
            'aura_inventory_edit',
            'aura_vehicles_create',
            'aura_vehicles_edit',
            'aura_cal_manage_calendar',
            'aura_cal_manage_programs',
            'aura_library_create',
            'aura_library_edit',
            'aura_docverify_settings',
            'aura_academy_manage_courses',
            'aura_academy_manage_instructors',
        ];

        foreach ( $media_required_caps as $cap ) {
            if ( $user->has_cap( $cap ) ) {
                unset( $query['author'] );
                break;
            }
        }

        return $query;
    }

    /**
     * Devuelve solo los usuarios que tienen al menos una capability de Aura Suite.
     * Excluye suscriptores puros (WooCommerce, LMS, etc.) que no pertenecen a ningún módulo.
     *
     * @param array  $extra_args    Argumentos adicionales para get_users().
     * @param string $module_prefix Prefijo de módulo para filtrar más específicamente,
     *                              p.ej. 'aura_finance_'. Vacío = cualquier cap Aura.
     * @return WP_User[]
     */
    public static function get_aura_users( array $extra_args = [], string $module_prefix = '' ): array {
        global $wpdb;
        $like_value = '"' . ( $module_prefix ?: 'aura_' );

        $defaults = [
            'orderby'    => 'display_name',
            'meta_query' => [
                [
                    'key'     => $wpdb->prefix . 'capabilities',
                    'value'   => $like_value,
                    'compare' => 'LIKE',
                ],
            ],
        ];

        // Fusionar: meta_query del caller tiene prioridad; el resto se combina
        $args = array_merge( $defaults, $extra_args );
        if ( isset( $extra_args['meta_query'] ) ) {
            $args['meta_query'] = array_merge( $defaults['meta_query'], $extra_args['meta_query'] );
        }

        return get_users( $args );
    }

    /**
     * Evalúa y devuelve de forma centralizada todos los accesos a portales,
     * roles primarios y permisos para la sincronización entre CBAC y Frontend/Login.
     *
     * @param WP_User|int|null $user Usuario a evaluar o null para el usuario actual.
     * @return array Mapa de capacidades, flags y URLs de destino.
     */
    public static function get_user_portal_access( $user = null ): array {
        if ( null === $user ) {
            $user = wp_get_current_user();
        } elseif ( is_numeric( $user ) ) {
            $user = get_user_by( 'id', (int) $user );
        }

        if ( ! ( $user instanceof WP_User ) || empty( $user->ID ) ) {
            return [
                'logged_in'          => false,
                'user'               => null,
                'user_id'            => 0,
                'can_admin'          => false,
                'is_teacher'         => false,
                'is_student'         => false,
                'can_student_portal' => false,
                'has_certificates'   => false,
                'has_forms'          => false,
                'primary_role'       => [
                    'slug'        => 'guest',
                    'label'       => __( 'Invitado', 'aura-suite' ),
                    'badge_class' => 'badge-slate',
                    'icon'        => 'dashicons-admin-users',
                    'color'       => '#64748b',
                    'bg'          => 'rgba(100, 116, 139, 0.12)',
                ],
                'admin_panel_url'    => admin_url(),
                'teacher_portal_url' => home_url( '/portal-del-instructor/' ),
                'student_portal_url' => home_url( '/portal-del-estudiante/' ),
                'certificates_url'   => '',
                'forms_portal_url'   => '',
                'logout_url'         => wp_logout_url( home_url() ),
            ];
        }

        $user_id = $user->ID;
        global $wpdb;

        // 1. URLs dinámicas de portales
        $student_portal_url = '';
        if ( class_exists( 'Aura_Students_Settings' ) ) {
            $st_page_id = (int) Aura_Students_Settings::get( 'portal_page_id' );
            if ( $st_page_id > 0 ) {
                $student_portal_url = get_permalink( $st_page_id );
            }
        }
        if ( empty( $student_portal_url ) && class_exists( 'Aura_Students_Frontend' ) && method_exists( 'Aura_Students_Frontend', 'get_portal_page_url' ) ) {
            $student_portal_url = Aura_Students_Frontend::get_portal_page_url();
        }
        if ( empty( $student_portal_url ) ) {
            $st_page_id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND (post_content LIKE '%[aura_student_portal%' OR post_content LIKE '%[aura_portal%') LIMIT 1" );
            if ( $st_page_id > 0 ) {
                $student_portal_url = get_permalink( $st_page_id );
            } else {
                $student_portal_url = home_url( '/portal-del-estudiante/' );
            }
        }

        $teacher_portal_url = '';
        $teacher_page_id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_content LIKE '%[aura_teacher_portal%' LIMIT 1" );
        if ( $teacher_page_id > 0 ) {
            $teacher_portal_url = get_permalink( $teacher_page_id );
        } else {
            $teacher_portal_url = home_url( '/portal-del-instructor/' );
        }

        $certificates_url = '';
        $cert_page_id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_content LIKE '%[aura_mis_certificados%' LIMIT 1" );
        if ( $cert_page_id > 0 ) {
            $certificates_url = get_permalink( $cert_page_id );
        }

        $forms_portal_url = '';
        $form_page_id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_content LIKE '%[aura_form_portal%' LIMIT 1" );
        if ( $form_page_id > 0 ) {
            $forms_portal_url = get_permalink( $form_page_id );
        }

        // 2. Ficha de estudiante/profesor
        $student_record = null;
        if ( class_exists( 'Aura_Students_Frontend' ) && method_exists( 'Aura_Students_Frontend', 'get_student_by_wp_user' ) ) {
            $student_record = Aura_Students_Frontend::get_student_by_wp_user( $user_id );
        } elseif ( $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}aura_students'" ) === "{$wpdb->prefix}aura_students" ) {
            $student_record = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}aura_students WHERE wp_user_id = %d AND deleted_at IS NULL LIMIT 1", $user_id ) );
        }

        // 3. Asignación como profesor en materias de calendario
        $is_assigned_as_teacher = false;
        $table_subj = $wpdb->prefix . 'aura_cal_subjects';
        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table_subj}'" ) === $table_subj ) {
            $user_id_like = '%"' . $user_id . '"%';
            $subj_count = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table_subj} WHERE (teacher_id = %d OR teacher_ids LIKE %s) AND status = 'active'",
                $user_id,
                $user_id_like
            ) );
            if ( $subj_count > 0 ) {
                $is_assigned_as_teacher = true;
            }
        }

        // 4. Determinar roles y flags CBAC
        $is_admin = (
            user_can( $user_id, 'manage_options' ) ||
            user_can( $user_id, 'administrator' ) ||
            in_array( 'administrator', (array) $user->roles, true )
        );

        // Capacidades administrativas o de gestión en módulos Aura
        $staff_caps = [
            'aura_admin_users_manage', 'aura_admin_users_create', 'aura_admin_permissions_assign',
            'aura_admin_settings', 'aura_admin_gdrive_config', 'aura_admin_notifications_view',
            'aura_admin_modules_enable', 'aura_admin_backup', 'aura_admin_logs',
            'aura_finance_create', 'aura_finance_edit_own', 'aura_finance_edit_all',
            'aura_finance_delete_own', 'aura_finance_delete_all', 'aura_finance_approve',
            'aura_finance_view_all', 'aura_finance_charts', 'aura_finance_export',
            'aura_finance_category_manage', 'aura_finance_bulk_edit', 'aura_finance_link_user',
            'aura_finance_user_ledger', 'aura_finance_integrations', 'aura_finance_audit',
            'aura_finance_import', 'aura_finance_budgets', 'aura_finance_tags',
            'aura_finance_accounts_manage', 'aura_finance_accounts_view_balances', 'aura_finance_petty_cash_approve',
            'aura_vehicles_create', 'aura_vehicles_edit', 'aura_vehicles_delete',
            'aura_vehicles_exits_create', 'aura_vehicles_exits_edit_own', 'aura_vehicles_exits_edit_all',
            'aura_vehicles_exits_delete_own', 'aura_vehicles_exits_delete_all', 'aura_vehicles_km_update',
            'aura_vehicles_view_all', 'aura_vehicles_reports', 'aura_vehicles_alerts',
            'aura_vehicles_audit', 'aura_vehicles_settings',
            'aura_inventory_create', 'aura_inventory_edit', 'aura_inventory_delete',
            'aura_inventory_view_all', 'aura_inventory_checkout', 'aura_inventory_checkin',
            'aura_inventory_loan_edit', 'aura_inventory_loan_delete', 'aura_inventory_maintenance_create',
            'aura_inventory_maintenance_edit', 'aura_inventory_maintenance_delete',
            'aura_inventory_maintenance_schedule', 'aura_inventory_maintenance_view',
            'aura_inventory_maintenance_alerts', 'aura_inventory_reports', 'aura_inventory_categories',
            'aura_areas_manage', 'aura_areas_types_manage', 'aura_areas_view_all', 'aura_areas_view_own',
            'aura_areas_budget_manage', 'aura_areas_budget_view', 'aura_areas_assign_user',
            'aura_areas_forms_manage', 'aura_areas_enrollment_manage',
            'aura_third_parties_view', 'aura_third_parties_create', 'aura_third_parties_edit',
            'aura_third_parties_delete', 'aura_third_parties_create_wp_user',
            'aura_students_create', 'aura_students_edit', 'aura_students_delete',
            'aura_students_view_all', 'aura_students_approve', 'aura_students_enrollments_manage',
            'aura_students_scholarships_view', 'aura_students_scholarships_assign',
            'aura_students_payments_register', 'aura_students_payments_view_all',
            'aura_students_quotas_config', 'aura_students_status_view', 'aura_students_courses_manage',
            'aura_students_reports', 'aura_students_settings',
            'aura_cal_view_calendar', 'aura_cal_view_programs', 'aura_cal_create_events',
            'aura_cal_manage_calendar', 'aura_cal_delete_events', 'aura_cal_manage_programs',
            'aura_cal_delete_programs', 'aura_cal_take_attendance', 'aura_cal_view_attendance',
            'aura_cal_manage_tasks', 'aura_cal_delete_tasks', 'aura_cal_grade_tasks',
            'aura_cal_manage_grades', 'aura_cal_delete_grades', 'aura_cal_view_grades',
            'aura_cal_sync_gcal', 'aura_cal_manage_settings',
            'aura_library_create', 'aura_library_edit', 'aura_library_delete',
            'aura_library_loan_create', 'aura_library_loan_return', 'aura_library_loan_extend',
            'aura_library_loan_edit', 'aura_library_loan_delete', 'aura_library_view_loans_all',
            'aura_library_reports', 'aura_library_alerts', 'aura_library_settings', 'aura_library_audit',
            'aura_cert_template_view', 'aura_cert_template_create', 'aura_cert_template_edit',
            'aura_cert_template_delete', 'aura_cert_issue', 'aura_cert_revoke',
            'aura_cert_view_all', 'aura_cert_download_any', 'aura_cert_signatures_manage',
            'aura_cert_settings', 'aura_cert_reports',
            'aura_docverify_view_all', 'aura_docverify_create', 'aura_docverify_edit',
            'aura_docverify_download_pdf', 'aura_docverify_revoke', 'aura_docverify_delete',
            'aura_docverify_audit', 'aura_docverify_settings',
            'aura_forms_create', 'aura_forms_edit', 'aura_forms_delete',
            'aura_forms_view_responses_all', 'aura_forms_export', 'aura_forms_analytics',
            'aura_forms_assign', 'aura_forms_enrollment_review', 'aura_forms_settings', 'aura_forms_reports',
            'aura_academy_manage_courses', 'aura_academy_manage_students', 'aura_academy_manage_instructors',
            'aura_academy_grade', 'aura_academy_reports', 'aura_academy_settings',
        ];

        $has_staff_cap = false;
        foreach ( $staff_caps as $scap ) {
            if ( user_can( $user_id, $scap ) ) {
                $has_staff_cap = true;
                break;
            }
        }

        $can_admin = $is_admin || user_can( $user_id, 'edit_posts' ) || $has_staff_cap;

        // Docente / Instructor
        $is_teacher = (
            $is_admin ||
            user_can( $user_id, 'aura_cal_take_attendance' ) ||
            user_can( $user_id, 'aura_cal_manage_grades' ) ||
            user_can( $user_id, 'aura_cal_grade_tasks' ) ||
            user_can( $user_id, 'aura_cal_manage_tasks' ) ||
            user_can( $user_id, 'aura_academy_grade' ) ||
            in_array( 'academic_teacher', (array) $user->roles, true ) ||
            get_user_meta( $user_id, 'aura_cbac_profile_template', true ) === 'academic_teacher' ||
            ( ! empty( $student_record ) && ( $student_record->profile_type ?? '' ) === 'teacher' ) ||
            $is_assigned_as_teacher
        );

        // Estudiante
        $is_student = (
            user_can( $user_id, 'aura_students_view_own' ) ||
            user_can( $user_id, 'aura_students_payments_view_own' ) ||
            user_can( $user_id, 'aura_cal_submit_tasks' ) ||
            user_can( $user_id, 'aura_academy_learn' ) ||
            in_array( 'academic_student', (array) $user->roles, true ) ||
            get_user_meta( $user_id, 'aura_cbac_profile_template', true ) === 'academic_student' ||
            ( ! empty( $student_record ) && ( $student_record->profile_type ?? '' ) !== 'teacher' )
        );

        $can_student_portal = $is_student || $is_admin;

        $has_certificates = ! empty( $certificates_url ) && (
            $is_admin ||
            user_can( $user_id, 'aura_cert_download_own' ) ||
            user_can( $user_id, 'aura_cert_view_all' )
        );

        $has_forms = ! empty( $forms_portal_url ) && (
            $is_admin ||
            user_can( $user_id, 'aura_forms_submit' ) ||
            user_can( $user_id, 'aura_forms_view_responses_own' )
        );

        // 5. Determinar etiqueta, icono y badge de Rol Principal
        if ( $is_admin ) {
            $role_info = [
                'slug'        => 'administrator',
                'label'       => __( 'Director / Administrador', 'aura-suite' ),
                'badge_class' => 'badge-emerald',
                'icon'        => 'dashicons-businessperson',
                'color'       => '#10b981',
                'bg'          => 'rgba(16, 185, 129, 0.12)',
            ];
        } elseif ( $is_teacher ) {
            $role_info = [
                'slug'        => 'academic_teacher',
                'label'       => __( 'Profesor / Instructor', 'aura-suite' ),
                'badge_class' => 'badge-indigo',
                'icon'        => 'dashicons-welcome-learn-more',
                'color'       => '#4f46e5',
                'bg'          => 'rgba(79, 70, 229, 0.12)',
            ];
        } elseif ( user_can( $user_id, 'aura_finance_view_all' ) || user_can( $user_id, 'aura_finance_create' ) || user_can( $user_id, 'aura_finance_approve' ) ) {
            $role_info = [
                'slug'        => 'financial_manager',
                'label'       => __( 'Gestor Financiero / Tesorería', 'aura-suite' ),
                'badge_class' => 'badge-amber',
                'icon'        => 'dashicons-chart-bar',
                'color'       => '#d97706',
                'bg'          => 'rgba(217, 119, 6, 0.12)',
            ];
        } elseif ( user_can( $user_id, 'aura_vehicles_view_all' ) || user_can( $user_id, 'aura_vehicles_create' ) ) {
            $role_info = [
                'slug'        => 'logistics_manager',
                'label'       => __( 'Coordinador de Logística y Flota', 'aura-suite' ),
                'badge_class' => 'badge-amber',
                'icon'        => 'dashicons-car',
                'color'       => '#ea580c',
                'bg'          => 'rgba(234, 88, 12, 0.12)',
            ];
        } elseif ( user_can( $user_id, 'aura_library_view_loans_all' ) || user_can( $user_id, 'aura_library_create' ) ) {
            $role_info = [
                'slug'        => 'librarian',
                'label'       => __( 'Bibliotecario / Documental', 'aura-suite' ),
                'badge_class' => 'badge-emerald',
                'icon'        => 'dashicons-book-alt',
                'color'       => '#16a34a',
                'bg'          => 'rgba(22, 163, 74, 0.12)',
            ];
        } elseif ( user_can( $user_id, 'aura_students_approve' ) || user_can( $user_id, 'aura_students_create' ) ) {
            $role_info = [
                'slug'        => 'academic_coordinator',
                'label'       => __( 'Coordinador Académico', 'aura-suite' ),
                'badge_class' => 'badge-cyan',
                'icon'        => 'dashicons-welcome-learn-more',
                'color'       => '#0891b2',
                'bg'          => 'rgba(8, 145, 178, 0.12)',
            ];
        } elseif ( $is_student ) {
            $role_info = [
                'slug'        => 'academic_student',
                'label'       => __( 'Estudiante', 'aura-suite' ),
                'badge_class' => 'badge-violet',
                'icon'        => 'dashicons-id-alt',
                'color'       => '#8b5cf6',
                'bg'          => 'rgba(139, 92, 246, 0.12)',
            ];
        } else {
            $role_info = [
                'slug'        => 'user',
                'label'       => __( 'Miembro Institucional', 'aura-suite' ),
                'badge_class' => 'badge-slate',
                'icon'        => 'dashicons-admin-users',
                'color'       => '#6366f1',
                'bg'          => 'rgba(99, 102, 241, 0.12)',
            ];
        }

        return [
            'logged_in'          => true,
            'user'               => $user,
            'user_id'            => $user_id,
            'can_admin'          => $can_admin,
            'is_teacher'         => $is_teacher,
            'is_student'         => $is_student,
            'can_student_portal' => $can_student_portal,
            'has_certificates'   => $has_certificates,
            'has_forms'          => $has_forms,
            'primary_role'       => $role_info,
            'admin_panel_url'    => admin_url(),
            'teacher_portal_url' => $teacher_portal_url,
            'student_portal_url' => $student_portal_url,
            'certificates_url'   => $certificates_url,
            'forms_portal_url'   => $forms_portal_url,
            'logout_url'         => wp_logout_url( get_permalink() ?: home_url() ),
        ];
    }
}
