<?php
/**
 * Template para la página pública de QR de vehículos.
 * Se renderiza cuando se accede a ?aura_veh_qr={token}
 * Diseño mobile-first, UX moderna, modo claro/oscuro.
 *
 * @package    Aura_Business_Suite
 * @subpackage Vehicles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Validate token
$token = sanitize_text_field( get_query_var( 'vqr', '' ) );

// Fetch vehicle data via internal REST call to avoid duplicate logic
$response = rest_do_request(
    new WP_REST_Request( 'GET', '/aura/v1/vehicles/qr/' . $token )
);

$vehicle    = null;
$error_msg  = '';

if ( $response->is_error() || $response->get_status() !== 200 ) {
    $error_msg = __( 'Código QR no válido o expirado.', 'aura-suite' );
} else {
    $data = $response->get_data();
    if ( empty( $data['valid'] ) ) {
        $error_msg = $data['message'] ?? __( 'Código QR no válido.', 'aura-suite' );
    } else {
        $vehicle = $data['vehicle'];
        // Merge active_trip into vehicle array for easy template access
        $vehicle['active_trip'] = $data['active_trip'] ?? null;
    }
}

$status_labels = array(
    'available'   => __( 'Disponible', 'aura-suite' ),
    'rented'      => __( 'En Uso', 'aura-suite' ),
    'maintenance' => __( 'Mantenimiento', 'aura-suite' ),
    'unavailable' => __( 'Fuera de Servicio', 'aura-suite' ),
);

$status_colors = array(
    'available'   => '#10b981',
    'rented'      => '#8b5cf6',
    'maintenance' => '#f59e0b',
    'unavailable' => '#ef4444',
);

$veh_status       = $vehicle ? ( $vehicle['status'] ?? 'available' ) : '';
$status_label     = $status_labels[ $veh_status ] ?? $veh_status;
$status_color     = $status_colors[ $veh_status ] ?? '#6b7280';
$has_active_trip  = ! empty( $vehicle['active_trip'] );

$site_url       = esc_url( home_url() );
$site_name      = esc_html( get_bloginfo( 'name' ) );
$nonce_val      = wp_create_nonce( 'aura_veh_qr_trip' );
// Forzar mismo esquema (http/https) que la petición actual para evitar mixed-content.
$_scheme        = is_ssl() ? 'https' : 'http';
$api_base       = esc_url( set_url_scheme( rest_url( 'aura/v1/' ), $_scheme ) );
$nonce_rest     = wp_create_nonce( 'wp_rest' );
$login_nonce    = wp_create_nonce( 'aura_qr_login' );
$login_url_wp   = esc_url( set_url_scheme( admin_url( 'admin-ajax.php' ), $_scheme ) );
$redirect_back  = esc_url( set_url_scheme( home_url( add_query_arg( 'vqr', get_query_var('vqr',''), '/' ) ), $_scheme ) );

// WP user info if logged in
$current_user        = wp_get_current_user();
$logged_in           = is_user_logged_in();
$user_display_name   = $logged_in ? esc_html( $current_user->display_name ) : '';
$can_rental_checkout = $logged_in && ( current_user_can( 'aura_vehicles_exits_create' ) || current_user_can( 'manage_options' ) );
$can_rental_return   = $logged_in && (
    current_user_can( 'aura_vehicles_exits_edit_all' )
    || current_user_can( 'aura_vehicles_exits_edit_own' )
    || current_user_can( 'aura_vehicles_km_update' )
    || current_user_can( 'manage_options' )
);
$is_active_rental    = $has_active_trip && ( ( $vehicle['active_trip']['trip_type'] ?? '' ) === 'rental' );
$is_rental_locked    = $is_active_rental && ! $can_rental_return;

?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
<meta name="theme-color" id="meta-theme-color" content="#0f172a">
<title><?php echo $vehicle ? esc_html( $vehicle['plate'] . ' — ' . $vehicle['brand'] . ' ' . $vehicle['model'] ) : esc_html__( 'QR Vehículo', 'aura-suite' ); ?> · <?php echo $site_name; ?></title>
<style>
/* ── CSS Variables ───────────────────────────── */
:root {
    --bg: #0f172a;
    --bg2: #1e293b;
    --bg3: #334155;
    --surface: rgba(30,41,59,0.85);
    --surface2: rgba(51,65,85,0.7);
    --text: #f1f5f9;
    --text-muted: #94a3b8;
    --border: rgba(148,163,184,0.15);
    --accent: #6366f1;
    --accent2: #818cf8;
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --shadow: 0 25px 50px -12px rgba(0,0,0,0.6);
    --radius: 20px;
    --radius-sm: 12px;
}
[data-theme="light"] {
    --bg: #f0f4ff;
    --bg2: #e2e8f0;
    --bg3: #cbd5e1;
    --surface: rgba(255,255,255,0.88);
    --surface2: rgba(241,245,249,0.8);
    --text: #0f172a;
    --text-muted: #475569;
    --border: rgba(100,116,139,0.2);
    --shadow: 0 25px 50px -12px rgba(0,0,0,0.12);
}

/* ── Reset ───────────────────────────────────── */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
html,body{height:100%;-webkit-tap-highlight-color:transparent;}
body {
    font-family: -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Inter',sans-serif;
    background: var(--bg);
    color: var(--text);
    min-height: 100%;
    transition: background 0.4s, color 0.4s;
    -webkit-font-smoothing: antialiased;
}

/* ── Background animated ─────────────────────── */
.bg-orb {
    position: fixed;
    border-radius: 50%;
    filter: blur(80px);
    opacity: 0.35;
    pointer-events: none;
    z-index: 0;
    animation: float 8s ease-in-out infinite alternate;
}
.bg-orb-1 { width:320px;height:320px;background:#6366f1;top:-80px;left:-80px;animation-delay:0s; }
.bg-orb-2 { width:250px;height:250px;background:#8b5cf6;bottom:-60px;right:-60px;animation-delay:3s; }
.bg-orb-3 { width:200px;height:200px;background:#10b981;top:40%;left:50%;transform:translateX(-50%);animation-delay:6s;opacity:0.2; }
[data-theme="light"] .bg-orb { opacity: 0.12; }
@keyframes float { from{transform:translateY(0) scale(1);} to{transform:translateY(-30px) scale(1.05);} }
@keyframes fadeUp { from{opacity:0;transform:translateY(24px);} to{opacity:1;transform:translateY(0);} }
@keyframes pulse { 0%,100%{box-shadow:0 0 0 0 rgba(99,102,241,0.4);} 50%{box-shadow:0 0 0 12px rgba(99,102,241,0);} }
@keyframes spin {to{transform:rotate(360deg);}}
@keyframes shimmer { 0%{background-position:-400px 0;} 100%{background-position:400px 0;} }

/* ── Wrapper ─────────────────────────────────── */
.qr-page {
    position: relative;
    z-index: 1;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 24px 16px 40px;
    max-width: 480px;
    margin: 0 auto;
}

/* ── Header ──────────────────────────────────── */
.qr-header {
    width: 100%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 28px;
    animation: fadeUp 0.5s ease both;
}
.qr-logo {
    font-size: 14px;
    font-weight: 700;
    color: var(--text-muted);
    letter-spacing: 0.05em;
    text-transform: uppercase;
}
.qr-logo span { color: var(--accent2); }

/* ── Theme toggle ────────────────────────────── */
.theme-toggle {
    background: var(--surface2);
    border: 1px solid var(--border);
    border-radius: 50px;
    padding: 8px 16px;
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    color: var(--text);
    backdrop-filter: blur(10px);
    transition: all 0.3s;
    -webkit-backdrop-filter: blur(10px);
}
.theme-toggle:hover { transform: scale(1.05); background: var(--surface); }
.theme-toggle .icon { font-size: 18px; transition: transform 0.4s; }
.theme-toggle:hover .icon { transform: rotate(20deg); }
.qr-header-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.qr-lang-dropdown { position: relative; display: inline-flex; align-items: center; z-index: 60; }
.qr-lang-dropdown .aura-flag-svg { display: inline-block; width: 18px; height: 13px; border-radius: 2px; box-shadow: 0 0 0 1px rgba(0,0,0,0.2); flex-shrink: 0; }
.qr-lang-trigger {
    background: var(--surface2); border: 1px solid var(--border); border-radius: 50px;
    padding: 8px 14px; display: inline-flex; align-items: center; gap: 6px;
    cursor: pointer; font-size: 13px; font-weight: 700; color: var(--text);
    backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); transition: all 0.2s;
}
.qr-lang-trigger:hover { background: var(--surface); }
.qr-lang-menu {
    display: none; position: absolute; top: calc(100% + 8px); right: 0; min-width: 185px;
    background: var(--surface, #ffffff); border: 1px solid var(--border); border-radius: 14px;
    padding: 6px; list-style: none; box-shadow: var(--shadow); z-index: 999;
    backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
}
.qr-lang-dropdown.is-open .qr-lang-menu { display: block; }
.qr-lang-option {
    display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-radius: 9px;
    text-decoration: none; color: var(--text); font-size: 13px; font-weight: 500;
}
.qr-lang-option:hover { background: var(--surface2); }
.qr-lang-option.is-active { font-weight: 700; color: var(--accent, #3b82f6); background: var(--surface2); }

/* ── Error card ──────────────────────────────── */
.error-card {
    background: var(--surface);
    border: 1px solid rgba(239,68,68,0.3);
    border-radius: var(--radius);
    padding: 40px 28px;
    text-align: center;
    width: 100%;
    backdrop-filter: blur(20px);
    animation: fadeUp 0.6s ease both;
    box-shadow: var(--shadow);
}
.error-card .error-icon { font-size: 56px; margin-bottom: 16px; }
.error-card h2 { font-size: 22px; font-weight: 700; margin-bottom: 10px; }
.error-card p { color: var(--text-muted); font-size: 15px; line-height: 1.5; }

/* ── Vehicle card ────────────────────────────── */
.vehicle-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    width: 100%;
    padding: 24px;
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    box-shadow: var(--shadow);
    animation: fadeUp 0.6s ease 0.1s both;
    margin-bottom: 20px;
    position: relative;
    overflow: hidden;
}
.vehicle-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 3px;
    background: linear-gradient(90deg, var(--accent), #8b5cf6, var(--success));
}

.vehicle-photo-wrap {
    display: flex;
    align-items: flex-start;
    gap: 18px;
    margin-bottom: 20px;
}
.vehicle-photo {
    width: 90px;
    height: 68px;
    border-radius: var(--radius-sm);
    object-fit: cover;
    border: 2px solid var(--border);
    flex-shrink: 0;
    background: var(--bg3);
}
.vehicle-photo-placeholder {
    width: 90px;
    height: 68px;
    border-radius: var(--radius-sm);
    background: var(--bg3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
    flex-shrink: 0;
    border: 2px solid var(--border);
}

.vehicle-info { flex: 1; min-width: 0; }
.vehicle-plate {
    font-size: 22px;
    font-weight: 800;
    letter-spacing: 0.04em;
    color: var(--text);
    font-family: 'Courier New', monospace;
    margin-bottom: 4px;
}
.vehicle-name {
    font-size: 15px;
    color: var(--text-muted);
    margin-bottom: 10px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.vehicle-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 12px;
    font-weight: 700;
    padding: 4px 12px;
    border-radius: 50px;
    color: #fff;
    letter-spacing: 0.03em;
    animation: pulse 2s infinite;
}
.vehicle-badge .dot {
    width: 6px; height: 6px;
    border-radius: 50%;
    background: rgba(255,255,255,0.8);
}

.vehicle-meta {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}
.meta-item {
    background: var(--surface2);
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    padding: 12px 14px;
}
.meta-label {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--text-muted);
    margin-bottom: 4px;
}
.meta-value {
    font-size: 15px;
    font-weight: 700;
    color: var(--text);
}

/* ── Trip card ───────────────────────────────── */
.trip-indicator {
    background: linear-gradient(135deg, rgba(139,92,246,0.2), rgba(99,102,241,0.15));
    border: 1px solid rgba(139,92,246,0.35);
    border-radius: var(--radius-sm);
    padding: 14px 16px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
    animation: fadeUp 0.6s ease 0.2s both;
}
.trip-icon { font-size: 24px; flex-shrink: 0; }
.trip-text { flex: 1; }
.trip-text strong { font-size: 14px; font-weight: 700; display: block; margin-bottom: 2px; }
.trip-text span { font-size: 12px; color: var(--text-muted); }

/* ── Action section ──────────────────────────── */
.action-section {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    width: 100%;
    padding: 28px 24px;
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    box-shadow: var(--shadow);
    animation: fadeUp 0.6s ease 0.25s both;
}

.action-title {
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 6px;
    color: var(--text);
}
.action-subtitle {
    font-size: 13px;
    color: var(--text-muted);
    margin-bottom: 22px;
    line-height: 1.4;
}

/* ── Trip type selector ──────────────────────── */
.trip-type-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-bottom: 18px;
}
.trip-type-card {
    position: relative;
    cursor: pointer;
}
.trip-type-card input[type="radio"] {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
}
.trip-type-label {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 14px 10px;
    border-radius: var(--radius-sm);
    background: var(--bg2);
    border: 2px solid var(--border);
    text-align: center;
    transition: all 0.2s;
    cursor: pointer;
    min-height: 80px;
}
.trip-type-label:active { transform: scale(0.96); }
.trip-type-icon { font-size: 22px; line-height: 1; }
.trip-type-name {
    font-size: 13px;
    font-weight: 700;
    color: var(--text);
    line-height: 1.1;
}
.trip-type-desc {
    font-size: 10px;
    color: var(--text-muted);
    line-height: 1.2;
}
.trip-type-card input:checked + .trip-type-label {
    border-color: var(--accent);
    background: rgba(99,102,241,0.12);
    box-shadow: 0 0 0 3px rgba(99,102,241,0.18);
}
.trip-type-card input:checked + .trip-type-label .trip-type-name { color: var(--accent2); }

/* Colores por tipo cuando está seleccionado */
.trip-type-card.type-rental   input:checked + .trip-type-label { border-color:#10b981; background:rgba(16,185,129,0.1); box-shadow:0 0 0 3px rgba(16,185,129,0.15); }
.trip-type-card.type-rental   input:checked + .trip-type-label .trip-type-name { color:#34d399; }
.trip-type-card.type-errand   input:checked + .trip-type-label { border-color:#6366f1; background:rgba(99,102,241,0.1); box-shadow:0 0 0 3px rgba(99,102,241,0.15); }
.trip-type-card.type-errand   input:checked + .trip-type-label .trip-type-name { color:#818cf8; }
.trip-type-card.type-maint    input:checked + .trip-type-label { border-color:#f59e0b; background:rgba(245,158,11,0.1); box-shadow:0 0 0 3px rgba(245,158,11,0.15); }
.trip-type-card.type-maint    input:checked + .trip-type-label .trip-type-name { color:#fbbf24; }
.trip-type-card.type-other    input:checked + .trip-type-label { border-color:#94a3b8; background:rgba(148,163,184,0.1); box-shadow:0 0 0 3px rgba(148,163,184,0.15); }
.trip-type-card.type-other    input:checked + .trip-type-label .trip-type-name { color:#cbd5e1; }

/* ── Form ────────────────────────────────────── */
.form-group { margin-bottom: 18px; }
.form-label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--text-muted);
    margin-bottom: 8px;
}
.form-control {
    display: block;
    width: 100%;
    padding: 14px 16px;
    border-radius: var(--radius-sm);
    background: var(--bg2);
    border: 1.5px solid var(--border);
    color: var(--text);
    font-size: 15px;
    font-family: inherit;
    transition: border-color 0.2s, box-shadow 0.2s;
    -webkit-appearance: none;
}
.form-control:focus {
    outline: none;
    border-color: var(--accent);
    box-shadow: 0 0 0 3px rgba(99,102,241,0.2);
}
.form-control::placeholder { color: var(--text-muted); }

/* ── Buttons ─────────────────────────────────── */
.btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    padding: 16px 24px;
    border-radius: var(--radius-sm);
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    border: none;
    transition: all 0.25s;
    font-family: inherit;
    letter-spacing: 0.02em;
    position: relative;
    overflow: hidden;
}
.btn:active { transform: scale(0.97); }
.btn:disabled { opacity: 0.55; cursor: not-allowed; }

.btn-primary {
    background: linear-gradient(135deg, #6366f1, #8b5cf6);
    color: #fff;
    box-shadow: 0 4px 24px rgba(99,102,241,0.4);
}
.btn-primary:hover:not(:disabled) {
    box-shadow: 0 6px 32px rgba(99,102,241,0.6);
    transform: translateY(-1px);
}

.btn-success {
    background: linear-gradient(135deg, #059669, #10b981);
    color: #fff;
    box-shadow: 0 4px 24px rgba(16,185,129,0.35);
}
.btn-success:hover:not(:disabled) {
    box-shadow: 0 6px 32px rgba(16,185,129,0.55);
    transform: translateY(-1px);
}

.btn-warning {
    background: linear-gradient(135deg, #d97706, #f59e0b);
    color: #fff;
    box-shadow: 0 4px 24px rgba(245,158,11,0.35);
}
.btn-warning:hover:not(:disabled) {
    transform: translateY(-1px);
}

/* ── Spinner ─────────────────────────────────── */
.spinner {
    width: 18px; height: 18px;
    border: 2px solid rgba(255,255,255,0.35);
    border-top-color: #fff;
    border-radius: 50%;
    animation: spin 0.7s linear infinite;
}

/* ── Alert ───────────────────────────────────── */
.alert {
    border-radius: var(--radius-sm);
    padding: 14px 16px;
    font-size: 14px;
    font-weight: 500;
    margin-bottom: 18px;
    display: none;
    line-height: 1.4;
}
.alert.show { display: block; animation: fadeUp 0.3s ease; }
.alert-success { background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.4); color: #34d399; }
.alert-error   { background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.4); color: #f87171; }
[data-theme="light"] .alert-success { background: rgba(16,185,129,0.12); color: #047857; border-color: rgba(5,150,105,0.35); }
[data-theme="light"] .alert-error   { background: rgba(239,68,68,0.1);  color: #b91c1c; border-color: rgba(220,38,38,0.35); }
[data-theme="light"] .trip-type-card.type-rental input:checked + .trip-type-label .trip-type-name { color: #047857; }
[data-theme="light"] .trip-type-card.type-errand input:checked + .trip-type-label .trip-type-name { color: #4338ca; }
[data-theme="light"] .trip-type-card.type-maint  input:checked + .trip-type-label .trip-type-name { color: #b45309; }
[data-theme="light"] .trip-type-card.type-other  input:checked + .trip-type-label .trip-type-name { color: #334155; }
[data-theme="light"] .qr-logo span,
[data-theme="light"] .qr-footer a { color: #4f46e5; }
.btn::after {
    content: '';
    position: absolute;
    top: 0; left: -120%;
    width: 60%; height: 100%;
    background: linear-gradient(120deg, transparent, rgba(255,255,255,0.28), transparent);
    transform: skewX(-20deg);
    transition: left 0.55s ease;
    pointer-events: none;
}
.btn:hover:not(:disabled)::after { left: 140%; }
.meta-item { transition: transform 0.2s ease, border-color 0.2s ease; }
.meta-item:hover { transform: translateY(-2px); border-color: rgba(99,102,241,0.4); }

/* ── Divider ─────────────────────────────────── */
.divider {
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--text-muted);
    font-size: 12px;
    margin: 18px 0;
}
.divider::before,.divider::after { content:''; flex:1; height:1px; background:var(--border); }

/* ── Guest fields ────────────────────────────── */
.guest-block { animation: fadeUp 0.4s ease; }

/* ── Footer ──────────────────────────────────── */
.qr-footer {
    margin-top: 28px;
    text-align: center;
    color: var(--text-muted);
    font-size: 12px;
    animation: fadeUp 0.6s ease 0.4s both;
}
.qr-footer a { color: var(--accent2); text-decoration: none; }

/* ── Success overlay ─────────────────────────── */
.success-overlay {
    display: none;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 40px 24px;
    animation: fadeUp 0.5s ease;
}
.success-overlay.show { display: flex; }
.success-icon {
    width: 88px; height: 88px;
    background: linear-gradient(135deg, #059669, #10b981);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 42px;
    margin-bottom: 24px;
    box-shadow: 0 8px 32px rgba(16,185,129,0.4);
}
.success-overlay h2 { font-size: 24px; font-weight: 800; margin-bottom: 10px; }
.success-overlay p  { color: var(--text-muted); font-size: 15px; line-height: 1.5; margin-bottom: 8px; }
.success-overlay .trip-id {
    background: var(--surface2);
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: 10px 18px;
    font-family: 'Courier New', monospace;
    font-size: 14px;
    font-weight: 700;
    margin-top: 12px;
    color: var(--accent2);
}

/* ── Driver identity card ────────────────────── */
.driver-identity {
    display: flex;
    align-items: center;
    gap: 12px;
    background: var(--surface2);
    border: 1.5px solid var(--border);
    border-radius: var(--radius-sm);
    padding: 12px 16px;
    margin-bottom: 18px;
    transition: border-color 0.2s;
}
.driver-identity.is-set {
    border-color: rgba(99,102,241,0.4);
    background: rgba(99,102,241,0.07);
}
.driver-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #6366f1, #8b5cf6);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
    font-weight: 700;
    color: #fff;
    letter-spacing: 0;
}
.driver-identity-info {
    flex: 1;
    min-width: 0;
}
.driver-identity-label {
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--text-muted);
    margin-bottom: 2px;
}
.driver-identity-name {
    font-size: 15px;
    font-weight: 700;
    color: var(--text);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.driver-identity-sub {
    font-size: 11px;
    color: var(--text-muted);
    margin-top: 1px;
}
.btn-change-id {
    background: none;
    border: 1px solid var(--border);
    border-radius: 8px;
    color: var(--text-muted);
    font-size: 11px;
    font-weight: 600;
    padding: 5px 10px;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.2s;
    font-family: inherit;
}
.btn-change-id:hover { border-color: var(--accent); color: var(--accent2); }

/* estado "editar nombre" */
.driver-name-edit {
    animation: fadeUp 0.3s ease;
}

/* ── Login panel ─────────────────────────────────── */
.login-toggle-row {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 16px;
}
.login-divider-line { flex: 1; height: 1px; background: var(--border); }
.login-toggle-btn {
    background: none;
    border: 1px solid var(--border);
    border-radius: 20px;
    color: var(--text-muted);
    font-size: 12px;
    font-weight: 600;
    padding: 5px 14px;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.2s;
    font-family: inherit;
    display: flex;
    align-items: center;
    gap: 5px;
}
.login-toggle-btn:hover { border-color: var(--accent); color: var(--accent2); }

.login-panel {
    display: none;
    background: var(--bg2);
    border: 1.5px solid rgba(99,102,241,0.3);
    border-radius: var(--radius-sm);
    padding: 20px;
    margin-bottom: 18px;
    animation: fadeUp 0.3s ease;
}
.login-panel.open { display: block; }
.login-panel-title {
    font-size: 13px;
    font-weight: 700;
    color: var(--text);
    margin-bottom: 14px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.login-panel .form-control {
    background: var(--bg);
    margin-bottom: 10px;
    padding: 12px 14px;
    font-size: 14px;
}
.btn-login-submit {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    padding: 13px 20px;
    border-radius: var(--radius-sm);
    background: linear-gradient(135deg, #6366f1, #8b5cf6);
    color: #fff;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    border: none;
    transition: all 0.2s;
    font-family: inherit;
}
.btn-login-submit:disabled { opacity: 0.55; cursor: not-allowed; }
.login-error {
    font-size: 12px;
    color: var(--danger);
    margin-top: 8px;
    display: none;
    background: rgba(239,68,68,0.1);
    border-radius: 8px;
    padding: 8px 12px;
}
.login-error.show { display: block; }
.trip-type-card.is-locked .trip-type-label {
    opacity: 0.6;
    border-style: dashed;
    cursor: not-allowed;
}
.trip-type-lock-badge {
    display: inline-block;
    margin-top: 3px;
    font-size: 10px;
    font-weight: 700;
    color: var(--warning);
}
.rental-lock-banner {
    background: rgba(139,92,246,0.12);
    border: 1.5px solid rgba(139,92,246,0.38);
    border-radius: var(--radius-sm);
    padding: 18px 16px;
    text-align: center;
    margin-bottom: 16px;
}
.rental-lock-banner .lock-icon { font-size: 32px; margin-bottom: 8px; }
.rental-lock-banner h3 { font-size: 15px; font-weight: 700; color: var(--text); margin-bottom: 6px; }
.rental-lock-banner p { font-size: 13px; color: var(--text-muted); line-height: 1.45; }
</style>
</head>
<body>

<!-- Background orbs -->
<div class="bg-orb bg-orb-1"></div>
<div class="bg-orb bg-orb-2"></div>
<div class="bg-orb bg-orb-3"></div>

<main class="qr-page">

    <!-- Header -->
    <header class="qr-header">
        <div class="qr-logo"><?php echo $site_name; ?> <span>·</span> <?php esc_html_e( 'Vehículos', 'aura-suite' ); ?></div>
        <div class="qr-header-actions">
            <?php if ( class_exists( 'Aura_I18n' ) ) :
                $qr_locales = Aura_I18n::get_available_locales();
                $qr_active  = Aura_I18n::get_active_locale();
                if ( count( $qr_locales ) > 1 ) :
                    $qr_meta = $qr_locales[ $qr_active ] ?? reset( $qr_locales );
                    ?>
                    <div class="qr-lang-dropdown" id="qr-lang-dropdown">
                        <button type="button" class="qr-lang-trigger" aria-haspopup="listbox" aria-expanded="false"
                                onclick="var p=this.parentElement;p.classList.toggle('is-open');this.setAttribute('aria-expanded',p.classList.contains('is-open')?'true':'false');"
                                aria-label="<?php esc_attr_e( 'Idioma de interfaz', 'aura-suite' ); ?>">
                            <?php echo Aura_I18n::get_locale_flag_svg( $qr_active ); ?>
                            <span><?php echo esc_html( $qr_meta['short'] ); ?></span>
                            <span style="font-size:10px;opacity:.7;" aria-hidden="true">▾</span>
                        </button>
                        <ul class="qr-lang-menu" role="listbox">
                            <?php foreach ( $qr_locales as $lcode => $lmeta ) :
                                $is_cur = ( $qr_active === $lcode ); ?>
                                <li>
                                    <a href="<?php echo esc_url( Aura_I18n::get_switch_url( $lcode ) ); ?>"
                                       class="qr-lang-option <?php echo $is_cur ? 'is-active' : ''; ?>"
                                       role="option" aria-selected="<?php echo $is_cur ? 'true' : 'false'; ?>">
                                        <?php echo Aura_I18n::get_locale_flag_svg( $lcode ); ?>
                                        <span style="flex:1;"><?php echo esc_html( $lmeta['native'] ); ?></span>
                                        <?php if ( $is_cur ) : ?><span aria-hidden="true">✓</span><?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif;
            endif; ?>
            <button class="theme-toggle" onclick="toggleTheme()" aria-label="<?php esc_attr_e( 'Cambiar tema', 'aura-suite' ); ?>">
                <span class="icon" id="theme-icon">☀️</span>
                <span id="theme-label"><?php esc_html_e( 'Claro', 'aura-suite' ); ?></span>
            </button>
        </div>
    </header>

    <?php if ( $error_msg ) : ?>

        <!-- Error state -->
        <div class="error-card">
            <div class="error-icon">🚫</div>
            <h2><?php esc_html_e( 'Código inválido', 'aura-suite' ); ?></h2>
            <p><?php echo esc_html( $error_msg ); ?></p>
        </div>

    <?php else : ?>

        <!-- Vehicle Card -->
        <div class="vehicle-card">
            <div class="vehicle-photo-wrap">
                <?php if ( ! empty( $vehicle['photo_url'] ) ) : ?>
                    <img class="vehicle-photo"
                         src="<?php echo esc_url( $vehicle['photo_url'] ); ?>"
                         alt="<?php echo esc_attr( $vehicle['plate'] ); ?>">
                <?php else : ?>
                    <div class="vehicle-photo-placeholder">🚗</div>
                <?php endif; ?>

                <div class="vehicle-info">
                    <div class="vehicle-plate"><?php echo esc_html( $vehicle['plate'] ); ?></div>
                    <div class="vehicle-name"><?php echo esc_html( $vehicle['brand'] . ' ' . $vehicle['model'] . ( $vehicle['year'] ? ' ' . $vehicle['year'] : '' ) ); ?></div>
                    <span class="vehicle-badge" style="background: <?php echo esc_attr( $status_color ); ?>">
                        <span class="dot"></span>
                        <?php echo esc_html( $status_label ); ?>
                    </span>
                </div>
            </div>

            <div class="vehicle-meta">
                <div class="meta-item">
                    <div class="meta-label"><?php esc_html_e( 'Color', 'aura-suite' ); ?></div>
                    <div class="meta-value"><?php echo esc_html( $vehicle['color'] ?: '—' ); ?></div>
                </div>
                <div class="meta-item">
                    <div class="meta-label"><?php esc_html_e( 'Tipo', 'aura-suite' ); ?></div>
                    <div class="meta-value"><?php echo esc_html( ucfirst( $vehicle['type'] ?? '—' ) ); ?></div>
                </div>
                <div class="meta-item">
                    <div class="meta-label"><?php esc_html_e( 'Kilometraje', 'aura-suite' ); ?></div>
                    <div class="meta-value"><?php echo isset( $vehicle['mileage'] ) ? number_format( (int) $vehicle['mileage'] ) . ' km' : '—'; ?></div>
                </div>
                <div class="meta-item">
                    <div class="meta-label"><?php esc_html_e( 'Estado', 'aura-suite' ); ?></div>
                    <div class="meta-value" style="color: <?php echo esc_attr( $status_color ); ?>"><?php echo esc_html( $status_label ); ?></div>
                </div>
            </div>
        </div>

        <?php if ( $has_active_trip ) : ?>
        <!-- Active trip indicator -->
        <div class="trip-indicator">
            <span class="trip-icon"><?php echo $is_active_rental ? '🔒' : '🚀'; ?></span>
            <div class="trip-text">
                <strong>
                    <?php echo $is_active_rental
                        ? esc_html__( 'Vehículo en Renta activa', 'aura-suite' )
                        : esc_html__( 'Salida activa en curso', 'aura-suite' ); ?>
                </strong>
                <span>
                    <?php if ( $is_rental_locked ) : ?>
                        <?php esc_html_e( 'Solo personal autorizado con sesión iniciada puede registrar su devolución.', 'aura-suite' ); ?>
                    <?php else : ?>
                        <?php esc_html_e( 'Conductor:', 'aura-suite' ); ?> <?php echo esc_html( $vehicle['active_trip']['driver_name'] ?? __( 'Desconocido', 'aura-suite' ) ); ?>
                    <?php endif; ?>
                </span>
            </div>
        </div>
        <?php endif; ?>

        <!-- Action section -->
        <div class="action-section" id="action-section">

            <!-- Alert messages -->
            <div class="alert alert-success" id="msg-success"></div>
            <div class="alert alert-error"   id="msg-error"></div>

            <!-- Success overlay (shown after submit) -->
            <div class="success-overlay" id="success-overlay">
                <div class="success-icon">✅</div>
                <h2 id="success-title"><?php esc_html_e( '¡Registro exitoso!', 'aura-suite' ); ?></h2>
                <p id="success-body"><?php esc_html_e( 'La operación fue registrada correctamente.', 'aura-suite' ); ?></p>
                <div class="trip-id" id="success-trip-id"></div>
            </div>

            <!-- Form content -->
            <div id="form-content">
                <div class="action-title" id="action-title">
                    <?php echo $has_active_trip ? esc_html__( 'Registrar Retorno', 'aura-suite' ) : esc_html__( 'Registrar Salida', 'aura-suite' ); ?>
                </div>
                <div class="action-subtitle" id="action-subtitle">
                    <?php if ( $has_active_trip ) : ?>
                        <?php esc_html_e( 'Confirma el retorno del vehículo a su ubicación de origen.', 'aura-suite' ); ?>
                    <?php else : ?>
                        <?php esc_html_e( 'Registra la salida de este vehículo. Proporciona tu nombre y el propósito del viaje.', 'aura-suite' ); ?>
                    <?php endif; ?>
                </div>

                <?php if ( ! $has_active_trip && ( $vehicle['status'] === 'maintenance' || $vehicle['status'] === 'unavailable' ) ) : ?>
                    <div class="alert alert-error show">
                        ⚠️ <?php esc_html_e( 'Este vehículo no está disponible para uso en este momento.', 'aura-suite' ); ?>
                    </div>
                <?php elseif ( $is_rental_locked ) : ?>

                    <!-- Renta activa: bloqueado para visitantes o usuarios sin permiso de recepción -->
                    <div class="rental-lock-banner">
                        <div class="lock-icon">🔐</div>
                        <h3><?php esc_html_e( 'Devolución restringida a personal autorizado', 'aura-suite' ); ?></h3>
                        <p>
                            <?php if ( $logged_in ) : ?>
                                <?php esc_html_e( 'Tu cuenta no cuenta con permisos para recibir vehículos en Renta. Contacta al encargado de flota.', 'aura-suite' ); ?>
                            <?php else : ?>
                                <?php esc_html_e( 'Este vehículo se encuentra actualmente rentado. El arrendatario no puede cerrar la salida desde este QR; solo un usuario autorizado que haya iniciado sesión puede recibirlo.', 'aura-suite' ); ?>
                            <?php endif; ?>
                        </p>
                    </div>

                    <?php if ( ! $logged_in ) : ?>
                    <div class="login-panel open" id="login-panel">
                        <div class="login-panel-title">🔐 <?php esc_html_e( '¿Recibiendo el vehículo? Inicia sesión', 'aura-suite' ); ?></div>
                        <input type="text"
                               id="login-user"
                               class="form-control"
                               placeholder="<?php esc_attr_e( 'Usuario o correo electrónico', 'aura-suite' ); ?>"
                               autocomplete="username"
                               autocapitalize="none"
                               spellcheck="false">
                        <input type="password"
                               id="login-pass"
                               class="form-control"
                               placeholder="<?php esc_attr_e( 'Contraseña', 'aura-suite' ); ?>"
                               autocomplete="current-password">
                        <button type="button" class="btn-login-submit" id="btn-login-submit" onclick="doWpLogin()">
                            <span id="login-btn-text">→ <?php esc_html_e( 'Entrar para recibir vehículo', 'aura-suite' ); ?></span>
                        </button>
                        <div class="login-error" id="login-error"></div>
                    </div>
                    <?php endif; ?>

                <?php else : ?>

                    <!-- Driver identity block -->
                    <?php if ( $logged_in ) : ?>
                    <!-- Usuario WP logueado: mostrar tarjeta fija -->
                    <div class="driver-identity is-set" id="driver-identity">
                        <div class="driver-avatar" id="driver-avatar"><?php echo mb_strtoupper( mb_substr( $user_display_name, 0, 1 ) ); ?></div>
                        <div class="driver-identity-info">
                            <div class="driver-identity-label"><?php esc_html_e( 'Identificado como', 'aura-suite' ); ?></div>
                            <div class="driver-identity-name" id="driver-shown-name"><?php echo $user_display_name; ?></div>
                            <div class="driver-identity-sub"><?php esc_html_e( 'Usuario registrado', 'aura-suite' ); ?></div>
                        </div>
                    </div>
                    <input type="hidden" id="driver-name" value="<?php echo $user_display_name; ?>">
                    <?php else : ?>
                    <!-- Opción de inicio de sesión para visitantes (arriba de todo) -->
                    <div class="login-toggle-row" id="login-toggle-row">
                        <div class="login-divider-line"></div>
                        <button type="button" class="login-toggle-btn" id="login-toggle-btn" onclick="toggleLoginPanel()">
                            🔒 <span id="login-toggle-label"><?php esc_html_e( '¿Tienes cuenta? Inicia sesión', 'aura-suite' ); ?></span>
                        </button>
                        <div class="login-divider-line"></div>
                    </div>

                    <!-- Panel de login (oculto por defecto) -->
                    <div class="login-panel" id="login-panel">
                        <div class="login-panel-title">🔐 <?php esc_html_e( 'Iniciar sesión con tu cuenta', 'aura-suite' ); ?></div>
                        <input type="text"
                               id="login-user"
                               class="form-control"
                               placeholder="<?php esc_attr_e( 'Usuario o correo electrónico', 'aura-suite' ); ?>"
                               autocomplete="username"
                               autocapitalize="none"
                               spellcheck="false">
                        <input type="password"
                               id="login-pass"
                               class="form-control"
                               placeholder="<?php esc_attr_e( 'Contraseña', 'aura-suite' ); ?>"
                               autocomplete="current-password">
                        <button type="button" class="btn-login-submit" id="btn-login-submit" onclick="doWpLogin()">
                            <span id="login-btn-text">→ <?php esc_html_e( 'Entrar', 'aura-suite' ); ?></span>
                        </button>
                        <div class="login-error" id="login-error"></div>
                    </div>

                    <!-- Visitante: tarjeta de identificación con nombre desde localStorage -->
                    <div class="driver-identity" id="driver-identity">
                        <div class="driver-avatar" id="driver-avatar">?</div>
                        <div class="driver-identity-info">
                            <div class="driver-identity-label"><?php esc_html_e( 'Continuar como visitante', 'aura-suite' ); ?></div>
                            <div class="driver-identity-name" id="driver-shown-name"><?php esc_html_e( 'Escribe tu nombre abajo', 'aura-suite' ); ?></div>
                        </div>
                        <button type="button" class="btn-change-id" id="btn-change-id" onclick="showNameEdit()" style="display:none">✏️ <?php esc_html_e( 'Cambiar', 'aura-suite' ); ?></button>
                    </div>
                    <!-- Campo de nombre (visible cuando no hay nombre guardado o el usuario quiere cambiarlo) -->
                    <div class="form-group driver-name-edit" id="driver-name-wrap">
                        <label class="form-label" for="driver-name">👤 <?php esc_html_e( 'Tu nombre completo', 'aura-suite' ); ?></label>
                        <input type="text"
                               id="driver-name"
                               class="form-control"
                               placeholder="<?php esc_attr_e( 'Escribe tu nombre…', 'aura-suite' ); ?>"
                               maxlength="120"
                               autocomplete="name"
                               oninput="syncDriverNamePreview()">
                    </div>
                    <?php endif; ?>

                    <?php if ( ! $has_active_trip ) : ?>
                    <!-- Trip type selector -->
                    <div class="form-group">
                        <label class="form-label">🏷️ <?php esc_html_e( 'Tipo de salida', 'aura-suite' ); ?></label>
                        <div class="trip-type-grid" id="trip-type-grid">
                            <label class="trip-type-card type-rental <?php echo ! $can_rental_checkout ? 'is-locked' : ''; ?>"
                                   <?php if ( ! $can_rental_checkout ) : ?>onclick="handleLockedRentalClick(event)"<?php endif; ?>>
                                <input type="radio"
                                       name="trip-type"
                                       value="rental"
                                       <?php echo $can_rental_checkout ? 'checked' : 'disabled'; ?>>
                                <span class="trip-type-label">
                                    <span class="trip-type-icon"><?php echo $can_rental_checkout ? '💼' : '🔒'; ?></span>
                                    <span class="trip-type-name"><?php esc_html_e( 'Renta', 'aura-suite' ); ?></span>
                                    <span class="trip-type-desc"><?php esc_html_e( 'Alquiler externo', 'aura-suite' ); ?></span>
                                    <?php if ( ! $can_rental_checkout ) : ?>
                                        <span class="trip-type-lock-badge">
                                            <?php echo $logged_in ? esc_html__( 'Sin permiso', 'aura-suite' ) : esc_html__( 'Requiere sesión', 'aura-suite' ); ?>
                                        </span>
                                    <?php endif; ?>
                                </span>
                            </label>
                            <label class="trip-type-card type-errand">
                                <input type="radio" name="trip-type" value="errand" <?php echo ! $can_rental_checkout ? 'checked' : ''; ?>>
                                <span class="trip-type-label">
                                    <span class="trip-type-icon">📋</span>
                                    <span class="trip-type-name"><?php esc_html_e( 'Encargo', 'aura-suite' ); ?></span>
                                    <span class="trip-type-desc"><?php esc_html_e( 'Diligencias / comisión', 'aura-suite' ); ?></span>
                                </span>
                            </label>
                            <label class="trip-type-card type-maint">
                                <input type="radio" name="trip-type" value="maintenance">
                                <span class="trip-type-label">
                                    <span class="trip-type-icon">🔧</span>
                                    <span class="trip-type-name"><?php esc_html_e( 'Mantenimiento', 'aura-suite' ); ?></span>
                                    <span class="trip-type-desc"><?php esc_html_e( 'Preventivo / correctivo', 'aura-suite' ); ?></span>
                                </span>
                            </label>
                            <label class="trip-type-card type-other">
                                <input type="radio" name="trip-type" value="other">
                                <span class="trip-type-label">
                                    <span class="trip-type-icon">🚗</span>
                                    <span class="trip-type-name"><?php esc_html_e( 'Otro', 'aura-suite' ); ?></span>
                                    <span class="trip-type-desc"><?php esc_html_e( 'Uso general', 'aura-suite' ); ?></span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <!-- Purpose / destination -->
                    <div class="form-group">
                        <label class="form-label" for="trip-purpose">🗺️ <?php esc_html_e( 'Destino / Propósito', 'aura-suite' ); ?></label>
                        <input type="text"
                               id="trip-purpose"
                               class="form-control"
                               placeholder="<?php esc_attr_e( 'Ej. Visita a cliente, entrega, diligencia…', 'aura-suite' ); ?>"
                               maxlength="255">
                    </div>

                    <!-- Odometer (optional) -->
                    <div class="form-group">
                        <label class="form-label" for="trip-mileage">🔢 <?php esc_html_e( 'Kilometraje inicial (opcional)', 'aura-suite' ); ?></label>
                        <input type="number"
                               id="trip-mileage"
                               class="form-control"
                               placeholder="<?php esc_attr_e( 'Km actuales del odómetro', 'aura-suite' ); ?>"
                               min="0"
                               value="<?php echo esc_attr( $vehicle['mileage'] ?? '' ); ?>">
                    </div>

                    <button class="btn btn-success" id="btn-checkout" onclick="submitTrip('checkout')">
                        <span>🚗</span> <?php esc_html_e( 'Registrar Salida', 'aura-suite' ); ?>
                    </button>

                    <?php else : ?>
                    <!-- Return mileage -->
                    <div class="form-group">
                        <label class="form-label" for="return-mileage">🔢 <?php esc_html_e( 'Kilometraje al retornar (opcional)', 'aura-suite' ); ?></label>
                        <input type="number"
                               id="return-mileage"
                               class="form-control"
                               placeholder="<?php esc_attr_e( 'Km actuales del odómetro', 'aura-suite' ); ?>"
                               min="<?php echo esc_attr( $vehicle['mileage'] ?? 0 ); ?>">
                    </div>

                    <!-- Notes -->
                    <div class="form-group">
                        <label class="form-label" for="return-notes">📝 <?php esc_html_e( 'Observaciones (opcional)', 'aura-suite' ); ?></label>
                        <input type="text"
                               id="return-notes"
                               class="form-control"
                               placeholder="<?php esc_attr_e( 'Novedades, incidentes, estado del vehículo…', 'aura-suite' ); ?>"
                               maxlength="500">
                    </div>

                    <!-- Recibos / Comprobantes (Cámara o Galería/PDF — Google Drive prioritario) -->
                    <div class="form-group" style="background:rgba(99,102,241,0.08);border:1px solid rgba(99,102,241,0.28);border-radius:12px;padding:12px;">
                        <label class="form-label" style="margin-bottom:8px;">
                            📎 <?php esc_html_e( 'Comprobantes / Recibos (opcional — sube a Google Drive)', 'aura-suite' ); ?>
                        </label>
                        <div style="display:grid;grid-template-columns:1fr 90px;gap:8px;margin-bottom:8px;">
                            <select id="qr-doc-category" class="form-control" style="margin:0;padding:8px 10px;font-size:13px;">
                                <?php
                                $qr_cats = class_exists( 'Aura_Vehicle_Document_Manager' ) ? Aura_Vehicle_Document_Manager::get_categories() : array(
                                    'fuel' => __( 'Combustible', 'aura-suite' ),
                                    'toll' => __( 'Peajes / Casetas', 'aura-suite' ),
                                    'other' => __( 'Otro antecedente', 'aura-suite' ),
                                );
                                foreach ( $qr_cats as $ck => $cl ) :
                                ?>
                                <option value="<?php echo esc_attr( $ck ); ?>"><?php echo esc_html( $cl ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="number" id="qr-doc-amount" class="form-control" min="0" step="0.01" placeholder="<?php esc_attr_e( 'Monto', 'aura-suite' ); ?>" style="margin:0;padding:8px 10px;font-size:13px;">
                        </div>
                        <input type="text" id="qr-doc-title" class="form-control" placeholder="<?php esc_attr_e( 'Concepto (ej. Caseta autopista / Carga gasolina)', 'aura-suite' ); ?>" style="margin-bottom:8px;padding:8px 10px;font-size:13px;">
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <label for="qr-doc-camera" style="flex:1 1 130px;display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:9px 10px;border-radius:8px;background:rgba(16,185,129,0.16);border:1px solid rgba(16,185,129,0.4);color:#6ee7b7;font-size:12.5px;font-weight:700;cursor:pointer;">
                                📷 <?php esc_html_e( 'Tomar Foto', 'aura-suite' ); ?>
                            </label>
                            <input type="file" id="qr-doc-camera" accept="image/*" capture="environment" style="display:none;">
                            <label for="qr-doc-files" style="flex:1 1 130px;display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:9px 10px;border-radius:8px;background:rgba(59,130,246,0.16);border:1px solid rgba(59,130,246,0.4);color:#93c5fd;font-size:12.5px;font-weight:700;cursor:pointer;">
                                📎 <?php esc_html_e( 'Galería / PDF', 'aura-suite' ); ?>
                            </label>
                            <input type="file" id="qr-doc-files" multiple accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.xml" style="display:none;">
                        </div>
                        <div id="qr-doc-queue" style="margin-top:8px;display:flex;flex-direction:column;gap:6px;"></div>
                    </div>

                    <button class="btn btn-warning" id="btn-return" onclick="submitTrip('return')">
                        <span>🏁</span> <?php esc_html_e( 'Registrar Retorno', 'aura-suite' ); ?>
                    </button>
                    <?php endif; ?>

                <?php endif; ?>
            </div><!-- /#form-content -->
        </div><!-- /.action-section -->

    <?php endif; ?>

    <footer class="qr-footer">
        <p>Powered by <a href="<?php echo $site_url; ?>"><?php echo $site_name; ?></a> · Aura Business Suite</p>
    </footer>

</main>

<script>
(function () {
    // ── Config data ───────────────────────────────────────────────
    var VEHICLE_ID   = <?php echo (int) ( $vehicle['id'] ?? 0 ); ?>;
    var HAS_TRIP     = <?php echo $has_active_trip ? 'true' : 'false'; ?>;
    var TRIP_ID      = <?php echo (int) ( $vehicle['active_trip']['id'] ?? 0 ); ?>;
    var API_BASE     = <?php echo wp_json_encode( $api_base ); ?>;
    var REST_NONCE   = <?php echo wp_json_encode( $nonce_rest ); ?>;
    var QR_TOKEN     = <?php echo wp_json_encode( $token ); ?>;
    var AJAX_URL     = <?php echo wp_json_encode( $login_url_wp ); ?>;
    var LOGIN_NONCE  = <?php echo wp_json_encode( $login_nonce ); ?>;
    var REDIRECT_URL = <?php echo wp_json_encode( $redirect_back ); ?>;

    // ── Theme management ──────────────────────────────────────────
    var root       = document.documentElement;
    var themeIcon  = document.getElementById('theme-icon');
    var themeLabel = document.getElementById('theme-label');
    var metaTheme  = document.getElementById('meta-theme-color');

    function applyTheme(theme) {
        root.setAttribute('data-theme', theme);
        if (theme === 'light') {
            themeIcon.textContent  = '🌙';
            themeLabel.textContent = <?php echo wp_json_encode( __( 'Oscuro', 'aura-suite' ) ); ?>;
            metaTheme.content      = '#f0f4ff';
        } else {
            themeIcon.textContent  = '☀️';
            themeLabel.textContent = <?php echo wp_json_encode( __( 'Claro', 'aura-suite' ) ); ?>;
            metaTheme.content      = '#0f172a';
        }
    }

    window.toggleTheme = function () {
        var current = root.getAttribute('data-theme') || 'dark';
        var next    = current === 'dark' ? 'light' : 'dark';
        localStorage.setItem('aura-qr-theme', next);
        applyTheme(next);
    };

    // Restore saved theme
    var saved = localStorage.getItem('aura-qr-theme') || 'dark';
    applyTheme(saved);

    // ── Driver identity (localStorage) ───────────────────────────
    var IS_WP_USER = <?php echo $logged_in ? 'true' : 'false'; ?>;

    function initDriverIdentity() {
        if (IS_WP_USER) return; // WP user, nada que hacer
        var saved = localStorage.getItem('aura-qr-driver') || '';
        if (saved) {
            setDriverNameUI(saved);
        }
    }

    function setDriverNameUI(name) {
        var identity   = document.getElementById('driver-identity');
        var avatar     = document.getElementById('driver-avatar');
        var shownName  = document.getElementById('driver-shown-name');
        var nameWrap   = document.getElementById('driver-name-wrap');
        var changeBtn  = document.getElementById('btn-change-id');
        var nameInput  = document.getElementById('driver-name');

        if (!name) {
            if (identity)  identity.classList.remove('is-set');
            if (avatar)    avatar.textContent = '?';
            if (shownName) shownName.textContent = <?php echo wp_json_encode( __( 'Escribe tu nombre abajo', 'aura-suite' ) ); ?>;
            if (nameWrap)  nameWrap.style.display = '';
            if (changeBtn) changeBtn.style.display = 'none';
            return;
        }

        if (nameInput)  nameInput.value = name;
        if (identity)   identity.classList.add('is-set');
        if (avatar)     avatar.textContent = name.trim().charAt(0).toUpperCase();
        if (shownName)  shownName.textContent = name.trim();
        if (nameWrap)   nameWrap.style.display = 'none';
        if (changeBtn)  changeBtn.style.display = '';
    }

    window.syncDriverNamePreview = function () {
        if (IS_WP_USER) return;
        var name = (document.getElementById('driver-name') || {}).value || '';
        var avatar    = document.getElementById('driver-avatar');
        var shownName = document.getElementById('driver-shown-name');
        if (avatar)    avatar.textContent = name ? name.trim().charAt(0).toUpperCase() : '?';
        if (shownName) shownName.textContent = name.trim() || <?php echo wp_json_encode( __( 'Escribe tu nombre abajo', 'aura-suite' ) ); ?>;
        var identity = document.getElementById('driver-identity');
        if (identity)  identity.classList.toggle('is-set', !!name.trim());
    };

    window.showNameEdit = function () {
        var nameWrap  = document.getElementById('driver-name-wrap');
        var changeBtn = document.getElementById('btn-change-id');
        if (nameWrap)  nameWrap.style.display = '';
        if (changeBtn) changeBtn.style.display = 'none';
        var nameInput = document.getElementById('driver-name');
        if (nameInput) { nameInput.focus(); nameInput.select(); }
    };

    initDriverIdentity();

    // ── Login panel ───────────────────────────────────────────────
    window.toggleLoginPanel = function () {
        if (IS_WP_USER) return;
        var panel     = document.getElementById('login-panel');
        var toggleRow = document.getElementById('login-toggle-row');
        var label     = document.getElementById('login-toggle-label');
        if (!panel) return;
        var isOpen = panel.classList.toggle('open');
        if (label) label.textContent = isOpen ? <?php echo wp_json_encode( __( 'Cerrar sesión', 'aura-suite' ) ); ?> : <?php echo wp_json_encode( __( '¿Tienes cuenta?', 'aura-suite' ) ); ?>;
        if (isOpen) {
            var el = document.getElementById('login-user');
            if (el) el.focus();
        }
    };

    window.handleLockedRentalClick = function (e) {
        if (e) e.preventDefault();
        if (!IS_WP_USER) {
            showMsg('error', <?php echo wp_json_encode( __( 'Las salidas de Renta requieren iniciar sesión con un usuario autorizado.', 'aura-suite' ) ); ?>);
            var panel = document.getElementById('login-panel');
            if (panel && !panel.classList.contains('open')) {
                window.toggleLoginPanel();
            } else if (panel) {
                panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        } else {
            showMsg('error', <?php echo wp_json_encode( __( 'Tu usuario no tiene permisos para registrar salidas de Renta.', 'aura-suite' ) ); ?>);
        }
    };

    window.doWpLogin = function () {
        var username = (document.getElementById('login-user') || {}).value || '';
        var password = (document.getElementById('login-pass') || {}).value || '';
        var errEl    = document.getElementById('login-error');
        var btnText  = document.getElementById('login-btn-text');
        var btn      = document.getElementById('btn-login-submit');

        if (!username.trim() || !password) {
            if (errEl) { errEl.textContent = <?php echo wp_json_encode( __( 'Ingresa usuario y contraseña.', 'aura-suite' ) ); ?>; errEl.classList.add('show'); }
            return;
        }

        if (errEl) errEl.classList.remove('show');
        if (btn)   btn.disabled = true;
        if (btnText) btnText.textContent = <?php echo wp_json_encode( __( 'Ingresando…', 'aura-suite' ) ); ?>;

        var data = new URLSearchParams();
        data.append('action',      'aura_qr_login');
        data.append('log',         username.trim());
        data.append('pwd',         password);
        data.append('_wpnonce',    LOGIN_NONCE);
        data.append('redirect_to', REDIRECT_URL);

        fetch(AJAX_URL, {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    data.toString(),
        })
        .then(function (r) {
            return r.text().then(function (text) {
                var json = null;
                try { json = JSON.parse(text); } catch (e) { /* no es JSON */ }
                return { ok: r.ok, status: r.status, json: json };
            });
        })
        .then(function (r) {
            if (r.json && r.json.success) {
                if (btnText) btnText.textContent = '✅ ' + <?php echo wp_json_encode( __( '¡Listo! Cargando…', 'aura-suite' ) ); ?>;
                window.location.href = REDIRECT_URL;
            } else {
                var msg = (r.json && r.json.data)
                    ? r.json.data
                    : (r.status === 403 ? <?php echo wp_json_encode( __( 'Solicitud no autorizada.', 'aura-suite' ) ); ?> : <?php echo wp_json_encode( __( 'Usuario o contraseña incorrectos.', 'aura-suite' ) ); ?>);
                if (errEl) { errEl.textContent = msg; errEl.classList.add('show'); }
                if (btn)   btn.disabled = false;
                if (btnText) btnText.textContent = '→ ' + <?php echo wp_json_encode( __( 'Entrar', 'aura-suite' ) ); ?>;
            }
        })
        .catch(function (err) {
            var msg = (err && err.message) ? err.message : <?php echo wp_json_encode( __( 'Error de conexión.', 'aura-suite' ) ); ?>;
            if (errEl) { errEl.textContent = msg; errEl.classList.add('show'); }
            if (btn)   btn.disabled = false;
            if (btnText) btnText.textContent = '→ ' + <?php echo wp_json_encode( __( 'Entrar', 'aura-suite' ) ); ?>;
        });
    };

    // Enviar con Enter en los campos de login
    ['login-user','login-pass'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); doWpLogin(); }
        });
    });

    // ── Trip submission ───────────────────────────────────────────
    window.submitTrip = function (action) {
        var driverName = (document.getElementById('driver-name') || {}).value || '';
        var $btnId     = action === 'checkout' ? 'btn-checkout' : 'btn-return';
        var $btn       = document.getElementById($btnId);

        if (!driverName.trim()) {
            showMsg('error', <?php echo wp_json_encode( __( 'Por favor ingresa tu nombre.', 'aura-suite' ) ); ?>);
            return;
        }

        var payload = {
            qr_token   : QR_TOKEN,
            driver_name: driverName.trim(),
        };

        if (action === 'checkout') {
            var tripTypeEl = document.querySelector('input[name="trip-type"]:checked');
            payload.trip_type = tripTypeEl ? tripTypeEl.value : 'errand';
            payload.purpose = (document.getElementById('trip-purpose') || {}).value || '';
            payload.mileage = parseInt((document.getElementById('trip-mileage') || {}).value || '0') || 0;
            payload.action  = 'checkout';
        } else {
            payload.mileage = parseInt((document.getElementById('return-mileage') || {}).value || '0') || 0;
            payload.notes   = (document.getElementById('return-notes') || {}).value || '';
            payload.action  = 'return';
            payload.trip_id = TRIP_ID;
        }

        setLoading($btn, true);
        clearMsgs();

        var reqHeaders = { 'Content-Type': 'application/json' };
        if ( IS_WP_USER && REST_NONCE ) {
            reqHeaders['X-WP-Nonce'] = REST_NONCE;
        }

        fetch(API_BASE + 'vehicles/qr/' + QR_TOKEN + '/trip', {
            method     : 'POST',
            credentials: 'same-origin',
            headers    : reqHeaders,
            body       : JSON.stringify(payload),
        })
        .then(function (r) {
            return r.json().then(function(d){ return {ok:r.ok, status:r.status, data:d}; });
        })
        .then(function (r) {
            if (r.ok) {
                // Guardar nombre en localStorage para futuras visitas (solo visitantes)
                if (!IS_WP_USER && driverName) {
                    localStorage.setItem('aura-qr-driver', driverName);
                }
                if (action === 'return' && qrDocQueue.length && r.data && r.data.trip_id) {
                    uploadQrQueuedDocs(r.data.trip_id, driverName.trim(), $btn).then(function (upRes) {
                        r.data.docs_uploaded = upRes.okCount;
                        r.data.docs_failed   = upRes.failCount;
                        showSuccessOverlay(action, r.data);
                    });
                } else {
                    showSuccessOverlay(action, r.data);
                }
            } else if (r.status === 403 && r.data && r.data.code === 'rest_cookie_invalid_nonce') {
                showMsg('error', <?php echo wp_json_encode( __( 'Tu sesión expiró por inactividad. Recargando la página para continuar…', 'aura-suite' ) ); ?>);
                setTimeout(function () { window.location.reload(); }, 1200);
            } else {
                var msg = (r.data && r.data.message) ? r.data.message : <?php echo wp_json_encode( __( 'Error al registrar.', 'aura-suite' ) ); ?>;
                showMsg('error', msg);
                setLoading($btn, false);
            }
        })
        .catch(function () {
            showMsg('error', <?php echo wp_json_encode( __( 'Error de conexión. Intenta de nuevo.', 'aura-suite' ) ); ?>);
            setLoading($btn, false);
        });
    };

    function setLoading(btn, loading) {
        if (!btn) return;
        if (loading) {
            btn._origHtml = btn.innerHTML;
            btn.innerHTML = '<div class="spinner"></div> ' + <?php echo wp_json_encode( esc_html__( 'Procesando…', 'aura-suite' ) ); ?>;
            btn.disabled  = true;
        } else {
            btn.innerHTML = btn._origHtml || btn.innerHTML;
            btn.disabled  = false;
        }
    }

    function showMsg(type, msg) {
        var el = document.getElementById('msg-' + type);
        if (!el) return;
        el.textContent = msg;
        el.classList.add('show');
    }

    function clearMsgs() {
        ['success','error'].forEach(function(t){
            var el = document.getElementById('msg-' + t);
            if (el) { el.textContent=''; el.classList.remove('show'); }
        });
    }

    function showSuccessOverlay(action, data) {
        var overlay = document.getElementById('success-overlay');
        var fc      = document.getElementById('form-content');
        if (!overlay) return;

        document.getElementById('success-title').textContent =
            action === 'checkout' ? <?php echo wp_json_encode( __( '¡Salida registrada!', 'aura-suite' ) ); ?> : <?php echo wp_json_encode( __( '¡Retorno registrado!', 'aura-suite' ) ); ?>;

        var retBody = <?php echo wp_json_encode( __( 'El retorno fue registrado. Gracias por usar el sistema.', 'aura-suite' ) ); ?>;
        if (action === 'return' && data && data.docs_uploaded > 0) {
            retBody += ' ' + <?php echo wp_json_encode( __( 'Comprobantes subidos:', 'aura-suite' ) ); ?> + ' ' + data.docs_uploaded + '.';
        }
        document.getElementById('success-body').textContent =
            action === 'checkout'
                ? <?php echo wp_json_encode( __( 'La salida del vehículo fue registrada correctamente. ¡Buen viaje!', 'aura-suite' ) ); ?>
                : retBody;

        if (data && data.trip_id) {
            document.getElementById('success-trip-id').textContent = <?php echo wp_json_encode( __( 'ID de salida:', 'aura-suite' ) ); ?> + ' #' + data.trip_id;
        }

        if (fc) fc.style.display = 'none';
        overlay.classList.add('show');

        // Haptic feedback if available
        if (navigator.vibrate) { navigator.vibrate([50, 30, 50]); }
    }

    // ── Cola de comprobantes / recibos en Retorno QR móvil ─────────
    var qrDocQueue = [];

    function renderQrDocQueue() {
        var box = document.getElementById('qr-doc-queue');
        if (!box) return;
        box.innerHTML = '';
        qrDocQueue.forEach(function (item, idx) {
            var row = document.createElement('div');
            row.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 10px;border-radius:8px;background:rgba(15,23,42,0.55);border:1px solid rgba(148,163,184,0.25);font-size:12px;';
            var info = document.createElement('span');
            info.style.cssText = 'overflow:hidden;text-overflow:ellipsis;white-space:nowrap;';
            info.textContent = '[' + item.catLabel + '] ' + (item.title || item.file.name) + (item.amount ? (' · $' + item.amount) : '');
            var rm = document.createElement('button');
            rm.type = 'button';
            rm.textContent = '✕';
            rm.style.cssText = 'background:rgba(239,68,68,0.2);border:1px solid rgba(239,68,68,0.45);color:#fca5a5;border-radius:6px;padding:2px 7px;cursor:pointer;font-size:11px;';
            rm.onclick = function () {
                qrDocQueue.splice(idx, 1);
                renderQrDocQueue();
            };
            row.appendChild(info);
            row.appendChild(rm);
            box.appendChild(row);
        });
    }

    function enqueueQrFiles(fileList) {
        if (!fileList || !fileList.length) return;
        var catEl   = document.getElementById('qr-doc-category');
        var titleEl = document.getElementById('qr-doc-title');
        var amtEl   = document.getElementById('qr-doc-amount');
        var cat     = catEl ? catEl.value : 'other';
        var catLbl  = (catEl && catEl.options[catEl.selectedIndex]) ? catEl.options[catEl.selectedIndex].text : cat;
        var title   = titleEl ? titleEl.value.trim() : '';
        var amount  = amtEl ? amtEl.value.trim() : '';

        Array.prototype.forEach.call(fileList, function (f) {
            qrDocQueue.push({
                file     : f,
                category : cat,
                catLabel : catLbl,
                title    : title || f.name.replace(/\.[^/.]+$/, ''),
                amount   : amount,
            });
        });

        if (titleEl) titleEl.value = '';
        if (amtEl) amtEl.value = '';
        renderQrDocQueue();
    }

    var camIn = document.getElementById('qr-doc-camera');
    var filIn = document.getElementById('qr-doc-files');
    if (camIn) {
        camIn.addEventListener('change', function () {
            enqueueQrFiles(this.files);
            this.value = '';
        });
    }
    if (filIn) {
        filIn.addEventListener('change', function () {
            enqueueQrFiles(this.files);
            this.value = '';
        });
    }

    function uploadQrQueuedDocs(tripId, driverName, btn) {
        var okCount   = 0;
        var failCount = 0;
        var seq       = Promise.resolve();

        qrDocQueue.forEach(function (item, idx) {
            seq = seq.then(function () {
                if (btn) {
                    btn.innerHTML = '<div class="spinner"></div> ' + <?php echo wp_json_encode( esc_html__( 'Subiendo comprobante', 'aura-suite' ) ); ?> + ' (' + (idx + 1) + '/' + qrDocQueue.length + ')…';
                }
                var fd = new FormData();
                fd.append('file', item.file);
                fd.append('trip_id', String(tripId));
                fd.append('driver_name', driverName);
                fd.append('category', item.category);
                fd.append('title', item.title);
                if (item.amount) fd.append('amount', item.amount);

                var h = {};
                if (IS_WP_USER && REST_NONCE) h['X-WP-Nonce'] = REST_NONCE;

                return fetch(API_BASE + 'vehicles/qr/' + QR_TOKEN + '/documents', {
                    method      : 'POST',
                    credentials : 'same-origin',
                    headers     : h,
                    body        : fd,
                }).then(function (r) {
                    if (r.ok) okCount++; else failCount++;
                }).catch(function () {
                    failCount++;
                });
            });
        });

        return seq.then(function () {
            return { okCount: okCount, failCount: failCount };
        });
    }

})();
</script>
</body>
</html>
