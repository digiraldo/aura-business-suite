/**
 * Aura Business Suite — Salidas vehiculares (Trips)
 * Requiere: jQuery, DataTables 2.x, auraTripsListCfg
 */
/* global $, jQuery, auraTripsListCfg, DataTable */

(function( $ ) {
    'use strict';

    var __ = ( window.wp && window.wp.i18n && window.wp.i18n.__ ) ? window.wp.i18n.__ : function ( s ) { return s; };
    var sprintf = ( window.wp && window.wp.i18n && window.wp.i18n.sprintf ) ? window.wp.i18n.sprintf : function () {
        var args = Array.prototype.slice.call( arguments );
        var fmt = args.shift() || '';
        var i = 0;
        return String( fmt ).replace( /%(?:(\d+)\$)?([sd%])/g, function ( m, pos, type ) {
            if ( type === '%' ) return '%';
            var idx = pos ? ( parseInt( pos, 10 ) - 1 ) : i++;
            return args[ idx ] !== undefined ? args[ idx ] : '';
        } );
    };

    var CFG        = auraTripsListCfg || {};
    var API        = ( CFG.apiBase || '/wp-json/aura/v1/' );
    var NONCE      = CFG.nonce    || '';
    var TXT        = CFG.txt      || {};
    var _table             = null;
    var _tripsData         = [];
    var _vehiclesMap       = {};
    var _vehiclesList      = [];
    var _vpickAreaFilter   = '';
    var _vpickSearchTerm   = '';
    var _autoFilledRate    = null;
    var _autoFilledRespName = null;
    var _loadVehSeq        = 0;
    var _selectedVehicleMileage = 0;
    var _tripCatalogs      = { destination: [], purpose: [] };

    function escHtml( str ) {
        return String( str === null || str === undefined ? '' : str )
            .replace( /&/g, '&amp;' )
            .replace( /</g, '&lt;' )
            .replace( />/g, '&gt;' )
            .replace( /"/g, '&quot;' )
            .replace( /'/g, '&#39;' );
    }

    function safeHexColor( color ) {
        var c = String( color || '' ).trim();
        return /^#[0-9a-fA-F]{3,8}$/.test( c ) ? c : '#2271b1';
    }

    // ── Helpers ────────────────────────────────────────────────

    function apiUrl( path ) {
        return API + path;
    }

    function apiFetch( method, path, data ) {
        var opts = {
            url:      apiUrl( path ),
            method:   method,
            headers:  { 'X-WP-Nonce': NONCE },
            dataType: 'json'
        };
        if ( data ) {
            opts.contentType = 'application/json';
            opts.data        = JSON.stringify( data );
        }
        return $.ajax( opts );
    }

    function showNotice( msg, type ) {
        type = type || 'success';
        if ( window.AuraUI && typeof window.AuraUI.showToast === 'function' ) {
            window.AuraUI.showToast( msg, type === 'error' ? 'error' : 'success' );
            return;
        }
        var cls  = 'success' === type ? 'notice-success' : 'notice-error';
        var html = '<div class="notice ' + cls + ' is-dismissible" style="margin:10px 0;padding:8px 12px;">' +
                   '<p>' + $( '<span>' ).text( msg ).html() + '</p>' +
                   '<button type="button" class="notice-dismiss"><span class="screen-reader-text">' + $( '<span>' ).text( __( 'Cerrar', 'aura-suite' ) ).html() + '</span></button>' +
                   '</div>';
        $( '.aura-vehicles-trips .aura-page-header, .aura-vehicles-trips h1' ).first().after( html );
        $( document ).on( 'click', '.notice-dismiss', function() { $( this ).closest( '.notice' ).remove(); } );
    }

    var _tripBackdropMouseDown = false;

    function resetTripSkeleton( $m ) {
        if ( ! $m || ! $m.length ) { return; }
        var el = $m[0];
        if ( el._auraSkeletonTimer ) { clearTimeout( el._auraSkeletonTimer ); el._auraSkeletonTimer = null; }
        if ( el._auraSkeletonFloorTimer ) { clearTimeout( el._auraSkeletonFloorTimer ); el._auraSkeletonFloorTimer = null; }
        if ( el._auraSkeletonHideTimer ) { clearTimeout( el._auraSkeletonHideTimer ); el._auraSkeletonHideTimer = null; }
        el._auraSkeletonActive = false;
        el._auraSkeletonRecentlyShown = false;
        $m.find( '.aura-modal-skeleton' ).hide().removeClass( 'is-hiding' );
        $m.find( '[data-aura-hidden-by-skeleton="true"]' )
            .removeAttr( 'data-aura-hidden-by-skeleton' )
            .removeClass( 'aura-modal-content-hidden aura-modal-content-revealing' );
    }

    function closeNestedModal( $modal ) {
        if ( ! $modal || ! $modal.length || $modal.css( 'display' ) === 'none' ) { return; }
        $modal.addClass( 'is-closing' );
        setTimeout( function() {
            $modal.css( 'display', 'none' ).removeClass( 'is-closing' );
            resetTripSkeleton( $modal );
        }, 200 );
    }

    function openNestedModal( $modal ) {
        if ( ! $modal || ! $modal.length ) { return; }
        resetTripSkeleton( $modal );
        $modal.css( 'display', 'flex' ).removeClass( 'is-closing' );
        $( 'body' ).css( 'overflow', 'hidden' );
        if ( window.AuraUI && typeof window.AuraUI.showModalSkeleton === 'function' && $modal.attr( 'data-aura-skeleton' ) !== 'off' ) {
            window.AuraUI.showModalSkeleton( $modal[0], {} );
        }
        if ( window.innerWidth > 768 ) {
            setTimeout( function() {
                $modal.find( '#aura-trips-vpick-search' ).trigger( 'focus' );
            }, 180 );
        }
    }

    function closeAllModals() {
        $( '.aura-veh-modal' ).each( function() {
            if ( $( this ).css( 'display' ) !== 'none' ) {
                $( this ).addClass( 'is-closing' );
                var $m = $( this );
                setTimeout( function() {
                    $m.css( 'display', 'none' ).removeClass( 'is-closing' );
                    resetTripSkeleton( $m );
                }, 250 );
            }
        });
        $( 'body' ).css( 'overflow', '' );
    }

    function openModal( $modal, skeletonOpts ) {
        closeAllModals();
        resetTripSkeleton( $modal );
        $modal.css( 'display', 'flex' ).removeClass( 'is-closing' );
        $( 'body' ).css( 'overflow', 'hidden' );

        if ( window.AuraUI && typeof window.AuraUI.showModalSkeleton === 'function' && $modal.attr( 'data-aura-skeleton' ) !== 'off' ) {
            window.AuraUI.showModalSkeleton( $modal[0], skeletonOpts || {} );
        }

        setTimeout( function() {
            $modal.find( '.aura-veh-modal-close' ).first().focus();
        }, 350 );
    }

    function typeLabel( type ) {
        var map = TXT.type || {};
        var label = map[ type ] || type;
        var badgeClass = 'aura-badge aura-badge-' + type;
        return '<span class="' + badgeClass + '">' + label + '</span>';
    }

    function statusBadge( status ) {
        var map = TXT.status || {};
        var label = map[ status ] || status;
        var badgeClass = 'aura-badge aura-badge-status-' + status;
        return '<span class="' + badgeClass + '">' + label + '</span>';
    }

    function statusLabel( status ) {
        var map = TXT.status || {};
        return map[ status ] || status || '—';
    }

    function fmtDate( dt ) {
        if ( ! dt ) { return '—'; }
        var d = new Date( dt );
        if ( isNaN( d ) ) { return dt; }
        return d.toLocaleDateString( 'es', { day: '2-digit', month: '2-digit', year: 'numeric' } ) +
               ' ' + d.toLocaleTimeString( 'es', { hour: '2-digit', minute: '2-digit' } );
    }

    function getNow() {
        var now = new Date();
        var pad = function( n ) { return String( n ).padStart( 2, '0' ); };
        return now.getFullYear() + '-' + pad( now.getMonth() + 1 ) + '-' + pad( now.getDate() ) +
               'T' + pad( now.getHours() ) + ':' + pad( now.getMinutes() );
    }

    function normalizeFuelLevel( value ) {
        var numeric = parseInt( value, 10 );
        if ( isNaN( numeric ) ) {
            return 0;
        }
        numeric = Math.max( 0, Math.min( 100, numeric ) );
        if ( numeric <= 0 ) { return 0; }
        if ( numeric <= 25 ) { return 25; }
        if ( numeric <= 50 ) { return 50; }
        if ( numeric <= 75 ) { return 75; }
        return 100;
    }

    function fuelLevelLabel( value ) {
        var labels = {
            0: __( 'Vacío', 'aura-suite' ),
            25: '1/4',
            50: '1/2',
            75: '3/4',
            100: __( 'Lleno', 'aura-suite' )
        };
        var level = normalizeFuelLevel( value );
        return labels[ level ] || '—';
    }

    // ── DataTable ─────────────────────────────────────────────

    function fmtCurrency( val ) {
        var sym = CFG.currency || '$';
        return sym + ' ' + Number( val || 0 ).toLocaleString( undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 } );
    }

    function buildTripVehicleTipCard( row ) {
        var title = $.trim( ( row.brand || '' ) + ' ' + ( row.model || '' ) ) || ( row.plate || __( 'Vehículo', 'aura-suite' ) );
        var thumb = row.vehicle_photo_thumb_url || row.vehicle_photo_url || '';
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-avatar-large">' + ( thumb ? '<img src="' + escHtml( thumb ) + '" alt="' + escHtml( row.plate || '' ) + '">' : '🚗' ) + '</div>'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">' + escHtml( ( row.plate ? row.plate + ' • ' : '' ) + title ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( [ row.vehicle_year, row.vehicle_color, row.area_name ].filter( Boolean ).join( ' • ' ) || ( __( 'Salida #', 'aura-suite' ) + String( row.id || '—' ) ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>🆔 ' + escHtml( __( 'Salida:', 'aura-suite' ) ) + '</span><strong>#' + escHtml( String( row.id || '—' ) ) + ' (' + escHtml( statusLabel( row.status ) ) + ')</strong></div>'
            +   '<div class="aura-tip-row"><span>📏 ' + escHtml( __( 'Odómetro salida:', 'aura-suite' ) ) + '</span><strong>' + escHtml( Number( row.departure_odometer || 0 ).toLocaleString() + ' km' ) + '</strong></div>'
            +   ( row.return_odometer ? '<div class="aura-tip-row"><span>🏁 ' + escHtml( __( 'Odómetro retorno:', 'aura-suite' ) ) + '</span><strong>' + escHtml( Number( row.return_odometer ).toLocaleString() + ' km' ) + '</strong></div>' : '' )
            +   ( row.km_traveled ? '<div class="aura-tip-row"><span>🛣️ ' + escHtml( __( 'Recorrido:', 'aura-suite' ) ) + '</span><strong>' + escHtml( Number( row.km_traveled ).toLocaleString() + ' km' ) + '</strong></div>' : '' )
            +   ( row.area_name ? '<div class="aura-tip-row"><span>🏢 ' + escHtml( __( 'Área de uso:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.area_name ) + '</strong></div>' : '' )
            + '</div>'
            + '</div>';
    }

    function buildTripPersonTipCard( row ) {
        var name = '—';
        if ( row.trip_type === 'rental' ) {
            name = row.client_name || '—';
        } else if ( row.trip_type === 'maintenance' ) {
            name = row.maint_provider || row.assigned_to_name || row.created_by_name || '—';
        } else {
            name = row.responsible_name || row.assigned_to_name || '—';
        }
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-avatar-large">' + ( row.contact_avatar ? '<img src="' + escHtml( row.contact_avatar ) + '" alt="' + escHtml( name ) + '">' : '👤' ) + '</div>'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">' + escHtml( name ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( row.contact_category || ( TXT.type && TXT.type[ row.trip_type ] ) || row.trip_type || '' ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   ( row.client_phone || row.maint_contact ? '<div class="aura-tip-row"><span>📞 ' + escHtml( __( 'Teléfono:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.client_phone || row.maint_contact ) + '</strong></div>' : '' )
            +   ( row.client_email ? '<div class="aura-tip-row"><span>✉️ ' + escHtml( __( 'Correo:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.client_email ) + '</strong></div>' : '' )
            +   ( row.client_document ? '<div class="aura-tip-row"><span>📄 ' + escHtml( __( 'Documento:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.client_document ) + '</strong></div>' : '' )
            +   ( row.assigned_to_name ? '<div class="aura-tip-row"><span>👷 ' + escHtml( __( 'Usuario WP:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.assigned_to_name ) + '</strong></div>' : '' )
            +   '<div class="aura-tip-row"><span>✍️ ' + escHtml( __( 'Registrado por:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.created_by_name || '—' ) + '</strong></div>'
            + '</div>'
            + '</div>';
    }

    function buildTripTypeTipCard( row ) {
        var typeLbl = ( TXT.type && TXT.type[ row.trip_type ] ) || row.trip_type || '—';
        var subMap  = TXT.maint_subtype || {};
        var prioMap = TXT.maint_priority || {};
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">🏷️ ' + escHtml( __( 'Modalidad: ', 'aura-suite' ) + typeLbl ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( __( 'Clasificación operativa de la salida #', 'aura-suite' ) + String( row.id || '—' ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>🏢 ' + escHtml( __( 'Área solicitante:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.area_name || __( 'Uso general', 'aura-suite' ) ) + '</strong></div>'
            +   ( row.maint_subtype ? '<div class="aura-tip-row"><span>🔧 ' + escHtml( __( 'Subtipo mant.:', 'aura-suite' ) ) + '</span><strong>' + escHtml( subMap[ row.maint_subtype ] || row.maint_subtype ) + '</strong></div>' : '' )
            +   ( row.maint_priority ? '<div class="aura-tip-row"><span>⚡ ' + escHtml( __( 'Prioridad:', 'aura-suite' ) ) + '</span><strong>' + escHtml( prioMap[ row.maint_priority ] || row.maint_priority ) + '</strong></div>' : '' )
            +   ( row.trip_type === 'rental' ? '<div class="aura-tip-row"><span>💵 ' + escHtml( __( 'Tarifa aplicada:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtCurrency( row.rate_per_km || 0 ) + '/km' ) + '</strong></div>' : '' )
            + '</div>'
            + '</div>';
    }

    function buildTripDestinationTipCard( row ) {
        var detail = row.maint_description || row.trip_description || '—';
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">📍 ' + escHtml( __( 'Destino: ', 'aura-suite' ) + ( row.destination || '—' ) ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( row.purpose || __( 'Ruta y motivo del desplazamiento', 'aura-suite' ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>🎯 ' + escHtml( __( 'Propósito:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.purpose || '—' ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>📝 ' + escHtml( __( 'Descripción:', 'aura-suite' ) ) + '</span><strong>' + escHtml( String( detail ).slice( 0, 90 ) + ( String( detail ).length > 90 ? '…' : '' ) ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>🏢 ' + escHtml( __( 'Área de uso:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.area_name || __( 'Uso general', 'aura-suite' ) ) + '</strong></div>'
            + '</div>'
            + '</div>';
    }

    function buildTripDepartureTipCard( row ) {
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">🚀 ' + escHtml( __( 'Registro de Salida', 'aura-suite' ) ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( fmtDate( row.departure_datetime ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>📏 ' + escHtml( __( 'Odómetro salida:', 'aura-suite' ) ) + '</span><strong>' + escHtml( Number( row.departure_odometer || 0 ).toLocaleString() + ' km' ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>⛽ ' + escHtml( __( 'Combustible salida:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fuelLevelLabel( row.departure_fuel ) ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>✍️ ' + escHtml( __( 'Despachado por:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.created_by_name || '—' ) + '</strong></div>'
            + '</div>'
            + '</div>';
    }

    function buildTripReturnTipCard( row ) {
        var fuelIn = ( row.return_fuel === null || row.return_fuel === undefined ) ? '—' : fuelLevelLabel( row.return_fuel );
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">🏁 ' + escHtml( __( 'Check-in / Retorno', 'aura-suite' ) ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( row.return_datetime ? fmtDate( row.return_datetime ) : __( 'Vehículo aún en ruta / pendiente', 'aura-suite' ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>📏 ' + escHtml( __( 'Odómetro retorno:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.return_odometer ? Number( row.return_odometer ).toLocaleString() + ' km' : '—' ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>⛽ ' + escHtml( __( 'Combustible retorno:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fuelIn ) + '</strong></div>'
            +   ( row.maint_completion_notes ? '<div class="aura-tip-row"><span>🔧 ' + escHtml( __( 'Notas taller:', 'aura-suite' ) ) + '</span><strong>' + escHtml( String( row.maint_completion_notes ).slice( 0, 75 ) ) + '</strong></div>' : '' )
            +   ( row.cancellation_reason ? '<div class="aura-tip-row"><span>⛔ ' + escHtml( __( 'Cancelación:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.cancellation_reason ) + '</strong></div>' : '' )
            + '</div>'
            + '</div>';
    }

    function buildTripKmTipCard( row ) {
        var costVal = row.trip_type === 'rental'
            ? Number( row.total_amount || 0 )
            : ( row.trip_type === 'maintenance' ? Number( row.maint_actual_cost || row.maint_estimated_cost || 0 ) : Number( row.total_expenses || 0 ) );
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">🛣️ ' + escHtml( __( 'Recorrido e Importes', 'aura-suite' ) ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( row.km_traveled ? Number( row.km_traveled ).toLocaleString() + ' km recorridos' : __( 'En curso o sin cierre', 'aura-suite' ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>📏 ' + escHtml( __( 'Odómetro Sal. → Ret.:', 'aura-suite' ) ) + '</span><strong>' + escHtml( Number( row.departure_odometer || 0 ).toLocaleString() + ' → ' + ( row.return_odometer ? Number( row.return_odometer ).toLocaleString() : '—' ) ) + '</strong></div>'
            +   ( row.rate_per_km && Number( row.rate_per_km ) > 0 ? '<div class="aura-tip-row"><span>💵 ' + escHtml( __( 'Tarifa / km:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtCurrency( row.rate_per_km ) ) + '</strong></div>' : '' )
            +   '<div class="aura-tip-row"><span>💰 ' + escHtml( __( 'Total / Costo:', 'aura-suite' ) ) + '</span><strong>' + escHtml( costVal > 0 ? fmtCurrency( costVal ) : '—' ) + '</strong></div>'
            +   ( row.total_expenses && Number( row.total_expenses ) > 0 ? '<div class="aura-tip-row"><span>🧾 ' + escHtml( __( 'Gastos:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtCurrency( row.total_expenses ) ) + '</strong></div>' : '' )
            + '</div>'
            + '</div>';
    }

    function buildTripStatusTipCard( row ) {
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">🚦 ' + escHtml( __( 'Estado: ', 'aura-suite' ) + statusLabel( row.status ) ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( __( 'Salida #', 'aura-suite' ) + String( row.id || '—' ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>📅 ' + escHtml( __( 'Creado el:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtDate( row.created_at ) ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>🕒 ' + escHtml( __( 'Últ. actualización:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtDate( row.updated_at ) ) + '</strong></div>'
            +   ( row.cancellation_reason ? '<div class="aura-tip-row"><span>⛔ ' + escHtml( __( 'Motivo cancelación:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.cancellation_reason ) + '</strong></div>' : '' )
            + '</div>'
            + '</div>';
    }

    function initTable() {
        _table = $( '#aura-trips-table' ).DataTable({
            data:       [],
            columns: [
                // 1. Vehículo: Miniatura HD viewport-safe + Placa + Marca/Modelo + aura-tip-card
                { data: null, title: __( 'Vehículo', 'aura-suite' ), responsivePriority: 1, width: '185px',
                  render: function( row ) {
                      var plate = row.plate || '';
                      var brand = row.brand || '';
                      var model = row.model || '';
                      var thumb = row.vehicle_photo_thumb_url || row.vehicle_photo_url || '';
                      var full  = row.vehicle_photo_url || thumb;
                      var title = $.trim( plate || ( brand + ' ' + model ) );
                      var sub   = $.trim( brand + ' ' + model + ( row.vehicle_year ? ' (' + row.vehicle_year + ')' : '' ) );
                      var thumbHtml = '';
                      if ( thumb ) {
                          var imgCard = '<div class="aura-floating-img-card aura-veh-floating-card">'
                              + '<img src="' + escHtml( full ) + '" alt="' + escHtml( title ) + '">'
                              + '<span class="aura-floating-img-title">' + escHtml( title ) + '</span>'
                              + ( sub ? '<span class="aura-floating-img-sub">' + escHtml( sub ) + '</span>' : '' )
                              + '</div>';
                          thumbHtml = '<div class="aura-table-thumb-preview aura-img-preview-trigger"'
                              + ' data-img-url="' + escHtml( full ) + '"'
                              + ' data-preview-title="' + escHtml( title ) + '"'
                              + ' data-aura-tooltip="' + escHtml( imgCard ) + '">'
                              + '<img src="' + escHtml( thumb ) + '" alt="' + escHtml( title ) + '">'
                              + '</div>';
                      }
                      return '<div style="display:flex;align-items:center;gap:8px;">'
                           + thumbHtml
                           + '<div class="aura-trip-veh-cell aura-tip-target" data-aura-tooltip="' + escHtml( buildTripVehicleTipCard( row ) ) + '" style="line-height:1.3;">'
                           + '<strong style="display:block;font-size:14px;color:var(--aura-text, inherit);">' + escHtml( plate ) + '</strong>'
                           + ( brand ? '<small style="display:block;font-size:11px;color:var(--aura-text-muted, #64748b);margin-top:2px;">' + escHtml( brand + ' ' + model ) + '</small>' : '' )
                           + '</div></div>';
                  }
                },
                // 2. Tipo: Badge tipo principal + badge subtipo mantenimiento debajo
                { data: null, title: __( 'Tipo', 'aura-suite' ), responsivePriority: 10000, width: '110px',
                  render: function( row ) {
                      var typeHtml = typeLabel( row.trip_type );
                      // Agregar subtipo si es mantenimiento
                      if ( row.trip_type === 'maintenance' && row.maint_subtype ) {
                          var subBadge = '';
                          switch( row.maint_subtype ) {
                              case 'preventive':
                                  subBadge = '<span class="aura-badge aura-badge-preventive">' + $( '<span>' ).text( __( 'Preventivo', 'aura-suite' ) ).html() + '</span>';
                                  break;
                              case 'corrective':
                                  subBadge = '<span class="aura-badge aura-badge-corrective">' + $( '<span>' ).text( __( 'Correctivo', 'aura-suite' ) ).html() + '</span>';
                                  break;
                              case 'inspection':
                                  subBadge = '<span class="aura-badge aura-badge-inspection">' + $( '<span>' ).text( __( 'Inspección', 'aura-suite' ) ).html() + '</span>';
                                  break;
                          }
                          if ( subBadge ) {
                              typeHtml += '<div style="margin-top:4px;">' + subBadge + '</div>';
                          }
                      }
                      return '<div class="aura-tip-target" data-aura-tooltip="' + escHtml( buildTripTypeTipCard( row ) ) + '" style="line-height:1.2;">' + typeHtml + '</div>';
                  }
                },
                // 3. Responsable/Cliente: Avatar zoomable + aura-tip-card
                { data: null, title: __( 'Responsable / Cliente', 'aura-suite' ), responsivePriority: 10000, width: '165px',
                  render: function( row ) {
                      var name = '—';
                      if ( row.trip_type === 'rental' ) {
                          name = row.client_name || '—';
                      } else if ( row.trip_type === 'maintenance' ) {
                          name = row.maint_provider || row.assigned_to_name || row.created_by_name || '—';
                      } else {
                          name = row.responsible_name || '—';
                      }
                      var html = '<div style="display:flex;align-items:center;gap:6px;">';
                      if ( row.contact_avatar ) {
                          html += '<span class="aura-avatar-zoom avatar-zoomable" data-img-url="' + escHtml( row.contact_avatar ) + '" data-preview-title="' + escHtml( name ) + '" style="--avatar-size:26px;">'
                               + '<img src="' + escHtml( row.contact_avatar ) + '" alt="' + escHtml( name ) + '">'
                               + '</span>';
                      } else if ( name !== '—' ) {
                          var init = name.charAt(0).toUpperCase();
                          html += '<span style="width:26px;height:26px;border-radius:50%;background:rgba(59,130,246,0.15);color:#3b82f6;display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:600;flex-shrink:0;">' + escHtml( init ) + '</span>';
                      }
                      html += '<div class="aura-tip-target" data-aura-tooltip="' + escHtml( buildTripPersonTipCard( row ) ) + '" style="line-height:1.2;"><strong>' + escHtml( name ) + '</strong>';
                      if ( row.contact_category ) {
                          html += '<br><small style="color:var(--aura-text-muted, #64748b);font-size:10px;text-transform:capitalize;">' + escHtml( row.contact_category ) + '</small>';
                      }
                      html += '</div></div>';
                      return html;
                  }
                },
                // 4. Destino: Con tooltip específico de ruta y descripción
                { data: null, title: __( 'Destino', 'aura-suite' ), responsivePriority: 10000, width: '130px',
                  render: function( row ) {
                      var label = ( row.trip_type === 'rental' ) ? ( row.purpose || '—' ) : ( row.destination || row.maint_description || '—' );
                      return '<span class="aura-tip-target" data-aura-tooltip="' + escHtml( buildTripDestinationTipCard( row ) ) + '">'
                           + escHtml( String( label ).slice( 0, 50 ) + ( String( label ).length > 50 ? '…' : '' ) )
                           + '</span>';
                  }
                },
                // 5. Salida: Fecha+hora + "(odómetro km)" + tooltip de salida
                { data: null, title: __( 'Salida', 'aura-suite' ), responsivePriority: 3, width: '130px',
                  render: function( row ) {
                      var dt = row.departure_datetime ? fmtDate( row.departure_datetime ) : '—';
                      var odometer = row.departure_odometer ? '(' + Number( row.departure_odometer ).toLocaleString() + ' km)' : '';
                      return '<div class="aura-tip-target" data-aura-tooltip="' + escHtml( buildTripDepartureTipCard( row ) ) + '" style="line-height:1.4;">'
                           + '<div>' + dt + '</div>'
                           + ( odometer ? '<small style="color:var(--aura-text-muted, #64748b);font-size:11px;">' + odometer + '</small>' : '' )
                           + '</div>';
                  }
                },
                // 6. Retorno: Idem Salida con tooltip de retorno
                { data: null, title: __( 'Retorno', 'aura-suite' ), responsivePriority: 10000, width: '130px',
                  render: function( row ) {
                      if ( !row.return_datetime ) {
                          return '<span class="aura-tip-target" data-aura-tooltip="' + escHtml( buildTripReturnTipCard( row ) ) + '">—</span>';
                      }
                      var dt = fmtDate( row.return_datetime );
                      var odometer = row.return_odometer ? '(' + Number( row.return_odometer ).toLocaleString() + ' km)' : '';
                      return '<div class="aura-tip-target" data-aura-tooltip="' + escHtml( buildTripReturnTipCard( row ) ) + '" style="line-height:1.4;">'
                           + '<div>' + dt + '</div>'
                           + ( odometer ? '<small style="color:var(--aura-text-muted, #64748b);font-size:11px;">' + odometer + '</small>' : '' )
                           + '</div>';
                  }
                },
                // 7. Km: Kilómetros con tooltip de recorrido e importes
                { data: null, title: 'KM', responsivePriority: 10000, width: '90px',
                  render: function( row ) {
                      var txt = row.km_traveled ? ( Number( row.km_traveled ).toLocaleString() + ' km' ) : '—';
                      return '<span class="aura-tip-target" data-aura-tooltip="' + escHtml( buildTripKmTipCard( row ) ) + '">' + txt + '</span>';
                  }
                },
                // 8. Estado: Badge con tooltip de trazabilidad de estado
                { data: null, title: __( 'Estado', 'aura-suite' ), responsivePriority: 2, width: '105px',
                  render: function( row ) {
                      return '<span class="aura-tip-target" data-aura-tooltip="' + escHtml( buildTripStatusTipCard( row ) ) + '">' + statusBadge( row.status ) + '</span>';
                  }
                },
                // 9. Acciones: Botones circulares contextuales
                { data: null, title: __( 'Acciones', 'aura-suite' ), orderable: false, responsivePriority: 1, width: '140px',
                  render: function( row ) {
                      var html = '<div class="aura-trips-actions" style="display:flex;gap:4px;align-items:center;">';
                      html += '<button class="btn btn-sm aura-trip-action aura-trip-detail" data-id="' + row.id + '" title="' + $( '<span>' ).text( __( 'Ver detalles', 'aura-suite' ) ).html() + '" style="padding:4px 8px;border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;">' +
                          '<span class="dashicons dashicons-visibility" style="width:16px;height:16px;"></span></button>';
                      var canAct = CFG.canEditAll || ( CFG.canEditOwn && row.created_by == CFG.currentUid );
                      var canDelete = CFG.canDeleteAll || ( CFG.canDeleteOwn && row.created_by == CFG.currentUid );
                      if ( row.status === 'active' ) {
                          if ( canAct ) {
                          html += '<button class="btn btn-sm aura-trip-action aura-trip-edit" data-id="' + row.id + '" title="' + $( '<span>' ).text( __( 'Editar', 'aura-suite' ) ).html() + '" style="padding:4px 8px;border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;">' +
                              '<span class="dashicons dashicons-edit" style="width:16px;height:16px;"></span></button>';
                          html += '<button class="btn btn-sm aura-trip-action aura-trip-checkin" data-id="' + row.id + '" title="' + $( '<span>' ).text( __( 'Registrar retorno', 'aura-suite' ) ).html() + '" style="padding:4px 8px;border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;">' +
                              '<span class="dashicons dashicons-yes-alt" style="width:16px;height:16px;"></span></button>';
                          html += '<button class="btn btn-sm aura-trip-action aura-trip-cancel" data-id="' + row.id + '" title="' + $( '<span>' ).text( __( 'Cancelar', 'aura-suite' ) ).html() + '" style="padding:4px 8px;border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;">' +
                              '<span class="dashicons dashicons-dismiss" style="width:16px;height:16px;"></span></button>';
                          }
                      }
                      if ( row.status !== 'active' && canDelete ) {
                      html += '<button class="btn btn-sm aura-trip-action aura-trip-delete" data-id="' + row.id + '" title="' + $( '<span>' ).text( __( 'Eliminar', 'aura-suite' ) ).html() + '" style="padding:4px 8px;border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;">' +
                          '<span class="dashicons dashicons-trash" style="width:16px;height:16px;"></span></button>';
                      }
                      html += '</div>';
                      return html;
                  }
                }
            ],
            paging:      true,
            pageLength:  25,
            ordering:    true,
            order:       [ [ 0, 'desc' ] ],
            searching:   true,
            responsive:  false,
            dom:         '<"aura-dt-top"li>rt<"aura-dt-bottom"p>',
            language: {
                emptyTable:   TXT.no_results || __( 'Sin resultados.', 'aura-suite' ),
                info:         __( '_TOTAL_ salidas', 'aura-suite' ),
                infoEmpty:    __( '0 salidas', 'aura-suite' ),
                infoFiltered: __( '(filtrado de _MAX_ total)', 'aura-suite' ),
                lengthMenu:   __( 'Mostrar _MENU_ por página', 'aura-suite' ),
                paginate:     { first: '«', last: '»', previous: '‹', next: '›' }
            }
        });
    }

    // ── Carga de datos ────────────────────────────────────────

    function buildFilters() {
        var params    = {};
        var vehicleId = $( '#aura-trips-filter-vehicle' ).val();
        var type      = $( '#aura-trips-filter-type' ).val();
        var status    = $( '#aura-trips-filter-status' ).val();
        var area      = $( '#aura-trips-filter-area' ).val();
        var from      = $( '#aura-trips-filter-from' ).val();
        var to        = $( '#aura-trips-filter-to' ).val();
        if ( vehicleId && vehicleId !== '0' ) { params.vehicle_id = vehicleId; }
        if ( type )   { params.type     = type; }
        if ( status ) { params.status   = status; }
        if ( area && area !== '0' ) { params.area_id = area; }
        if ( from )   { params.date_from = from; }
        if ( to )     { params.date_to   = to; }
        params.per_page = 500;
        return params;
    }

    var _focusVehCache = {};

    function syncVehicleUrlParam( vehicleId ) {
        if ( ! window.history || ! window.history.replaceState ) { return; }
        try {
            var url = new URL( window.location.href );
            if ( vehicleId && Number( vehicleId ) > 0 ) {
                url.searchParams.set( 'vehicle_id', String( vehicleId ) );
            } else {
                url.searchParams.delete( 'vehicle_id' );
            }
            window.history.replaceState( {}, '', url.toString() );
        } catch ( e ) {}
    }

    function renderVehicleFocusBanner( vehicleId, rows ) {
        var $banner = $( '#aura-trips-vehicle-focus-banner' );
        if ( ! $banner.length ) { return; }
        var vid = parseInt( vehicleId, 10 ) || 0;
        if ( ! vid ) {
            $banner.hide().empty();
            return;
        }

        var paint = function( veh ) {
            var totalTrips  = rows.length;
            var totalKm     = 0;
            var totalRental = 0;
            var totalMaint  = 0;
            var totalExp    = 0;

            $.each( rows, function( i, r ) {
                totalKm += Number( r.km_traveled || 0 );
                if ( r.trip_type === 'rental' ) {
                    totalRental += Number( r.total_amount || 0 );
                } else if ( r.trip_type === 'maintenance' ) {
                    totalMaint += Number( r.maint_actual_cost || r.maint_estimated_cost || 0 );
                }
                totalExp += Number( r.total_expenses || 0 );
            } );

            var areasHtml = $.map( veh.areas || [], function( a ) {
                return '<span class="aura-veh-view-chip" style="background:' + escHtml( safeHexColor( a.color ) ) + ';margin:0;">' + escHtml( a.name ) + '</span>';
            } ).join( ' ' );

            var thumb = veh.photo_thumb_url || veh.photo_url || '';
            var vName = $.trim( ( veh.brand || '' ) + ' ' + ( veh.model || '' ) ) + ( veh.year ? ' (' + veh.year + ')' : '' );

            var html = '<div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:14px;">'
                + '<div style="display:flex;align-items:center;gap:12px;">'
                +   ( thumb
                    ? '<img src="' + escHtml( thumb ) + '" alt="' + escHtml( veh.plate ) + '" style="width:54px;height:54px;border-radius:10px;object-fit:cover;border:1px solid var(--aura-border, #e2e8f0);">'
                    : '<div class="aura-veh-doc-icon-box" style="width:54px;height:54px;">🚗</div>' )
                +   '<div>'
                +     '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">'
                +       '<span class="aura-veh-license-plate" style="font-size:13px;padding:2px 8px;">' + escHtml( veh.plate || '—' ) + '</span>'
                +       '<strong style="font-size:16px;">' + escHtml( vName || __( 'Vehículo', 'aura-suite' ) ) + '</strong>'
                +       areasHtml
                +     '</div>'
                +     '<small style="display:block;margin-top:4px;color:var(--aura-text-muted, #64748b);">'
                +       escHtml( __( 'Odómetro actual:', 'aura-suite' ) ) + ' <strong>' + escHtml( Number( veh.mileage || 0 ).toLocaleString() ) + ' km</strong>'
                +       ( veh.next_maintenance_km ? ( ' · ' + escHtml( __( 'Próx. mantenimiento:', 'aura-suite' ) ) + ' <strong>' + escHtml( Number( veh.next_maintenance_km ).toLocaleString() ) + ' km</strong>' ) : '' )
                +     '</small>'
                +   '</div>'
                + '</div>'
                + '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">'
                +   ( CFG.canCreate ? '<button type="button" id="aura-trips-focus-new" class="btn btn-sm btn-indigo btn-shimmer" data-veh-id="' + escHtml( vid ) + '"><span class="dashicons dashicons-plus-alt2"></span> ' + escHtml( __( 'Nueva Salida de este Vehículo', 'aura-suite' ) ) + '</button>' : '' )
                +   '<button type="button" id="aura-trips-focus-show-all" class="btn btn-sm btn-secondary">' + escHtml( __( 'Ver todos los vehículos', 'aura-suite' ) ) + '</button>'
                + '</div>'
                + '</div>'
                + '<div class="aura-veh-view-kpis" style="margin:0;">'
                +   '<div class="aura-veh-view-kpi"><span>' + escHtml( __( 'Salidas filtradas', 'aura-suite' ) ) + '</span><strong>' + escHtml( totalTrips.toLocaleString() ) + '</strong></div>'
                +   '<div class="aura-veh-view-kpi"><span>' + escHtml( __( 'KM recorridos', 'aura-suite' ) ) + '</span><strong>' + escHtml( totalKm.toLocaleString() ) + ' km</strong></div>'
                +   '<div class="aura-veh-view-kpi"><span>' + escHtml( __( 'Rentas facturadas', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtCurrency( totalRental ) ) + '</strong></div>'
                +   '<div class="aura-veh-view-kpi"><span>' + escHtml( __( 'Mantenimientos / Gastos', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtCurrency( totalMaint + totalExp ) ) + '</strong></div>'
                + '</div>';

            $banner.html( html ).show();
        };

        if ( _focusVehCache[ vid ] ) {
            paint( _focusVehCache[ vid ] );
            return;
        }
        apiFetch( 'GET', 'vehicles/' + vid ).done( function( veh ) {
            if ( veh && veh.id ) {
                _focusVehCache[ vid ] = veh;
                paint( veh );
            }
        } );
    }

    function loadTrips() {
        if ( ! _table ) { return; }
        var params = buildFilters();
        var qs = Object.keys( params ).map( function( k ) {
            return encodeURIComponent( k ) + '=' + encodeURIComponent( params[ k ] );
        }).join( '&' );

        syncVehicleUrlParam( params.vehicle_id || 0 );

        apiFetch( 'GET', 'vehicles/trips' + ( qs ? '?' + qs : '' ) )
            .done( function( resp ) {
                var rows = ( resp && resp.items ) ? resp.items : [];
                _tripsData = rows;
                _table.clear();
                _table.rows.add( rows );
                _table.draw();
                renderVehicleFocusBanner( params.vehicle_id || 0, rows );
            })
            .fail( function() {
                showNotice( TXT.error || __( 'Error al cargar salidas.', 'aura-suite' ), 'error' );
            });
    }

    // ── Vehículos disponibles ─────────────────────────────────

    function updateAreaColorIndicator() {
        var $opt  = $( '#trip-area_id option:selected' );
        var color = safeHexColor( $opt.attr( 'data-color' ) || '#94a3b8' );
        $( '#trip-area-color-dot' ).css( 'background-color', color );
        $( '.aura-trips-area-select-wrap' ).css( '--aura-selected-area-color', color );
    }

    function updateVehicleTrigger( vehicleId, fallbackTrip ) {
        var $trigger = $( '#trip-vehicle-picker-trigger' );
        if ( ! $trigger.length ) { return; }

        var v = vehicleId ? _vehiclesMap[ String( vehicleId ) ] : null;
        if ( ! v && fallbackTrip && vehicleId ) {
            v = {
                id: vehicleId,
                plate: fallbackTrip.plate || '',
                brand: fallbackTrip.brand || '',
                model: fallbackTrip.model || '',
                year: fallbackTrip.year || null,
                mileage: fallbackTrip.departure_odometer || 0,
                status: 'in_use',
                photo_thumb_url: '',
                photo_url: '',
                primary_area: null
            };
        }

        if ( ! vehicleId || ! v ) {
            $trigger
                .addClass( 'is-empty' )
                .css( '--aura-area-accent', '#2271b1' )
                .html(
                    '<span class="aura-trips-vpick-trigger__thumb"><span class="dashicons dashicons-car"></span></span>' +
                    '<span class="aura-trips-vpick-trigger__body">' +
                        '<span class="aura-trips-vpick-trigger__title">' + escHtml( __( 'Seleccionar vehículo…', 'aura-suite' ) ) + '</span>' +
                        '<span class="aura-trips-vpick-trigger__meta">' + escHtml( __( 'Toca para ver tarjetas con foto, placa, km y área', 'aura-suite' ) ) + '</span>' +
                    '</span>' +
                    '<span class="aura-trips-vpick-trigger__cta">' +
                        '<span class="dashicons dashicons-grid-view"></span>' +
                        '<span>' + escHtml( __( 'Elegir', 'aura-suite' ) ) + '</span>' +
                    '</span>'
                );
            return;
        }

        var areaColor = ( v.primary_area && v.primary_area.color ) ? safeHexColor( v.primary_area.color ) : '#2271b1';
        var areaName  = ( v.primary_area && v.primary_area.name ) ? v.primary_area.name : __( 'Sin área asignada', 'aura-suite' );
        var thumbUrl  = v.photo_thumb_url || v.photo_url || '';
        var thumbHtml = thumbUrl
            ? '<img src="' + escHtml( thumbUrl ) + '" alt="' + escHtml( v.plate || '' ) + '">'
            : '<span class="dashicons dashicons-car"></span>';
        var titleText = $.trim( ( v.brand || '' ) + ' ' + ( v.model || '' ) ) + ( v.year ? ' (' + v.year + ')' : '' );
        var kmText    = Number( v.mileage || 0 ).toLocaleString() + ' km';
        var ctaLabel  = $trigger.prop( 'disabled' ) ? __( 'Bloqueado', 'aura-suite' ) : __( 'Cambiar', 'aura-suite' );

        $trigger
            .removeClass( 'is-empty' )
            .css( '--aura-area-accent', areaColor )
            .html(
                '<span class="aura-trips-vpick-trigger__thumb">' + thumbHtml + '</span>' +
                '<span class="aura-trips-vpick-trigger__body">' +
                    '<span class="aura-trips-vpick-trigger__top">' +
                        '<span class="aura-trips-vpick-plate">' + escHtml( v.plate || '—' ) + '</span>' +
                        '<span class="aura-trips-vpick-area-pill"><i class="aura-trips-vpick-dot"></i>' + escHtml( areaName ) + '</span>' +
                    '</span>' +
                    '<span class="aura-trips-vpick-trigger__title">' + escHtml( titleText || v.plate || '—' ) + '</span>' +
                    '<span class="aura-trips-vpick-trigger__meta">' +
                        '<span class="dashicons dashicons-dashboard"></span> ' + escHtml( kmText ) +
                        ( v.rate_per_km && parseFloat( v.rate_per_km ) > 0
                            ? ' · ' + escHtml( parseFloat( v.rate_per_km ).toFixed( 2 ) + '/km' )
                            : '' ) +
                    '</span>' +
                '</span>' +
                '<span class="aura-trips-vpick-trigger__cta">' +
                    '<span class="dashicons ' + ( $trigger.prop( 'disabled' ) ? 'dashicons-lock' : 'dashicons-edit' ) + '"></span>' +
                    '<span>' + escHtml( ctaLabel ) + '</span>' +
                '</span>'
            );
    }

    function renderVehiclePickerAreaChips() {
        var $chips = $( '#aura-trips-vpick-area-chips' );
        if ( ! $chips.length ) { return; }

        var areasById = {};
        var noAreaCount = 0;
        $.each( _vehiclesList, function( i, v ) {
            if ( v.primary_area && v.primary_area.id ) {
                var key = String( v.primary_area.id );
                if ( ! areasById[ key ] ) {
                    areasById[ key ] = {
                        id: key,
                        name: v.primary_area.name || '',
                        color: safeHexColor( v.primary_area.color ),
                        count: 0
                    };
                }
                areasById[ key ].count++;
            } else {
                noAreaCount++;
            }
        });

        var areaList = $.map( areasById, function( item ) { return item; } );
        areaList.sort( function( a, b ) { return a.name.localeCompare( b.name, 'es' ); } );

        var html = '<button type="button" class="aura-trips-vpick-chip' + ( _vpickAreaFilter === '' ? ' is-active' : '' ) + '" data-area-id="">' +
            escHtml( __( 'Todas', 'aura-suite' ) ) + ' <span class="aura-trips-vpick-chip__cnt">' + _vehiclesList.length + '</span></button>';

        $.each( areaList, function( i, a ) {
            var active = ( _vpickAreaFilter === a.id ) ? ' is-active' : '';
            html += '<button type="button" class="aura-trips-vpick-chip' + active + '" data-area-id="' + escHtml( a.id ) + '" style="--aura-chip-color:' + escHtml( a.color ) + ';">' +
                '<span class="aura-trips-vpick-dot" style="background:' + escHtml( a.color ) + ';"></span>' +
                escHtml( a.name ) + ' <span class="aura-trips-vpick-chip__cnt">' + a.count + '</span></button>';
        });

        if ( noAreaCount > 0 ) {
            var noneActive = ( _vpickAreaFilter === 'none' ) ? ' is-active' : '';
            html += '<button type="button" class="aura-trips-vpick-chip' + noneActive + '" data-area-id="none">' +
                '<span class="aura-trips-vpick-dot" style="background:#94a3b8;"></span>' +
                escHtml( __( 'Sin área', 'aura-suite' ) ) + ' <span class="aura-trips-vpick-chip__cnt">' + noAreaCount + '</span></button>';
        }

        $chips.html( html );
    }

    function renderVehiclePickerGrid() {
        var $grid  = $( '#aura-trips-vpick-grid' );
        var $count = $( '#aura-trips-vpick-count' );
        if ( ! $grid.length ) { return; }

        var q = String( _vpickSearchTerm || '' ).toLowerCase().trim();
        var selectedId = String( $( '#trip-vehicle_id' ).val() || '' );

        var filtered = $.grep( _vehiclesList, function( v ) {
            if ( _vpickAreaFilter === 'none' ) {
                if ( v.primary_area && v.primary_area.id ) { return false; }
            } else if ( _vpickAreaFilter !== '' ) {
                if ( ! v.primary_area || String( v.primary_area.id ) !== _vpickAreaFilter ) { return false; }
            }

            if ( q ) {
                var allAreaNames = $.map( v.areas || [], function( a ) { return a.name || ''; } ).join( ' ' );
                var haystack = [
                    v.plate || '',
                    v.brand || '',
                    v.model || '',
                    v.year || '',
                    v.color || '',
                    v.type || '',
                    v.primary_area ? v.primary_area.name : '',
                    allAreaNames
                ].join( ' ' ).toLowerCase();
                if ( haystack.indexOf( q ) === -1 ) { return false; }
            }
            return true;
        });

        if ( ! _vehiclesList.length ) {
            $count.text( __( '0 vehículos', 'aura-suite' ) );
            $grid.html(
                '<div class="aura-trips-vpick-empty">' +
                    '<span class="dashicons dashicons-car"></span>' +
                    '<p>' + escHtml( __( 'No hay vehículos disponibles para este tipo de salida.', 'aura-suite' ) ) + '</p>' +
                '</div>'
            );
            return;
        }

        $count.text( sprintf( __( '%1$d de %2$d vehículos', 'aura-suite' ), filtered.length, _vehiclesList.length ) );

        if ( ! filtered.length ) {
            $grid.html(
                '<div class="aura-trips-vpick-empty">' +
                    '<span class="dashicons dashicons-search"></span>' +
                    '<p>' + escHtml( __( 'Ningún vehículo coincide con el filtro o búsqueda.', 'aura-suite' ) ) + '</p>' +
                '</div>'
            );
            return;
        }

        var html = '';
        $.each( filtered, function( i, v ) {
            var isSelected = ( selectedId !== '' && String( v.id ) === selectedId );
            var areaColor  = ( v.primary_area && v.primary_area.color ) ? safeHexColor( v.primary_area.color ) : '#64748b';
            var areaName   = ( v.primary_area && v.primary_area.name ) ? v.primary_area.name : __( 'Sin área asignada', 'aura-suite' );
            var thumbUrl   = v.photo_thumb_url || v.photo_url || '';
            var mediaHtml  = thumbUrl
                ? '<img src="' + escHtml( thumbUrl ) + '" alt="' + escHtml( v.plate || '' ) + '" loading="lazy">'
                : '<span class="aura-trips-vpick-card__noimg"><span class="dashicons dashicons-car"></span></span>';
            var stLabel    = statusLabel( v.status );
            var stClass    = 'aura-trips-vpick-status--' + escHtml( v.status || 'available' );
            var titleText  = $.trim( ( v.brand || '' ) + ' ' + ( v.model || '' ) );
            var kmText     = Number( v.mileage || 0 ).toLocaleString() + ' km';

            html += '<button type="button" class="aura-trips-vpick-card' + ( isSelected ? ' is-selected' : '' ) + '"' +
                ' data-vehicle-id="' + escHtml( v.id ) + '"' +
                ' style="--aura-area-accent:' + escHtml( areaColor ) + ';">' +
                '<div class="aura-trips-vpick-card__accent"></div>' +
                '<div class="aura-trips-vpick-card__media">' +
                    mediaHtml +
                    '<span class="aura-trips-vpick-card__plate">' + escHtml( v.plate || '—' ) + '</span>' +
                    '<span class="aura-trips-vpick-card__status ' + stClass + '">' + escHtml( stLabel ) + '</span>' +
                    ( isSelected ? '<span class="aura-trips-vpick-card__check" aria-hidden="true"><span class="dashicons dashicons-yes"></span></span>' : '' ) +
                '</div>' +
                '<div class="aura-trips-vpick-card__body">' +
                    '<div class="aura-trips-vpick-card__title">' + escHtml( titleText || v.plate || '—' ) + '</div>' +
                    '<div class="aura-trips-vpick-card__sub">' +
                        ( v.year ? '<span>' + escHtml( v.year ) + '</span>' : '' ) +
                        ( v.color ? '<span>' + escHtml( v.color ) + '</span>' : '' ) +
                        ( ! v.year && ! v.color && v.type ? '<span>' + escHtml( v.type ) + '</span>' : '' ) +
                    '</div>' +
                    '<div class="aura-trips-vpick-card__meta">' +
                        '<span class="aura-trips-vpick-card__km"><span class="dashicons dashicons-dashboard"></span> ' + escHtml( kmText ) + '</span>' +
                        ( v.rate_per_km && parseFloat( v.rate_per_km ) > 0
                            ? '<span class="aura-trips-vpick-card__rate">' + escHtml( parseFloat( v.rate_per_km ).toFixed( 2 ) + '/km' ) + '</span>'
                            : '' ) +
                    '</div>' +
                    '<div class="aura-trips-vpick-card__area">' +
                        '<span class="aura-trips-vpick-dot"></span>' +
                        '<span class="aura-trips-vpick-card__area-name">' + escHtml( areaName ) + '</span>' +
                    '</div>' +
                '</div>' +
            '</button>';
        });

        $grid.html( html );
    }

    function openVehiclePickerModal() {
        var $trigger = $( '#trip-vehicle-picker-trigger' );
        if ( $trigger.prop( 'disabled' ) ) { return; }
        _vpickAreaFilter = '';
        _vpickSearchTerm = '';
        $( '#aura-trips-vpick-search' ).val( '' );
        $( '#aura-trips-vpick-search-clear' ).hide();
        renderVehiclePickerAreaChips();
        renderVehiclePickerGrid();
        openNestedModal( $( '#aura-trips-modal-vehicle-picker' ) );
    }

    function loadAvailableVehicles( tripType, selectedId, fallbackTrip, maintMode ) {
        var $sel   = $( '#trip-vehicle_id' );
        var prevId = selectedId ? String( selectedId ) : String( $sel.val() || '' );
        var seq    = ++_loadVehSeq;

        $sel.empty().append( '<option value="">' + ( TXT.loading || __( 'Cargando…', 'aura-suite' ) ) + '</option>' );
        $( '#trip-vehicle-info' ).hide();

        var params = [];
        if ( tripType ) { params.push( 'type=' + encodeURIComponent( tripType ) ); }
        if ( tripType === 'maintenance' && maintMode === 'historical' ) {
            params.push( 'mode=historical' );
        }
        if ( selectedId ) { params.push( 'include_id=' + encodeURIComponent( selectedId ) ); }
        var qs = params.length ? ( '?' + params.join( '&' ) ) : '';

        $( '#aura-trips-vpick-grid' ).html(
            '<div class="aura-trips-vpick-empty"><span class="spinner is-active" style="float:none;margin:0 6px 0 0;"></span>' +
            escHtml( TXT.loading || __( 'Cargando vehículos…', 'aura-suite' ) ) + '</div>'
        );

        apiFetch( 'GET', 'vehicles/available-for-trip' + qs )
            .done( function( resp ) {
                if ( seq !== _loadVehSeq ) { return; }
                $sel.empty().append( '<option value="">' + $( '<span>' ).text( __( '— Seleccionar —', 'aura-suite' ) ).html() + '</option>' );
                var vehicles = resp.items || [];
                _vehiclesMap  = {};
                _vehiclesList = vehicles;

                $.each( vehicles, function( i, v ) {
                    _vehiclesMap[ String( v.id ) ] = v;
                    var text = v.plate + ' — ' + ( v.brand || '' ) + ' ' + ( v.model || '' );
                    var opt  = $( '<option>' ).val( v.id ).text( text );
                    if ( prevId && String( v.id ) === prevId ) { opt.prop( 'selected', true ); }
                    $sel.append( opt );
                });

                if ( prevId && ! _vehiclesMap[ prevId ] && fallbackTrip ) {
                    var optFallback = $( '<option>' ).val( prevId ).text( ( fallbackTrip.plate || '' ) + ' — ' + ( fallbackTrip.brand || '' ) + ' ' + ( fallbackTrip.model || '' ) );
                    optFallback.prop( 'selected', true );
                    $sel.append( optFallback );
                }

                renderVehiclePickerAreaChips();
                renderVehiclePickerGrid();

                var activeId = String( $sel.val() || '' );
                if ( activeId ) {
                    showVehicleInfo( activeId, true, fallbackTrip );
                } else {
                    updateVehicleTrigger( '', null );
                    if ( ! $( '#aura-trips-form-id' ).val() ) {
                        $( '#trip-departure_odometer' ).val( '0' );
                        $( '#trip-odometer-hint' ).text( __( 'Se completará automáticamente con el último kilometraje registrado.', 'aura-suite' ) );
                    }
                }
            })
            .fail( function() {
                if ( seq !== _loadVehSeq ) { return; }
                _vehiclesList = [];
                $sel.empty().append( '<option value="">' + $( '<span>' ).text( __( 'Error al cargar', 'aura-suite' ) ).html() + '</option>' );
                $( '#aura-trips-vpick-grid' ).html(
                    '<div class="aura-trips-vpick-empty"><span class="dashicons dashicons-warning"></span><p>' +
                    escHtml( __( 'Error al cargar vehículos disponibles.', 'aura-suite' ) ) + '</p></div>'
                );
                if ( fallbackTrip && selectedId ) {
                    updateVehicleTrigger( selectedId, fallbackTrip );
                }
            });
    }

    function showVehicleInfo( vehicleId, preserveOdometer, fallbackTrip ) {
        var $panel = $( '#trip-vehicle-info' );
        var v      = _vehiclesMap[ String( vehicleId ) ];
        var isEdit = !! $( '#aura-trips-form-id' ).val();

        updateVehicleTrigger( vehicleId, fallbackTrip );

        if ( ! vehicleId || ! v ) {
            _selectedVehicleMileage = 0;
            $panel.hide();
            if ( ! isEdit ) {
                $( '#trip-odometer-hint' ).text( __( 'Se completará automáticamente con el último kilometraje registrado.', 'aura-suite' ) );
            }
            evaluateMaintenanceOdometerGap();
            return;
        }

        // El selector visual ya muestra placa, foto, km y área principal.
        $panel.hide();

        var lastMileage = ( v.mileage !== null && v.mileage !== undefined && v.mileage !== '' )
            ? parseInt( v.mileage, 10 ) : 0;
        _selectedVehicleMileage = lastMileage;

        $( '#trip-odometer-hint' ).text(
            sprintf( __( 'Último kilometraje registrado: %s km', 'aura-suite' ), Number( lastMileage || 0 ).toLocaleString() )
        );

        if ( ! preserveOdometer && ! isEdit ) {
            $( '#trip-departure_odometer' ).val( lastMileage );
        }
        evaluateMaintenanceOdometerGap();

        if ( ! isEdit && $( '#trip-trip_type' ).val() === 'rental' ) {
            var newRate = ( v.rate_per_km && parseFloat( v.rate_per_km ) > 0 )
                ? parseFloat( v.rate_per_km ).toFixed( 2 )
                : '';
            var currentRateVal   = $.trim( $( '#trip-rate_per_km' ).val() );
            var isUnmodifiedRate = ( currentRateVal === '' || currentRateVal === '0' || currentRateVal === '0.00' || ( _autoFilledRate !== null && currentRateVal === _autoFilledRate ) );
            if ( newRate && isUnmodifiedRate ) {
                $( '#trip-rate_per_km' ).val( newRate );
                _autoFilledRate = newRate;
            }
        }
    }

    // ── Usuarios dropdown y Explorador de Usuarios / Terceros ──

    function ensureAssignedUserOption( userId, label ) {
        var uid = String( userId || '' );
        var $sel = $( '#trip-assigned_to' );
        if ( ! $sel.length || ! uid || uid === '0' ) { return; }
        if ( ! $sel.find( 'option[value="' + uid + '"]' ).length ) {
            $sel.append( $( '<option>' ).val( uid ).text( label || ( '#' + uid ) ) );
        }
    }

    function loadUsersDropdown() {
        var $sel = $( '#trip-assigned_to' );
        if ( ! $sel.length ) { return; }
        var preservedVal  = String( $sel.val() || '0' );
        var preservedText = preservedVal !== '0' ? $sel.find( 'option:selected' ).text() : '';
        apiFetch( 'GET', 'vehicles/users-dropdown' )
            .done( function( resp ) {
                $sel.find( 'option:not(:first)' ).remove();
                var users = resp.items || [];
                $.each( users, function( i, u ) {
                    $sel.append( $( '<option>' ).val( u.id ).text( u.name ) );
                });
                if ( preservedVal && preservedVal !== '0' ) {
                    ensureAssignedUserOption( preservedVal, preservedText );
                    $sel.val( preservedVal );
                }
            });
    }

    function applyUserExplorerSelection( item ) {
        if ( ! item ) { return; }
        var displayName = item.commercial_name || item.name || item.display_name || '';
        var isUser = !!( item.is_wp_user || item.party_type === 'user' || item.user_id );
        var uid = isUser ? String( item.user_id || item.id || '' ) : '';

        if ( uid && uid !== '0' ) {
            ensureAssignedUserOption( uid, displayName );
            $( '#trip-assigned_to' ).val( uid ).trigger( 'change' );
        }

        if ( displayName ) {
            var $resp = $( '#trip-responsible_name' );
            var curResp = $.trim( $resp.val() );
            if ( curResp === '' || ( _autoFilledRespName !== null && curResp === _autoFilledRespName ) ) {
                $resp.val( displayName ).trigger( 'change' );
                _autoFilledRespName = displayName;
            }
        }

        if ( window.AuraUI && typeof window.AuraUI.showToast === 'function' && displayName ) {
            window.AuraUI.showToast( sprintf( __( 'Usuario asignado: %s', 'aura-suite' ), displayName ), 'success' );
        }
    }

    function applyClientExplorerSelection( item ) {
        if ( ! item ) { return; }
        var name = item.commercial_name || item.name || item.display_name || '';
        if ( name ) { $( '#trip-client_name' ).val( name ).trigger( 'change' ); }
        if ( item.phone ) { $( '#trip-client_phone' ).val( item.phone ).trigger( 'change' ); }
        if ( item.email ) { $( '#trip-client_email' ).val( item.email ).trigger( 'change' ); }
        if ( item.document_id ) { $( '#trip-client_document' ).val( item.document_id ).trigger( 'change' ); }
    }

    function applyProviderExplorerSelection( item ) {
        if ( ! item ) { return; }
        var name = item.commercial_name || item.name || item.display_name || '';
        if ( name ) { $( '#trip-maint_provider' ).val( name ).trigger( 'change' ); }
        var contactVal = item.phone || item.email || '';
        if ( contactVal ) { $( '#trip-maint_contact' ).val( contactVal ).trigger( 'change' ); }
    }

    // ── Catálogos de destino / propósito ─────────────────────

    function fillCatalogSelect( selector, items, placeholder, selectedValue ) {
        var $sel = $( selector );
        if ( ! $sel.length ) { return; }

        $sel.empty().append( $( '<option>' ).val( '' ).text( placeholder ) );

        $.each( items || [], function( i, item ) {
            if ( ! item || ! item.name ) { return; }
            $sel.append( $( '<option>' ).val( item.name ).text( item.name ) );
        } );

        if ( selectedValue ) {
            $sel.val( selectedValue );
        }
    }

    function renderTripCatalogs( selectedValues ) {
        selectedValues = selectedValues || {};
        fillCatalogSelect(
            '#trip-destination',
            _tripCatalogs.destination,
            __( '— Seleccionar destino —', 'aura-suite' ),
            selectedValues.destination || ''
        );
        fillCatalogSelect(
            '#trip-purpose',
            _tripCatalogs.purpose,
            __( '— Seleccionar propósito —', 'aura-suite' ),
            selectedValues.purpose || ''
        );
    }

    function loadTripCatalogs( selectedValues ) {
        var areaId = parseInt( $( '#trip-area_id' ).val(), 10 ) || 0;
        var path = 'vehicles/catalogs';
        var query = [ 'include_inactive=0', 'include_global=1' ];

        if ( areaId > 0 ) {
            query.push( 'area_id=' + areaId );
        }

        apiFetch( 'GET', path + '?' + query.join( '&' ) )
            .done( function( resp ) {
                var grouped = resp && resp.grouped ? resp.grouped : {};
                _tripCatalogs.destination = grouped.destination || [];
                _tripCatalogs.purpose     = grouped.purpose || [];
                renderTripCatalogs( selectedValues );
            } )
            .fail( function() {
                _tripCatalogs.destination = [];
                _tripCatalogs.purpose     = [];
                renderTripCatalogs( selectedValues );
            } );
    }

    function updateFuelGauge( value, prefix, allowEmpty ) {
        var isEmpty = allowEmpty && ( value === '' || value === null || value === undefined );
        prefix = prefix || 'trip';

        if ( isEmpty ) {
            $( '#' + prefix + '-fuel-gauge' ).attr( 'data-empty', '1' ).attr( 'data-value', 0 );
            $( '#' + prefix + '-fuel-gauge-fill' ).css( 'width', '0%' );
            $( '#' + prefix + '-fuel-gauge-state' ).text( '—' );
            return;
        }

        var rounded = normalizeFuelLevel( value );

        $( '#' + prefix + '-fuel-gauge' ).removeAttr( 'data-empty' ).attr( 'data-value', rounded );
        $( '#' + prefix + '-fuel-gauge-fill' ).css( 'width', rounded + '%' );
        $( '#' + prefix + '-fuel-gauge-state' ).text( fuelLevelLabel( rounded ) );
    }

    // ── Modal: Nueva salida ───────────────────────────────────

    function resetFormModal() {
        _autoFilledRate     = null;
        _autoFilledRespName = null;
        _vehiclesList   = [];
        _vehiclesMap    = {};
        $( '#aura-trips-form-id' ).val( '' );
        $( '#trip-vehicle_id' ).empty().append( '<option value="">' + $( '<span>' ).text( __( '— Seleccionar —', 'aura-suite' ) ).html() + '</option>' );
        $( '#trip-vehicle_id' ).prop( 'disabled', false );
        $( '#trip-vehicle-picker-trigger' ).prop( 'disabled', false ).removeClass( 'is-disabled' );
        updateVehicleTrigger( '', null );
        $( '#trip-vehicle-info' ).hide();
        $( '#trip-trip_type' ).val( '' );
        $( '.aura-trips-type-card' ).css( 'pointer-events', '' ).removeAttr( 'aria-disabled' );
        $( '#trip-area_id' ).val( '0' );
        updateAreaColorIndicator();
        $( '#trip-departure_datetime' ).val( getNow() );
        _selectedVehicleMileage = 0;
        $( '#trip-departure_odometer' ).val( '0' );
        $( '#trip-odometer-hint' ).text( __( 'Se completará automáticamente con el último kilometraje registrado.', 'aura-suite' ) );
        $( '#trip-odometer-gap-box' ).hide();
        var defaultGapMode = ( CFG.maintGapDefaultMode === 'auto_prior_trip' ) ? 'auto_prior_trip' : 'direct_adjust';
        $( 'input[name="odometer_gap_mode"][value="' + defaultGapMode + '"]' ).prop( 'checked', true );
        $( '#trip-odometer_gap_label' ).val( CFG.maintGapDefaultLabel || '' );
        $( '#trip-gap-label-wrap' ).toggle( defaultGapMode === 'auto_prior_trip' );
        $( '#trip-departure_fuel' ).val( '100' );
        updateFuelGauge( 100 );
        $( '#trip-client_name, #trip-client_phone, #trip-client_email, #trip-client_document' ).val( '' );
        $( '#trip-rate_per_km' ).val( '0.00' );
        $( '#trip-responsible_name' ).val( '' );
        $( '#trip-assigned_to' ).val( '0' );
        $( '#trip-trip_description' ).val( '' );
        $( 'input[name="maint_record_mode"][value="active"]' ).prop( 'checked', true );
        $( '.aura-trips-maint-mode-pill' ).removeClass( 'is-active' ).filter( ':has(input[value="active"])' ).addClass( 'is-active' );
        $( '#trip-maint-historical-fields' ).hide();
        $( '#trip-return_datetime, #trip-return_odometer, #trip-next_service_interval_km, #trip-maint_completion_notes' ).val( '' );
        $( '#trip-maint_actual_cost' ).val( '0.00' );
        $( '#trip-maint_subtype' ).val( 'preventive' );
        $( '#trip-maint_priority' ).val( 'medium' );
        $( '#trip-maint_description, #trip-maint_provider, #trip-maint_contact' ).val( '' );
        $( '#trip-maint_estimated_cost' ).val( '0.00' );
        $( '#trip-contact_id' ).val( '' );
        if ( window.AuraContactSelector ) {
            window.AuraContactSelector.clear( '#trip-client-contact-selector' );
            window.AuraContactSelector.clear( '#trip-responsible-contact-selector' );
            window.AuraContactSelector.clear( '#trip-provider-contact-selector' );
        }
        $( '.aura-trips-type-section' ).hide();
        $( '.aura-trips-type-card' ).removeClass( 'is-active' );
        $( '.aura-veh-form-col.has-error' ).removeClass( 'has-error' );
        $( '#aura-trips-form-error' ).hide().text( '' );
        $( '#aura-trips-form-title' ).text( __( 'Nueva Salida', 'aura-suite' ) );
        $( '#aura-trips-form-submit' ).text( __( 'Registrar Salida', 'aura-suite' ) ).prop( 'disabled', false );
        $( '#trip-doc-file' ).val( '' );
        $( '#trip-doc-title, #trip-doc-filename' ).val( '' ).text( '' );
        renderTripCatalogs();
    }

    function uploadTripAttachment( vehicleId, tripId, fileObj, meta ) {
        if ( ! vehicleId || ! fileObj ) {
            return $.Deferred().resolve().promise();
        }
        var fd = new FormData();
        fd.append( 'file', fileObj );
        fd.append( 'trip_id', String( tripId || 0 ) );
        fd.append( 'category', ( meta && meta.category ) ? meta.category : 'other' );
        fd.append( 'title', ( meta && meta.title ) ? meta.title : fileObj.name.replace( /\.[^/.]+$/, '' ) );
        if ( meta && meta.document_date ) { fd.append( 'document_date', meta.document_date ); }
        if ( meta && meta.provider_name ) { fd.append( 'provider_name', meta.provider_name ); }
        if ( meta && meta.amount !== undefined && meta.amount !== '' ) { fd.append( 'amount', String( meta.amount ) ); }

        return $.ajax( {
            url         : CFG.apiBase + 'vehicles/' + vehicleId + '/documents',
            method      : 'POST',
            headers     : { 'X-WP-Nonce': CFG.nonce },
            data        : fd,
            processData : false,
            contentType : false,
        } );
    }

    function showTypeSection( type ) {
        $( '.aura-trips-type-section' ).hide();
        if ( type === 'rental' ) {
            $( '#trip-section-rental' ).show();
        } else if ( type === 'errand' ) {
            $( '#trip-section-errand-title' ).text( __( 'Datos del encargo', 'aura-suite' ) );
            $( '#trip-section-errand-icon' ).attr( 'class', 'dashicons dashicons-clipboard' );
            $( '#trip-section-errand' ).show();
        } else if ( type === 'other' ) {
            $( '#trip-section-errand-title' ).text( __( 'Datos de la salida', 'aura-suite' ) );
            $( '#trip-section-errand-icon' ).attr( 'class', 'dashicons dashicons-marker' );
            $( '#trip-section-errand' ).show();
        } else if ( type === 'maintenance' ) {
            $( '#trip-section-maintenance' ).show();
        }
    }

    function openFormModal() {
        resetFormModal();
        loadAvailableVehicles( '' );
        loadUsersDropdown();
        loadTripCatalogs();
        openModal( $( '#aura-trips-modal-form' ) );
    }

    function openEditModal( tripId ) {
        var $modal = $( '#aura-trips-modal-form' );
        resetFormModal();
        loadUsersDropdown();
        openModal( $modal, { async: true, type: 'default' } );

        apiFetch( 'GET', 'vehicles/trips/' + tripId )
            .done( function( resp ) {
                var trip = resp.trip || resp;

                $( '#aura-trips-form-id' ).val( trip.id );
                $( '#aura-trips-form-title' ).text( sprintf( __( 'Editar Salida #%s', 'aura-suite' ), trip.id ) );
                $( '#aura-trips-form-submit' ).text( __( 'Guardar cambios', 'aura-suite' ) ).prop( 'disabled', false );

                loadAvailableVehicles( trip.trip_type, trip.vehicle_id, trip );
                $( '#trip-vehicle_id' ).prop( 'disabled', true );
                $( '#trip-vehicle-picker-trigger' ).prop( 'disabled', true ).addClass( 'is-disabled' );
                updateVehicleTrigger( trip.vehicle_id, trip );

                $( '#trip-trip_type' ).val( trip.trip_type ).trigger( 'change' );
                $( '.aura-trips-type-card' ).removeClass( 'is-active' );
                $( '.aura-trips-type-card[data-type="' + trip.trip_type + '"]' ).addClass( 'is-active' );
                $( '.aura-trips-type-card' ).css( 'pointer-events', 'none' ).attr( 'aria-disabled', 'true' );

                $( '#trip-area_id' ).val( String( trip.area_id || 0 ) );
                updateAreaColorIndicator();
                loadTripCatalogs( {
                    destination: trip.destination || '',
                    purpose: trip.purpose || ''
                } );

                $( '#trip-departure_datetime' ).val( ( trip.departure_datetime || '' ).replace( ' ', 'T' ).slice( 0, 16 ) );
                $( '#trip-departure_odometer' ).val( trip.departure_odometer || 0 );
                $( '#trip-departure_fuel' ).val( normalizeFuelLevel( trip.departure_fuel || 0 ) );
                updateFuelGauge( $( '#trip-departure_fuel' ).val(), 'trip' );

                $( '#trip-contact_id' ).val( trip.contact_id || '' );
                if ( window.AuraContactSelector && trip.contact_id ) {
                    var cData = {
                        id: trip.contact_id,
                        name: trip.contact_master_name || trip.client_name || trip.responsible_name || trip.maint_provider || '',
                        avatar: trip.contact_avatar || '',
                        category_label: trip.contact_category || '',
                        category_color: '#3b82f6',
                        category_bg: '#eff6ff'
                    };
                    if ( trip.trip_type === 'rental' ) {
                        window.AuraContactSelector.setContact( '#trip-client-contact-selector', cData );
                    } else if ( trip.trip_type === 'errand' || trip.trip_type === 'other' ) {
                        window.AuraContactSelector.setContact( '#trip-responsible-contact-selector', cData );
                    } else if ( trip.trip_type === 'maintenance' ) {
                        window.AuraContactSelector.setContact( '#trip-provider-contact-selector', cData );
                    }
                }

                $( '#trip-client_name' ).val( trip.client_name || '' );
                $( '#trip-client_phone' ).val( trip.client_phone || '' );
                $( '#trip-client_email' ).val( trip.client_email || '' );
                $( '#trip-client_document' ).val( trip.client_document || '' );
                $( '#trip-rate_per_km' ).val( trip.rate_per_km || '0.00' );

                $( '#trip-responsible_name' ).val( trip.responsible_name || '' );
                if ( trip.assigned_to && String( trip.assigned_to ) !== '0' ) {
                    ensureAssignedUserOption( trip.assigned_to, trip.assigned_to_name || trip.responsible_name || ( '#' + trip.assigned_to ) );
                }
                $( '#trip-assigned_to' ).val( String( trip.assigned_to || 0 ) );
                $( '#trip-trip_description' ).val( trip.trip_description || '' );

                $( '#trip-maint_subtype' ).val( trip.maint_subtype || 'preventive' );
                $( '#trip-maint_priority' ).val( trip.maint_priority || 'medium' );
                $( '#trip-maint_description' ).val( trip.maint_description || '' );
                $( '#trip-maint_provider' ).val( trip.maint_provider || '' );
                $( '#trip-maint_contact' ).val( trip.maint_contact || '' );
                $( '#trip-maint_estimated_cost' ).val( trip.maint_estimated_cost || '0.00' );

                if ( window.AuraUI && typeof window.AuraUI.hideModalSkeleton === 'function' ) {
                    window.AuraUI.hideModalSkeleton( $modal[0] );
                }
            } )
            .fail( function( xhr ) {
                if ( window.AuraUI && typeof window.AuraUI.hideModalSkeleton === 'function' ) {
                    window.AuraUI.hideModalSkeleton( $modal[0] );
                }
                closeAllModals();
                var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : ( TXT.error || __( 'Error.', 'aura-suite' ) );
                showNotice( msg, 'error' );
            } );
    }

    $( document ).on( 'change', '#trip-area_id', function() {
        updateAreaColorIndicator();
        loadTripCatalogs( {
            destination: $( '#trip-destination' ).val(),
            purpose: $( '#trip-purpose' ).val()
        } );
    } );

    $( document ).on( 'click', '#trip-vehicle-picker-trigger', function() {
        openVehiclePickerModal();
    } );

    $( document ).on( 'click', '.aura-veh-trigger-user-explorer', function( e ) {
        e.preventDefault();
        e.stopPropagation();
        if ( typeof window.AuraThirdPartySelector === 'undefined' ) {
            showNotice( __( 'El explorador de usuarios no está disponible en esta página.', 'aura-suite' ), 'error' );
            return;
        }
        window.AuraThirdPartySelector.openExplorer( {
            defaultTab:    'employee',
            allowUsers:    true,
            modalTitle:    __( 'Explorar Usuarios y Conductores', 'aura-suite' ),
            modalSubtitle: __( 'Filtra por rol o área y selecciona el usuario asignado a la salida.', 'aura-suite' ),
            onSelect:      applyUserExplorerSelection
        } );
    } );

    $( document ).on( 'click', '.aura-veh-trigger-tp-explorer', function( e ) {
        e.preventDefault();
        e.stopPropagation();
        if ( typeof window.AuraThirdPartySelector === 'undefined' ) {
            showNotice( __( 'El explorador de terceros no está disponible en esta página.', 'aura-suite' ), 'error' );
            return;
        }
        window.AuraThirdPartySelector.openExplorer( {
            defaultTab:    'all',
            allowUsers:    true,
            modalTitle:    __( 'Explorar Clientes y Terceros', 'aura-suite' ),
            modalSubtitle: __( 'Selecciona una empresa, persona o usuario del directorio para completar los datos de renta.', 'aura-suite' ),
            onSelect:      applyClientExplorerSelection
        } );
    } );

    $( document ).on( 'click', '.aura-veh-trigger-provider-explorer', function( e ) {
        e.preventDefault();
        e.stopPropagation();
        if ( typeof window.AuraThirdPartySelector === 'undefined' ) {
            showNotice( __( 'El explorador de terceros no está disponible en esta página.', 'aura-suite' ), 'error' );
            return;
        }
        window.AuraThirdPartySelector.openExplorer( {
            defaultTab:    'all',
            allowUsers:    false,
            modalTitle:    __( 'Explorar Talleres y Proveedores', 'aura-suite' ),
            modalSubtitle: __( 'Selecciona un proveedor del directorio para completar los datos del mantenimiento.', 'aura-suite' ),
            onSelect:      applyProviderExplorerSelection
        } );
    } );

    $( document ).on( 'click', '.aura-trips-vpick-card', function() {
        var vid = String( $( this ).attr( 'data-vehicle-id' ) || '' );
        if ( ! vid ) { return; }
        $( '#trip-vehicle_id' ).val( vid ).trigger( 'change' );
        closeNestedModal( $( '#aura-trips-modal-vehicle-picker' ) );
        setTimeout( function() {
            $( '#trip-vehicle-picker-trigger' ).trigger( 'focus' );
        }, 120 );
    } );

    $( document ).on( 'click', '.aura-trips-vpick-chip', function() {
        _vpickAreaFilter = String( $( this ).attr( 'data-area-id' ) || '' );
        $( '.aura-trips-vpick-chip' ).removeClass( 'is-active' );
        $( this ).addClass( 'is-active' );
        renderVehiclePickerGrid();
    } );

    $( document ).on( 'input search', '#aura-trips-vpick-search', function() {
        _vpickSearchTerm = $( this ).val() || '';
        $( '#aura-trips-vpick-search-clear' ).toggle( _vpickSearchTerm.length > 0 );
        renderVehiclePickerGrid();
    } );

    $( document ).on( 'click', '#aura-trips-vpick-search-clear', function() {
        _vpickSearchTerm = '';
        $( '#aura-trips-vpick-search' ).val( '' ).trigger( 'focus' );
        $( this ).hide();
        renderVehiclePickerGrid();
    } );

    $( document ).on( 'click', '.aura-trips-type-card', function() {
        var type = $( this ).data( 'type' );
        $( '.aura-trips-type-card' ).removeClass( 'is-active' );
        $( this ).addClass( 'is-active' );
        $( '#trip-trip_type' ).val( type ).trigger( 'change' );
    } );

    function evaluateMaintenanceOdometerGap() {
        var $box     = $( '#trip-odometer-gap-box' );
        if ( ! $box.length ) { return; }

        var isEdit   = !! $( '#aura-trips-form-id' ).val();
        var type     = $( '#trip-trip_type' ).val();
        var vid      = $( '#trip-vehicle_id' ).val();
        var depOdo   = parseInt( $( '#trip-departure_odometer' ).val(), 10 ) || 0;
        var showGap  = ( ! isEdit && type === 'maintenance' && !! vid && depOdo > _selectedVehicleMileage );

        if ( ! showGap ) {
            $box.hide();
            return;
        }

        var delta = depOdo - _selectedVehicleMileage;
        $( '#trip-gap-summary' ).text(
            sprintf(
                __( 'El odómetro ingresado (%1$s km) supera en +%2$s km al último registro del vehículo (%3$s km) sin salidas intermedias capturadas.', 'aura-suite' ),
                Number( depOdo ).toLocaleString(),
                Number( delta ).toLocaleString(),
                Number( _selectedVehicleMileage ).toLocaleString()
            )
        );
        $box.show();

        var gapMode = $( 'input[name="odometer_gap_mode"]:checked' ).val() || 'direct_adjust';
        $( '#trip-gap-label-wrap' ).toggle( gapMode === 'auto_prior_trip' );
    }

    function updateMaintSubmitLabel() {
        if ( $( '#aura-trips-form-id' ).val() ) { return; }
        var type = $( '#trip-trip_type' ).val();
        if ( type === 'maintenance' ) {
            var mode = $( 'input[name="maint_record_mode"]:checked' ).val() || 'active';
            $( '#aura-trips-form-submit' ).text(
                mode === 'historical'
                    ? __( 'Guardar Antecedente de Mantenimiento', 'aura-suite' )
                    : __( 'Registrar Mantenimiento', 'aura-suite' )
            );
        }
    }

    $( document ).on( 'change', '#trip-trip_type', function() {
        var type  = $( this ).val();
        var btnMap = {
            rental:      __( 'Registrar Renta', 'aura-suite' ),
            errand:      __( 'Registrar Encargo', 'aura-suite' ),
            maintenance: __( 'Registrar Mantenimiento', 'aura-suite' ),
            other:       __( 'Registrar Salida', 'aura-suite' )
        };
        showTypeSection( type );
        $( '#aura-trips-form-submit' ).text( btnMap[ type ] || __( 'Registrar Salida', 'aura-suite' ) );
        updateMaintSubmitLabel();
        if ( type && ! $( '#aura-trips-form-id' ).val() ) {
            var maintMode = ( type === 'maintenance' ) ? ( $( 'input[name="maint_record_mode"]:checked' ).val() || 'active' ) : '';
            loadAvailableVehicles( type, $( '#trip-vehicle_id' ).val(), null, maintMode );
        }
        if ( type === 'rental' && ! $( '#aura-trips-form-id' ).val() ) {
            var currentVid = $( '#trip-vehicle_id' ).val();
            if ( currentVid && _vehiclesMap[ String( currentVid ) ] ) {
                showVehicleInfo( currentVid, true );
            }
        }
        evaluateMaintenanceOdometerGap();
    } );

    $( document ).on( 'change input', '#trip-departure_odometer', function() {
        evaluateMaintenanceOdometerGap();
    } );

    $( document ).on( 'change', 'input[name="odometer_gap_mode"]', function() {
        $( '#trip-gap-label-wrap' ).toggle( $( this ).val() === 'auto_prior_trip' );
    } );

    $( document ).on( 'change', 'input[name="maint_record_mode"]', function() {
        var mode = $( this ).val() || 'active';
        $( '.aura-trips-maint-mode-pill' ).removeClass( 'is-active' );
        $( this ).closest( '.aura-trips-maint-mode-pill' ).addClass( 'is-active' );
        $( '#trip-maint-historical-fields' ).toggle( mode === 'historical' );
        if ( mode === 'historical' ) {
            if ( ! $( '#trip-return_datetime' ).val() ) {
                $( '#trip-return_datetime' ).val( $( '#trip-departure_datetime' ).val() || getNow() );
            }
            if ( ! $( '#trip-return_odometer' ).val() ) {
                $( '#trip-return_odometer' ).val( $( '#trip-departure_odometer' ).val() || '0' );
            }
        }
        updateMaintSubmitLabel();
        if ( ! $( '#aura-trips-form-id' ).val() && $( '#trip-trip_type' ).val() === 'maintenance' ) {
            loadAvailableVehicles( 'maintenance', $( '#trip-vehicle_id' ).val(), null, mode );
        }
    } );

    $( document ).on( 'change', '#trip-vehicle_id', function() {
        showVehicleInfo( $( this ).val(), false );
        $( this ).closest( '.aura-veh-form-col' ).removeClass( 'has-error' );
    } );

    $( document ).on( 'change', '#trip-departure_fuel', function() {
        updateFuelGauge( $( this ).val(), 'trip' );
        $( this ).closest( '.aura-veh-form-col' ).removeClass( 'has-error' );
    } );

    $( document ).on( 'change', '#checkin-return_fuel', function() {
        updateFuelGauge( $( this ).val(), 'checkin', true );
        $( this ).closest( '.aura-veh-form-col' ).removeClass( 'has-error' );
    } );

    $( document ).on( 'change input', '#aura-trips-modal-form input, #aura-trips-modal-form select, #aura-trips-modal-form textarea', function() {
        $( this ).closest( '.aura-veh-form-col' ).removeClass( 'has-error' );
        if ( ! $( '#aura-trips-modal-form .aura-veh-form-col.has-error' ).length ) {
            $( '#aura-trips-form-error' ).hide();
        }
    } );

    $( document ).on( 'aura:contact-selected', '#trip-client-contact-selector, #trip-responsible-contact-selector, #trip-provider-contact-selector', function( e, contact ) {
        if ( contact && contact.id ) {
            $( '#trip-contact_id' ).val( contact.id );
        }
    } );

    $( document ).on( 'aura:contact-cleared', '#trip-client-contact-selector, #trip-responsible-contact-selector, #trip-provider-contact-selector', function() {
        $( '#trip-contact_id' ).val( '' );
    } );

    function collectFormData() {
        var type = $( '#trip-trip_type' ).val();
        var contactId = parseInt( $( '#trip-contact_id' ).val(), 10 ) || 0;
        if ( ! contactId ) {
            if ( type === 'rental' ) {
                contactId = parseInt( $( '#trip-client-contact-selector-val' ).val(), 10 ) || 0;
            } else if ( type === 'errand' || type === 'other' ) {
                contactId = parseInt( $( '#trip-responsible-contact-selector-val' ).val(), 10 ) || 0;
            } else if ( type === 'maintenance' ) {
                contactId = parseInt( $( '#trip-provider-contact-selector-val' ).val(), 10 ) || 0;
            }
        }
        var data = {
            vehicle_id:          parseInt( $( '#trip-vehicle_id' ).val(), 10 )     || 0,
            contact_id:          contactId,
            trip_type:           type,
            area_id:             parseInt( $( '#trip-area_id' ).val(), 10 )        || 0,
            departure_datetime:  $( '#trip-departure_datetime' ).val(),
            departure_odometer:  parseInt( $( '#trip-departure_odometer' ).val(), 10 ) || 0,
            departure_fuel:      parseInt( $( '#trip-departure_fuel' ).val(), 10 ) || 0
        };
        if ( type === 'rental' ) {
            data.client_name       = $( '#trip-client_name' ).val().trim();
            data.client_phone      = $( '#trip-client_phone' ).val().trim();
            data.client_email      = $( '#trip-client_email' ).val().trim();
            data.client_document   = $( '#trip-client_document' ).val().trim();
            data.rate_per_km       = parseFloat( $( '#trip-rate_per_km' ).val() ) || 0;
        } else if ( type === 'errand' || type === 'other' ) {
            data.responsible_name  = $( '#trip-responsible_name' ).val().trim();
            data.assigned_to       = parseInt( $( '#trip-assigned_to' ).val(), 10 ) || 0;
            data.destination       = $( '#trip-destination' ).val().trim();
            data.purpose           = $( '#trip-purpose' ).val().trim();
            data.trip_description  = $( '#trip-trip_description' ).val().trim();
        } else if ( type === 'maintenance' ) {
            data.maint_subtype          = $( '#trip-maint_subtype' ).val();
            data.maint_priority         = $( '#trip-maint_priority' ).val();
            data.maint_description      = $( '#trip-maint_description' ).val().trim();
            data.maint_provider         = $( '#trip-maint_provider' ).val().trim();
            data.maint_contact          = $( '#trip-maint_contact' ).val().trim();
            data.maint_estimated_cost   = parseFloat( $( '#trip-maint_estimated_cost' ).val() ) || 0;
            data.maint_record_mode      = $( 'input[name="maint_record_mode"]:checked' ).val() || 'active';

            if ( $( '#trip-odometer-gap-box' ).is( ':visible' ) ) {
                data.odometer_gap_mode  = $( 'input[name="odometer_gap_mode"]:checked' ).val() || ( CFG.maintGapDefaultMode || 'direct_adjust' );
                data.odometer_gap_label = $( '#trip-odometer_gap_label' ).val().trim();
            }

            if ( data.maint_record_mode === 'historical' ) {
                data.return_datetime          = $( '#trip-return_datetime' ).val() || data.departure_datetime;
                var rawRetOdo                 = $( '#trip-return_odometer' ).val();
                data.return_odometer          = ( rawRetOdo !== '' && rawRetOdo !== null ) ? ( parseInt( rawRetOdo, 10 ) || 0 ) : data.departure_odometer;
                data.maint_actual_cost        = parseFloat( $( '#trip-maint_actual_cost' ).val() ) || 0;
                data.next_service_interval_km = parseInt( $( '#trip-next_service_interval_km' ).val(), 10 ) || 0;
                data.maint_completion_notes   = $( '#trip-maint_completion_notes' ).val().trim();
            }
        }
        return data;
    }

    $( document ).on( 'click', '#aura-trips-form-submit', function() {
        var $btn    = $( this );
        var $err    = $( '#aura-trips-form-error' );
        var data    = collectFormData();
        var editId  = parseInt( $( '#aura-trips-form-id' ).val(), 10 ) || 0;
        $err.hide().text( '' );

        if ( ! data.vehicle_id ) {
            $( '#trip-vehicle_id' ).closest( '.aura-veh-form-col' ).addClass( 'has-error' );
            $err.text( __( 'Selecciona un vehículo.', 'aura-suite' ) ).show(); return;
        }
        if ( ! data.trip_type ) {
            $err.text( __( 'Selecciona el tipo de salida.', 'aura-suite' ) ).show(); return;
        }
        if ( ! data.departure_datetime ) {
            $( '#trip-departure_datetime' ).closest( '.aura-veh-form-col' ).addClass( 'has-error' );
            $err.text( __( 'Indica la fecha y hora de salida.', 'aura-suite' ) ).show(); return;
        }
        if ( data.trip_type === 'maintenance' && data.maint_record_mode === 'historical' && data.return_odometer < data.departure_odometer ) {
            $( '#trip-return_odometer' ).closest( '.aura-veh-form-col' ).addClass( 'has-error' );
            $err.text( __( 'El odómetro al finalizar no puede ser menor al odómetro de ingreso.', 'aura-suite' ) ).show(); return;
        }

        $btn.prop( 'disabled', true ).text( __( 'Guardando…', 'aura-suite' ) );

        apiFetch( editId ? 'PUT' : 'POST', editId ? 'vehicles/trips/' + editId : 'vehicles/trips', data )
            .done( function( res ) {
                var savedTripId = editId || ( res && res.id ? res.id : 0 );
                var docInput    = $( '#trip-doc-file' )[0];
                var docFile     = ( docInput && docInput.files && docInput.files[0] ) ? docInput.files[0] : null;
                var doneFn      = function( extraMsg ) {
                    closeAllModals();
                    var baseMsg = editId ? ( TXT.updated || __( 'Salida actualizada.', 'aura-suite' ) ) : ( TXT.saved || __( 'Salida registrada.', 'aura-suite' ) );
                    showNotice( extraMsg ? ( baseMsg + ' ' + extraMsg ) : baseMsg );
                    loadTrips();
                };

                if ( docFile && savedTripId ) {
                    uploadTripAttachment( data.vehicle_id, savedTripId, docFile, {
                        category      : $( '#trip-doc-category' ).val() || ( data.trip_type === 'maintenance' ? 'maintenance' : 'other' ),
                        title         : $( '#trip-doc-title' ).val().trim(),
                        document_date : String( data.departure_datetime || '' ).slice( 0, 10 ),
                        provider_name : data.maint_provider || data.responsible_name || data.client_name || '',
                        amount        : ( data.maint_record_mode === 'historical' && data.maint_actual_cost ) ? data.maint_actual_cost : ( data.maint_estimated_cost || '' ),
                    } ).done( function( dRes ) {
                        doneFn( dRes && dRes.message ? dRes.message : '' );
                    } ).fail( function() {
                        doneFn( __( '(No se pudo adjuntar el archivo; puedes subirlo en el detalle.)', 'aura-suite' ) );
                    } );
                } else {
                    doneFn( '' );
                }
            })
            .fail( function( xhr ) {
                var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : ( TXT.error || __( 'Error.', 'aura-suite' ) );
                $err.text( msg ).show();
                $btn.prop( 'disabled', false ).text( editId ? __( 'Guardar cambios', 'aura-suite' ) : __( 'Registrar Salida', 'aura-suite' ) );
            });
    });

    // ── Modal: Check-in (retorno) ─────────────────────────────

    function buildCheckinSummary( trip ) {
        var type = trip.trip_type;
        var personLabel = '—';
        if ( type === 'rental' ) {
            personLabel = trip.client_name || '—';
        } else if ( type === 'errand' || type === 'other' ) {
            personLabel = trip.responsible_name || '—';
        } else if ( type === 'maintenance' ) {
            personLabel = trip.assigned_to_name || trip.created_by_name || '—';
        }

        var $div = $( '<div class="aura-trips-checkin-summary-card"></div>' );
        $div.html(
            '<div class="aura-trips-checkin-summary-head">'
                + '<div class="aura-trips-checkin-summary-veh">'
                    + '<span class="dashicons dashicons-car"></span>'
                    + '<div>'
                        + '<strong>' + $( '<span>' ).text( ( trip.plate || '' ) + ' — ' + ( trip.brand || '' ) + ' ' + ( trip.model || '' ) ).html() + '</strong>'
                        + '<small>' + sprintf( __( 'ID salida #%d', 'aura-suite' ), Number( trip.id || 0 ) ) + '</small>'
                    + '</div>'
                + '</div>'
                + '<span class="aura-trip-status aura-trip-status--' + ( trip.status || 'active' ) + '">' + typeLabel( type ) + '</span>'
            + '</div>'
            + '<div class="aura-trips-checkin-summary-grid">'
                + '<div><label>' + $( '<span>' ).text( __( 'Salida', 'aura-suite' ) ).html() + '</label><strong>' + fmtDate( trip.departure_datetime ) + '</strong></div>'
                + '<div><label>' + $( '<span>' ).text( __( 'Odómetro salida', 'aura-suite' ) ).html() + '</label><strong>' + Number( trip.departure_odometer || 0 ).toLocaleString() + ' km</strong></div>'
                + '<div><label>' + $( '<span>' ).text( __( 'Combustible salida', 'aura-suite' ) ).html() + '</label><strong>' + fuelLevelLabel( trip.departure_fuel ) + '</strong></div>'
                + '<div><label>' + $( '<span>' ).text( __( 'Responsable/Cliente', 'aura-suite' ) ).html() + '</label><strong>' + $( '<span>' ).text( personLabel ).html() + '</strong></div>'
            + '</div>'
        );
        return $div;
    }

    function openCheckinModal( tripId ) {
        var $modal = $( '#aura-trips-modal-checkin' );
        openModal( $modal, { async: true, type: 'default' } );

        apiFetch( 'GET', 'vehicles/trips/' + tripId )
            .done( function( resp ) {
                var trip = resp.trip || resp;
                $( '#aura-checkin-trip-id' ).val( trip.id );
                $( '#aura-checkin-vehicle-id' ).val( trip.vehicle_id || 0 );
                $( '#aura-checkin-trip-type' ).val( trip.trip_type );
                $( '#checkin-docs-lines' ).empty();
                addCheckinDocRow( trip.trip_type === 'maintenance' ? 'repair' : 'fuel' );
                $( '#aura-checkin-departure-odometer' ).val( trip.departure_odometer || 0 );
                $( '#aura-checkin-rate-per-km' ).val( trip.rate_per_km || 0 );
                $( '#aura-checkin-summary' ).empty().append( buildCheckinSummary( trip ) );
                $( '#checkin-return_datetime' ).val( '' );
                $( '#checkin-return_odometer' ).val( trip.departure_odometer || 0 );
                $( '#checkin-return_fuel' ).val( '' );
                updateFuelGauge( '', 'checkin', true );
                $( '#aura-checkin-preview' ).hide();
                $( '#checkin-additional_charges, #checkin-discounts' ).val( '0.00' );
                $( '#checkin-maint_actual_cost' ).val( '0.00' );
                $( '#checkin-next_service_interval_km' ).val( '0' );
                $( '#checkin-maint_completion_notes' ).val( '' );
                $( '#checkin-section-rental' ).toggle( trip.trip_type === 'rental' );
                $( '#checkin-section-maintenance' ).toggle( trip.trip_type === 'maintenance' );
                $( '#checkin-section-expenses' ).toggle( trip.trip_type !== 'rental' );
                updateNextServiceCalc();
                $( '#checkin-expenses-lines' ).empty();
                updateExpensesTotal();
                $( '#aura-checkin-error' ).hide().text( '' );
                $( '#aura-checkin-submit' ).prop( 'disabled', false ).text( __( 'Registrar Retorno', 'aura-suite' ) );
                if ( trip.trip_type === 'rental' ) { updateCheckinPreview(); }
                if ( window.AuraUI && typeof window.AuraUI.hideModalSkeleton === 'function' ) {
                    window.AuraUI.hideModalSkeleton( $modal[0] );
                }
            })
            .fail( function() {
                if ( window.AuraUI && typeof window.AuraUI.hideModalSkeleton === 'function' ) {
                    window.AuraUI.hideModalSkeleton( $modal[0] );
                }
                closeAllModals();
                showNotice( TXT.error || __( 'Error al cargar salida.', 'aura-suite' ), 'error' );
            });
    }

    function updateCheckinPreview() {
        var depOdometer = parseInt( $( '#aura-checkin-departure-odometer' ).val(), 10 ) || 0;
        var retOdometer = parseInt( $( '#checkin-return_odometer' ).val(), 10 ) || 0;
        var rate        = parseFloat( $( '#aura-checkin-rate-per-km' ).val() ) || 0;
        var type        = $( '#aura-checkin-trip-type' ).val();
        if ( type !== 'rental' ) { $( '#aura-checkin-preview' ).hide(); return; }
        var km    = Math.max( 0, retOdometer - depOdometer );
        var total = km * rate;
        var add   = parseFloat( $( '#checkin-additional_charges' ).val() ) || 0;
        var disc  = parseFloat( $( '#checkin-discounts' ).val() )          || 0;
        var final = total + add - disc;
        $( '#preview-km' ).text( km.toLocaleString() );
        $( '#preview-total' ).text( final.toFixed(2) );
        $( '#aura-checkin-preview' ).show();
    }

    $( document ).on( 'input', '#checkin-return_odometer, #checkin-additional_charges, #checkin-discounts', updateCheckinPreview );

    // ── Suma dinámica próximo servicio por km (mantenimiento) ──
    function updateNextServiceCalc() {
        var tripType = $( '#aura-checkin-trip-type' ).val();
        if ( tripType !== 'maintenance' ) {
            $( '#checkin-next-service-calc' ).hide();
            return;
        }
        var retOdometer = parseInt( $( '#checkin-return_odometer' ).val(), 10 ) || 0;
        var interval    = parseInt( $( '#checkin-next_service_interval_km' ).val(), 10 ) || 0;
        var nextService = retOdometer + interval;
        
        // Actualizar valores de cálculo
        $( '#calc-odometer-value' ).text( retOdometer.toLocaleString() + ' km' );
        $( '#calc-interval-value' ).text( interval > 0 ? interval.toLocaleString() + ' km' : '—' );
        $( '#tooltip-next-km' ).text( nextService.toLocaleString() + ' km' );
        
        if ( interval > 0 ) {
            $( '#calc-result-value' ).text( nextService.toLocaleString() + ' km' );
            $( '#checkin-next-service-calc' ).fadeIn( 200 );
        } else {
            $( '#checkin-next-service-calc' ).fadeOut( 200 );
        }
    }

    $( document ).on( 'input', '#checkin-return_odometer, #checkin-next_service_interval_km', updateNextServiceCalc );
    $( document ).on( 'change', '#aura-checkin-trip-type', updateNextServiceCalc );

    // Expenses detail for errand/maintenance/other
    var _expenseLineCount = 0;

    function addExpenseLine( expObj ) {
        _expenseLineCount++;
        var i   = _expenseLineCount;
        var obj = expObj || {};
        var $row = $( '<div class="aura-expense-line" style="display:flex;gap:8px;margin-bottom:6px;align-items:center;">' +
            '<input type="text"   class="regular-text exp-desc"   placeholder="' + $( '<span>' ).text( __( 'Descripción', 'aura-suite' ) ).html() + '"    value="' + $( '<span>' ).text( obj.desc  || '' ).html() + '">' +
            '<input type="text"   class="small-text  exp-type"    placeholder="' + $( '<span>' ).text( __( 'Tipo', 'aura-suite' ) ).html() + '"            value="' + $( '<span>' ).text( obj.type  || '' ).html() + '">' +
            '<input type="number" class="small-text  exp-amount"  placeholder="' + $( '<span>' ).text( __( 'Monto', 'aura-suite' ) ).html() + '" min="0" step="0.01" value="' + ( obj.amount || '0' ) + '">' +
            '<button type="button" class="btn btn-sm btn-rose aura-rm-expense" data-line="' + i + '" aria-label="' + escHtml( __( 'Quitar gasto', 'aura-suite' ) ) + '">✕</button>' +
        '</div>' );
        $( '#checkin-expenses-lines' ).append( $row );
        $row.find( '.exp-amount' ).on( 'input', updateExpensesTotal );
    }

    function updateExpensesTotal() {
        var sum = 0;
        $( '#checkin-expenses-lines .exp-amount' ).each( function() {
            sum += parseFloat( $( this ).val() ) || 0;
        });
        $( '#checkin-total-expenses' ).text( sum.toFixed(2) );
    }

    $( document ).on( 'click', '#checkin-add-expense', addExpenseLine.bind( null, null ) );

    $( document ).on( 'click', '.aura-rm-expense', function() {
        $( this ).closest( '.aura-expense-line' ).remove();
        updateExpensesTotal();
    });

    function collectExpenses() {
        var lines = [];
        $( '#checkin-expenses-lines .aura-expense-line' ).each( function() {
            var desc   = $( this ).find( '.exp-desc' ).val().trim();
            var type   = $( this ).find( '.exp-type' ).val().trim();
            var amount = parseFloat( $( this ).find( '.exp-amount' ).val() ) || 0;
            if ( desc || amount ) {
                lines.push({ desc: desc, type: type, amount: amount });
            }
        });
        return lines;
    }

    var _checkinDocCount = 0;

    function addCheckinDocRow( defaultCat ) {
        _checkinDocCount++;
        var idx     = _checkinDocCount;
        var inputId = 'checkin-doc-file-' + idx;
        var cats    = CFG.docCategories || {};
        var catOpts = '';
        $.each( cats, function( ck, cl ) {
            catOpts += '<option value="' + escHtml( ck ) + '"' + ( ck === defaultCat ? ' selected' : '' ) + '>' + escHtml( cl ) + '</option>';
        });

        var $row = $( '<div class="aura-checkin-doc-line" style="display:flex;gap:8px;margin-bottom:8px;align-items:center;flex-wrap:wrap;padding:8px;border:1px solid var(--aura-border, #e2e8f0);border-radius:8px;background:var(--aura-surface-alt, rgba(148,163,184,0.06));">'
            + '<select class="checkin-doc-cat" style="min-width:150px;">' + catOpts + '</select>'
            + '<input type="text" class="regular-text checkin-doc-title" placeholder="' + escHtml( __( 'Concepto (ej. Caseta / Gasolina / Taller)', 'aura-suite' ) ) + '" style="flex:1 1 180px;">'
            + '<input type="number" class="small-text checkin-doc-amount" min="0" step="0.01" placeholder="' + escHtml( __( 'Monto', 'aura-suite' ) ) + '" style="width:95px;">'
            + '<label for="' + inputId + '" class="btn btn-secondary btn-sm" style="margin:0;"><span class="dashicons dashicons-paperclip"></span> ' + escHtml( __( 'Archivo', 'aura-suite' ) ) + '</label>'
            + '<input type="file" id="' + inputId + '" class="checkin-doc-file" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.xml,.zip" style="display:none;">'
            + '<span class="checkin-doc-filename" style="font-size:12px;color:var(--aura-text-muted);max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>'
            + '<button type="button" class="btn btn-sm btn-rose aura-rm-checkin-doc" aria-label="' + escHtml( __( 'Quitar comprobante', 'aura-suite' ) ) + '">✕</button>'
            + '</div>' );
        $( '#checkin-docs-lines' ).append( $row );
    }

    function collectCheckinDocs() {
        var docs = [];
        $( '#checkin-docs-lines .aura-checkin-doc-line' ).each( function() {
            var $r     = $( this );
            var input  = $r.find( '.checkin-doc-file' )[0];
            var file   = ( input && input.files && input.files[0] ) ? input.files[0] : null;
            if ( file ) {
                docs.push( {
                    file     : file,
                    category : $r.find( '.checkin-doc-cat' ).val() || 'other',
                    title    : $r.find( '.checkin-doc-title' ).val().trim(),
                    amount   : $r.find( '.checkin-doc-amount' ).val(),
                } );
            }
        } );
        return docs;
    }

    $( document ).on( 'click', '#checkin-add-doc', function() {
        var t = $( '#aura-checkin-trip-type' ).val();
        addCheckinDocRow( t === 'maintenance' ? 'repair' : 'toll' );
    } );

    $( document ).on( 'click', '.aura-rm-checkin-doc', function() {
        $( this ).closest( '.aura-checkin-doc-line' ).remove();
    } );

    $( document ).on( 'click', '#aura-checkin-submit', function() {
        var $btn   = $( this );
        var $err   = $( '#aura-checkin-error' );
        var tripId = $( '#aura-checkin-trip-id' ).val();
        var type   = $( '#aura-checkin-trip-type' ).val();
        $err.hide().text( '' );

        var data = {
            return_datetime:  $( '#checkin-return_datetime' ).val(),
            return_odometer:  parseInt( $( '#checkin-return_odometer' ).val(), 10 ) || 0,
            return_fuel:      parseInt( $( '#checkin-return_fuel' ).val(), 10 ) || 0
        };
        if ( ! data.return_datetime ) {
            $err.text( __( 'Indica la fecha y hora de retorno.', 'aura-suite' ) ).show(); return;
        }
        if ( type === 'rental' ) {
            data.additional_charges = parseFloat( $( '#checkin-additional_charges' ).val() ) || 0;
            data.discounts          = parseFloat( $( '#checkin-discounts' ).val() )          || 0;
        } else if ( type === 'maintenance' ) {
            data.maint_actual_cost        = parseFloat( $( '#checkin-maint_actual_cost' ).val() ) || 0;
            data.next_service_interval_km = parseInt( $( '#checkin-next_service_interval_km' ).val(), 10 ) || 0;
            data.maint_completion_notes   = $( '#checkin-maint_completion_notes' ).val().trim();
        }
        if ( type !== 'rental' ) {
            var expenses = collectExpenses();
            if ( expenses.length ) { data.expenses_detail = expenses; }
        }

        $btn.prop( 'disabled', true ).text( __( 'Guardando…', 'aura-suite' ) );

        apiFetch( 'POST', 'vehicles/trips/' + tripId + '/checkin', data )
            .done( function() {
                var vehId      = parseInt( $( '#aura-checkin-vehicle-id' ).val(), 10 ) || 0;
                var queuedDocs = collectCheckinDocs();
                var retDate    = String( data.return_datetime || '' ).slice( 0, 10 );
                var doneFn     = function( extraMsg ) {
                    closeAllModals();
                    var baseMsg = TXT.checked_in || __( 'Retorno registrado.', 'aura-suite' );
                    showNotice( extraMsg ? ( baseMsg + ' ' + extraMsg ) : baseMsg );
                    loadTrips();
                };

                if ( queuedDocs.length && vehId ) {
                    $btn.text( sprintf( __( 'Subiendo %d comprobante(s)…', 'aura-suite' ), queuedDocs.length ) );
                    var uploadedOk = 0;
                    var failedCnt  = 0;
                    var reqs = $.map( queuedDocs, function( item ) {
                        return uploadTripAttachment( vehId, tripId, item.file, {
                            category      : item.category,
                            title         : item.title,
                            document_date : retDate,
                            amount        : item.amount !== '' ? item.amount : ( type === 'maintenance' && queuedDocs.length === 1 ? data.maint_actual_cost : '' ),
                        } ).done( function() {
                            uploadedOk++;
                        } ).fail( function() {
                            failedCnt++;
                        } );
                    } );
                    $.when.apply( $, reqs ).always( function() {
                        var msg = uploadedOk > 0
                            ? sprintf( __( '%d comprobante(s) subido(s).', 'aura-suite' ), uploadedOk )
                            : '';
                        if ( failedCnt > 0 ) {
                            msg += ' ' + sprintf( __( '(%d no se pudieron subir.)', 'aura-suite' ), failedCnt );
                        }
                        doneFn( msg.trim() );
                    } );
                } else {
                    doneFn( '' );
                }
            })
            .fail( function( xhr ) {
                var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : ( TXT.error || __( 'Error.', 'aura-suite' ) );
                $err.text( msg ).show();
                $btn.prop( 'disabled', false ).text( __( 'Registrar Retorno', 'aura-suite' ) );
            });
    });

    // ── Modal: Cancelar ───────────────────────────────────────

    function openCancelModal( tripId ) {
        $( '#aura-cancel-trip-id' ).val( tripId );
        $( '#aura-cancel-reason' ).val( '' );
        $( '#aura-cancel-error' ).hide().text( '' );
        $( '#aura-cancel-submit' ).prop( 'disabled', false );
        openModal( $( '#aura-trips-modal-cancel' ) );
    }

    $( document ).on( 'click', '#aura-cancel-submit', function() {
        var $btn   = $( this );
        var $err   = $( '#aura-cancel-error' );
        var id     = $( '#aura-cancel-trip-id' ).val();
        var reason = $( '#aura-cancel-reason' ).val().trim();
        $err.hide().text( '' );
        if ( ! reason ) {
            $err.text( __( 'Indica el motivo de cancelación.', 'aura-suite' ) ).show(); return;
        }
        $btn.prop( 'disabled', true );
        apiFetch( 'POST', 'vehicles/trips/' + id + '/cancel', { reason: reason } )
            .done( function() {
                closeAllModals();
                showNotice( TXT.cancelled || __( 'Salida cancelada.', 'aura-suite' ) );
                loadTrips();
            })
            .fail( function( xhr ) {
                var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : ( TXT.error || __( 'Error.', 'aura-suite' ) );
                $err.text( msg ).show();
                $btn.prop( 'disabled', false );
            });
    });

    // ── Modal: Eliminar ───────────────────────────────────────

    function openDeleteModal( tripId ) {
        $( '#aura-delete-trip-id' ).val( tripId );
        openModal( $( '#aura-trips-modal-delete' ) );
    }

    $( document ).on( 'click', '#aura-delete-trip-confirm', function() {
        var $btn = $( this );
        var id   = $( '#aura-delete-trip-id' ).val();
        $btn.prop( 'disabled', true );
        apiFetch( 'DELETE', 'vehicles/trips/' + id )
            .done( function() {
                closeAllModals();
                showNotice( TXT.deleted || __( 'Salida eliminada.', 'aura-suite' ) );
                loadTrips();
            })
            .fail( function( xhr ) {
                var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : ( TXT.error || __( 'Error.', 'aura-suite' ) );
                showNotice( msg, 'error' );
                $btn.prop( 'disabled', false );
                closeAllModals();
            });
    });

    // ── Modal: Detalle (solo lectura) ────────────────────────

    function openDetailModal( tripId ) {
        var $modal = $( '#aura-trips-modal-detail' );
        $( '#aura-trips-detail-content' ).empty();
        openModal( $modal, { async: true, type: 'view' } );

        apiFetch( 'GET', 'vehicles/trips/' + tripId )
            .done( function( resp ) {
                var t = resp.trip || resp;
                var person = '—';
                if ( t.trip_type === 'rental' ) {
                    person = t.client_name || '—';
                } else if ( t.trip_type === 'maintenance' ) {
                    person = t.maint_provider || t.assigned_to_name || t.created_by_name || '—';
                } else {
                    person = t.responsible_name || t.assigned_to_name || '—';
                }

                var vehPhoto   = t.vehicle_photo_url || t.vehicle_photo_thumb_url || '';
                var expenses   = $.isArray( t.expenses_detail ) ? t.expenses_detail : [];
                var areaChip   = t.area_name
                    ? '<span class="aura-veh-view-chip" style="background:' + escHtml( t.area_color || '#64748b' ) + ';margin:0;">' + escHtml( t.area_name ) + '</span>'
                    : '';

                var expensesHtml = '';
                if ( expenses.length ) {
                    expensesHtml = '<div class="aura-veh-view-card aura-veh-view-trips-card" style="margin-top:12px;">'
                        + '<h4><span class="dashicons dashicons-money-alt"></span> ' + escHtml( __( 'Desglose de Gastos', 'aura-suite' ) ) + '</h4>'
                        + '<div class="aura-dt-wrapper"><table class="aura-table aura-veh-view-trips-table">'
                        + '<thead><tr><th>' + escHtml( __( 'Concepto', 'aura-suite' ) ) + '</th><th>' + escHtml( __( 'Categoría', 'aura-suite' ) ) + '</th><th>' + escHtml( __( 'Monto', 'aura-suite' ) ) + '</th></tr></thead><tbody>';
                    $.each( expenses, function( i, ex ) {
                        expensesHtml += '<tr><td>' + escHtml( ex.desc || '—' ) + '</td><td>' + escHtml( ex.type || '—' ) + '</td><td><strong>' + escHtml( fmtCurrency( ex.amount || 0 ) ) + '</strong></td></tr>';
                    });
                    expensesHtml += '</tbody></table></div></div>';
                }

                var html = ''
                    + '<div class="aura-veh-view-hero">'
                    +   '<div class="aura-veh-view-photo" style="min-height:130px;">'
                    +     ( vehPhoto
                        ? '<img src="' + escHtml( vehPhoto ) + '" alt="' + escHtml( t.plate || '' ) + '">'
                        : '<div class="aura-veh-view-photo-empty" style="min-height:130px;"><span class="dashicons dashicons-car"></span><p>' + escHtml( t.plate || '' ) + '</p></div>' )
                    +   '</div>'
                    +   '<div class="aura-veh-view-main">'
                    +     '<div class="aura-veh-view-title-row">'
                    +       '<div>'
                    +         '<span class="aura-veh-view-eyebrow">' + escHtml( sprintf( __( 'Ficha de Salida #%d', 'aura-suite' ), Number( t.id || 0 ) ) ) + '</span>'
                    +         '<h3>' + escHtml( $.trim( ( t.brand || '' ) + ' ' + ( t.model || '' ) ) || __( 'Vehículo', 'aura-suite' ) ) + ( t.vehicle_year ? ' <span class="aura-veh-view-year">' + escHtml( t.vehicle_year ) + '</span>' : '' ) + '</h3>'
                    +       '</div>'
                    +       '<div class="aura-veh-license-plate">' + escHtml( t.plate || '—' ) + '</div>'
                    +     '</div>'
                    +     '<div class="aura-veh-view-meta">'
                    +       statusBadge( t.status || 'active' ) + ' '
                    +       typeLabel( t.trip_type || 'other' ) + ' '
                    +       areaChip
                    +     '</div>'
                    +   '</div>'
                    + '</div>'
                    + '<div class="aura-veh-view-kpis">'
                    +   '<div class="aura-veh-view-kpi"><span>' + escHtml( __( 'Distancia Recorrida', 'aura-suite' ) ) + '</span><strong>' + escHtml( t.km_traveled ? Number( t.km_traveled ).toLocaleString() + ' km' : '—' ) + '</strong></div>'
                    +   '<div class="aura-veh-view-kpi"><span>' + escHtml( __( 'Odómetros (Sal. → Ret.)', 'aura-suite' ) ) + '</span><strong>' + escHtml( Number( t.departure_odometer || 0 ).toLocaleString() + ( t.return_odometer ? ' → ' + Number( t.return_odometer ).toLocaleString() : ' → —' ) + ' km' ) + '</strong></div>'
                    +   '<div class="aura-veh-view-kpi"><span>' + escHtml( __( 'Combustible (Sal. → Ret.)', 'aura-suite' ) ) + '</span><strong>' + escHtml( fuelLevelLabel( t.departure_fuel ) + ' → ' + ( ( t.return_fuel === null || t.return_fuel === undefined ) ? '—' : fuelLevelLabel( t.return_fuel ) ) ) + '</strong></div>'
                    +   '<div class="aura-veh-view-kpi"><span>' + escHtml( __( 'Responsable / Cliente', 'aura-suite' ) ) + '</span><strong>' + escHtml( person ) + '</strong></div>'
                    + '</div>'
                    + '<div class="aura-veh-view-grid">'
                    +   '<div class="aura-veh-view-card">'
                    +     '<h4><span class="dashicons dashicons-clock"></span> ' + escHtml( __( 'Tiempos y Control', 'aura-suite' ) ) + '</h4>'
                    +     '<dl>'
                    +       '<div><dt>' + escHtml( __( 'Fecha salida', 'aura-suite' ) ) + '</dt><dd>' + escHtml( fmtDate( t.departure_datetime ) ) + '</dd></div>'
                    +       '<div><dt>' + escHtml( __( 'Fecha retorno', 'aura-suite' ) ) + '</dt><dd>' + escHtml( fmtDate( t.return_datetime ) ) + '</dd></div>'
                    +       '<div><dt>' + escHtml( __( 'Área de uso', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.area_name || __( 'Uso general', 'aura-suite' ) ) + '</dd></div>'
                    +       '<div><dt>' + escHtml( __( 'Usuario asignado', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.assigned_to_name || '—' ) + '</dd></div>'
                    +       '<div><dt>' + escHtml( __( 'Registrado por', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.created_by_name || '—' ) + '</dd></div>'
                    +       '<div><dt>' + escHtml( __( 'Creado el', 'aura-suite' ) ) + '</dt><dd>' + escHtml( fmtDate( t.created_at ) ) + '</dd></div>'
                    +     '</dl>'
                    +   '</div>';

                if ( t.trip_type === 'rental' ) {
                    html += '<div class="aura-veh-view-card">'
                        + '<h4><span class="dashicons dashicons-businessman"></span> ' + escHtml( __( 'Datos de Renta y Facturación', 'aura-suite' ) ) + '</h4>'
                        + '<dl>'
                        +   '<div><dt>' + escHtml( __( 'Cliente', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.client_name || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Documento', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.client_document || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Teléfono', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.client_phone || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Correo', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.client_email || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Tarifa/km', 'aura-suite' ) ) + '</dt><dd>' + escHtml( fmtCurrency( t.rate_per_km || 0 ) ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Cargos / Desc.', 'aura-suite' ) ) + '</dt><dd>' + escHtml( fmtCurrency( t.additional_charges || 0 ) + ' / -' + fmtCurrency( t.discounts || 0 ) ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Total final', 'aura-suite' ) ) + '</dt><dd><strong>' + escHtml( fmtCurrency( t.total_amount || 0 ) ) + '</strong></dd></div>'
                        + '</dl></div>';
                } else if ( t.trip_type === 'maintenance' ) {
                    var subMap  = TXT.maint_subtype || {};
                    var prioMap = TXT.maint_priority || {};
                    html += '<div class="aura-veh-view-card">'
                        + '<h4><span class="dashicons dashicons-admin-tools"></span> ' + escHtml( __( 'Datos de Mantenimiento', 'aura-suite' ) ) + '</h4>'
                        + '<dl>'
                        +   '<div><dt>' + escHtml( __( 'Subtipo', 'aura-suite' ) ) + '</dt><dd>' + escHtml( subMap[ t.maint_subtype ] || t.maint_subtype || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Prioridad', 'aura-suite' ) ) + '</dt><dd>' + escHtml( prioMap[ t.maint_priority ] || t.maint_priority || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Taller / Prov.', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.maint_provider || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Contacto taller', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.maint_contact || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Costo estimado', 'aura-suite' ) ) + '</dt><dd>' + escHtml( fmtCurrency( t.maint_estimated_cost || 0 ) ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Costo real', 'aura-suite' ) ) + '</dt><dd>' + escHtml( fmtCurrency( t.maint_actual_cost || 0 ) ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Descripción', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.maint_description || '—' ) + '</dd></div>'
                        + ( Number( t.odometer_gap_km || 0 ) > 0
                            ? '<div><dt>' + escHtml( __( 'Salto odómetro', 'aura-suite' ) ) + '</dt><dd>+' + escHtml( Number( t.odometer_gap_km ).toLocaleString() + ' km (' + ( t.odometer_gap_mode === 'auto_prior_trip' ? __( 'Registro previo generado', 'aura-suite' ) : __( 'Ajuste directo', 'aura-suite' ) ) + ')' ) + '</dd></div>'
                            : '' )
                        + ( t.maint_completion_notes ? '<div><dt>' + escHtml( __( 'Notas cierre', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.maint_completion_notes ) + '</dd></div>' : '' )
                        + '</dl></div>';
                } else {
                    html += '<div class="aura-veh-view-card">'
                        + '<h4><span class="dashicons dashicons-location"></span> ' + escHtml( __( 'Datos Operativos y Ruta', 'aura-suite' ) ) + '</h4>'
                        + '<dl>'
                        +   '<div><dt>' + escHtml( __( 'Responsable', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.responsible_name || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Destino', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.destination || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Propósito', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.purpose || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Descripción', 'aura-suite' ) ) + '</dt><dd>' + escHtml( t.trip_description || '—' ) + '</dd></div>'
                        +   '<div><dt>' + escHtml( __( 'Gastos totales', 'aura-suite' ) ) + '</dt><dd>' + escHtml( fmtCurrency( t.total_expenses || 0 ) ) + '</dd></div>'
                        + '</dl></div>';
                }

                html += '</div>' + expensesHtml;

                if ( t.cancellation_reason ) {
                    html += '<div class="alert-card alert-danger aura-veh-view-alert" style="margin-top:12px;">'
                        + '<span class="dashicons dashicons-dismiss"></span>'
                        + '<div><strong>' + escHtml( __( 'Motivo de cancelación:', 'aura-suite' ) ) + '</strong> ' + escHtml( t.cancellation_reason ) + '</div>'
                        + '</div>';
                }

                // Sección de Comprobantes y Evidencias vinculadas (Google Drive prioritario)
                html += '<div id="aura-trips-detail-docs" class="aura-veh-view-card aura-veh-view-trips-card" style="margin-top:12px;">'
                    + '<div class="aura-veh-view-trips-head">'
                    +   '<h4><span class="dashicons dashicons-media-document"></span> ' + escHtml( __( 'Comprobantes y Evidencias', 'aura-suite' ) )
                    +     ( CFG.driveStatus && CFG.driveStatus.ready ? ' <span class="aura-veh-doc-storage-badge is-drive" style="margin-left:8px;">☁️ Google Drive Prioritario</span>' : ' <span class="aura-veh-doc-storage-badge is-local" style="margin-left:8px;">🔒 Local Protegido</span>' )
                    +   '</h4>'
                    + '</div>'
                    + '<div id="aura-trips-detail-docs-list"><div style="text-align:center;padding:12px;"><span class="spinner is-active"></span></div></div>';

                if ( CFG.canEdit ) {
                    var catOpts = '';
                    $.each( CFG.docCategories || {}, function( ck, cl ) {
                        var sel = ( t.trip_type === 'maintenance' && ck === 'maintenance' ) || ( t.trip_type !== 'maintenance' && ck === 'invoice' );
                        catOpts += '<option value="' + escHtml( ck ) + '"' + ( sel ? ' selected' : '' ) + '>' + escHtml( cl ) + '</option>';
                    });
                    var defAmt = t.trip_type === 'maintenance' ? ( t.maint_actual_cost || t.maint_estimated_cost || '' ) : ( t.total_expenses || t.total_amount || '' );
                    var defProv = t.maint_provider || t.responsible_name || t.client_name || '';
                    var defDate = String( t.return_datetime || t.departure_datetime || '' ).slice( 0, 10 );

                    html += '<form id="aura-trip-detail-doc-form" data-vehicle-id="' + escHtml( t.vehicle_id ) + '" data-trip-id="' + escHtml( t.id ) + '" style="margin-top:12px;padding-top:12px;border-top:1px dashed var(--aura-border, #e2e8f0);">'
                        + '<div class="aura-veh-form-row">'
                        +   '<div class="aura-veh-form-col"><select id="td-doc-cat">' + catOpts + '</select></div>'
                        +   '<div class="aura-veh-form-col" style="flex:2 1 180px;"><input type="text" id="td-doc-title" placeholder="' + escHtml( __( 'Título del comprobante / factura', 'aura-suite' ) ) + '" required></div>'
                        +   '<div class="aura-veh-form-col"><input type="date" id="td-doc-date" value="' + escHtml( defDate ) + '"></div>'
                        +   '<div class="aura-veh-form-col"><input type="number" id="td-doc-amount" min="0" step="0.01" value="' + escHtml( defAmt ) + '" placeholder="' + escHtml( __( 'Monto', 'aura-suite' ) ) + '"></div>'
                        + '</div>'
                        + '<div class="aura-veh-form-row" style="align-items:center;">'
                        +   '<div class="aura-veh-form-col"><input type="text" id="td-doc-provider" value="' + escHtml( defProv ) + '" placeholder="' + escHtml( __( 'Proveedor / Taller', 'aura-suite' ) ) + '"></div>'
                        +   '<div class="aura-veh-form-col" style="flex:2 1 220px;"><input type="file" id="td-doc-file" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.xml,.zip" required></div>'
                        +   '<div style="display:flex;align-items:center;"><button type="submit" id="td-doc-submit" class="btn btn-sm btn-primary btn-shimmer"><span class="dashicons dashicons-cloud-upload"></span> ' + escHtml( __( 'Subir', 'aura-suite' ) ) + '</button></div>'
                        + '</div>'
                        + '</form>';
                }

                html += '</div>';

                $( '#aura-trips-detail-content' ).html( html );
                if ( window.AuraUI && typeof window.AuraUI.hideModalSkeleton === 'function' ) {
                    window.AuraUI.hideModalSkeleton( $modal[0] );
                }
                loadTripDetailDocuments( t.vehicle_id, t.id );
            })
            .fail( function() {
                $( '#aura-trips-detail-content' ).html( '<div class="alert-card alert-danger"><p>' + escHtml( TXT.error || __( 'Error al cargar el detalle.', 'aura-suite' ) ) + '</p></div>' );
                if ( window.AuraUI && typeof window.AuraUI.hideModalSkeleton === 'function' ) {
                    window.AuraUI.hideModalSkeleton( $modal[0] );
                }
            });
    }

    function loadTripDetailDocuments( vehicleId, tripId ) {
        var $wrap = $( '#aura-trips-detail-docs-list' );
        apiFetch( 'GET', 'vehicles/' + vehicleId + '/documents?trip_id=' + tripId )
            .done( function( res ) {
                var docs = res.items || [];
                if ( ! docs.length ) {
                    $wrap.html( '<p class="aura-veh-muted-empty" style="margin:6px 0;">' + escHtml( __( 'Sin comprobantes adjuntos en esta salida todavía.', 'aura-suite' ) ) + '</p>' );
                    return;
                }
                var tHtml = '<div class="aura-dt-wrapper"><table class="aura-table aura-veh-view-trips-table"><thead><tr>'
                    + '<th>' + escHtml( __( 'Archivo', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Categoría', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Fecha / Monto', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Nube / Local', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Acciones', 'aura-suite' ) ) + '</th>'
                    + '</tr></thead><tbody>';
                $.each( docs, function( i, d ) {
                    var badgeCls = d.storage_driver === 'google_drive' ? 'is-drive' : 'is-local';
                    var badgeTxt = d.storage_driver === 'google_drive' ? '☁️ Google Drive' : '🔒 Local';
                    tHtml += '<tr>'
                        + '<td><strong>' + escHtml( d.title || d.original_filename ) + '</strong><small>' + escHtml( d.original_filename + ( d.file_size_human ? ' · ' + d.file_size_human : '' ) ) + '</small></td>'
                        + '<td><span class="badge badge-indigo">' + escHtml( d.category_label || d.category ) + '</span></td>'
                        + '<td>' + escHtml( d.document_date || '—' ) + ( d.amount ? ' · <strong>' + escHtml( fmtCurrency( d.amount ) ) + '</strong>' : '' ) + '</td>'
                        + '<td><span class="aura-veh-doc-storage-badge ' + badgeCls + '">' + escHtml( badgeTxt ) + '</span></td>'
                        + '<td><div class="aura-veh-actions">'
                        +   '<a href="' + escHtml( d.preview_url ) + '" target="_blank" rel="noopener" class="btn btn-sm aura-veh-action aura-veh-action--view" title="' + escHtml( __( 'Ver archivo', 'aura-suite' ) ) + '"><span class="dashicons dashicons-visibility"></span></a> '
                        +   '<a href="' + escHtml( d.download_url ) + '" class="btn btn-sm aura-veh-action aura-veh-action--edit" title="' + escHtml( __( 'Descargar', 'aura-suite' ) ) + '"><span class="dashicons dashicons-download"></span></a> '
                        +   ( d.drive_view_url ? '<a href="' + escHtml( d.drive_view_url ) + '" target="_blank" rel="noopener" class="btn btn-sm aura-veh-action aura-veh-action--docs" title="' + escHtml( __( 'Abrir en Google Drive', 'aura-suite' ) ) + '"><span class="dashicons dashicons-cloud"></span></a> ' : '' )
                        +   ( CFG.canEdit ? '<button type="button" class="btn btn-sm aura-veh-action aura-veh-action--delete aura-trip-doc-del" data-doc-id="' + escHtml( d.id ) + '" data-veh-id="' + escHtml( vehicleId ) + '" data-trip-id="' + escHtml( tripId ) + '" title="' + escHtml( __( 'Eliminar', 'aura-suite' ) ) + '"><span class="dashicons dashicons-trash"></span></button>' : '' )
                        + '</div></td></tr>';
                });
                tHtml += '</tbody></table></div>';
                $wrap.html( tHtml );
            })
            .fail( function() {
                $wrap.html( '<p class="aura-veh-muted-empty">' + escHtml( __( 'No se pudieron cargar los comprobantes.', 'aura-suite' ) ) + '</p>' );
            });
    }

    $( document ).on( 'change', '#trip-doc-file', function() {
        var f = this.files[0];
        $( '#trip-doc-filename' ).text( f ? f.name : '' );
    });

    $( document ).on( 'change', '.checkin-doc-file', function() {
        var f   = this.files[0];
        var $r  = $( this ).closest( '.aura-checkin-doc-line' );
        $r.find( '.checkin-doc-filename' ).text( f ? f.name : '' );
        if ( f && ! $r.find( '.checkin-doc-title' ).val().trim() ) {
            $r.find( '.checkin-doc-title' ).val( f.name.replace( /\.[^/.]+$/, '' ) );
        }
    });

    $( document ).on( 'submit', '#aura-trip-detail-doc-form', function( e ) {
        e.preventDefault();
        var $f    = $( this );
        var vehId = $f.data( 'vehicle-id' );
        var trId  = $f.data( 'trip-id' );
        var file  = $( '#td-doc-file' )[0].files[0];
        if ( ! file ) { return; }

        var $btn = $( '#td-doc-submit' ).prop( 'disabled', true );
        uploadTripAttachment( vehId, trId, file, {
            category      : $( '#td-doc-cat' ).val(),
            title         : $( '#td-doc-title' ).val().trim(),
            document_date : $( '#td-doc-date' ).val(),
            provider_name : $( '#td-doc-provider' ).val().trim(),
            amount        : $( '#td-doc-amount' ).val(),
        } ).done( function( res ) {
            showNotice( res && res.message ? res.message : __( 'Comprobante subido.', 'aura-suite' ) );
            $f[0].reset();
            loadTripDetailDocuments( vehId, trId );
        } ).fail( function( xhr ) {
            var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : __( 'Error al subir archivo.', 'aura-suite' );
            showNotice( msg, 'error' );
        } ).always( function() {
            $btn.prop( 'disabled', false );
        } );
    });

    $( document ).on( 'click', '.aura-trip-doc-del', function() {
        var $b = $( this );
        if ( ! confirm( __( '¿Eliminar este comprobante?', 'aura-suite' ) ) ) { return; }
        apiFetch( 'DELETE', 'vehicles/documents/' + $b.data( 'doc-id' ) )
            .done( function() {
                showNotice( __( 'Comprobante eliminado.', 'aura-suite' ) );
                loadTripDetailDocuments( $b.data( 'veh-id' ), $b.data( 'trip-id' ) );
            })
            .fail( function() {
                showNotice( __( 'No se pudo eliminar el comprobante.', 'aura-suite' ), 'error' );
            });
    });

    // ── Delegación de eventos del DOM ─────────────────────────

    $( document ).on( 'click', '#aura-trips-btn-create', function( e ) {
        e.preventDefault();
        if ( CFG.canCreate ) { openFormModal(); }
    });

    $( document ).on( 'click', '.aura-trip-checkin', function() {
        openCheckinModal( $( this ).data( 'id' ) );
    });

    $( document ).on( 'click', '.aura-trip-edit', function() {
        openEditModal( $( this ).data( 'id' ) );
    });

    $( document ).on( 'click', '.aura-trip-cancel', function() {
        openCancelModal( $( this ).data( 'id' ) );
    });

    $( document ).on( 'click', '.aura-trip-delete', function() {
        openDeleteModal( $( this ).data( 'id' ) );
    });

    $( document ).on( 'click', '.aura-trip-detail', function() {
        openDetailModal( $( this ).data( 'id' ) );
    });

    $( document ).on( 'click', '#aura-trips-filter-apply', loadTrips );
    $( document ).on( 'change', '#aura-trips-filter-vehicle, #aura-trips-filter-type, #aura-trips-filter-status, #aura-trips-filter-area', loadTrips );

    $( document ).on( 'click', '#aura-trips-focus-show-all', function() {
        $( '#aura-trips-filter-vehicle' ).val( '0' );
        loadTrips();
    } );

    $( document ).on( 'click', '#aura-trips-focus-new', function() {
        var vid = parseInt( $( this ).data( 'veh-id' ), 10 ) || 0;
        if ( ! CFG.canCreate ) { return; }
        openFormModal();
        if ( vid > 0 ) {
            loadAvailableVehicles( '', vid );
        }
    } );

    $( document ).on( 'input', '#aura-trips-search', function() {
        if ( _table ) { _table.search( $( this ).val() ).draw(); }
    } );
    $( document ).on( 'keydown', '#aura-trips-search', function( e ) {
        if ( e.key === 'Enter' ) { e.preventDefault(); }
    } );

    $( document ).on( 'click', '#aura-trips-filter-clear', function() {
        $( '#aura-trips-filter-vehicle, #aura-trips-filter-area' ).val( '0' );
        $( '#aura-trips-filter-type, #aura-trips-filter-status' ).val( '' );
        $( '#aura-trips-filter-from, #aura-trips-filter-to' ).val( '' );
        $( '#aura-trips-search' ).val( '' );
        if ( _table ) { _table.search( '' ); }
        loadTrips();
    });

    // Cerrar modales con guardia de backdrop en 2 fases (evita cierre al seleccionar texto)
    $( document ).on( 'mousedown', '.aura-veh-modal-overlay', function( e ) {
        _tripBackdropMouseDown = ( e.target === this );
    } );

    $( document ).on( 'click', '.aura-veh-modal-close', function() {
        var $modal = $( this ).closest( '.aura-veh-modal' );
        if ( $modal.attr( 'data-nested-modal' ) === 'true' ) {
            closeNestedModal( $modal );
            return;
        }
        closeAllModals();
    } );

    $( document ).on( 'click', '.aura-veh-modal-overlay', function( e ) {
        if ( ! _tripBackdropMouseDown || e.target !== this ) {
            _tripBackdropMouseDown = false;
            return;
        }
        _tripBackdropMouseDown = false;
        var $modal = $( this ).closest( '.aura-veh-modal' );
        if ( $modal.attr( 'data-nested-modal' ) === 'true' ) {
            closeNestedModal( $modal );
            return;
        }
        closeAllModals();
    } );

    // Tecla Escape: primero cierra explorador o modal secundario si está abierto
    $( document ).on( 'keydown', function( e ) {
        if ( e.key === 'Escape' ) {
            if ( $( '#aura-tp-explorer-modal:visible' ).length ) {
                $( '#aura-tp-explorer-modal' ).hide();
                return;
            }
            var $nestedOpen = $( '.aura-veh-modal[data-nested-modal="true"]' ).filter( function() {
                return $( this ).css( 'display' ) !== 'none';
            } ).last();
            if ( $nestedOpen.length ) {
                closeNestedModal( $nestedOpen );
                return;
            }
            closeAllModals();
        }
    } );

    // ── Init ──────────────────────────────────────────────────

    $( document ).ready( function() {
        if ( ! $( '#aura-trips-table' ).length ) { return; }
        try {
            var qVeh = new URLSearchParams( window.location.search ).get( 'vehicle_id' );
            if ( qVeh && $( '#aura-trips-filter-vehicle option[value="' + qVeh + '"]' ).length ) {
                $( '#aura-trips-filter-vehicle' ).val( qVeh );
            }
        } catch ( e ) {}
        try {
            initTable();
        } catch ( e ) {
            console.error( 'DataTables init error (trips):', e );
        }
        loadTrips();
    });

})( jQuery );
