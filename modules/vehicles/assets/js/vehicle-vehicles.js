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
    var _lightboxImages = [];     // Lista de imágenes del vehículo en detalle
    var _lightboxIndex  = 0;      // Índice actual del lightbox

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
                { data: null, orderable: false, render: renderThumb, width: '70px', responsivePriority: 10000 },
                { data: 'plate', render: $.fn.dataTable.render.text(), responsivePriority: 1 },
                { data: null, render: renderBrandModel, responsivePriority: 1 },
                { data: 'status', render: function ( v ) { return badge( v ); }, responsivePriority: 2 },
                { data: 'type', render: function ( v ) { return escHtml( TXT.type[ v ] || v ); }, responsivePriority: 10000 },
                { data: 'mileage', render: function ( v ) { return Number( v ).toLocaleString(); }, responsivePriority: 10000 },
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
        // Preferir foto principal (Cropper.js) luego galería legacy
        var thumb = row.photo_thumb_url || ( row.photos && row.photos.length ? ( row.photos[0].url || '' ) : '' );
        var full  = row.photo_url      || thumb;
        if ( ! thumb ) { return '<span class="aura-veh-no-thumb" aria-hidden="true"><span class="dashicons dashicons-car"></span></span>'; }
        var title = $.trim( ( row.plate || '' ) );
        var sub   = $.trim( ( row.brand || '' ) + ' ' + ( row.model || '' ) );
        return '<div class="aura-img-preview aura-table-thumb-preview">'
             + '<img src="' + escHtml( thumb ) + '" class="aura-thumb" alt="' + escHtml( title ) + '">'
             + '<div class="aura-img-tooltip">'
             + '<div class="aura-floating-img-card aura-veh-floating-card">'
             + '<img src="' + escHtml( full ) + '" alt="' + escHtml( title ) + '">'
             + ( title ? '<span class="aura-floating-img-title">' + escHtml( title ) + '</span>' : '' )
             + ( sub ? '<span class="aura-floating-img-sub">' + escHtml( sub ) + '</span>' : '' )
             + '</div>'
             + '</div>'
             + '</div>';
    }

    function renderBrandModel( row ) {
        return escHtml( row.brand ) + ' ' + escHtml( row.model ) + ( row.year ? ' <small>(' + escHtml( String( row.year ) ) + ')</small>' : '' );
    }

    function renderAreas( row ) {
        if ( ! row.areas || ! row.areas.length ) return '<em class="aura-veh-muted-empty">' + escHtml( __( 'Sin áreas', 'aura-suite' ) ) + '</em>';
        return row.areas.map( function ( a ) {
            var bg = a.color || '#64748b';
            return '<span class="badge aura-veh-area-badge" style="background:' + escHtml( bg ) + ';color:#fff;">' + escHtml( a.name ) + '</span>';
        } ).join( ' ' );
    }

    function renderActions( row ) {
        var html  = '<div class="aura-veh-actions">';
        var id    = row.id;
        var qrIcon = CFG.qrIconUrl ? '<span class="aura-veh-qr-icon" aria-hidden="true" style="--qr-icon-url:url(' + escHtml( CFG.qrIconUrl ) + ')"></span>' : '<span class="dashicons dashicons-share"></span>';

        html += '<button class="btn btn-sm aura-veh-action aura-veh-action--view" data-action="view" data-id="' + id + '" title="' + escHtml( __( 'Ver detalle', 'aura-suite' ) ) + '"><span class="dashicons dashicons-visibility"></span></button> ';

        if ( CFG.canEdit ) {
            html += '<button class="btn btn-sm aura-veh-action aura-veh-action--edit" data-action="edit" data-id="' + id + '" title="' + escHtml( __( 'Editar', 'aura-suite' ) ) + '"><span class="dashicons dashicons-edit"></span></button> ';
            html += '<button class="btn btn-sm aura-veh-action aura-veh-action--areas" data-action="areas" data-id="' + id + '" title="' + escHtml( __( 'Áreas', 'aura-suite' ) ) + '"><span class="dashicons dashicons-networking"></span></button> ';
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

            // Normalizar photos como array de objetos {filename, url}
            $.each( data, function ( i, v ) {
                if ( $.isArray( v.photos ) && v.photos.length && typeof v.photos[0] === 'string' ) {
                    v.photos = $.map( v.photos, function ( f ) {
                        return { filename: f, url: f };
                    } );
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

    function buildVehSkeletonHtml() {
        return '<div class="aura-modal-skeleton" data-aura-veh-skeleton="1">' +
            '<div class="aura-modal-skeleton-header">' +
                '<div class="skeleton skel-avatar" style="width:52px;height:52px;"></div>' +
                '<div style="flex:1;">' +
                    '<div class="skeleton skel-title w-50" style="margin-bottom:8px;"></div>' +
                    '<div class="skeleton skel-line w-30"></div>' +
                '</div>' +
            '</div>' +
            '<div class="aura-modal-skeleton-grid">' +
                '<div><div class="skeleton skel-line w-35" style="height:12px;margin-bottom:8px;"></div><div class="skeleton skel-input"></div></div>' +
                '<div><div class="skeleton skel-line w-40" style="height:12px;margin-bottom:8px;"></div><div class="skeleton skel-input"></div></div>' +
            '</div>' +
            '<div style="margin-top:8px;"><div class="skeleton skel-line w-25" style="height:12px;margin-bottom:8px;"></div><div class="skeleton skel-textarea"></div></div>' +
        '</div>';
    }

    function openModal( id ) {
        var $m = $( id );
        $m.show();
        $( 'body' ).addClass( 'aura-veh-modal-open' );

        if ( id !== '#aura-veh-modal-lightbox' && id !== '#aura-veh-crop-modal' ) {
            var $body = $m.find( '.aura-veh-modal-body' ).first();
            if ( $body.length && id !== '#aura-veh-modal-view' ) {
                $body.find( '[data-aura-veh-skeleton="1"]' ).remove();
                var $children = $body.children().not( '[data-aura-veh-skeleton="1"]' );
                $children.hide();
                var $skel = $( buildVehSkeletonHtml() );
                $body.prepend( $skel );
                setTimeout( function () {
                    $skel.remove();
                    $children.show().addClass( 'aura-modal-content-revealing' );
                    setTimeout( function () { $children.removeClass( 'aura-modal-content-revealing' ); }, 320 );
                }, 220 );
            }
        }
    }

    function closeModal( id ) {
        $( id ).hide();
        $( 'body' ).removeClass( 'aura-veh-modal-open' );
    }

    function closeAllModals() {
        $( '.aura-veh-modal' ).hide();
        $( '.aura-veh-modal [data-aura-veh-skeleton="1"]' ).remove();
        $( '.aura-veh-modal-body' ).children().show();
        $( 'body' ).removeClass( 'aura-veh-modal-open' );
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
        var $modal = $( '#aura-veh-modal-view' );
        var $body  = $modal.find( '#aura-veh-view-body' );

        $body.html( buildVehSkeletonHtml() );
        openModal( '#aura-veh-modal-view' );

        api( API + '/' + vehicleId, 'GET' ).done( function ( v ) {
            var vehicleName = ( ( v.brand || '' ) + ' ' + ( v.model || '' ) ).trim();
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

            var areas = ( v.areas || [] ).map( function ( a ) {
                var color = a.color || '#64748b';
                return '<span class="aura-veh-view-chip" style="background:' + escHtml( color ) + ';">' + escHtml( a.name ) + '</span>';
            } ).join( '' );

            var html = ''
                + '<div class="aura-veh-view-hero">'
                + '  <div class="aura-veh-view-photo">'
                + ( heroPhoto
                    ? '    <img src="' + escHtml( heroPhoto ) + '" alt="' + escHtml( __( 'Vehículo', 'aura-suite' ) ) + '" class="aura-veh-view-photo-img" data-full="' + escHtml( heroPhoto ) + '" data-index="0">'
                    : '    <div class="aura-veh-view-photo-empty"><span class="dashicons dashicons-car"></span><p>' + escHtml( __( 'Sin foto', 'aura-suite' ) ) + '</p></div>' )
                + '  </div>'
                + '  <div class="aura-veh-view-main">'
                + '    <h3>' + escHtml( vehicleName || __( 'Vehículo', 'aura-suite' ) ) + '</h3>'
                + '    <div class="aura-veh-license-plate" title="' + escHtml( __( 'Placa del vehículo', 'aura-suite' ) ) + '">' + escHtml( v.plate || 'N/D' ) + '</div>'
                + '    <div class="aura-veh-view-meta">'
                +          badge( v.status )
                + '      <span class="aura-veh-view-pill">' + escHtml( TXT.type[ v.type ] || v.type || 'N/D' ) + '</span>'
                + '      <span class="aura-veh-view-pill">' + escHtml( Number( v.mileage || 0 ).toLocaleString() ) + ' km</span>'
                + '    </div>'
                + '  </div>'
                + '</div>'
                + '<div class="aura-veh-view-grid">'
                + '  <div class="aura-veh-view-card">'
                + '    <h4>' + escHtml( __( 'Identificación', 'aura-suite' ) ) + '</h4>'
                + '    <dl>'
                + '      <div><dt>' + escHtml( __( 'Marca', 'aura-suite' ) ) + '</dt><dd>' + escHtml( v.brand || 'N/D' ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Modelo', 'aura-suite' ) ) + '</dt><dd>' + escHtml( v.model || 'N/D' ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Año', 'aura-suite' ) ) + '</dt><dd>' + escHtml( v.year ? String( v.year ) : 'N/D' ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Color', 'aura-suite' ) ) + '</dt><dd>' + escHtml( v.color || 'N/D' ) + '</dd></div>'
                + '      <div><dt>VIN</dt><dd>' + escHtml( v.vin || 'N/D' ) + '</dd></div>'
                + '    </dl>'
                + '  </div>'
                + '  <div class="aura-veh-view-card">'
                + '    <h4>' + escHtml( __( 'Operación', 'aura-suite' ) ) + '</h4>'
                + '    <dl>'
                + '      <div><dt>' + escHtml( __( 'Combustible', 'aura-suite' ) ) + '</dt><dd>' + escHtml( TXT.fuel[ v.fuel_type ] || v.fuel_type || 'N/D' ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Transmisión', 'aura-suite' ) ) + '</dt><dd>' + escHtml( TXT.transmission[ v.transmission ] || v.transmission || 'N/D' ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Tarifa por km', 'aura-suite' ) ) + '</dt><dd>$ ' + escHtml( Number( v.rate_per_km || 0 ).toLocaleString() ) + '</dd></div>'
                + '      <div><dt>' + escHtml( __( 'Áreas', 'aura-suite' ) ) + '</dt><dd>' + ( areas || '<span style="color:#6b7280;">' + escHtml( __( 'Sin áreas', 'aura-suite' ) ) + '</span>' ) + '</dd></div>'
                + '    </dl>'
                + '  </div>'
                + '</div>'
                + '<div class="aura-veh-view-card aura-veh-view-notes">'
                + '  <h4>' + escHtml( __( 'Notas', 'aura-suite' ) ) + '</h4>'
                + '  <p>' + escHtml( v.notes || __( 'Sin observaciones registradas.', 'aura-suite' ) ) + '</p>'
                + '</div>'
                + '<div id="aura-veh-view-trips" class="aura-veh-view-card">'
                + '  <h4>' + escHtml( __( 'Historial de Salidas', 'aura-suite' ) ) + '</h4>'
                + '  <div id="aura-veh-trips-loading" style="text-align:center;padding:16px;"><span class="spinner is-active"></span></div>'
                + '  <div id="aura-veh-trips-list"></div>'
                + '</div>';

            $body.html( html );

            // Cargar historial de salidas
            api( CFG.apiBase + 'vehicles/trips?vehicle_id=' + vehicleId + '&per_page=5&sort_by=departure_datetime&sort_dir=DESC', 'GET' ).done( function ( tripsData ) {
                var $tripsLoading = $( '#aura-veh-trips-loading' );
                var $tripsList = $( '#aura-veh-trips-list' );
                $tripsLoading.hide();

                var trips = tripsData.items || tripsData.data || [];
                if ( ! trips || trips.length === 0 ) {
                    $tripsList.html( '<p style="color:#6b7280;text-align:center;padding:12px;">' + escHtml( __( 'Sin salidas registradas', 'aura-suite' ) ) + '</p>' );
                    return;
                }

                // Mapeo de estados y tipos de viajes
                var tripStatusLabels = {
                    'active': __( 'Activa', 'aura-suite' ),
                    'returned': __( 'Retornada', 'aura-suite' ),
                    'cancelled': __( 'Cancelada', 'aura-suite' )
                };
                var tripTypeLabels = {
                    'rental': __( 'Renta', 'aura-suite' ),
                    'errand': __( 'Encargo', 'aura-suite' ),
                    'maintenance': __( 'Mantenimiento', 'aura-suite' ),
                    'other': __( 'Otro', 'aura-suite' )
                };
                var maintenanceSubtypeLabels = {
                    'preventive': __( 'Preventivo', 'aura-suite' ),
                    'corrective': __( 'Correctivo', 'aura-suite' ),
                    'inspection': __( 'Inspección', 'aura-suite' )
                };

                var tripsHtml = '<table class="aura-veh-view-trips-table">'
                    + '<thead>'
                    + '<tr>'
                    + '<th>' + escHtml( __( 'Fecha', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Tipo', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Responsable', 'aura-suite' ) ) + '</th>'
                    + '<th>' + escHtml( __( 'Destino', 'aura-suite' ) ) + '</th>'
                    + '<th>KM</th>'
                    + '<th>' + escHtml( __( 'Estado', 'aura-suite' ) ) + '</th>'
                    + '</tr>'
                    + '</thead>'
                    + '<tbody>';

                $.each( trips, function ( idx, trip ) {
                    var tripType = trip.trip_type || 'other';
                    var tripStatus = trip.status || trip.trip_status || 'active';
                    var rawDate = trip.departure_datetime || trip.checkout_date;
                    var checkoutDate = rawDate ? new Date( rawDate.replace( ' ', 'T' ) ).toLocaleDateString() : 'N/D';
                    var responsableName = '';

                    // Determinar responsable según tipo
                    if ( tripType === 'rental' && trip.client_name ) {
                        responsableName = trip.client_name;
                    } else if ( trip.assigned_to_name ) {
                        responsableName = trip.assigned_to_name;
                    } else if ( trip.responsible_name ) {
                        responsableName = trip.responsible_name;
                    } else {
                        responsableName = 'N/D';
                    }

                    var destination = trip.destination || '—';
                    var km = Number( trip.km_traveled !== undefined ? trip.km_traveled : ( trip.kilometers || 0 ) ).toLocaleString();
                    var tripTypeLabel = tripTypeLabels[ tripType ] || tripType;
                    var tripSubtype = trip.maint_subtype || trip.subtype;
                    var tripStatusLabel = tripStatusLabels[ tripStatus ] || tripStatus;

                    // Crear badges
                    var typeBadgeClass = 'aura-badge-' + tripType;
                    if ( tripType === 'maintenance' ) {
                        typeBadgeClass = 'aura-badge-maintenance';
                    } else if ( tripType === 'rental' ) {
                        typeBadgeClass = 'aura-badge-rental';
                    } else if ( tripType === 'errand' ) {
                        typeBadgeClass = 'aura-badge-rental';
                    }

                    var statusBadgeClass = 'aura-badge-status-' + tripStatus;
                    var subtypeBadgeClass = '';
                    var subtypeLabel = '';

                    if ( tripType === 'maintenance' && tripSubtype ) {
                        if ( tripSubtype === 'preventive' ) {
                            subtypeBadgeClass = 'aura-badge-preventive';
                            subtypeLabel = maintenanceSubtypeLabels[ 'preventive' ] || 'Preventivo';
                        } else if ( tripSubtype === 'corrective' ) {
                            subtypeBadgeClass = 'aura-badge-corrective';
                            subtypeLabel = maintenanceSubtypeLabels[ 'corrective' ] || 'Correctivo';
                        } else if ( tripSubtype === 'inspection' ) {
                            subtypeBadgeClass = 'aura-badge-inspection';
                            subtypeLabel = maintenanceSubtypeLabels[ 'inspection' ] || 'Inspección';
                        }
                    }

                    tripsHtml += '<tr>'
                        + '<td><small>' + escHtml( checkoutDate ) + '</small></td>'
                        + '<td>'
                        + '<span class="aura-badge ' + typeBadgeClass + '">' + escHtml( tripTypeLabel ) + '</span>'
                        + ( subtypeLabel ? '<br><span class="aura-badge ' + subtypeBadgeClass + '" style="font-size:10px;margin-top:4px;">' + escHtml( subtypeLabel ) + '</span>' : '' )
                        + '</td>'
                        + '<td><small>' + escHtml( responsableName ) + '</small></td>'
                        + '<td><small>' + escHtml( destination ) + '</small></td>'
                        + '<td><small>' + escHtml( km ) + ' km</small></td>'
                        + '<td><span class="aura-badge aura-badge-status-' + tripStatus + '">' + escHtml( tripStatusLabel ) + '</span></td>'
                        + '</tr>';
                } );

                tripsHtml += '</tbody></table>';
                $tripsList.html( tripsHtml );
            } ).fail( function () {
                var $tripsLoading = $( '#aura-veh-trips-loading' );
                $tripsLoading.hide();
                $( '#aura-veh-trips-list' ).html( '<p style="color:#d32f2f;text-align:center;padding:12px;">' + escHtml( __( 'Error al cargar historial de salidas', 'aura-suite' ) ) + '</p>' );
            } );

        } ).fail( function ( xhr ) {
            var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : TXT.error;
            $body.html( '<div class="notice notice-error" style="margin:0;"><p>' + escHtml( msg ) + '</p></div>' );
        } );
    }

    // ══════════════════════════════════════════════════════════════
    // MODAL: Crear / Editar vehículo
    // ══════════════════════════════════════════════════════════════

    function openFormModal( vehicleId ) {
        var $modal = $( '#aura-veh-modal-form' );

        $modal.find( '#aura-veh-form' )[0].reset();
        $modal.find( '#aura-veh-form-id' ).val( '' );
        $modal.find( '#aura-veh-form-error' ).hide().text( '' );
        $modal.find( '#aura-veh-modal-form-title' ).text( vehicleId ? __( 'Editar Vehículo', 'aura-suite' ) : __( 'Nuevo Vehículo', 'aura-suite' ) );
        $modal.find( '#veh-photo' ).val( 0 );
        $modal.find( '#aura-veh-photo-preview' ).empty();
        $modal.find( '#aura-veh-photo-remove-btn' ).hide();

        if ( vehicleId ) {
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

                // Foto principal
                $modal.find( '#veh-photo' ).val( v.photo || 0 );
                var $preview = $modal.find( '#aura-veh-photo-preview' ).empty();
                if ( v.photo_thumb_url ) {
                    $preview.html( '<img src="' + escHtml( v.photo_thumb_url ) + '" alt="" style="max-height:80px;border-radius:4px;display:block;">' );
                    $modal.find( '#aura-veh-photo-remove-btn' ).show();
                } else {
                    $modal.find( '#aura-veh-photo-remove-btn' ).hide();
                }
            } ).fail( function () {
                showToast( TXT.error, 'error' );
                return;
            } );
        }

        openModal( '#aura-veh-modal-form' );
    }

    function submitForm() {
        var $modal  = $( '#aura-veh-modal-form' );
        var $err    = $modal.find( '#aura-veh-form-error' );
        var id      = $modal.find( '#aura-veh-form-id' ).val();
        var isNew   = ! id;

        var data = {
            plate       : $modal.find( '#veh-plate'        ).val(),
            brand       : $modal.find( '#veh-brand'        ).val(),
            model       : $modal.find( '#veh-model'        ).val(),
            year        : $modal.find( '#veh-year'         ).val() || null,
            color       : $modal.find( '#veh-color'        ).val(),
            vin         : $modal.find( '#veh-vin'          ).val(),
            type        : $modal.find( '#veh-type'         ).val(),
            fuel_type   : $modal.find( '#veh-fuel_type'    ).val(),
            transmission: $modal.find( '#veh-transmission' ).val(),
            mileage     : $modal.find( '#veh-mileage'      ).val(),
            rate_per_km : $modal.find( '#veh-rate_per_km'  ).val(),
            status      : $modal.find( '#veh-status'       ).val(),
            notes       : $modal.find( '#veh-notes'        ).val(),
            photo       : parseInt( $modal.find( '#veh-photo' ).val() ) || 0,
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

        api( API + '/' + vehicleId, 'GET' ).done( function ( v ) {
            renderCurrentAreas( v.areas || [], vehicleId );

            var assignedIds = $.map( v.areas || [], function ( a ) { return parseInt( a.id ); } );
            loadAreasDropdown( $modal.find( '#aura-veh-area-select' ), [] );
        } );

        openModal( '#aura-veh-modal-areas' );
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

        api( API + '/' + vehicleId, 'GET' ).done( function ( v ) {
            var $from = $modal.find( '#aura-veh-transfer-from' );
            var $to   = $modal.find( '#aura-veh-transfer-to' );

            $from.empty().append( '<option value="">' + escHtml( __( '— Origen —', 'aura-suite' ) ) + '</option>' );
            $to.empty().append( '<option value="">' + escHtml( __( '— Destino —', 'aura-suite' ) ) + '</option>' );

            $.each( v.areas || [], function ( i, a ) {
                $from.append( $( '<option>' ).val( a.id ).text( a.name ) );
            } );

            loadAreasDropdown( $to, [] );
        } );

        openModal( '#aura-veh-modal-transfer' );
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

        loadPhotosGallery( vehicleId );
        openModal( '#aura-veh-modal-photos' );
    }

    function loadPhotosGallery( vehicleId ) {
        api( API + '/' + vehicleId, 'GET' ).done( function ( v ) {
            var $gallery = $( '#aura-veh-photos-gallery' ).empty();
            var photos   = v.photos || [];

            if ( ! photos.length ) {
                $gallery.html( '<p style="color:#999;">' + escHtml( __( 'Sin fotos.', 'aura-suite' ) ) + '</p>' );
                return;
            }

            $.each( photos, function ( i, p ) {
                var url      = ( typeof p === 'object' ) ? p.url : p;
                var filename = ( typeof p === 'object' ) ? p.filename : p;
                var $item = $( '<div class="aura-veh-photo-item">' );
                var $img  = $( '<img>' ).attr( { src: url, alt: '' } ).css( { width: '120px', height: '90px', objectFit: 'cover', borderRadius: '4px', display: 'block' } );
                $item.append( $img );

                if ( CFG.canEdit ) {
                    var $del = $( '<button type="button">' ).attr( 'title', __( 'Eliminar foto', 'aura-suite' ) )
                        .addClass( 'button button-small button-link-delete' )
                        .css( { marginTop: '4px', width: '100%' } )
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
                case 'edit':
                    openFormModal( id );
                    break;
                case 'areas':
                    openAreasModal( id );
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

        // ── Cerrar modales (con guardia de backdrop en 2 fases) ──
        $( document ).on( 'mousedown', '.aura-veh-modal-overlay', function ( e ) {
            _vehBackdropMouseDown = ( e.target === this );
        } );
        $( document ).on( 'click', '.aura-veh-modal-close', closeAllModals );
        $( document ).on( 'click', '.aura-veh-modal-overlay', function ( e ) {
            if ( _vehBackdropMouseDown && e.target === this ) {
                closeAllModals();
            }
            _vehBackdropMouseDown = false;
        } );

        $( document ).on( 'keydown', function ( e ) {
            if ( e.key === 'Escape' ) closeAllModals();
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
            var $img = $( '#aura-veh-crop-img' );
            $img.attr( 'src', imgUrl );
            $( '#aura-veh-crop-msg' ).hide().text( '' );

            if ( _cropperInst ) {
                _cropperInst.destroy();
                _cropperInst = null;
            }

            $( '#aura-veh-crop-modal' ).show();
            $( 'body' ).addClass( 'aura-veh-modal-open' );

            // Esperar a que la imagen cargue antes de inicializar Cropper
            $img.off( 'load.vehcrop' ).on( 'load.vehcrop', function () {
                _cropperInst = new Cropper( this, {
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
            } );

            // Disparar load si la imagen ya está cacheada
            if ( $img[0].complete && $img[0].naturalWidth ) {
                $img.trigger( 'load.vehcrop' );
            }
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
                    $( '#aura-veh-crop-modal' ).hide();
                    $( 'body' ).removeClass( 'aura-veh-modal-open' );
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

        // Cerrar crop modal limpia el cropper
        $( document ).on( 'click', '#aura-veh-crop-modal .aura-veh-modal-close, #aura-veh-crop-modal .aura-veh-modal-overlay', function () {
            if ( _cropperInst ) { _cropperInst.destroy(); _cropperInst = null; }
            $( '#aura-veh-crop-modal' ).hide();
            $( 'body' ).removeClass( 'aura-veh-modal-open' );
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

        openModal( '#aura-veh-modal-qr' );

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

}( jQuery ) );
