/**
 * Aura Academy LMS — Admin Scripts
 * Conecta las 7 pantallas administrativas con la REST API /wp-json/aura/v1/academy/.
 * Usa AuraUI.showToast() y modales propios sin cuadros de diálogo nativos del navegador.
 *
 * @package Aura_Business_Suite\Academy
 */
( function ( $ ) {
	'use strict';

	if ( typeof window.auraAcademyConfig === 'undefined' ) {
		return;
	}

	var cfg      = window.auraAcademyConfig;
	var API_BASE = cfg.apiBase || '/wp-json/aura/v1/academy/';
	var NONCE    = cfg.nonce || '';
	var PAGE     = cfg.page || '';
	var I18N     = cfg.i18n || {};

	var DT_LANG = {
		search: 'Buscar:',
		lengthMenu: 'Mostrar _MENU_ registros',
		info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
		infoEmpty: 'Sin registros',
		infoFiltered: '(filtrado de _MAX_ totales)',
		zeroRecords: 'No se encontraron coincidencias',
		emptyTable: I18N.noData || 'No hay registros para mostrar.',
		paginate: { first: '«', previous: '‹', next: '›', last: '»' }
	};

	// ── Helpers generales ───────────────────────────────────────────────────

	function esc( val ) {
		return String( val === null || val === undefined ? '' : val )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	function toast( msg, type ) {
		if ( window.AuraUI && typeof window.AuraUI.showToast === 'function' ) {
			window.AuraUI.showToast( esc( msg ), type || 'success' );
		}
	}

	function api( endpoint, method, data ) {
		var opts = {
			url: API_BASE + endpoint,
			method: method || 'GET',
			headers: { 'X-WP-Nonce': NONCE }
		};
		if ( data !== undefined && data !== null ) {
			if ( method === 'GET' || ! method ) {
				opts.data = data;
			} else {
				opts.contentType = 'application/json';
				opts.data        = JSON.stringify( data );
			}
		}
		return $.ajax( opts );
	}

	function extractError( jqXHR ) {
		if ( jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.message ) {
			return jqXHR.responseJSON.message;
		}
		return I18N.errorGeneric || 'Ocurrió un error al procesar la solicitud.';
	}

	function openModal( id ) {
		var $m = $( '#' + id );
		if ( ! $m.length ) { return; }
		$m.css( 'display', 'flex' ).attr( 'aria-hidden', 'false' );
		$( 'body' ).addClass( 'aura-aca-modal-open' );
	}

	function closeModal( id ) {
		var $m = $( '#' + id );
		if ( ! $m.length ) { return; }
		$m.hide().attr( 'aria-hidden', 'true' );
		if ( ! $( '.aura-aca-modal:visible' ).length ) {
			$( 'body' ).removeClass( 'aura-aca-modal-open' );
		}
	}

	function confirmDialog( message, onConfirm ) {
		var modalId = 'aura-aca-confirm-modal';
		$( '#' + modalId ).remove();
		var html = '' +
			'<div id="' + modalId + '" class="aura-aca-modal" style="display:flex;" aria-hidden="false">' +
				'<div class="aura-aca-modal-overlay" data-close-modal="' + modalId + '"></div>' +
				'<div class="aura-aca-modal-content" style="max-width:440px;" role="dialog" aria-modal="true">' +
					'<div class="aura-aca-modal-header">' +
						'<h2><span class="dashicons dashicons-warning"></span> <span>Confirmar acción</span></h2>' +
						'<button type="button" class="aura-aca-modal-close" data-close-modal="' + modalId + '"><span class="dashicons dashicons-no-alt"></span></button>' +
					'</div>' +
					'<div class="aura-aca-modal-body"><p style="margin:0;font-size:14px;line-height:1.5;">' + esc( message ) + '</p></div>' +
					'<div class="aura-aca-modal-footer">' +
						'<button type="button" class="btn btn-secondary" data-close-modal="' + modalId + '">Cancelar</button>' +
						'<button type="button" id="aura-aca-confirm-ok" class="btn btn-rose btn-shimmer">Confirmar</button>' +
					'</div>' +
				'</div>' +
			'</div>';
		$( 'body' ).append( html ).addClass( 'aura-aca-modal-open' );
		$( '#aura-aca-confirm-ok' ).on( 'click', function () {
			closeModal( modalId );
			$( '#' + modalId ).remove();
			if ( typeof onConfirm === 'function' ) { onConfirm(); }
		} );
	}

	var overlayDownTarget = null;
	$( document ).on( 'mousedown', '.aura-aca-modal-overlay', function ( e ) {
		overlayDownTarget = e.target === this ? this : null;
	} );

	$( document ).on( 'click', '[data-close-modal]', function ( e ) {
		var $el = $( this );
		if ( $el.hasClass( 'aura-aca-modal-overlay' ) ) {
			if ( overlayDownTarget !== this || e.target !== this ) {
				overlayDownTarget = null;
				return;
			}
			overlayDownTarget = null;
		}
		closeModal( $el.data( 'close-modal' ) );
	} );

	$( document ).on( 'keydown', function ( e ) {
		if ( e.key === 'Escape' ) {
			var $visible = $( '.aura-aca-modal:visible' ).last();
			if ( $visible.length ) {
				closeModal( $visible.attr( 'id' ) );
			}
		}
	} );

	function isDarkMode() {
		var h = document.documentElement;
		var b = document.body;
		return ( h && ( h.getAttribute( 'data-theme' ) === 'dark' || h.getAttribute( 'data-wp-dark-mode-scheme' ) === 'dark' || h.classList.contains( 'wp-dark-mode-active' ) || h.classList.contains( 'aura-dark-mode' ) ) ) ||
			( b && ( b.getAttribute( 'data-theme' ) === 'dark' || b.classList.contains( 'aura-dark-mode' ) || b.classList.contains( 'wp-dark-mode-active' ) || b.classList.contains( 'admin-color-midnight' ) || b.classList.contains( 'admin-color-coffee' ) ) );
	}

	function formatMoney( amount, currency ) {
		var cur = currency || cfg.currency || 'USD';
		var num = parseFloat( amount || 0 );
		return cur + ' ' + num.toLocaleString( 'es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 } );
	}

	function badgeStatus( status ) {
		var map = {
			published: [ 'badge-emerald', 'Publicado' ],
			draft:     [ 'badge-slate', 'Borrador' ],
			scheduled: [ 'badge-amber', 'Programado' ],
			archived:  [ 'badge-red', 'Archivado' ],
			active:    [ 'badge-indigo', 'Activa' ],
			completed: [ 'badge-emerald', 'Completada' ],
			pending:   [ 'badge-amber', 'Pendiente' ],
			expired:   [ 'badge-slate', 'Expirada' ],
			cancelled: [ 'badge-red', 'Cancelada' ],
			paid:      [ 'badge-emerald', 'Pagada' ],
			refunded:  [ 'badge-slate', 'Reembolsada' ],
			approved:  [ 'badge-emerald', 'Aprobado' ],
			rejected:  [ 'badge-red', 'Rechazado' ],
			suspended: [ 'badge-red', 'Suspendido' ]
		};
		var info = map[ status ] || [ 'badge-slate', status || '—' ];
		return '<span class="badge ' + info[0] + '">' + esc( info[1] ) + '</span>';
	}

	// ════════════════════════════════════════════════════════════════════════
	// 1. DASHBOARD
	// ════════════════════════════════════════════════════════════════════════

	function initDashboard() {
		if ( ! document.getElementById( 'aura-aca-dashboard-page' ) ) { return; }

		var state = { period: '30d', areaId: 0 };
		var charts = {};
		var lastChartData = null;
		var recentDT = null;

		function chartTheme() {
			var dark = isDarkMode();
			return {
				text: dark ? '#cbd5e1' : '#475569',
				grid: dark ? 'rgba(255,255,255,0.08)' : 'rgba(15,23,42,0.07)',
				border: dark ? '#16152b' : '#ffffff'
			};
		}

		function destroyChart( key ) {
			if ( charts[ key ] ) {
				charts[ key ].destroy();
				delete charts[ key ];
			}
		}

		function getCanvas( wrapId, canvasId ) {
			var el = document.getElementById( canvasId );
			if ( ! el ) {
				$( '#' + wrapId ).html( '<canvas id="' + canvasId + '"></canvas>' );
				el = document.getElementById( canvasId );
			}
			return el;
		}

		function showChartEmpty( wrapId ) {
			$( '#' + wrapId ).html(
				'<div class="aura-aca-chart-empty"><span class="dashicons dashicons-chart-bar"></span><p>Sin datos para este período.</p></div>'
			);
		}

		function renderCharts( data ) {
			if ( ! data || typeof window.Chart === 'undefined' ) { return; }
			var t = chartTheme();

			// 1. Doughnut: Estado de matrículas
			destroyChart( 'status' );
			var st = data.status;
			var stSum = st && st.datasets && st.datasets[0] ? st.datasets[0].data.reduce( function ( a, b ) { return a + b; }, 0 ) : 0;
			if ( ! st || ! stSum ) {
				showChartEmpty( 'wrap-aca-chart-enrollments-status' );
			} else {
				var ds0 = $.extend( true, {}, st.datasets[0], { borderWidth: 2, borderColor: t.border } );
				charts.status = new Chart( getCanvas( 'wrap-aca-chart-enrollments-status', 'aca-chart-enrollments-status' ), {
					type: 'doughnut',
					data: { labels: st.labels, datasets: [ ds0 ] },
					options: {
						responsive: true,
						maintainAspectRatio: false,
						plugins: { legend: { position: 'bottom', labels: { color: t.text, boxWidth: 12 } } }
					}
				} );
			}

			// 2. Line: Tendencia matrículas vs completados
			destroyChart( 'trend' );
			var tr = data.trend;
			if ( ! tr || ! tr.labels || ! tr.labels.length ) {
				showChartEmpty( 'wrap-aca-chart-trend' );
			} else {
				charts.trend = new Chart( getCanvas( 'wrap-aca-chart-trend', 'aca-chart-trend' ), {
					type: 'line',
					data: tr,
					options: {
						responsive: true,
						maintainAspectRatio: false,
						plugins: { legend: { labels: { color: t.text } } },
						scales: {
							x: { ticks: { color: t.text }, grid: { color: t.grid } },
							y: { beginAtZero: true, ticks: { color: t.text, precision: 0 }, grid: { color: t.grid } }
						}
					}
				} );
			}

			// 3. Bar horizontal: Top cursos
			destroyChart( 'top' );
			var tc = data.top;
			if ( ! tc || ! tc.labels || ! tc.labels.length ) {
				showChartEmpty( 'wrap-aca-chart-top-courses' );
			} else {
				charts.top = new Chart( getCanvas( 'wrap-aca-chart-top-courses', 'aca-chart-top-courses' ), {
					type: 'bar',
					data: tc,
					options: {
						indexAxis: 'y',
						responsive: true,
						maintainAspectRatio: false,
						plugins: { legend: { display: false } },
						scales: {
							x: { beginAtZero: true, ticks: { color: t.text, precision: 0 }, grid: { color: t.grid } },
							y: { ticks: { color: t.text }, grid: { display: false } }
						}
					}
				} );
			}

			// 4. Bar: Ingresos por período
			destroyChart( 'rev' );
			var rv = data.revenue;
			if ( ! rv || ! rv.labels || ! rv.labels.length ) {
				showChartEmpty( 'wrap-aca-chart-revenue' );
			} else {
				charts.rev = new Chart( getCanvas( 'wrap-aca-chart-revenue', 'aca-chart-revenue' ), {
					type: 'bar',
					data: rv,
					options: {
						responsive: true,
						maintainAspectRatio: false,
						plugins: { legend: { display: false } },
						scales: {
							x: { ticks: { color: t.text }, grid: { color: t.grid } },
							y: { beginAtZero: true, ticks: { color: t.text }, grid: { color: t.grid } }
						}
					}
				} );
			}
		}

		function renderRecentTable( rows ) {
			if ( recentDT ) {
				recentDT.destroy();
				recentDT = null;
			}
			var $tb = $( '#aura-aca-dash-recent-table tbody' );
			$tb.empty();
			( rows || [] ).forEach( function ( r ) {
				var pct = Math.min( 100, Math.max( 0, parseFloat( r.progress_pct || 0 ) ) );
				$tb.append(
					'<tr>' +
						'<td><strong>' + esc( r.user_name ) + '</strong></td>' +
						'<td>' + esc( r.course_title ) + '</td>' +
						'<td><span class="badge badge-indigo">' + esc( r.source ) + '</span></td>' +
						'<td><div class="aura-aca-progress"><div class="aura-aca-progress__track"><div class="aura-aca-progress__fill" style="width:' + pct + '%"></div></div><span class="aura-aca-progress__label">' + pct.toFixed( 0 ) + '%</span></div></td>' +
						'<td>' + badgeStatus( r.status ) + '</td>' +
						'<td>' + esc( r.enrolled_at ) + '</td>' +
					'</tr>'
				);
			} );
			if ( $.fn.DataTable ) {
				recentDT = $( '#aura-aca-dash-recent-table' ).DataTable( {
					responsive: true,
					pageLength: 10,
					order: [],
					language: DT_LANG
				} );
			}
		}

		function loadDashboard() {
			$( '#aura-aca-dash-loader' ).show();
			var q = { period: state.period, area_id: state.areaId };
			$.when(
				api( 'stats', 'GET', q ),
				api( 'stats/chart', 'GET', $.extend( { type: 'enrollments-status' }, q ) ),
				api( 'stats/chart', 'GET', $.extend( { type: 'trend' }, q ) ),
				api( 'stats/chart', 'GET', $.extend( { type: 'top-courses' }, q ) ),
				api( 'stats/chart', 'GET', $.extend( { type: 'revenue' }, q ) )
			).done( function ( sR, stR, trR, topR, revR ) {
				var stats = sR[0] || {};
				var k = stats.kpis || {};
				$( '#kpi-courses-published' ).text( k.courses_published || 0 );
				$( '#kpi-active-enrollments' ).text( k.active_enrollments || 0 );
				$( '#kpi-completion-rate' ).text( ( k.completion_rate || 0 ) + '%' );
				$( '#kpi-certificates-issued' ).text( k.certificates_issued || 0 );
				$( '#kpi-revenue-period' ).text( formatMoney( k.revenue_period || 0, k.currency ) );
				$( '#kpi-pending-orders' ).text( k.pending_orders || 0 );
				$( '#kpi-pending-grading' ).text( k.pending_grading || 0 );
				$( '#kpi-unresolved-qna' ).text( k.unresolved_qna || 0 );

				if ( stats.updated_at ) {
					$( '.aura-aca-dash-updated-text' ).text( 'Actualizado ' + stats.updated_at );
					$( '#aura-aca-dash-updated' ).show();
				}

				renderRecentTable( stats.recent_enrollments || [] );
				lastChartData = {
					status: stR[0],
					trend: trR[0],
					top: topR[0],
					revenue: revR[0]
				};
				renderCharts( lastChartData );
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} ).always( function () {
				$( '#aura-aca-dash-loader' ).hide();
			} );
		}

		$( '.aura-aca-period-btn' ).on( 'click', function () {
			$( '.aura-aca-period-btn' ).removeClass( 'is-active' );
			$( this ).addClass( 'is-active' );
			state.period = $( this ).data( 'period' ) || '30d';
			loadDashboard();
		} );

		$( '#aura-aca-dash-area' ).on( 'change', function () {
			state.areaId = parseInt( $( this ).val(), 10 ) || 0;
			loadDashboard();
		} );

		$( '#aura-aca-dash-refresh' ).on( 'click', loadDashboard );

		if ( window.MutationObserver ) {
			var tmr = null;
			var obs = new MutationObserver( function () {
				clearTimeout( tmr );
				tmr = setTimeout( function () {
					if ( lastChartData ) { renderCharts( lastChartData ); }
				}, 90 );
			} );
			[ document.documentElement, document.body ].forEach( function ( el ) {
				if ( el ) {
					obs.observe( el, { attributes: true, attributeFilter: [ 'data-theme', 'data-wp-dark-mode-scheme', 'class' ] } );
				}
			} );
		}

		loadDashboard();
	}

	// ════════════════════════════════════════════════════════════════════════
	// 2. CURSOS Y CURRÍCULUM
	// ════════════════════════════════════════════════════════════════════════

	function initCourses() {
		if ( ! document.getElementById( 'aura-aca-courses-page' ) ) { return; }

		var coursesDT = null;
		var allCourses = [];
		var linkableCourses = [];
		var sectionsMap = {};
		var instructorsCatalog = [];
		var currentQuizData = null;

		function loadLinkableResources() {
			return api( 'courses/linkable', 'GET' ).done( function ( res ) {
				instructorsCatalog = res.instructors || [];
				linkableCourses    = res.courses || [];
				var $prim = $( '#aca-course-primary-instructor' );
				var prevPrim = $prim.val();
				$prim.empty().append( '<option value="0">— Seleccionar instructor —</option>' );
				instructorsCatalog.forEach( function ( inst ) {
					$prim.append( '<option value="' + inst.user_id + '">' + esc( inst.display_name ) + ' (' + esc( inst.user_email ) + ')</option>' );
				} );
				if ( prevPrim ) {
					$prim.val( prevPrim );
				}
			} );
		}

		function renderInstructorsChecklist( selected ) {
			var selMap = {};
			( selected || [] ).forEach( function ( it ) { selMap[ it.user_id ] = it; } );
			var $wrap = $( '#aca-course-coinstructors-list' ).empty();
			if ( ! instructorsCatalog.length ) {
				$wrap.html( '<span class="aura-aca-field-hint">No hay instructores disponibles.</span>' );
				return;
			}
			instructorsCatalog.forEach( function ( inst ) {
				var cur = selMap[ inst.user_id ] || null;
				var checked = cur ? ' checked' : '';
				var cType = cur ? cur.commission_type : 'default';
				var cVal  = cur ? cur.commission_value : 0;
				$wrap.append(
					'<div class="aura-aca-check-item" data-inst-row="' + inst.user_id + '">' +
						'<label style="display:flex;align-items:center;gap:8px;cursor:pointer;">' +
							'<input type="checkbox" class="aca-coinst-chk" value="' + inst.user_id + '"' + checked + '>' +
							'<span><strong>' + esc( inst.display_name ) + '</strong> <small class="aura-aca-field-hint">(' + esc( inst.user_email ) + ')</small></span>' +
						'</label>' +
						'<div style="display:flex;gap:6px;align-items:center;">' +
							'<select class="form-select aca-coinst-ctype" style="width:120px;padding:4px 8px;">' +
								'<option value="default"' + ( cType === 'default' ? ' selected' : '' ) + '>Global</option>' +
								'<option value="percent"' + ( cType === 'percent' ? ' selected' : '' ) + '>%</option>' +
								'<option value="fixed"' + ( cType === 'fixed' ? ' selected' : '' ) + '>Fijo</option>' +
							'</select>' +
							'<input type="number" class="form-control aca-coinst-cval" style="width:85px;padding:4px 8px;" min="0" step="0.01" value="' + esc( cVal ) + '">' +
						'</div>' +
					'</div>'
				);
			} );
		}

		function renderPrereqsChecklist( currentCourseId, selectedIds ) {
			var sel = ( selectedIds || [] ).map( function ( id ) { return parseInt( id, 10 ); } );
			var $wrap = $( '#aca-course-prereqs-list' ).empty();
			var sourceCourses = linkableCourses.length ? linkableCourses : allCourses;
			var others = sourceCourses.filter( function ( c ) { return parseInt( c.id, 10 ) !== parseInt( currentCourseId || 0, 10 ); } );
			if ( ! others.length ) {
				$wrap.html( '<span class="aura-aca-field-hint">Aún no hay otros cursos creados para usar como prerrequisito.</span>' );
				return;
			}
			others.forEach( function ( c ) {
				var chk = sel.indexOf( parseInt( c.id, 10 ) ) !== -1 ? ' checked' : '';
				$wrap.append(
					'<label class="aura-aca-check-item" style="cursor:pointer;">' +
						'<span><input type="checkbox" class="aca-prereq-chk" value="' + c.id + '"' + chk + '> ' + esc( c.title ) + '</span>' +
						badgeStatus( c.status ) +
					'</label>'
				);
			} );
		}

		function loadCourses() {
			var params = {
				per_page: 100,
				search: $( '#aura-aca-courses-search' ).val() || '',
				status: $( '#aura-aca-courses-status' ).val() || '',
				access_mode: $( '#aura-aca-courses-access' ).val() || '',
				area_id: $( '#aura-aca-courses-area' ).val() || 0
			};
			api( 'courses', 'GET', params ).done( function ( res ) {
				allCourses = res.items || [];
				if ( coursesDT ) {
					coursesDT.destroy();
					coursesDT = null;
				}
				var $tb = $( '#aura-aca-courses-table tbody' ).empty();
				var accessMap = {
					open: 'Abierto',
					free_enroll: 'Gratis (Matrícula)',
					paid: 'De Pago',
					approval: 'Aprobación'
				};
				allCourses.forEach( function ( c ) {
					var thumb = c.cover_url
						? '<img src="' + esc( c.cover_url ) + '" alt="">'
						: '<span class="dashicons dashicons-welcome-learn-more"></span>';
					var priceTxt = c.access_mode === 'paid'
						? formatMoney( c.effective_price || c.price, c.currency )
						: ( accessMap[ c.access_mode ] || c.access_mode );
					var capTxt = c.capacity > 0 ? ( c.enrolled_count + ' / ' + c.capacity ) : ( c.enrolled_count + ' / ∞' );

					$tb.append(
						'<tr>' +
							'<td><div class="aura-aca-media-cell"><div class="aura-aca-thumb">' + thumb + '</div><div><div class="aura-aca-media-title">' + esc( c.title ) + '</div><div class="aura-aca-media-sub">' + esc( c.category_name || c.slug ) + '</div></div></div></td>' +
							'<td>' + esc( c.instructor_name || '—' ) + '</td>' +
							'<td>' + esc( priceTxt ) + '</td>' +
							'<td><span class="badge badge-indigo">' + ( c.lessons_count || 0 ) + ' ítems</span></td>' +
							'<td>' + esc( capTxt ) + '</td>' +
							'<td>' + badgeStatus( c.status ) + '</td>' +
							'<td><div class="aura-aca-actions">' +
								'<button type="button" class="aura-aca-action-btn aura-aca-action--edit aca-btn-edit-course" data-id="' + c.id + '" data-tooltip="Editar curso"><span class="dashicons dashicons-edit"></span></button>' +
								'<button type="button" class="aura-aca-action-btn aura-aca-action--curriculum aca-btn-curriculum" data-id="' + c.id + '" data-title="' + esc( c.title ) + '" data-tooltip="Constructor de Currículum"><span class="dashicons dashicons-list-view"></span></button>' +
								'<a href="' + esc( cfg.siteUrl + '/academia/curso/' + c.slug + '/' ) + '" target="_blank" class="aura-aca-action-btn aura-aca-action--view" data-tooltip="Ver ficha pública"><span class="dashicons dashicons-external"></span></a>' +
								'<button type="button" class="aura-aca-action-btn aura-aca-action--delete aca-btn-delete-course" data-id="' + c.id + '" data-tooltip="Archivar / Eliminar"><span class="dashicons dashicons-trash"></span></button>' +
							'</div></td>' +
						'</tr>'
					);
				} );
				if ( $.fn.DataTable ) {
					coursesDT = $( '#aura-aca-courses-table' ).DataTable( {
						responsive: true,
						pageLength: 15,
						order: [],
						language: DT_LANG
					} );
				}
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		}

		function switchCourseTab( tab ) {
			$( '.aura-aca-modal-tab' ).removeClass( 'is-active' );
			$( '.aura-aca-modal-tab[data-course-tab="' + tab + '"]' ).addClass( 'is-active' );
			$( '.aura-aca-course-panel' ).hide();
			$( '.aura-aca-course-panel[data-course-panel="' + tab + '"]' ).show();
		}

		$( '.aura-aca-modal-tab' ).on( 'click', function () {
			switchCourseTab( $( this ).data( 'course-tab' ) );
		} );

		$( '#aca-course-status' ).on( 'change', function () {
			$( '#aca-course-scheduled-wrap' ).toggle( $( this ).val() === 'scheduled' );
		} );

		$( '#aca-course-access-mode' ).on( 'change', function () {
			$( '#aca-course-pricing-row' ).toggle( $( this ).val() === 'paid' );
		} );

		$( '#aca-course-drip-enabled' ).on( 'change', function () {
			$( '#aca-course-drip-options' ).toggle( $( this ).is( ':checked' ) );
		} );

		function resetCourseForm() {
			$( '#aura-aca-course-form' )[0].reset();
			$( '#aca-course-id' ).val( '' );
			$( '#aca-course-thumbnail-id' ).val( '0' );
			$( '#aca-course-cover-preview' ).html( '<span class="dashicons dashicons-format-image"></span>' );
			$( '#aca-course-autocomplete' ).prop( 'checked', true );
			$( '#aca-course-drip-enabled' ).prop( 'checked', false ).trigger( 'change' );
			$( '#aca-course-status' ).val( 'draft' ).trigger( 'change' );
			$( '#aca-course-access-mode' ).val( 'free_enroll' ).trigger( 'change' );
			switchCourseTab( 'general' );
		}

		$( '#aura-aca-btn-new-course' ).on( 'click', function ( e ) {
			e.preventDefault();
			resetCourseForm();
			$( '#aura-aca-course-modal-title span:last' ).text( 'Nuevo Curso' );
			renderInstructorsChecklist( [] );
			renderPrereqsChecklist( 0, [] );
			openModal( 'aura-aca-course-modal' );
		} );

		$( document ).on( 'click', '.aca-btn-edit-course', function () {
			var id = $( this ).data( 'id' );
			resetCourseForm();
			api( 'courses/' + id, 'GET' ).done( function ( c ) {
				$( '#aura-aca-course-modal-title span:last' ).text( 'Editar Curso: ' + c.title );
				$( '#aca-course-id' ).val( c.id );
				$( '#aca-course-title' ).val( c.title || '' );
				$( '#aca-course-slug' ).val( c.slug || '' );
				$( '#aca-course-subtitle' ).val( c.subtitle || '' );
				$( '#aca-course-description' ).val( c.description || '' );
				$( '#aca-course-category' ).val( c.category_name || '' );
				$( '#aca-course-level' ).val( c.level || 'all' );
				$( '#aca-course-language' ).val( c.language || 'es' );
				$( '#aca-course-area' ).val( c.area_id || '' );
				$( '#aca-course-status' ).val( c.status || 'draft' ).trigger( 'change' );
				if ( c.scheduled_at ) {
					$( '#aca-course-scheduled-at' ).val( String( c.scheduled_at ).replace( ' ', 'T' ).slice( 0, 16 ) );
				}
				$( '#aca-course-completion-mode' ).val( c.completion_mode || 'flexible' );
				$( '#aca-course-cert-template' ).val( c.certificate_template_id || '' );
				$( '#aca-course-autocomplete' ).prop( 'checked', !! c.autocomplete );
				$( '#aca-course-thumbnail-id' ).val( c.thumbnail_id || 0 );
				$( '#aca-course-cover-url' ).val( c.cover_url || '' );
				if ( c.cover_url ) {
					$( '#aca-course-cover-preview' ).html( '<img src="' + esc( c.cover_url ) + '" alt="">' );
				}
				$( '#aca-course-access-mode' ).val( c.access_mode || 'free_enroll' ).trigger( 'change' );
				$( '#aca-course-capacity' ).val( c.capacity || 0 );
				$( '#aca-course-currency' ).val( c.currency || cfg.currency || 'USD' );
				$( '#aca-course-price' ).val( c.price || 0 );
				$( '#aca-course-sale-price' ).val( c.sale_price !== null ? c.sale_price : '' );
				$( '#aca-course-linked-student' ).val( c.linked_student_course_id || '' );
				$( '#aca-course-linked-cal' ).val( c.linked_cal_program_id || '' );
				$( '#aca-course-primary-instructor' ).val( c.primary_instructor_id || 0 );
				$( '#aca-course-drip-enabled' ).prop( 'checked', !! c.drip_enabled ).trigger( 'change' );
				$( '#aca-course-drip-type' ).val( c.drip_type || 'none' );

				renderInstructorsChecklist( c.instructors || [] );
				renderPrereqsChecklist( c.id, c.prerequisites || [] );
				openModal( 'aura-aca-course-modal' );
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		// Media Library Picker
		$( '#aca-course-pick-media' ).on( 'click', function () {
			if ( ! window.wp || ! window.wp.media ) { return; }
			var frame = wp.media( {
				title: I18N.selectMedia || 'Seleccionar imagen',
				button: { text: I18N.useMedia || 'Usar esta imagen' },
				multiple: false
			} );
			frame.on( 'select', function () {
				var att = frame.state().get( 'selection' ).first().toJSON();
				$( '#aca-course-thumbnail-id' ).val( att.id || 0 );
				$( '#aca-course-cover-url' ).val( att.url || '' );
				if ( att.url ) {
					$( '#aca-course-cover-preview' ).html( '<img src="' + esc( att.url ) + '" alt="">' );
				}
			} );
			frame.open();
		} );

		$( '#aca-course-clear-media' ).on( 'click', function () {
			$( '#aca-course-thumbnail-id' ).val( 0 );
			$( '#aca-course-cover-url' ).val( '' );
			$( '#aca-course-cover-preview' ).html( '<span class="dashicons dashicons-format-image"></span>' );
		} );

		// Guardar curso
		$( '#aura-aca-course-form' ).on( 'submit', function ( e ) {
			e.preventDefault();
			var id = $( '#aca-course-id' ).val();
			var prereqs = [];
			$( '.aca-prereq-chk:checked' ).each( function () { prereqs.push( parseInt( $( this ).val(), 10 ) ); } );

			var instructors = [];
			var primaryId = parseInt( $( '#aca-course-primary-instructor' ).val(), 10 ) || 0;
			if ( primaryId > 0 ) {
				instructors.push( { user_id: primaryId, role: 'lead', commission_type: 'default', commission_value: 0 } );
			}
			$( '.aca-coinst-chk:checked' ).each( function () {
				var uid = parseInt( $( this ).val(), 10 );
				if ( uid === primaryId ) { return; }
				var $row = $( this ).closest( '[data-inst-row]' );
				instructors.push( {
					user_id: uid,
					role: 'co_instructor',
					commission_type: $row.find( '.aca-coinst-ctype' ).val() || 'default',
					commission_value: parseFloat( $row.find( '.aca-coinst-cval' ).val() || 0 )
				} );
			} );

			var payload = {
				title: $( '#aca-course-title' ).val(),
				slug: $( '#aca-course-slug' ).val(),
				subtitle: $( '#aca-course-subtitle' ).val(),
				description: $( '#aca-course-description' ).val(),
				category_name: $( '#aca-course-category' ).val(),
				level: $( '#aca-course-level' ).val(),
				language: $( '#aca-course-language' ).val(),
				area_id: $( '#aca-course-area' ).val() || null,
				status: $( '#aca-course-status' ).val(),
				scheduled_at: $( '#aca-course-scheduled-at' ).val() ? $( '#aca-course-scheduled-at' ).val().replace( 'T', ' ' ) + ':00' : null,
				completion_mode: $( '#aca-course-completion-mode' ).val(),
				certificate_template_id: $( '#aca-course-cert-template' ).val() || null,
				autocomplete: $( '#aca-course-autocomplete' ).is( ':checked' ) ? 1 : 0,
				thumbnail_id: parseInt( $( '#aca-course-thumbnail-id' ).val(), 10 ) || null,
				cover_url: $( '#aca-course-cover-url' ).val() || null,
				access_mode: $( '#aca-course-access-mode' ).val(),
				capacity: parseInt( $( '#aca-course-capacity' ).val(), 10 ) || 0,
				currency: $( '#aca-course-currency' ).val() || 'USD',
				price: parseFloat( $( '#aca-course-price' ).val() || 0 ),
				sale_price: $( '#aca-course-sale-price' ).val() !== '' ? parseFloat( $( '#aca-course-sale-price' ).val() ) : null,
				linked_student_course_id: $( '#aca-course-linked-student' ).val() || null,
				linked_cal_program_id: $( '#aca-course-linked-cal' ).val() || null,
				primary_instructor_id: primaryId || null,
				drip_enabled: $( '#aca-course-drip-enabled' ).is( ':checked' ) ? 1 : 0,
				drip_type: $( '#aca-course-drip-enabled' ).is( ':checked' ) ? $( '#aca-course-drip-type' ).val() : 'none',
				prerequisites: prereqs,
				instructors: instructors
			};

			var req = id ? api( 'courses/' + id, 'PUT', payload ) : api( 'courses', 'POST', payload );
			req.done( function ( res ) {
				toast( res.message || I18N.saveOk, 'success' );
				closeModal( 'aura-aca-course-modal' );
				loadLinkableResources();
				loadCourses();
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		$( document ).on( 'click', '.aca-btn-delete-course', function () {
			var id = $( this ).data( 'id' );
			confirmDialog( I18N.confirmDelete, function () {
				api( 'courses/' + id, 'DELETE' ).done( function ( res ) {
					toast( res.message || 'Curso eliminado.', 'success' );
					loadLinkableResources();
					loadCourses();
				} ).fail( function ( jqXHR ) {
					toast( extractError( jqXHR ), 'error' );
				} );
			} );
		} );

		// ── Constructor de Currículum ────────────────────────────────────────
		function lessonTypeBadge( t ) {
			var m = {
				lesson: [ 'badge-indigo', 'Lección' ],
				video: [ 'badge-cyan', 'Vídeo' ],
				quiz: [ 'badge-amber', 'Quiz' ],
				assignment: [ 'badge-emerald', 'Tarea' ],
				live_link: [ 'badge-rose', 'En Vivo' ]
			};
			var x = m[ t ] || [ 'badge-slate', t ];
			return '<span class="badge ' + x[0] + '">' + esc( x[1] ) + '</span>';
		}

		function loadCurriculum( courseId ) {
			api( 'courses/' + courseId + '/curriculum', 'GET' ).done( function ( res ) {
				var sections = res.sections || [];
				sectionsMap = {};
				var $cont = $( '#aca-sections-container' ).empty();
				if ( ! sections.length ) {
					$cont.html( '<div class="empty-card"><div class="empty-icon">📚</div><p>Este curso aún no tiene secciones. Pulsa "Nueva Sección" para comenzar.</p></div>' );
					return;
				}
				sections.forEach( function ( sec ) {
					sectionsMap[ sec.id ] = sec;
					var lessonsHtml = '';
					( sec.lessons || [] ).forEach( function ( l ) {
						var quizBtn = l.item_type === 'quiz'
							? '<button type="button" class="aura-aca-action-btn aura-aca-action--warn aca-btn-quiz-builder" data-lesson-id="' + l.id + '" data-course-id="' + courseId + '" data-tooltip="Configurar Quiz y Preguntas"><span class="dashicons dashicons-editor-help"></span></button>'
							: '';
						lessonsHtml +=
							'<div class="aura-aca-lesson-item" data-lesson-id="' + l.id + '">' +
								'<div class="aura-aca-lesson-item__info">' +
									'<span class="aura-aca-drag-handle aca-lesson-handle"><span class="dashicons dashicons-menu"></span></span>' +
									lessonTypeBadge( l.item_type ) +
									'<span class="aura-aca-lesson-item__title">' + esc( l.title ) + '</span>' +
									( l.is_preview ? '<span class="badge badge-emerald">Preview</span>' : '' ) +
								'</div>' +
								'<div class="aura-aca-actions">' +
									quizBtn +
									'<button type="button" class="aura-aca-action-btn aura-aca-action--edit aca-btn-edit-lesson" data-lesson-id="' + l.id + '" data-tooltip="Editar ítem"><span class="dashicons dashicons-edit"></span></button>' +
									'<button type="button" class="aura-aca-action-btn aura-aca-action--delete aca-btn-delete-lesson" data-lesson-id="' + l.id + '" data-tooltip="Eliminar ítem"><span class="dashicons dashicons-trash"></span></button>' +
								'</div>' +
							'</div>';
					} );

					$cont.append(
						'<div class="aura-aca-section-card" data-section-id="' + sec.id + '">' +
							'<div class="aura-aca-section-card__head">' +
								'<span class="aura-aca-drag-handle aca-section-handle"><span class="dashicons dashicons-move"></span></span>' +
								'<div class="aura-aca-section-card__title">' + esc( sec.title ) + '</div>' +
								'<div class="aura-aca-actions">' +
									'<button type="button" class="btn btn-primary btn-sm aca-btn-add-lesson" data-section-id="' + sec.id + '" data-course-id="' + courseId + '"><span class="dashicons dashicons-plus-alt2"></span> Ítem</button>' +
									'<button type="button" class="aura-aca-action-btn aura-aca-action--edit aca-btn-edit-section" data-section-id="' + sec.id + '" data-tooltip="Editar sección"><span class="dashicons dashicons-edit"></span></button>' +
									'<button type="button" class="aura-aca-action-btn aura-aca-action--delete aca-btn-delete-section" data-section-id="' + sec.id + '" data-tooltip="Eliminar sección"><span class="dashicons dashicons-trash"></span></button>' +
								'</div>' +
							'</div>' +
							'<div class="aura-aca-lessons-list" data-section-id="' + sec.id + '">' + lessonsHtml + '</div>' +
						'</div>'
					);
				} );

				// SortableJS para secciones y lecciones
				if ( typeof window.Sortable !== 'undefined' ) {
					new Sortable( document.getElementById( 'aca-sections-container' ), {
						handle: '.aca-section-handle',
						animation: 150,
						onEnd: function () {
							var ids = [];
							$( '#aca-sections-container .aura-aca-section-card' ).each( function () { ids.push( $( this ).data( 'section-id' ) ); } );
							api( 'courses/' + courseId + '/sections/reorder', 'POST', { section_ids: ids } );
						}
					} );
					document.querySelectorAll( '.aura-aca-lessons-list' ).forEach( function ( listEl ) {
						new Sortable( listEl, {
							handle: '.aca-lesson-handle',
							animation: 150,
							onEnd: function () {
								var sid = $( listEl ).data( 'section-id' );
								var lids = [];
								$( listEl ).find( '.aura-aca-lesson-item' ).each( function () { lids.push( $( this ).data( 'lesson-id' ) ); } );
								api( 'sections/' + sid + '/lessons/reorder', 'POST', { lesson_ids: lids } );
							}
						} );
					} );
				}
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		}

		$( document ).on( 'click', '.aca-btn-curriculum', function () {
			var cid = $( this ).data( 'id' );
			$( '#aca-builder-course-id' ).val( cid );
			$( '#aca-builder-course-name' ).text( $( this ).data( 'title' ) || '' );
			openModal( 'aura-aca-curriculum-modal' );
			loadCurriculum( cid );
		} );

		$( '#aca-builder-add-section' ).on( 'click', function () {
			$( '#aura-aca-section-form' )[0].reset();
			$( '#aca-section-id' ).val( '' );
			$( '#aca-section-course-id' ).val( $( '#aca-builder-course-id' ).val() );
			$( '#aura-aca-section-modal-title' ).text( 'Nueva Sección' );
			openModal( 'aura-aca-section-modal' );
		} );

		$( document ).on( 'click', '.aca-btn-edit-section', function () {
			var sid = $( this ).data( 'section-id' );
			var sec = sectionsMap[ sid ] || $( this ).data( 'section' );
			if ( ! sec ) { return; }
			$( '#aca-section-id' ).val( sec.id );
			$( '#aca-section-course-id' ).val( sec.course_id );
			$( '#aca-section-title' ).val( sec.title || '' );
			$( '#aca-section-summary' ).val( sec.summary || '' );
			var drip = sec.drip_settings || {};
			$( '#aca-section-drip-days' ).val( drip.days_after_enroll || '' );
			$( '#aca-section-drip-date' ).val( drip.unlock_date || '' );
			$( '#aura-aca-section-modal-title' ).text( 'Editar Sección' );
			openModal( 'aura-aca-section-modal' );
		} );

		$( '#aura-aca-section-form' ).on( 'submit', function ( e ) {
			e.preventDefault();
			var sid = $( '#aca-section-id' ).val();
			var cid = $( '#aca-section-course-id' ).val();
			var payload = {
				title: $( '#aca-section-title' ).val(),
				summary: $( '#aca-section-summary' ).val(),
				drip_settings: {
					days_after_enroll: parseInt( $( '#aca-section-drip-days' ).val() || 0, 10 ),
					unlock_date: $( '#aca-section-drip-date' ).val() || ''
				}
			};
			var req = sid ? api( 'sections/' + sid, 'PUT', payload ) : api( 'courses/' + cid + '/sections', 'POST', payload );
			req.done( function () {
				toast( 'Sección guardada.', 'success' );
				closeModal( 'aura-aca-section-modal' );
				loadCurriculum( cid );
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		$( document ).on( 'click', '.aca-btn-delete-section', function () {
			var sid = $( this ).data( 'section-id' );
			var cid = $( '#aca-builder-course-id' ).val();
			confirmDialog( '¿Eliminar esta sección y todas sus lecciones?', function () {
				api( 'sections/' + sid, 'DELETE' ).done( function () {
					toast( 'Sección eliminada.', 'success' );
					loadCurriculum( cid );
				} ).fail( function ( jqXHR ) {
					toast( extractError( jqXHR ), 'error' );
				} );
			} );
		} );

		// Lecciones / Ítems
		$( '#aca-lesson-type' ).on( 'change', function () {
			var t = $( this ).val();
			$( '#aca-lesson-video-row' ).toggle( t === 'video' || t === 'live_link' || t === 'lesson' );
			$( '#aca-lesson-open-quiz-btn' ).toggle( t === 'quiz' && !! $( '#aca-lesson-id' ).val() );
		} );

		$( document ).on( 'click', '.aca-btn-add-lesson', function () {
			$( '#aura-aca-lesson-form' )[0].reset();
			$( '#aca-lesson-id' ).val( '' );
			$( '#aca-lesson-course-id' ).val( $( this ).data( 'course-id' ) );
			$( '#aca-lesson-section-id' ).val( $( this ).data( 'section-id' ) );
			$( '#aca-lesson-type' ).val( 'lesson' ).trigger( 'change' );
			$( '#aura-aca-lesson-modal-title' ).text( 'Nuevo Ítem de Currículum' );
			openModal( 'aura-aca-lesson-modal' );
		} );

		$( document ).on( 'click', '.aca-btn-edit-lesson', function () {
			var lid = $( this ).data( 'lesson-id' );
			api( 'lessons/' + lid, 'GET' ).done( function ( l ) {
				$( '#aca-lesson-id' ).val( l.id );
				$( '#aca-lesson-course-id' ).val( l.course_id );
				$( '#aca-lesson-section-id' ).val( l.section_id );
				$( '#aca-lesson-type' ).val( l.item_type || 'lesson' );
				$( '#aca-lesson-duration' ).val( Math.round( ( l.duration_sec || 0 ) / 60 ) );
				$( '#aca-lesson-status' ).val( l.status || 'published' );
				$( '#aca-lesson-title' ).val( l.title || '' );
				$( '#aca-lesson-video-provider' ).val( l.video_provider || 'youtube' );
				$( '#aca-lesson-video-url' ).val( l.video_url || '' );
				$( '#aca-lesson-content' ).val( l.content_html || '' );
				var atts = ( l.attachments || [] ).map( function ( a ) { return typeof a === 'string' ? a : ( a.url || '' ); } ).filter( Boolean );
				$( '#aca-lesson-attachments' ).val( atts.join( '\n' ) );
				$( '#aca-lesson-preview' ).prop( 'checked', !! l.is_preview );
				var drip = l.drip_settings || {};
				$( '#aca-lesson-drip-days' ).val( drip.days_after_enroll || '' );
				$( '#aca-lesson-drip-date' ).val( drip.unlock_date || '' );
				$( '#aca-lesson-type' ).trigger( 'change' );
				$( '#aura-aca-lesson-modal-title' ).text( 'Editar Ítem: ' + l.title );
				openModal( 'aura-aca-lesson-modal' );
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		$( '#aura-aca-lesson-form' ).on( 'submit', function ( e ) {
			e.preventDefault();
			var lid = $( '#aca-lesson-id' ).val();
			var sid = $( '#aca-lesson-section-id' ).val();
			var cid = $( '#aca-lesson-course-id' ).val();
			var atts = ( $( '#aca-lesson-attachments' ).val() || '' ).split( /\r?\n/ ).map( function ( s ) { return s.trim(); } ).filter( Boolean );

			var payload = {
				item_type: $( '#aca-lesson-type' ).val(),
				title: $( '#aca-lesson-title' ).val(),
				duration_sec: ( parseInt( $( '#aca-lesson-duration' ).val() || 0, 10 ) ) * 60,
				status: $( '#aca-lesson-status' ).val(),
				video_provider: $( '#aca-lesson-video-provider' ).val(),
				video_url: $( '#aca-lesson-video-url' ).val() || null,
				content_html: $( '#aca-lesson-content' ).val(),
				attachments: atts,
				is_preview: $( '#aca-lesson-preview' ).is( ':checked' ) ? 1 : 0,
				drip_settings: {
					days_after_enroll: parseInt( $( '#aca-lesson-drip-days' ).val() || 0, 10 ),
					unlock_date: $( '#aca-lesson-drip-date' ).val() || ''
				}
			};
			var req = lid ? api( 'lessons/' + lid, 'PUT', payload ) : api( 'sections/' + sid + '/lessons', 'POST', payload );
			req.done( function () {
				toast( 'Ítem guardado correctamente.', 'success' );
				closeModal( 'aura-aca-lesson-modal' );
				loadCurriculum( cid );
				loadCourses();
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		$( document ).on( 'click', '.aca-btn-delete-lesson', function () {
			var lid = $( this ).data( 'lesson-id' );
			var cid = $( '#aca-builder-course-id' ).val();
			confirmDialog( I18N.confirmDelete, function () {
				api( 'lessons/' + lid, 'DELETE' ).done( function () {
					toast( 'Ítem eliminado.', 'success' );
					loadCurriculum( cid );
					loadCourses();
				} ).fail( function ( jqXHR ) {
					toast( extractError( jqXHR ), 'error' );
				} );
			} );
		} );

		// ── Constructor de Quiz ──────────────────────────────────────────────
		function renderQuizQuestionCard( q, idx ) {
			var qTypes = {
				single_choice: 'Selección única',
				multiple_choice: 'Opción múltiple',
				true_false: 'Verdadero / Falso',
				fill_blank: 'Completar espacio',
				matching: 'Emparejar',
				ordering: 'Ordenar',
				short_answer: 'Respuesta corta',
				open_ended: 'Ensayo / Abierta'
			};
			var opts = '';
			Object.keys( qTypes ).forEach( function ( k ) {
				opts += '<option value="' + k + '"' + ( q.question_type === k ? ' selected' : '' ) + '>' + qTypes[ k ] + '</option>';
			} );
			var ansHtml = '';
			( q.answers && q.answers.length ? q.answers : [ { answer_title: '', answer_match: '', is_correct: 1 }, { answer_title: '', answer_match: '', is_correct: 0 } ] ).forEach( function ( a ) {
				ansHtml +=
					'<div class="aura-aca-answer-row">' +
						'<input type="checkbox" class="aca-ans-correct" title="Correcta"' + ( a.is_correct ? ' checked' : '' ) + '>' +
						'<input type="text" class="form-control aca-ans-title" placeholder="Opción / Respuesta" value="' + esc( a.answer_title || '' ) + '">' +
						'<input type="text" class="form-control aca-ans-match" placeholder="Par (si aplica)" value="' + esc( a.answer_match || '' ) + '" style="max-width:170px;">' +
						'<button type="button" class="aura-aca-action-btn aura-aca-action--delete aca-ans-remove"><span class="dashicons dashicons-no"></span></button>' +
					'</div>';
			} );

			return '<div class="aura-aca-question-card" data-question-id="' + ( q.id || 0 ) + '">' +
				'<div class="aura-aca-form-grid aura-aca-form-grid--3">' +
					'<div class="aura-aca-form-field"><label>Pregunta #' + ( idx + 1 ) + '</label><input type="text" class="form-control aca-q-title" required value="' + esc( q.question_title || '' ) + '"></div>' +
					'<div class="aura-aca-form-field"><label>Tipo</label><select class="form-select aca-q-type">' + opts + '</select></div>' +
					'<div class="aura-aca-form-field"><label>Puntos</label><div style="display:flex;gap:6px;"><input type="number" class="form-control aca-q-points" min="0" step="0.5" value="' + esc( q.points || 1 ) + '"><button type="button" class="aura-aca-action-btn aura-aca-action--delete aca-q-remove" data-tooltip="Eliminar pregunta"><span class="dashicons dashicons-trash"></span></button></div></div>' +
				'</div>' +
				'<div class="aca-q-answers-wrap">' + ansHtml + '</div>' +
				'<button type="button" class="btn btn-glass btn-sm aca-ans-add" style="margin-top:6px;">+ Opción</button>' +
			'</div>';
		}

		function openQuizBuilder( lessonId ) {
			api( 'quizzes/lesson/' + lessonId, 'GET' ).done( function ( quiz ) {
				currentQuizData = quiz;
				$( '#aca-quiz-id' ).val( quiz.id );
				$( '#aca-quiz-lesson-id' ).val( quiz.lesson_id );
				$( '#aca-quiz-course-id' ).val( quiz.course_id );
				$( '#aca-quiz-title' ).val( quiz.title || '' );
				$( '#aca-quiz-passing-grade' ).val( quiz.passing_grade || 70 );
				$( '#aca-quiz-time-limit' ).val( quiz.time_limit_min || 0 );
				$( '#aca-quiz-attempts' ).val( quiz.attempts_allowed || 0 );
				$( '#aca-quiz-randomize' ).prop( 'checked', !! quiz.randomize_questions );

				var $cont = $( '#aca-quiz-questions-container' ).empty();
				( quiz.questions || [] ).forEach( function ( q, i ) {
					$cont.append( renderQuizQuestionCard( q, i ) );
				} );
				openModal( 'aura-aca-quiz-modal' );
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		}

		$( document ).on( 'click', '.aca-btn-quiz-builder', function () {
			openQuizBuilder( $( this ).data( 'lesson-id' ) );
		} );
		$( '#aca-lesson-open-quiz-btn' ).on( 'click', function () {
			var lid = $( '#aca-lesson-id' ).val();
			if ( lid ) { openQuizBuilder( lid ); }
		} );

		$( '#aca-quiz-add-question' ).on( 'click', function () {
			var idx = $( '#aca-quiz-questions-container .aura-aca-question-card' ).length;
			$( '#aca-quiz-questions-container' ).append( renderQuizQuestionCard( { id: 0, question_type: 'single_choice', points: 1, answers: [] }, idx ) );
		} );

		$( document ).on( 'click', '.aca-ans-add', function () {
			$( this ).siblings( '.aca-q-answers-wrap' ).append(
				'<div class="aura-aca-answer-row">' +
					'<input type="checkbox" class="aca-ans-correct">' +
					'<input type="text" class="form-control aca-ans-title" placeholder="Opción / Respuesta">' +
					'<input type="text" class="form-control aca-ans-match" placeholder="Par (si aplica)" style="max-width:170px;">' +
					'<button type="button" class="aura-aca-action-btn aura-aca-action--delete aca-ans-remove"><span class="dashicons dashicons-no"></span></button>' +
				'</div>'
			);
		} );

		$( document ).on( 'click', '.aca-ans-remove', function () {
			$( this ).closest( '.aura-aca-answer-row' ).remove();
		} );

		$( document ).on( 'click', '.aca-q-remove', function () {
			var $card = $( this ).closest( '.aura-aca-question-card' );
			var qid = parseInt( $card.data( 'question-id' ), 10 ) || 0;
			if ( qid > 0 ) {
				api( 'questions/' + qid, 'DELETE' ).done( function () {
					$card.remove();
					toast( 'Pregunta eliminada.', 'success' );
				} );
			} else {
				$card.remove();
			}
		} );

		$( '#aura-aca-quiz-form' ).on( 'submit', function ( e ) {
			e.preventDefault();
			var quizId = $( '#aca-quiz-id' ).val();
			var quizPayload = {
				title: $( '#aca-quiz-title' ).val(),
				passing_grade: parseFloat( $( '#aca-quiz-passing-grade' ).val() || 70 ),
				time_limit_min: parseInt( $( '#aca-quiz-time-limit' ).val() || 0, 10 ),
				attempts_allowed: parseInt( $( '#aca-quiz-attempts' ).val() || 0, 10 ),
				randomize_questions: $( '#aca-quiz-randomize' ).is( ':checked' ) ? 1 : 0
			};
			var reqs = [ api( 'quizzes/' + quizId, 'PUT', quizPayload ) ];
			$( '#aca-quiz-questions-container .aura-aca-question-card' ).each( function ( idx ) {
				var $c = $( this );
				var answers = [];
				$c.find( '.aura-aca-answer-row' ).each( function ( aIdx ) {
					var title = $( this ).find( '.aca-ans-title' ).val();
					var match = $( this ).find( '.aca-ans-match' ).val();
					if ( title || match ) {
						answers.push( {
							answer_title: title,
							answer_match: match || null,
							is_correct: $( this ).find( '.aca-ans-correct' ).is( ':checked' ) ? 1 : 0,
							sort_order: aIdx + 1
						} );
					}
				} );
				reqs.push( api( 'quizzes/' + quizId + '/questions', 'POST', {
					id: parseInt( $c.data( 'question-id' ), 10 ) || 0,
					question_type: $c.find( '.aca-q-type' ).val(),
					question_title: $c.find( '.aca-q-title' ).val(),
					points: parseFloat( $c.find( '.aca-q-points' ).val() || 1 ),
					sort_order: idx + 1,
					answers: answers
				} ) );
			} );

			$.when.apply( $, reqs ).done( function () {
				toast( 'Quiz y preguntas guardados correctamente.', 'success' );
				closeModal( 'aura-aca-quiz-modal' );
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		$( '#aura-aca-courses-filter-apply' ).on( 'click', loadCourses );
		$( '#aura-aca-courses-filter-clear' ).on( 'click', function () {
			$( '#aura-aca-courses-search' ).val( '' );
			$( '#aura-aca-courses-status' ).val( '' );
			$( '#aura-aca-courses-access' ).val( '' );
			$( '#aura-aca-courses-area' ).val( '0' );
			loadCourses();
		} );

		loadLinkableResources();
		loadCourses();
	}

	// ════════════════════════════════════════════════════════════════════════
	// 3. ALUMNOS Y MATRÍCULAS
	// ════════════════════════════════════════════════════════════════════════

	function initEnrollments() {
		if ( ! document.getElementById( 'aura-aca-enrollments-page' ) ) { return; }

		var enrollDT = null;
		var ordersDT = null;

		function populateCourseSelects() {
			api( 'courses', 'GET', { per_page: 100 } ).done( function ( res ) {
				var items = res.items || [];
				var $f = $( '#aca-enroll-filter-course' ).empty().append( '<option value="0">Todos los cursos</option>' );
				var $m = $( '#aca-enroll-course-id' ).empty();
				var $c = $( '#aca-csv-course-id' ).empty();
				items.forEach( function ( c ) {
					$f.append( '<option value="' + c.id + '">' + esc( c.title ) + '</option>' );
					$m.append( '<option value="' + c.id + '">' + esc( c.title ) + '</option>' );
					$c.append( '<option value="' + c.id + '">' + esc( c.title ) + '</option>' );
				} );
			} );
		}

		function loadEnrollments() {
			var params = {
				per_page: 100,
				search: $( '#aca-enroll-search' ).val() || '',
				course_id: $( '#aca-enroll-filter-course' ).val() || 0,
				status: $( '#aca-enroll-filter-status' ).val() || ''
			};
			api( 'enrollments', 'GET', params ).done( function ( res ) {
				if ( enrollDT ) { enrollDT.destroy(); enrollDT = null; }
				var $tb = $( '#aura-aca-enrollments-table tbody' ).empty();
				( res.items || [] ).forEach( function ( e ) {
					var pct = Math.min( 100, Math.max( 0, parseFloat( e.progress_pct || 0 ) ) );
					$tb.append(
						'<tr>' +
							'<td><strong>' + esc( e.user_name ) + '</strong><div class="aura-aca-media-sub">' + esc( e.user_email ) + '</div></td>' +
							'<td>' + esc( e.course_title ) + '</td>' +
							'<td><span class="badge badge-indigo">' + esc( e.source ) + '</span></td>' +
							'<td><div class="aura-aca-progress"><div class="aura-aca-progress__track"><div class="aura-aca-progress__fill" style="width:' + pct + '%"></div></div><span class="aura-aca-progress__label">' + pct.toFixed( 0 ) + '%</span></div></td>' +
							'<td>' + badgeStatus( e.status ) + '</td>' +
							'<td>' + esc( e.enrolled_at ) + '</td>' +
							'<td><div class="aura-aca-actions">' +
								( e.status !== 'active' ? '<button type="button" class="aura-aca-action-btn aura-aca-action--approve aca-btn-enr-status" data-id="' + e.id + '" data-status="active" data-tooltip="Activar matrícula"><span class="dashicons dashicons-yes"></span></button>' : '' ) +
								'<button type="button" class="aura-aca-action-btn aura-aca-action--warn aca-btn-enr-reset" data-id="' + e.id + '" data-tooltip="Reiniciar progreso a 0%"><span class="dashicons dashicons-image-rotate"></span></button>' +
								'<button type="button" class="aura-aca-action-btn aura-aca-action--edit aca-btn-enr-cert" data-id="' + e.id + '" data-tooltip="Emitir / Reemitir certificado"><span class="dashicons dashicons-awards"></span></button>' +
								( e.status !== 'cancelled' ? '<button type="button" class="aura-aca-action-btn aura-aca-action--delete aca-btn-enr-status" data-id="' + e.id + '" data-status="cancelled" data-tooltip="Cancelar matrícula"><span class="dashicons dashicons-no"></span></button>' : '' ) +
							'</div></td>' +
						'</tr>'
					);
				} );
				if ( $.fn.DataTable ) {
					enrollDT = $( '#aura-aca-enrollments-table' ).DataTable( { responsive: true, pageLength: 15, order: [], language: DT_LANG } );
				}
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		}

		function loadOrders() {
			var status = $( '#aca-orders-filter-status' ).val() || '';
			api( 'orders', 'GET', { per_page: 100, status: status } ).done( function ( res ) {
				if ( ordersDT ) { ordersDT.destroy(); ordersDT = null; }
				var items = res.items || [];
				var pendingCount = items.filter( function ( o ) { return o.status === 'pending'; } ).length;
				if ( pendingCount > 0 ) {
					$( '#aca-pending-orders-badge' ).text( pendingCount ).show();
				} else if ( status === 'pending' ) {
					$( '#aca-pending-orders-badge' ).hide();
				}
				var $tb = $( '#aura-aca-orders-table tbody' ).empty();
				items.forEach( function ( o ) {
					$tb.append(
						'<tr>' +
							'<td>#' + o.id + '</td>' +
							'<td><strong>' + esc( o.user_name ) + '</strong><div class="aura-aca-media-sub">' + esc( o.user_email ) + '</div></td>' +
							'<td>' + esc( o.course_title ) + '</td>' +
							'<td><strong>' + esc( formatMoney( o.amount, o.currency ) ) + '</strong></td>' +
							'<td>' + esc( o.payment_method ) + ( o.reference ? ' · ' + esc( o.reference ) : '' ) + '</td>' +
							'<td>' + badgeStatus( o.status ) + '</td>' +
							'<td>' + esc( o.created_at ) + '</td>' +
							'<td><div class="aura-aca-actions">' +
								( o.status === 'pending'
									? '<button type="button" class="aura-aca-action-btn aura-aca-action--approve aca-btn-order-pay" data-id="' + o.id + '" data-tooltip="Aprobar pago y activar matrícula"><span class="dashicons dashicons-yes"></span></button>' +
									  '<button type="button" class="aura-aca-action-btn aura-aca-action--delete aca-btn-order-cancel" data-id="' + o.id + '" data-tooltip="Cancelar orden"><span class="dashicons dashicons-no"></span></button>'
									: '—' ) +
							'</div></td>' +
						'</tr>'
					);
				} );
				if ( $.fn.DataTable ) {
					ordersDT = $( '#aura-aca-orders-table' ).DataTable( { responsive: true, pageLength: 15, order: [], language: DT_LANG } );
				}
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		}

		$( '[data-enroll-tab]' ).on( 'click', function () {
			var t = $( this ).data( 'enroll-tab' );
			$( '[data-enroll-tab]' ).removeClass( 'is-active' );
			$( this ).addClass( 'is-active' );
			$( '#aca-panel-enrollments' ).toggle( t === 'enrollments' );
			$( '#aca-panel-orders' ).toggle( t === 'orders' );
			if ( t === 'orders' ) { loadOrders(); } else { loadEnrollments(); }
		} );

		// Buscar usuarios para matrícula manual
		var userTimer = null;
		function searchEnrollUsers( q ) {
			api( 'users-search', 'GET', { search: q || '' } ).done( function ( res ) {
				var $list = $( '#aca-enroll-users-checklist' ).empty();
				( res.items || [] ).forEach( function ( u ) {
					$list.append(
						'<label class="aura-aca-check-item" style="cursor:pointer;">' +
							'<span><input type="checkbox" class="aca-enroll-user-chk" value="' + u.id + '"> <strong>' + esc( u.display_name ) + '</strong></span>' +
							'<small class="aura-aca-field-hint">' + esc( u.user_email ) + '</small>' +
						'</label>'
					);
				} );
			} );
		}

		$( '#aura-aca-btn-new-enroll' ).on( 'click', function ( e ) {
			e.preventDefault();
			searchEnrollUsers( '' );
			openModal( 'aura-aca-enroll-modal' );
		} );

		$( '#aca-enroll-user-search' ).on( 'input', function () {
			var q = $( this ).val();
			clearTimeout( userTimer );
			userTimer = setTimeout( function () { searchEnrollUsers( q ); }, 250 );
		} );

		$( '#aura-aca-enroll-form' ).on( 'submit', function ( e ) {
			e.preventDefault();
			var uids = [];
			$( '.aca-enroll-user-chk:checked' ).each( function () { uids.push( parseInt( $( this ).val(), 10 ) ); } );
			if ( ! uids.length ) {
				toast( 'Selecciona al menos un alumno.', 'warning' );
				return;
			}
			api( 'enrollments', 'POST', {
				course_id: parseInt( $( '#aca-enroll-course-id' ).val(), 10 ),
				user_ids: uids,
				status: $( '#aca-enroll-status' ).val(),
				expires_at: $( '#aca-enroll-expires-at' ).val() ? $( '#aca-enroll-expires-at' ).val() + ' 23:59:59' : null
			} ).done( function ( res ) {
				toast( res.message || 'Matrícula creada.', 'success' );
				closeModal( 'aura-aca-enroll-modal' );
				loadEnrollments();
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		// CSV Modal
		$( '#aura-aca-btn-csv-enroll' ).on( 'click', function ( e ) {
			e.preventDefault();
			$( '#aca-csv-result' ).hide();
			openModal( 'aura-aca-csv-modal' );
		} );

		$( '#aca-csv-file' ).on( 'change', function ( e ) {
			var file = e.target.files && e.target.files[0];
			if ( ! file ) { return; }
			$( '#aca-csv-file-label' ).text( file.name );
			var reader = new FileReader();
			reader.onload = function ( ev ) {
				$( '#aca-csv-paste' ).val( ev.target.result || '' );
			};
			reader.readAsText( file );
		} );

		$( '#aca-csv-download-sample' ).on( 'click', function () {
			var csv = 'email,first_name,last_name\nalumno1@ejemplo.com,Ana,Perez\nalumno2@ejemplo.com,Luis,Gomez\n';
			var blob = new Blob( [ '\uFEFF' + csv ], { type: 'text/csv;charset=utf-8;' } );
			var url  = URL.createObjectURL( blob );
			var a    = document.createElement( 'a' );
			a.href = url;
			a.download = 'plantilla-matriculas-academia.csv';
			a.click();
			URL.revokeObjectURL( url );
		} );

		$( '#aura-aca-csv-form' ).on( 'submit', function ( e ) {
			e.preventDefault();
			var csvText = $( '#aca-csv-paste' ).val() || '';
			if ( ! csvText.trim() ) {
				toast( 'Adjunta o pega el contenido CSV.', 'warning' );
				return;
			}
			api( 'enrollments/csv', 'POST', {
				course_id: parseInt( $( '#aca-csv-course-id' ).val(), 10 ),
				csv_content: csvText,
				create_users: true,
				status: 'active'
			} ).done( function ( res ) {
				var summary = 'Procesado: ' + ( res.enrolled || 0 ) + ' matriculados, ' + ( res.created_users || 0 ) + ' usuarios creados, ' + ( res.skipped || 0 ) + ' omitidos.';
				$( '#aca-csv-result' ).text( summary ).show();
				toast( summary, 'success' );
				loadEnrollments();
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		// Acciones de fila Matrículas & Órdenes
		$( document ).on( 'click', '.aca-btn-enr-status', function () {
			var id = $( this ).data( 'id' );
			var st = $( this ).data( 'status' );
			api( 'enrollments/' + id + '/status', 'POST', { status: st } ).done( function ( res ) {
				toast( res.message || 'Estado actualizado.', 'success' );
				loadEnrollments();
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		$( document ).on( 'click', '.aca-btn-enr-reset', function () {
			var id = $( this ).data( 'id' );
			confirmDialog( I18N.confirmReset, function () {
				api( 'enrollments/' + id + '/reset-progress', 'POST' ).done( function ( res ) {
					toast( res.message || 'Progreso reiniciado.', 'success' );
					loadEnrollments();
				} ).fail( function ( jqXHR ) {
					toast( extractError( jqXHR ), 'error' );
				} );
			} );
		} );

		$( document ).on( 'click', '.aca-btn-enr-cert', function () {
			var id = $( this ).data( 'id' );
			api( 'enrollments/' + id + '/issue-certificate', 'POST' ).done( function ( res ) {
				toast( res.message || 'Certificado emitido.', 'success' );
				loadEnrollments();
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		$( document ).on( 'click', '.aca-btn-order-pay', function () {
			var id = $( this ).data( 'id' );
			confirmDialog( I18N.confirmPay, function () {
				api( 'orders/' + id + '/pay', 'POST' ).done( function ( res ) {
					toast( res.message || 'Orden pagada.', 'success' );
					loadOrders();
				} ).fail( function ( jqXHR ) {
					toast( extractError( jqXHR ), 'error' );
				} );
			} );
		} );

		$( document ).on( 'click', '.aca-btn-order-cancel', function () {
			var id = $( this ).data( 'id' );
			confirmDialog( '¿Cancelar esta orden offline?', function () {
				api( 'orders/' + id + '/cancel', 'POST', {} ).done( function ( res ) {
					toast( res.message || 'Orden cancelada.', 'success' );
					loadOrders();
				} ).fail( function ( jqXHR ) {
					toast( extractError( jqXHR ), 'error' );
				} );
			} );
		} );

		$( '#aca-enroll-filter-apply' ).on( 'click', loadEnrollments );
		$( '#aca-enroll-filter-clear' ).on( 'click', function () {
			$( '#aca-enroll-search' ).val( '' );
			$( '#aca-enroll-filter-course' ).val( '0' );
			$( '#aca-enroll-filter-status' ).val( '' );
			loadEnrollments();
		} );
		$( '#aca-orders-filter-apply' ).on( 'click', loadOrders );

		populateCourseSelects();
		loadEnrollments();
	}

	// ════════════════════════════════════════════════════════════════════════
	// 4. INSTRUCTORES
	// ════════════════════════════════════════════════════════════════════════

	function initInstructors() {
		if ( ! document.getElementById( 'aura-aca-instructors-page' ) ) { return; }

		var instDT = null;

		function loadInstructors() {
			api( 'instructors', 'GET', {
				search: $( '#aca-inst-search' ).val() || '',
				status: $( '#aca-inst-filter-status' ).val() || ''
			} ).done( function ( res ) {
				if ( instDT ) { instDT.destroy(); instDT = null; }
				var $tb = $( '#aura-aca-instructors-table tbody' ).empty();
				( res.items || [] ).forEach( function ( inst ) {
					$tb.append(
						'<tr>' +
							'<td><div class="aura-aca-media-cell"><div class="aura-aca-thumb" style="width:38px;height:38px;border-radius:50%;"><img src="' + esc( inst.avatar_url ) + '" alt=""></div><div><div class="aura-aca-media-title">' + esc( inst.display_name ) + '</div><div class="aura-aca-media-sub">' + esc( inst.user_email ) + '</div></div></div></td>' +
							'<td>@' + esc( inst.user_login ) + '</td>' +
							'<td><span class="badge badge-indigo">' + ( inst.courses_count || 0 ) + ' cursos · ' + ( inst.students_count || 0 ) + ' alumnos</span></td>' +
							'<td><strong>' + parseFloat( inst.commission_pct || 0 ).toFixed( 1 ) + '%</strong></td>' +
							'<td>' + badgeStatus( inst.status ) + '</td>' +
							'<td><div class="aura-aca-actions">' +
								'<button type="button" class="aura-aca-action-btn aura-aca-action--edit aca-btn-edit-inst" data-inst=\'' + esc( JSON.stringify( inst ) ) + '\' data-tooltip="Editar estado y comisión"><span class="dashicons dashicons-edit"></span></button>' +
								( inst.status !== 'approved' ? '<button type="button" class="aura-aca-action-btn aura-aca-action--approve aca-btn-inst-quick" data-uid="' + inst.user_id + '" data-status="approved" data-tooltip="Aprobar instructor"><span class="dashicons dashicons-yes"></span></button>' : '' ) +
								( inst.status !== 'suspended' ? '<button type="button" class="aura-aca-action-btn aura-aca-action--delete aca-btn-inst-quick" data-uid="' + inst.user_id + '" data-status="suspended" data-tooltip="Suspender instructor"><span class="dashicons dashicons-dismiss"></span></button>' : '' ) +
							'</div></td>' +
						'</tr>'
					);
				} );
				if ( $.fn.DataTable ) {
					instDT = $( '#aura-aca-instructors-table' ).DataTable( { responsive: true, pageLength: 15, order: [], language: DT_LANG } );
				}
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		}

		function loadInstUsers( search, preselect ) {
			api( 'users-search', 'GET', { search: search || '' } ).done( function ( res ) {
				var $sel = $( '#aca-inst-user-id' ).empty();
				( res.items || [] ).forEach( function ( u ) {
					$sel.append( '<option value="' + u.id + '">' + esc( u.display_name ) + ' (' + esc( u.user_email ) + ')</option>' );
				} );
				if ( preselect ) {
					if ( ! $sel.find( 'option[value="' + preselect + '"]' ).length ) {
						$sel.append( '<option value="' + preselect + '">Usuario #' + preselect + '</option>' );
					}
					$sel.val( preselect );
				}
			} );
		}

		$( '#aura-aca-btn-new-instructor' ).on( 'click', function ( e ) {
			e.preventDefault();
			$( '#aca-inst-user-search' ).val( '' );
			$( '#aca-inst-status' ).val( 'approved' );
			$( '#aca-inst-commission-pct' ).val( '70' );
			loadInstUsers( '' );
			openModal( 'aura-aca-instructor-modal' );
		} );

		var instUserTmr = null;
		$( '#aca-inst-user-search' ).on( 'input', function () {
			var q = $( this ).val();
			clearTimeout( instUserTmr );
			instUserTmr = setTimeout( function () { loadInstUsers( q ); }, 250 );
		} );

		$( document ).on( 'click', '.aca-btn-edit-inst', function () {
			var inst = $( this ).data( 'inst' );
			$( '#aca-inst-status' ).val( inst.status || 'approved' );
			$( '#aca-inst-commission-pct' ).val( inst.commission_pct || 0 );
			loadInstUsers( inst.user_email || '', inst.user_id );
			openModal( 'aura-aca-instructor-modal' );
		} );

		$( '#aura-aca-instructor-form' ).on( 'submit', function ( e ) {
			e.preventDefault();
			var uid = $( '#aca-inst-user-id' ).val();
			api( 'instructors/' + uid + '/status', 'POST', {
				status: $( '#aca-inst-status' ).val(),
				commission_pct: $( '#aca-inst-commission-pct' ).val()
			} ).done( function ( res ) {
				toast( res.message || 'Instructor actualizado.', 'success' );
				closeModal( 'aura-aca-instructor-modal' );
				loadInstructors();
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		$( document ).on( 'click', '.aca-btn-inst-quick', function () {
			var uid = $( this ).data( 'uid' );
			var st  = $( this ).data( 'status' );
			api( 'instructors/' + uid + '/status', 'POST', { status: st } ).done( function ( res ) {
				toast( res.message || 'Estado actualizado.', 'success' );
				loadInstructors();
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		$( '#aca-inst-filter-apply' ).on( 'click', loadInstructors );
		$( '#aca-inst-filter-clear' ).on( 'click', function () {
			$( '#aca-inst-search' ).val( '' );
			$( '#aca-inst-filter-status' ).val( '' );
			loadInstructors();
		} );

		loadInstructors();
	}

	// ════════════════════════════════════════════════════════════════════════
	// 5. Q&A Y RESEÑAS
	// ════════════════════════════════════════════════════════════════════════

	function initReviewsQna() {
		if ( ! document.getElementById( 'aura-aca-reviews-qna-page' ) ) { return; }

		var qnaDT = null;
		var revDT = null;

		api( 'courses', 'GET', { per_page: 100 } ).done( function ( res ) {
			var items = res.items || [];
			[ '#aca-qna-filter-course', '#aca-rev-filter-course' ].forEach( function ( sel ) {
				var $s = $( sel ).empty().append( '<option value="0">Todos los cursos</option>' );
				items.forEach( function ( c ) { $s.append( '<option value="' + c.id + '">' + esc( c.title ) + '</option>' ); } );
			} );
		} );

		function loadQna() {
			var params = {
				per_page: 100,
				course_id: $( '#aca-qna-filter-course' ).val() || 0,
				is_resolved: $( '#aca-qna-filter-resolved' ).val()
			};
			api( 'qna', 'GET', params ).done( function ( res ) {
				if ( qnaDT ) { qnaDT.destroy(); qnaDT = null; }
				var $tb = $( '#aura-aca-qna-table tbody' ).empty();
				( res.items || [] ).forEach( function ( q ) {
					var badge = q.is_resolved
						? '<span class="badge badge-emerald">Resuelta</span>'
						: '<span class="badge badge-amber">Sin resolver</span>';
					$tb.append(
						'<tr>' +
							'<td><strong>' + esc( q.user_name || 'Alumno' ) + '</strong></td>' +
							'<td>' + esc( q.course_title ) + ( q.lesson_title ? '<div class="aura-aca-media-sub">' + esc( q.lesson_title ) + '</div>' : '' ) + '</td>' +
							'<td>' + esc( String( q.message || '' ).slice( 0, 110 ) ) + '</td>' +
							'<td><span class="badge badge-indigo">' + ( ( q.replies || [] ).length ) + '</span></td>' +
							'<td>' + badge + '</td>' +
							'<td>' + esc( q.created_at ) + '</td>' +
							'<td><div class="aura-aca-actions">' +
								'<button type="button" class="aura-aca-action-btn aura-aca-action--edit aca-btn-qna-reply" data-qna=\'' + esc( JSON.stringify( q ) ) + '\' data-tooltip="Ver y responder"><span class="dashicons dashicons-format-chat"></span></button>' +
								'<button type="button" class="aura-aca-action-btn aura-aca-action--approve aca-btn-qna-resolve" data-id="' + q.id + '" data-resolved="' + ( q.is_resolved ? 0 : 1 ) + '" data-tooltip="' + ( q.is_resolved ? 'Reabrir' : 'Marcar resuelta' ) + '"><span class="dashicons dashicons-yes"></span></button>' +
								'<button type="button" class="aura-aca-action-btn aura-aca-action--delete aca-btn-qna-delete" data-id="' + q.id + '" data-tooltip="Eliminar"><span class="dashicons dashicons-trash"></span></button>' +
							'</div></td>' +
						'</tr>'
					);
				} );
				if ( $.fn.DataTable ) {
					qnaDT = $( '#aura-aca-qna-table' ).DataTable( { responsive: true, pageLength: 15, order: [], language: DT_LANG } );
				}
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		}

		function loadReviews() {
			var params = {
				per_page: 100,
				course_id: $( '#aca-rev-filter-course' ).val() || 0,
				status: $( '#aca-rev-filter-status' ).val() || ''
			};
			api( 'reviews', 'GET', params ).done( function ( res ) {
				if ( revDT ) { revDT.destroy(); revDT = null; }
				var $tb = $( '#aura-aca-reviews-table tbody' ).empty();
				( res.items || [] ).forEach( function ( r ) {
					var stars = '★'.repeat( r.rating || 5 ) + '☆'.repeat( Math.max( 0, 5 - ( r.rating || 5 ) ) );
					$tb.append(
						'<tr>' +
							'<td><strong>' + esc( r.user_name || 'Alumno' ) + '</strong></td>' +
							'<td>' + esc( r.course_title ) + '</td>' +
							'<td><span class="aura-aca-stars">' + stars + '</span></td>' +
							'<td>' + esc( r.comment || '—' ) + '</td>' +
							'<td>' + badgeStatus( r.status ) + '</td>' +
							'<td>' + esc( r.created_at ) + '</td>' +
							'<td><div class="aura-aca-actions">' +
								( r.status !== 'approved' ? '<button type="button" class="aura-aca-action-btn aura-aca-action--approve aca-btn-rev-mod" data-id="' + r.id + '" data-status="approved" data-tooltip="Aprobar"><span class="dashicons dashicons-yes"></span></button>' : '' ) +
								( r.status !== 'rejected' ? '<button type="button" class="aura-aca-action-btn aura-aca-action--warn aca-btn-rev-mod" data-id="' + r.id + '" data-status="rejected" data-tooltip="Rechazar"><span class="dashicons dashicons-no"></span></button>' : '' ) +
								'<button type="button" class="aura-aca-action-btn aura-aca-action--delete aca-btn-rev-del" data-id="' + r.id + '" data-tooltip="Eliminar"><span class="dashicons dashicons-trash"></span></button>' +
							'</div></td>' +
						'</tr>'
					);
				} );
				if ( $.fn.DataTable ) {
					revDT = $( '#aura-aca-reviews-table' ).DataTable( { responsive: true, pageLength: 15, order: [], language: DT_LANG } );
				}
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		}

		$( '[data-qna-tab]' ).on( 'click', function () {
			var t = $( this ).data( 'qna-tab' );
			$( '[data-qna-tab]' ).removeClass( 'is-active' );
			$( this ).addClass( 'is-active' );
			$( '#aca-panel-qna' ).toggle( t === 'qna' );
			$( '#aca-panel-reviews' ).toggle( t === 'reviews' );
			if ( t === 'reviews' ) { loadReviews(); } else { loadQna(); }
		} );

		$( document ).on( 'click', '.aca-btn-qna-reply', function () {
			var q = $( this ).data( 'qna' );
			$( '#aca-qna-parent-id' ).val( q.id );
			$( '#aca-qna-course-id' ).val( q.course_id );
			$( '#aca-qna-lesson-id' ).val( q.lesson_id || '' );
			$( '#aca-qna-original-meta' ).text( ( q.user_name || 'Alumno' ) + ' · ' + q.course_title + ' · ' + q.created_at );
			$( '#aca-qna-original-message' ).text( q.message || '' );
			$( '#aca-qna-reply-message' ).val( '' );

			var $thread = $( '#aca-qna-thread-list' ).empty();
			( q.replies || [] ).forEach( function ( rep ) {
				$thread.append(
					'<div class="aura-aca-check-item" style="margin-bottom:6px;flex-direction:column;align-items:flex-start;">' +
						'<small><strong>' + esc( rep.user_name || 'Docente' ) + '</strong> · ' + esc( rep.created_at ) + '</small>' +
						'<div>' + esc( rep.message ) + '</div>' +
					'</div>'
				);
			} );
			openModal( 'aura-aca-qna-reply-modal' );
		} );

		$( '#aura-aca-qna-reply-form' ).on( 'submit', function ( e ) {
			e.preventDefault();
			var parentId = parseInt( $( '#aca-qna-parent-id' ).val(), 10 );
			api( 'qna', 'POST', {
				course_id: parseInt( $( '#aca-qna-course-id' ).val(), 10 ),
				lesson_id: $( '#aca-qna-lesson-id' ).val() || null,
				parent_id: parentId,
				message: $( '#aca-qna-reply-message' ).val()
			} ).done( function () {
				if ( $( '#aca-qna-mark-resolved' ).is( ':checked' ) ) {
					api( 'qna/' + parentId + '/resolve', 'POST', { is_resolved: 1 } );
				}
				toast( 'Respuesta publicada.', 'success' );
				closeModal( 'aura-aca-qna-reply-modal' );
				loadQna();
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} );
		} );

		$( document ).on( 'click', '.aca-btn-qna-resolve', function () {
			var id = $( this ).data( 'id' );
			var resolved = $( this ).data( 'resolved' );
			api( 'qna/' + id + '/resolve', 'POST', { is_resolved: resolved } ).done( function () {
				toast( 'Estado de consulta actualizado.', 'success' );
				loadQna();
			} );
		} );

		$( document ).on( 'click', '.aca-btn-qna-delete', function () {
			var id = $( this ).data( 'id' );
			confirmDialog( I18N.confirmDelete, function () {
				api( 'qna/' + id, 'DELETE' ).done( function () {
					toast( 'Consulta eliminada.', 'success' );
					loadQna();
				} );
			} );
		} );

		$( document ).on( 'click', '.aca-btn-rev-mod', function () {
			var id = $( this ).data( 'id' );
			var st = $( this ).data( 'status' );
			api( 'reviews/' + id + '/moderate', 'POST', { status: st } ).done( function () {
				toast( 'Reseña moderada.', 'success' );
				loadReviews();
			} );
		} );

		$( document ).on( 'click', '.aca-btn-rev-del', function () {
			var id = $( this ).data( 'id' );
			confirmDialog( I18N.confirmDelete, function () {
				api( 'reviews/' + id, 'DELETE' ).done( function () {
					toast( 'Reseña eliminada.', 'success' );
					loadReviews();
				} );
			} );
		} );

		$( '#aca-qna-filter-apply' ).on( 'click', loadQna );
		$( '#aca-rev-filter-apply' ).on( 'click', loadReviews );

		loadQna();
	}

	// ════════════════════════════════════════════════════════════════════════
	// 6. REPORTES
	// ════════════════════════════════════════════════════════════════════════

	function initReports() {
		if ( ! document.getElementById( 'aura-aca-reports-page' ) ) { return; }

		var currentType = 'courses';
		var repDT = null;

		function getFilters() {
			return {
				type: currentType,
				period: $( '#aca-rep-period' ).val() || '30d',
				date_from: $( '#aca-rep-date-from' ).val() || '',
				date_to: $( '#aca-rep-date-to' ).val() || '',
				course_id: $( '#aca-rep-course' ).val() || 0,
				area_id: $( '#aca-rep-area' ).val() || 0
			};
		}

		$( '.aura-aca-rep-type-btn' ).on( 'click', function () {
			$( '.aura-aca-rep-type-btn' ).removeClass( 'is-active' );
			$( this ).addClass( 'is-active' );
			currentType = $( this ).data( 'type' ) || 'courses';
		} );

		$( '#aca-rep-period' ).on( 'change', function () {
			$( '.aca-rep-custom-date' ).toggle( $( this ).val() === 'custom' );
		} );

		function loadPreview() {
			$( '#aca-rep-spinner' ).addClass( 'is-active' );
			api( 'reports', 'GET', getFilters() ).done( function ( res ) {
				var headers = res.headers || [];
				var rows    = res.rows || [];
				var totals  = res.totals || {};

				var $tot = $( '#aca-rep-totals' ).empty();
				Object.keys( totals ).forEach( function ( k ) {
					$tot.append(
						'<div class="aura-glass-card aura-aca-rep-total-chip">' +
							'<span>' + esc( k.replace( /_/g, ' ' ).toUpperCase() ) + '</span>' +
							'<strong>' + esc( totals[ k ] ) + '</strong>' +
						'</div>'
					);
				} );
				$tot.toggle( Object.keys( totals ).length > 0 );

				if ( repDT ) { repDT.destroy(); repDT = null; }
				var $th = $( '#aca-rep-thead' ).empty();
				var $tb = $( '#aca-rep-tbody' ).empty();
				headers.forEach( function ( h ) { $th.append( '<th>' + esc( h ) + '</th>' ); } );

				rows.forEach( function ( row ) {
					var vals = Array.isArray( row ) ? row : Object.values( row );
					var tds = vals.map( function ( v ) { return '<td>' + esc( v ) + '</td>'; } ).join( '' );
					$tb.append( '<tr>' + tds + '</tr>' );
				} );

				$( '#aca-rep-row-count' ).text( rows.length + ' registros' );
				$( '#aca-rep-preview-card' ).show();
				$( '#aca-rep-empty' ).toggle( rows.length === 0 );
				$( '#aca-rep-csv-btn, #aca-rep-pdf-btn' ).prop( 'disabled', rows.length === 0 );

				if ( rows.length > 0 && $.fn.DataTable ) {
					repDT = $( '#aura-aca-reports-table' ).DataTable( { responsive: true, pageLength: 25, order: [], language: DT_LANG } );
				}
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} ).always( function () {
				$( '#aca-rep-spinner' ).removeClass( 'is-active' );
			} );
		}

		function downloadReport( endpoint, fallbackName ) {
			$( '#aca-rep-spinner' ).addClass( 'is-active' );
			fetch( API_BASE + endpoint, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': NONCE
				},
				body: JSON.stringify( getFilters() )
			} ).then( function ( resp ) {
				if ( ! resp.ok ) { throw new Error( 'Error al generar archivo.' ); }
				return resp.blob();
			} ).then( function ( blob ) {
				var url = URL.createObjectURL( blob );
				var a = document.createElement( 'a' );
				a.href = url;
				a.download = fallbackName;
				document.body.appendChild( a );
				a.click();
				a.remove();
				URL.revokeObjectURL( url );
			} ).catch( function ( err ) {
				toast( err.message || I18N.errorGeneric, 'error' );
			} ).finally( function () {
				$( '#aca-rep-spinner' ).removeClass( 'is-active' );
			} );
		}

		$( '#aca-rep-preview-btn' ).on( 'click', loadPreview );
		$( '#aca-rep-csv-btn' ).on( 'click', function () {
			downloadReport( 'reports/export-csv', 'academia-' + currentType + '.csv' );
		} );
		$( '#aca-rep-pdf-btn' ).on( 'click', function () {
			downloadReport( 'reports/export-pdf', 'academia-' + currentType + '.pdf' );
		} );
	}

	// ════════════════════════════════════════════════════════════════════════
	// 7. CONFIGURACIÓN Y RESPALDOS
	// ════════════════════════════════════════════════════════════════════════

	function initSettings() {
		if ( ! document.getElementById( 'aura-aca-settings-page' ) ) { return; }

		$( '.aura-aca-settings-tab' ).on( 'click', function () {
			var tab = $( this ).data( 'aca-stab' );
			$( '.aura-aca-settings-tab' ).removeClass( 'is-active' ).attr( 'aria-selected', 'false' );
			$( this ).addClass( 'is-active' ).attr( 'aria-selected', 'true' );
			$( '.aura-aca-settings-panel' ).hide();
			$( '#' + tab ).show();
			$( '#aura-aca-settings-save-bar' ).toggle( tab !== 'tab-backup' );
		} );

		// Cargar categorías financieras
		function loadFinCats( type, selector ) {
			var $sel = $( selector );
			var selected = String( $sel.data( 'selected' ) || '0' );
			api( 'settings/financial-categories', 'GET', { type: type } ).done( function ( cats ) {
				( cats || [] ).forEach( function ( c ) {
					$sel.append( '<option value="' + c.id + '">' + esc( c.name ) + '</option>' );
				} );
				$sel.val( selected );
			} );
		}
		loadFinCats( 'income', '#aca_fin_income_cat' );
		loadFinCats( 'expense', '#aca_fin_expense_cat' );

		$( '#aca_stripe_mode' ).on( 'change', function () {
			var mode = $( this ).val() === 'live' ? 'live' : 'test';
			$( '#aca-stripe-box-test' ).toggle( mode === 'test' );
			$( '#aca-stripe-box-live' ).toggle( mode === 'live' );
		} );

		$( '#aca_copy_stripe_webhook_btn' ).on( 'click', function () {
			var input = document.getElementById( 'aca_stripe_webhook_url' );
			if ( ! input ) { return; }
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( input.value ).then( function () {
					toast( 'URL de Webhook copiada al portapapeles.', 'success' );
				} );
			} else {
				input.select();
				document.execCommand( 'copy' );
				toast( 'URL de Webhook copiada.', 'success' );
			}
		} );

		$( '#aca_stripe_test_btn' ).on( 'click', function () {
			var $btn = $( this ).prop( 'disabled', true );
			api( 'settings/gateways/stripe/test', 'POST', {} ).done( function ( res ) {
				toast( res.message || 'Conexión exitosa con Stripe.', 'success' );
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} ).always( function () {
				$btn.prop( 'disabled', false );
			} );
		} );

		$( '#aura-aca-settings-form' ).on( 'submit', function ( e ) {
			e.preventDefault();
			var payload = {
				aura_academy_module_name: $( '#aca_module_name' ).val(),
				aura_academy_default_currency: $( '#aca_default_currency' ).val(),
				aura_academy_instructor_commission_pct: parseFloat( $( '#aca_commission_pct' ).val() || 0 ),
				aura_academy_enable_qna: $( '#aca_enable_qna' ).is( ':checked' ),
				aura_academy_enable_reviews: $( '#aca_enable_reviews' ).is( ':checked' ),
				aura_academy_auto_approve_reviews: $( '#aca_auto_approve_reviews' ).is( ':checked' ),
				aura_academy_audit_retention_days: parseInt( $( '#aca_audit_days' ).val() || 365, 10 ),
				aura_academy_default_certificate_template_id: parseInt( $( '#aca_default_cert_tpl' ).val() || 0, 10 ),
				aura_academy_auto_issue_certificate: $( '#aca_auto_issue_cert' ).is( ':checked' ),
				aura_academy_fin_integration_enabled: $( '#aca_fin_enabled' ).is( ':checked' ),
				aura_academy_fin_income_category_id: parseInt( $( '#aca_fin_income_cat' ).val() || 0, 10 ),
				aura_academy_fin_expense_category_id: parseInt( $( '#aca_fin_expense_cat' ).val() || 0, 10 ),
				aura_academy_gateways_allow_offline: $( '#aca_gateways_allow_offline' ).is( ':checked' ),
				aura_academy_stripe_enabled: $( '#aca_stripe_enabled' ).is( ':checked' ),
				aura_academy_stripe_mode: $( '#aca_stripe_mode' ).val() || 'test',
				aura_academy_stripe_test_publishable_key: $( '#aca_stripe_test_pk' ).val(),
				aura_academy_stripe_test_secret_key: $( '#aca_stripe_test_sk' ).val(),
				aura_academy_stripe_test_webhook_secret: $( '#aca_stripe_test_wh' ).val(),
				aura_academy_stripe_live_publishable_key: $( '#aca_stripe_live_pk' ).val(),
				aura_academy_stripe_live_secret_key: $( '#aca_stripe_live_sk' ).val(),
				aura_academy_stripe_live_webhook_secret: $( '#aca_stripe_live_wh' ).val(),
				aura_academy_use_google_drive: $( '#aca_use_gdrive' ).is( ':checked' ),
				aura_academy_drive_folder_name: $( '#aca_gdrive_folder' ).val(),
				aura_academy_max_upload_mb: parseInt( $( '#aca_max_upload_mb' ).val() || 10, 10 )
			};

			$( '#aura-aca-settings-spinner' ).addClass( 'is-active' );
			api( 'settings', 'POST', payload ).done( function ( res ) {
				toast( res.message || I18N.saveOk, 'success' );
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} ).always( function () {
				$( '#aura-aca-settings-spinner' ).removeClass( 'is-active' );
			} );
		} );

		$( '#aura-aca-tutor-import-btn' ).on( 'click', function () {
			var input = document.getElementById( 'aca_tutor_import_file' );
			if ( ! input || ! input.files || ! input.files.length ) {
				toast( 'Selecciona un archivo .ZIP o .JSON de Tutor LMS.', 'warning' );
				return;
			}
			var fd = new FormData();
			fd.append( 'file', input.files[0] );
			fd.append( 'on_conflict', $( '#aca_tutor_conflict' ).val() || 'update' );
			fd.append( 'download_media', $( '#aca_tutor_download_media' ).is( ':checked' ) ? '1' : '0' );
			fd.append( 'import_enrollments', $( '#aca_tutor_import_enrollments' ).is( ':checked' ) ? '1' : '0' );

			var $btn = $( this ).prop( 'disabled', true );
			$( '#aura-aca-tutor-import-spinner' ).addClass( 'is-active' );
			$( '#aura-aca-tutor-import-result' ).hide().empty();

			$.ajax( {
				url: API_BASE + 'import-tutor',
				method: 'POST',
				headers: { 'X-WP-Nonce': NONCE },
				data: fd,
				processData: false,
				contentType: false
			} ).done( function ( res ) {
				toast( res.message || 'Migración completada.', 'success' );
				$( '#aura-aca-tutor-import-result' ).text( res.message || 'Migración completada.' ).show();
				input.value = '';
			} ).fail( function ( jqXHR ) {
				toast( extractError( jqXHR ), 'error' );
			} ).always( function () {
				$btn.prop( 'disabled', false );
				$( '#aura-aca-tutor-import-spinner' ).removeClass( 'is-active' );
			} );
		} );
	}

	// ── Arranque según pantalla ──────────────────────────────────────────────
	$( function () {
		if ( PAGE === 'aura-academy' ) { initDashboard(); }
		if ( PAGE === 'aura-academy-courses' ) { initCourses(); }
		if ( PAGE === 'aura-academy-enrollments' ) { initEnrollments(); }
		if ( PAGE === 'aura-academy-instructors' ) { initInstructors(); }
		if ( PAGE === 'aura-academy-reviews-qna' ) { initReviewsQna(); }
		if ( PAGE === 'aura-academy-reports' ) { initReports(); }
		if ( PAGE === 'aura-academy-settings' ) { initSettings(); }
	} );

}( jQuery ) );
