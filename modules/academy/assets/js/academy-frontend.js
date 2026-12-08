/**
 * Aura Business Suite — Academia LMS: Frontend (catálogo, matrícula, reseñas, portal LMS)
 * Define el espacio de nombres compartido window.AuraAcademy (API REST, toasts, helpers).
 *
 * @package AuraBusinessSuite
 * @subpackage Academy
 */
(function ($) {
    'use strict';

    var cfg = window.auraAcademyFrontend || {};
    var S = cfg.strings || {};

    // ─────────────────────────────────────────────────────────────
    // HELPERS COMPARTIDOS
    // ─────────────────────────────────────────────────────────────

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function toast(message, type) {
        var box = document.getElementById('aura-ac-toast-container');
        if (!box) {
            box = document.createElement('div');
            box.id = 'aura-ac-toast-container';
            box.className = 'aura-ac-toast-container';
            box.setAttribute('aria-live', 'polite');
            document.body.appendChild(box);
        }
        var el = document.createElement('div');
        el.className = 'aura-ac-toast aura-ac-toast--' + (type || 'info');
        el.textContent = message;
        box.appendChild(el);
        setTimeout(function () {
            el.style.opacity = '0';
            el.style.transition = 'opacity .3s ease';
            setTimeout(function () { if (el.parentNode) { el.parentNode.removeChild(el); } }, 320);
        }, 4200);
    }

    function buildUrl(path, params) {
        var url = String(cfg.restUrl || '').replace(/\/$/, '') + path;
        if (params) {
            var qs = [];
            Object.keys(params).forEach(function (k) {
                var v = params[k];
                if (v !== undefined && v !== null && v !== '') {
                    qs.push(encodeURIComponent(k) + '=' + encodeURIComponent(v));
                }
            });
            if (qs.length) {
                url += (url.indexOf('?') === -1 ? '?' : '&') + qs.join('&');
            }
        }
        return url;
    }

    /**
     * Llamada REST autenticada con nonce. Devuelve una promesa que resuelve con JSON
     * y rechaza con {status, message, data}.
     */
    function api(method, path, opts) {
        opts = opts || {};
        var headers = { 'X-WP-Nonce': cfg.nonce || '' };
        var init = { method: method, headers: headers, credentials: 'same-origin' };
        var url = buildUrl(path, method === 'GET' ? opts.params : null);

        if (opts.formData) {
            init.body = opts.formData;
        } else if (opts.body) {
            headers['Content-Type'] = 'application/json';
            init.body = JSON.stringify(opts.body);
        }

        return fetch(url, init).then(function (res) {
            return res.text().then(function (text) {
                var data = null;
                try { data = text ? JSON.parse(text) : null; } catch (e) { data = null; }
                if (!res.ok) {
                    var err = new Error((data && data.message) || S.error || 'Error');
                    err.status = res.status;
                    err.data = data;
                    throw err;
                }
                return data;
            });
        });
    }

    function setBusy($btn, busy, label) {
        if (!$btn || !$btn.length) { return; }
        if (busy) {
            $btn.data('ac-label', $btn.html()).prop('disabled', true);
            if (label) { $btn.text(label); }
        } else {
            $btn.prop('disabled', false);
            if ($btn.data('ac-label')) { $btn.html($btn.data('ac-label')); }
        }
    }

    function formatPrice(amount, currency) {
        amount = parseFloat(amount) || 0;
        if (amount <= 0) { return S.free || 'Gratis'; }
        return '$' + amount.toFixed(2) + ' ' + String(currency || 'USD').toUpperCase();
    }

    function openModal(id) { $('#' + id).addClass('is-open'); }
    function closeModal(id) { $('#' + id).removeClass('is-open'); }

    function parseJsonSafe(str) {
        try { return JSON.parse(str); } catch (e) { return null; }
    }

    window.AuraAcademy = {
        cfg: cfg,
        strings: S,
        esc: esc,
        toast: toast,
        api: api,
        setBusy: setBusy,
        formatPrice: formatPrice,
        openModal: openModal,
        closeModal: closeModal,
        parseJsonSafe: parseJsonSafe
    };

    // ─────────────────────────────────────────────────────────────
    // CATÁLOGO
    // ─────────────────────────────────────────────────────────────

    var Catalog = {
        state: { page: 1 },
        timer: null,

        init: function () {
            var $root = $('#aura-academy-catalog');
            if (!$root.length) { return; }
            this.$root = $root;
            this.perPage = parseInt($root.data('per-page'), 10) || 12;
            this.state.page = parseInt($('#aura-ac-catalog-pagination').data('page'), 10) || 1;

            var self = this;
            $('#aura-ac-filter-search').on('input', function () {
                clearTimeout(self.timer);
                self.timer = setTimeout(function () { self.state.page = 1; self.load(); }, 350);
            });
            $('#aura-ac-filter-category, #aura-ac-filter-area, #aura-ac-filter-level, #aura-ac-filter-access').on('change', function () {
                self.state.page = 1;
                self.load();
            });
            $('#aura-ac-filter-reset').on('click', function () {
                $('#aura-ac-filter-search').val('');
                $('#aura-ac-filter-category, #aura-ac-filter-area, #aura-ac-filter-level, #aura-ac-filter-access').val('');
                self.state.page = 1;
                self.load();
            });
            $('#aura-ac-catalog-pagination').on('click', '.aura-ac-page-btn', function () {
                self.state.page = parseInt($(this).data('page'), 10) || 1;
                self.load();
                var top = self.$root.offset();
                if (top) { $('html, body').animate({ scrollTop: Math.max(0, top.top - 40) }, 200); }
            });
        },

        load: function () {
            var self = this;
            $('#aura-ac-catalog-loading').show();
            api('GET', '/catalog', {
                params: {
                    page: this.state.page,
                    per_page: this.perPage,
                    search: $('#aura-ac-filter-search').val(),
                    category_name: $('#aura-ac-filter-category').val(),
                    area_id: $('#aura-ac-filter-area').val(),
                    level: $('#aura-ac-filter-level').val(),
                    access_mode: $('#aura-ac-filter-access').val()
                }
            }).then(function (res) {
                self.render(res);
            }).catch(function (err) {
                toast(err.message || S.error, 'error');
            }).then(function () {
                $('#aura-ac-catalog-loading').hide();
            });
        },

        levelLabel: function (level) {
            var map = {
                beginner: S.levelBeginner || 'Básico',
                intermediate: S.levelIntermediate || 'Intermedio',
                advanced: S.levelAdvanced || 'Avanzado'
            };
            return map[level] || (S.allLevels || 'Todos');
        },

        accessLabel: function (c) {
            if (c.access_mode === 'paid') {
                return formatPrice(c.effective_price, c.currency);
            }
            if (c.access_mode === 'approval') { return S.approvalRequired || 'Requiere aprobación'; }
            if (c.access_mode === 'open') { return S.openAccess || 'Acceso libre'; }
            return S.free || 'Gratis';
        },

        card: function (c) {
            var enr = c.my_enrollment;
            var enrolled = enr && (enr.status === 'active' || enr.status === 'completed');
            var courseUrl = c.course_url || '#';
            var classUrl = c.classroom_url || courseUrl;
            var thumb = c.cover_url
                ? '<img src="' + esc(c.cover_url) + '" alt="' + esc(c.title) + '" loading="lazy" />'
                : '<span class="dashicons dashicons-welcome-learn-more aura-ac-course-thumb-placeholder"></span>';
            var badgeRight = enrolled
                ? '<span class="aura-ac-badge aura-ac-badge-emerald">' + esc(S.enrolled || 'Inscrito') + '</span>'
                : (c.area_name ? '<span class="aura-ac-badge aura-ac-badge-slate">' + esc(c.area_name) + '</span>' : '');
            var progress = '';
            if (enrolled) {
                var pct = Math.min(100, Math.max(0, Math.round(parseFloat(enr.progress_pct) || 0)));
                progress = '<div style="margin-top:6px;"><div style="display:flex;justify-content:space-between;font-size:0.78rem;color:var(--ac-text-muted);margin-bottom:4px;"><span>Tu progreso</span><strong>' + pct + '%</strong></div><div class="aura-ac-progress-track"><div class="aura-ac-progress-fill" style="width:' + pct + '%;"></div></div></div>';
            }
            var strike = '';
            if (c.access_mode === 'paid' && c.sale_price !== null && parseFloat(c.sale_price) < parseFloat(c.price)) {
                strike = '<span class="aura-ac-price-strike">' + esc(formatPrice(c.price, c.currency)) + '</span>';
            }
            var rating = parseInt(c.reviews_count, 10) > 0
                ? '<span>★ ' + esc((parseFloat(c.avg_rating) || 0).toFixed(1)) + ' (' + parseInt(c.reviews_count, 10) + ')</span>'
                : '';
            var instructor = c.instructor_name
                ? '<span><span class="dashicons dashicons-admin-users"></span> ' + esc(c.instructor_name) + '</span>'
                : '';
            var action = enrolled
                ? '<a href="' + esc(classUrl) + '" class="aura-ac-btn aura-ac-btn-emerald aura-ac-btn-sm">' + esc(S.continueCourse || 'Ir al Aula') + ' →</a>'
                : '<a href="' + esc(courseUrl) + '" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm">' + esc(S.viewCourse || 'Ver curso') + '</a>';

            return '' +
                '<article class="aura-ac-course-card">' +
                '<a href="' + esc(courseUrl) + '" class="aura-ac-course-thumb">' + thumb +
                '<div class="aura-ac-course-thumb-badges"><span class="aura-ac-badge aura-ac-badge-indigo">' + esc(this.levelLabel(c.level)) + '</span>' + badgeRight + '</div></a>' +
                '<div class="aura-ac-course-body">' +
                (c.category_name ? '<div class="aura-ac-course-category">' + esc(c.category_name) + '</div>' : '') +
                '<h2 class="aura-ac-course-title"><a href="' + esc(courseUrl) + '">' + esc(c.title) + '</a></h2>' +
                (c.subtitle ? '<p class="aura-ac-course-excerpt">' + esc(c.subtitle) + '</p>' : '') +
                progress +
                '<div class="aura-ac-course-stats">' + instructor +
                '<span><span class="dashicons dashicons-list-view"></span> ' + (parseInt(c.lessons_count, 10) || 0) + ' ' + esc(S.lessons || 'lecciones') + '</span>' + rating + '</div>' +
                '</div>' +
                '<div class="aura-ac-course-footer"><div class="aura-ac-price-tag">' + strike + '<span>' + esc(this.accessLabel(c)) + '</span></div>' + action + '</div>' +
                '</article>';
        },

        render: function (res) {
            var items = res.items || [];
            var html = '';
            if (!items.length) {
                html = '<div class="aura-ac-card" style="grid-column:1/-1;text-align:center;padding:42px 20px;">' +
                    '<span class="dashicons dashicons-book" style="font-size:40px;width:40px;height:40px;color:var(--ac-text-muted);"></span>' +
                    '<h3 style="margin:10px 0 4px;">' + esc(S.noCourses || 'Sin resultados') + '</h3></div>';
            } else {
                var self = this;
                items.forEach(function (c) { html += self.card(c); });
            }
            $('#aura-ac-catalog-grid').html(html);
            var total = parseInt(res.total, 10) || 0;
            $('#aura-ac-catalog-count').text(total + ' ' + (total === 1 ? 'curso disponible' : 'cursos disponibles'));

            var pages = parseInt(res.total_pages, 10) || 1;
            var current = parseInt(res.page, 10) || 1;
            var pag = '';
            if (pages > 1) {
                for (var p = 1; p <= pages; p++) {
                    pag += '<button type="button" class="aura-ac-btn aura-ac-btn-sm ' + (p === current ? 'aura-ac-btn-primary' : 'aura-ac-btn-secondary') + ' aura-ac-page-btn" data-page="' + p + '">' + p + '</button>';
                }
            }
            $('#aura-ac-catalog-pagination').html(pag);
        }
    };

    // ─────────────────────────────────────────────────────────────
    // FICHA DE CURSO: ACORDEÓN, VISTA PREVIA, LOGIN, MATRÍCULA, RESEÑAS
    // ─────────────────────────────────────────────────────────────

    var SingleCourse = {
        init: function () {
            var $root = $('#aura-academy-single-course, #aura-academy-classroom, #aura-academy-classroom-gate');
            if (!$root.length) { return; }

            this.courseId = parseInt($('#aura-academy-single-course').data('course-id'), 10) || 0;
            this.classroomUrl = $('#aura-academy-single-course').data('classroom-url') || '';
            this.couponApplied = '';

            this.bindAccordion();
            this.bindPreview();
            this.bindLogin();
            this.bindEnroll();
            this.bindReview();
        },

        bindAccordion: function () {
            $('#aura-ac-curriculum-accordion').on('click', '.aura-ac-section-header', function () {
                var $box = $(this).closest('.aura-ac-section-box');
                $box.toggleClass('is-collapsed');
                $(this).attr('aria-expanded', $box.hasClass('is-collapsed') ? 'false' : 'true');
            });
        },

        bindPreview: function () {
            var data = parseJsonSafe($('#aura-ac-preview-data').text() || '{}') || {};

            $(document).on('click', '.aura-ac-preview-btn', function () {
                var lesson = data[$(this).data('lesson-id')];
                if (!lesson) { return; }
                $('#aura-ac-preview-title').text(lesson.title || (S.preview || 'Vista previa'));
                var html = '';
                if (lesson.embed_url) {
                    if (lesson.video_provider === 'html5' || /\.(mp4|webm|ogg|m4v)(\?|$)/i.test(lesson.embed_url)) {
                        html += '<div class="aura-ac-video-stage"><video controls preload="metadata" src="' + esc(lesson.embed_url) + '"></video></div>';
                    } else {
                        html += '<div class="aura-ac-video-stage"><iframe src="' + esc(lesson.embed_url) + '" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>';
                    }
                }
                if (lesson.content_html) {
                    html += '<div class="aura-ac-rich-content">' + lesson.content_html + '</div>';
                }
                $('#aura-ac-preview-body').html(html || '<p>' + esc(S.preview || '') + '</p>');
                openModal('aura-ac-preview-modal');
            });

            var closePreview = function () {
                $('#aura-ac-preview-body').empty(); // detiene reproducción
                closeModal('aura-ac-preview-modal');
            };
            $('#aura-ac-preview-close').on('click', closePreview);
            $('#aura-ac-preview-modal').on('click', function (e) {
                if (e.target === this) { closePreview(); }
            });
            $(document).on('keydown', function (e) {
                if (e.key === 'Escape') { closePreview(); }
            });
        },

        bindLogin: function () {
            $('#aura-ac-quick-login-form').on('submit', function (e) {
                e.preventDefault();
                var $btn = $(this).find('button[type="submit"]');
                setBusy($btn, true, S.loading);
                $.post(cfg.ajaxUrl, {
                    action: 'aura_academy_login',
                    nonce: cfg.loginNonce,
                    username: $('#aura-ac-login-user').val(),
                    password: $('#aura-ac-login-pass').val()
                }).done(function (res) {
                    if (res && res.success) {
                        window.location.reload();
                    } else {
                        toast((res && res.data && res.data.message) || S.error, 'error');
                        setBusy($btn, false);
                    }
                }).fail(function (xhr) {
                    var msg = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
                    toast(msg || S.error, 'error');
                    setBusy($btn, false);
                });
            });
        },

        handleEnrollResponse: function (res) {
            var self = this;
            if ((res.action === 'gateway_redirect' || res.action === 'stripe_redirect') && res.checkout_url) {
                window.location.href = res.checkout_url;
                return;
            }
            if (res.action === 'enrolled' || res.action === 'already_enrolled') {
                toast(S.enrollSuccess, 'success');
                setTimeout(function () { window.location.href = res.classroom_url || self.classroomUrl || window.location.href; }, 700);
            } else if (res.action === 'order_created') {
                toast(S.orderCreated, 'success');
                setTimeout(function () { window.location.reload(); }, 1400);
            } else if (res.action === 'pending_approval') {
                toast(S.pendingApproval, 'success');
                setTimeout(function () { window.location.reload(); }, 1400);
            } else {
                window.location.reload();
            }
        },

        bindEnroll: function () {
            var self = this;

            $('#aura-ac-enroll-free-btn').on('click', function () {
                var $btn = $(this);
                setBusy($btn, true, S.loading);
                api('POST', '/courses/' + self.courseId + '/self-enroll', { body: {} })
                    .then(function (res) { self.handleEnrollResponse(res); })
                    .catch(function (err) { toast(err.message || S.error, 'error'); setBusy($btn, false); });
            });

            $('#aura-ac-apply-coupon').on('click', function () {
                var code = $.trim($('#aura-ac-coupon-code').val());
                var $fb = $('#aura-ac-coupon-feedback');
                if (!code) { return; }
                api('POST', '/coupons/validate', { body: { code: code, course_id: self.courseId } })
                    .then(function (res) {
                        self.couponApplied = code;
                        $fb.show().css('color', 'var(--ac-emerald-dark)')
                            .text((S.couponValid || 'Cupón aplicado') + ' → ' + formatPrice(res.final_amount, res.currency));
                        $('#aura-ac-display-price').find('span').last().text(formatPrice(res.final_amount, res.currency));
                    })
                    .catch(function (err) {
                        self.couponApplied = '';
                        $fb.show().css('color', 'var(--ac-red-dark)').text(err.message || S.error);
                    });
            });

            $('#aura-ac-toggle-offline-box').on('click', function () {
                var $form = $('#aura-ac-enroll-form');
                if ($form.is(':visible')) {
                    $form.slideUp(160);
                } else {
                    $form.css('display', 'flex').hide().slideDown(180);
                }
            });

            $(document).on('click', '.aura-ac-gateway-checkout-btn', function () {
                var $btn = $(this);
                var gateway = $btn.data('gateway') || 'stripe';
                setBusy($btn, true, S.loading || 'Redirigiendo…');
                api('POST', '/courses/' + self.courseId + '/checkout', {
                    body: {
                        gateway: gateway,
                        coupon_code: self.couponApplied || $.trim($('#aura-ac-coupon-code').val())
                    }
                }).then(function (res) {
                    self.handleEnrollResponse(res);
                }).catch(function (err) {
                    toast(err.message || S.error, 'error');
                    setBusy($btn, false);
                });
            });

            $('#aura-ac-enroll-form').on('submit', function (e) {
                e.preventDefault();
                var $btn = $('#aura-ac-enroll-submit');
                setBusy($btn, true, S.loading);
                api('POST', '/courses/' + self.courseId + '/self-enroll', {
                    body: {
                        coupon_code: self.couponApplied || $.trim($('#aura-ac-coupon-code').val()),
                        payment_method: $('#aura-ac-payment-method').val(),
                        reference: $('#aura-ac-payment-ref').val(),
                        notes: $('#aura-ac-payment-notes').val()
                    }
                }).then(function (res) { self.handleEnrollResponse(res); })
                  .catch(function (err) { toast(err.message || S.error, 'error'); setBusy($btn, false); });
            });
        },

        bindReview: function () {
            var self = this;
            $('#aura-ac-review-form').on('submit', function (e) {
                e.preventDefault();
                var $btn = $(this).find('button[type="submit"]');
                setBusy($btn, true, S.loading);
                api('POST', '/reviews', {
                    body: {
                        course_id: self.courseId,
                        rating: parseInt($('#aura-ac-review-rating').val(), 10) || 5,
                        comment: $('#aura-ac-review-comment').val()
                    }
                }).then(function (res) {
                    toast(res.message || S.reviewPosted, 'success');
                    setTimeout(function () { window.location.reload(); }, 1000);
                }).catch(function (err) {
                    toast(err.message || S.error, 'error');
                    setBusy($btn, false);
                });
            });
        }
    };

    // ─────────────────────────────────────────────────────────────
    // PORTAL LMS (Mis Cursos / Panel Docente)
    // ─────────────────────────────────────────────────────────────

    var Portal = {
        loaded: false,
        data: null,
        quizNames: {},

        init: function () {
            var $root = $('#aura-academy-portal');
            if (!$root.length) { return; }
            this.$root = $root;
            var self = this;

            $root.on('click', '[data-portal-tab]', function () {
                var tab = $(this).data('portal-tab');
                $root.find('[data-portal-tab]').removeClass('is-active');
                $(this).addClass('is-active');
                $root.find('#aura-ac-portal-courses, #aura-ac-portal-instructor').removeClass('is-active');
                $root.find('#aura-ac-portal-' + tab).addClass('is-active');
                if (tab === 'instructor' && !self.loaded) { self.loadInstructor(); }
            });

            $(document).on('click', '[data-close-modal]', function () {
                closeModal($(this).data('close-modal'));
            });
            $('.aura-ac-modal-overlay').on('click', function (e) {
                if (e.target === this) { $(this).removeClass('is-open'); }
            });

            if ($root.data('is-instructor') === 1 || $root.data('is-instructor') === '1') {
                $root.on('click', '.aura-ac-grade-sub-btn', function () { self.openGradeSubmission($(this).data('id')); });
                $root.on('click', '.aura-ac-grade-quiz-btn', function () { self.openGradeAttempt($(this).data('id')); });
                $root.on('submit', '.aura-ac-qna-reply-form', function (e) { e.preventDefault(); self.sendReply($(this)); });
                $('#aura-ac-grade-sub-form').on('submit', function (e) { e.preventDefault(); self.saveSubmissionGrade(); });
                $('#aura-ac-grade-quiz-form').on('submit', function (e) { e.preventDefault(); self.saveAttemptGrade(); });

                if ($('#aura-ac-portal-instructor').hasClass('is-active')) { this.loadInstructor(); }
            }
        },

        loadInstructor: function () {
            var self = this;
            this.loaded = true;
            api('GET', '/portal/instructor-summary').then(function (res) {
                self.data = res;
                self.renderInstructor(res);
            }).catch(function (err) {
                self.loaded = false;
                $('#aura-ac-instructor-summary-loading').text(err.message || S.error);
            });
        },

        fmtDate: function (str) {
            if (!str) { return ''; }
            var d = new Date(String(str).replace(' ', 'T'));
            return isNaN(d.getTime()) ? str : d.toLocaleDateString();
        },

        renderInstructor: function (res) {
            var courses = res.courses || [];
            var subs = res.pending_submissions || [];
            var atts = res.pending_attempts || [];
            var qna = res.unresolved_qna || [];

            var html = '<div class="aura-ac-kpi-row" style="margin-bottom:18px;">' +
                this.kpi(courses.length, 'Cursos a cargo', '') +
                this.kpi(subs.length, 'Tareas por revisar', 'var(--ac-amber)') +
                this.kpi(atts.length, 'Quizzes por revisar', 'var(--ac-violet)') +
                this.kpi(qna.length, 'Preguntas sin resolver', 'var(--ac-red)') + '</div>';

            // Tareas pendientes
            html += '<h3 style="margin:18px 0 8px;">Entregas de tareas pendientes</h3>';
            if (!subs.length) {
                html += '<div class="aura-ac-notice aura-ac-notice--success">No hay tareas pendientes de revisión.</div>';
            } else {
                html += '<div class="aura-ac-table-wrap"><table class="aura-ac-table"><thead><tr><th>Alumno</th><th>Curso</th><th>Tarea</th><th>Entregada</th><th></th></tr></thead><tbody>';
                subs.forEach(function (s) {
                    html += '<tr><td>' + esc(s.user_name) + '</td><td>' + esc(s.course_title) + '</td><td>' + esc(s.lesson_title) + '</td>' +
                        '<td>' + esc(Portal.fmtDate(s.submitted_at)) + '</td>' +
                        '<td><button type="button" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm aura-ac-grade-sub-btn" data-id="' + parseInt(s.id, 10) + '">Evaluar</button></td></tr>';
                });
                html += '</tbody></table></div>';
            }

            // Quizzes pendientes
            html += '<h3 style="margin:22px 0 8px;">Quizzes pendientes de revisión</h3>';
            if (!atts.length) {
                html += '<div class="aura-ac-notice aura-ac-notice--success">No hay quizzes pendientes de revisión.</div>';
            } else {
                html += '<div class="aura-ac-table-wrap"><table class="aura-ac-table"><thead><tr><th>Alumno</th><th>Curso</th><th>Quiz</th><th>Auto %</th><th></th></tr></thead><tbody>';
                atts.forEach(function (a) {
                    html += '<tr><td>' + esc(a.user_name) + '</td><td>' + esc(a.course_title) + '</td><td>' + esc(a.quiz_title) + '</td>' +
                        '<td>' + esc(parseFloat(a.percentage).toFixed(1)) + '%</td>' +
                        '<td><button type="button" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm aura-ac-grade-quiz-btn" data-id="' + parseInt(a.id, 10) + '">Revisar</button></td></tr>';
                });
                html += '</tbody></table></div>';
            }

            // Q&A
            html += '<h3 style="margin:22px 0 8px;">Preguntas de alumnos sin resolver</h3>';
            if (!qna.length) {
                html += '<div class="aura-ac-notice aura-ac-notice--success">No hay preguntas pendientes.</div>';
            } else {
                qna.forEach(function (q) {
                    html += '<div class="aura-ac-qna-item"><div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;">' +
                        '<strong>' + esc(q.user_name) + '</strong><span style="font-size:0.78rem;color:var(--ac-text-muted);">' + esc(q.course_title) + '</span></div>' +
                        '<p style="margin:6px 0 10px;">' + esc(q.message) + '</p>' +
                        '<form class="aura-ac-qna-reply-form" data-id="' + parseInt(q.id, 10) + '" data-course="' + parseInt(q.course_id, 10) + '" data-lesson="' + (q.lesson_id ? parseInt(q.lesson_id, 10) : '') + '">' +
                        '<textarea class="aura-ac-textarea" rows="2" required placeholder="Escribe tu respuesta…"></textarea>' +
                        '<div style="margin-top:8px;"><button type="submit" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm">Responder</button></div></form></div>';
                });
            }

            // Cursos
            if (courses.length) {
                html += '<h3 style="margin:22px 0 8px;">Mis cursos como docente</h3><div class="aura-ac-table-wrap"><table class="aura-ac-table"><thead><tr><th>Curso</th><th>Estado</th><th>Alumnos</th><th></th></tr></thead><tbody>';
                courses.forEach(function (c) {
                    var url = c.classroom_url || (c.slug ? (window.location.origin + '/academia/aula/' + c.slug + '/') : '#');
                    html += '<tr><td>' + esc(c.title) + '</td><td>' + esc(c.status || '') + '</td><td>' + esc(c.enrolled_count !== undefined ? c.enrolled_count : '—') + '</td>' +
                        '<td><a class="aura-ac-btn aura-ac-btn-secondary aura-ac-btn-sm" href="' + esc(url) + '">Abrir aula</a></td></tr>';
                });
                html += '</tbody></table></div>';
            }

            $('#aura-ac-instructor-summary-loading').hide();
            $('#aura-ac-instructor-summary-body').html(html).show();
        },

        kpi: function (val, label, color) {
            return '<div class="aura-ac-kpi-card"><div class="aura-ac-kpi-val"' + (color ? ' style="color:' + color + ';"' : '') + '>' + val + '</div><div class="aura-ac-kpi-lbl">' + esc(label) + '</div></div>';
        },

        findById: function (list, id) {
            id = parseInt(id, 10);
            for (var i = 0; i < (list || []).length; i++) {
                if (parseInt(list[i].id, 10) === id) { return list[i]; }
            }
            return null;
        },

        openGradeSubmission: function (id) {
            var s = this.findById(this.data && this.data.pending_submissions, id);
            if (!s) { return; }
            var html = '<div class="aura-ac-submission-item"><strong>' + esc(s.user_name) + '</strong> · ' + esc(s.lesson_title) + '<br/>';
            if (s.content_text) { html += '<div style="margin-top:6px;white-space:pre-wrap;">' + esc(s.content_text) + '</div>'; }
            (s.files || []).forEach(function (f) {
                html += '<a class="aura-ac-attachment-link" target="_blank" rel="noopener" href="' + esc(f.download_url) + '"><span>📎 ' + esc(f.original_filename || 'Archivo') + '</span><span>' + esc(f.size_human || '') + '</span></a>';
            });
            html += '</div>';
            $('#aura-ac-grade-sub-details').html(html);
            $('#aura-ac-grade-sub-id').val(s.id);
            $('#aura-ac-grade-sub-score').val(s.max_score || 100);
            $('#aura-ac-grade-sub-max').val(s.max_score || 100);
            $('#aura-ac-grade-sub-status').val('passed');
            $('#aura-ac-grade-sub-feedback').val('');
            openModal('aura-ac-grade-sub-modal');
        },

        saveSubmissionGrade: function () {
            var self = this;
            var id = $('#aura-ac-grade-sub-id').val();
            var $btn = $('#aura-ac-grade-sub-form button[type="submit"]');
            setBusy($btn, true, S.loading);
            api('POST', '/submissions/' + id + '/grade', {
                body: {
                    score: parseFloat($('#aura-ac-grade-sub-score').val()) || 0,
                    max_score: parseFloat($('#aura-ac-grade-sub-max').val()) || 100,
                    status: $('#aura-ac-grade-sub-status').val(),
                    feedback: $('#aura-ac-grade-sub-feedback').val()
                }
            }).then(function () {
                toast(S.gradeSaved, 'success');
                closeModal('aura-ac-grade-sub-modal');
                self.loadInstructor();
            }).catch(function (err) {
                toast(err.message || S.error, 'error');
            }).then(function () { setBusy($btn, false); });
        },

        openGradeAttempt: function (id) {
            var self = this;
            var a = this.findById(this.data && this.data.pending_attempts, id);
            if (!a) { return; }
            $('#aura-ac-grade-attempt-id').val(a.id);
            $('#aura-ac-grade-quiz-feedback').val('');

            var render = function (titles) {
                var html = '<p style="margin-top:0;"><strong>' + esc(a.user_name) + '</strong> · ' + esc(a.quiz_title) + '</p>';
                var answers = a.answers || {};
                Object.keys(answers).forEach(function (qid) {
                    var item = answers[qid] || {};
                    var given = item.given_answer;
                    if (given !== null && typeof given === 'object') { given = JSON.stringify(given); }
                    var manual = !!item.needs_manual;
                    html += '<div class="aura-ac-quiz-question" data-qid="' + esc(qid) + '">' +
                        '<div style="font-weight:700;">' + (titles[qid] || ('Pregunta #' + esc(qid))) + '</div>' +
                        '<div style="margin:6px 0;white-space:pre-wrap;color:var(--ac-text-secondary);">' + esc(given === null || given === undefined || given === '' ? '(sin respuesta)' : given) + '</div>' +
                        '<label style="font-size:0.82rem;">Puntos (máx. ' + esc(item.max_points) + '): ' +
                        '<input type="number" class="aura-ac-input aura-ac-grade-q-score" style="width:100px;display:inline-block;" step="0.5" min="0" max="' + esc(item.max_points) + '" value="' + esc(item.earned_points || 0) + '"' + (manual ? '' : ' data-auto="1"') + ' /></label>' +
                        (manual ? ' <span class="aura-ac-badge aura-ac-badge-amber">Requiere revisión</span>' : '') + '</div>';
                });
                $('#aura-ac-grade-quiz-questions').html(html);
                openModal('aura-ac-grade-quiz-modal');
            };

            var cached = this.quizNames[a.lesson_id];
            if (cached) { render(cached); return; }
            api('GET', '/quizzes/lesson/' + a.lesson_id).then(function (quiz) {
                var titles = {};
                (quiz.questions || []).forEach(function (q) { titles[q.id] = q.question_title; });
                self.quizNames[a.lesson_id] = titles;
                render(titles);
            }).catch(function () { render({}); });
        },

        saveAttemptGrade: function () {
            var self = this;
            var id = $('#aura-ac-grade-attempt-id').val();
            var scores = {};
            $('#aura-ac-grade-quiz-questions .aura-ac-quiz-question').each(function () {
                scores[$(this).data('qid')] = parseFloat($(this).find('.aura-ac-grade-q-score').val()) || 0;
            });
            var $btn = $('#aura-ac-grade-quiz-form button[type="submit"]');
            setBusy($btn, true, S.loading);
            api('POST', '/attempts/' + id + '/grade', {
                body: { scores: scores, feedback: $('#aura-ac-grade-quiz-feedback').val() }
            }).then(function () {
                toast(S.gradeSaved, 'success');
                closeModal('aura-ac-grade-quiz-modal');
                self.loadInstructor();
            }).catch(function (err) {
                toast(err.message || S.error, 'error');
            }).then(function () { setBusy($btn, false); });
        },

        sendReply: function ($form) {
            var self = this;
            var msg = $.trim($form.find('textarea').val());
            if (!msg) { return; }
            var $btn = $form.find('button[type="submit"]');
            setBusy($btn, true, S.loading);
            api('POST', '/qna', {
                body: {
                    course_id: parseInt($form.data('course'), 10),
                    lesson_id: $form.data('lesson') ? parseInt($form.data('lesson'), 10) : 0,
                    parent_id: parseInt($form.data('id'), 10),
                    message: msg
                }
            }).then(function () {
                toast(S.qnaPosted, 'success');
                self.loadInstructor();
            }).catch(function (err) {
                toast(err.message || S.error, 'error');
                setBusy($btn, false);
            });
        }
    };

    $(function () {
        Catalog.init();
        SingleCourse.init();
        Portal.init();
    });

})(jQuery);
