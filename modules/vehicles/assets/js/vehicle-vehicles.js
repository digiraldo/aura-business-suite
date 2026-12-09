/**
 * Aura Vehicles — Módulo Vehículos (Fase 2)
 * DataTables + CRUD completo via REST API.
 *
 * Depende de: jQuery, DataTables, auraVehiclesListCfg (inline en page-vehicles.php)
 *
 * @package Aura_Business_Suite\Vehicles
 */

( function ( $ ) {
    'use strict';

    if ( typeof auraVehiclesListCfg === 'undefined' ) {
        return;
    }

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

    var CFG      = auraVehiclesListCfg;
    var API      = CFG.apiBase + 'vehicles';
    var NONCE    = CFG.nonce;
    var TXT      = CFG.txt;

    // ── Estado local ─────────────────────────────────────────────
    var _table          = null;   // Instancia DataTables
    var _allAreas       = [];     // Cache de áreas
    var _filters        = { search: '', status: '', type: '', area_id: 0 };
    var _cropperInst    = null;   // Instancia Cropper.js para foto principal
    var _cropAttachId   = 0;      // attachment_id seleccionado de la Media Library
    var _lightboxImages    = [];     // Lista de imágenes del vehículo en detalle
    var _lightboxIndex     = 0;      // Índice actual del lightbox
    var _formOwner         = null;   // Propietario seleccionado en modal crear/editar
    var _formAuthUsers     = [];     // Usuarios autorizados seleccionados en modal crear/editar
    var _modalUsersCache   = [];     // Usuarios autorizados cargados en #aura-veh-modal-users
    var _modalUsersVehId   = 0;      // Vehículo activo en #aura-veh-modal-users

    // ── Helpers ──────────────────────────────────────────────────

    /**
     * Petición autenticada a la REST API.
     *
     * @param {string}  url
     * @param {string}  method
     * @param {Object}  [data]
     * @param {boolean} [isForm]  true para FormData (upload fotos)
     * @returns {jqXHR}
     */
    function api( url, method, data, isForm ) {
        var options = {
            url    : url,
            method : method || 'GET',
            headers: { 'X-WP-Nonce': NONCE },
        };

        if ( isForm ) {
            options.data        = data;
            options.processData = false;
            options.contentType = false;
        } else if ( data ) {
            options.data        = JSON.stringify( data );
            options.contentType = 'application/json';
        }

        return $.ajax( options );
    }

    function showToast( msg, type ) {
        type = type || 'error';
        if ( window.AuraUI && typeof window.AuraUI.showToast === 'function' ) {
            window.AuraUI.showToast( msg, type );
            return;
        }
        if ( typeof showAdminNotice === 'function' ) {
            showAdminNotice( msg, type );
        }
    }

    function showMsg( $el, msg, isError ) {
        $el.html( '<p class="' + ( isError ? 'notice-error' : 'notice-success' ) + '" style="padding:6px 10px;margin:0;">' + escHtml( msg ) + '</p>' ).show();
    }

    function escHtml( str ) {
        return $( '<div>' ).text( str || '' ).html();
    }

    function badge( statusKey ) {
        var label = ( TXT.status[ statusKey ] ) || statusKey;
        var clsMap = {
            available:   'badge badge-emerald',
            rented:      'badge badge-indigo',
            maintenance: 'badge badge-amber',
            unavailable: 'badge badge-slate',
        };
        var cls = clsMap[ statusKey ] || 'badge badge-slate';
        return '<span class="aura-veh-badge ' + cls + '">' + escHtml( label ) + '</span>';
    }

    // ── DataTables ────────────────────────────────────────────────

    function escAttr( str ) {
        return String( str === null || str === undefined ? '' : str )
            .replace( /&/g, '&amp;' )
            .replace( /</g, '&lt;' )
            .replace( />/g, '&gt;' )
            .replace( /"/g, '&quot;' )
            .replace( /'/g, '&#39;' );
    }

    function fmtCurrency( val ) {
        var sym = CFG.currency || '$';
        return sym + ' ' + Number( val || 0 ).toLocaleString( undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 } );
    }

    function fmtVehDate( dt ) {
        if ( ! dt ) return '—';
        var d = new Date( String( dt ).replace( ' ', 'T' ) );
        if ( isNaN( d.getTime() ) ) return String( dt );
        return d.toLocaleDateString( 'es', { day: '2-digit', month: '2-digit', year: 'numeric' } )
             + ' ' + d.toLocaleTimeString( 'es', { hour: '2-digit', minute: '2-digit' } );
    }

    function parseJsonSafe( raw, fallback ) {
        if ( ! raw ) return fallback;
        if ( typeof raw === 'object' ) return raw;
        try { return JSON.parse( raw ); } catch ( e ) { return fallback; }
    }

    function formatVehicleName( brand, model ) {
        var b = $.trim( brand || '' );
        var m = $.trim( model || '' );
        if ( b && m && m.toLowerCase().indexOf( b.toLowerCase() + ' ' ) === 0 ) {
            return m;
        }
        return $.trim( b + ' ' + m );
    }

    function buildPlateTipCard( row ) {
        var qrTxt = row.qr_token
            ? ( __( 'Activo', 'aura-suite' ) + ( row.qr_generated_at ? ' (' + fmtVehDate( row.qr_generated_at ) + ')' : '' ) )
            : __( 'Sin generar', 'aura-suite' );
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">🪪 ' + escHtml( __( 'Placa: ', 'aura-suite' ) + ( row.plate || '—' ) ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( __( 'ID Vehículo #', 'aura-suite' ) + String( row.id || '—' ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>🔢 VIN / Serie:</span><strong>' + escHtml( row.vin || 'N/D' ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>📱 ' + escHtml( __( 'Código QR:', 'aura-suite' ) ) + '</span><strong>' + escHtml( qrTxt ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>📅 ' + escHtml( __( 'Fecha alta:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtVehDate( row.created_at ) ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>🕒 ' + escHtml( __( 'Actualizado:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtVehDate( row.updated_at ) ) + '</strong></div>'
            + '</div>'
            + '</div>';
    }

    function getVehicleFallbackPhotoUrl( row ) {
        if ( ! row ) { return ''; }
        if ( $.isArray( row.photo_urls ) && row.photo_urls.length ) {
            var firstUrlObj = row.photo_urls[0];
            if ( typeof firstUrlObj === 'object' && firstUrlObj && firstUrlObj.url ) {
                return firstUrlObj.url;
            }
            if ( typeof firstUrlObj === 'string' && firstUrlObj ) {
                return firstUrlObj;
            }
        }
        var photosArr = $.isArray( row.photos ) ? row.photos : parseJsonSafe( row.photos, [] );
        if ( $.isArray( photosArr ) && photosArr.length ) {
            var first = photosArr[0];
            if ( typeof first === 'object' && first && first.url ) {
                return first.url;
            }
            if ( typeof first === 'string' && /^https?:\/\//i.test( first ) ) {
                return first;
            }
        }
        return '';
    }

    function buildVehicleSpecTipCard( row ) {
        var title    = formatVehicleName( row.brand, row.model ) || ( row.plate || __( 'Vehículo', 'aura-suite' ) );
        var thumb    = row.photo_thumb_url || row.photo_url || getVehicleFallbackPhotoUrl( row );
        var typeLbl  = TXT.type[ row.type ] || row.type || '—';
        var fuelLbl  = TXT.fuel[ row.fuel_type ] || row.fuel_type || '—';
        var transLbl = TXT.transmission[ row.transmission ] || row.transmission || '—';
        var photoCnt = ( row.photo_url ? 1 : 0 ) + ( $.isArray( row.photo_urls ) ? row.photo_urls.length : 0 );

        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-avatar-large">'
            +     ( thumb ? '<img src="' + escHtml( thumb ) + '" alt="' + escHtml( title ) + '">' : '🚗' )
            +   '</div>'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">' + escHtml( title ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( [ row.year, row.color ].filter( Boolean ).join( ' • ' ) || ( __( 'Marca: ', 'aura-suite' ) + ( row.brand || '—' ) ) ) + '</div>'
            +     '<div class="aura-tip-badges">'
            +       '<span class="aura-tip-badge aura-tip-badge--company">' + escHtml( typeLbl ) + '</span>'
            +       '<span class="aura-tip-badge aura-tip-badge--role">' + escHtml( fuelLbl ) + '</span>'
            +     '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>⚙️ ' + escHtml( __( 'Transmisión:', 'aura-suite' ) ) + '</span><strong>' + escHtml( transLbl ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>🎨 ' + escHtml( __( 'Color / Año:', 'aura-suite' ) ) + '</span><strong>' + escHtml( [ row.color || 'N/D', row.year || 'N/D' ].join( ' • ' ) ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>🖼️ ' + escHtml( __( 'Galería:', 'aura-suite' ) ) + '</span><strong>' + escHtml( String( photoCnt ) + ' ' + __( 'foto(s)', 'aura-suite' ) ) + '</strong></div>'
            +   ( row.notes ? '<div class="aura-tip-row"><span>📝 ' + escHtml( __( 'Notas:', 'aura-suite' ) ) + '</span><strong>' + escHtml( String( row.notes ).slice( 0, 75 ) + ( String( row.notes ).length > 75 ? '…' : '' ) ) + '</strong></div>' : '' )
            + '</div>'
            + '</div>';
    }

    function buildStatusTipCard( row ) {
        var statusLbl   = TXT.status[ row.status ] || row.status || '—';
        var statusHints = {
            available:   __( 'Listo para asignar a salidas o rentas.', 'aura-suite' ),
            rented:      __( 'Actualmente asignado en una salida activa.', 'aura-suite' ),
            maintenance: __( 'En taller / revisión preventiva o correctiva.', 'aura-suite' ),
            unavailable: __( 'Dado de baja o inhabilitado operativamente.', 'aura-suite' ),
        };
        var unavailInfo = parseJsonSafe( row.unavailable_info, null );
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">🚦 ' + escHtml( __( 'Estado: ', 'aura-suite' ) + statusLbl ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( statusHints[ row.status ] || '' ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>🪪 ' + escHtml( __( 'Unidad:', 'aura-suite' ) ) + '</span><strong>' + escHtml( row.plate || '—' ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>🔔 ' + escHtml( __( 'Alerta serv.:', 'aura-suite' ) ) + '</span><strong>' + escHtml( Number( row.maintenance_alert_sent || 0 ) ? __( 'Notificada', 'aura-suite' ) : __( 'Normal', 'aura-suite' ) ) + '</strong></div>'
            +   ( unavailInfo && unavailInfo.reason ? '<div class="aura-tip-row"><span>⛔ ' + escHtml( __( 'Motivo baja:', 'aura-suite' ) ) + '</span><strong>' + escHtml( unavailInfo.reason ) + '</strong></div>' : '' )
            +   ( row.notes ? '<div class="aura-tip-row"><span>📝 ' + escHtml( __( 'Observaciones:', 'aura-suite' ) ) + '</span><strong>' + escHtml( String( row.notes ).slice( 0, 70 ) + ( String( row.notes ).length > 70 ? '…' : '' ) ) + '</strong></div>' : '' )
            + '</div>'
            + '</div>';
    }

    function buildTypeTipCard( row ) {
        var typeLbl  = TXT.type[ row.type ] || row.type || '—';
        var fuelLbl  = TXT.fuel[ row.fuel_type ] || row.fuel_type || '—';
        var transLbl = TXT.transmission[ row.transmission ] || row.transmission || '—';
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">🚘 ' + escHtml( __( 'Tipo: ', 'aura-suite' ) + typeLbl ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( __( 'Especificación técnica del tren motriz', 'aura-suite' ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>⛽ ' + escHtml( __( 'Combustible:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fuelLbl ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>⚙️ ' + escHtml( __( 'Transmisión:', 'aura-suite' ) ) + '</span><strong>' + escHtml( transLbl ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>💵 ' + escHtml( __( 'Tarifa / km:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtCurrency( row.rate_per_km ) ) + '</strong></div>'
            + '</div>'
            + '</div>';
    }

    function buildKmTipCard( row ) {
        var mileage   = Number( row.mileage || 0 );
        var nextMaint = Number( row.next_maintenance_km || 0 );
        var deltaTxt  = __( 'Sin umbral definido', 'aura-suite' );
        if ( nextMaint > 0 ) {
            var diff = nextMaint - mileage;
            deltaTxt = diff <= 0
                ? ( '⚠️ ' + __( 'Vencido +', 'aura-suite' ) + Math.abs( diff ).toLocaleString() + ' km' )
                : ( __( 'Faltan ', 'aura-suite' ) + diff.toLocaleString() + ' km' );
        }
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">📏 ' + escHtml( __( 'Kilometraje: ', 'aura-suite' ) + mileage.toLocaleString() + ' km' ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( __( 'Odómetro, tarifa y control de mantenimiento', 'aura-suite' ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>💵 ' + escHtml( __( 'Tarifa por km:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtCurrency( row.rate_per_km ) ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>🔧 ' + escHtml( __( 'Próximo servicio:', 'aura-suite' ) ) + '</span><strong>' + escHtml( nextMaint > 0 ? nextMaint.toLocaleString() + ' km' : __( 'No programado', 'aura-suite' ) ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>📊 ' + escHtml( __( 'Margen servicio:', 'aura-suite' ) ) + '</span><strong>' + escHtml( deltaTxt ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>🔔 ' + escHtml( __( 'Alerta serv.:', 'aura-suite' ) ) + '</span><strong>' + escHtml( Number( row.maintenance_alert_sent || 0 ) ? __( 'Enviada', 'aura-suite' ) : __( 'Pendiente / Normal', 'aura-suite' ) ) + '</strong></div>'
            + '</div>'
            + '</div>';
    }

    function buildAreasTipCard( row ) {
        var areasList = ( row.areas && row.areas.length ) ? row.areas : [];
        var primary   = areasList.length ? areasList[0].name : __( 'Sin áreas', 'aura-suite' );
        var allNames  = areasList.length ? $.map( areasList, function ( a ) { return a.name; } ).join( ', ' ) : '—';
        var transfers = parseJsonSafe( row.transfer_history, [] );
        var lastTr    = ( $.isArray( transfers ) && transfers.length ) ? transfers[ transfers.length - 1 ] : null;
        var lastTrTxt = lastTr ? ( ( lastTr.from_area_name || ( '#' + ( lastTr.from_area || '?' ) ) ) + ' → ' + ( lastTr.to_area_name || ( '#' + ( lastTr.to_area || '?' ) ) ) ) : '';

        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">🏢 ' + escHtml( __( 'Áreas Asignadas (', 'aura-suite' ) + areasList.length + ')' ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( __( 'Control de acceso y pertenencia operativa', 'aura-suite' ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>★ ' + escHtml( __( 'Área principal:', 'aura-suite' ) ) + '</span><strong>' + escHtml( primary ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>📋 ' + escHtml( __( 'Todas:', 'aura-suite' ) ) + '</span><strong>' + escHtml( allNames ) + '</strong></div>'
            +   ( lastTrTxt ? '<div class="aura-tip-row"><span>🔀 ' + escHtml( __( 'Últ. transferencia:', 'aura-suite' ) ) + '</span><strong>' + escHtml( lastTrTxt ) + '</strong></div>' : '' )
            + '</div>'
            + '</div>';
    }

    function buildHistoryDateTipCard( trip ) {
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">🕒 ' + escHtml( __( 'Salida #', 'aura-suite' ) + String( trip.id || '—' ) ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( fmtVehDate( trip.departure_datetime ) + ( trip.return_datetime ? ' → ' + fmtVehDate( trip.return_datetime ) : ' • ' + __( 'En curso', 'aura-suite' ) ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>🚀 ' + escHtml( __( 'Salida:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtVehDate( trip.departure_datetime ) ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>🏁 ' + escHtml( __( 'Retorno:', 'aura-suite' ) ) + '</span><strong>' + escHtml( trip.return_datetime ? fmtVehDate( trip.return_datetime ) : __( 'Pendiente', 'aura-suite' ) ) + '</strong></div>'
            +   ( trip.cancellation_reason ? '<div class="aura-tip-row"><span>⛔ ' + escHtml( __( 'Cancelación:', 'aura-suite' ) ) + '</span><strong>' + escHtml( trip.cancellation_reason ) + '</strong></div>' : '' )
            + '</div>'
            + '</div>';
    }

    function buildHistoryPersonTipCard( trip, responsableName ) {
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-avatar-large">' + ( trip.contact_avatar ? '<img src="' + escHtml( trip.contact_avatar ) + '" alt="' + escHtml( responsableName ) + '">' : '👤' ) + '</div>'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">' + escHtml( responsableName ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( trip.contact_category || __( 'Responsable / Cliente', 'aura-suite' ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   ( trip.client_phone || trip.maint_contact ? '<div class="aura-tip-row"><span>📞 ' + escHtml( __( 'Teléfono:', 'aura-suite' ) ) + '</span><strong>' + escHtml( trip.client_phone || trip.maint_contact ) + '</strong></div>' : '' )
            +   ( trip.client_email ? '<div class="aura-tip-row"><span>✉️ ' + escHtml( __( 'Correo:', 'aura-suite' ) ) + '</span><strong>' + escHtml( trip.client_email ) + '</strong></div>' : '' )
            +   ( trip.assigned_to_name ? '<div class="aura-tip-row"><span>👷 ' + escHtml( __( 'Usuario asignado:', 'aura-suite' ) ) + '</span><strong>' + escHtml( trip.assigned_to_name ) + '</strong></div>' : '' )
            +   '<div class="aura-tip-row"><span>✍️ ' + escHtml( __( 'Registrado por:', 'aura-suite' ) ) + '</span><strong>' + escHtml( trip.created_by_name || '—' ) + '</strong></div>'
            + '</div>'
            + '</div>';
    }

    function buildHistoryRouteTipCard( trip ) {
        var detail = trip.maint_description || trip.trip_description || trip.purpose || trip.destination || '—';
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">📍 ' + escHtml( trip.destination || __( 'Ruta y Detalle', 'aura-suite' ) ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( trip.purpose || __( 'Detalle operativo de la salida', 'aura-suite' ) ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>📝 ' + escHtml( __( 'Descripción:', 'aura-suite' ) ) + '</span><strong>' + escHtml( String( detail ).slice( 0, 90 ) + ( String( detail ).length > 90 ? '…' : '' ) ) + '</strong></div>'
            +   ( trip.area_name ? '<div class="aura-tip-row"><span>🏢 ' + escHtml( __( 'Área de uso:', 'aura-suite' ) ) + '</span><strong>' + escHtml( trip.area_name ) + '</strong></div>' : '' )
            + '</div>'
            + '</div>';
    }

    function buildHistoryOdoTipCard( trip ) {
        var fuelOut = ( trip.departure_fuel !== null && trip.departure_fuel !== undefined ) ? ( String( trip.departure_fuel ) + '%' ) : '—';
        var fuelIn  = ( trip.return_fuel !== null && trip.return_fuel !== undefined ) ? ( String( trip.return_fuel ) + '%' ) : '—';
        return '<div class="aura-tip-card">'
            + '<div class="aura-tip-card-header">'
            +   '<div class="aura-tip-info">'
            +     '<div class="aura-tip-title">🛣️ ' + escHtml( __( 'Odómetro y Combustible', 'aura-suite' ) ) + '</div>'
            +     '<div class="aura-tip-subtitle">' + escHtml( Number( trip.km_traveled || 0 ).toLocaleString() + ' km recorridos' ) + '</div>'
            +   '</div>'
            + '</div>'
            + '<div class="aura-tip-card-body">'
            +   '<div class="aura-tip-row"><span>📏 ' + escHtml( __( 'Odómetro:', 'aura-suite' ) ) + '</span><strong>' + escHtml( Number( trip.departure_odometer || 0 ).toLocaleString() + ' → ' + ( trip.return_odometer ? Number( trip.return_odometer ).toLocaleString() : '—' ) ) + '</strong></div>'
            +   '<div class="aura-tip-row"><span>⛽ ' + escHtml( __( 'Combustible:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fuelOut + ' → ' + fuelIn ) + '</strong></div>'
            +   ( trip.total_expenses && Number( trip.total_expenses ) > 0 ? '<div class="aura-tip-row"><span>🧾 ' + escHtml( __( 'Gastos:', 'aura-suite' ) ) + '</span><strong>' + escHtml( fmtCurrency( trip.total_expenses ) ) + '</strong></div>' : '' )
            + '</div>'
            + '</div>';
    }

    function initTable() {
        _table = $( '#aura-veh-table' ).DataTable( {
            language : {
                emptyTable : TXT.no_results,
                loadingRecords: TXT.loading,
                search     : '',
                searchPlaceholder: '',
                paginate   : { first: '«', last: '»', previous: '‹', next: '›' },
                info       : __( '_TOTAL_ vehículos', 'aura-suite' ),
                infoEmpty  : __( '0 vehículos', 'aura-suite' ),
                infoFiltered: __( '(filtrado de _MAX_ total)', 'aura-suite' ),
                lengthMenu : __( 'Mostrar _MENU_ por página', 'aura-suite' ),
            },
            dom      : '<"aura-dt-top"li>rt<"aura-dt-bottom"p>',
            columns  : [
                { data: null, orderable: false, render: renderThumb, width: '92px', responsivePriority: 1 },
                { data: 'plate', render: renderPlate, responsivePriority: 1 },
                { data: null, render: renderBrandModel, responsivePriority: 1 },
                { data: 'status', render: function ( v, t, r ) { return t === 'display' ? '<span class="aura-tip-target" data-aura-tooltip="' + escAttr( buildStatusTipCard( r ) ) + '">' + badge( v ) + '</span>' : ( v || '' ); }, responsivePriority: 2 },
                { data: 'type', render: function ( v, t, r ) { return t === 'display' ? '<span class="aura-tip-target" data-aura-tooltip="' + escAttr( buildTypeTipCard( r ) ) + '">' + escHtml( TXT.type[ v ] || v ) + '</span>' : ( v || '' ); }, responsivePriority: 10000 },
                { data: 'mileage', render: renderMileage, responsivePriority: 10000 },
                { data: null, render: renderAreas, responsivePriority: 10000 },
                { data: null, orderable: false, render: renderActions, responsivePriority: 1 },
            ],
            order         : [ [ 1, 'asc' ] ],
            pageLength    : 20,
            lengthMenu    : [ 10, 20, 50, 100 ],
            searching     : false,  // búsqueda manual via filtros
            paging        : true,
            info          : true,
            responsive    : true,
            autoWidth     : false,
        } );
    }

    function renderThumb( row ) {
        // Preferir foto principal (Cropper.js) luego galería legacy vía portal global #aura-global-tooltip
        var thumb = row.photo_thumb_url || row.photo_url || getVehicleFallbackPhotoUrl( row );
        var full  = row.photo_url || thumb;
        if ( ! thumb ) {
            return '<span class="aura-veh-no-thumb" aria-hidden="true"><span class="dashicons dashicons-car"></span></span>';
        }
        var title = $.trim( row.plate || '' ) || __( 'Vehículo', 'aura-suite' );
        var sub   = $.trim( ( row.brand || '' ) + ' ' + ( row.model || '' ) + ( row.year ? ' (' + row.year + ')' : '' ) );
        var cardHtml = '<div class="aura-floating-img-card aura-veh-floating-card">'
            + '<img src="' + escHtml( full ) + '" alt="' + escHtml( title ) + '">'
            + '<span class="aura-floating-img-title">' + escHtml( title ) + '</span>'
            + ( sub ? '<span class="aura-floating-img-sub">' + escHtml( sub ) + '</span>' : '' )
            + '</div>';
        return '<div class="aura-tooltip-wrap aura-table-thumb-wrap">'
             + '<div class="aura-table-thumb-preview aura-img-preview-trigger aura-veh-thumb-trigger"'
             +   ' data-img-url="' + escHtml( full ) + '"'
             +   ' data-preview-title="' + escHtml( title ) + '"'
             +   ' data-aura-tooltip="' + escAttr( cardHtml ) + '"'
             +   ' title="">'
             +   '<img src="' + escHtml( thumb ) + '" class="aura-thumb" alt="' + escHtml( title ) + '">'
             + '</div>'
             + '</div>';
    }

    function renderPlate( val, type, row ) {
        if ( type !== 'display' ) return val || '';
        return '<span class="aura-veh-plate-pill aura-tip-target" data-aura-tooltip="' + escAttr( buildPlateTipCard( row ) ) + '">'
             + escHtml( val || '—' )
             + '</span>';
    }

    function renderBrandModel( row, type ) {
        var name = formatVehicleName( row.brand, row.model );
        if ( type !== 'display' ) return name;
        return '<div class="aura-veh-model-cell aura-tip-target" data-aura-tooltip="' + escAttr( buildVehicleSpecTipCard( row ) ) + '">'
             + '<strong>' + escHtml( name || '—' ) + '</strong>'
             + ( row.year || row.color ? '<small>' + escHtml( [ row.year, row.color ].filter( Boolean ).join( ' • ' ) ) + '</small>' : '' )
             + '</div>';
    }

    function renderMileage( val, type, row ) {
        var km = Number( val || 0 );
        if ( type !== 'display' ) return km;
        var nextMaint = Number( row.next_maintenance_km || 0 );
        var hintHtml  = '';
        if ( nextMaint > 0 ) {
            var remaining = nextMaint - km;
            if ( remaining <= 0 ) {
                hintHtml = '<span class="aura-veh-km-tag is-overdue">⚠️ +' + escHtml( Math.abs( remaining ).toLocaleString() ) + ' km</span>';
            } else if ( remaining <= 500 ) {
                hintHtml = '<span class="aura-veh-km-tag is-soon">🔧 ' + escHtml( remaining.toLocaleString() ) + ' km</span>';
            }
        }
        return '<div class="aura-veh-km-cell aura-tip-target" data-aura-tooltip="' + escAttr( buildKmTipCard( row ) ) + '">'
             + '<strong>' + escHtml( km.toLocaleString() ) + ' km</strong>'
             + hintHtml
             + '</div>';
    }

    function renderAreas( row ) {
        var badges = [];
        if ( row.ownership_scope === 'personal' ) {
            badges.push( '<span class="badge aura-veh-vis-badge is-personal" title="' + escHtml( __( 'Vehículo personal privado', 'aura-suite' ) ) + '">🔒 ' + escHtml( __( 'Personal', 'aura-suite' ) ) + ( row.owner_user_name ? ': ' + escHtml( row.owner_user_name ) : '' ) + '</span>' );
        } else if ( row.visibility_mode === 'selected_only' ) {
            badges.push( '<span class="badge aura-veh-vis-badge is-restricted" title="' + escHtml( __( 'Visible solo para usuarios seleccionados y propietario', 'aura-suite' ) ) + '">🔐 ' + escHtml( __( 'Restringido', 'aura-suite' ) ) + ( Number( row.authorized_user_count || 0 ) > 0 ? ' (' + Number( row.authorized_user_count ) + ')' : '' ) + '</span>' );
        }

        if ( row.areas && row.areas.length ) {
            var areaBadges = row.areas.map( function ( a ) {
                var bg = a.color || '#64748b';
                return '<span class="badge aura-veh-area-badge" style="background:' + escHtml( bg ) + ';color:#fff;">' + escHtml( a.name ) + '</span>';
            } ).join( ' ' );
            badges.push( '<div class="aura-tip-target" data-aura-tooltip="' + escAttr( buildAreasTipCard( row ) ) + '">' + areaBadges + '</div>' );
        } else if ( ! badges.length ) {
            return '<em class="aura-veh-muted-empty">' + escHtml( __( 'Sin áreas', 'aura-suite' ) ) + '</em>';
        }

        return '<div class="aura-veh-areas-vis-cell">' + badges.join( ' ' ) + '</div>';
    }

    function renderActions( row ) {
        var html  = '<div class="aura-veh-actions">';
        var id    = row.id;
        var qrIcon = CFG.qrIconUrl ? '<span class="aura-veh-qr-icon" aria-hidden="true" style="--qr-icon-url:url(' + escHtml( CFG.qrIconUrl ) + ')"></span>' : '<span class="dashicons dashicons-share"></span>';

        html += '<button class="btn btn-sm aura-veh-action aura-veh-action--view" data-action="view" data-id="' + id + '" title="' + escHtml( __( 'Ver detalle', 'aura-suite' ) ) + '"><span class="dashicons dashicons-visibility"></span></button> ';
        html += '<button class="btn btn-sm aura-veh-action aura-veh-action--docs" data-action="documents" data-id="' + id + '" data-plate="' + escHtml( row.plate ) + '" data-name="' + escHtml( row.brand + ' ' + row.model ) + '" title="' + escHtml( __( 'Expediente y Comprobantes (Drive / Local)', 'aura-suite' ) ) + '"><span class="dashicons dashicons-media-document"></span></button> ';

        if ( CFG.canEdit ) {
            html += '<button class="btn btn-sm aura-veh-action aura-veh-action--edit" data-action="edit" data-id="' + id + '" title="' + escHtml( __( 'Editar', 'aura-suite' ) ) + '"><span class="dashicons dashicons-edit"></span></button> ';
            html += '<button class="btn btn-sm aura-veh-action aura-veh-action--areas" data-action="areas" data-id="' + id + '" title="' + escHtml( __( 'Áreas', 'aura-suite' ) ) + '"><span class="dashicons dashicons-networking"></span></button> ';
            html += '<button class="btn btn-sm aura-veh-action aura-veh-action--users" data-action="users" data-id="' + id + '" title="' + escHtml( __( 'Usuarios autorizados (ACL)', 'aura-suite' ) ) + '"><span class="dashicons dashicons-admin-users"></span></button> ';
            html += '<button class="btn btn-sm aura-veh-action aura-veh-action--photos" data-action="photos" data-id="' + id + '" title="' + escHtml( __( 'Fotos', 'aura-suite' ) ) + '"><span class="dashicons dashicons-format-image"></span></button> ';

            if ( row.status !== 'unavailable' ) {
                html += '<button class="btn btn-sm aura-veh-action aura-veh-action--unavailable" data-action="unavailable" data-id="' + id + '" title="' + escHtml( __( 'Dar de baja', 'aura-suite' ) ) + '"><span class="dashicons dashicons-remove"></span></button> ';
            } else {
                html += '<button class="btn btn-sm aura-veh-action aura-veh-action--restore" data-action="restore" data-id="' + id + '" title="' + escHtml( __( 'Restaurar', 'aura-suite' ) ) + '"><span class="dashicons dashicons-update"></span></button> ';
            }

            if ( row.areas && row.areas.length > 1 ) {
                html += '<button class="btn btn-sm aura-veh-action aura-veh-action--transfer" data-action="transfer" data-id="' + id + '" title="' + escHtml( __( 'Transferir', 'aura-suite' ) ) + '"><span class="dashicons dashicons-migrate"></span></button> ';
            }
        }

        // Botón QR (siempre visible para quienes pueden editar)
        if ( CFG.canEdit ) {
            html += '<button class="btn btn-sm aura-veh-action aura-veh-action--qr" data-action="qr" data-id="' + id + '" data-plate="' + escHtml( row.plate ) + '" data-name="' + escHtml( row.brand + ' ' + row.model ) + '" title="' + escHtml( __( 'Código QR', 'aura-suite' ) ) + '">' + qrIcon + '</button> ';
        }

        if ( CFG.canDelete ) {
            html += '<button class="btn btn-sm aura-veh-action aura-veh-action--delete" data-action="delete" data-id="' + id + '" title="' + escHtml( __( 'Eliminar', 'aura-suite' ) ) + '"><span class="dashicons dashicons-trash"></span></button>';
        }

        html += '</div>';
        return html;
    }

    // ── Cargar / recargar tabla ───────────────────────────────────

    function loadVehicles() {
        if ( ! _table ) { return; }
        var params = $.param( {
            search   : _filters.search,
            status   : _filters.status,
            type     : _filters.type,
            area_id  : _filters.area_id,
            per_page : 200,
        } );

        api( API + '?' + params, 'GET' ).done( function ( res ) {
            var data = res.items || [];

            // Normalizar photos como array de objetos {filename, url} cuando no viene pre-resuelto
            $.each( data, function ( i, v ) {
                if ( typeof v.photos === 'string' ) {
                    v.photos = parseJsonSafe( v.photos, [] );
                }
                if ( $.isArray( v.photos ) && v.photos.length && typeof v.photos[0] === 'string' ) {
                    if ( $.isArray( v.photo_urls ) && v.photo_urls.length ) {
                        v.photos = v.photo_urls;
                    } else {
                        v.photos = $.map( v.photos, function ( f ) {
                            return { filename: f, url: f };
                        } );
                    }
                }
            } );

            _table.clear().rows.add( data ).draw();
        } ).fail( function () {
            showToast( TXT.error, 'error' );
        } );
    }

    // ── Cargar áreas disponibles (una vez) ───────────────────────

    function loadAreasDropdown( $select, selectedIds ) {
        selectedIds = selectedIds || [];
        if ( _allAreas.length ) {
            fillAreaSelect( $select, selectedIds );
            return;
        }
        api( CFG.apiBase + 'vehicles/areas-dropdown', 'GET' ).done( function ( res ) {
            _allAreas = res.items || [];
            fillAreaSelect( $select, selectedIds );
        } );
    }

    function fillAreaSelect( $select, selectedIds ) {
        $select.empty().append( '<option value="">' + escHtml( __( '— Seleccionar área —', 'aura-suite' ) ) + '</option>' );
        $.each( _allAreas, function ( i, a ) {
            var opt = $( '<option>' ).val( a.id ).text( a.name );
            if ( $.inArray( a.id, selectedIds ) >= 0 ) opt.prop( 'selected', true );
            $select.append( opt );
        } );
    }

    // ══════════════════════════════════════════════════════════════
    // MODALES — helpers genéricos
    // ══════════════════════════════════════════════════════════════

    var _vehBackdropMouseDown = false;

    function showModalSkeleton( idOrEl, opts ) {
        if ( ! window.AuraUI || typeof window.AuraUI.showModalSkeleton !== 'function' ) {
            return;
        }
        var el = ( typeof idOrEl === 'string' ) ? $( idOrEl )[0] : ( idOrEl && idOrEl.jquery ? idOrEl[0] : idOrEl );
        if ( el ) {
            window.AuraUI.showModalSkeleton( el, opts || {} );
        }
    }

    function hideModalSkeleton( idOrEl ) {
        if ( ! window.AuraUI || typeof window.AuraUI.hideModalSkeleton !== 'function' ) {
            return;
        }
        var el = ( typeof idOrEl === 'string' ) ? $( idOrEl )[0] : ( idOrEl && idOrEl.jquery ? idOrEl[0] : idOrEl );
        if ( el ) {
            window.AuraUI.hideModalSkeleton( el );
        }
    }

    function revealViewBodyWithSkeleton( $modal, $body, html ) {
        var $skel = $body.children( '.aura-modal-skeleton' ).detach();
        $body.empty();
        if ( $skel.length ) {
            $body.append( $skel );
        }
        var $wrap = $( '<div class="aura-veh-view-content-wrap aura-modal-content-hidden" data-aura-hidden-by-skeleton="true"></div>' ).html( html );
        $body.append( $wrap );
        hideModalSkeleton( $modal );
    }

    function resetModalSkeletonState( $m ) {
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

    function openModal( id, skeletonOpts ) {
        var $m = $( id );
        if ( ! $m.length ) { return; }
        resetModalSkeletonState( $m );
        $m.css( 'display', 'flex' );
        $( 'body' ).addClass( 'aura-veh-modal-open' );

        if ( $m.attr( 'data-aura-skeleton' ) !== 'off' ) {
            showModalSkeleton( $m, skeletonOpts || {} );
        }
    }

    function closeModal( id ) {
        var $m = $( id );
        $m.hide();
        resetModalSkeletonState( $m );
        if ( ! $( '.aura-veh-modal:visible' ).length ) {
            $( 'body' ).removeClass( 'aura-veh-modal-open' );
        }
    }

    function closeNestedModal( $modal ) {
        if ( ! $modal || ! $modal.length ) {
            return;
        }
        $modal.hide();
        resetModalSkeletonState( $modal );
        if ( $modal.is( '#aura-veh-modal-doc-preview' ) ) {
            $( '#aura-veh-doc-preview-body' ).empty();
        }
        if ( $modal.is( '#aura-veh-modal-lightbox' ) ) {
            $( '#aura-veh-lightbox-img' ).attr( 'src', '' );
        }
        if ( ! $( '.aura-veh-modal:visible' ).length ) {
            $( 'body' ).removeClass( 'aura-veh-modal-open' );
        }
    }

    function closeAllModals() {
        $( '.aura-veh-modal' ).each( function () {
            $( this ).hide();
            resetModalSkeletonState( $( this ) );
        } );
        $( 'body' ).removeClass( 'aura-veh-modal-open' );
        $( '#aura-veh-doc-preview-body' ).empty();
        // Limpiar cropper si el modal de crop se cierra por esta vía
        if ( _cropperInst ) {
            _cropperInst.destroy();
            _cropperInst = null;
        }

        _lightboxImages = [];
        _lightboxIndex  = 0;
        $( '#aura-veh-lightbox-img' ).attr( 'src', '' );
        $( '#aura-veh-lightbox-thumbs' ).empty();
    }

    // ══════════════════════════════════════════════════════════════
    // MODAL: Ver detalle
    // ══════════════════════════════════════════════════════════════

    function openViewModal( vehicleId ) {
        var $modal         = $( '#aura-veh-modal-view' );
        var $body          = $modal.find( '#aura-veh-view-body' );
        var $headerActions = $modal.find( '#aura-veh-view-header-actions' );

        $headerActions.empty();
        $body.empty();
        openModal( '#aura-veh-modal-view', { async: true, type: 'view' } );

        api( API + '/' + vehicleId, 'GET' ).done( function ( v ) {
            var vehicleName   = ( ( v.brand || '' ) + ' ' + ( v.model || '' ) ).trim();
            var rawFirstPhoto = ( v.photo_urls && v.photo_urls.length ) ? v.photo_urls[0] : '';
            var firstGallery  = ( rawFirstPhoto && typeof rawFirstPhoto === 'object' ) ? ( rawFirstPhoto.url || '' ) : ( rawFirstPhoto || '' );
            var heroPhoto     = v.photo_url || firstGallery;

            // Construir galería única para navegación en lightbox
            var gallery = [];
            if ( v.photo_url ) {
                gallery.push( v.photo_url );
            }
            if ( $.isArray( v.photo_urls ) && v.photo_urls.length ) {
                $.each( v.photo_urls, function ( i, item ) {
                    var imgUrl = ( item && typeof item === 'object' ) ? ( item.url || '' ) : ( item || '' );
                    if ( imgUrl ) {
                        gallery.push( imgUrl );
                    }
                } );
            }
            _lightboxImages = gallery.filter( function ( url, idx, arr ) {
                return arr.indexOf( url ) === idx;
            } );
            _lightboxIndex = 0;
            renderLightboxThumbs();

            // Acciones rápidas en cabecera
            if ( CFG.canEdit ) {
                $headerActions.html(
                    '<button type="button" class="btn btn-sm btn-glass aura-veh-view-qbtn" data-action="edit" data-id="' + escHtml( v.id ) + '"><span class="dashicons dashicons-edit"></span> ' + escHtml( __( 'Editar', 'aura-suite' ) ) + '</button>'
                    + '<button type="button" class="btn btn-sm btn-glass aura-veh-view-qbtn" data-action="documents" data-id="' + escHtml( v.id ) + '" data-plate="' + escHtml( v.plate || '' ) + '" data-name="' + escHtml( vehicleName ) + '"><span class="dashicons dashicons-media-document"></span> ' + escHtml( __( 'Comprobantes', 'aura-suite' ) ) + '</button>'
                    + '<button type="button" class="btn btn-sm btn-glass aura-veh-view-qbtn" data-action="photos" data-id="' + escHtml( v.id ) + '"><span class="dashicons dashicons-format-image"></span> ' + escHtml( __( 'Fotos', 'aura-suite' ) ) + '</button>'
                    + '<button type="button" class="btn btn-sm btn-glass aura-veh-view-qbtn" data-action="areas" data-id="' + escHtml( v.id ) + '"><span class="dashicons dashicons-networking"></span> ' + escHtml( __( 'Áreas', 'aura-suite' ) ) + '</button>'
                    + '<button type="button" class="btn btn-sm btn-glass aura-veh-view-qbtn" data-action="users" data-id="' + escHtml( v.id ) + '"><span class="dashicons dashicons-admin-users"></span> ' + escHtml( __( 'Usuarios', 'aura-suite' ) ) + '</button>'
                    + '<button type="button" class="btn btn-sm btn-glass aura-veh-view-qbtn" data-action="qr" data-id="' + escHtml( v.id ) + '" data-plate="' + escHtml( v.plate || '' ) + '" data-name="' + escHtml( vehicleName ) + '"><span class="dashicons dashicons-smartphone"></span> QR</button>'
                );
            } else {
                $headerActions.html(
                    '<button type="button" class="btn btn-sm btn-glass aura-veh-view-qbtn" data-action="documents" data-id="' + escHtml( v.id ) + '" data-plate="' + escHtml( v.plate || '' ) + '" data-name="' + escHtml( vehicleName ) + '"><span class="dashicons dashicons-media-document"></span> ' + escHtml( __( 'Comprobantes', 'aura-suite' ) ) + '</button>'
                );
            }

            var scopeLabels = {
                company:  __( 'Empresa', 'aura-suite' ),
                area:     __( 'Área', 'aura-suite' ),
                personal: __( 'Personal / Privado', 'aura-suite' )
            };
            var visLabels = {
                inherit:       __( 'Heredado por áreas', 'aura-suite' ),
                selected_only: __( 'Solo usuarios seleccionados', 'aura-suite' )
            };
            var ownerViewHtml = '';
            if ( v.owner_user_name ) {
                ownerViewHtml = '<span class="aura-veh-view-user-pill">'
                    + renderUserAvatarHtml( v.owner_user_avatar || '', v.owner_user_name, 'sm' )
                    + '<span>' + escHtml( v.owner_user_name ) + '</span>'
                    + '</span>';
            }
            var authUsersArr  = $.isArray( v.authorized_users ) ? v.authorized_users : [];
            var authUsersList = '';
            if ( authUsersArr.length ) {
                var shownAuth = authUsersArr.slice( 0, 8 ).map( function ( u ) {
                    var uName = u.display_name || u.user_login || ( '#' + u.user_id );
                    return '<span class="aura-veh-view-user-pill">'
                        + renderUserAvatarHtml( u.avatar_url || '', uName, 'sm' )
                        + '<span>' + escHtml( uName ) + '</span>'
                        + '</span>';
                } ).join( '' );
                if ( authUsersArr.length > 8 ) {
                    shownAuth += '<span class="aura-veh-view-user-pill">+' + escHtml( String( authUsersArr.length - 8 ) ) + '</span>';
                }
                authUsersList = '<div class="aura-veh-view-user-chips">' + shownAuth + '</div>';
            }

            var areas = ( v.areas || [] ).map( function ( a, idx ) {
                var color = a.color || '#64748b';
                return '<span class="aura-veh-view-chip" style="background:' + escHtml( color ) + ';">'
                     + ( idx === 0 ? '★ ' : '' ) + escHtml( a.name )
                     + '</span>';
            } ).join( '' );

            var unavailInfo = parseJsonSafe( v.unavailable_info, null );
            var transfers   = parseJsonSafe( v.transfer_history, [] );
            if ( ! $.isArray( transfers ) ) { transfers = []; }

            var mileage    = Number( v.mileage || 0 );
            var nextMaint  = Number( v.next_maintenance_km || 0 );
            var maintState = __( 'No programado', 'aura-suite' );
            var maintClass = 'is-neutral';
            if ( nextMaint > 0 ) {
                var diffKm = nextMaint - mileage;
                if ( diffKm <= 0 ) {
                    maintState = nextMaint.toLocaleString() + ' km (' + __( 'Vencido +', 'aura-suite' ) + Math.abs( diffKm ).toLocaleString() + ' km)';
                    maintClass = 'is-danger';
                } else if ( diffKm <= 500 ) {
                    maintState = nextMaint.toLocaleString() + ' km (' + __( 'Faltan ', 'aura-suite' ) + diffKm.toLocaleString() + ' km)';
                    maintClass = 'is-warning';
                } else {
                    maintState = nextMaint.toLocaleString() + ' km (' + __( 'En ', 'aura-suite' ) + diffKm.toLocaleString() + ' km)';
                    maintClass = 'is-ok';
                }
            }

            var galleryStrip = '';
            if ( _lightboxImages.length > 1 ) {
                galleryStrip = '<div class="aura-veh-view-gallery">';
                $.each( _lightboxImages, function ( idx, gUrl ) {
                    galleryStrip += '<button type="button" class="aura-veh-view-gallery-thumb aura-veh-view-photo-img" data-full="' + escHtml( gUrl ) + '" data-index="' + idx + '" title="' + escHtml( __( 'Ampliar foto ', 'aura-suite' ) + ( idx + 1 ) ) + '">'
                                  + '<img src="' + escHtml( gUrl ) + '" alt="' + escHtml( vehicleName ) + '">'
                                  + '</button>';
                } );
                galleryStrip += '</div>';
            }

            var transfersHtml = '<span class="aura-veh-muted-empty">' + escHtml( __( 'Sin transferencias entre áreas.', 'aura-suite' ) ) + '</span>';
            if ( transfers.length ) {
                transfersHtml = '<ul class="aura-veh-view-transfers-list">';
                $.each( transfers.slice( -3 ).reverse(), function ( i, tr ) {
                    var fromTxt = tr.from_area_name || ( tr.from_area ? '#' + tr.from_area : '—' );
                    var toTxt   = tr.to_area_name   || ( tr.to_area   ? '#' + tr.to_area   : '—' );
                    transfersHtml += '<li><strong>' + escHtml( fromTxt ) + ' → ' + escHtml( toTxt ) + '</strong>'
                                   + ( tr.date ? ' <small>(' + escHtml( fmtVehDate( tr.date ) ) + ')</small>' : '' )
                                   + '</li>';
                } );
                transfersHtml += '</ul>';
            }

            var unavailBanner = '';
            if ( v.status === 'unavailable' && unavailInfo ) {
                unavailBanner = '<div class="alert-card alert-danger aura-veh-view-alert">'
                    + '<span class="dashicons dashicons-warning"></span>'
                    + '<div><strong>' + escHtml( __( 'Vehículo fuera de servicio:', 'aura-suite' ) ) + '</strong> '
                    + escHtml( unavailInfo.reason || __( 'Sin motivo registrado', 'aura-suite' ) )
                    + ( unavailInfo.notes ? '<br><small>' + escHtml( unavailInfo.notes ) + '</small>' : '' )
                    + ( unavailInfo.date ? ' <small>(' + escHtml( fmtVehDate( unavailInfo.date ) ) + ')</small>' : '' )
                    + '</div></div>';
            }

            var tripsFilterUrl = CFG.tripsUrl ? ( CFG.tripsUrl + '&vehicle_id=' + encodeURIComponent( String( v.id ) ) ) : '';

            var html = ''
                + unavailBanner
                + '<div class="aura-veh-view-hero">'
                + '  <div class="aura-veh-view-media-col">'
                + '    <div class="aura-veh-view-photo">'
                + ( heroPhoto
                    ? '      <img src="' + escHtml( heroPhoto ) + '" alt="' + escHtml( __( 'Vehículo', 'aura-suite' ) ) + '" class="aura-veh-view-photo-img" data-full="' + escHtml( heroPhoto ) + '" data-index="0">'
                    : '      <div class="aura-veh-view-photo-empty"><span class="dashicons dashicons-car"></span><p>' + escHtml( __( 'Sin foto registrada', 'aura-suite' ) ) + '</p></div>' )
                + '    </div>'
                +      galleryStrip
                + '  </div>'
                + '  <div class="aura-veh-view-main">'
                + '    <div class="aura-veh-view-title-row">'
                + '      <div>'
                + '        <span class="aura-veh-view-eyebrow">' + escHtml( __( 'Ficha Técnica 360° • ID #', 'aura-suite' ) + String( v.id ) ) + '</span>'
                + '        <h3>' + escHtml( vehicleName || __( 'Vehículo', 'aura-suite' ) ) + ( v.year ? ' <span class="aura-veh-view-year">' + escHtml( String( v.year ) ) + '</span>' : '' ) + '</h3>'
                + '      </div>'
                + '      <div class="aura-veh-license-plate" title="' + escHtml( __( 'Placa del vehículo', 'aura-suite' ) ) + '">' + escHtml( v.plate || 'N/D' ) + '</div>'
                + '    </div>'
                + '    <div class="aura-veh-view-meta">'
                +          badge( v.status )
                + '      <span class="aura-veh-view-pill">🚘 ' + escHtml( TXT.type[ v.type ] || v.type || 'N/D' ) + '</span>'
                + '      <span class="aura-veh-view-pill">⛽ ' + escHtml( TXT.fuel[ v.fuel_type ] || v.fuel_type || 'N/D' ) + '</span>'
                + '      <span class="aura-veh-view-pill">⚙️ ' + escHtml( TXT.transmission[ v.transmission ] || v.transmission || 'N/D' ) + '</span>'
                + ( v.color ? ' <span class="aura-veh-view-pill">🎨 ' + escHtml( v.color ) + '</span>' : '' )
                + ( v.vin   ? ' <span class="aura-veh-view-pill aura-veh-view-pill--mono">VIN: ' + escHtml( v.vin ) + '</span>' : '' )
                + '    </div>'
                + '    <div class="aura-veh-view-hero-areas">'
                + '      <span class="aura-veh-view-hero-label">' + escHtml( __( 'Áreas asignadas:', 'aura-suite' ) ) + '</span> '
                +        ( areas || '<em class="aura-veh-muted-empty">' + escHtml( __( 'Sin áreas asignadas', 'aura-suite' ) ) + '</em>' )
                + '    </div>'
                + '  </div>'
                + '</div>'
                + '<div class="aura-veh-view-kpis">'
                + '  <div class="aura-veh-view-kpi">'
                + '    <span>' + escHtml( __( 'Kilometraje Actual', 'aura-suite' ) ) + '</span>'
                + '    <strong>' + escHtml( mileage.toLocaleString() ) + ' km</strong>'
                + '  </div>'
                + '  <div class="aura-veh-view-kpi">'
                + '    <span>' + escHtml( __( 'Tarifa por km', 'aura-suite' ) ) + '</span>'
                + '    <strong>' + escHtml( fmtCurrency( v.rate_per_km ) ) + '</strong>'
                + '  </div>'
                + '  <div class="aura-veh-view-kpi ' + escHtml( maintClass ) + '">'
                + '    <span>' + escHtml( __( 'Próximo Mantenimiento', 'aura-suite' ) ) + '</span>'
                + '    <strong>' + escHtml( maintState ) + '</strong>'
                + '  </div>'
                + '  <div class="aura-veh-view-kpi">'
                + '    <span>' + escHtml( __( 'Salidas Registradas', 'aura-suite' ) ) + '</span>'
                + '    <strong id="aura-veh-view-trips-kpi">…</strong>'
                + '  </div>'
                + '</div>'
                + '<div class="aura-veh-view-grid aura-veh-view-grid--three">'
                + '  <div class="aura-veh-view-card">'
                + '    <h4><span class="dashicons dashicons-car"></span> ' + escHtml( __( 'Identificación y Registro', 'aura-suite' ) ) + '</h4>'
                + '    <dl>'
                + '      <div><dt>' + escHtml( __( 'ID Sistema', 'aura-suite' ) ) + '</dt><dd>#' + escHtml( String( v.id || '—' ) ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Placa', 'aura-suite' ) ) + '</dt><dd>' + escHtml( v.plate || 'N/D' ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Marca / Modelo', 'aura-suite' ) ) + '</dt><dd>' + escHtml( vehicleName || 'N/D' ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Año / Color', 'aura-suite' ) ) + '</dt><dd>' + escHtml( [ v.year, v.color ].filter( Boolean ).join( ' • ' ) || 'N/D' ) + '</dd></div>'
                + '      <div><dt>VIN</dt><dd>' + escHtml( v.vin || 'N/D' ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Alcance / Visibilidad', 'aura-suite' ) ) + '</dt><dd>' + escHtml( ( scopeLabels[ v.ownership_scope ] || v.ownership_scope || 'Empresa' ) + ' • ' + ( visLabels[ v.visibility_mode ] || v.visibility_mode || 'Heredado' ) ) + '</dd></div>'
                + ( ownerViewHtml ? '      <div><dt>' + escHtml( __( 'Propietario', 'aura-suite' ) ) + '</dt><dd>' + ownerViewHtml + '</dd></div>' : '' )
                + ( authUsersList ? '      <div><dt>' + escHtml( __( 'Usuarios ACL', 'aura-suite' ) ) + '</dt><dd>' + authUsersList + '</dd></div>' : '' )
                + '      <div><dt>' + escHtml( __( 'Fecha de alta', 'aura-suite' ) ) + '</dt><dd>' + escHtml( fmtVehDate( v.created_at ) ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Última ed.', 'aura-suite' ) ) + '</dt><dd>' + escHtml( fmtVehDate( v.updated_at ) ) + '</dd></div>'
                + '    </dl>'
                + '  </div>'
                + '  <div class="aura-veh-view-card">'
                + '    <h4><span class="dashicons dashicons-admin-tools"></span> ' + escHtml( __( 'Operación y Mantenimiento', 'aura-suite' ) ) + '</h4>'
                + '    <dl>'
                + '      <div><dt>' + escHtml( __( 'Carrocería', 'aura-suite' ) ) + '</dt><dd>' + escHtml( TXT.type[ v.type ] || v.type || 'N/D' ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Combustible', 'aura-suite' ) ) + '</dt><dd>' + escHtml( TXT.fuel[ v.fuel_type ] || v.fuel_type || 'N/D' ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Transmisión', 'aura-suite' ) ) + '</dt><dd>' + escHtml( TXT.transmission[ v.transmission ] || v.transmission || 'N/D' ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Próx. servicio', 'aura-suite' ) ) + '</dt><dd>' + escHtml( nextMaint > 0 ? nextMaint.toLocaleString() + ' km' : __( 'Sin definir', 'aura-suite' ) ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Alerta serv.', 'aura-suite' ) ) + '</dt><dd>' + escHtml( Number( v.maintenance_alert_sent || 0 ) ? __( 'Notificada', 'aura-suite' ) : __( 'Pendiente / Normal', 'aura-suite' ) ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Código QR', 'aura-suite' ) ) + '</dt><dd>' + escHtml( v.qr_token ? ( __( 'Activo', 'aura-suite' ) + ( v.qr_generated_at ? ' (' + fmtVehDate( v.qr_generated_at ) + ')' : '' ) ) : __( 'Sin generar', 'aura-suite' ) ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Fotos galería', 'aura-suite' ) ) + '</dt><dd>' + escHtml( String( _lightboxImages.length ) ) + '</dd></div>'
                + '    </dl>'
                + '  </div>'
                + '  <div class="aura-veh-view-card">'
                + '    <h4><span class="dashicons dashicons-clipboard"></span> ' + escHtml( __( 'Notas y Transferencias', 'aura-suite' ) ) + '</h4>'
                + '    <div class="aura-veh-view-notes-box">' + escHtml( v.notes || __( 'Sin observaciones registradas.', 'aura-suite' ) ) + '</div>'
                + '    <h5 class="aura-veh-view-subh">' + escHtml( __( 'Historial reciente de áreas', 'aura-suite' ) ) + '</h5>'
                +      transfersHtml
                + '  </div>'
                + '</div>'
                + '<div id="aura-veh-view-trips" class="aura-veh-view-card aura-veh-view-trips-card">'
                + '  <div class="aura-veh-view-trips-head">'
                + '    <h4><span class="dashicons dashicons-location-alt"></span> ' + escHtml( __( 'Historial de Salidas', 'aura-suite' ) ) + ' <span id="aura-veh-trips-count-badge" class="badge badge-indigo" style="display:none;"></span></h4>'
                +      ( tripsFilterUrl ? '<a href="' + escHtml( tripsFilterUrl ) + '" class="btn btn-sm btn-secondary">' + escHtml( __( 'Ver todas en Salidas →', 'aura-suite' ) ) + '</a>' : '' )
                + '  </div>'
                + '  <div id="aura-veh-trips-loading" style="text-align:center;padding:18px;"><span class="spinner is-active"></span></div>'
                + '  <div id="aura-veh-trips-list" class="aura-dt-wrapper aura-veh-view-trips-wrap"></div>'
                + '</div>'
                + '<div id="aura-veh-view-docs" class="aura-veh-view-card aura-veh-view-trips-card" style="margin-top:16px;">'
                + '  <div class="aura-veh-view-trips-head">'
                + '    <h4><span class="dashicons dashicons-media-document"></span> ' + escHtml( __( 'Expediente Digital y Comprobantes', 'aura-suite' ) ) + ' <span id="aura-veh-view-docs-badge" class="badge badge-indigo" style="display:none;"></span></h4>'
                + '    <button type="button" class="btn btn-sm btn-primary aura-veh-view-qbtn" data-action="documents" data-id="' + escHtml( v.id ) + '" data-plate="' + escHtml( v.plate || '' ) + '" data-name="' + escHtml( vehicleName ) + '">'
                + '      <span class="dashicons dashicons-cloud-upload"></span> ' + escHtml( CFG.canEdit ? __( 'Gestionar / Subir Comprobantes', 'aura-suite' ) : __( 'Abrir Expediente', 'aura-suite' ) )
                + '    </button>'
                + '  </div>'
                + '  <div id="aura-veh-view-docs-list" class="aura-dt-wrapper"><div style="text-align:center;padding:14px;"><span class="spinner is-active"></span></div></div>'
                + '</div>';

            revealViewBodyWithSkeleton( $modal, $body, html );

            // Cargar comprobantes del vehículo para la Ficha 360°
            api( API + '/' + vehicleId + '/documents', 'GET' ).done( function ( docRes ) {
                var docs = docRes.items || [];
                if ( docs.length > 0 ) {
                    $( '#aura-veh-view-docs-badge' ).text( String( docs.length ) ).show();
                }
                $( '#aura-veh-view-docs-list' ).html( renderDocumentsTableHtml( docs, false ) );
            } ).fail( function () {
                $( '#aura-veh-view-docs-list' ).html( '<p class="aura-veh-muted-empty">' + escHtml( __( 'No se pudieron cargar los comprobantes.', 'aura-suite' ) ) + '</p>' );
            } );

            // Cargar historial completo reciente de salidas (hasta 25)
            api( CFG.apiBase + 'vehicles/trips?vehicle_id=' + vehicleId + '&per_page=25&sort_by=departure_datetime&sort_dir=DESC', 'GET' ).done( function ( tripsData ) {
                var $tripsLoading = $( '#aura-veh-trips-loading' );
                var $tripsList    = $( '#aura-veh-trips-list' );
                var $kpiEl        = $( '#aura-veh-view-trips-kpi' );
                var $countBadge   = $( '#aura-veh-trips-count-badge' );
                $tripsLoading.hide();

                var trips      = tripsData.items || tripsData.data || [];
                var totalTrips = Number( tripsData.total !== undefined ? tripsData.total : trips.length );
                var sumKm      = 0;
                $.each( trips, function ( i, tr ) {
                    sumKm += Number( tr.km_traveled || 0 );
                } );

                $kpiEl.text( totalTrips.toLocaleString() + ( sumKm > 0 ? ' (' + sumKm.toLocaleString() + ' km)' : '' ) );
                if ( totalTrips > 0 ) {
                    $countBadge.text( trips.length < totalTrips ? ( trips.length + ' / ' + totalTrips ) : String( totalTrips ) ).show();
                }

                if ( ! trips || trips.length === 0 ) {
                    $tripsList.html( '<div class="empty-card" style="padding:18px;text-align:center;"><p class="aura-veh-muted-empty" style="margin:0;">' + escHtml( __( 'Sin salidas registradas para este vehículo.', 'aura-suite' ) ) + '</p></div>' );
                    return;
                }

                var tripStatusLabels = {
                    'active':    __( 'Activa', 'aura-suite' ),
                    'returned':  __( 'Retornada', 'aura-suite' ),
                    'cancelled': __( 'Cancelada', 'aura-suite' )
                };
                var tripTypeLabels = {
                    'rental':      __( 'Renta', 'aura-suite' ),
                    'errand':      __( 'Encargo', 'aura-suite' ),
                    'maintenance': __( 'Mantenimiento', 'aura-suite' ),
                    'other':       __( 'Otro', 'aura-suite' )
                };
                var maintenanceSubtypeLabels = {
                    'preventive': __( 'Preventivo', 'aura-suite' ),
                    'corrective': __( 'Correctivo', 'aura-suite' ),
                    'inspection': __( 'Inspección', 'aura-suite' )
                };

                var tripsHtml = '<table class="aura-table table-row-hover-lift aura-veh-view-trips-table">'
                    + '<thead>'
                    + '<tr>'
                    + '<th>' + escHtml( __( 'ID / Fechas', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Tipo', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Área', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Responsable / Cliente', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Destino / Detalle', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Odómetro / KM', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Importe / Costo', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Estado', 'aura-suite' ) ) + '</th>'
                    + '</tr>'
                    + '</thead>'
                    + '<tbody>';

                $.each( trips, function ( idx, trip ) {
                    var tripType    = trip.trip_type || 'other';
                    var tripStatus  = trip.status || trip.trip_status || 'active';
                    var depFormatted = fmtVehDate( trip.departure_datetime || trip.checkout_date );
                    var retFormatted = trip.return_datetime ? fmtVehDate( trip.return_datetime ) : __( 'Pendiente', 'aura-suite' );
                    var responsableName = '';
                    var respSub         = '';

                    if ( tripType === 'rental' && trip.client_name ) {
                        responsableName = trip.client_name;
                        respSub = trip.client_phone || trip.client_email || '';
                    } else if ( tripType === 'maintenance' ) {
                        responsableName = trip.maint_provider || trip.assigned_to_name || trip.created_by_name || 'N/D';
                        respSub = trip.maint_contact || '';
                    } else if ( trip.responsible_name ) {
                        responsableName = trip.responsible_name;
                        respSub = trip.assigned_to_name && trip.assigned_to_name !== trip.responsible_name ? trip.assigned_to_name : '';
                    } else if ( trip.assigned_to_name ) {
                        responsableName = trip.assigned_to_name;
                    } else {
                        responsableName = trip.created_by_name || 'N/D';
                    }

                    var detailTxt = trip.destination || trip.purpose || trip.maint_description || trip.trip_description || '—';
                    var kmDiff    = Number( trip.km_traveled !== undefined ? trip.km_traveled : ( trip.kilometers || 0 ) );
                    var odoOut    = Number( trip.departure_odometer || 0 );
                    var odoIn     = Number( trip.return_odometer || 0 );
                    var odoRange  = odoOut > 0 ? ( odoOut.toLocaleString() + ( odoIn > 0 ? ' → ' + odoIn.toLocaleString() : '' ) ) : '';

                    var costNum = 0;
                    if ( tripType === 'rental' ) {
                        costNum = Number( trip.total_amount || 0 );
                    } else if ( tripType === 'maintenance' ) {
                        costNum = Number( trip.maint_actual_cost || trip.maint_estimated_cost || 0 );
                    } else {
                        costNum = Number( trip.total_expenses || 0 );
                    }
                    var costText = costNum > 0 ? fmtCurrency( costNum ) : '—';

                    var tripTypeLabel   = tripTypeLabels[ tripType ] || tripType;
                    var tripSubtype     = trip.maint_subtype || trip.subtype;
                    var tripStatusLabel = tripStatusLabels[ tripStatus ] || tripStatus;
                    var typeBadgeClass  = 'aura-badge-' + tripType;
                    if ( tripType !== 'maintenance' && tripType !== 'rental' && tripType !== 'errand' ) {
                        typeBadgeClass = 'aura-badge-other';
                    }

                    var subtypeBadgeClass = '';
                    var subtypeLabel      = '';
                    if ( tripType === 'maintenance' && tripSubtype ) {
                        subtypeBadgeClass = 'aura-badge-' + tripSubtype;
                        subtypeLabel      = maintenanceSubtypeLabels[ tripSubtype ] || tripSubtype;
                    }

                    var areaHtml = trip.area_name
                        ? '<span class="badge aura-veh-area-badge" style="background:' + escHtml( trip.area_color || '#64748b' ) + ';color:#fff;">' + escHtml( trip.area_name ) + '</span>'
                        : '<span class="aura-veh-muted-empty">—</span>';

                    var avatarHtml = '';
                    if ( trip.contact_avatar ) {
                        avatarHtml = '<span class="aura-avatar-zoom avatar-zoomable" data-img-url="' + escHtml( trip.contact_avatar ) + '" data-preview-title="' + escHtml( responsableName ) + '" style="--avatar-size:26px;">'
                                   + '<img src="' + escHtml( trip.contact_avatar ) + '" alt="' + escHtml( responsableName ) + '">'
                                   + '</span>';
                    }

                    tripsHtml += '<tr>'
                        + '<td><div class="aura-tip-target" data-aura-tooltip="' + escAttr( buildHistoryDateTipCard( trip ) ) + '"><strong>#' + escHtml( String( trip.id || ( idx + 1 ) ) ) + '</strong><small>' + escHtml( depFormatted ) + '</small><small>↳ ' + escHtml( retFormatted ) + '</small></div></td>'
                        + '<td>'
                        +   '<span class="aura-badge ' + typeBadgeClass + '">' + escHtml( tripTypeLabel ) + '</span>'
                        +   ( subtypeLabel ? '<br><span class="aura-badge ' + subtypeBadgeClass + '" style="font-size:10px;margin-top:4px;">' + escHtml( subtypeLabel ) + '</span>' : '' )
                        + '</td>'
                        + '<td>' + areaHtml + '</td>'
                        + '<td><div class="aura-veh-trip-person aura-tip-target" data-aura-tooltip="' + escAttr( buildHistoryPersonTipCard( trip, responsableName ) ) + '">' + avatarHtml + '<div><strong>' + escHtml( responsableName ) + '</strong>' + ( respSub ? '<small>' + escHtml( respSub ) + '</small>' : '' ) + '</div></div></td>'
                        + '<td><div class="aura-veh-trip-dest aura-tip-target" data-aura-tooltip="' + escAttr( buildHistoryRouteTipCard( trip ) ) + '">' + escHtml( String( detailTxt ).slice( 0, 65 ) + ( String( detailTxt ).length > 65 ? '…' : '' ) ) + '</div></td>'
                        + '<td><div class="aura-tip-target" data-aura-tooltip="' + escAttr( buildHistoryOdoTipCard( trip ) ) + '"><strong>' + escHtml( kmDiff.toLocaleString() ) + ' km</strong>' + ( odoRange ? '<small>' + escHtml( odoRange ) + '</small>' : '' ) + '</div></td>'
                        + '<td><strong>' + escHtml( costText ) + '</strong></td>'
                        + '<td><span class="aura-badge aura-badge-status-' + escHtml( tripStatus ) + '">' + escHtml( tripStatusLabel ) + '</span></td>'
                        + '</tr>';
                } );

                tripsHtml += '</tbody></table>';
                $tripsList.html( tripsHtml );
            } ).fail( function () {
                $( '#aura-veh-trips-loading' ).hide();
                $( '#aura-veh-view-trips-kpi' ).text( '—' );
                $( '#aura-veh-trips-list' ).html( '<p style="color:#d32f2f;text-align:center;padding:12px;">' + escHtml( __( 'Error al cargar historial de salidas', 'aura-suite' ) ) + '</p>' );
            } );

        } ).fail( function ( xhr ) {
            var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
            revealViewBodyWithSkeleton( $modal, $body, '<div class="notice notice-error" style="margin:0;"><p>' + escHtml( msg ) + '</p></div>' );
        } );
    }

    // ══════════════════════════════════════════════════════════════
    // MODAL: Crear / Editar vehículo
    // ══════════════════════════════════════════════════════════════

    // ══════════════════════════════════════════════════════════════
    // HELPERS: Usuarios, Avatares y Explorador ACL
    // ══════════════════════════════════════════════════════════════

    function getUserInitials( name ) {
        var clean = $.trim( String( name || '' ).replace( /\(@[^)]+\)/g, '' ) );
        if ( ! clean ) { return 'U'; }
        var parts = clean.split( /\s+/ );
        if ( parts.length === 1 ) {
            return parts[0].slice( 0, 2 ).toUpperCase();
        }
        return ( parts[0].charAt( 0 ) + parts[ parts.length - 1 ].charAt( 0 ) ).toUpperCase();
    }

    function renderUserAvatarHtml( avatarUrl, name, sizeMod ) {
        var modCls    = sizeMod ? ( ' aura-veh-user-avatar--' + sizeMod ) : '';
        var fbModCls  = sizeMod ? ( ' aura-veh-user-avatar-fallback--' + sizeMod ) : '';
        var initials  = escHtml( getUserInitials( name ) );
        var fbHtml    = '<span class="aura-veh-user-avatar-fallback' + fbModCls + '">' + initials + '</span>';
        if ( ! avatarUrl ) {
            return fbHtml;
        }
        return '<img class="aura-veh-user-avatar' + modCls + '" src="' + escHtml( avatarUrl ) + '" alt="' + escHtml( name || '' ) + '" onerror="this.style.display=\'none\';if(this.nextElementSibling){this.nextElementSibling.style.display=\'inline-flex\';}">'
            + '<span class="aura-veh-user-avatar-fallback' + fbModCls + '" style="display:none;">' + initials + '</span>';
    }

    function normalizeUserEntry( item ) {
        if ( ! item ) { return null; }
        var uid = parseInt( item.user_id || item.id || item.wp_user_id || 0, 10 );
        if ( ! uid || isNaN( uid ) ) {
            return null;
        }
        var displayName = $.trim( String( item.display_name || item.name || item.user_login || item.login || ( '#' + uid ) ) );
        displayName = displayName.replace( /\s*\(@[^)]+\)\s*$/, '' );
        return {
            user_id     : uid,
            display_name: displayName,
            user_login  : item.user_login || item.login || '',
            user_email  : item.user_email || item.email || '',
            avatar_url  : item.avatar_url || item.logo_url || '',
            access_level: item.access_level || 'operator',
        };
    }

    function openVehicleUserExplorer( options ) {
        if ( typeof window.AuraThirdPartySelector === 'undefined' || typeof window.AuraThirdPartySelector.openExplorer !== 'function' ) {
            showToast( __( 'El explorador de usuarios no está disponible en esta página.', 'aura-suite' ), 'error' );
            return;
        }
        window.AuraThirdPartySelector.openExplorer( $.extend( {
            defaultTab        : 'employee',
            allowUsers        : true,
            enableAreaFilter  : true,
            searchPlaceholder : __( 'Buscar usuario por nombre, @login, área o correo…', 'aura-suite' ),
        }, options || {} ) );
    }

    function renderFormOwnerCard() {
        var $modal = $( '#aura-veh-modal-form' );
        var $card  = $modal.find( '#veh-owner-picker-card' );
        var $clear = $modal.find( '#veh-owner-clear-btn' );
        var $input = $modal.find( '#veh-owner_user_id' );

        if ( ! _formOwner || ! _formOwner.user_id ) {
            $input.val( '' );
            $clear.hide();
            $card.addClass( 'is-empty' ).html(
                '<span class="aura-veh-user-avatar-fallback" style="opacity:.65;">—</span>'
                + '<div class="aura-veh-user-meta">'
                +   '<strong>' + escHtml( __( 'Sin propietario individual (Institucional)', 'aura-suite' ) ) + '</strong>'
                +   '<small>' + escHtml( __( 'Usa el buscador o pulsa «Explorar» para asignar un responsable.', 'aura-suite' ) ) + '</small>'
                + '</div>'
            );
            return;
        }

        $input.val( String( _formOwner.user_id ) );
        $clear.show();
        var subParts = [];
        if ( _formOwner.user_login ) { subParts.push( '@' + _formOwner.user_login ); }
        if ( _formOwner.user_email ) { subParts.push( _formOwner.user_email ); }

        $card.removeClass( 'is-empty' ).html(
            renderUserAvatarHtml( _formOwner.avatar_url, _formOwner.display_name, '' )
            + '<div class="aura-veh-user-meta">'
            +   '<strong>' + escHtml( _formOwner.display_name ) + '</strong>'
            +   '<small>' + escHtml( subParts.join( ' · ' ) || ( 'ID #' + _formOwner.user_id ) ) + '</small>'
            + '</div>'
        );
    }

    function addAuthUserToForm( rawUser ) {
        var user = normalizeUserEntry( rawUser );
        if ( ! user ) { return; }
        var exists = $.grep( _formAuthUsers, function ( u ) {
            return parseInt( u.user_id, 10 ) === user.user_id;
        } );
        if ( ! exists.length ) {
            _formAuthUsers.push( user );
            renderFormAuthUsersList();
        }
    }

    function renderFormAuthUsersList() {
        var $modal   = $( '#aura-veh-modal-form' );
        var $list    = $modal.find( '#veh-auth-selected-list' ).empty();
        var $count   = $modal.find( '#veh-auth-selected-count' ).text( String( _formAuthUsers.length ) );
        var $clearBt = $modal.find( '#veh-auth-clear-all-btn' );

        $clearBt.toggle( _formAuthUsers.length > 1 );
        if ( ! _formAuthUsers.length ) {
            $list.html( '<span class="aura-veh-muted-empty" style="padding:4px 2px;">' + escHtml( __( 'Ningún usuario adicional seleccionado. Busca por nombre o usa «Explorar usuarios».', 'aura-suite' ) ) + '</span>' );
            return;
        }

        $.each( _formAuthUsers, function ( idx, u ) {
            var sub = u.user_login ? ( '@' + u.user_login ) : ( u.user_email || ( '#' + u.user_id ) );
            var $chip = $( '<div class="aura-veh-auth-chip">' )
                .append( renderUserAvatarHtml( u.avatar_url, u.display_name, 'sm' ) )
                .append(
                    '<div class="aura-veh-auth-chip__info">'
                    +   '<strong title="' + escHtml( u.display_name ) + '">' + escHtml( u.display_name ) + '</strong>'
                    +   '<small>' + escHtml( sub ) + '</small>'
                    + '</div>'
                );
            var $rm = $( '<button type="button" class="aura-veh-auth-chip__remove" title="' + escHtml( __( 'Quitar usuario', 'aura-suite' ) ) + '">&times;</button>' )
                .on( 'click', function () {
                    _formAuthUsers.splice( idx, 1 );
                    renderFormAuthUsersList();
                } );
            $chip.append( $rm );
            $list.append( $chip );
        } );
    }

    function syncOwnershipVisibilityUI() {
        var $modal = $( '#aura-veh-modal-form' );
        var scope  = $modal.find( '#veh-ownership_scope' ).val() || 'company';
        var $vis   = $modal.find( '#veh-visibility_mode' );

        if ( scope === 'personal' ) {
            $vis.val( 'selected_only' ).prop( 'disabled', true );
            if ( ( ! _formOwner || ! _formOwner.user_id ) && CFG.currentUser ) {
                _formOwner = normalizeUserEntry( CFG.currentUser );
                renderFormOwnerCard();
            }
        } else {
            $vis.prop( 'disabled', false );
        }

        var isStrict = ( scope === 'personal' || $vis.val() === 'selected_only' );
        $modal.find( '#veh-visibility-hint' ).toggle( isStrict );
    }

    function openFormModal( vehicleId ) {
        var $modal = $( '#aura-veh-modal-form' );

        $modal.find( '#aura-veh-form' )[0].reset();
        $modal.find( '#aura-veh-form-id' ).val( '' );
        $modal.find( '#aura-veh-form-error' ).hide().text( '' );
        $modal.find( '#aura-veh-modal-form-title' ).text( vehicleId ? __( 'Editar Vehículo', 'aura-suite' ) : __( 'Nuevo Vehículo', 'aura-suite' ) );
        $modal.find( '#veh-photo' ).val( 0 );
        $modal.find( '#aura-veh-photo-preview' ).empty();
        $modal.find( '#aura-veh-photo-remove-btn' ).hide();
        $modal.find( '#veh-ownership_scope' ).val( 'company' );
        $modal.find( '#veh-visibility_mode' ).val( 'inherit' ).prop( 'disabled', false );
        $modal.find( '#veh-owner-quick-search, #veh-auth-quick-search' ).val( '' );
        _formOwner     = null;
        _formAuthUsers = [];
        renderFormOwnerCard();
        renderFormAuthUsersList();
        syncOwnershipVisibilityUI();

        if ( vehicleId ) {
            openModal( '#aura-veh-modal-form', { async: true, type: 'default' } );

            api( API + '/' + vehicleId, 'GET' ).done( function ( v ) {
                $modal.find( '#aura-veh-form-id' ).val( v.id );
                $modal.find( '#veh-plate' ).val( v.plate );
                $modal.find( '#veh-brand' ).val( v.brand );
                $modal.find( '#veh-model' ).val( v.model );
                $modal.find( '#veh-year' ).val( v.year );
                $modal.find( '#veh-color' ).val( v.color );
                $modal.find( '#veh-vin' ).val( v.vin );
                $modal.find( '#veh-type' ).val( v.type );
                $modal.find( '#veh-fuel_type' ).val( v.fuel_type );
                $modal.find( '#veh-transmission' ).val( v.transmission );
                $modal.find( '#veh-mileage' ).val( v.mileage );
                $modal.find( '#veh-rate_per_km' ).val( v.rate_per_km );
                $modal.find( '#veh-status' ).val( v.status );
                $modal.find( '#veh-notes' ).val( v.notes );
                $modal.find( '#veh-ownership_scope' ).val( v.ownership_scope || 'company' );
                $modal.find( '#veh-visibility_mode' ).val( v.visibility_mode || 'inherit' );

                _formOwner = v.owner_user_id ? normalizeUserEntry( {
                    user_id     : v.owner_user_id,
                    display_name: v.owner_user_name,
                    user_login  : v.owner_user_login,
                    user_email  : v.owner_user_email,
                    avatar_url  : v.owner_user_avatar || '',
                } ) : null;

                _formAuthUsers = $.map( v.authorized_users || [], function ( u ) {
                    return normalizeUserEntry( u );
                } );
                renderFormOwnerCard();
                renderFormAuthUsersList();
                syncOwnershipVisibilityUI();

                // Foto principal
                $modal.find( '#veh-photo' ).val( v.photo || 0 );
                var $preview   = $modal.find( '#aura-veh-photo-preview' ).empty();
                var previewUrl = v.photo_thumb_url || v.photo_url || '';
                if ( previewUrl ) {
                    $preview.html( '<img src="' + escHtml( previewUrl ) + '" alt="" style="max-height:80px;border-radius:4px;display:block;">' );
                    $modal.find( '#aura-veh-photo-remove-btn' ).show();
                } else {
                    $modal.find( '#aura-veh-photo-remove-btn' ).hide();
                }

                hideModalSkeleton( $modal );
            } ).fail( function () {
                hideModalSkeleton( $modal );
                closeModal( '#aura-veh-modal-form' );
                showToast( TXT.error, 'error' );
            } );
        } else {
            openModal( '#aura-veh-modal-form', { async: false, type: 'default' } );
        }
    }

    function submitForm() {
        var $modal  = $( '#aura-veh-modal-form' );
        var $err    = $modal.find( '#aura-veh-form-error' );
        var id      = $modal.find( '#aura-veh-form-id' ).val();
        var isNew   = ! id;

        var authUsersPayload = $.map( _formAuthUsers, function ( u ) {
            return {
                user_id     : parseInt( u.user_id, 10 ),
                access_level: u.access_level || 'operator',
            };
        } );

        var data = {
            plate               : $modal.find( '#veh-plate'           ).val(),
            brand               : $modal.find( '#veh-brand'           ).val(),
            model               : $modal.find( '#veh-model'           ).val(),
            year                : $modal.find( '#veh-year'            ).val() || null,
            color               : $modal.find( '#veh-color'           ).val(),
            vin                 : $modal.find( '#veh-vin'             ).val(),
            type                : $modal.find( '#veh-type'            ).val(),
            fuel_type           : $modal.find( '#veh-fuel_type'       ).val(),
            transmission        : $modal.find( '#veh-transmission'    ).val(),
            mileage             : $modal.find( '#veh-mileage'         ).val(),
            rate_per_km         : $modal.find( '#veh-rate_per_km'     ).val(),
            status              : $modal.find( '#veh-status'          ).val(),
            notes               : $modal.find( '#veh-notes'           ).val(),
            photo               : parseInt( $modal.find( '#veh-photo' ).val() ) || 0,
            ownership_scope     : $modal.find( '#veh-ownership_scope' ).val() || 'company',
            owner_user_id       : ( _formOwner && _formOwner.user_id ) ? parseInt( _formOwner.user_id, 10 ) : ( parseInt( $modal.find( '#veh-owner_user_id' ).val(), 10 ) || null ),
            visibility_mode     : ( $modal.find( '#veh-ownership_scope' ).val() === 'personal' )
                ? 'selected_only'
                : ( $modal.find( '#veh-visibility_mode' ).val() || 'inherit' ),
            authorized_user_ids : authUsersPayload,
        };

        if ( ! data.plate || ! data.brand || ! data.model ) {
            $err.text( __( 'Placa, marca y modelo son obligatorios.', 'aura-suite' ) ).show();
            return;
        }

        $err.hide();
        var $btn = $( '#aura-veh-form-submit' ).prop( 'disabled', true ).text( '…' );

        var req = isNew
            ? api( API,          'POST',  data )
            : api( API + '/' + id, 'PUT', data );

        req.done( function () {
            closeAllModals();
            loadVehicles();
            showAdminNotice( TXT.saved, 'success' );
        } ).fail( function ( xhr ) {
            var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
            $err.text( msg ).show();
        } ).always( function () {
            $btn.prop( 'disabled', false ).text( __( 'Guardar', 'aura-suite' ) );
        } );
    }

    // ══════════════════════════════════════════════════════════════
    // MODAL: Áreas
    // ══════════════════════════════════════════════════════════════

    function openAreasModal( vehicleId ) {
        var $modal = $( '#aura-veh-modal-areas' );
        $modal.find( '#aura-veh-areas-vehicle-id' ).val( vehicleId );
        $modal.find( '#aura-veh-areas-msg' ).hide().text( '' );

        openModal( '#aura-veh-modal-areas', { async: true, type: 'list' } );

        api( API + '/' + vehicleId, 'GET' ).done( function ( v ) {
            renderCurrentAreas( v.areas || [], vehicleId );
            loadAreasDropdown( $modal.find( '#aura-veh-area-select' ), [] );
        } ).always( function () {
            hideModalSkeleton( $modal );
        } );
    }

    function renderCurrentAreas( areas, vehicleId ) {
        var $wrap = $( '#aura-veh-current-areas' ).empty();

        if ( ! areas.length ) {
            $wrap.html( '<em style="color:#999;">' + escHtml( __( 'Sin áreas asignadas.', 'aura-suite' ) ) + '</em>' );
            return;
        }

        $.each( areas, function ( i, a ) {
            var $tag = $( '<span class="aura-veh-area-tag">' )
                .css( { background: a.color || '#ccc', color: '#fff', padding: '3px 10px', borderRadius: '12px', margin: '3px', display: 'inline-block' } )
                .text( a.name );

            if ( CFG.canEdit ) {
                var $rm = $( '<button type="button">' ).attr( 'title', __( 'Quitar', 'aura-suite' ) )
                    .css( { background: 'none', border: 'none', color: '#fff', cursor: 'pointer', marginLeft: '4px' } )
                    .html( '&times;' )
                    .on( 'click', function () {
                        unassignArea( vehicleId, a.id );
                    } );
                $tag.append( $rm );
            }

            $wrap.append( $tag );
        } );
    }

    function unassignArea( vehicleId, areaId ) {
        api( API + '/' + vehicleId + '/areas/' + areaId, 'DELETE' ).done( function () {
            showMsg( $( '#aura-veh-areas-msg' ), TXT.area_unassigned, false );
            reloadAreasInModal( vehicleId );
            loadVehicles();
        } ).fail( function ( xhr ) {
            var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
            showMsg( $( '#aura-veh-areas-msg' ), msg, true );
        } );
    }

    function reloadAreasInModal( vehicleId ) {
        api( API + '/' + vehicleId, 'GET' ).done( function ( v ) {
            renderCurrentAreas( v.areas || [], vehicleId );
        } );
    }

    // ══════════════════════════════════════════════════════════════
    // MODAL: Usuarios autorizados (Visibilidad granular / ACL)
    // ══════════════════════════════════════════════════════════════

    function openUsersModal( vehicleId ) {
        var $modal = $( '#aura-veh-modal-users' );
        _modalUsersVehId = parseInt( vehicleId, 10 ) || 0;
        _modalUsersCache = [];
        $modal.find( '#aura-veh-users-vehicle-id' ).val( vehicleId );
        $modal.find( '#aura-veh-users-veh-badge' ).text( '' );
        $modal.find( '#aura-veh-users-msg' ).hide().text( '' );
        $modal.find( '#aura-veh-users-quick-search, #aura-veh-users-filter-local' ).val( '' );
        $modal.find( '#aura-veh-current-users' ).empty();

        openModal( '#aura-veh-modal-users', { async: true, type: 'list' } );
        reloadUsersInModal( vehicleId );
    }

    function reloadUsersInModal( vehicleId ) {
        var $modal = $( '#aura-veh-modal-users' );
        api( API + '/' + vehicleId, 'GET' ).done( function ( v ) {
            var scopeLbl = v.ownership_scope === 'personal'
                ? __( 'Personal / Privado', 'aura-suite' )
                : ( v.ownership_scope === 'area' ? __( 'Asociado a Área', 'aura-suite' ) : __( 'Empresa', 'aura-suite' ) );
            var visLbl = v.visibility_mode === 'selected_only'
                ? __( 'Solo usuarios seleccionados y propietario', 'aura-suite' )
                : __( 'Heredado por áreas / coordinadores', 'aura-suite' );

            $( '#aura-veh-users-veh-badge' ).text( ( v.plate || '' ) + ( v.brand ? ' · ' + v.brand + ' ' + v.model : '' ) );

            var ownerBlock = v.owner_user_id
                ? '<div class="aura-veh-users-summary-owner">'
                    + renderUserAvatarHtml( v.owner_user_avatar || '', v.owner_user_name || '', '' )
                    + '<div class="aura-veh-user-meta">'
                    +   '<strong>' + escHtml( v.owner_user_name || ( '#' + v.owner_user_id ) ) + '</strong>'
                    +   '<small>' + escHtml( __( 'Propietario / responsable', 'aura-suite' ) ) + '</small>'
                    + '</div>'
                  + '</div>'
                : '<span class="aura-veh-muted-empty">' + escHtml( __( 'Sin propietario asignado', 'aura-suite' ) ) + '</span>';

            $( '#aura-veh-users-scope-summary' ).html(
                '<div>'
                +   '<strong>' + escHtml( scopeLbl ) + '</strong>'
                +   '<small style="display:block;color:var(--aura-text-muted);">' + escHtml( visLbl ) + '</small>'
                + '</div>'
                + ownerBlock
            );

            _modalUsersCache = $.isArray( v.authorized_users ) ? v.authorized_users : [];
            renderCurrentUsers( _modalUsersCache, vehicleId );
        } ).always( function () {
            if ( $modal.length && $modal[0]._auraSkeletonActive ) {
                hideModalSkeleton( $modal );
            }
        } );
    }

    function renderCurrentUsers( users, vehicleId ) {
        var $wrap      = $( '#aura-veh-current-users' ).empty();
        var $count     = $( '#aura-veh-users-count' ).text( String( users.length ) );
        var $localWrap = $( '#aura-veh-users-local-wrap' );
        $localWrap.toggle( users.length > 4 );

        var filterTxt = $.trim( $( '#aura-veh-users-filter-local' ).val() || '' ).toLowerCase();
        var visible   = filterTxt
            ? $.grep( users, function ( u ) {
                var hay = [ u.display_name || '', u.user_login || '', u.user_email || '' ].join( ' ' ).toLowerCase();
                return hay.indexOf( filterTxt ) !== -1;
            } )
            : users;

        if ( ! users.length ) {
            $wrap.html( '<div class="empty-card" style="padding:16px;text-align:center;"><p class="aura-veh-muted-empty" style="margin:0;">' + escHtml( __( 'Sin usuarios adicionales asignados todavía. Usa el buscador o «Explorar usuarios».', 'aura-suite' ) ) + '</p></div>' );
            return;
        }

        if ( ! visible.length ) {
            $wrap.html( '<p class="aura-veh-muted-empty" style="text-align:center;padding:12px 0;">' + escHtml( __( 'Ningún usuario asignado coincide con el filtro.', 'aura-suite' ) ) + '</p>' );
            return;
        }

        $.each( visible, function ( i, u ) {
            var uName = u.display_name || u.user_login || ( '#' + u.user_id );
            var sub   = [ u.user_login ? '@' + u.user_login : '', u.user_email || '' ].filter( Boolean ).join( ' · ' );
            var $row  = $( '<div class="aura-veh-user-row">' );

            var $idCol = $( '<div class="aura-veh-user-row__identity">' )
                .append( renderUserAvatarHtml( u.avatar_url || '', uName, '' ) )
                .append(
                    '<div class="aura-veh-user-meta">'
                    +   '<strong>' + escHtml( uName ) + '</strong>'
                    +   '<small>' + escHtml( sub || ( 'ID #' + u.user_id ) ) + '</small>'
                    + '</div>'
                );

            var $ctrl = $( '<div class="aura-veh-user-row__controls">' );
            if ( CFG.canEdit ) {
                var $lvlSel = $( '<select class="form-select aura-veh-user-level-select">' )
                    .append( '<option value="operator">' + escHtml( __( 'Operador', 'aura-suite' ) ) + '</option>' )
                    .append( '<option value="viewer">' + escHtml( __( 'Solo lectura', 'aura-suite' ) ) + '</option>' )
                    .append( '<option value="manager">' + escHtml( __( 'Gestor', 'aura-suite' ) ) + '</option>' )
                    .val( u.access_level || 'operator' )
                    .on( 'change', function () {
                        assignVehicleUserApi( vehicleId, u.user_id, $( this ).val() || 'operator' );
                    } );
                var $rm = $( '<button type="button" class="btn btn-sm aura-veh-action aura-veh-action--delete" title="' + escHtml( __( 'Quitar acceso', 'aura-suite' ) ) + '"><span class="dashicons dashicons-trash"></span></button>' )
                    .on( 'click', function () { removeVehicleUser( vehicleId, u.user_id ); } );
                $ctrl.append( $lvlSel ).append( $rm );
            } else {
                var lvlLblMap = { viewer: __( 'Solo lectura', 'aura-suite' ), operator: __( 'Operador', 'aura-suite' ), manager: __( 'Gestor', 'aura-suite' ) };
                $ctrl.append( '<span class="badge badge-indigo">' + escHtml( lvlLblMap[ u.access_level ] || u.access_level ) + '</span>' );
            }

            $row.append( $idCol ).append( $ctrl );
            $wrap.append( $row );
        } );
    }

    function assignVehicleUserApi( vehicleId, userId, level ) {
        if ( ! vehicleId || ! userId ) { return; }
        api( API + '/' + vehicleId + '/users', 'POST', {
            user_id     : parseInt( userId, 10 ),
            access_level: level || 'operator',
        } ).done( function () {
            showMsg( $( '#aura-veh-users-msg' ), __( 'Permisos actualizados.', 'aura-suite' ), false );
            reloadUsersInModal( vehicleId );
            loadVehicles();
        } ).fail( function ( xhr ) {
            var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
            showMsg( $( '#aura-veh-users-msg' ), msg, true );
        } );
    }

    function removeVehicleUser( vehicleId, userId ) {
        api( API + '/' + vehicleId + '/users/' + userId, 'DELETE' ).done( function () {
            showMsg( $( '#aura-veh-users-msg' ), __( 'Acceso revocado.', 'aura-suite' ), false );
            reloadUsersInModal( vehicleId );
            loadVehicles();
        } ).fail( function ( xhr ) {
            var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
            showMsg( $( '#aura-veh-users-msg' ), msg, true );
        } );
    }

    // ══════════════════════════════════════════════════════════════
    // MODAL: Dar de baja
    // ══════════════════════════════════════════════════════════════

    function openUnavailableModal( vehicleId ) {
        var $modal = $( '#aura-veh-modal-unavailable' );
        $modal.find( '#aura-veh-unavail-vehicle-id' ).val( vehicleId );
        $modal.find( '#aura-veh-unavail-reason' ).val( '' );
        $modal.find( '#aura-veh-unavail-notes' ).val( '' );
        $modal.find( '#aura-veh-unavail-msg' ).hide().text( '' );
        openModal( '#aura-veh-modal-unavailable' );
    }

    // ══════════════════════════════════════════════════════════════
    // MODAL: Transferir
    // ══════════════════════════════════════════════════════════════

    function openTransferModal( vehicleId ) {
        var $modal = $( '#aura-veh-modal-transfer' );
        $modal.find( '#aura-veh-transfer-vehicle-id' ).val( vehicleId );
        $modal.find( '#aura-veh-transfer-msg' ).hide().text( '' );

        openModal( '#aura-veh-modal-transfer', { async: true, type: 'compact' } );

        api( API + '/' + vehicleId, 'GET' ).done( function ( v ) {
            var $from = $modal.find( '#aura-veh-transfer-from' );
            var $to   = $modal.find( '#aura-veh-transfer-to' );

            $from.empty().append( '<option value="">' + escHtml( __( '— Origen —', 'aura-suite' ) ) + '</option>' );
            $to.empty().append( '<option value="">' + escHtml( __( '— Destino —', 'aura-suite' ) ) + '</option>' );

            $.each( v.areas || [], function ( i, a ) {
                $from.append( $( '<option>' ).val( a.id ).text( a.name ) );
            } );

            loadAreasDropdown( $to, [] );
        } ).always( function () {
            hideModalSkeleton( $modal );
        } );
    }

    // ══════════════════════════════════════════════════════════════
    // MODAL: Fotos
    // ══════════════════════════════════════════════════════════════

    function openPhotosModal( vehicleId ) {
        var $modal = $( '#aura-veh-modal-photos' );
        $modal.find( '#aura-veh-photos-vehicle-id' ).val( vehicleId );
        $modal.find( '#aura-veh-photos-msg' ).hide().text( '' );
        $modal.find( '#aura-veh-photo-upload-btn' ).hide();
        $modal.find( '#aura-veh-photo-filename' ).text( '' );
        $modal.find( '#aura-veh-photo-file' ).val( '' );

        openModal( '#aura-veh-modal-photos', { async: true, type: 'list' } );
        loadPhotosGallery( vehicleId );
    }

    function loadPhotosGallery( vehicleId ) {
        var $modal = $( '#aura-veh-modal-photos' );
        api( API + '/' + vehicleId, 'GET' ).done( function ( v ) {
            var $gallery = $( '#aura-veh-photos-gallery' ).empty();
            var photos   = v.photos || [];

            if ( ! photos.length ) {
                $gallery.html( '<p class="aura-veh-muted-empty">' + escHtml( __( 'Sin fotos.', 'aura-suite' ) ) + '</p>' );
                return;
            }

            $.each( photos, function ( i, p ) {
                var url      = ( typeof p === 'object' ) ? p.url : p;
                var filename = ( typeof p === 'object' ) ? p.filename : p;
                var $item = $( '<div class="aura-veh-photo-item">' );
                var $img  = $( '<img>' ).attr( { src: url, alt: '' } ).css( { width: '120px', height: '90px', objectFit: 'cover', borderRadius: '8px', display: 'block' } );
                $item.append( $img );

                if ( CFG.canEdit ) {
                    var $del = $( '<button type="button">' ).attr( 'title', __( 'Eliminar foto', 'aura-suite' ) )
                        .addClass( 'btn btn-rose btn-sm' )
                        .css( { marginTop: '6px', width: '100%' } )
                        .html( '<span class="dashicons dashicons-trash"></span>' )
                        .on( 'click', function () {
                            if ( confirm( __( '¿Eliminar esta foto?', 'aura-suite' ) ) ) {
                                deletePhoto( vehicleId, filename );
                            }
                        } );
                    $item.append( $del );
                }

                $gallery.append( $item );
            } );
        } ).always( function () {
            if ( $modal.length && $modal[0]._auraSkeletonActive ) {
                hideModalSkeleton( $modal );
            }
        } );
    }

    function deletePhoto( vehicleId, filename ) {
        api( API + '/' + vehicleId + '/photos', 'DELETE', { filename: filename } ).done( function () {
            showMsg( $( '#aura-veh-photos-msg' ), TXT.photo_deleted, false );
            loadPhotosGallery( vehicleId );
            loadVehicles();
        } ).fail( function ( xhr ) {
            var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
            showMsg( $( '#aura-veh-photos-msg' ), msg, true );
        } );
    }

    // ══════════════════════════════════════════════════════════════
    // MODAL: Eliminar
    // ══════════════════════════════════════════════════════════════

    function openDeleteModal( vehicleId ) {
        $( '#aura-veh-delete-vehicle-id' ).val( vehicleId );
        openModal( '#aura-veh-modal-delete' );
    }

    // ── Notificación admin ────────────────────────────────────────

    function showAdminNotice( msg, type ) {
        var cls   = type === 'error' ? 'notice-error' : 'notice-success';
        var $note = $( '<div class="notice ' + cls + ' is-dismissible"><p>' + escHtml( msg ) + '</p></div>' );
        $( '.wp-header-end' ).after( $note );
        setTimeout( function () { $note.fadeOut( function () { $note.remove(); } ); }, 4000 );
    }

    // ══════════════════════════════════════════════════════════════
    // INIT — Eventos
    // ══════════════════════════════════════════════════════════════

    $( function () {

        // Inicializar DataTables
        try {
            initTable();
        } catch ( e ) {
            // DataTables no disponible (CDN bloqueado, conflicto, etc.)
            // Los handlers de eventos siguen funcionando
            console.error( 'DataTables init error:', e );
        }
        loadVehicles();

        // Precargar áreas para los selects
        api( CFG.apiBase + 'vehicles/areas-dropdown', 'GET' ).done( function ( res ) {
            _allAreas = res.items || [];

            // Poblar filtro de áreas si #aura-veh-filter-area existe
            var $filterArea = $( '#aura-veh-filter-area' );
            if ( $filterArea.length && ! $filterArea.find( 'option' ).length ) {
                fillAreaSelect( $filterArea, [] );
            }
        } );

        // Inicializar autocompletados con fotos de perfil en selector de usuarios (escala a miles de usuarios)
        if ( typeof window.AuraThirdPartySelector !== 'undefined' && typeof window.AuraThirdPartySelector.attach === 'function' ) {
            window.AuraThirdPartySelector.attach( {
                input           : '#veh-owner-quick-search',
                allowUsers      : true,
                onlyUsers       : true,
                clearAfterSelect: true,
                onSelect        : function ( item ) {
                    _formOwner = normalizeUserEntry( item );
                    renderFormOwnerCard();
                },
            } );
            window.AuraThirdPartySelector.attach( {
                input           : '#veh-auth-quick-search',
                allowUsers      : true,
                onlyUsers       : true,
                clearAfterSelect: true,
                onSelect        : function ( item ) {
                    addAuthUserToForm( item );
                },
            } );
            window.AuraThirdPartySelector.attach( {
                input           : '#aura-veh-users-quick-search',
                allowUsers      : true,
                onlyUsers       : true,
                clearAfterSelect: true,
                onSelect        : function ( item ) {
                    var vehId = $( '#aura-veh-users-vehicle-id' ).val();
                    var level = $( '#aura-veh-user-level' ).val() || 'operator';
                    var user  = normalizeUserEntry( item );
                    if ( vehId && user ) {
                        assignVehicleUserApi( vehId, user.user_id, level );
                    }
                },
            } );
        }

        // ── Nuevo vehículo ────────────────────────────────────────
        $( document ).on( 'click', '#aura-veh-btn-create', function ( e ) {
            e.preventDefault();
            openFormModal( null );
        } );

        // ── Acciones de la tabla ──────────────────────────────────
        $( document ).on( 'click', '.aura-veh-action', function () {
            var $btn   = $( this );
            var action = $btn.data( 'action' );
            var id     = $btn.data( 'id' );

            switch ( action ) {
                case 'view':
                    openViewModal( id );
                    break;
                case 'documents':
                    openDocumentsModal( id, ( $btn.data( 'plate' ) || '' ) + ( $btn.data( 'name' ) ? ' — ' + $btn.data( 'name' ) : '' ) );
                    break;
                case 'edit':
                    openFormModal( id );
                    break;
                case 'areas':
                    openAreasModal( id );
                    break;
                case 'users':
                    openUsersModal( id );
                    break;
                case 'photos':
                    openPhotosModal( id );
                    break;
                case 'unavailable':
                    openUnavailableModal( id );
                    break;
                case 'restore':
                    if ( confirm( __( '¿Restaurar este vehículo?', 'aura-suite' ) ) ) {
                        api( API + '/' + id + '/restore', 'POST' ).done( function () {
                            showAdminNotice( TXT.restored, 'success' );
                            loadVehicles();
                        } ).fail( function () { showToast( TXT.error, 'error' ); } );
                    }
                    break;
                case 'transfer':
                    openTransferModal( id );
                    break;
                case 'qr':
                    openQrModal( id, $btn.data( 'plate' ) + ' — ' + $btn.data( 'name' ) );
                    break;
                case 'delete':
                    openDeleteModal( id );
                    break;
            }
        } );

        $( document ).on( 'click', '.aura-veh-view-qbtn', function () {
            var $btn   = $( this );
            var action = $btn.data( 'action' );
            var id     = $btn.data( 'id' );
            closeModal( '#aura-veh-modal-view' );
            if ( action === 'edit' ) {
                openFormModal( id );
            } else if ( action === 'documents' ) {
                openDocumentsModal( id, ( $btn.data( 'plate' ) || '' ) + ( $btn.data( 'name' ) ? ' — ' + $btn.data( 'name' ) : '' ) );
            } else if ( action === 'areas' ) {
                openAreasModal( id );
            } else if ( action === 'users' ) {
                openUsersModal( id );
            } else if ( action === 'photos' ) {
                openPhotosModal( id );
            } else if ( action === 'qr' ) {
                openQrModal( id, ( $btn.data( 'plate' ) || '' ) + ' — ' + ( $btn.data( 'name' ) || '' ) );
            }
        } );

        // ── Lightbox de imagen desde tabla o modal detalle ──────
        $( document ).on( 'click', '.aura-veh-thumb-trigger', function () {
            var full  = $( this ).data( 'img-url' );
            var title = $( this ).data( 'preview-title' ) || '';
            if ( ! full ) {
                return;
            }
            _lightboxImages = [ full ];
            _lightboxIndex  = 0;
            renderLightboxThumbs();
            $( '#aura-veh-lightbox-title' ).text( title || __( 'Vista completa', 'aura-suite' ) );
            updateLightboxImage( full );
            openModal( '#aura-veh-modal-lightbox' );
        } );

        // ── Lightbox de imagen en modal detalle ────────────────
        $( document ).on( 'click', '.aura-veh-view-photo-img', function () {
            var src = $( this ).data( 'full' ) || $( this ).attr( 'src' );
            if ( ! src ) {
                return;
            }
            var idx = parseInt( $( this ).data( 'index' ), 10 );
            if ( isNaN( idx ) ) {
                idx = 0;
            }
            _lightboxIndex = idx;
            updateLightboxImage( src );
            openModal( '#aura-veh-modal-lightbox' );
        } );

        $( document ).on( 'click', '#aura-veh-lightbox-prev', function () {
            if ( _lightboxImages.length <= 1 ) {
                return;
            }
            _lightboxIndex = ( _lightboxIndex - 1 + _lightboxImages.length ) % _lightboxImages.length;
            updateLightboxImage( _lightboxImages[ _lightboxIndex ] );
        } );

        $( document ).on( 'click', '#aura-veh-lightbox-next', function () {
            if ( _lightboxImages.length <= 1 ) {
                return;
            }
            _lightboxIndex = ( _lightboxIndex + 1 ) % _lightboxImages.length;
            updateLightboxImage( _lightboxImages[ _lightboxIndex ] );
        } );

        // ── Propiedad / Visibilidad y Explorador de Usuarios en Formulario ──
        $( document ).on( 'change', '#veh-ownership_scope, #veh-visibility_mode', syncOwnershipVisibilityUI );

        $( document ).on( 'click', '#veh-owner-explore-btn', function ( e ) {
            e.preventDefault();
            openVehicleUserExplorer( {
                modalTitle    : __( 'Seleccionar Propietario / Responsable', 'aura-suite' ),
                modalSubtitle : __( 'Filtra por rol o área y elige el usuario responsable del vehículo.', 'aura-suite' ),
                onSelect      : function ( item ) {
                    _formOwner = normalizeUserEntry( item );
                    renderFormOwnerCard();
                },
            } );
        } );

        $( document ).on( 'click', '#veh-owner-clear-btn', function ( e ) {
            e.preventDefault();
            _formOwner = null;
            renderFormOwnerCard();
        } );

        $( document ).on( 'click', '#veh-auth-explore-btn', function ( e ) {
            e.preventDefault();
            var currentIds = $.map( _formAuthUsers, function ( u ) { return parseInt( u.user_id, 10 ); } );
            openVehicleUserExplorer( {
                modalTitle      : __( 'Agregar Usuarios Autorizados', 'aura-suite' ),
                modalSubtitle   : __( 'Haz clic en «Agregar» sobre uno o varios usuarios (puedes filtrar por rol y área).', 'aura-suite' ),
                multiSelect     : true,
                selectedUserIds : currentIds,
                closeLabel      : __( 'Listo', 'aura-suite' ),
                onSelect        : function ( item ) {
                    addAuthUserToForm( item );
                },
            } );
        } );

        $( document ).on( 'click', '#veh-auth-clear-all-btn', function ( e ) {
            e.preventDefault();
            _formAuthUsers = [];
            renderFormAuthUsersList();
        } );

        // ── Modal Usuarios Autorizados (ACL): Explorador y filtro local ──
        $( document ).on( 'click', '#aura-veh-users-explore-btn', function ( e ) {
            e.preventDefault();
            var vehicleId  = $( '#aura-veh-users-vehicle-id' ).val();
            var level      = $( '#aura-veh-user-level' ).val() || 'operator';
            var currentIds = $.map( _modalUsersCache, function ( u ) { return parseInt( u.user_id, 10 ); } );
            openVehicleUserExplorer( {
                modalTitle      : __( 'Explorar Usuarios del Sistema', 'aura-suite' ),
                modalSubtitle   : __( 'Agrega uno o varios usuarios con acceso directo a este vehículo.', 'aura-suite' ),
                multiSelect     : true,
                selectedUserIds : currentIds,
                closeLabel      : __( 'Listo', 'aura-suite' ),
                onSelect        : function ( item ) {
                    var user = normalizeUserEntry( item );
                    if ( vehicleId && user ) {
                        assignVehicleUserApi( vehicleId, user.user_id, level );
                    }
                },
            } );
        } );

        $( document ).on( 'input', '#aura-veh-users-filter-local', function () {
            renderCurrentUsers( _modalUsersCache, _modalUsersVehId );
        } );

        // ── Guardar formulario ────────────────────────────────────
        $( document ).on( 'click', '#aura-veh-form-submit', submitForm );

        // ── Asignar área ──────────────────────────────────────────
        $( document ).on( 'click', '#aura-veh-area-assign-btn', function () {
            var vehicleId = $( '#aura-veh-areas-vehicle-id' ).val();
            var areaId    = $( '#aura-veh-area-select' ).val();

            if ( ! areaId ) {
                showMsg( $( '#aura-veh-areas-msg' ), __( 'Elige un área.', 'aura-suite' ), true );
                return;
            }

            api( API + '/' + vehicleId + '/areas', 'POST', { area_id: parseInt( areaId ) } ).done( function () {
                showMsg( $( '#aura-veh-areas-msg' ), TXT.area_assigned, false );
                reloadAreasInModal( vehicleId );
                loadVehicles();
            } ).fail( function ( xhr ) {
                var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
                showMsg( $( '#aura-veh-areas-msg' ), msg, true );
            } );
        } );

        // ── Dar de baja ───────────────────────────────────────────
        $( document ).on( 'click', '#aura-veh-unavail-submit', function () {
            var vehicleId = $( '#aura-veh-unavail-vehicle-id' ).val();
            var reason    = $( '#aura-veh-unavail-reason' ).val().trim();
            var notes     = $( '#aura-veh-unavail-notes' ).val().trim();

            if ( ! reason ) {
                showMsg( $( '#aura-veh-unavail-msg' ), __( 'El motivo es obligatorio.', 'aura-suite' ), true );
                return;
            }

            api( API + '/' + vehicleId + '/unavailable', 'POST', { reason: reason, notes: notes } ).done( function () {
                closeAllModals();
                showAdminNotice( TXT.unavailable_done, 'success' );
                loadVehicles();
            } ).fail( function ( xhr ) {
                var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
                showMsg( $( '#aura-veh-unavail-msg' ), msg, true );
            } );
        } );

        // ── Transferir ────────────────────────────────────────────
        $( document ).on( 'click', '#aura-veh-transfer-submit', function () {
            var vehicleId = $( '#aura-veh-transfer-vehicle-id' ).val();
            var from      = $( '#aura-veh-transfer-from' ).val();
            var to        = $( '#aura-veh-transfer-to' ).val();

            if ( ! from || ! to ) {
                showMsg( $( '#aura-veh-transfer-msg' ), __( 'Selecciona origen y destino.', 'aura-suite' ), true );
                return;
            }
            if ( from === to ) {
                showMsg( $( '#aura-veh-transfer-msg' ), __( 'El origen y destino no pueden ser iguales.', 'aura-suite' ), true );
                return;
            }

            api( API + '/' + vehicleId + '/transfer', 'POST', { from_area: parseInt( from ), to_area: parseInt( to ) } ).done( function () {
                closeAllModals();
                showAdminNotice( TXT.transferred, 'success' );
                loadVehicles();
            } ).fail( function ( xhr ) {
                var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
                showMsg( $( '#aura-veh-transfer-msg' ), msg, true );
            } );
        } );

        // ── Confirmar eliminar ────────────────────────────────────
        $( document ).on( 'click', '#aura-veh-delete-confirm', function () {
            var vehicleId = $( '#aura-veh-delete-vehicle-id' ).val();

            api( API + '/' + vehicleId, 'DELETE' ).done( function () {
                closeAllModals();
                showAdminNotice( TXT.deleted, 'success' );
                loadVehicles();
            } ).fail( function ( xhr ) {
                var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
                closeAllModals();
                showAdminNotice( msg, 'error' );
            } );
        } );

        // ── Fotos: seleccionar archivo ────────────────────────────
        $( document ).on( 'change', '#aura-veh-photo-file', function () {
            var file = this.files[0];
            if ( file ) {
                $( '#aura-veh-photo-filename' ).text( file.name );
                $( '#aura-veh-photo-upload-btn' ).show();
            } else {
                $( '#aura-veh-photo-filename' ).text( '' );
                $( '#aura-veh-photo-upload-btn' ).hide();
            }
        } );

        // ── Fotos: subir ──────────────────────────────────────────
        $( document ).on( 'click', '#aura-veh-photo-upload-btn', function () {
            var vehicleId = $( '#aura-veh-photos-vehicle-id' ).val();
            var fileInput = $( '#aura-veh-photo-file' )[0];

            if ( ! fileInput.files.length ) return;

            var fd = new FormData();
            fd.append( 'photo', fileInput.files[0] );

            var $btn = $( this ).prop( 'disabled', true ).text( '…' );

            api( API + '/' + vehicleId + '/photos', 'POST', fd, true ).done( function () {
                showMsg( $( '#aura-veh-photos-msg' ), TXT.photo_uploaded, false );
                $( '#aura-veh-photo-file' ).val( '' );
                $( '#aura-veh-photo-filename' ).text( '' );
                $( '#aura-veh-photo-upload-btn' ).hide();
                loadPhotosGallery( vehicleId );
                loadVehicles();
            } ).fail( function ( xhr ) {
                var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
                showMsg( $( '#aura-veh-photos-msg' ), msg, true );
            } ).always( function () {
                $btn.prop( 'disabled', false ).html( escHtml( __( 'Subir', 'aura-suite' ) ) );
            } );
        } );

        // ── Filtros ───────────────────────────────────────────────
        $( document ).on( 'click', '#aura-veh-filter-apply', function () {
            _filters.search  = $( '#aura-veh-search' ).val();
            _filters.status  = $( '#aura-veh-filter-status' ).val();
            _filters.type    = $( '#aura-veh-filter-type' ).val();
            _filters.area_id = $( '#aura-veh-filter-area' ).val() || 0;
            loadVehicles();
        } );

        $( document ).on( 'click', '#aura-veh-filter-clear', function () {
            $( '#aura-veh-search' ).val( '' );
            $( '#aura-veh-filter-status' ).val( '' );
            $( '#aura-veh-filter-type' ).val( '' );
            $( '#aura-veh-filter-area' ).val( '' );
            _filters = { search: '', status: '', type: '', area_id: 0 };
            loadVehicles();
        } );

        $( '#aura-veh-search' ).on( 'keypress', function ( e ) {
            if ( e.which === 13 ) $( '#aura-veh-filter-apply' ).trigger( 'click' );
        } );

        // ── Cerrar modales (con guardia de backdrop en 2 fases + soporte nested) ──
        $( document ).on( 'mousedown', '.aura-veh-modal-overlay', function ( e ) {
            _vehBackdropMouseDown = ( e.target === this );
        } );
        $( document ).on( 'click', '.aura-veh-modal-close', function () {
            var $modal = $( this ).closest( '.aura-veh-modal' );
            if ( $modal.attr( 'data-nested-modal' ) === 'true' ) {
                closeNestedModal( $modal );
                return;
            }
            closeAllModals();
        } );
        $( document ).on( 'click', '.aura-veh-modal-overlay', function ( e ) {
            if ( _vehBackdropMouseDown && e.target === this ) {
                var $modal = $( this ).closest( '.aura-veh-modal' );
                if ( $modal.attr( 'data-nested-modal' ) === 'true' ) {
                    closeNestedModal( $modal );
                } else {
                    closeAllModals();
                }
            }
            _vehBackdropMouseDown = false;
        } );

        $( document ).on( 'keydown', function ( e ) {
            if ( e.key === 'Escape' ) {
                if ( $( '#aura-tp-explorer-modal:visible' ).length ) {
                    $( '#aura-tp-explorer-modal' ).hide();
                    return;
                }
                var $nestedOpen = $( '.aura-veh-modal[data-nested-modal="true"]' ).filter( function () {
                    return $( this ).is( ':visible' );
                } );
                if ( $nestedOpen.length ) {
                    closeNestedModal( $nestedOpen.last() );
                    return;
                }
                closeAllModals();
            }
        } );

        // ── Foto principal: Seleccionar desde Media Library ───────
        $( document ).on( 'click', '#aura-veh-photo-select-btn', function () {
            if ( typeof wp === 'undefined' || ! wp.media ) {
                showToast( __( 'La librería de medios no está disponible.', 'aura-suite' ), 'error' );
                return;
            }

            var frame = wp.media( {
                title   : __( 'Seleccionar foto del vehículo', 'aura-suite' ),
                button  : { text: __( 'Usar esta imagen', 'aura-suite' ) },
                multiple: false,
                library : { type: 'image' },
            } );

            frame.on( 'select', function () {
                var att = frame.state().get( 'selection' ).first().toJSON();
                _cropAttachId = att.id;
                openVehCropModal( att.url );
            } );

            frame.open();
        } );

        // Quitar foto principal
        $( document ).on( 'click', '#aura-veh-photo-remove-btn', function () {
            $( '#veh-photo' ).val( 0 );
            $( '#aura-veh-photo-preview' ).empty();
            $( this ).hide();
        } );

        // ── Cropper.js: Abrir modal ───────────────────────────────
        function openVehCropModal( imgUrl ) {
            var $modal = $( '#aura-veh-crop-modal' );
            var $img   = $( '#aura-veh-crop-img' );
            $img.attr( 'src', imgUrl );
            $( '#aura-veh-crop-msg' ).hide().text( '' );

            if ( _cropperInst ) {
                _cropperInst.destroy();
                _cropperInst = null;
            }

            function mountCropper() {
                if ( ! $modal.is( ':visible' ) || $modal[0]._auraSkeletonActive ) {
                    return;
                }
                if ( _cropperInst ) {
                    _cropperInst.destroy();
                    _cropperInst = null;
                }
                var initFn = function () {
                    if ( ! $modal.is( ':visible' ) || $modal[0]._auraSkeletonActive ) {
                        return;
                    }
                    _cropperInst = new Cropper( $img[0], {
                        aspectRatio  : 4 / 3,
                        viewMode     : 1,
                        dragMode     : 'move',
                        autoCropArea : 1,
                        restore      : false,
                        guides       : true,
                        center       : true,
                        highlight    : true,
                        cropBoxMovable  : true,
                        cropBoxResizable: true,
                    } );
                };

                if ( $img[0].complete && $img[0].naturalWidth ) {
                    initFn();
                } else {
                    $img.off( 'load.vehcrop' ).on( 'load.vehcrop', initFn );
                }
            }

            $modal.off( 'aura:modal-ready.vehcrop' ).on( 'aura:modal-ready.vehcrop', mountCropper );
            openModal( '#aura-veh-crop-modal', { duration: 240, type: 'view' } );
        }

        // ── Cropper.js: Aplicar recorte ───────────────────────────
        $( document ).on( 'click', '#aura-veh-crop-apply', function () {
            if ( ! _cropperInst ) return;

            var $btn  = $( this ).prop( 'disabled', true ).text( '…' );
            var $msg  = $( '#aura-veh-crop-msg' );
            var data  = _cropperInst.getData( true );

            $.ajax( {
                url     : CFG.ajaxurl,
                method  : 'POST',
                data    : {
                    action       : 'aura_vehicle_crop_photo',
                    nonce        : CFG.vehNonce,
                    attachment_id: _cropAttachId,
                    x            : data.x,
                    y            : data.y,
                    width        : data.width,
                    height       : data.height,
                },
            } ).done( function ( res ) {
                if ( res.success ) {
                    var d = res.data;
                    $( '#veh-photo' ).val( d.attachment_id );
                    $( '#aura-veh-photo-preview' ).html(
                        '<img src="' + escHtml( d.thumb_url ) + '" alt="" style="max-height:80px;border-radius:4px;display:block;">'
                    );
                    $( '#aura-veh-photo-remove-btn' ).show();

                    if ( _cropperInst ) { _cropperInst.destroy(); _cropperInst = null; }
                    closeNestedModal( $( '#aura-veh-crop-modal' ) );
                } else {
                    var errMsg = ( res.data && res.data.message ) ? res.data.message : __( 'Error al procesar la imagen.', 'aura-suite' );
                    $msg.html( '<p class="notice-error" style="padding:6px 10px;margin:0;">' + escHtml( errMsg ) + '</p>' ).show();
                }
            } ).fail( function () {
                $msg.html( '<p class="notice-error" style="padding:6px 10px;margin:0;">' + escHtml( __( 'Error de conexión.', 'aura-suite' ) ) + '</p>' ).show();
            } ).always( function () {
                $btn.prop( 'disabled', false ).text( __( 'Aplicar recorte', 'aura-suite' ) );
            } );
        } );

        // Cerrar crop modal limpia el cropper (usa closeNestedModal global sin perder scroll lock padre)
        $( document ).on( 'click', '#aura-veh-crop-modal .aura-veh-modal-close', function () {
            if ( _cropperInst ) { _cropperInst.destroy(); _cropperInst = null; }
        } );

    } );

    // ══════════════════════════════════════════════════════════════
    // MODAL: Código QR
    // ══════════════════════════════════════════════════════════════

    var _qrInstance = null;  // QRCode instance actual
    var _qrUrl      = '';    // URL actual del QR
    var _qrVehicleId = 0;

    function openQrModal( vehicleId, vehicleName ) {
        _qrVehicleId = vehicleId;
        var $modal = $( '#aura-veh-modal-qr' );

        $modal.find( '#aura-veh-qr-vehicle-id' ).val( vehicleId );
        $modal.find( '#aura-veh-qr-vehicle-name' ).text( vehicleName );
        $modal.find( '#aura-veh-qr-loader' ).show();
        $modal.find( '#aura-veh-qr-canvas-wrap' ).hide();
        $modal.find( '#aura-veh-qr-empty' ).hide();
        $modal.find( '#aura-veh-qr-actions' ).hide();
        $modal.find( '#aura-veh-qr-msg' ).hide();
        $modal.find( '#aura-veh-qr-generate' ).hide();
        if ( ! CFG.canEdit ) {
            $modal.find( '#aura-veh-qr-invalidate' ).hide();
        } else {
            $modal.find( '#aura-veh-qr-invalidate' ).show();
        }

        openModal( '#aura-veh-modal-qr', { async: true, type: 'qr' } );

        // Consultar QR existente (idempotente)
        api( CFG.apiBase + 'vehicles/' + vehicleId + '/qr', 'GET' ).done( function ( res ) {
            $modal.find( '#aura-veh-qr-loader' ).hide();

            if ( res.has_qr ) {
                renderQrCode( res.qr_token, res.qr_url );
            } else {
                // Sin QR: mostrar botón generar solo si tiene permiso de edición
                $modal.find( '#aura-veh-qr-empty' ).show();
                if ( CFG.canEdit ) {
                    $modal.find( '#aura-veh-qr-generate' ).show();
                }
            }
        } ).fail( function () {
            $modal.find( '#aura-veh-qr-loader' ).hide();
            $modal.find( '#aura-veh-qr-empty' ).show();
            if ( CFG.canEdit ) {
                $modal.find( '#aura-veh-qr-generate' ).show();
            }
        } ).always( function () {
            hideModalSkeleton( $modal );
        } );
    }

    function renderQrCode( token, url ) {
        _qrUrl = url;
        var $wrap = $( '#aura-veh-qr-canvas-wrap' );
        var $canvas = $( '#aura-veh-qr-canvas' ).empty();

        // Generar QR con QRCode.js
        if ( typeof QRCode !== 'undefined' ) {
            _qrInstance = new QRCode( $canvas[0], {
                text        : url,
                width       : 220,
                height      : 220,
                colorDark   : '#1a1a2e',
                colorLight  : '#ffffff',
                correctLevel: QRCode.CorrectLevel.H,
            } );
        }

        $( '#aura-veh-qr-url-text' ).text( url );
        $wrap.show();
        $( '#aura-veh-qr-actions' ).css( 'display', 'flex' ).show();
    }

    function updateLightboxImage( src ) {
        $( '#aura-veh-lightbox-img' ).attr( 'src', src || '' );

        var hasGallery = _lightboxImages.length > 1;
        $( '#aura-veh-lightbox-prev, #aura-veh-lightbox-next' ).prop( 'disabled', ! hasGallery );

        if ( _lightboxImages.length ) {
            $( '#aura-veh-lightbox-counter' ).text( ( _lightboxIndex + 1 ) + ' / ' + _lightboxImages.length );
        } else {
            $( '#aura-veh-lightbox-counter' ).text( '1 / 1' );
        }

        $( '#aura-veh-lightbox-thumbs .aura-veh-lightbox-thumb' ).removeClass( 'is-active' );
        $( '#aura-veh-lightbox-thumbs .aura-veh-lightbox-thumb[data-index="' + _lightboxIndex + '"]' ).addClass( 'is-active' );
    }

    function renderLightboxThumbs() {
        var $wrap = $( '#aura-veh-lightbox-thumbs' ).empty();

        if ( ! _lightboxImages.length ) {
            return;
        }

        $.each( _lightboxImages, function ( idx, url ) {
            var $btn = $( '<button type="button" class="aura-veh-lightbox-thumb"></button>' ).attr( 'aria-label', __( 'Ir a foto', 'aura-suite' ) )
                .attr( 'data-index', idx )
                .append( $( '<img alt="">' ).attr( 'src', url ) );

            if ( idx === _lightboxIndex ) {
                $btn.addClass( 'is-active' );
            }

            $wrap.append( $btn );
        } );
    }

    $( document ).on( 'click', '.aura-veh-lightbox-thumb', function () {
        var idx = parseInt( $( this ).data( 'index' ), 10 );
        if ( isNaN( idx ) || !_lightboxImages[ idx ] ) {
            return;
        }

        _lightboxIndex = idx;
        updateLightboxImage( _lightboxImages[ _lightboxIndex ] );
    } );

    $( document ).on( 'keydown', function ( e ) {
        if ( $( '#aura-veh-modal-lightbox' ).is( ':visible' ) ) {
            if ( e.key === 'ArrowLeft' ) {
                $( '#aura-veh-lightbox-prev' ).trigger( 'click' );
            }
            if ( e.key === 'ArrowRight' ) {
                $( '#aura-veh-lightbox-next' ).trigger( 'click' );
            }
        }
    } );

    // Generar QR (primera vez)
    $( document ).on( 'click', '#aura-veh-qr-generate', function () {
        var vehicleId = $( '#aura-veh-qr-vehicle-id' ).val();
        var $btn = $( this ).prop( 'disabled', true ).text( '…' );

        api( CFG.apiBase + 'vehicles/' + vehicleId + '/qr', 'POST' ).done( function ( res ) {
            $( '#aura-veh-qr-empty' ).hide();
            $( '#aura-veh-qr-generate' ).hide();
            renderQrCode( res.qr_token, res.qr_url );
        } ).fail( function () {
            showMsg( $( '#aura-veh-qr-msg' ), __( 'Error al generar el QR.', 'aura-suite' ), true );
        } ).always( function () {
            $btn.prop( 'disabled', false ).text( __( 'Generar QR', 'aura-suite' ) );
        } );
    } );

    // Invalidar / regenerar QR (solo usuarios con permiso aura_vehicles_edit)
    $( document ).on( 'click', '#aura-veh-qr-invalidate', function () {
        if ( ! CFG.canEdit ) { return; }
        if ( ! confirm( __( '¿Regenerar el QR? El código impreso anterior quedará inválido.', 'aura-suite' ) ) ) { return; }
        var vehicleId = $( '#aura-veh-qr-vehicle-id' ).val();
        var $btn = $( this ).prop( 'disabled', true ).text( '…' );

        $( '#aura-veh-qr-canvas' ).empty();
        _qrInstance = null;

        api( CFG.apiBase + 'vehicles/' + vehicleId + '/qr', 'DELETE' ).done( function ( res ) {
            renderQrCode( res.qr_token, res.qr_url );
            showMsg( $( '#aura-veh-qr-msg' ), __( 'QR regenerado. El anterior ya no es válido.', 'aura-suite' ), false );
        } ).fail( function () {
            showMsg( $( '#aura-veh-qr-msg' ), __( 'Error al regenerar el QR.', 'aura-suite' ), true );
        } ).always( function () {
            $btn.prop( 'disabled', false ).html( '<span class="dashicons dashicons-update" style="vertical-align:middle;"></span> ' + escHtml( __( 'Regenerar QR', 'aura-suite' ) ) );
        } );
    } );

    // Descargar QR como PNG
    $( document ).on( 'click', '#aura-veh-qr-download', function () {
        var $img = $( '#aura-veh-qr-canvas img' ).first();
        if ( ! $img.length ) { return; }
        var a = document.createElement( 'a' );
        a.href     = $img.attr( 'src' );
        a.download = 'qr-vehiculo-' + $( '#aura-veh-qr-vehicle-id' ).val() + '.png';
        a.click();
    } );

    // Copiar URL al portapapeles
    $( document ).on( 'click', '#aura-veh-qr-copy', function () {
        if ( _qrUrl && navigator.clipboard ) {
            navigator.clipboard.writeText( _qrUrl ).then( function () {
                showMsg( $( '#aura-veh-qr-msg' ), __( 'URL copiada al portapapeles.', 'aura-suite' ), false );
            } );
        }
    } );

    // Imprimir QR — Hoja Carta a todo color con múltiples formatos elegantes de etiquetas
    $( document ).on( 'click', '#aura-veh-qr-print', function () {
        var $img = $( '#aura-veh-qr-canvas img' ).first();
        if ( ! $img.length ) { return; }

        var vehicleName = $( '#aura-veh-qr-vehicle-name' ).text();
        var imgSrc      = $img.attr( 'src' );
        var printQrSrc  = imgSrc;
        var url         = _qrUrl;
        var siteName    = document.title
            .replace( /^.*?[‹<]\s*/, '' )
            .replace( /\s*[–—].*/, '' )
            .trim() || 'AURA';

        // Preparar QR en alta resolución (1024×1024px) para impresión nítida en todas las etiquetas
        var qrCanvasEl = $( '#aura-veh-qr-canvas canvas' ).first().get( 0 );
        if ( qrCanvasEl ) {
            try {
                var hiResCanvas = document.createElement( 'canvas' );
                hiResCanvas.width = 1024;
                hiResCanvas.height = 1024;
                var hiResCtx = hiResCanvas.getContext( '2d' );
                if ( hiResCtx ) {
                    hiResCtx.imageSmoothingEnabled = false;
                    hiResCtx.drawImage( qrCanvasEl, 0, 0, 1024, 1024 );
                    printQrSrc = hiResCanvas.toDataURL( 'image/png' );
                }
            } catch ( e ) {
                printQrSrc = imgSrc;
            }
        }

        // Extraer placa del nombre (formato «PLACA — Marca Modelo»)
        var plateMatch = vehicleName.match( /^([A-Z0-9\-]+)\s*[–—]\s*(.*)$/ );
        var plate      = plateMatch ? plateMatch[1] : vehicleName;
        var modelName  = ( plateMatch && plateMatch[2] ) ? plateMatch[2] : vehicleName;

        var safePlate = escHtml( plate );
        var safeModel = escHtml( modelName );
        var safeSite  = escHtml( siteName );
        var safeUrl   = escHtml( url );
        var safeQr    = escHtml( printQrSrc );

        function buildBoardCard() {
            return '<div class="lbl-card">' +
                '<div class="lbl-card-top">' +
                    '<div class="lbl-card-brand">' +
                        '<span class="lbl-pill">' + escHtml( __( 'CONTROL QR · FLOTA', 'aura-suite' ) ) + '</span>' +
                        '<span class="lbl-site">' + safeSite + '</span>' +
                    '</div>' +
                    '<div class="lbl-plate-badge">' + safePlate + '</div>' +
                '</div>' +
                '<div class="lbl-card-body">' +
                    '<div class="lbl-qr-frame"><img src="' + safeQr + '" alt="QR"></div>' +
                    '<div class="lbl-card-info">' +
                        '<div class="lbl-model">' + safeModel + '</div>' +
                        '<div class="lbl-tip">📱 ' + escHtml( __( 'Escanea con tu celular para registrar salida o retorno.', 'aura-suite' ) ) + '</div>' +
                        '<div class="lbl-url">' + safeUrl + '</div>' +
                    '</div>' +
                '</div>' +
                '<div class="lbl-card-foot">' +
                    '<span>🚗 ' + escHtml( __( 'Tablero / Guantera', 'aura-suite' ) ) + '</span>' +
                    '<span>✂ ' + escHtml( __( '85 × 54 mm', 'aura-suite' ) ) + '</span>' +
                '</div>' +
            '</div>';
        }

        function buildHangTag() {
            return '<div class="lbl-hang">' +
                '<div class="lbl-hang-head">' +
                    '<div class="lbl-hole"></div>' +
                    '<span class="lbl-hang-kicker">' + safeSite + '</span>' +
                    '<div class="lbl-plate-badge lbl-plate-badge--lg">' + safePlate + '</div>' +
                '</div>' +
                '<div class="lbl-hang-body">' +
                    '<div class="lbl-qr-frame"><img src="' + safeQr + '" alt="QR"></div>' +
                    '<div class="lbl-model">' + safeModel + '</div>' +
                    '<div class="lbl-tip">' + escHtml( __( 'Escanea para bitácora rápida', 'aura-suite' ) ) + '</div>' +
                '</div>' +
                '<div class="lbl-hang-foot">' + escHtml( __( 'Colgante Volante / Espejo', 'aura-suite' ) ) + '</div>' +
            '</div>';
        }

        function buildWindshieldSticker() {
            return '<div class="lbl-sticker">' +
                '<div class="lbl-sticker-head">' +
                    '<span class="lbl-sticker-tag">' + escHtml( __( 'ESCANEA AQUÍ', 'aura-suite' ) ) + '</span>' +
                    '<span class="lbl-sticker-plate">' + safePlate + '</span>' +
                '</div>' +
                '<div class="lbl-sticker-qr"><img src="' + safeQr + '" alt="QR"></div>' +
                '<div class="lbl-sticker-foot">' +
                    '<strong>' + safeModel + '</strong>' +
                    '<span>' + safeSite + ' · ' + escHtml( __( 'Parabrisas / Puerta', 'aura-suite' ) ) + '</span>' +
                '</div>' +
            '</div>';
        }

        function buildKeyFob() {
            return '<div class="lbl-key">' +
                '<div class="lbl-key-rail">' +
                    '<span class="lbl-hole lbl-hole--sm"></span>' +
                '</div>' +
                '<div class="lbl-key-info">' +
                    '<span class="lbl-key-plate">' + safePlate + '</span>' +
                    '<span class="lbl-key-model">' + safeModel + '</span>' +
                    '<span class="lbl-key-site">' + safeSite + '</span>' +
                '</div>' +
                '<div class="lbl-key-qr"><img src="' + safeQr + '" alt="QR"></div>' +
            '</div>';
        }

        function buildVisorBanner() {
            return '<div class="lbl-visor">' +
                '<div class="lbl-visor-left">' +
                    '<div class="lbl-visor-badges">' +
                        '<span class="lbl-pill">' + safeSite + '</span>' +
                        '<span class="lbl-plate-badge lbl-plate-badge--lg">' + safePlate + '</span>' +
                    '</div>' +
                    '<div class="lbl-visor-model">' + safeModel + '</div>' +
                    '<div class="lbl-visor-steps">' +
                        '<span><strong>1.</strong> ' + escHtml( __( 'Escanea el código QR', 'aura-suite' ) ) + '</span>' +
                        '<span><strong>2.</strong> ' + escHtml( __( 'Registra salida o retorno', 'aura-suite' ) ) + '</span>' +
                        '<span><strong>3.</strong> ' + escHtml( __( 'Renta requiere inicio de sesión', 'aura-suite' ) ) + '</span>' +
                    '</div>' +
                    '<div class="lbl-url">' + safeUrl + '</div>' +
                '</div>' +
                '<div class="lbl-visor-right">' +
                    '<div class="lbl-qr-frame"><img src="' + safeQr + '" alt="QR"></div>' +
                    '<span class="lbl-visor-caption">' + escHtml( __( 'Ficha Visera / Carpeta', 'aura-suite' ) ) + '</span>' +
                '</div>' +
            '</div>';
        }

        var w = window.open( '', '_blank', 'width=940,height=780' );
        if ( ! w ) { return; }

        w.document.write( '<!DOCTYPE html><html lang="es"><head>' +
            '<meta charset="UTF-8">' +
            '<title>' + escHtml( sprintf( __( 'Etiquetas QR Carta · %s', 'aura-suite' ), plate ) ) + '</title>' +
            '<style>' +

            '*{box-sizing:border-box;margin:0;padding:0;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;color-adjust:exact!important;}' +

            ':root{' +
                '--c1:#4f46e5;--c2:#7c3aed;--c3:#0ea5e9;--c-dark:#1e1b4b;' +
                '--c-soft:#eef2ff;--c-border:#c7d2fe;--c-foot:#f8fafc;--c-badge:#fde047;--c-badge-txt:#1e1b4b;' +
            '}' +
            'body[data-theme="emerald"]{' +
                '--c1:#059669;--c2:#0d9488;--c3:#10b981;--c-dark:#064e3b;' +
                '--c-soft:#ecfdf5;--c-border:#a7f3d0;--c-foot:#f0fdfa;--c-badge:#fef08a;--c-badge-txt:#064e3b;' +
            '}' +
            'body[data-theme="ocean"]{' +
                '--c1:#1d4ed8;--c2:#0284c7;--c3:#06b6d4;--c-dark:#0f172a;' +
                '--c-soft:#eff6ff;--c-border:#bfdbfe;--c-foot:#f8fafc;--c-badge:#fde68a;--c-badge-txt:#0f172a;' +
            '}' +
            'body[data-theme="crimson"]{' +
                '--c1:#be123c;--c2:#ea580c;--c3:#f43f5e;--c-dark:#4c0519;' +
                '--c-soft:#fff1f2;--c-border:#fecdd3;--c-foot:#fff5f5;--c-badge:#fef08a;--c-badge-txt:#4c0519;' +
            '}' +
            'body[data-theme="amber"]{' +
                '--c1:#b45309;--c2:#d97706;--c3:#f59e0b;--c-dark:#451a03;' +
                '--c-soft:#fffbeb;--c-border:#fde68a;--c-foot:#fefce8;--c-badge:#1e293b;--c-badge-txt:#fef08a;' +
            '}' +
            'body[data-theme="slate"]{' +
                '--c1:#1e293b;--c2:#475569;--c3:#64748b;--c-dark:#020617;' +
                '--c-soft:#f1f5f9;--c-border:#cbd5e1;--c-foot:#f8fafc;--c-badge:#facc15;--c-badge-txt:#0f172a;' +
            '}' +
            'body[data-theme="royal"]{' +
                '--c1:#6d28d9;--c2:#db2777;--c3:#a855f7;--c-dark:#3b0764;' +
                '--c-soft:#faf5ff;--c-border:#e9d5ff;--c-foot:#fdf4ff;--c-badge:#fef08a;--c-badge-txt:#3b0764;' +
            '}' +
            'body[data-theme="forest"]{' +
                '--c1:#15803d;--c2:#047857;--c3:#22c55e;--c-dark:#052e16;' +
                '--c-soft:#f0fdf4;--c-border:#bbf7d0;--c-foot:#f7fee7;--c-badge:#fef08a;--c-badge-txt:#052e16;' +
            '}' +

            'body{font-family:"Inter","Segoe UI",Arial,sans-serif;background:linear-gradient(180deg,#e2e8f0 0%,#cbd5e1 100%);' +
                'display:flex;flex-direction:column;align-items:center;padding:16px 12px 24px;min-height:100vh;color:#0f172a;}' +

            /* ── Toolbar (solo pantalla) ─────────────────────── */
            '.print-toolbar{background:#0f172a;color:#fff;padding:10px 14px;border-radius:12px;' +
                'display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:12px;width:215.9mm;max-width:100%;' +
                'box-shadow:0 10px 28px rgba(15,23,42,.24);}' +
            '.print-toolbar h1{font-size:14px;font-weight:700;margin-right:auto;}' +
            '.tb-group{display:flex;align-items:center;gap:6px;font-size:12px;color:#cbd5e1;}' +
            '.tb-swatches{display:flex;align-items:center;gap:5px;}' +
            '.swatch-btn{width:20px;height:20px;border-radius:50%;border:2px solid rgba(255,255,255,.35);cursor:pointer;padding:0;transition:transform .15s,border-color .15s;}' +
            '.swatch-btn:hover{transform:scale(1.12);}' +
            '.swatch-btn.is-active{border-color:#fff;box-shadow:0 0 0 2px #0f172a,0 0 0 4px #fff;}' +
            '.tb-color-picker{width:24px;height:22px;padding:0;border:1px solid #475569;border-radius:6px;background:transparent;cursor:pointer;}' +
            '.tb-select{background:#1e293b;color:#fff;border:1px solid #334155;border-radius:8px;padding:6px 10px;font-size:12px;cursor:pointer;}' +
            '.tb-check{display:flex;align-items:center;gap:4px;font-size:11.5px;color:#cbd5e1;cursor:pointer;}' +
            '.print-btn{background:linear-gradient(135deg,var(--c1),var(--c2));color:#fff;border:none;padding:8px 16px;border-radius:999px;' +
                'font-size:12px;font-weight:700;cursor:pointer;display:flex;align-items:center;gap:6px;box-shadow:0 4px 12px rgba(15,23,42,.35);}' +
            '.print-btn:hover{filter:brightness(1.08);}' +
            '.print-btn svg{width:15px;height:15px;fill:currentColor;}' +

            /* ── Hoja Tamaño Carta (215.9mm × 279.4mm) ─────── */
            '.page{background:#fff;width:215.9mm;min-height:267mm;max-width:100%;padding:6mm 7mm;' +
                'border-radius:10px;box-shadow:0 12px 36px rgba(15,23,42,.18);display:flex;flex-direction:column;gap:3.5mm;}' +

            '.sheet-banner{display:flex;justify-content:space-between;align-items:center;padding:5px 10px;' +
                'background:var(--c-soft);border:1px solid var(--c-border);border-radius:8px;font-size:10px;color:#334155;}' +
            '.sheet-banner strong{color:var(--c-dark);}' +

            '.sec-block{display:flex;flex-direction:column;gap:2.5mm;}' +
            '.sec-label{font-size:8.5px;font-weight:700;letter-spacing:.7px;text-transform:uppercase;color:#64748b;' +
                'display:flex;align-items:center;gap:6px;}' +
            '.sec-label::after{content:"";flex:1;height:1px;border-top:1px dashed #cbd5e1;}' +

            '.row-2{display:flex;justify-content:space-between;gap:5mm;flex-wrap:wrap;}' +
            '.row-4{display:grid;grid-template-columns:repeat(4,1fr);gap:2.5mm;align-items:stretch;}' +
            '.row-mix{display:grid;grid-template-columns:repeat(4,1fr);gap:4mm;align-items:stretch;}' +
            '.hide-urls .lbl-url{display:none!important;}' +

            '.lbl-qr-frame{background:#fff;padding:4px;border-radius:8px;border:1px solid var(--c-border);box-shadow:0 2px 6px rgba(15,23,42,.08);display:inline-flex;align-items:center;justify-content:center;}' +
            '.lbl-qr-frame img,.lbl-sticker-qr img,.lbl-key-qr img{display:block;image-rendering:crisp-edges;image-rendering:pixelated;}' +
            '.lbl-pill{font-size:7px;font-weight:800;letter-spacing:.6px;text-transform:uppercase;background:rgba(255,255,255,.18);color:#fff;padding:2px 6px;border-radius:999px;border:1px solid rgba(255,255,255,.28);}' +
            '.lbl-plate-badge{background:var(--c-badge);color:var(--c-badge-txt);font-family:"Courier New",monospace;font-weight:900;' +
                'font-size:12px;letter-spacing:1px;padding:2px 8px;border-radius:5px;border:1.5px solid rgba(15,23,42,.22);}' +
            '.lbl-plate-badge--lg{font-size:13.5px;padding:3px 10px;}' +
            '.lbl-hole{width:12px;height:12px;border-radius:50%;background:#fff;border:1.5px dashed #64748b;box-shadow:inset 0 0 0 1px rgba(0,0,0,.1);}' +
            '.lbl-hole--sm{width:9px;height:9px;}' +

            /* ── Tipo 1: Tarjeta Tablero / Guantera (85×54mm) ─ */
            '.lbl-card{width:96mm;border:1.5px solid var(--c1);border-radius:10px;overflow:hidden;display:flex;flex-direction:column;background:#fff;break-inside:avoid;}' +
            '.lbl-card-top{background:linear-gradient(135deg,var(--c1) 0%,var(--c2) 100%);color:#fff;padding:6px 9px;display:flex;align-items:center;justify-content:space-between;gap:6px;}' +
            '.lbl-card-brand{display:flex;flex-direction:column;gap:2px;}' +
            '.lbl-site{font-size:8.5px;font-weight:700;opacity:.92;}' +
            '.lbl-card-body{display:flex;align-items:center;gap:8px;padding:7px 9px;background:#fff;flex:1;}' +
            '.lbl-card-body .lbl-qr-frame img{width:76px;height:76px;}' +
            '.lbl-card-info{flex:1;min-width:0;display:flex;flex-direction:column;gap:3px;}' +
            '.lbl-model{font-size:9.5px;font-weight:800;color:#0f172a;line-height:1.2;}' +
            '.lbl-tip{font-size:7.6px;color:#475569;line-height:1.25;}' +
            '.lbl-url{font-size:6.3px;color:var(--c1);word-break:break-all;font-weight:600;}' +
            '.lbl-card-foot{background:var(--c-foot);border-top:1px solid var(--c-border);padding:3px 9px;display:flex;justify-content:space-between;font-size:7px;font-weight:600;color:#475569;}' +

            /* ── Tipo 2: Colgante Volante / Espejo ──────────── */
            '.lbl-hang{border:1.5px solid var(--c2);border-radius:10px;overflow:hidden;display:flex;flex-direction:column;align-items:center;text-align:center;background:#fff;break-inside:avoid;}' +
            '.lbl-hang-head{width:100%;background:linear-gradient(160deg,var(--c-dark) 0%,var(--c1) 60%,var(--c2) 100%);color:#fff;padding:6px 6px 7px;display:flex;flex-direction:column;align-items:center;gap:4px;}' +
            '.lbl-hang-kicker{font-size:7px;font-weight:700;letter-spacing:.5px;opacity:.9;text-transform:uppercase;}' +
            '.lbl-hang-body{padding:7px 6px;display:flex;flex-direction:column;align-items:center;gap:4px;flex:1;justify-content:center;}' +
            '.lbl-hang-body .lbl-qr-frame img{width:84px;height:84px;}' +
            '.lbl-hang-foot{width:100%;background:var(--c-soft);border-top:1px solid var(--c-border);padding:3px 6px;font-size:6.8px;font-weight:700;color:var(--c-dark);}' +

            /* ── Tipo 3: Sticker Cuadrado Parabrisas ────────── */
            '.lbl-sticker{border:2px solid var(--c1);border-radius:14px;overflow:hidden;display:flex;flex-direction:column;align-items:center;text-align:center;background:linear-gradient(180deg,var(--c-soft) 0%,#fff 45%);break-inside:avoid;}' +
            '.lbl-sticker-head{width:100%;background:linear-gradient(90deg,var(--c1),var(--c3));color:#fff;padding:5px 7px;display:flex;align-items:center;justify-content:space-between;gap:4px;}' +
            '.lbl-sticker-tag{font-size:7px;font-weight:800;letter-spacing:.5px;}' +
            '.lbl-sticker-plate{font-family:"Courier New",monospace;font-size:11px;font-weight:900;background:#fff;color:var(--c-dark);padding:1px 6px;border-radius:4px;}' +
            '.lbl-sticker-qr{margin:7px auto 5px;background:#fff;padding:5px;border-radius:10px;border:1.5px solid var(--c-border);}' +
            '.lbl-sticker-qr img{width:88px;height:88px;}' +
            '.lbl-sticker-foot{width:100%;padding:4px 6px 6px;display:flex;flex-direction:column;gap:1px;}' +
            '.lbl-sticker-foot strong{font-size:8.2px;color:#0f172a;}' +
            '.lbl-sticker-foot span{font-size:6.7px;color:#475569;}' +

            /* ── Tipo 4: Mini Etiqueta Llavero HORIZONTAL ultra-compacta ── */
            '.lbl-key{border:1px dashed var(--c1);border-radius:6px;overflow:hidden;display:flex;flex-direction:row;align-items:stretch;' +
                'background:#fff;break-inside:avoid;height:20.5mm;min-height:20.5mm;max-height:20.5mm;padding:0;}' +
            '.lbl-key-rail{width:5.2mm;min-width:5.2mm;background:linear-gradient(180deg,var(--c1) 0%,var(--c2) 100%);' +
                'display:flex;align-items:center;justify-content:center;padding:1px;}' +
            '.lbl-key-info{flex:1;min-width:0;padding:2px 3px 2px 4px;display:flex;flex-direction:column;justify-content:center;gap:1px;background:#fff;}' +
            '.lbl-key-plate{font-family:"Courier New",monospace;font-size:10px;font-weight:900;letter-spacing:.4px;color:var(--c-dark);line-height:1.05;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}' +
            '.lbl-key-model{font-size:7px;font-weight:700;color:#334155;line-height:1.05;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}' +
            '.lbl-key-site{font-size:5.6px;font-weight:600;color:var(--c1);line-height:1.05;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}' +
            '.lbl-key-qr{padding:1.5px 2px;background:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0;}' +
            '.lbl-key-qr img{width:17.5mm;height:17.5mm;display:block;}' +

            /* ── Tipo 5: Ficha Panorámica Visera / Carpeta ──── */
            '.lbl-visor{width:100%;border:1.5px solid var(--c-dark);border-radius:10px;overflow:hidden;display:flex;align-items:stretch;background:linear-gradient(125deg,var(--c-dark) 0%,var(--c1) 58%,var(--c2) 100%);color:#fff;break-inside:avoid;}' +
            '.lbl-visor-left{flex:1;padding:8px 12px;display:flex;flex-direction:column;justify-content:center;gap:4px;}' +
            '.lbl-visor-badges{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}' +
            '.lbl-visor-model{font-size:12px;font-weight:800;letter-spacing:.2px;}' +
            '.lbl-visor-steps{display:flex;flex-wrap:wrap;gap:8px;font-size:7.8px;color:#e2e8f0;margin-top:2px;}' +
            '.lbl-visor-steps strong{color:var(--c-badge);}' +
            '.lbl-visor .lbl-url{color:#e0e7ff;font-size:6.8px;margin-top:2px;}' +
            '.lbl-visor-right{background:rgba(255,255,255,.12);padding:7px 10px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;border-left:1px solid rgba(255,255,255,.18);}' +
            '.lbl-visor-right .lbl-qr-frame img{width:76px;height:76px;}' +
            '.lbl-visor-caption{font-size:6.8px;font-weight:700;color:#fff;opacity:.92;}' +

            '.is-hidden{display:none!important;}' +

            '@page{size:letter portrait;margin:4mm;}' +
            '@media print{' +
                '.print-toolbar,.sheet-banner{display:none!important;}' +
                'body{background:#fff!important;padding:0;min-height:0;}' +
                '.page{box-shadow:none;border-radius:0;padding:1mm 2mm;width:100%;min-height:0;}' +
            '}' +

            '</style></head><body data-theme="indigo">' +

            '<div class="print-toolbar">' +
                '<h1>' + escHtml( sprintf( __( 'Etiquetas QR Carta · %s', 'aura-suite' ), plate ) ) + '</h1>' +
                '<div class="tb-group">' + escHtml( __( 'Color:', 'aura-suite' ) ) +
                    '<div class="tb-swatches" id="swatch-bar">' +
                        '<button type="button" class="swatch-btn is-active" data-theme="indigo"  title="Índigo / Violeta"  style="background:linear-gradient(135deg,#4f46e5,#7c3aed)" onclick="setTheme(\'indigo\',this)"></button>' +
                        '<button type="button" class="swatch-btn" data-theme="emerald" title="Esmeralda / Teal"  style="background:linear-gradient(135deg,#059669,#0d9488)" onclick="setTheme(\'emerald\',this)"></button>' +
                        '<button type="button" class="swatch-btn" data-theme="ocean"   title="Azul Ejecutivo"    style="background:linear-gradient(135deg,#1d4ed8,#0284c7)" onclick="setTheme(\'ocean\',this)"></button>' +
                        '<button type="button" class="swatch-btn" data-theme="crimson" title="Carmesí / Coral"   style="background:linear-gradient(135deg,#be123c,#ea580c)" onclick="setTheme(\'crimson\',this)"></button>' +
                        '<button type="button" class="swatch-btn" data-theme="amber"   title="Ámbar Flota"      style="background:linear-gradient(135deg,#b45309,#d97706)" onclick="setTheme(\'amber\',this)"></button>' +
                        '<button type="button" class="swatch-btn" data-theme="royal"   title="Púrpura / Magenta" style="background:linear-gradient(135deg,#6d28d9,#db2777)" onclick="setTheme(\'royal\',this)"></button>' +
                        '<button type="button" class="swatch-btn" data-theme="forest"  title="Verde Bosque"      style="background:linear-gradient(135deg,#15803d,#047857)" onclick="setTheme(\'forest\',this)"></button>' +
                        '<button type="button" class="swatch-btn" data-theme="slate"   title="Grafito / Mate"    style="background:linear-gradient(135deg,#1e293b,#475569)" onclick="setTheme(\'slate\',this)"></button>' +
                    '</div>' +
                    '<input type="color" class="tb-color-picker" value="#4f46e5" title="' + escHtml( __( 'Color personalizado', 'aura-suite' ) ) + '" oninput="setCustomColor(this.value)">' +
                '</div>' +
                '<label class="tb-group">' + escHtml( __( 'Diseño:', 'aura-suite' ) ) +
                    '<select class="tb-select" id="layout-mode" onchange="switchLayout(this.value)">' +
                        '<option value="all">' + escHtml( __( 'Hoja Mixta Completa (Carta)', 'aura-suite' ) ) + '</option>' +
                        '<option value="cards">' + escHtml( __( 'Solo Tablero / Guantera (6×)', 'aura-suite' ) ) + '</option>' +
                        '<option value="hangs">' + escHtml( __( 'Solo Colgantes y Stickers (8×)', 'aura-suite' ) ) + '</option>' +
                        '<option value="keys">' + escHtml( __( 'Solo Mini Llaveros Horiz. (24×)', 'aura-suite' ) ) + '</option>' +
                    '</select>' +
                '</label>' +
                '<label class="tb-check"><input type="checkbox" checked onchange="document.body.classList.toggle(\'hide-urls\',!this.checked)"> ' + escHtml( __( 'URL', 'aura-suite' ) ) + '</label>' +
                '<button class="print-btn" onclick="window.print()">' +
                    '<svg viewBox="0 0 24 24"><path d="M6 9V2h12v7H6zm-1 3h14a1 1 0 0 1 1 1v5h-3v3H7v-3H4v-5a1 1 0 0 1 1-1zm11 6v-3H8v3h8z"/></svg>' +
                    escHtml( __( 'Imprimir Carta', 'aura-suite' ) ) +
                '</button>' +
            '</div>' +

            '<div class="page">' +
                '<div class="sheet-banner">' +
                    '<span><strong>' + escHtml( __( 'Formato Carta (8.5" × 11"):', 'aura-suite' ) ) + '</strong> ' + escHtml( __( 'Activa «Gráficos de fondo / Background graphics» en el diálogo de impresión para imprimir los colores completos.', 'aura-suite' ) ) + '</span>' +
                    '<span><strong>' + safePlate + '</strong></span>' +
                '</div>' +

                '<div id="preset-all">' +
                    '<div class="sec-block">' +
                        '<div class="sec-label">✂ ' + escHtml( __( 'Tarjetas para Tablero / Guantera (85 × 54 mm)', 'aura-suite' ) ) + '</div>' +
                        '<div class="row-2">' + buildBoardCard() + buildBoardCard() + '</div>' +
                    '</div>' +
                    '<div class="sec-block" style="margin-top:3mm;">' +
                        '<div class="sec-label">✂ ' + escHtml( __( 'Colgantes (Volante / Espejo) y Stickers (Parabrisas / Puerta)', 'aura-suite' ) ) + '</div>' +
                        '<div class="row-mix">' + buildHangTag() + buildWindshieldSticker() + buildHangTag() + buildWindshieldSticker() + '</div>' +
                    '</div>' +
                    '<div class="sec-block" style="margin-top:3mm;">' +
                        '<div class="sec-label">✂ ' + escHtml( __( 'Mini Etiquetas para Llaveros / Duplicados', 'aura-suite' ) ) + '</div>' +
                        '<div class="row-4">' + buildKeyFob() + buildKeyFob() + buildKeyFob() + buildKeyFob() + '</div>' +
                    '</div>' +
                    '<div class="sec-block" style="margin-top:3mm;">' +
                        '<div class="sec-label">✂ ' + escHtml( __( 'Ficha Ejecutiva Panorámica (Visera / Carpeta de Documentos)', 'aura-suite' ) ) + '</div>' +
                        buildVisorBanner() +
                    '</div>' +
                '</div>' +

                '<div id="preset-cards" class="is-hidden">' +
                    '<div class="sec-label">✂ ' + escHtml( __( 'Tarjetas Tablero / Guantera (6 unidades en hoja Carta)', 'aura-suite' ) ) + '</div>' +
                    '<div class="row-2" style="row-gap:5mm;margin-top:2mm;">' +
                        buildBoardCard() + buildBoardCard() + buildBoardCard() + buildBoardCard() + buildBoardCard() + buildBoardCard() +
                    '</div>' +
                '</div>' +

                '<div id="preset-hangs" class="is-hidden">' +
                    '<div class="sec-label">✂ ' + escHtml( __( 'Colgantes y Stickers (8 unidades en hoja Carta)', 'aura-suite' ) ) + '</div>' +
                    '<div class="row-mix" style="row-gap:5mm;margin-top:2mm;">' +
                        buildHangTag() + buildWindshieldSticker() + buildHangTag() + buildWindshieldSticker() +
                        buildHangTag() + buildWindshieldSticker() + buildHangTag() + buildWindshieldSticker() +
                    '</div>' +
                '</div>' +

                '<div id="preset-keys" class="is-hidden">' +
                    '<div class="sec-label">✂ ' + escHtml( __( 'Mini Etiquetas Horizontales para Llaveros (24 unidades compactas en hoja Carta)', 'aura-suite' ) ) + '</div>' +
                    '<div class="row-4" style="row-gap:2.5mm;margin-top:2mm;">' +
                        new Array( 25 ).join( buildKeyFob() ) +
                    '</div>' +
                '</div>' +
            '</div>' +

            '<script>' +
                'function switchLayout(mode){' +
                    '["all","cards","hangs","keys"].forEach(function(k){' +
                        'var el=document.getElementById("preset-"+k);' +
                        'if(el){el.classList.toggle("is-hidden",k!==mode);}' +
                    '});' +
                '}' +
                'function clearCustomThemeVars(){' +
                    '["--c1","--c2","--c3","--c-dark","--c-soft","--c-border","--c-foot"].forEach(function(v){' +
                        'document.body.style.removeProperty(v);' +
                    '});' +
                '}' +
                'function setTheme(theme,btn){' +
                    'clearCustomThemeVars();' +
                    'document.body.setAttribute("data-theme",theme);' +
                    'document.querySelectorAll(".swatch-btn").forEach(function(b){b.classList.remove("is-active");});' +
                    'if(btn){btn.classList.add("is-active");}' +
                '}' +
                'function setCustomColor(hex){' +
                    'document.querySelectorAll(".swatch-btn").forEach(function(b){b.classList.remove("is-active");});' +
                    'document.body.setAttribute("data-theme","custom");' +
                    'document.body.style.setProperty("--c1",hex);' +
                    'document.body.style.setProperty("--c2",hex);' +
                    'document.body.style.setProperty("--c3",hex);' +
                    'document.body.style.setProperty("--c-dark",hex);' +
                    'document.body.style.setProperty("--c-soft","#f8fafc");' +
                    'document.body.style.setProperty("--c-border","#cbd5e1");' +
                    'document.body.style.setProperty("--c-foot","#f8fafc");' +
                '}' +
            '<\/script>' +
            '</body></html>'
        );
        w.document.close();
    } );

    // ══════════════════════════════════════════════════════════════
    // EXPEDIENTE DIGITAL Y COMPROBANTES (Google Drive / Local)
    // ══════════════════════════════════════════════════════════════

    var _vehDocsCache = {};

    function renderDocsDriveBanner( driveStatus ) {
        var $banner = $( '#aura-veh-docs-drive-banner' );
        if ( ! $banner.length ) { return; }
        var st = driveStatus || CFG.driveStatus || {};
        if ( st.ready ) {
            $banner
                .removeClass( 'alert-warning' )
                .addClass( 'alert-info' )
                .html(
                    '<div><strong>☁️ ' + escHtml( __( 'Google Drive Sincronizado Activo (Prioritario)', 'aura-suite' ) ) + '</strong><br>'
                    + '<small>' + escHtml( __( 'Los comprobantes e imágenes se suben primero a tu carpeta de Google Drive: ', 'aura-suite' ) )
                    + '<code>' + escHtml( ( st.folder || 'Vehículos' ) + '/YYYY/MM/' ) + '</code></small></div>'
                );
        } else {
            var reason = ( st.enabled === false )
                ? __( 'La subida prioritaria a Google Drive está desactivada en Configuración de Vehículos.', 'aura-suite' )
                : __( 'Google Drive no está configurado aún en AURA. Se guardará automáticamente en almacenamiento local protegido.', 'aura-suite' );
            $banner
                .removeClass( 'alert-info' )
                .addClass( 'alert-warning' )
                .html(
                    '<div><strong>🔒 ' + escHtml( __( 'Almacenamiento Local Protegido', 'aura-suite' ) ) + '</strong><br><small>' + escHtml( reason ) + '</small></div>'
                    + ( st.settings_url ? '<a href="' + escHtml( st.settings_url ) + '" class="btn btn-sm btn-secondary">' + escHtml( __( 'Configurar Google Drive →', 'aura-suite' ) ) + '</a>' : '' )
                );
        }
    }

    function renderDocumentsTableHtml( docs, allowDelete ) {
        if ( ! docs || ! docs.length ) {
            return '<div class="empty-card" style="padding:18px;text-align:center;"><p class="aura-veh-muted-empty" style="margin:0;">'
                + escHtml( __( 'No hay comprobantes ni documentos registrados todavía.', 'aura-suite' ) )
                + '</p></div>';
        }

        var html = '<table class="aura-table table-row-hover-lift aura-veh-view-trips-table">'
            + '<thead><tr>'
            + '<th>' + escHtml( __( 'Archivo', 'aura-suite' ) ) + '</th>'
            + '<th>' + escHtml( __( 'Categoría', 'aura-suite' ) ) + '</th>'
            + '<th>' + escHtml( __( 'Fecha / Proveedor', 'aura-suite' ) ) + '</th>'
            + '<th>' + escHtml( __( 'Monto', 'aura-suite' ) ) + '</th>'
            + '<th>' + escHtml( __( 'Salida vinculada', 'aura-suite' ) ) + '</th>'
            + '<th>' + escHtml( __( 'Almacenamiento', 'aura-suite' ) ) + '</th>'
            + '<th>' + escHtml( __( 'Acciones', 'aura-suite' ) ) + '</th>'
            + '</tr></thead><tbody>';

        $.each( docs, function ( i, d ) {
            _vehDocsCache[ d.id ] = d;

            var thumb = d.is_image
                ? '<img src="' + escHtml( d.preview_url ) + '" alt="' + escHtml( d.title ) + '" class="aura-veh-doc-thumb aura-veh-doc-preview-btn" data-doc-id="' + escHtml( d.id ) + '">'
                : '<div class="aura-veh-doc-icon-box">' + ( d.is_pdf ? '📕' : '📄' ) + '</div>';

            var storageBadge = ( d.storage_driver === 'google_drive' )
                ? '<span class="aura-veh-doc-storage-badge is-drive">☁️ ' + escHtml( d.storage_label || 'Google Drive' ) + '</span>'
                : '<span class="aura-veh-doc-storage-badge is-local">🔒 ' + escHtml( d.storage_label || 'Local' ) + '</span>';

            var amtText = ( d.amount !== null && d.amount !== undefined && Number( d.amount ) > 0 )
                ? fmtCurrency( d.amount )
                : '—';

            var actions = '<div class="aura-veh-actions">'
                + '<button type="button" class="btn btn-sm aura-veh-action aura-veh-action--view aura-veh-doc-preview-btn" data-doc-id="' + escHtml( d.id ) + '" title="' + escHtml( __( 'Vista previa', 'aura-suite' ) ) + '"><span class="dashicons dashicons-visibility"></span></button> '
                + '<a href="' + escHtml( d.download_url ) + '" class="btn btn-sm aura-veh-action aura-veh-action--edit" title="' + escHtml( __( 'Descargar', 'aura-suite' ) ) + '"><span class="dashicons dashicons-download"></span></a> ';

            if ( d.drive_view_url ) {
                actions += '<a href="' + escHtml( d.drive_view_url ) + '" target="_blank" rel="noopener" class="btn btn-sm aura-veh-action aura-veh-action--docs" title="' + escHtml( __( 'Abrir en Google Drive', 'aura-suite' ) ) + '"><span class="dashicons dashicons-cloud"></span></a> ';
            }
            if ( allowDelete && CFG.canEdit ) {
                actions += '<button type="button" class="btn btn-sm aura-veh-action aura-veh-action--delete aura-veh-doc-delete-btn" data-doc-id="' + escHtml( d.id ) + '" data-veh-id="' + escHtml( d.vehicle_id ) + '" title="' + escHtml( __( 'Eliminar comprobante', 'aura-suite' ) ) + '"><span class="dashicons dashicons-trash"></span></button>';
            }
            actions += '</div>';

            html += '<tr>'
                + '<td><div style="display:flex;align-items:center;gap:10px;">' + thumb
                +   '<div><strong>' + escHtml( d.title || d.original_filename ) + '</strong>'
                +   '<small style="display:block;color:var(--aura-text-muted);">' + escHtml( ( d.original_filename || '' ) + ( d.file_size_human ? ' · ' + d.file_size_human : '' ) ) + '</small>'
                +   ( d.description ? '<small style="display:block;opacity:.85;">' + escHtml( String( d.description ).slice( 0, 80 ) ) + '</small>' : '' )
                +   '</div></div></td>'
                + '<td><span class="badge badge-indigo">' + escHtml( d.category_label || d.category ) + '</span></td>'
                + '<td><strong>' + escHtml( d.document_date || '—' ) + '</strong>' + ( d.provider_name ? '<small style="display:block;">' + escHtml( d.provider_name ) + '</small>' : '' ) + '</td>'
                + '<td><strong>' + escHtml( amtText ) + '</strong></td>'
                + '<td>' + ( d.trip_summary ? '<span class="badge badge-emerald">' + escHtml( d.trip_summary ) + '</span>' : '<span class="aura-veh-muted-empty">—</span>' ) + '</td>'
                + '<td>' + storageBadge + '</td>'
                + '<td>' + actions + '</td>'
                + '</tr>';
        } );

        html += '</tbody></table>';
        return html;
    }

    function openDocumentsModal( vehicleId, label ) {
        var $modal = $( '#aura-veh-modal-documents' );
        $modal.find( '#aura-veh-docs-vehicle-id' ).val( vehicleId );
        $modal.find( '#aura-veh-docs-veh-badge' ).text( label || ( '#' + vehicleId ) );
        $modal.find( '#aura-veh-docs-msg' ).text( '' );
        $modal.find( '#aura-veh-docs-filter-cat' ).val( '' );
        if ( $( '#aura-veh-doc-upload-form' ).length ) {
            $( '#aura-veh-doc-upload-form' )[0].reset();
            $( '#aura-veh-doc-filename' ).text( '' );
        }

        renderDocsDriveBanner( CFG.driveStatus );
        openModal( '#aura-veh-modal-documents', { async: true, type: 'list' } );

        // Cargar salidas recientes del vehículo para el dropdown de vinculación
        var $tripSel = $( '#aura-veh-doc-trip' );
        if ( $tripSel.length ) {
            $tripSel.html( '<option value="0">' + escHtml( __( '— General del vehículo (sin salida específica) —', 'aura-suite' ) ) + '</option>' );
            api( CFG.apiBase + 'vehicles/trips?vehicle_id=' + vehicleId + '&per_page=40&sort_by=departure_datetime&sort_dir=DESC', 'GET' ).done( function ( res ) {
                var items = res.items || [];
                $.each( items, function ( i, t ) {
                    var lbl = '#' + t.id + ' · ' + fmtVehDate( t.departure_datetime ) + ' — ' + ( t.destination || t.maint_description || t.trip_type );
                    $tripSel.append( $( '<option>' ).val( t.id ).text( lbl ) );
                } );
            } );
        }

        loadVehicleDocuments( vehicleId, '' );
    }

    function loadVehicleDocuments( vehicleId, category ) {
        var $modal = $( '#aura-veh-modal-documents' );
        var $list  = $( '#aura-veh-docs-list' ).html( '<div style="text-align:center;padding:18px;"><span class="spinner is-active"></span></div>' );
        var url    = API + '/' + vehicleId + '/documents' + ( category ? ( '?category=' + encodeURIComponent( category ) ) : '' );
        api( url, 'GET' ).done( function ( res ) {
            renderDocsDriveBanner( res.drive_status );
            $list.html( renderDocumentsTableHtml( res.items || [], true ) );
        } ).fail( function () {
            $list.html( '<p class="notice notice-error">' + escHtml( __( 'No se pudieron cargar los comprobantes.', 'aura-suite' ) ) + '</p>' );
        } ).always( function () {
            if ( $modal.length && $modal[0]._auraSkeletonActive ) {
                hideModalSkeleton( $modal );
            }
        } );
    }

    $( document ).on( 'change', '#aura-veh-doc-file', function () {
        var f = this.files[0];
        $( '#aura-veh-doc-filename' ).text( f ? f.name : '' );
        if ( f && ! $( '#aura-veh-doc-title' ).val().trim() ) {
            $( '#aura-veh-doc-title' ).val( f.name.replace( /\.[^/.]+$/, '' ) );
        }
    } );

    $( document ).on( 'change', '#aura-veh-docs-filter-cat', function () {
        var vid = $( '#aura-veh-docs-vehicle-id' ).val();
        if ( vid ) {
            loadVehicleDocuments( vid, $( this ).val() );
        }
    } );

    $( document ).on( 'submit', '#aura-veh-doc-upload-form', function ( e ) {
        e.preventDefault();
        var vehicleId = $( '#aura-veh-docs-vehicle-id' ).val();
        var fileEl    = $( '#aura-veh-doc-file' )[0];
        var $msg      = $( '#aura-veh-docs-msg' );

        if ( ! fileEl || ! fileEl.files.length ) {
            $msg.css( 'color', '#dc2626' ).text( __( 'Selecciona un archivo primero.', 'aura-suite' ) );
            return;
        }

        var fd = new FormData();
        fd.append( 'file', fileEl.files[0] );
        fd.append( 'category', $( '#aura-veh-doc-category' ).val() || 'other' );
        fd.append( 'title', $( '#aura-veh-doc-title' ).val().trim() );
        fd.append( 'document_date', $( '#aura-veh-doc-date' ).val() || '' );
        fd.append( 'provider_name', $( '#aura-veh-doc-provider' ).val().trim() );
        fd.append( 'amount', $( '#aura-veh-doc-amount' ).val() );
        fd.append( 'trip_id', $( '#aura-veh-doc-trip' ).val() || '0' );
        fd.append( 'description', $( '#aura-veh-doc-desc' ).val().trim() );

        var $btn = $( '#aura-veh-doc-upload-btn' ).prop( 'disabled', true );
        $msg.css( 'color', 'var(--aura-text-muted)' ).text( __( 'Subiendo…', 'aura-suite' ) );

        api( API + '/' + vehicleId + '/documents', 'POST', fd, true ).done( function ( res ) {
            showToast( res.message || __( 'Comprobante guardado.', 'aura-suite' ), 'success' );
            $msg.css( 'color', '#10b981' ).text( res.message || __( 'Guardado.', 'aura-suite' ) );
            $( '#aura-veh-doc-upload-form' )[0].reset();
            $( '#aura-veh-doc-filename' ).text( '' );
            loadVehicleDocuments( vehicleId, $( '#aura-veh-docs-filter-cat' ).val() || '' );
        } ).fail( function ( xhr ) {
            var err = ( xhr.responseJSON && xhr.responseJSON.message ) ? xhr.responseJSON.message : TXT.error;
            $msg.css( 'color', '#dc2626' ).text( err );
            showToast( err, 'error' );
        } ).always( function () {
            $btn.prop( 'disabled', false );
        } );
    } );

    $( document ).on( 'click', '.aura-veh-doc-preview-btn', function () {
        var docId = $( this ).data( 'doc-id' );
        var doc   = _vehDocsCache[ docId ];
        if ( ! doc ) { return; }

        if ( doc.is_image ) {
            _lightboxImages = [ doc.preview_url ];
            _lightboxIndex  = 0;
            renderLightboxThumbs();
            $( '#aura-veh-lightbox-title' ).text( doc.title || doc.original_filename || __( 'Vista completa', 'aura-suite' ) );
            updateLightboxImage( doc.preview_url );
            openModal( '#aura-veh-modal-lightbox' );
            return;
        }

        if ( doc.is_pdf || ( doc.mime_type && doc.mime_type.indexOf( 'text/' ) === 0 ) ) {
            $( '#aura-veh-doc-preview-title' ).text( doc.title || doc.original_filename );
            $( '#aura-veh-doc-preview-download' ).attr( 'href', doc.download_url );
            $( '#aura-veh-doc-preview-body' ).html(
                '<iframe class="aura-veh-doc-preview-frame" src="' + escHtml( doc.preview_url ) + '"></iframe>'
            );
            openModal( '#aura-veh-modal-doc-preview' );
            return;
        }

        window.open( doc.download_url, '_blank', 'noopener' );
    } );

    $( document ).on( 'click', '.aura-veh-doc-delete-btn', function () {
        var docId     = $( this ).data( 'doc-id' );
        var vehicleId = $( this ).data( 'veh-id' ) || $( '#aura-veh-docs-vehicle-id' ).val();
        if ( ! confirm( __( '¿Eliminar este comprobante permanentemente (también de Google Drive si aplica)?', 'aura-suite' ) ) ) {
            return;
        }
        api( API + '/documents/' + docId, 'DELETE' ).done( function ( res ) {
            showToast( res.message || __( 'Comprobante eliminado.', 'aura-suite' ), 'success' );
            if ( $( '#aura-veh-modal-documents' ).is( ':visible' ) ) {
                loadVehicleDocuments( vehicleId, $( '#aura-veh-docs-filter-cat' ).val() || '' );
            } else if ( $( '#aura-veh-modal-view' ).is( ':visible' ) ) {
                openViewModal( vehicleId );
            }
        } ).fail( function ( xhr ) {
            var err = ( xhr.responseJSON && xhr.responseJSON.message ) ? xhr.responseJSON.message : TXT.error;
            showToast( err, 'error' );
        } );
    } );

}( jQuery ) );
