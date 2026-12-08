<?php
/**
 * Clase para gestionar transacciones financieras
 *
 * @package AuraBusinessSuite
 * @subpackage Financial
 */

// Prevenir acceso directo
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Clase Aura_Financial_Transactions
 * Gestiona el CRUD de transacciones financieras
 */
class Aura_Financial_Transactions {
    
    /**
     * Inicializar la clase
     */
    public static function init() {
        // AJAX handlers
        add_action('wp_ajax_aura_save_transaction', array(__CLASS__, 'ajax_save_transaction'));
        add_action('wp_ajax_aura_get_categories_by_type', array(__CLASS__, 'ajax_get_categories_by_type'));
        add_action('wp_ajax_aura_upload_receipt', array(__CLASS__, 'ajax_upload_receipt'));
        // Fase 6, Item 6.1: Búsqueda de usuarios WP para autocomplete
        add_action('wp_ajax_aura_search_users', array(__CLASS__, 'ajax_search_users'));
        add_action('wp_ajax_aura_search_counterparties', array(__CLASS__, 'ajax_search_counterparties'));
        
        // Migración: agregar columna deleted_by si no existe
        add_action('admin_init', array(__CLASS__, 'maybe_migrate_deleted_by'));
        // Migración: agregar columnas related_user_id y related_user_concept (Fase 6)
        add_action('admin_init', array(__CLASS__, 'maybe_migrate_related_user'));
        // Migración: agregar columna area_id (Fase 8.2)
        add_action('admin_init', array(__CLASS__, 'maybe_migrate_area_id'));
        // Migración: agregar columna expense_category_id (Fase 8.4)
        add_action('admin_init', array(__CLASS__, 'maybe_migrate_expense_category_id'));
        // Migración: agregar columna third_party_id si no existe
        add_action('admin_init', array(__CLASS__, 'maybe_migrate_third_party_id'));
        // Migración: agregar campos de cuentas origen/destino y bloque contable
        add_action('admin_init', array(__CLASS__, 'maybe_migrate_account_fields'));
        // Migración: eliminar columnas legacy de bloque/signo que ya no se usan
        add_action('admin_init', array(__CLASS__, 'maybe_drop_legacy_excel_fields'));
        // Migración: expandir ENUM transaction_type para incluir 'capital' (CapEx)
        add_action('admin_init', array(__CLASS__, 'maybe_migrate_capital_type'));
        // Migración: modificar receipt_file a TEXT para soporte de múltiples comprobantes y Drive
        add_action('admin_init', array(__CLASS__, 'maybe_migrate_receipt_file_text'));
        // Migración: agregar columnas currency, original_amount y exchange_rate para multidivisa inteligente
        add_action('admin_init', array(__CLASS__, 'maybe_migrate_currency_fields'));
        
        // Enqueue scripts and styles
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_scripts'));
    }
    
    /**
     * Enqueue scripts y styles
     */
    public static function enqueue_scripts($hook) {
        if (strpos($hook, '_page_aura-financial-new-transaction') === false && $hook !== 'toplevel_page_aura-suite') {
            return;
        }
        
        // jQuery UI Datepicker
        wp_enqueue_script('jquery-ui-datepicker');
        wp_enqueue_style('jquery-ui-css', 'https://code.jquery.com/ui/1.13.2/themes/smoothness/jquery-ui.css');
        
        // Scripts personalizados con anti-caché dinámico
        $js_ver  = AURA_VERSION . '.' . (file_exists(AURA_PLUGIN_DIR . 'assets/js/transaction-form.js') ? filemtime(AURA_PLUGIN_DIR . 'assets/js/transaction-form.js') : time());
        $css_ver = AURA_VERSION . '.' . (file_exists(AURA_PLUGIN_DIR . 'assets/css/transaction-form.css') ? filemtime(AURA_PLUGIN_DIR . 'assets/css/transaction-form.css') : time());

        wp_enqueue_script(
            'aura-transaction-form',
            AURA_PLUGIN_URL . 'assets/js/transaction-form.js',
            array('jquery', 'jquery-ui-datepicker'),
            $js_ver,
            true
        );
        
        // Styles personalizados con anti-caché dinámico
        wp_enqueue_style(
            'aura-transaction-form',
            AURA_PLUGIN_URL . 'assets/css/transaction-form.css',
            array(),
            $css_ver
        );
        
        // Localizar script
        // Construir mapa category_id => [area_id, ...] para auto-filtrado inverso (Fase 8.2)
        global $wpdb;
        $budgeted_map  = [];
        $budget_rows   = $wpdb->get_results(
            "SELECT DISTINCT category_id, area_id
             FROM {$wpdb->prefix}aura_finance_budgets
             WHERE is_active = 1
               AND category_id IS NOT NULL
               AND area_id    IS NOT NULL"
        );
        foreach ( $budget_rows as $br ) {
            $budgeted_map[ (int) $br->category_id ][] = (int) $br->area_id;
        }

        $base_currency = class_exists('Aura_Financial_Currency') ? Aura_Financial_Currency::get_base_currency() : 'MXN';
        $curr_config   = class_exists('Aura_Financial_Currency') ? Aura_Financial_Currency::get_config() : array();

        wp_localize_script('aura-transaction-form', 'auraTransactionData', array(
            'ajaxUrl'        => admin_url('admin-ajax.php'),
            'nonce'          => wp_create_nonce('aura_transaction_nonce'),
            'budgetsNonce'   => wp_create_nonce('aura_budgets_nonce'),
            'baseCurrency'   => $base_currency,
            'currencySymbol' => class_exists('Aura_Financial_Currency') ? Aura_Financial_Currency::get_currency_symbol() : '$',
            'currencyConfig' => $curr_config,
            'canViewBalances' => class_exists('Aura_Financial_Accounts') && Aura_Financial_Accounts::current_user_can_view_balances(),
            'messages' => array(
                'saving'                  => __('Guardando transacción...', 'aura-suite'),
                'success'                 => __('Transacción guardada exitosamente', 'aura-suite'),
                'error'                   => __('Error al guardar la transacción', 'aura-suite'),
                'uploadError'             => __('Error al subir el archivo', 'aura-suite'),
                'confirmLeave'            => __('Tienes cambios sin guardar. ¿Deseas salir?', 'aura-suite'),
                'noBudgetsForArea'        => __('Esta área no tiene presupuestos asignados para la fecha actual.', 'aura-suite'),
                'noBudgetForCat'          => __('No hay presupuesto activo para esta categoría en el área seleccionada.', 'aura-suite'),
                'overspend'               => __('⚠️ Este monto supera el disponible del presupuesto', 'aura-suite'),
                'loadingCats'             => __('Cargando categorías...', 'aura-suite'),
                'areaFilteredByCategory'  => __('Mostrando áreas con presupuesto para esta categoría.', 'aura-suite'),
            ),
            'maxFileSize'             => 5242880, // 5MB en bytes
            'allowedFileTypes'        => array('jpg', 'jpeg', 'png', 'pdf'),
            'budgetedAreasByCategory' => $budgeted_map,
        ));
    }
    
    /**
     * AJAX: Guardar transacción
     */
    public static function ajax_save_transaction() {
        // Verificar nonce
        check_ajax_referer('aura_transaction_nonce', 'nonce');
        
        // Verificar permisos
        if (!current_user_can('aura_finance_create')) {
            wp_send_json_error(array(
                'message' => __('No tienes permisos para crear transacciones', 'aura-suite')
            ));
        }
        
        // Obtener datos del POST
        $transaction_type = sanitize_text_field($_POST['transaction_type'] ?? '');
        $category_id = intval($_POST['category_id'] ?? 0);
        $amount = floatval($_POST['amount'] ?? 0);
        $transaction_date = sanitize_text_field($_POST['transaction_date'] ?? '');
        $description = sanitize_textarea_field($_POST['description'] ?? '');
        $payment_method = sanitize_text_field($_POST['payment_method'] ?? '');
        $reference_number = sanitize_text_field($_POST['reference_number'] ?? '');
        $recipient_payer = sanitize_text_field($_POST['recipient_payer'] ?? '');
        $notes = sanitize_textarea_field($_POST['notes'] ?? '');
        $tags = sanitize_text_field($_POST['tags'] ?? '');
        $receipt_file = sanitize_text_field($_POST['receipt_file'] ?? '');
        // Fase 6, Item 6.1: usuario vinculado y concepto por defecto
        $related_user_id = intval($_POST['related_user_id'] ?? 0);
        $third_party_id  = intval($_POST['third_party_id'] ?? 0);
        $related_user_concept = sanitize_key($_POST['related_user_concept'] ?? '');
        if (empty($related_user_concept)) {
            if ($related_user_id > 0) {
                $related_user_concept = ($transaction_type === 'income') ? 'charge_to_user' : 'payment_to_user';
            } else {
                $related_user_concept = 'unlinked';
            }
        }
        // Fase 8.4: categoría detallada del gasto (qué se compró / por qué ingresó)
        $expense_category_id = intval($_POST['expense_category_id'] ?? 0);
        $source_account_id = intval($_POST['source_account_id'] ?? 0);
        $destination_account_id = intval($_POST['destination_account_id'] ?? 0);

        // Bloque Multidivisa Inteligente: Moneda, Monto original y Tipo de cambio
        $base_currency = class_exists('Aura_Financial_Currency') ? Aura_Financial_Currency::get_base_currency() : 'MXN';
        $currency = !empty($_POST['currency']) ? strtoupper(sanitize_text_field($_POST['currency'])) : $base_currency;
        $original_amount = (isset($_POST['original_amount']) && $_POST['original_amount'] !== '') ? floatval($_POST['original_amount']) : null;
        $exchange_rate = (isset($_POST['exchange_rate']) && $_POST['exchange_rate'] !== '') ? floatval($_POST['exchange_rate']) : null;

        // Fase 8.2: área / programa con soporte CBAC y Scope Multi-Área
        $current_uid = get_current_user_id();
        $area_id     = null;
        if ( current_user_can( 'aura_areas_view_own' )
             && ! current_user_can( 'aura_areas_view_all' )
             && ! current_user_can( 'manage_options' ) ) {
            $allowed_areas = class_exists('Aura_Areas_Setup') ? Aura_Areas_Setup::get_user_area_ids( $current_uid ) : array();
            if ( empty( $allowed_areas ) ) {
                global $wpdb;
                $legacy_id = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}aura_areas WHERE responsible_user_id = %d AND status = 'active' LIMIT 1",
                    $current_uid
                ) );
                if ( $legacy_id > 0 ) {
                    $allowed_areas = array( $legacy_id );
                }
            }

            $posted_area = ! empty( $_POST['area_id'] ) ? absint( $_POST['area_id'] ) : 0;
            if ( $posted_area > 0 && in_array( $posted_area, $allowed_areas, true ) ) {
                $area_id = $posted_area;
            } elseif ( ! empty( $allowed_areas ) ) {
                $area_id = $allowed_areas[0];
            } else {
                $area_id = null;
            }
        } elseif ( ! empty( $_POST['area_id'] ) ) {
            $area_id = absint( $_POST['area_id'] ) ?: null;
        }
        
        // Validaciones
        $errors = array();
        
        if (empty($transaction_type) || !in_array($transaction_type, array('income', 'expense', 'capital'))) {
            $errors[] = __('Tipo de transacción inválido', 'aura-suite');
        }

        // expense_category_id es obligatorio (detalle del gasto)
        if ($expense_category_id <= 0) {
            $errors[] = __('Debe seleccionar la categoría del gasto', 'aura-suite');
        }

        // category_id es opcional (presupuesto del área); si está vacío se usará expense_category_id
        // No se valida como obligatorio aquí.
        
        if ($amount <= 0) {
            $errors[] = __('El monto debe ser mayor a 0', 'aura-suite');
        }
        
        if (empty($transaction_date)) {
            $errors[] = __('La fecha es requerida', 'aura-suite');
        }

        if ($transaction_type === 'income' && $destination_account_id <= 0) {
            $errors[] = __('En un ingreso debes seleccionar la cuenta destino.', 'aura-suite');
        }

        $uses_personal_funds = ($transaction_type === 'expense' && $source_account_id <= 0 && $related_user_id > 0);
        if ($transaction_type === 'expense' && $source_account_id <= 0 && !$uses_personal_funds) {
            $errors[] = __('En un egreso debes seleccionar la cuenta origen o vincular un usuario para registrar reembolso por dinero personal.', 'aura-suite');
        }

        if (strlen($description) < 10) {
            $errors[] = __('La descripción debe tener al menos 10 caracteres', 'aura-suite');
        }
        
        // Si hay errores, enviar respuesta
        if (!empty($errors)) {
            wp_send_json_error(array(
                'message' => implode('<br>', $errors)
            ));
        }
        
        // Verificar que la categoría del gasto (expense_category_id) existe y coincide con el tipo
        global $wpdb;
        $table_name = $wpdb->prefix . 'aura_finance_categories';

        $expense_category = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM $table_name WHERE id = %d AND is_active = 1",
            $expense_category_id
        ) );

        if ( ! $expense_category ) {
            wp_send_json_error( array(
                'message' => __( 'La categoría del gasto seleccionada no es válida o está inactiva', 'aura-suite' )
            ) );
        }

        if ( $expense_category->type !== 'both' && $expense_category->type !== $transaction_type ) {
            wp_send_json_error( array(
                'message' => __( 'La categoría del gasto no corresponde al tipo de transacción (ingreso/egreso)', 'aura-suite' )
            ) );
        }

        // Verificar la categoría del presupuesto (category_id) solo si fue seleccionada
        $category = null;
        if ( $category_id > 0 ) {
            $category = $wpdb->get_row( $wpdb->prepare(
                "SELECT * FROM $table_name WHERE id = %d AND is_active = 1",
                $category_id
            ) );
            if ( ! $category ) {
                wp_send_json_error( array(
                    'message' => __( 'La categoría del presupuesto no es válida o está inactiva', 'aura-suite' )
                ) );
            }
        }

        // Si no hay category_id explícito, usar expense_category_id como referencia para aprobación
        $effective_category_id = $category_id > 0 ? $category_id : $expense_category_id;

        // Fase 2.1: validar presupuesto anual/mensual para egresos.
        $budget_warning = '';
        if ($transaction_type === 'expense' && class_exists('Aura_Financial_Accounts')) {
            $budget_validation = Aura_Financial_Accounts::validate_expense_budget($transaction_date, $amount);
            if (!empty($budget_validation['warning'])) {
                $budget_warning = (string) $budget_validation['warning'];
            }

            if (isset($budget_validation['allowed']) && !$budget_validation['allowed']) {
                wp_send_json_error(array(
                    'message' => sprintf(
                        __('Transacción bloqueada por política de presupuesto. %s', 'aura-suite'),
                        $budget_warning
                    )
                ));
            }
        }
        
        // Insertar en la base de datos
        $transactions_table = $wpdb->prefix . 'aura_finance_transactions';
        
        // Campos de integración (opcionales, usados cuando otros módulos crean transacciones)
        $related_module = sanitize_text_field($_POST['related_module'] ?? '');
        $related_item_id = intval($_POST['related_item_id'] ?? 0);
        $related_action = sanitize_text_field($_POST['related_action'] ?? '');
        
        // SISTEMA DE APROBACIÓN AUTOMÁTICA (Item 2.6)
        // Determinar estado inicial y motivo basado en política, umbral y excepciones
        $transaction_data = array(
            'transaction_type' => $transaction_type,
            'category_id' => $effective_category_id,
            'expense_category_id' => $expense_category_id > 0 ? $expense_category_id : null,
            'amount' => $amount,
            'area_id' => $area_id,
            'related_module' => !empty($related_module) ? $related_module : null,
            'related_action' => !empty($related_action) ? $related_action : null,
        );
        
        $approval_eval  = Aura_Financial_Settings::evaluate_transaction($transaction_data);
        $initial_status = $approval_eval['status'];
        $current_user_id = get_current_user_id();
        
        // Preparar datos de inserción
        $insert_data = array(
            'transaction_type' => $transaction_type,
            'category_id' => $effective_category_id,  // presupuesto o fallback a gasto
            'amount' => $amount,
            'transaction_date' => $transaction_date,
            'description' => $description,
            'notes' => $notes,
            'status' => $initial_status,
            'payment_method' => $payment_method,
            'source_account_id' => $source_account_id > 0 ? $source_account_id : null,
            'destination_account_id' => $destination_account_id > 0 ? $destination_account_id : null,
            'reference_number' => $reference_number,
            'recipient_payer' => $recipient_payer,
            'receipt_file' => $receipt_file,
            'tags' => $tags,
            'related_module' => !empty($related_module) ? $related_module : null,
            'related_item_id' => $related_item_id > 0 ? $related_item_id : null,
            'related_action' => !empty($related_action) ? $related_action : null,
            // Fase 6, Item 6.1
            'related_user_id'      => $related_user_id > 0 ? $related_user_id : null,
            'related_user_concept' => !empty($related_user_concept) ? $related_user_concept : null,
            'third_party_id'       => $third_party_id > 0 ? $third_party_id : null,
            // Fase 8.2: área / programa
            'area_id'              => $area_id,
            // Fase 8.4: categoría detallada del gasto
            'expense_category_id'  => $expense_category_id > 0 ? $expense_category_id : null,
            // Multidivisa Inteligente
            'currency'             => $currency,
            'original_amount'      => ($original_amount !== null && $original_amount > 0) ? $original_amount : null,
            'exchange_rate'        => ($exchange_rate !== null && $exchange_rate > 0) ? $exchange_rate : null,
            'created_by' => $current_user_id,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        );
        
        $insert_formats = array(
            '%s', // transaction_type
            '%d', // category_id
            '%f', // amount
            '%s', // transaction_date
            '%s', // description
            '%s', // notes
            '%s', // status
            '%s', // payment_method
            '%d', // source_account_id
            '%d', // destination_account_id
            '%s', // reference_number
            '%s', // recipient_payer
            '%s', // receipt_file
            '%s', // tags
            '%s', // related_module
            '%d', // related_item_id
            '%s', // related_action
            '%d', // related_user_id (Fase 6)
            '%s', // related_user_concept (Fase 6)
            '%d', // third_party_id
            '%d', // area_id (Fase 8.2)
            '%d', // expense_category_id (Fase 8.4)
            '%s', // currency
            '%f', // original_amount
            '%f', // exchange_rate
            '%d', // created_by
            '%s', // created_at
            '%s', // updated_at
        );
        
        // Si fue auto-aprobada, agregar campos de aprobación
        if ($initial_status === 'approved') {
            $insert_data['approved_by'] = $current_user_id;
            $insert_data['approved_at'] = current_time('mysql');
            $insert_formats[] = '%d'; // approved_by
            $insert_formats[] = '%s'; // approved_at
        }
        
        $result = $wpdb->insert(
            $transactions_table,
            $insert_data,
            $insert_formats
        );
        
        if ($result === false) {
            wp_send_json_error(array(
                'message' => __('Error al guardar la transacción en la base de datos', 'aura-suite'),
                'error' => $wpdb->last_error
            ));
        }
        
        $transaction_id = $wpdb->insert_id;

        if ( class_exists( 'Aura_Financial_Accounts' ) && in_array( $initial_status, array( 'approved', 'auto_approved' ), true ) ) {
            Aura_Financial_Accounts::sync_transaction_accounts(
                $transaction_id,
                $transaction_type,
                $amount,
                $source_account_id,
                $destination_account_id,
                array(
                    'currency'        => $currency,
                    'account_amount'  => $original_amount,
                    'exchange_rate'   => $exchange_rate,
                    'notes'           => $description,
                )
            );

            if ($uses_personal_funds) {
                Aura_Financial_Accounts::maybe_create_reimbursement_from_transaction(
                    $transaction_id,
                    $related_user_id,
                    $amount,
                    $description
                );
            }
        }
        
        // Hook para extensiones
        do_action('aura_finance_transaction_created', $transaction_id, $transaction_type, $amount);
        
        // Preparar mensaje de respuesta según el estado
        if ($initial_status === 'approved') {
            // Transacción auto-aprobada
            $threshold = (float) ($approval_eval['threshold'] ?? get_option('aura_finance_auto_approval_threshold', 0));
            $currency_symbol = get_option('aura_currency_symbol', '$');
            $auto_reason = !empty($approval_eval['reason'])
                ? $approval_eval['reason']
                : sprintf(__('Auto-aprobada por estar bajo el umbral configurado de %s%s', 'aura-suite'), $currency_symbol, number_format($threshold, 2));
            $message = sprintf(
                __('✅ Transacción aprobada automáticamente (%s)', 'aura-suite'),
                $auto_reason
            );
            
            // Registrar en historial de auditoría
            $history_table = $wpdb->prefix . 'aura_finance_transaction_history';
            $wpdb->insert(
                $history_table,
                array(
                    'transaction_id' => $transaction_id,
                    'field_changed' => 'status',
                    'old_value' => '-',
                    'new_value' => 'approved',
                    'change_reason' => $auto_reason,
                    'changed_by' => $current_user_id,
                    'changed_at' => current_time('mysql')
                ),
                array('%d', '%s', '%s', '%s', '%s', '%d', '%s')
            );
            
            // Hook específico para auto-aprobación
            do_action('aura_finance_transaction_auto_approved', $transaction_id, $amount, $threshold);
            
        } else {
            // Transacción pendiente de aprobación
            $pending_reason = !empty($approval_eval['reason']) ? ' ' . $approval_eval['reason'] : '';
            $message = __('Transacción guardada exitosamente. Está pendiente de aprobación.', 'aura-suite') . $pending_reason;
            
            // Notificar a aprobadores (hook existente)
            do_action('aura_finance_transaction_pending_approval', $transaction_id);
        }

        if (!empty($budget_warning)) {
            $message .= ' ' . sprintf(__('Aviso de presupuesto: %s', 'aura-suite'), $budget_warning);
        }
        
        // Respuesta exitosa
        wp_send_json_success(array(
            'message' => $message,
            'transaction_id' => $transaction_id,
            'status' => $initial_status,
            'is_auto_approved' => $initial_status === 'approved',
            'approval_reason' => $approval_eval['reason'] ?? '',
            'budget_warning' => $budget_warning,
            'redirect_url' => admin_url('admin.php?page=aura-financial-transactions')
        ));
    }
    
    /**
     * AJAX: Obtener categorías por tipo
     */
    public static function ajax_get_categories_by_type() {
        check_ajax_referer('aura_transaction_nonce', 'nonce');
        
        $type = sanitize_text_field($_POST['type'] ?? $_POST['transaction_type'] ?? '');
        
        if (!in_array($type, array('income', 'expense', 'capital'))) {
            wp_send_json_error(array(
                'message' => __('Tipo inválido', 'aura-suite')
            ));
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'aura_finance_categories';
        
        if ($type === 'capital') {
            $categories = $wpdb->get_results(
                "SELECT id, name, parent_id, color, icon, description FROM $table_name 
                 WHERE (is_capex = 1 OR type = 'capital') AND is_active = 1 
                 ORDER BY display_order ASC, name ASC"
            );
        } else {
            $categories = $wpdb->get_results($wpdb->prepare(
                "SELECT id, name, parent_id, color, icon, description FROM $table_name 
                 WHERE (type = %s OR type = 'both') AND is_active = 1 
                 ORDER BY display_order ASC, name ASC",
                $type
            ));
        }
        
        // Organizar en estructura jerárquica
        $hierarchy = self::build_category_hierarchy($categories);
        
        wp_send_json_success(array(
            'categories' => $hierarchy
        ));
    }
    
    /**
     * AJAX: Subir comprobante
     */
    public static function ajax_upload_receipt() {
        check_ajax_referer('aura_transaction_nonce', 'nonce');
        
        if (!current_user_can('aura_finance_create')) {
            wp_send_json_error(array(
                'message' => __('No tienes permisos para subir archivos', 'aura-suite')
            ));
        }
        
        if (!isset($_FILES['receipt_file'])) {
            wp_send_json_error(array(
                'message' => __('No se recibió ningún archivo', 'aura-suite')
            ));
        }
        
        // Validar archivo
        $file = $_FILES['receipt_file'];
        $allowed_types = array('image/jpeg', 'image/png', 'application/pdf');
        $max_size = 5242880; // 5MB
        
        if (!in_array($file['type'], $allowed_types)) {
            wp_send_json_error(array(
                'message' => __('Tipo de archivo no permitido. Solo JPG, PNG o PDF', 'aura-suite')
            ));
        }
        
        if ($file['size'] > $max_size) {
            wp_send_json_error(array(
                'message' => __('El archivo excede el tamaño máximo de 5MB', 'aura-suite')
            ));
        }
        
        // Crear directorio personalizado para recibos
        $upload_dir = wp_upload_dir();
        $custom_dir = $upload_dir['basedir'] . '/aura-finance/receipts';
        $custom_url = $upload_dir['baseurl'] . '/aura-finance/receipts';
        
        // Crear directorio si no existe
        if (!file_exists($custom_dir)) {
            wp_mkdir_p($custom_dir);
            
            // Crear archivo .htaccess para proteger acceso directo
            $htaccess_content = "Options -Indexes\n";
            $htaccess_content .= "<FilesMatch \"\\.(jpg|jpeg|png|pdf)$\">\n";
            $htaccess_content .= "  Order Allow,Deny\n";
            $htaccess_content .= "  Allow from all\n";
            $htaccess_content .= "</FilesMatch>";
            file_put_contents($custom_dir . '/.htaccess', $htaccess_content);
        }
        
        // Subir archivo usando WordPress con directorio personalizado
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        
        // Generar nombre único para el archivo
        $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $unique_filename = wp_unique_filename($custom_dir, time() . '_' . sanitize_file_name($file['name']));
        
        // Filtro para cambiar el directorio de subida
        add_filter('upload_dir', function($dirs) use ($custom_dir, $custom_url) {
            $dirs['path'] = $custom_dir;
            $dirs['url'] = $custom_url;
            $dirs['subdir'] = '';
            return $dirs;
        });
        
        $upload = wp_handle_upload($file, array('test_form' => false));
        
        // Remover el filtro
        remove_all_filters('upload_dir');
        
        if (isset($upload['error'])) {
            wp_send_json_error(array(
                'message' => $upload['error']
            ));
        }
        
        // Extraer solo el nombre del archivo (sin la ruta completa)
        $filename = basename($upload['file']);
        
        // Extraer la Fecha de Operación de la transacción enviada o desde la base de datos
        $transaction_date = !empty($_POST['transaction_date']) ? sanitize_text_field($_POST['transaction_date']) : '';
        if (empty($transaction_date) && !empty($_POST['transaction_id'])) {
            global $wpdb;
            $tx_id = absint($_POST['transaction_id']);
            if ($tx_id > 0) {
                $transaction_date = $wpdb->get_var($wpdb->prepare(
                    "SELECT transaction_date FROM {$wpdb->prefix}aura_finance_transactions WHERE id = %d",
                    $tx_id
                ));
            }
        }

        // --- Fase Google Drive ---
        $drive_manager = new Aura_Drive_Manager();
        if ($drive_manager->is_ready()) {
            $drive_res = $drive_manager->upload_file($upload['file'], $filename, $file['type'], 'Finanzas', $transaction_date);
            if ($drive_res && is_array($drive_res)) {
                $main_url = $drive_res['file_url'] ?? $drive_res['view_url'];
                wp_send_json_success(array(
                    'file_url'      => $main_url,
                    'file_path'     => $main_url,
                    'view_url'      => $main_url,
                    'preview_url'   => $drive_res['preview_url'] ?? $main_url,
                    'thumbnail_url' => $drive_res['thumbnail_url'] ?? $main_url,
                    'download_url'  => $drive_res['download_url'] ?? $main_url,
                    'file_id'       => $drive_res['file_id'] ?? '',
                    'filename'      => $filename,
                    'mime_type'     => $file['type'],
                    'is_drive'      => true
                ));
            } elseif ($drive_res && is_string($drive_res)) {
                $file_id = Aura_Drive_Manager::extract_file_id($drive_res);
                wp_send_json_success(array(
                    'file_url'      => $drive_res,
                    'file_path'     => $drive_res,
                    'view_url'      => $drive_res,
                    'preview_url'   => Aura_Drive_Manager::get_preview_url($drive_res),
                    'thumbnail_url' => Aura_Drive_Manager::get_thumbnail_url($drive_res),
                    'download_url'  => Aura_Drive_Manager::get_download_url($drive_res),
                    'file_id'       => $file_id,
                    'filename'      => $filename,
                    'mime_type'     => $file['type'],
                    'is_drive'      => true
                ));
            }
        }
        
        $is_img = preg_match('/\.(jpg|jpeg|png|webp|gif)$/i', $filename);
        wp_send_json_success(array(
            'file_url'      => $upload['url'],
            'file_path'     => $filename, // Solo el nombre del archivo local
            'view_url'      => $upload['url'],
            'preview_url'   => $upload['url'],
            'thumbnail_url' => $upload['url'],
            'download_url'  => $upload['url'],
            'file_id'       => '',
            'filename'      => $filename,
            'mime_type'     => $file['type'],
            'is_img'        => (bool)$is_img,
            'is_drive'      => false
        ));
    }
    
    /**
     * Construir jerarquía de categorías
     */
    private static function build_category_hierarchy($categories, $parent_id = null) {
        $hierarchy = array();
        $id_map = array();
        foreach ($categories as $c) {
            $id_map[(int)$c->id] = true;
        }
        
        foreach ($categories as $category) {
            $cat_parent = !empty($category->parent_id) ? (int)$category->parent_id : null;
            $is_root_match = false;
            
            if ($parent_id === null) {
                // Es raíz si no tiene padre O si su padre no está en la lista filtrada
                $is_root_match = (empty($cat_parent) || !isset($id_map[$cat_parent]));
            } else {
                $is_root_match = ($cat_parent === (int)$parent_id);
            }

            if ($is_root_match) {
                $children = self::build_category_hierarchy($categories, $category->id);
                
                $item = array(
                    'id'          => (int)$category->id,
                    'name'        => $category->name,
                    'color'       => $category->color,
                    'icon'        => $category->icon,
                    'description' => $category->description ?? '',
                );
                
                if (!empty($children)) {
                    $item['children'] = $children;
                }
                
                $hierarchy[] = $item;
            }
        }
        
        return $hierarchy;
    }
    
    /**
     * Obtener transacción por ID
     */
    public static function get_transaction($transaction_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'aura_finance_transactions';
        
        $transaction = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE id = %d",
            $transaction_id
        ));
        
        return $transaction;
    }
    
    /**
     * Obtener transacciones con filtros
     */
    public static function get_transactions($args = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'aura_finance_transactions';
        
        $defaults = array(
            'type' => '',
            'status' => '',
            'category_id' => 0,
            'start_date' => '',
            'end_date' => '',
            'limit' => 20,
            'offset' => 0,
            'orderby' => 'transaction_date',
            'order' => 'DESC',
        );
        
        $args = wp_parse_args($args, $defaults);
        
        $where = array('deleted_at IS NULL');
        
        if (!empty($args['type'])) {
            $where[] = $wpdb->prepare('transaction_type = %s', $args['type']);
        }
        
        if (!empty($args['status'])) {
            $where[] = $wpdb->prepare('status = %s', $args['status']);
        }
        
        if ($args['category_id'] > 0) {
            $where[] = $wpdb->prepare('category_id = %d', $args['category_id']);
        }
        
        if (!empty($args['start_date'])) {
            $where[] = $wpdb->prepare('transaction_date >= %s', $args['start_date']);
        }
        
        if (!empty($args['end_date'])) {
            $where[] = $wpdb->prepare('transaction_date <= %s', $args['end_date']);
        }
        
        $where_clause = implode(' AND ', $where);
        $order_clause = sprintf('ORDER BY %s %s', $args['orderby'], $args['order']);
        $limit_clause = sprintf('LIMIT %d OFFSET %d', $args['limit'], $args['offset']);
        
        $sql = "SELECT * FROM $table_name WHERE $where_clause $order_clause $limit_clause";
        
        $transactions = $wpdb->get_results($sql);
        
        return $transactions;
    }
    
    /**
     * Crear transacción vinculada a otro módulo (método público para integraciones)
     * 
     * Este método permite a otros módulos (Inventario, Estudiantes, etc.) crear
     * transacciones financieras automáticamente con vinculación bidireccional.
     * 
     * @since 1.0.0
     * @param array $args Argumentos de la transacción
     *   @type string $transaction_type     'income' o 'expense' (requerido)
     *   @type int    $category_id          ID de categoría financiera (requerido)
     *   @type float  $amount               Monto de la transacción (requerido)
     *   @type string $description          Descripción (requerido)
     *   @type string $transaction_date     Fecha formato Y-m-d (opcional, default hoy)
     *   @type string $related_module       'inventory', 'students', 'library', 'vehicles' (requerido)
     *   @type int    $related_item_id      ID del item en módulo relacionado (requerido)
     *   @type string $related_action       'purchase', 'maintenance', 'payment', 'enrollment', etc. (requerido)
     *   @type string $notes                Notas adicionales (opcional)
     *   @type string $payment_method       Método de pago (opcional)
     *   @type string $reference_number     Número de referencia (opcional)
     *   @type string $recipient_payer      Beneficiario/Pagador (opcional)
     *   @type string $status               'pending', 'approved', 'rejected' (opcional, default 'approved')
     * 
     * @return int|false ID de transacción creada o false en error
     * 
     * @example
     * // Ejemplo 1: Mantenimiento de inventario
     * $transaction_id = Aura_Financial_Transactions::create_related_transaction(array(
     *     'transaction_type' => 'expense',
     *     'category_id' => 15, // ID de "Mantenimiento → Herramientas de Motor"
     *     'amount' => 150.00,
     *     'description' => 'Mantenimiento externo de motoguadaña Yamaha',
     *     'related_module' => 'inventory',
     *     'related_item_id' => 45, // ID del equipo
     *     'related_action' => 'maintenance',
     *     'payment_method' => 'Efectivo',
     *     'status' => 'approved'
     * ));
     * 
     * @example
     * // Ejemplo 2: Pago de estudiante
     * $transaction_id = Aura_Financial_Transactions::create_related_transaction(array(
     *     'transaction_type' => 'income',
     *     'category_id' => 8, // ID de "Inscripciones → Inscripción de Estudiantes"
     *     'amount' => 100.00,
     *     'description' => 'Pago de cuota #2 - Juan Pérez',
     *     'related_module' => 'students',
     *     'related_item_id' => 23, // ID del estudiante
     *     'related_action' => 'payment',
     *     'status' => 'approved'
     * ));
     */
    public static function create_related_transaction($args) {
        global $wpdb;
        
        // Validar campos requeridos
        $required = array('transaction_type', 'category_id', 'amount', 'description', 'related_module', 'related_item_id', 'related_action');
        foreach ($required as $field) {
            if (empty($args[$field])) {
                if ( defined('WP_DEBUG') && WP_DEBUG ) {
                    error_log("AURA Finance: Campo requerido faltante: $field");
                }
                return false;
            }
        }
        
        // Validar tipo de transacción
        if (!in_array($args['transaction_type'], array('income', 'expense', 'capital'))) {
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log("AURA Finance: Tipo de transacción inválido: {$args['transaction_type']}");
            }
            return false;
        }
        
        // Validar módulo relacionado
        $valid_modules = array('inventory', 'students', 'library', 'vehicles', 'forms', 'academy');
        if (!in_array($args['related_module'], $valid_modules)) {
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log("AURA Finance: Módulo relacionado inválido: {$args['related_module']}");
            }
            return false;
        }
        
        // Preparar datos con valores por defecto
        $transaction_data = array(
            'transaction_type'   => sanitize_text_field($args['transaction_type']),
            'category_id'        => intval($args['category_id']),
            'amount'             => floatval($args['amount']),
            'transaction_date'   => isset($args['transaction_date']) ? sanitize_text_field($args['transaction_date']) : current_time('Y-m-d'),
            'description'        => sanitize_textarea_field($args['description']),
            'notes'              => isset($args['notes']) ? sanitize_textarea_field($args['notes']) : '',
            'status'             => isset($args['status']) ? sanitize_text_field($args['status']) : 'approved',
            'payment_method'     => isset($args['payment_method']) ? sanitize_text_field($args['payment_method']) : '',
            'reference_number'   => isset($args['reference_number']) ? sanitize_text_field($args['reference_number']) : '',
            'recipient_payer'    => isset($args['recipient_payer']) ? sanitize_text_field($args['recipient_payer']) : '',
            'related_module'     => sanitize_text_field($args['related_module']),
            'related_item_id'    => intval($args['related_item_id']),
            'related_action'     => sanitize_text_field($args['related_action']),
            'created_by'         => get_current_user_id() > 0 ? get_current_user_id() : 1,
            'created_at'         => current_time('mysql'),
            'updated_at'         => current_time('mysql'),
        );
        
        // Si el estado es 'approved', agregar datos de aprobación
        if ($transaction_data['status'] === 'approved') {
            $transaction_data['approved_by'] = $transaction_data['created_by'];
            $transaction_data['approved_at'] = current_time('mysql');
        }
        
        // Insertar en base de datos
        $transactions_table = $wpdb->prefix . 'aura_finance_transactions';
        $result = $wpdb->insert($transactions_table, $transaction_data);
        
        if ($result === false) {
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log("AURA Finance: Error al crear transacción relacionada - " . $wpdb->last_error);
            }
            return false;
        }
        
        $transaction_id = $wpdb->insert_id;
        
        // Hook para extensiones
        do_action('aura_finance_related_transaction_created', $transaction_id, $args['related_module'], $args['related_item_id']);
        
        if ( defined('WP_DEBUG') && WP_DEBUG ) {
            error_log("AURA Finance: Transacción relacionada creada - ID: $transaction_id, Módulo: {$args['related_module']}, Item: {$args['related_item_id']}");
        }
        
        return $transaction_id;
    }
    
    /**
     * Crear tablas de transacciones financieras en la base de datos
     * Se ejecuta en el hook de activación del plugin
     * 
     * Crea 3 tablas:
     * 1. wp_aura_finance_transactions - Transacciones principales
     * 2. wp_aura_finance_budgets - Presupuestos por categoría
     * 3. wp_aura_finance_transaction_history - Historial de cambios (auditoría)
     * 
     * @since 1.0.0
     * @return void
     */
    public static function create_transactions_table() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        
        // Tabla principal de transacciones financieras
        $table_transactions = $wpdb->prefix . 'aura_finance_transactions';
        
        $sql_transactions = "CREATE TABLE IF NOT EXISTS $table_transactions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            transaction_type ENUM('income', 'expense', 'capital') NOT NULL,
            category_id BIGINT UNSIGNED NOT NULL,
            amount DECIMAL(15, 2) NOT NULL,
            currency VARCHAR(10) NULL DEFAULT 'MXN',
            original_amount DECIMAL(15, 2) NULL,
            exchange_rate DECIMAL(12, 4) NULL,
            transaction_date DATE NOT NULL,
            description TEXT NOT NULL,
            notes TEXT,
            status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
            payment_method VARCHAR(50),
            source_account_id BIGINT UNSIGNED NULL,
            destination_account_id BIGINT UNSIGNED NULL,
            reference_number VARCHAR(100),
            recipient_payer VARCHAR(255),
            receipt_file VARCHAR(255),
            tags VARCHAR(500),
            related_module ENUM('inventory', 'library', 'vehicles', 'forms', 'students', 'academy') NULL COMMENT 'Módulo que generó transacción',
            related_item_id BIGINT UNSIGNED NULL COMMENT 'ID del item en módulo relacionado',
            related_action VARCHAR(50) NULL COMMENT 'Acción: purchase, maintenance, rental, loan, payment, enrollment',
            created_by BIGINT UNSIGNED NOT NULL,
            approved_by BIGINT UNSIGNED NULL,
            approved_at DATETIME NULL,
            rejection_reason TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            deleted_at DATETIME NULL,
            deleted_by BIGINT UNSIGNED NULL,
            INDEX idx_type (transaction_type),
            INDEX idx_category (category_id),
            INDEX idx_status (status),
            INDEX idx_date (transaction_date),
            INDEX idx_deleted (deleted_at),
            INDEX idx_related (related_module, related_item_id),
            INDEX idx_created_by (created_by)
        ) $charset_collate;";
        
        // Tabla de presupuestos por categoría
        $table_budgets = $wpdb->prefix . 'aura_finance_budgets';
        
        $sql_budgets = "CREATE TABLE IF NOT EXISTS $table_budgets (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            category_id BIGINT UNSIGNED NOT NULL,
            budget_amount DECIMAL(15, 2) NOT NULL,
            period_type ENUM('monthly', 'quarterly', 'yearly') DEFAULT 'monthly',
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            alert_threshold INT DEFAULT 80 COMMENT 'Porcentaje de alerta cuando se alcanza',
            is_active BOOLEAN DEFAULT 1,
            created_by BIGINT UNSIGNED NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_category (category_id),
            INDEX idx_active (is_active),
            INDEX idx_period (start_date, end_date)
        ) $charset_collate;";
        
        // Tabla de historial de cambios (auditoría de ediciones)
        $table_history = $wpdb->prefix . 'aura_finance_transaction_history';
        
        $sql_history = "CREATE TABLE IF NOT EXISTS $table_history (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            transaction_id BIGINT UNSIGNED NOT NULL,
            field_changed VARCHAR(100) NOT NULL COMMENT 'Nombre del campo modificado',
            old_value TEXT COMMENT 'Valor anterior',
            new_value TEXT COMMENT 'Valor nuevo',
            changed_by BIGINT UNSIGNED NOT NULL,
            change_reason TEXT COMMENT 'Motivo del cambio (opcional)',
            changed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_transaction (transaction_id),
            INDEX idx_changed_at (changed_at),
            INDEX idx_changed_by (changed_by)
        ) $charset_collate;";
        
        // Ejecutar creación de tablas usando dbDelta para manejo seguro
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        dbDelta($sql_transactions);
        dbDelta($sql_budgets);
        dbDelta($sql_history);
        
        // Registrar versiones de las tablas
        add_option('aura_finance_transactions_db_version', '1.0');
        add_option('aura_finance_budgets_db_version', '1.0');
        add_option('aura_finance_transaction_history_db_version', '1.0');
        
        // Log de éxito (solo en modo debug)
        if ( defined('WP_DEBUG') && WP_DEBUG ) {
            error_log('AURA: Tablas financieras creadas exitosamente - transactions, budgets, transaction_history');
        }
    }
    
    /**
     * Migración: agregar columna deleted_by a la tabla de transacciones si no existe
     * Se ejecuta en admin_init para instalaciones existentes
     *
     * @since 1.0.0
     * @return void
     */
    public static function maybe_migrate_deleted_by() {
        // Comprobar si ya se hizo esta migración
        if (get_option('aura_finance_deleted_by_migrated')) {
            return;
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'aura_finance_transactions';
        
        // Verificar si la columna ya existe
        $column_exists = $wpdb->get_results($wpdb->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'deleted_by'",
            DB_NAME,
            $table
        ));

        if (empty($column_exists)) {
            $wpdb->query("ALTER TABLE $table ADD COLUMN deleted_by BIGINT UNSIGNED NULL AFTER deleted_at");
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log('AURA: Columna deleted_by agregada a ' . $table);
            }
        }

        update_option('aura_finance_deleted_by_migrated', '1.0');
    }

    /**
     * Migración Fase 6, Item 6.1: agregar related_user_id y related_user_concept
     * si las columnas no existen en la tabla de transacciones.
     *
     * @since 1.0.1
     * @return void
     */
    public static function maybe_migrate_related_user(): void {
        if ( get_option( 'aura_finance_related_user_migrated' ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'aura_finance_transactions';

        $columns = $wpdb->get_col( $wpdb->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
            DB_NAME,
            $table
        ) );

        if ( ! in_array( 'related_user_id', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN related_user_id BIGINT UNSIGNED NULL AFTER recipient_payer" );
            if ( defined('WP_DEBUG') && WP_DEBUG ) { error_log( 'AURA: Columna related_user_id agregada a ' . $table ); }
        }

        if ( ! in_array( 'related_user_concept', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN related_user_concept VARCHAR(100) NULL AFTER related_user_id" );
            if ( defined('WP_DEBUG') && WP_DEBUG ) { error_log( 'AURA: Columna related_user_concept agregada a ' . $table ); }
        }

        if ( ! in_array( 'related_user_id', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD INDEX idx_related_user (related_user_id)" );
        }

        update_option( 'aura_finance_related_user_migrated', '1.0' );
    }

    /**
     * Migración Fase 8.2: agregar columna area_id a la tabla de transacciones
     * si la columna no existe.
     *
     * @since 1.0.2
     * @return void
     */
    public static function maybe_migrate_area_id(): void {
        if ( get_option( 'aura_finance_area_id_migrated_v1' ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'aura_finance_transactions';

        $columns = $wpdb->get_col( $wpdb->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
            DB_NAME,
            $table
        ) );

        if ( ! in_array( 'area_id', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN area_id BIGINT UNSIGNED NULL AFTER related_user_concept" );
            $wpdb->query( "ALTER TABLE {$table} ADD INDEX idx_area (area_id)" );
            if ( defined('WP_DEBUG') && WP_DEBUG ) { error_log( 'AURA: Columna area_id agregada a ' . $table ); }
        }

        update_option( 'aura_finance_area_id_migrated_v1', '1.0' );
    }

    /**
     * Migración Fase 8.4: agregar columna expense_category_id a la tabla de transacciones.
     * Almacena la categoría detallada que describe en qué se usó el dinero.
     *
     * @since 1.0.3
     * @return void
     */
    public static function maybe_migrate_expense_category_id(): void {
        if ( get_option( 'aura_finance_expense_cat_migrated_v1' ) ) {
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'aura_finance_transactions';

        $columns = $wpdb->get_col( $wpdb->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
            DB_NAME,
            $table
        ) );

        if ( ! in_array( 'expense_category_id', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN expense_category_id INT NULL DEFAULT NULL AFTER area_id" );
            $wpdb->query( "ALTER TABLE {$table} ADD INDEX idx_expense_cat (expense_category_id)" );
            if ( defined('WP_DEBUG') && WP_DEBUG ) { error_log( 'AURA: Columna expense_category_id agregada a ' . $table ); }
        }

        // Sincronizar category_id = expense_category_id en transacciones generales
        if ( ! get_option( 'aura_finance_expense_cat_sync_v2' ) ) {
            $wpdb->query( "UPDATE {$table} SET category_id = expense_category_id WHERE expense_category_id IS NOT NULL AND expense_category_id > 0 AND (area_id IS NULL OR area_id = 0)" );
            update_option( 'aura_finance_expense_cat_sync_v2', '1.0' );
        }

        // Sincronizar third_party_id si recipient_payer coincide con un tercero registrado
        $tp_table = $wpdb->prefix . 'aura_finance_third_parties';
        if ( ! get_option( 'aura_finance_tp_sync_v1' ) && $wpdb->get_var("SHOW TABLES LIKE '{$tp_table}'") === $tp_table ) {
            $wpdb->query( "UPDATE {$table} t INNER JOIN {$tp_table} tp ON (t.recipient_payer = tp.commercial_name OR t.recipient_payer = tp.full_name) SET t.third_party_id = tp.id WHERE t.third_party_id IS NULL AND t.recipient_payer IS NOT NULL AND t.recipient_payer != ''" );
            update_option( 'aura_finance_tp_sync_v1', '1.0' );
        }

        update_option( 'aura_finance_expense_cat_migrated_v1', '1.0' );
    }

    /**
     * Migración: agregar columna third_party_id a la tabla de transacciones.
     *
     * @since 1.1.0
     * @return void
     */
    public static function maybe_migrate_third_party_id(): void {
        if ( get_option( 'aura_finance_third_party_id_migrated_v1' ) ) {
            return;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'aura_finance_transactions';

        $columns = $wpdb->get_col( $wpdb->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
            DB_NAME,
            $table
        ) );

        if ( ! in_array( 'third_party_id', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN third_party_id BIGINT UNSIGNED NULL AFTER recipient_payer" );
            $wpdb->query( "ALTER TABLE {$table} ADD INDEX idx_third_party_id (third_party_id)" );
            if ( defined('WP_DEBUG') && WP_DEBUG ) { error_log( 'AURA: Columna third_party_id agregada a ' . $table ); }
        }

        update_option( 'aura_finance_third_party_id_migrated_v1', '1.0' );
    }

    /**
     * Migración: Expandir ENUM transaction_type para incluir 'capital'.
     * Gastos de Capital (CapEx) = adquisiciones financiadas por donaciones externas
     * que no deben afectar los porcentajes de gasto operacional mensual.
     *
     * @since 1.1.0
     * @return void
     */
    public static function maybe_migrate_capital_type(): void {
        if ( get_option( 'aura_finance_capital_type_migrated_v1' ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'aura_finance_transactions';

        // Verificar el ENUM actual
        $column_info = $wpdb->get_row( $wpdb->prepare(
            "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'transaction_type'",
            DB_NAME,
            $table
        ) );

        if ( $column_info && strpos( $column_info->COLUMN_TYPE, 'capital' ) === false ) {
            $wpdb->query(
                "ALTER TABLE {$table}
                 MODIFY COLUMN transaction_type ENUM('income','expense','capital') NOT NULL"
            );
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log( 'AURA: ENUM transaction_type expandido para incluir capital en ' . $table );
            }
        }

        update_option( 'aura_finance_capital_type_migrated_v1', '1.1' );
    }

    /**
     * Migración Fase 2: agregar campos de cuentas origen/destino y bloque contable.
     *
     * @since 1.0.4
     * @return void
     */
    public static function maybe_migrate_account_fields(): void {
        if ( get_option( 'aura_finance_account_fields_migrated_v1' ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'aura_finance_transactions';

        $columns = $wpdb->get_col( $wpdb->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
            DB_NAME,
            $table
        ) );

        if ( ! in_array( 'source_account_id', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN source_account_id BIGINT UNSIGNED NULL AFTER payment_method" );
        }

        if ( ! in_array( 'destination_account_id', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN destination_account_id BIGINT UNSIGNED NULL AFTER source_account_id" );
        }

        update_option( 'aura_finance_account_fields_migrated_v1', '1.0' );
    }

    /**
     * Migración: eliminar columnas legacy excel_block y sign_mode
     * de la tabla de transacciones cuando existen.
     *
     * @since 1.0.5
     * @return void
     */
    public static function maybe_drop_legacy_excel_fields(): void {
        if ( get_option( 'aura_finance_drop_excel_sign_fields_migrated_v1' ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'aura_finance_transactions';

        $columns = $wpdb->get_col( $wpdb->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
            DB_NAME,
            $table
        ) );

        if ( in_array( 'excel_block', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} DROP COLUMN excel_block" );
            if ( defined('WP_DEBUG') && WP_DEBUG ) { error_log( 'AURA: Columna legacy excel_block eliminada de ' . $table ); }
        }

        if ( in_array( 'sign_mode', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} DROP COLUMN sign_mode" );
            if ( defined('WP_DEBUG') && WP_DEBUG ) { error_log( 'AURA: Columna legacy sign_mode eliminada de ' . $table ); }
        }

        update_option( 'aura_finance_drop_excel_sign_fields_migrated_v1', '1.0' );
    }

    /**
     * Migración: modificar columna receipt_file a TEXT para soporte de múltiples comprobantes y URLs largas de Google Drive
     *
     * @since 1.2.0
     * @return void
     */
    public static function maybe_migrate_receipt_file_text(): void {
        if ( get_option( 'aura_finance_receipt_file_text_migrated_v1' ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'aura_finance_transactions';

        $column_info = $wpdb->get_row( $wpdb->prepare(
            "SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'receipt_file'",
            DB_NAME,
            $table
        ) );

        if ( $column_info && strtolower( $column_info->DATA_TYPE ) !== 'text' ) {
            $wpdb->query( "ALTER TABLE {$table} MODIFY COLUMN receipt_file TEXT NULL" );
            if ( defined('WP_DEBUG') && WP_DEBUG ) {
                error_log( 'AURA: Columna receipt_file modificada a TEXT en ' . $table );
            }
        }

        update_option( 'aura_finance_receipt_file_text_migrated_v1', '1.0' );
    }

    /**
     * Migración: agregar columnas currency, original_amount y exchange_rate
     * para el soporte de multidivisa inteligente en transacciones.
     *
     * @since 1.8.4
     * @return void
     */
    public static function maybe_migrate_currency_fields(): void {
        if ( get_option( 'aura_finance_currency_fields_migrated_v1' ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'aura_finance_transactions';

        $columns = $wpdb->get_col( $wpdb->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
            DB_NAME,
            $table
        ) );

        if ( ! in_array( 'currency', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN currency VARCHAR(10) NULL DEFAULT 'MXN' AFTER amount" );
        }

        if ( ! in_array( 'original_amount', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN original_amount DECIMAL(15,2) NULL AFTER currency" );
        }

        if ( ! in_array( 'exchange_rate', $columns, true ) ) {
            $wpdb->query( "ALTER TABLE {$table} ADD COLUMN exchange_rate DECIMAL(12,4) NULL AFTER original_amount" );
        }

        update_option( 'aura_finance_currency_fields_migrated_v1', '1.0' );
    }

    /**
     * AJAX: Buscar usuarios WordPress para autocomplete (Fase 6, Item 6.1)
     * Capability requerida: aura_finance_link_user o aura_finance_view_all
     *
     * @since 1.0.1
     * @return void
     */
    public static function ajax_search_users(): void {
        check_ajax_referer( 'aura_transaction_nonce', 'nonce' );

        if ( ! current_user_can( 'aura_finance_link_user' ) && ! current_user_can( 'aura_finance_view_all' ) && ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Sin permisos para buscar usuarios.', 'aura-suite' ) ] );
        }

        $term = sanitize_text_field( $_POST['term'] ?? '' );
        if ( strlen( $term ) < 2 ) {
            wp_send_json_success( [] );
        }

        $users = get_users( [
            'search'         => '*' . $term . '*',
            'search_columns' => [ 'user_login', 'user_email', 'display_name' ],
            'number'         => 10,
            'orderby'        => 'display_name',
            'fields'         => [ 'ID', 'display_name', 'user_email', 'user_login' ],
        ] );

        $result = [];
        foreach ( $users as $user ) {
            $result[] = [
                'id'         => (int) $user->ID,
                'name'       => $user->display_name,
                'email'      => $user->user_email,
                'login'      => $user->user_login,
                'avatar_url' => get_avatar_url( $user->ID, [ 'size' => 32 ] ),
                'label'      => $user->display_name . ' (' . $user->user_email . ')',
                'value'      => $user->display_name,
            ];
        }

        wp_send_json_success( $result );
    }

    /**
     * Búsqueda unificada de contrapartes (Usuarios WP + Terceros/Empresas)
     *
     * @since 1.2.0
     * @return void
     */
    public static function ajax_search_counterparties(): void {
        check_ajax_referer( 'aura_transaction_nonce', 'nonce' );

        if ( ! current_user_can( 'aura_finance_link_user' ) && ! current_user_can( 'aura_finance_view_all' ) && ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Sin permisos para buscar entidades.', 'aura-suite' ) ] );
        }

        $term = sanitize_text_field( $_POST['term'] ?? '' );
        if ( strlen( $term ) < 1 ) {
            wp_send_json_success( [] );
        }

        $results = [];

        // 1. Buscar Terceros / Empresas / Tiendas / Fundaciones
        global $wpdb;
        $tp_table = $wpdb->prefix . 'aura_finance_third_parties';
        $search = '%' . $wpdb->esc_like( $term ) . '%';
        $tp_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, full_name, commercial_name, party_type, document_id, tax_id_type, email, logo_id, wp_user_id
             FROM {$tp_table}
             WHERE is_active = 1
               AND (full_name LIKE %s OR commercial_name LIKE %s OR document_id LIKE %s OR email LIKE %s)
             ORDER BY full_name ASC
             LIMIT 15",
            $search, $search, $search, $search
        ), ARRAY_A );

        $type_labels = [
            'company'                 => __( 'Empresa / Negocio', 'aura-suite' ),
            'store'                   => __( 'Tienda / Comercio', 'aura-suite' ),
            'organization_foundation' => __( 'Fundación / ONG', 'aura-suite' ),
            'person'                  => __( 'Persona Natural (Tercero)', 'aura-suite' ),
            'religious'               => __( 'Entidad Religiosa', 'aura-suite' ),
            'other'                   => __( 'Otra Entidad', 'aura-suite' ),
        ];
        $type_icons = [
            'company'                 => 'dashicons-building',
            'store'                   => 'dashicons-cart',
            'organization_foundation' => 'dashicons-heart',
            'person'                  => 'dashicons-businessman',
            'religious'               => 'dashicons-location-alt',
            'other'                   => 'dashicons-category',
        ];

        foreach ( $tp_rows as $tp ) {
            $ptype = $tp['party_type'] ?: 'company';
            $logo_id = (int) ( $tp['logo_id'] ?? 0 );
            $logo_url = $logo_id ? ( wp_get_attachment_image_url( $logo_id, 'thumbnail' ) ?: wp_get_attachment_url( $logo_id ) ?: '' ) : '';
            $display_name = ! empty( $tp['commercial_name'] ) ? ( $tp['commercial_name'] . ' (' . $tp['full_name'] . ')' ) : $tp['full_name'];

            $results[] = [
                'type'             => 'third_party',
                'third_party_id'   => (int) $tp['id'],
                'user_id'          => (int) ( $tp['wp_user_id'] ?? 0 ),
                'name'             => $display_name,
                'commercial_name'  => $tp['commercial_name'] ?: '',
                'full_name'        => $tp['full_name'],
                'party_type'       => $ptype,
                'party_type_label' => $type_labels[ $ptype ] ?? $type_labels['company'],
                'icon'             => $type_icons[ $ptype ] ?? 'dashicons-building',
                'document_id'      => $tp['document_id'] ?: '',
                'tax_id_type'      => $tp['tax_id_type'] ?: 'NIT',
                'avatar_url'       => $logo_url,
                'label'            => '[' . ( $type_labels[ $ptype ] ?? __( 'Tercero', 'aura-suite' ) ) . '] ' . $display_name . ( $tp['document_id'] ? ' - ' . ( $tp['tax_id_type'] ?: __( 'Doc', 'aura-suite' ) ) . ': ' . $tp['document_id'] : '' ),
                'value'            => $tp['commercial_name'] ?: $tp['full_name'],
            ];
        }

        // 2. Buscar Usuarios de WordPress del sistema
        $users = get_users( [
            'search'         => '*' . $term . '*',
            'search_columns' => [ 'user_login', 'user_email', 'display_name' ],
            'number'         => 10,
            'orderby'        => 'display_name',
            'fields'         => [ 'ID', 'display_name', 'user_email', 'user_login' ],
        ] );

        foreach ( $users as $user ) {
            $avatar = get_avatar_url( $user->ID, [ 'size' => 32 ] );
            $results[] = [
                'type'             => 'wp_user',
                'third_party_id'   => 0,
                'user_id'          => (int) $user->ID,
                'name'             => $user->display_name,
                'email'            => $user->user_email,
                'login'            => $user->user_login,
                'party_type'       => 'system_user',
                'party_type_label' => __( 'Usuario del Sistema', 'aura-suite' ),
                'icon'             => 'dashicons-admin-users',
                'avatar_url'       => $avatar,
                'label'            => sprintf( __( '[Usuario] %1$s (%2$s)', 'aura-suite' ), $user->display_name, $user->user_email ),
                'value'            => $user->display_name,
            ];
        }

        wp_send_json_success( $results );
    }
}

// Inicializar
Aura_Financial_Transactions::init();
