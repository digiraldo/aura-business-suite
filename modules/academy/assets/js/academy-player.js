/**
 * Aura Business Suite — Academia LMS: Aula Virtual (reproductor, progreso, Drip, Quiz runner,
 * entrega de tareas y Q&A por lección).
 * Depende de academy-frontend.js (window.AuraAcademy).
 *
 * @package AuraBusinessSuite
 * @subpackage Academy
 */
(function ($) {
    'use strict';

    var AA = window.AuraAcademy;
    if (!AA) { return; }

    var esc = AA.esc, api = AA.api, toast = AA.toast, setBusy = AA.setBusy;
    var S = AA.strings || {};

    function confirmQuizDialog(message, onConfirm) {
        $('#aura-ac-confirm-overlay').remove();
        var html = '<div class="aura-ac-modal-overlay is-open" id="aura-ac-confirm-overlay" role="dialog" aria-modal="true">' +
            '<div class="aura-ac-modal" style="max-width:440px;">' +
            '<div class="aura-ac-modal-header"><h3 style="margin:0;font-size:1.05rem;">Confirmar envío</h3>' +
            '<button type="button" class="aura-ac-btn aura-ac-btn-outline aura-ac-btn-sm" id="aura-ac-confirm-close" aria-label="Cerrar">✕</button></div>' +
            '<p style="margin:0 0 18px;font-size:0.95rem;line-height:1.5;">' + esc(message) + '</p>' +
            '<div style="display:flex;justify-content:flex-end;gap:10px;">' +
            '<button type="button" class="aura-ac-btn aura-ac-btn-outline aura-ac-btn-sm" id="aura-ac-confirm-cancel">Cancelar</button>' +
            '<button type="button" class="aura-ac-btn aura-ac-btn-primary aura-ac-btn-sm" id="aura-ac-confirm-ok">Enviar respuestas</button>' +
            '</div></div></div>';
        $('body').append(html);
        var $ov = $('#aura-ac-confirm-overlay');
        var downOnOverlay = false;
        var close = function () {
            $(document).off('keydown.acaConfirm');
            $ov.remove();
        };
        $ov.on('mousedown', function (e) { downOnOverlay = (e.target === this); });
        $ov.on('click', function (e) {
            if (e.target === this && downOnOverlay) { close(); }
            downOnOverlay = false;
        });
        $('#aura-ac-confirm-close, #aura-ac-confirm-cancel').on('click', close);
        $('#aura-ac-confirm-ok').on('click', function () {
            close();
            if (typeof onConfirm === 'function') { onConfirm(); }
        });
        $(document).on('keydown.acaConfirm', function (e) {
            if (e.key === 'Escape') { close(); }
        });
    }

    var Player = {
        boot: null,
        lessons: [],          // [{id,title,item_type,allowed,is_completed}]
        current: null,        // lección activa (objeto del REST)
        currentId: 0,
        enrollmentId: 0,
        mediaCtl: null,       // controlador de vídeo activo
        quizTimer: null,
        lastSentWatch: 0,
        requestSeq: 0,

        // ─────────────────────────────────────────────────────────
        init: function () {
            var $root = $('#aura-academy-classroom');
            if (!$root.length) { return; }

            this.$root = $root;
            this.boot = AA.parseJsonSafe($('#aura-ac-classroom-bootstrap').text() || '{}') || {};
            this.lessons = this.boot.orderedLessons || [];
            this.enrollmentId = parseInt(this.boot.enrollmentId, 10) || 0;

            this.bindChrome();
            this.bindActions();

            var initial = parseInt(this.boot.initialLessonId, 10) || 0;
            if (initial) {
                this.openLesson(initial);
            } else {
                $('#aura-ac-lesson-workspace').hide();
                $('#aura-ac-lesson-loading').text(S.noLessons || 'Este curso aún no tiene lecciones publicadas.').show();
            }
        },

        // ─────────────────────────────────────────────────────────
        // CHROME: sidebar, pestañas, navegación
        // ─────────────────────────────────────────────────────────
        bindChrome: function () {
            var self = this;

            $('#aura-ac-toggle-sidebar').on('click', function () {
                if (window.matchMedia('(max-width: 960px)').matches) {
                    self.$root.toggleClass('is-mobile-sidebar-open');
                } else {
                    self.$root.toggleClass('is-sidebar-collapsed');
                }
            });

            $('#aura-ac-classroom-sidebar').on('click', '.aura-ac-sb-lesson-btn', function () {
                var $b = $(this);
                if ($b.attr('data-allowed') !== '1') {
                    toast($b.attr('title') || S.lockedLesson, 'warning');
                    return;
                }
                self.openLesson(parseInt($b.data('lesson-id'), 10));
                self.$root.removeClass('is-mobile-sidebar-open');
            });

            this.$root.on('click', '.aura-ac-tab-btn[data-tab]', function () {
                self.switchTab($(this).data('tab'));
            });

            $('#aura-ac-prev-lesson').on('click', function () { self.go(-1); });
            $('#aura-ac-next-lesson').on('click', function () { self.go(1); });
        },

        switchTab: function (tab) {
            this.$root.find('.aura-ac-tab-btn[data-tab]').removeClass('is-active');
            this.$root.find('.aura-ac-tab-btn[data-tab="' + tab + '"]').addClass('is-active');
            this.$root.find('.aura-ac-tab-panel').removeClass('is-active');
            $('#aura-ac-panel-' + tab).addClass('is-active');
        },

        go: function (dir) {
            var idx = -1, i;
            for (i = 0; i < this.lessons.length; i++) {
                if (parseInt(this.lessons[i].id, 10) === this.currentId) { idx = i; break; }
            }
            if (idx < 0) { return; }
            for (i = idx + dir; i >= 0 && i < this.lessons.length; i += dir) {
                if (this.lessons[i].allowed) {
                    this.openLesson(parseInt(this.lessons[i].id, 10));
                    return;
                }
            }
            if (dir > 0) { toast(S.noMoreLessons || 'No hay más lecciones disponibles por ahora.', 'info'); }
        },

        bindActions: function () {
            var self = this;

            $('#aura-ac-complete-btn').on('click', function () { self.completeLesson($(this)); });

            $('#aura-ac-complete-course-btn, #aura-ac-cert-actions').on('click', '#aura-ac-complete-course-btn', function () {
                self.completeCourse($(this));
            });

            $('#aura-ac-qna-form').on('submit', function (e) {
                e.preventDefault();
                self.postQna($(this));
            });

            this.$root.on('submit', '.aura-ac-qna-reply-form', function (e) {
                e.preventDefault();
                self.postQnaReply($(this));
            });

            this.$root.on('click', '#aura-ac-quiz-start', function () { self.startQuiz($(this)); });
            this.$root.on('click', '#aura-ac-quiz-submit', function () { self.submitQuiz(false); });
            this.$root.on('click', '.aura-ac-order-up, .aura-ac-order-down', function () {
                var $row = $(this).closest('.aura-ac-ordering-row');
                if ($(this).hasClass('aura-ac-order-up')) {
                    $row.prev('.aura-ac-ordering-row').before($row);
                } else {
                    $row.next('.aura-ac-ordering-row').after($row);
                }
            });
            this.$root.on('submit', '#aura-ac-assignment-form', function (e) {
                e.preventDefault();
                self.submitAssignment($(this));
            });
        },

        // ─────────────────────────────────────────────────────────
        // CARGA DE LECCIÓN
        // ─────────────────────────────────────────────────────────
        openLesson: function (lessonId) {
            var self = this;
            var seq = ++this.requestSeq;

            this.teardownMedia();
            this.clearQuizTimer();
            this.currentId = lessonId;
            this.markActive(lessonId);

            $('#aura-ac-lesson-locked-box').hide();
            $('#aura-ac-lesson-workspace').hide();
            $('#aura-ac-lesson-loading').text(S.loading || 'Cargando…').show();

            api('GET', '/player/lesson/' + lessonId).then(function (res) {
                if (seq !== self.requestSeq) { return; }
                $('#aura-ac-lesson-loading').hide();
                self.current = res;
                if (res.enrollment && res.enrollment.id) {
                    self.enrollmentId = parseInt(res.enrollment.id, 10);
                }
                self.render(res);
                try {
                    var url = new URL(window.location.href);
                    url.searchParams.set('leccion', lessonId);
                    window.history.replaceState({}, '', url.toString());
                } catch (e) { /* noop */ }
            }).catch(function (err) {
                if (seq !== self.requestSeq) { return; }
                $('#aura-ac-lesson-loading').hide();
                var d = err.data || {};
                $('#aura-ac-locked-reason').text(d.message || err.message || S.lockedLesson);
                $('#aura-ac-lesson-locked-box').show();
            });
        },

        markActive: function (lessonId) {
            $('#aura-ac-classroom-sidebar .aura-ac-sb-lesson-btn').removeClass('is-active')
                .filter('[data-lesson-id="' + lessonId + '"]').addClass('is-active');
        },

        getMeta: function (id) {
            for (var i = 0; i < this.lessons.length; i++) {
                if (parseInt(this.lessons[i].id, 10) === id) { return this.lessons[i]; }
            }
            return null;
        },

        typeLabel: function (type) {
            var map = { lesson: 'Lección', video: 'Vídeo', quiz: 'Cuestionario', assignment: 'Tarea', live_link: 'Clase en vivo' };
            return map[type] || 'Lección';
        },

        render: function (res) {
            var lesson = res.lesson || {};
            var type = lesson.item_type || 'lesson';

            $('#aura-ac-active-lesson-title').text(lesson.title || '');
            $('#aura-ac-active-lesson-badge').text(this.typeLabel(type));
            $('#aura-ac-lesson-workspace').show();

            // Media
            this.renderMedia(lesson);

            // Contenido HTML
            var html = lesson.content_html ? lesson.content_html : '<p style="color:var(--ac-text-muted);margin:0;">Esta lección no tiene contenido de texto adicional.</p>';
            $('#aura-ac-lesson-html').html('<div class="aura-ac-rich-content">' + html + '</div>');

            // Adjuntos
            this.renderAttachments(lesson.attachments || []);

            // Pestañas condicionales
            var isQuiz = (type === 'quiz'), isAssign = (type === 'assignment');
            $('#aura-ac-tab-btn-quiz').toggle(isQuiz);
            $('#aura-ac-tab-btn-assignment').toggle(isAssign);

            if (isQuiz) { this.renderQuizHome(res); }
            if (isAssign) { this.renderAssignment(res); }

            this.renderQna(res.qna || []);

            // Botón completar (quiz/tarea se completan solos al aprobarse)
            var meta = this.getMeta(this.currentId) || {};
            var done = !!meta.is_completed;
            var canComplete = !isQuiz && !isAssign && (this.enrollmentId > 0 || this.boot.accessMode === 'open');
            var $btn = $('#aura-ac-complete-btn');
            $btn.toggle(canComplete);
            if (done) {
                $btn.prop('disabled', true).html('✓ ' + esc('Completada'));
            } else {
                $btn.prop('disabled', false).html('✓ ' + esc('Completar lección'));
            }

            // Pestaña inicial
            if (isQuiz) { this.switchTab('quiz'); }
            else if (isAssign) { this.switchTab('assignment'); }
            else { this.switchTab('content'); }
        },

        // ─────────────────────────────────────────────────────────
        // REPRODUCTOR: HTML5 / YouTube / Vimeo / iframe (H5P, externo)
        // ─────────────────────────────────────────────────────────
        teardownMedia: function () {
            if (this.mediaCtl && typeof this.mediaCtl.destroy === 'function') {
                try { this.mediaCtl.destroy(); } catch (e) { /* noop */ }
            }
            this.mediaCtl = null;
            $('#aura-ac-media-stage').empty();
        },

        isVideoFile: function (url) { return /\.(mp4|webm|ogg|m4v|mov)(\?|#|$)/i.test(url || ''); },

        youtubeId: function (url) {
            var m = String(url || '').match(/(?:youtube(?:-nocookie)?\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/);
            return m ? m[1] : '';
        },

        vimeoId: function (url) {
            var m = String(url || '').match(/vimeo\.com\/(?:video\/)?(\d+)/);
            return m ? m[1] : '';
        },

        renderMedia: function (lesson) {
            var $stage = $('#aura-ac-media-stage').empty();
            var url = lesson.video_url || '';
            var provider = lesson.video_provider || 'html5';
            var type = lesson.item_type || 'lesson';

            if (type === 'live_link') {
                if (url) {
                    $stage.html('<div class="aura-ac-card" style="margin-bottom:18px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">' +
                        '<div><strong>Clase en vivo</strong><div style="color:var(--ac-text-muted);font-size:0.88rem;">Ingresa a la sala de la sesión programada.</div></div>' +
                        '<a href="' + esc(url) + '" target="_blank" rel="noopener noreferrer" class="aura-ac-btn aura-ac-btn-primary">Unirme a la clase →</a></div>');
                }
                return;
            }
            if (!url || type === 'quiz' || type === 'assignment') { return; }

            var yt = this.youtubeId(url), vm = this.vimeoId(url);

            if (provider === 'youtube' || yt) {
                this.mountYouTube(yt || '', url);
            } else if (provider === 'vimeo' || vm) {
                this.mountVimeo(vm || '', url);
            } else if (provider === 'html5' || this.isVideoFile(url)) {
                this.mountHtml5(url);
            } else {
                // external / H5P / iframe genérico
                $stage.html('<div class="aura-ac-video-stage"><iframe src="' + esc(url) + '" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>');
            }
        },

        // Utilidad de seguimiento común: acumula segundos reproducidos y reporta cada 15s.
        makeTracker: function () {
            var self = this;
            var lessonId = this.currentId;
            var tracker = {
                watched: 0,
                position: 0,
                lastTick: 0,
                playing: false,
                timer: null,
                start: function () {
                    if (tracker.playing) { return; }
                    tracker.playing = true;
                    tracker.lastTick = Date.now();
                    tracker.timer = setInterval(function () { tracker.tick(); tracker.flush(); }, 15000);
                },
                tick: function () {
                    if (!tracker.playing) { return; }
                    var now = Date.now();
                    tracker.watched += (now - tracker.lastTick) / 1000;
                    tracker.lastTick = now;
                },
                pause: function () {
                    tracker.tick();
                    tracker.playing = false;
                    if (tracker.timer) { clearInterval(tracker.timer); tracker.timer = null; }
                    tracker.flush();
                },
                setPosition: function (p) { tracker.position = p; },
                flush: function () {
                    var watch = Math.round(tracker.watched);
                    var canTrack = self.enrollmentId > 0 || (self.boot.accessMode === 'open' && AA.cfg.isLoggedIn);
                    if (watch <= 0 || !canTrack || watch === self.lastSentWatch) { return; }
                    self.lastSentWatch = watch;
                    api('POST', '/player/lessons/' + lessonId + '/video-progress', {
                        body: { watch_seconds: watch, last_position_sec: Math.round(tracker.position) }
                    }).then(function (res) {
                        if (res && res.enrollment_id) { self.enrollmentId = parseInt(res.enrollment_id, 10) || self.enrollmentId; }
                        if (res && res.lesson_completed) {
                            self.markLessonDone(lessonId);
                            if (self.currentId === lessonId) {
                                $('#aura-ac-complete-btn').prop('disabled', true).html('✓ Completada');
                            }
                            self.refreshAccess();
                        }
                        if (res && res.progress_pct !== undefined) { self.applyProgress(res); }
                    }).catch(function () { /* silencioso */ });
                },
                destroy: function () {
                    tracker.pause();
                }
            };
            this.lastSentWatch = 0;
            return tracker;
        },

        mountHtml5: function (url) {
            var self = this;
            var $stage = $('#aura-ac-media-stage');
            var $wrap = $('<div class="aura-ac-video-stage"></div>');
            var video = document.createElement('video');
            video.controls = true;
            video.preload = 'metadata';
            video.setAttribute('controlsList', 'nodownload');
            video.setAttribute('playsinline', '');
            video.src = url;
            $wrap.append(video);
            $stage.append($wrap);

            var tracker = this.makeTracker();
            var lesson = this.current && this.current.lesson;
            var resume = lesson && lesson.progress && lesson.progress.last_position_sec ? parseInt(lesson.progress.last_position_sec, 10) : 0;

            video.addEventListener('loadedmetadata', function () {
                if (resume > 5 && resume < (video.duration || 1e9) - 5) { video.currentTime = resume; }
            });
            video.addEventListener('play', function () { tracker.start(); });
            video.addEventListener('pause', function () { tracker.pause(); });
            video.addEventListener('ended', function () { tracker.pause(); self.autoCompleteOnEnd(); });
            video.addEventListener('timeupdate', function () { tracker.setPosition(video.currentTime); });

            this.mediaCtl = { destroy: function () { tracker.destroy(); video.pause(); video.removeAttribute('src'); video.load(); } };
        },

        loadScriptOnce: function (src, flag, cb) {
            if (window[flag]) { cb(); return; }
            var queueKey = flag + '_q';
            window[queueKey] = window[queueKey] || [];
            window[queueKey].push(cb);
            if (document.querySelector('script[data-ac-src="' + src + '"]')) { return; }
            var s = document.createElement('script');
            s.src = src;
            s.async = true;
            s.setAttribute('data-ac-src', src);
            s.onload = function () {
                if (flag === '__acVimeoReady') {
                    window[flag] = true;
                    (window[queueKey] || []).splice(0).forEach(function (fn) { fn(); });
                }
            };
            document.head.appendChild(s);
        },

        formatVideoTime: function (sec) {
            sec = Math.max(0, Math.floor(Number(sec) || 0));
            var h = Math.floor(sec / 3600);
            var m = Math.floor((sec % 3600) / 60);
            var s = sec % 60;
            var pad = function (n) { return n < 10 ? '0' + n : String(n); };
            return h > 0 ? (h + ':' + pad(m) + ':' + pad(s)) : (pad(m) + ':' + pad(s));
        },

        mountYouTube: function (videoId, rawUrl) {
            var self = this;
            var $stage = $('#aura-ac-media-stage');
            if (!videoId) {
                $stage.html('<div class="aura-ac-video-stage"><iframe src="' + esc(rawUrl) + '" allowfullscreen loading="lazy"></iframe></div>');
                return;
            }

            var holderId = 'aura-ac-yt-' + Date.now();
            var lesson = this.current && this.current.lesson;
            var lessonTitle = (lesson && lesson.title) ? lesson.title : 'Reproducir clase';
            var resumeSec = (lesson && lesson.progress && lesson.progress.last_position_sec)
                ? parseInt(lesson.progress.last_position_sec, 10) : 0;

            var shellHtml = '' +
                '<div class="aura-ac-video-stage aura-ac-yt-custom-wrap is-idle" id="aura-ac-yt-shell">' +
                    '<div class="aura-ac-yt-viewport">' +
                        '<div id="' + holderId + '"></div>' +
                    '</div>' +
                    '<div class="aura-ac-yt-pause-veil" id="aura-ac-yt-veil">' +
                        '<button type="button" class="aura-ac-yt-center-play" id="aura-ac-yt-center-btn" aria-label="Reproducir video">' +
                            '<span class="dashicons dashicons-controls-play"></span>' +
                        '</button>' +
                        '<div class="aura-ac-yt-veil-title">' + esc(lessonTitle) + '</div>' +
                    '</div>' +
                    '<div class="aura-ac-yt-shield" id="aura-ac-yt-shield" title="Clic para reproducir o pausar"></div>' +
                    '<div class="aura-ac-yt-controls" id="aura-ac-yt-controls">' +
                        '<button type="button" class="aura-ac-yt-btn" id="aura-ac-yt-play" aria-label="Reproducir o pausar">' +
                            '<span class="dashicons dashicons-controls-play"></span>' +
                        '</button>' +
                        '<span class="aura-ac-yt-time" id="aura-ac-yt-time">00:00 / 00:00</span>' +
                        '<input type="range" class="aura-ac-yt-seek" id="aura-ac-yt-seek" min="0" max="1000" value="0" aria-label="Progreso del video" />' +
                        '<div class="aura-ac-yt-vol-wrap">' +
                            '<button type="button" class="aura-ac-yt-btn" id="aura-ac-yt-mute" aria-label="Silenciar">' +
                                '<span class="dashicons dashicons-controls-volumeon"></span>' +
                            '</button>' +
                            '<input type="range" class="aura-ac-yt-vol" id="aura-ac-yt-vol" min="0" max="100" value="100" aria-label="Volumen" />' +
                        '</div>' +
                        '<select class="aura-ac-yt-speed" id="aura-ac-yt-speed" aria-label="Velocidad">' +
                            '<option value="0.75">0.75x</option>' +
                            '<option value="1" selected>1x</option>' +
                            '<option value="1.25">1.25x</option>' +
                            '<option value="1.5">1.5x</option>' +
                            '<option value="2">2x</option>' +
                        '</select>' +
                        '<button type="button" class="aura-ac-yt-btn" id="aura-ac-yt-fs" aria-label="Pantalla completa">' +
                            '<span class="dashicons dashicons-fullscreen-alt"></span>' +
                        '</button>' +
                    '</div>' +
                '</div>';

            $stage.html(shellHtml);

            var $shell = $('#aura-ac-yt-shell');
            var $playBtn = $('#aura-ac-yt-play');
            var $centerBtn = $('#aura-ac-yt-center-btn');
            var $shield = $('#aura-ac-yt-shield');
            var $seek = $('#aura-ac-yt-seek');
            var $time = $('#aura-ac-yt-time');
            var $mute = $('#aura-ac-yt-mute');
            var $vol = $('#aura-ac-yt-vol');
            var $speed = $('#aura-ac-yt-speed');
            var $fs = $('#aura-ac-yt-fs');

            var tracker = this.makeTracker();
            var player = null;
            var poll = null;
            var uiPoll = null;
            var idleTimer = null;
            var isReady = false;
            var isDraggingSeek = false;
            var destroyed = false;

            var setPlayIcons = function (playing) {
                var cls = playing ? 'dashicons dashicons-controls-pause' : 'dashicons dashicons-controls-play';
                $playBtn.find('.dashicons').attr('class', cls);
                $centerBtn.find('.dashicons').attr('class', cls);
            };

            var bumpActivity = function () {
                $shell.addClass('is-controls-visible');
                if (idleTimer) { clearTimeout(idleTimer); }
                if ($shell.hasClass('is-playing')) {
                    idleTimer = setTimeout(function () {
                        $shell.removeClass('is-controls-visible');
                    }, 2600);
                }
            };

            var syncUi = function () {
                if (destroyed || !player || !isReady || isDraggingSeek) { return; }
                try {
                    var cur = Number(player.getCurrentTime()) || 0;
                    var dur = Number(player.getDuration()) || 0;
                    $time.text(self.formatVideoTime(cur) + ' / ' + self.formatVideoTime(dur));
                    if (dur > 0) {
                        var pct = Math.min(1000, Math.max(0, Math.round((cur / dur) * 1000)));
                        $seek.val(pct);
                        $seek[0].style.setProperty('--ac-yt-pct', (pct / 10) + '%');
                    }
                } catch (e) { /* noop */ }
            };

            var togglePlay = function () {
                if (!player || !isReady) { return; }
                try {
                    var st = player.getPlayerState();
                    if (st === 1) {
                        player.pauseVideo();
                    } else {
                        player.playVideo();
                    }
                } catch (e) { /* noop */ }
                bumpActivity();
            };

            var toggleFullscreen = function () {
                var el = $shell[0];
                if (!el) { return; }
                var fsEl = document.fullscreenElement || document.webkitFullscreenElement;
                if (fsEl) {
                    if (document.exitFullscreen) { document.exitFullscreen(); }
                    else if (document.webkitExitFullscreen) { document.webkitExitFullscreen(); }
                } else {
                    if (el.requestFullscreen) { el.requestFullscreen(); }
                    else if (el.webkitRequestFullscreen) { el.webkitRequestFullscreen(); }
                }
            };

            // Bloquea clic derecho sobre el reproductor para ocultar opciones nativas de YouTube.
            $shell.on('contextmenu', function (e) { e.preventDefault(); });
            $shell.on('mousemove touchstart', bumpActivity);
            $playBtn.on('click', togglePlay);
            $centerBtn.on('click', togglePlay);
            $shield.on('click', togglePlay);
            $shield.on('dblclick', toggleFullscreen);
            $fs.on('click', toggleFullscreen);

            $seek.on('input', function () {
                isDraggingSeek = true;
                if (!player || !isReady) { return; }
                try {
                    var dur = Number(player.getDuration()) || 0;
                    var ratio = (Number($(this).val()) || 0) / 1000;
                    var targetSec = dur * ratio;
                    $seek[0].style.setProperty('--ac-yt-pct', (ratio * 100) + '%');
                    $time.text(self.formatVideoTime(targetSec) + ' / ' + self.formatVideoTime(dur));
                } catch (e) { /* noop */ }
            });
            $seek.on('change', function () {
                if (player && isReady) {
                    try {
                        var dur = Number(player.getDuration()) || 0;
                        var targetSec = dur * ((Number($(this).val()) || 0) / 1000);
                        player.seekTo(targetSec, true);
                        tracker.setPosition(targetSec);
                    } catch (e) { /* noop */ }
                }
                isDraggingSeek = false;
                bumpActivity();
            });

            $mute.on('click', function () {
                if (!player || !isReady) { return; }
                try {
                    if (player.isMuted()) {
                        player.unMute();
                        $mute.find('.dashicons').attr('class', 'dashicons dashicons-controls-volumeon');
                        $vol.val(player.getVolume() || 100);
                    } else {
                        player.mute();
                        $mute.find('.dashicons').attr('class', 'dashicons dashicons-controls-volumeoff');
                    }
                } catch (e) { /* noop */ }
                bumpActivity();
            });

            $vol.on('input', function () {
                if (!player || !isReady) { return; }
                var v = parseInt($(this).val(), 10) || 0;
                try {
                    if (v === 0) {
                        player.mute();
                        $mute.find('.dashicons').attr('class', 'dashicons dashicons-controls-volumeoff');
                    } else {
                        if (player.isMuted()) { player.unMute(); }
                        player.setVolume(v);
                        $mute.find('.dashicons').attr('class', 'dashicons dashicons-controls-volumeon');
                    }
                } catch (e) { /* noop */ }
            });

            $speed.on('change', function () {
                if (!player || !isReady) { return; }
                try { player.setPlaybackRate(parseFloat($(this).val()) || 1); } catch (e) { /* noop */ }
                bumpActivity();
            });

            var onFsChange = function () {
                var fsActive = !!(document.fullscreenElement || document.webkitFullscreenElement);
                $shell.toggleClass('is-fullscreen', fsActive);
                $fs.find('.dashicons').attr('class', fsActive ? 'dashicons dashicons-fullscreen-exit-alt' : 'dashicons dashicons-fullscreen-alt');
            };
            document.addEventListener('fullscreenchange', onFsChange);
            document.addEventListener('webkitfullscreenchange', onFsChange);

            var create = function () {
                if (destroyed || !document.getElementById(holderId)) { return; }
                player = new window.YT.Player(holderId, {
                    host: 'https://www.youtube-nocookie.com',
                    videoId: videoId,
                    playerVars: {
                        controls: 0,
                        modestbranding: 1,
                        rel: 0,
                        iv_load_policy: 3,
                        fs: 0,
                        disablekb: 1,
                        playsinline: 1,
                        cc_load_policy: 0,
                        origin: window.location.origin
                    },
                    events: {
                        onReady: function () {
                            if (destroyed) { return; }
                            isReady = true;
                            try {
                                var fEl = player.getIframe ? player.getIframe() : document.getElementById(holderId);
                                if (fEl) {
                                    fEl.setAttribute('tabindex', '-1');
                                    fEl.style.position = 'absolute';
                                    fEl.style.inset = '0';
                                    fEl.style.width = '100%';
                                    fEl.style.height = '100%';
                                }
                                var dur = Number(player.getDuration()) || 0;
                                if (resumeSec > 5 && dur > 10 && resumeSec < dur - 5) {
                                    player.seekTo(resumeSec, true);
                                }
                                syncUi();
                            } catch (e) { /* noop */ }
                            uiPoll = setInterval(syncUi, 500);
                        },
                        onStateChange: function (ev) {
                            if (destroyed) { return; }
                            var st = ev.data;
                            if (st === 1) {
                                $shell.removeClass('is-idle is-paused').addClass('is-playing');
                                setPlayIcons(true);
                                bumpActivity();
                                tracker.start();
                                if (!poll) {
                                    poll = setInterval(function () {
                                        try { tracker.setPosition(player.getCurrentTime()); } catch (e) { /* noop */ }
                                    }, 2000);
                                }
                            } else if (st === 2 || st === 3) {
                                if (st === 2) {
                                    $shell.removeClass('is-playing is-idle').addClass('is-paused is-controls-visible');
                                    setPlayIcons(false);
                                }
                                tracker.pause();
                                syncUi();
                            } else if (st === 0) {
                                $shell.removeClass('is-playing').addClass('is-paused is-controls-visible');
                                setPlayIcons(false);
                                tracker.pause();
                                syncUi();
                                self.autoCompleteOnEnd();
                            }
                        }
                    }
                });
                var f = document.getElementById(holderId);
                if (f) { f.style.position = 'absolute'; f.style.inset = '0'; f.style.width = '100%'; f.style.height = '100%'; }
            };

            if (window.YT && window.YT.Player) {
                create();
            } else {
                var prev = window.onYouTubeIframeAPIReady;
                window.onYouTubeIframeAPIReady = function () {
                    if (typeof prev === 'function') { try { prev(); } catch (e) { /* noop */ } }
                    create();
                };
                if (!document.querySelector('script[data-ac-src="yt"]')) {
                    var s = document.createElement('script');
                    s.src = 'https://www.youtube.com/iframe_api';
                    s.setAttribute('data-ac-src', 'yt');
                    document.head.appendChild(s);
                }
            }

            this.mediaCtl = {
                destroy: function () {
                    destroyed = true;
                    tracker.destroy();
                    if (poll) { clearInterval(poll); }
                    if (uiPoll) { clearInterval(uiPoll); }
                    if (idleTimer) { clearTimeout(idleTimer); }
                    document.removeEventListener('fullscreenchange', onFsChange);
                    document.removeEventListener('webkitfullscreenchange', onFsChange);
                    try { if (player && player.destroy) { player.destroy(); } } catch (e) { /* noop */ }
                }
            };
        },

        mountVimeo: function (videoId, rawUrl) {
            var self = this;
            var $stage = $('#aura-ac-media-stage');
            if (!videoId) {
                $stage.html('<div class="aura-ac-video-stage"><iframe src="' + esc(rawUrl) + '" allowfullscreen loading="lazy"></iframe></div>');
                return;
            }
            var src = 'https://player.vimeo.com/video/' + videoId + '?dnt=1';
            $stage.html('<div class="aura-ac-video-stage"><iframe id="aura-ac-vimeo-frame" src="' + esc(src) + '" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe></div>');

            var tracker = this.makeTracker();
            var player = null;

            this.loadScriptOnce('https://player.vimeo.com/api/player.js', '__acVimeoReady', function () {
                var frame = document.getElementById('aura-ac-vimeo-frame');
                if (!frame || !window.Vimeo || !window.Vimeo.Player) { return; }
                player = new window.Vimeo.Player(frame);
                player.on('play', function () { tracker.start(); });
                player.on('pause', function () { tracker.pause(); });
                player.on('timeupdate', function (d) { tracker.setPosition(d.seconds); });
                player.on('ended', function () { tracker.pause(); self.autoCompleteOnEnd(); });
            });

            this.mediaCtl = {
                destroy: function () {
                    tracker.destroy();
                    try { if (player && player.destroy) { player.destroy(); } } catch (e) { /* noop */ }
                }
            };
        },

        autoCompleteOnEnd: function () {
            var meta = this.getMeta(this.currentId);
            var canTrack = this.enrollmentId > 0 || (this.boot.accessMode === 'open' && AA.cfg.isLoggedIn);
            if (meta && !meta.is_completed && canTrack && this.current && this.current.lesson && this.current.lesson.item_type !== 'quiz' && this.current.lesson.item_type !== 'assignment') {
                this.completeLesson($('#aura-ac-complete-btn'), true);
            }
        },

        // ─────────────────────────────────────────────────────────
        // ADJUNTOS
        // ─────────────────────────────────────────────────────────
        renderAttachments: function (list) {
            var $btn = $('#aura-ac-tab-btn-attachments');
            if (!list || !list.length) {
                $btn.hide();
                $('#aura-ac-attachments-list').empty();
                return;
            }
            var html = '';
            list.forEach(function (a) {
                if (!a) { return; }
                var url = a.url || a.file_url || a.href || '';
                if (!/^https?:\/\//i.test(url) && url.charAt(0) !== '/') { return; }
                var name = a.title || a.name || a.filename || url.split('/').pop();
                html += '<a class="aura-ac-attachment-link" href="' + esc(url) + '" target="_blank" rel="noopener noreferrer" download><span>📎 ' + esc(name) + '</span><span>⬇</span></a>';
            });
            $('#aura-ac-attachments-list').html(html || '<p style="margin:0;color:var(--ac-text-muted);">Sin recursos.</p>');
            $btn.show();
        },

        // ─────────────────────────────────────────────────────────
        // PROGRESO Y COMPLETADO
        // ─────────────────────────────────────────────────────────
        applyProgress: function (res) {
            if (res.progress_pct !== undefined && res.progress_pct !== null) {
                var pct = Math.min(100, Math.max(0, parseFloat(res.progress_pct) || 0));
                $('#aura-ac-progress-bar').css('width', pct + '%');
                $('#aura-ac-progress-pct').text((Math.round(pct * 10) / 10) + '%');
                this.boot.progressPct = pct;
            }
            if (res.certificate) { this.showCertificate(res.certificate); }
            if (res.course_completed && !res.certificate) {
                $('#aura-ac-complete-course-btn').hide();
            }
            if (res.course_completed || (res.progress_pct !== undefined && parseFloat(res.progress_pct) >= 100)) {
                $('#aura-ac-cert-banner').show();
            }
        },

        showCertificate: function (cert) {
            if (!cert) { return; }
            $('#aura-ac-cert-meta').html('Certificado emitido · Folio: <strong>' + esc(cert.folio) + '</strong>');
            var html = '<a href="' + esc(cert.download_url) + '" target="_blank" rel="noopener" class="aura-ac-btn aura-ac-btn-emerald aura-ac-btn-sm">⬇ Descargar Certificado (PDF)</a>';
            if (cert.verify_url) {
                html += ' <a href="' + esc(cert.verify_url) + '" target="_blank" rel="noopener" class="aura-ac-btn aura-ac-btn-secondary aura-ac-btn-sm">🔍 Verificar QR</a>';
            }
            $('#aura-ac-cert-actions').html(html);
            $('#aura-ac-cert-banner').show();
        },

        markLessonDone: function (lessonId) {
            var meta = this.getMeta(lessonId);
            if (meta) { meta.is_completed = true; }
            var $b = $('#aura-ac-classroom-sidebar .aura-ac-sb-lesson-btn[data-lesson-id="' + lessonId + '"]');
            $b.addClass('is-completed');
            $b.find('.aura-ac-sb-status').attr('class', 'aura-ac-sb-status dashicons dashicons-yes-alt');
        },

        completeLesson: function ($btn, silent) {
            var self = this;
            var lessonId = this.currentId;
            if (!lessonId) { return; }
            setBusy($btn, true, S.loading);
            api('POST', '/player/lessons/' + lessonId + '/complete', { body: {} }).then(function (res) {
                if (res && res.enrollment_id) { self.enrollmentId = parseInt(res.enrollment_id, 10) || self.enrollmentId; }
                self.markLessonDone(lessonId);
                self.applyProgress(res);
                if (self.current && self.current.lesson && self.current.lesson.id === lessonId) {
                    $('#aura-ac-complete-btn').prop('disabled', true).html('✓ Completada');
                }
                toast(res.course_completed ? S.courseCompleted : S.lessonCompleted, 'success');
                self.refreshAccess();
                if (!silent && !res.course_completed) {
                    // avanzar automáticamente tras breve pausa
                    setTimeout(function () { if (self.currentId === lessonId) { self.go(1); } }, 900);
                }
            }).catch(function (err) {
                toast(err.message || S.error, 'error');
                setBusy($btn, false);
            });
        },

        completeCourse: function ($btn) {
            var self = this;
            setBusy($btn, true, S.loading);
            api('POST', '/player/courses/' + this.boot.courseId + '/complete', { body: {} }).then(function (res) {
                toast(res.message || S.courseCompleted, 'success');
                if (res.certificate) { self.showCertificate(res.certificate); }
                $('#aura-ac-progress-bar').css('width', '100%');
                $('#aura-ac-progress-pct').text('100%');
                if (!res.certificate) { $btn.remove(); }
            }).catch(function (err) {
                var d = (err.data && err.data.details) || null;
                var extra = '';
                if (d && typeof d === 'object') {
                    extra = ' (' + [
                        d.pending_lessons ? d.pending_lessons + ' lecciones' : '',
                        d.pending_quizzes ? d.pending_quizzes + ' quizzes' : '',
                        d.pending_assignments ? d.pending_assignments + ' tareas' : ''
                    ].filter(Boolean).join(', ') + ' pendientes)';
                }
                toast((err.message || S.error) + extra, 'warning');
                setBusy($btn, false);
            });
        },

        // Re-lee el temario para reflejar desbloqueos Drip y completados.
        refreshAccess: function () {
            var self = this;
            api('GET', '/player/course/' + this.boot.courseId).then(function (res) {
                var course = res.course || {};
                (course.sections || []).forEach(function (sec) {
                    (sec.lessons || []).forEach(function (l) {
                        var id = parseInt(l.id, 10);
                        var meta = self.getMeta(id);
                        var allowed = !!(l.drip_access && l.drip_access.allowed);
                        if (meta) { meta.allowed = allowed; meta.is_completed = !!l.is_completed; }
                        var $b = $('#aura-ac-classroom-sidebar .aura-ac-sb-lesson-btn[data-lesson-id="' + id + '"]');
                        $b.attr('data-allowed', allowed ? '1' : '0').toggleClass('is-locked', !allowed).toggleClass('is-completed', !!l.is_completed);
                        if (allowed) { $b.removeAttr('title'); }
                        var $ic = $b.find('.aura-ac-sb-status');
                        if (!allowed) { $ic.attr('class', 'aura-ac-sb-status dashicons dashicons-lock'); }
                        else if (l.is_completed) { $ic.attr('class', 'aura-ac-sb-status dashicons dashicons-yes-alt'); }
                        else if ($ic.hasClass('dashicons-lock')) { $ic.attr('class', 'aura-ac-sb-status dashicons dashicons-controls-play'); }
                    });
                });
                if (res.certificate) { self.showCertificate(res.certificate); }
                if (res.enrollment && res.enrollment.progress_pct !== undefined) {
                    self.applyProgress({ progress_pct: res.enrollment.progress_pct });
                }
            }).catch(function () { /* silencioso */ });
        },

        // ─────────────────────────────────────────────────────────
        // QUIZ RUNNER
        // ─────────────────────────────────────────────────────────
        clearQuizTimer: function () {
            if (this.quizTimer) { clearInterval(this.quizTimer); this.quizTimer = null; }
        },

        attemptStatusBadge: function (a) {
            if (a.status === 'pending_review') { return '<span class="aura-ac-badge aura-ac-badge-amber">En revisión</span>'; }
            if (a.status === 'in_progress') { return '<span class="aura-ac-badge aura-ac-badge-slate">Sin finalizar</span>'; }
            return a.is_passed
                ? '<span class="aura-ac-badge aura-ac-badge-emerald">Aprobado</span>'
                : '<span class="aura-ac-badge aura-ac-badge-red">No aprobado</span>';
        },

        renderQuizHome: function (res) {
            var quiz = res.quiz;
            var $root = $('#aura-ac-quiz-root');
            if (!quiz) {
                $root.html('<p style="margin:0;color:var(--ac-text-muted);">Este cuestionario aún no ha sido configurado.</p>');
                return;
            }
            this.quiz = quiz;
            var attempts = (res.attempts || []).filter(function (a) { return a.status !== 'in_progress'; });
            var used = attempts.length;
            var allowed = parseInt(quiz.attempts_allowed, 10) || 0;
            var remaining = allowed > 0 ? Math.max(0, allowed - used) : null;
            var qCount = (quiz.questions || []).length;

            var html = '<div class="aura-ac-quiz-header"><div><h3 style="margin:0;">' + esc(quiz.title) + '</h3>' +
                (quiz.description ? '<p style="margin:4px 0 0;color:var(--ac-text-muted);">' + esc(quiz.description) + '</p>' : '') + '</div></div>' +
                '<ul style="list-style:none;padding:0;margin:0 0 16px;display:flex;gap:10px;flex-wrap:wrap;">' +
                '<li class="aura-ac-badge aura-ac-badge-indigo">' + qCount + ' preguntas</li>' +
                '<li class="aura-ac-badge aura-ac-badge-slate">Aprobación: ' + esc(quiz.passing_grade) + '%</li>' +
                (quiz.time_limit_min > 0 ? '<li class="aura-ac-badge aura-ac-badge-amber">⏱ ' + esc(quiz.time_limit_min) + ' min</li>' : '') +
                '<li class="aura-ac-badge aura-ac-badge-slate">Intentos: ' + (allowed > 0 ? used + ' / ' + allowed : 'ilimitados') + '</li></ul>';

            if (attempts.length) {
                html += '<h4 style="margin:0 0 8px;">Tus intentos</h4><div class="aura-ac-table-wrap" style="margin-bottom:16px;"><table class="aura-ac-table"><thead><tr><th>#</th><th>Fecha</th><th>Nota</th><th>Estado</th></tr></thead><tbody>';
                attempts.forEach(function (a, i) {
                    html += '<tr><td>' + (attempts.length - i) + '</td><td>' + esc(a.finished_at || a.started_at) + '</td><td>' + esc(parseFloat(a.percentage).toFixed(1)) + '%</td><td>' + Player.attemptStatusBadge(a) + '</td></tr>';
                });
                html += '</tbody></table></div>';
            }

            var enrolled = this.enrollmentId > 0 || (this.boot.accessMode === 'open' && !!AA.cfg.isLoggedIn);
            if (!enrolled) {
                html += '<div class="aura-ac-notice aura-ac-notice--warning">Debes estar matriculado para presentar esta evaluación.</div>';
            } else if (qCount === 0) {
                html += '<div class="aura-ac-notice">El cuestionario no tiene preguntas todavía.</div>';
            } else if (remaining === 0) {
                html += '<div class="aura-ac-notice aura-ac-notice--error">Has alcanzado el máximo de intentos permitidos.</div>';
            } else {
                html += '<button type="button" id="aura-ac-quiz-start" class="aura-ac-btn aura-ac-btn-primary">' + (used ? 'Intentar de nuevo' : 'Comenzar cuestionario') + '</button>';
            }
            $root.html(html);
        },

        startQuiz: function ($btn) {
            var self = this;
            if (!this.quiz) { return; }
            setBusy($btn, true, S.loading);
            api('POST', '/quizzes/' + this.quiz.id + '/start', { body: {} }).then(function (attempt) {
                if (attempt && attempt.enrollment_id) {
                    self.enrollmentId = parseInt(attempt.enrollment_id, 10) || self.enrollmentId;
                }
                self.attempt = attempt;
                self.renderQuizForm(attempt);
            }).catch(function (err) {
                toast(err.message || S.error, 'error');
                setBusy($btn, false);
            });
        },

        shuffle: function (arr) {
            var a = arr.slice(), i, j, t;
            for (i = a.length - 1; i > 0; i--) {
                j = Math.floor(Math.random() * (i + 1));
                t = a[i]; a[i] = a[j]; a[j] = t;
            }
            return a;
        },

        renderQuestion: function (q, idx) {
            var self = this;
            var type = q.question_type;
            var name = 'q_' + q.id;
            var answers = q.answers || [];
            var html = '<div class="aura-ac-quiz-question" data-qid="' + q.id + '" data-type="' + esc(type) + '">' +
                '<div style="font-weight:700;margin-bottom:4px;">' + (idx + 1) + '. ' + (q.question_title || '') + ' <span style="font-weight:500;font-size:0.76rem;color:var(--ac-text-muted);">(' + esc(q.points) + ' pts)</span></div>' +
                (q.question_description ? '<div style="color:var(--ac-text-muted);font-size:0.86rem;margin-bottom:6px;">' + q.question_description + '</div>' : '');

            if (type === 'single_choice' || type === 'true_false') {
                answers.forEach(function (a) {
                    html += '<label class="aura-ac-quiz-option"><input type="radio" name="' + name + '" value="' + a.id + '" /> <span>' + esc(a.answer_title) + '</span></label>';
                });
            } else if (type === 'multiple_choice') {
                answers.forEach(function (a) {
                    html += '<label class="aura-ac-quiz-option"><input type="checkbox" name="' + name + '" value="' + a.id + '" /> <span>' + esc(a.answer_title) + '</span></label>';
                });
            } else if (type === 'fill_blank' || type === 'short_answer') {
                html += '<input type="text" class="aura-ac-input" name="' + name + '" autocomplete="off" placeholder="Tu respuesta" />';
            } else if (type === 'open_ended') {
                html += '<textarea class="aura-ac-textarea" name="' + name + '" rows="4" placeholder="Escribe tu respuesta…"></textarea>';
            } else if (type === 'matching') {
                var seenOpt = {};
                var rawOpts = answers.map(function (a) { return a.answer_match || ''; }).filter(function (o) {
                    if (!o || seenOpt[o]) { return false; }
                    seenOpt[o] = true;
                    return true;
                });
                var options = this.shuffle(rawOpts);
                answers.forEach(function (a) {
                    html += '<div class="aura-ac-matching-row"><span>' + esc(a.answer_title) + '</span><select class="aura-ac-select" data-aid="' + a.id + '"><option value="">— Selecciona —</option>' +
                        options.map(function (o) { return '<option value="' + esc(o) + '">' + esc(o) + '</option>'; }).join('') + '</select></div>';
                });
            } else if (type === 'ordering') {
                html += '<div class="aura-ac-ordering-list" style="margin-top:6px;">' +
                    this.shuffle(answers).map(function (a) {
                        return '<div class="aura-ac-ordering-row" data-aid="' + a.id + '"><span>' + esc(a.answer_title) + '</span>' +
                            '<span style="display:flex;gap:4px;"><button type="button" class="aura-ac-btn aura-ac-btn-ghost aura-ac-btn-sm aura-ac-order-up" aria-label="Subir">▲</button>' +
                            '<button type="button" class="aura-ac-btn aura-ac-btn-ghost aura-ac-btn-sm aura-ac-order-down" aria-label="Bajar">▼</button></span></div>';
                    }).join('') + '</div>';
            }
            html += '</div>';
            return html;
        },

        renderQuizForm: function (attempt) {
            var self = this;
            var quiz = attempt.quiz || this.quiz;
            var questions = quiz.questions || [];
            var limitSec = (attempt.remaining_seconds !== undefined && attempt.remaining_seconds !== null)
                ? Math.max(1, parseInt(attempt.remaining_seconds, 10) || 0)
                : (parseInt(quiz.time_limit_min, 10) || 0) * 60;

            var html = '<div class="aura-ac-quiz-header"><h3 style="margin:0;">' + esc(quiz.title) + '</h3>' +
                (limitSec > 0 ? '<span class="aura-ac-quiz-timer" id="aura-ac-quiz-timer">⏱ <span>--:--</span></span>' : '') + '</div>' +
                '<form id="aura-ac-quiz-form" onsubmit="return false;">';
            questions.forEach(function (q, i) { html += self.renderQuestion(q, i); });
            html += '</form><div style="display:flex;justify-content:flex-end;"><button type="button" id="aura-ac-quiz-submit" class="aura-ac-btn aura-ac-btn-primary">Enviar respuestas</button></div>';
            $('#aura-ac-quiz-root').html(html);
            this.switchTab('quiz');

            this.clearQuizTimer();
            if (limitSec > 0) {
                var endAt = Date.now() + limitSec * 1000;
                var tick = function () {
                    var left = Math.max(0, Math.round((endAt - Date.now()) / 1000));
                    var m = Math.floor(left / 60), s = left % 60;
                    $('#aura-ac-quiz-timer span').text((m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s);
                    if (left <= 0) {
                        self.clearQuizTimer();
                        toast(S.timeUp, 'warning');
                        self.submitQuiz(true);
                    }
                };
                tick();
                this.quizTimer = setInterval(tick, 1000);
            }
        },

        collectAnswers: function () {
            var answers = {};
            $('#aura-ac-quiz-form .aura-ac-quiz-question').each(function () {
                var $q = $(this), qid = $q.data('qid'), type = $q.data('type'), name = 'q_' + qid;
                if (type === 'single_choice' || type === 'true_false') {
                    var v = $q.find('input[name="' + name + '"]:checked').val();
                    answers[qid] = v ? parseInt(v, 10) : 0;
                } else if (type === 'multiple_choice') {
                    answers[qid] = $q.find('input[name="' + name + '"]:checked').map(function () { return parseInt(this.value, 10); }).get();
                } else if (type === 'matching') {
                    var map = {};
                    $q.find('select[data-aid]').each(function () { map[$(this).data('aid')] = $(this).val(); });
                    answers[qid] = map;
                } else if (type === 'ordering') {
                    answers[qid] = $q.find('.aura-ac-ordering-row').map(function () { return parseInt($(this).data('aid'), 10); }).get();
                } else {
                    answers[qid] = $q.find('input[name="' + name + '"], textarea[name="' + name + '"]').val() || '';
                }
            });
            return answers;
        },

        submitQuiz: function (auto) {
            var self = this;
            if (!this.attempt || this.submitting) { return; }
            if (!auto) {
                confirmQuizDialog(S.quizSubmitConfirm || '¿Enviar respuestas?', function () {
                    self.submitQuiz(true);
                });
                return;
            }
            this.submitting = true;
            this.clearQuizTimer();
            var $btn = $('#aura-ac-quiz-submit');
            setBusy($btn, true, S.loading);

            api('POST', '/attempts/' + this.attempt.id + '/submit', { body: { answers: this.collectAnswers() } }).then(function (res) {
                var attemptQuiz = (self.attempt && self.attempt.quiz) || self.quiz || {};
                self.attempt = null;
                self.submitting = false;
                self.renderQuizResult(res, attemptQuiz);
                var a = res.attempt || {};
                if (res.enrollment && res.enrollment.progress_pct !== undefined) {
                    self.applyProgress({ progress_pct: res.enrollment.progress_pct, course_completed: res.enrollment.status === 'completed' });
                }
                if (a.status === 'graded' && a.is_passed) {
                    self.markLessonDone(self.currentId);
                    self.refreshAccess();
                }
            }).catch(function (err) {
                self.submitting = false;
                toast(err.message || S.error, 'error');
                setBusy($btn, false);
            });
        },

        renderQuizResult: function (res, attemptQuiz) {
            var a = res.attempt || {};
            var pending = a.status === 'pending_review';
            var passed = !!a.is_passed;
            var cls = pending ? 'aura-ac-notice--warning' : (passed ? 'aura-ac-notice--success' : 'aura-ac-notice--error');
            var title = pending ? 'Enviado — pendiente de revisión docente' : (passed ? '¡Aprobaste el cuestionario!' : 'No alcanzaste la nota mínima');

            var html = '<div class="aura-ac-notice ' + cls + '" style="margin-bottom:16px;"><div>' +
                '<div style="font-weight:800;font-size:1.1rem;">' + esc(title) + '</div>' +
                '<div>Resultado: <strong>' + esc((parseFloat(a.percentage) || 0).toFixed(1)) + '%</strong> (' + esc(a.earned_marks) + ' / ' + esc(a.total_marks) + ' pts)' +
                (this.quiz ? ' · Nota mínima: ' + esc(this.quiz.passing_grade) + '%' : '') + '</div></div></div>';

            if (res.show_answers && a.answers) {
                var details = a.answers, quiz = attemptQuiz || this.quiz || {};
                html += '<h4 style="margin:0 0 8px;">Detalle por pregunta</h4>';
                (quiz.questions || []).forEach(function (q, i) {
                    var d = details[q.id] || details[String(q.id)];
                    if (!d) { return; }
                    var ok = !!d.is_correct, manual = !!d.needs_manual;
                    html += '<div class="aura-ac-quiz-option ' + (manual ? '' : (ok ? 'is-correct' : 'is-wrong')) + '" style="cursor:default;display:block;">' +
                        '<strong>' + (i + 1) + '.</strong> ' + (q.question_title || '') +
                        '<div style="font-size:0.82rem;margin-top:4px;" class="' + (ok ? 'aura-ac-quiz-feedback--ok' : 'aura-ac-quiz-feedback--bad') + '">' +
                        (manual ? 'Pendiente de revisión' : (ok ? '✓ Correcta' : '✗ Incorrecta')) + ' · ' + esc(d.earned_points) + ' / ' + esc(d.max_points) + ' pts</div></div>';
                });
            }

            var attemptsAllowed = this.quiz ? parseInt(this.quiz.attempts_allowed, 10) || 0 : 0;
            html += '<div style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap;">' +
                '<button type="button" class="aura-ac-btn aura-ac-btn-secondary" id="aura-ac-quiz-reload">Ver intentos</button>' +
                (passed ? '<button type="button" class="aura-ac-btn aura-ac-btn-primary" id="aura-ac-quiz-next">Siguiente lección →</button>' : '') + '</div>';
            $('#aura-ac-quiz-root').html(html);

            var self = this;
            $('#aura-ac-quiz-reload').on('click', function () { self.openLesson(self.currentId); });
            $('#aura-ac-quiz-next').on('click', function () { self.go(1); });
            void attemptsAllowed;
        },

        // ─────────────────────────────────────────────────────────
        // TAREAS
        // ─────────────────────────────────────────────────────────
        submissionStatus: function (st) {
            var map = {
                submitted: ['aura-ac-badge-amber', 'Entregada — pendiente de revisión'],
                passed: ['aura-ac-badge-emerald', 'Aprobada'],
                failed: ['aura-ac-badge-red', 'No aprobada'],
                retry: ['aura-ac-badge-amber', 'Debes corregir y reenviar']
            };
            var m = map[st] || ['aura-ac-badge-slate', st];
            return '<span class="aura-ac-badge ' + m[0] + '">' + esc(m[1]) + '</span>';
        },

        renderAssignment: function (res) {
            var subs = res.submissions || [];
            var html = '';
            var passed = false;

            if (subs.length) {
                html += '<h4 style="margin:0 0 10px;">Tus entregas</h4>';
                subs.forEach(function (s) {
                    if (s.status === 'passed') { passed = true; }
                    html += '<div class="aura-ac-submission-item"><div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;align-items:center;">' +
                        '<span style="font-size:0.82rem;color:var(--ac-text-muted);">' + esc(s.submitted_at) + '</span>' + Player.submissionStatus(s.status) + '</div>';
                    if (s.content_text) { html += '<div style="margin-top:8px;white-space:pre-wrap;">' + esc(s.content_text) + '</div>'; }
                    (s.files || []).forEach(function (f) {
                        html += '<a class="aura-ac-attachment-link" target="_blank" rel="noopener" href="' + esc(f.download_url) + '" style="margin-top:8px;"><span>📎 ' + esc(f.original_filename || 'Archivo') + '</span><span>' + esc(f.size_human || '') + '</span></a>';
                    });
                    if (s.score !== null && s.score !== undefined) {
                        html += '<div style="margin-top:8px;"><strong>Nota:</strong> ' + esc(s.score) + ' / ' + esc(s.max_score) + '</div>';
                    }
                    if (s.feedback) {
                        html += '<div style="margin-top:6px;padding:8px 10px;border-radius:8px;background:var(--ac-primary-bg);"><strong>Retroalimentación:</strong> ' + esc(s.feedback) + '</div>';
                    }
                    html += '</div>';
                });
            }

            if (this.enrollmentId <= 0 && !(this.boot.accessMode === 'open' && !!AA.cfg.isLoggedIn)) {
                html += '<div class="aura-ac-notice aura-ac-notice--warning">Debes estar matriculado para entregar esta tarea.</div>';
            } else if (passed) {
                html += '<div class="aura-ac-notice aura-ac-notice--success">Tarea aprobada. ¡Buen trabajo!</div>';
            } else {
                var maxMb = parseInt(AA.cfg.maxUploadMb, 10) || 10;
                html += '<h4 style="margin:14px 0 8px;">' + (subs.length ? 'Enviar nueva entrega' : 'Entregar tarea') + '</h4>' +
                    '<form id="aura-ac-assignment-form" style="display:flex;flex-direction:column;gap:10px;">' +
                    '<textarea id="aura-ac-assignment-text" class="aura-ac-textarea" rows="5" placeholder="Escribe tu respuesta o comentarios (opcional si adjuntas archivos)…"></textarea>' +
                    '<input type="file" id="aura-ac-assignment-files" class="aura-ac-input" multiple />' +
                    '<small style="color:var(--ac-text-muted);">Máx. ' + maxMb + ' MB por archivo (PDF, Office, imágenes, ZIP, audio/vídeo).</small>' +
                    '<div><button type="submit" class="aura-ac-btn aura-ac-btn-primary">Enviar tarea</button></div></form>';
            }
            $('#aura-ac-assignment-root').html(html);
        },

        submitAssignment: function ($form) {
            var self = this;
            var text = $.trim($('#aura-ac-assignment-text').val());
            var input = document.getElementById('aura-ac-assignment-files');
            var files = input ? input.files : [];
            if (!text && (!files || !files.length)) {
                toast(S.uploadRequired, 'warning');
                return;
            }
            var fd = new FormData();
            fd.append('content_text', text);
            for (var i = 0; i < files.length; i++) { fd.append('files[]', files[i]); }

            var $btn = $form.find('button[type="submit"]');
            setBusy($btn, true, S.loading);
            api('POST', '/lessons/' + this.currentId + '/submit', { formData: fd }).then(function (res) {
                if (res && res.submission && res.submission.enrollment_id) {
                    self.enrollmentId = parseInt(res.submission.enrollment_id, 10) || self.enrollmentId;
                }
                toast(res.message || S.submissionSaved, 'success');
                self.openLesson(self.currentId);
            }).catch(function (err) {
                toast(err.message || S.error, 'error');
                setBusy($btn, false);
            });
        },

        // ─────────────────────────────────────────────────────────
        // Q&A POR LECCIÓN
        // ─────────────────────────────────────────────────────────
        renderQna: function (items) {
            var html = '';
            if (!items.length) {
                html = '<p style="color:var(--ac-text-muted);margin:0;">Aún no hay preguntas en esta lección. ¡Sé el primero en preguntar!</p>';
            } else {
                items.forEach(function (q) {
                    html += '<div class="aura-ac-qna-item"><div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;">' +
                        '<strong>' + esc(q.user_name || 'Estudiante') + '</strong>' +
                        (q.is_resolved ? '<span class="aura-ac-badge aura-ac-badge-emerald">Resuelta</span>' : '<span class="aura-ac-badge aura-ac-badge-amber">Abierta</span>') + '</div>' +
                        '<p style="margin:6px 0;white-space:pre-wrap;">' + esc(q.message) + '</p>';
                    if (q.replies && q.replies.length) {
                        html += '<div class="aura-ac-qna-replies">';
                        q.replies.forEach(function (r) {
                            html += '<div><strong style="font-size:0.86rem;">' + esc(r.user_name || '') + '</strong><div style="white-space:pre-wrap;">' + esc(r.message) + '</div></div>';
                        });
                        html += '</div>';
                    }
                    html += '<form class="aura-ac-qna-reply-form" data-id="' + q.id + '" style="margin-top:10px;display:flex;gap:6px;">' +
                        '<input type="text" class="aura-ac-input" placeholder="Responder…" required />' +
                        '<button type="submit" class="aura-ac-btn aura-ac-btn-secondary aura-ac-btn-sm">Enviar</button></form></div>';
                });
            }
            $('#aura-ac-qna-list').html(html);
        },

        reloadQna: function () {
            var self = this;
            api('GET', '/qna', { params: { course_id: this.boot.courseId, lesson_id: this.currentId } }).then(function (res) {
                self.renderQna(res.items || []);
            }).catch(function () { /* noop */ });
        },

        postQna: function ($form) {
            var self = this;
            var $ta = $('#aura-ac-qna-message');
            var msg = $.trim($ta.val());
            if (!msg) { return; }
            var $btn = $form.find('button[type="submit"]');
            setBusy($btn, true, S.loading);
            api('POST', '/qna', { body: { course_id: this.boot.courseId, lesson_id: this.currentId, parent_id: 0, message: msg } }).then(function () {
                toast(S.qnaPosted, 'success');
                $ta.val('');
                self.reloadQna();
            }).catch(function (err) {
                toast(err.message || S.error, 'error');
            }).then(function () { setBusy($btn, false); });
        },

        postQnaReply: function ($form) {
            var self = this;
            var $in = $form.find('input[type="text"]');
            var msg = $.trim($in.val());
            if (!msg) { return; }
            api('POST', '/qna', { body: { course_id: this.boot.courseId, lesson_id: this.currentId, parent_id: parseInt($form.data('id'), 10), message: msg } }).then(function () {
                toast(S.qnaPosted, 'success');
                self.reloadQna();
            }).catch(function (err) { toast(err.message || S.error, 'error'); });
        }
    };

    $(function () { Player.init(); });

    window.AuraAcademyPlayer = Player;

})(jQuery);
