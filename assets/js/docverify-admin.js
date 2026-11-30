/**
 * JS Admin — Validación Documental (Subida PDF, SHA-256 en navegador, Modales Item 26, Settings)
 */
(function ($) {
    'use strict';

    var cfg = window.auraDocVerify || { ajaxurl: '', nonce: '', i18n: {} };
    var currentDetailId = 0;

    function toast(msg, type) {
        if (typeof AuraUI !== 'undefined' && typeof AuraUI.showToast === 'function') {
            AuraUI.showToast(msg, type || 'info');
        } else {
            window.alert(msg);
        }
    }

    function escHtml(str) {
        return $('<div>').text(String(str || '')).html();
    }

    function copyText(text, successMsg) {
        if (!text) return;
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            navigator.clipboard.writeText(text).then(function () {
                toast(successMsg || cfg.i18n.copied || 'Copiado', 'success');
            });
            return;
        }
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.cssText = 'position:fixed;left:-9999px;';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
        toast(successMsg || cfg.i18n.copied || 'Copiado', 'success');
    }

    function computeFileSha256(file, cb) {
        if (!file || !window.crypto || !window.crypto.subtle) {
            cb('');
            return;
        }
        var reader = new FileReader();
        reader.onload = function (ev) {
            window.crypto.subtle.digest('SHA-256', ev.target.result).then(function (hashBuf) {
                var arr = Array.from(new Uint8Array(hashBuf));
                var hex = arr.map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
                cb(hex);
            }).catch(function () { cb(''); });
        };
        reader.readAsArrayBuffer(file);
    }

    function showModal(id, opts) {
        if (typeof AuraUI !== 'undefined' && typeof AuraUI.openModal === 'function') {
            AuraUI.openModal(id, opts || {});
        } else {
            $('#' + id).css('display', 'flex').addClass('active is-active');
        }
    }

    function closeModal(id) {
        if (typeof AuraUI !== 'undefined' && typeof AuraUI.closeModal === 'function') {
            AuraUI.closeModal(id);
        } else {
            $('#' + id).removeClass('active is-active').hide();
        }
    }

    function renderDetailModalBody(d) {
        var i18n = cfg.i18n || {};
        var hasPdf = d.has_original_pdf !== false && !!d.sha256_original;
        var statusBadge = d.effective_status === 'active'
            ? '<span class="badge badge-traffic-success"><span class="traffic-dot traffic-dot-success"></span> ' + escHtml(i18n.statusActive || 'Vigente') + '</span>'
            : (d.effective_status === 'pending_pdf'
                ? '<span class="badge badge-traffic-info"><span class="traffic-dot traffic-dot-info"></span> ' + escHtml(i18n.statusPendingPdf || 'Folio Reservado (Sin PDF)') + '</span>'
                : (d.effective_status === 'expired'
                    ? '<span class="badge badge-traffic-warning"><span class="traffic-dot traffic-dot-warning"></span> ' + escHtml(i18n.statusExpired || 'Expirado') + '</span>'
                    : '<span class="badge badge-traffic-danger"><span class="traffic-dot traffic-dot-danger"></span> ' + escHtml(i18n.statusRevoked || 'Revocado') + '</span>'));

        var driveBadge = !hasPdf
            ? '<span class="badge badge-slate badge-sm">📝 ' + escHtml(i18n.reservedNoPdf || 'Reserva Previa a Firma') + '</span>'
            : (d.storage_driver === 'google_drive'
                ? '<span class="badge badge-cyan badge-sm">☁️ ' + escHtml(i18n.drivePrivate || 'Google Drive (Privado)') + '</span>'
                : '<span class="badge badge-slate badge-sm">🔒 ' + escHtml(i18n.localVault || 'Almacenamiento Local') + '</span>');

        var html = '<div class="aura-dv-modal-hero">';
        html += '<div class="aura-dv-modal-qr-box">' +
                '<img src="' + escHtml(d.qr_preview_url) + '" alt="QR ' + escHtml(d.folio) + '">' +
                '<div style="display:flex;gap:6px;justify-content:center;flex-wrap:wrap;">' +
                '<a class="btn btn-secondary btn-sm" href="' + escHtml(d.download_qr_png_url) + '">PNG</a>' +
                '<a class="btn btn-secondary btn-sm" href="' + escHtml(d.download_qr_svg_url) + '">SVG</a>' +
                '</div>' +
                '</div>';

        html += '<div>' +
                '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px;">' +
                    '<span class="badge badge-blue">' + escHtml(d.folio) + '</span>' +
                    statusBadge + ' ' + driveBadge +
                '</div>' +
                '<h3 style="margin:0 0 10px;font-size:16px;">' + escHtml(d.title_subject) + '</h3>' +
                '<div class="aura-dv-modal-specs">' +
                    '<div class="aura-dv-spec-box"><small>' + escHtml(i18n.verifCode || 'Código de Verificación') + '</small><strong><code>' + escHtml(d.verification_code) + '</code></strong></div>' +
                    '<div class="aura-dv-spec-box"><small>' + escHtml(i18n.holderLabel || 'Titular / Invitado') + '</small><strong>' + escHtml(d.holder_name) + (d.holder_doc_masked ? ' (' + escHtml((d.holder_doc_type_label ? d.holder_doc_type_label + ': ' : '') + d.holder_doc_masked) + ')' : '') + '</strong></div>' +
                    '<div class="aura-dv-spec-box"><small>' + escHtml(i18n.recipientLabel || 'Entidad Destinataria') + '</small><strong>' + escHtml(d.recipient_entity || '—') + (d.recipient_country ? ' · ' + escHtml(d.recipient_country) : '') + '</strong></div>' +
                    (d.stay_address ? '<div class="aura-dv-spec-box"><small>' + escHtml(i18n.stayLabel || 'Lugar de Estadía / Respaldo') + '</small><strong>' + escHtml(d.stay_address) + '</strong></div>' : '') +
                    '<div class="aura-dv-spec-box"><small>' + escHtml(i18n.signerLabel || 'Firmante Autorizado') + '</small><strong>' + escHtml((d.signer_name || '—') + (d.signer_title ? ' — ' + d.signer_title : '')) + '</strong></div>' +
                    '<div class="aura-dv-spec-box"><small>' + escHtml(i18n.validityLabel || 'Emisión / Vigencia') + '</small><strong>' + escHtml(d.issued_at) + ' → ' + escHtml(d.expires_at || i18n.noExpiration || 'Sin vencimiento') + '</strong></div>' +
                    '<div class="aura-dv-spec-box"><small>' + escHtml(i18n.publicQueries || 'Consultas Públicas') + '</small><strong>' + escHtml(String(d.verified_count || 0)) + '</strong></div>' +
                '</div>';

        if (d.revoke_reason) {
            html += '<div class="alert-card alert-danger" style="margin-top:12px;"><span class="alert-icon">⚠️</span><div><div class="alert-title">' + escHtml(i18n.revokeReasonTitle || 'Motivo de revocación') + '</div><p style="margin:3px 0 0;">' + escHtml(d.revoke_reason) + '</p></div></div>';
        }

        html += '<div class="aura-dv-spec-box" style="margin-top:10px;">' +
                '<small>' + escHtml(i18n.publicUrlLabel || 'URL Pública de Verificación') + '</small>' +
                '<div class="aura-dv-inline-copy" style="margin-top:4px;">' +
                '<code style="font-size:11.5px;word-break:break-all;">' + escHtml(d.verify_url) + '</code>' +
                '<button type="button" class="btn btn-secondary btn-sm aura-dv-copy-btn" data-copy="' + escHtml(d.verify_url) + '">' + escHtml(i18n.copyUrl || 'Copiar URL') + '</button>' +
                '<a href="' + escHtml(d.verify_url) + '" target="_blank" rel="noopener noreferrer" class="btn btn-glass btn-sm">' + escHtml(i18n.openLink || 'Abrir') + '</a>' +
                '</div></div>';

        if (hasPdf) {
            html += '<div class="aura-dv-spec-box" style="margin-top:10px;">' +
                    '<small>' + escHtml(i18n.shaOrigLabel || 'SHA-256 PDF Original') + '</small>' +
                    '<code style="font-size:11px;word-break:break-all;">' + escHtml(d.sha256_original || '—') + '</code>' +
                    (d.sha256_stamped ? '<small style="margin-top:6px;">' + escHtml(i18n.shaStampLabel || 'SHA-256 PDF Sellado / Anexo') + '</small><code style="font-size:11px;word-break:break-all;">' + escHtml(d.sha256_stamped) + '</code>' : '') +
                    '</div>';
        }

        html += '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">' +
                (hasPdf ? '<a href="' + escHtml(d.download_original_url) + '" class="btn btn-secondary btn-sm"><span class="dashicons dashicons-download"></span> ' + escHtml(i18n.dlOrigBtn || 'Descargar PDF Original') + '</a>' : '') +
                (d.has_stamped_pdf ? '<a href="' + escHtml(d.download_stamped_url) + '" class="btn btn-primary btn-shimmer btn-sm"><span class="dashicons dashicons-shield"></span> ' + escHtml(i18n.dlStampBtn || 'Descargar PDF Certificado / Anexo') + '</a>' : '') +
                (d.download_cert_sheet_url ? '<a href="' + escHtml(d.download_cert_sheet_url) + '" class="btn btn-secondary btn-sm">🖨️ ' + escHtml(i18n.dlCertSheetBtn || 'Hoja de Certificación (Original Físico)') + '</a>' : '') +
                (!hasPdf && d.edit_url ? '<a href="' + escHtml(d.edit_url) + '" class="btn btn-primary btn-shimmer btn-sm">📤 ' + escHtml(i18n.attachPdfBtn || 'Subir PDF Firmado Definitivo') + '</a>' : '') +
                '</div>';

        html += '</div></div>';
        return html;
    }

    function openDetailModal(docId) {
        currentDetailId = parseInt(docId, 10) || 0;
        if (!currentDetailId) return;

        $('#aura-docverify-detail-body').html('');
        $('#aura-dv-btn-open-revoke, #aura-dv-btn-reactivate').hide();
        showModal('aura-docverify-detail-modal', { async: true });

        $.post(cfg.ajaxurl, {
            action: 'aura_docverify_get_detail',
            nonce: cfg.nonce,
            id: currentDetailId
        }, function (res) {
            if (!res || !res.success) {
                if (typeof AuraUI !== 'undefined' && AuraUI.hideModalSkeleton) {
                    AuraUI.hideModalSkeleton('aura-docverify-detail-modal');
                }
                closeModal('aura-docverify-detail-modal');
                toast((res && res.data && res.data.message) ? res.data.message : cfg.i18n.error, 'error');
                return;
            }
            var d = res.data;
            $('#aura-docverify-detail-body').html(renderDetailModalBody(d));
            if (d.effective_status === 'revoked') {
                $('#aura-dv-btn-reactivate').show();
            } else {
                $('#aura-dv-btn-open-revoke').show();
            }
            if (typeof AuraUI !== 'undefined' && AuraUI.hideModalSkeleton) {
                AuraUI.hideModalSkeleton('aura-docverify-detail-modal');
            }
        }).fail(function () {
            if (typeof AuraUI !== 'undefined' && AuraUI.hideModalSkeleton) {
                AuraUI.hideModalSkeleton('aura-docverify-detail-modal');
            }
            closeModal('aura-docverify-detail-modal');
            toast(cfg.i18n.error, 'error');
        });
    }

    $(function () {
        // Expandir Child Rows (+ / -)
        $(document).on('click', '.aura-dv-row-toggle', function () {
            var $btn = $(this);
            var id = $btn.data('id');
            var $child = $('.aura-dv-child-row[data-parent-id="' + id + '"]');
            var isOpen = $child.is(':visible');
            $child.toggle(!isOpen);
            $btn.text(isOpen ? '+' : '−').attr('aria-expanded', isOpen ? 'false' : 'true');
        });

        // Copiar textos
        $(document).on('click', '.aura-dv-copy-btn', function () {
            copyText($(this).data('copy'), cfg.i18n.copied);
        });

        // Abrir modal de detalle/QR
        $(document).on('click', '.aura-dv-open-detail', function () {
            openDetailModal($(this).data('id'));
        });

        // Auto-abrir modal tras crear un documento nuevo (?created=ID)
        var createdId = parseInt($('#aura-docverify-list-page').data('createdId'), 10) || 0;
        if (createdId > 0) {
            openDetailModal(createdId);
        }

        // Protección anti-cierre en 2 fases + Escape en ambos modales
        var _backdropDown = {};
        $(document).on('mousedown', '#aura-docverify-detail-modal, #aura-docverify-revoke-modal', function (e) {
            _backdropDown[this.id] = (e.target === this);
        });
        $(document).on('click', '#aura-docverify-detail-modal, #aura-docverify-revoke-modal', function (e) {
            if (_backdropDown[this.id] && e.target === this) {
                closeModal(this.id);
            }
            _backdropDown[this.id] = false;
        });
        $(document).on('click', '#aura-docverify-detail-modal .aura-modal-close, #aura-docverify-detail-modal .aura-dv-modal-close-btn', function () {
            closeModal('aura-docverify-detail-modal');
        });
        $(document).on('click', '#aura-docverify-revoke-modal .aura-modal-close, #aura-docverify-revoke-modal .aura-dv-modal-close-btn', function () {
            closeModal('aura-docverify-revoke-modal');
        });
        $(document).on('keydown', function (e) {
            if (e.key === 'Escape') {
                if ($('#aura-docverify-revoke-modal').is(':visible')) {
                    closeModal('aura-docverify-revoke-modal');
                } else if ($('#aura-docverify-detail-modal').is(':visible')) {
                    closeModal('aura-docverify-detail-modal');
                }
            }
        });

        // Revocación / Reactivación / Eliminación
        $(document).on('click', '#aura-dv-btn-open-revoke', function () {
            $('#aura-dv-revoke-id').val(currentDetailId);
            $('#aura-dv-revoke-reason').val('');
            showModal('aura-docverify-revoke-modal');
        });

        $(document).on('submit', '#aura-docverify-revoke-form', function (e) {
            e.preventDefault();
            var reason = $.trim($('#aura-dv-revoke-reason').val() || '');
            if (!reason) {
                toast(cfg.i18n.needRevokeReason, 'error');
                return;
            }
            $.post(cfg.ajaxurl, {
                action: 'aura_docverify_revoke',
                nonce: cfg.nonce,
                id: $('#aura-dv-revoke-id').val(),
                reason: reason
            }, function (res) {
                if (res && res.success) {
                    toast(res.data.message, 'success');
                    window.location.reload();
                } else {
                    toast((res && res.data && res.data.message) ? res.data.message : cfg.i18n.error, 'error');
                }
            });
        });

        $(document).on('click', '#aura-dv-btn-reactivate', function () {
            if (!window.confirm(cfg.i18n.confirmReact)) return;
            $.post(cfg.ajaxurl, {
                action: 'aura_docverify_reactivate',
                nonce: cfg.nonce,
                id: currentDetailId
            }, function (res) {
                if (res && res.success) {
                    toast(res.data.message, 'success');
                    window.location.reload();
                } else {
                    toast((res && res.data && res.data.message) ? res.data.message : cfg.i18n.error, 'error');
                }
            });
        });

        $(document).on('click', '#aura-dv-btn-delete', function () {
            if (!window.confirm(cfg.i18n.confirmDelete)) return;
            $.post(cfg.ajaxurl, {
                action: 'aura_docverify_delete',
                nonce: cfg.nonce,
                id: currentDetailId
            }, function (res) {
                if (res && res.success) {
                    toast(res.data.message, 'success');
                    window.location.href = cfg.listUrl;
                } else {
                    toast((res && res.data && res.data.message) ? res.data.message : cfg.i18n.error, 'error');
                }
            });
        });

        // Formulario Registro / Subida PDF
        var $dz = $('#aura-dv-pdf-dropzone');
        var $fileInput = $('#aura-dv-pdf-input');
        var selectedPdfFile = null;

        function isPdfFile(file) {
            if (!file) return false;
            return file.type === 'application/pdf' || /\.pdf$/i.test(file.name || '');
        }

        function handleSelectedPdf(file) {
            if (!file) return;
            if (!isPdfFile(file)) {
                toast(cfg.i18n.needPdf || 'Selecciona un archivo en formato PDF válido.', 'error');
                return;
            }
            selectedPdfFile = file;
            $('#aura-dv-dz-empty').hide();
            $('#aura-dv-dz-ready').show();
            $('#aura-dv-dz-filename').text(file.name);
            $('#aura-dv-dz-filesize').text('(' + (file.size / 1024 / 1024).toFixed(2) + ' MB)');
            $('#aura-dv-dz-sha256').text('Calculando…');
            computeFileSha256(file, function (hex) {
                $('#aura-dv-dz-sha256').text(hex || (cfg.i18n && cfg.i18n.calcInServer) || 'Se calculará en servidor');
            });
        }

        if ($dz.length && $fileInput.length) {
            // Evitar que el click programático en el <input> oculto burbujee de regreso a $dz
            $fileInput.on('click', function (e) {
                e.stopPropagation();
            });

            $dz.on('click', function (e) {
                if (e.target === $fileInput[0] || $(e.target).closest('#aura-dv-dz-change').length) {
                    return;
                }
                $fileInput.trigger('click');
            });

            $dz.on('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    $fileInput.trigger('click');
                }
            });

            $('#aura-dv-dz-change').on('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $fileInput.val('');
                $fileInput.trigger('click');
            });

            $fileInput.on('change', function () {
                if (this.files && this.files[0]) {
                    handleSelectedPdf(this.files[0]);
                }
            });

            // Evitar que el navegador abra el PDF en otra pestaña si se suelta en el área o cerca del dropzone
            $(document).on('dragover.auraDvDrop drop.auraDvDrop', function (e) {
                if ($('#aura-docverify-form-page').length) {
                    e.preventDefault();
                }
            });

            $dz.on('dragenter dragover', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (e.originalEvent && e.originalEvent.dataTransfer) {
                    e.originalEvent.dataTransfer.dropEffect = 'copy';
                }
                $dz.addClass('is-dragover');
            }).on('dragleave', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (e.currentTarget && e.relatedTarget && e.currentTarget.contains(e.relatedTarget)) {
                    return;
                }
                $dz.removeClass('is-dragover');
            }).on('drop', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $dz.removeClass('is-dragover');
                var dt = e.originalEvent && e.originalEvent.dataTransfer;
                var file = dt && dt.files && dt.files[0] ? dt.files[0] : null;
                if (file) {
                    try { $fileInput[0].files = dt.files; } catch (err) {}
                    handleSelectedPdf(file);
                }
            });
        }

        $('input[name="reg_mode"]').on('change', function () {
            var isReserve = ($(this).val() === 'reserve_folio');
            $('.aura-dv-mode-option').removeClass('is-active');
            $(this).closest('.aura-dv-mode-option').addClass('is-active');
            $('#aura-dv-reserve-only').val(isReserve ? '1' : '0');
            $('#aura-dv-reserve-banner').toggle(isReserve);
            $('#aura-dv-pdf-dropzone').toggle(!isReserve);
            var $btn = $('#aura-dv-submit-btn');
            var $lbl = $btn.find('.aura-dv-submit-label');
            if ($lbl.length) {
                $lbl.text(isReserve ? ($btn.data('label-reserve') || $lbl.text()) : ($btn.data('label-upload') || $lbl.text()));
            }
        });

        $('#aura-dv-stamp-mode').on('change', function () {
            $('#aura-dv-stamp-pos-wrap').toggle($(this).val() === 'overlay_corner');
        });

        $('#aura-dv-doc-type').on('change', function () {
            var v = $(this).val();
            var i18n = cfg.i18n || {};
            if (v === 'migration_invitation') {
                $('#aura-dv-recipient').attr('placeholder', i18n.phMigRecipient || 'Ej: Autoridad Migratoria / Control Fronterizo');
                $('#aura-dv-purpose').attr('placeholder', i18n.phMigPurpose || 'Ej: Ingreso al país sin visa — Acreditación de estadía, evento y respaldo institucional');
            } else if (v === 'invitation_letter') {
                $('#aura-dv-recipient').attr('placeholder', i18n.phInvRecipient || 'Ej: Embajada de los Estados Unidos / Sección Consular');
                $('#aura-dv-purpose').attr('placeholder', i18n.phInvPurpose || 'Ej: Trámite de Visa de Visitante B1/B2 — Participación en Seminario Internacional');
            }
        });

        $('#aura-dv-btn-signer-explorer').on('click', function () {
            if (!window.AuraThirdPartySelector || typeof window.AuraThirdPartySelector.openExplorer !== 'function') {
                toast(cfg.i18n.error, 'error');
                return;
            }
            var i18n = cfg.i18n || {};
            window.AuraThirdPartySelector.openExplorer({
                defaultTab: 'employee',
                requiredCap: 'aura_docverify_sign',
                enableAreaFilter: true,
                modalTitle: i18n.signerModalTitle || 'Firmantes Autorizados (Por Permiso y Área)',
                modalSubtitle: i18n.signerModalSubtitle || 'Solo se muestran usuarios con permiso para firmar documentos oficiales.',
                emptyHint: i18n.signerEmptyHint || 'No hay usuarios con el permiso "Firmar documentos oficiales".',
                footerManageUrl: cfg.permissionsUrl || '',
                footerManageLabel: i18n.signerManageLabel || 'Configurar Firmantes, Permisos y Áreas (CBAC)',
                onSelect: function (item) {
                    if (!item || !item.is_wp_user) return;
                    var uid = parseInt(item.user_id || 0, 10) || 0;
                    $('#aura-dv-signer-id').val(uid);
                    $('#aura-dv-signer-name').val(item.name || '');
                    if (item.signer_title) {
                        $('#aura-dv-signer-title').val(item.signer_title);
                    }
                    if (item.signer_email) {
                        $('#aura-dv-signer-email').val(item.signer_email);
                    } else if (item.email && !$('#aura-dv-signer-email').val()) {
                        $('#aura-dv-signer-email').val(item.email);
                    }

                    var areaNames = Array.isArray(item.areas) ? item.areas.map(function (a) { return a.name; }).filter(Boolean) : [];
                    var avatarHtml = item.logo_url
                        ? '<img src="' + escHtml(item.logo_url) + '" alt="" class="aura-dv-signer-avatar">'
                        : '<div class="aura-dv-signer-avatar aura-dv-signer-avatar--placeholder"><span class="dashicons dashicons-admin-users"></span></div>';
                    var infoHtml = avatarHtml +
                        '<div class="aura-dv-signer-chip-info">' +
                            '<strong>' + escHtml(item.name || '') + '</strong>' +
                            '<span>' + escHtml(item.signer_title || (item.login ? '@' + item.login : '')) + '</span>' +
                            (areaNames.length ? '<small>🏢 ' + escHtml(areaNames.join(' · ')) + '</small>' : '') +
                        '</div>';

                    $('#aura-dv-signer-preview').html(infoHtml).show();
                    $('#aura-dv-btn-signer-clear').show();
                }
            });
        });

        $('#aura-dv-btn-signer-clear').on('click', function () {
            $('#aura-dv-signer-id').val('0');
            $('#aura-dv-signer-preview').hide().empty();
            $(this).hide();
        });

        $('#aura-docverify-register-form').on('submit', function (e) {
            e.preventDefault();
            var formEl = this;
            var docId = parseInt($(formEl).find('input[name="id"]').val(), 10) || 0;
            var reserveOnly = ($('#aura-dv-reserve-only').val() === '1');
            var inputFile = ($fileInput[0] && $fileInput[0].files && $fileInput[0].files[0]) ? $fileInput[0].files[0] : null;
            var activeFile = inputFile || selectedPdfFile;
            if (docId === 0 && !reserveOnly && !activeFile) {
                toast(cfg.i18n.needPdf, 'error');
                return;
            }

            var fd = new FormData(formEl);
            if (docId === 0 && reserveOnly) {
                fd.delete('signed_pdf');
            } else if (!inputFile && activeFile) {
                fd.set('signed_pdf', activeFile, activeFile.name || 'document.pdf');
            }
            fd.append('action', 'aura_docverify_save');
            fd.append('nonce', cfg.nonce);

            var $btn = $('#aura-dv-submit-btn').prop('disabled', true);
            $('#aura-dv-submit-progress').show();

            $.ajax({
                url: cfg.ajaxurl,
                type: 'POST',
                data: fd,
                processData: false,
                contentType: false,
                success: function (res) {
                    if (res && res.success) {
                        toast(res.data.message || cfg.i18n.saved, 'success');
                        if (res.data.warning) {
                            toast(res.data.warning, 'warning');
                        }
                        window.location.href = res.data.redirect || cfg.listUrl;
                    } else {
                        $btn.prop('disabled', false);
                        $('#aura-dv-submit-progress').hide();
                        toast((res && res.data && res.data.message) ? res.data.message : cfg.i18n.error, 'error');
                    }
                },
                error: function (xhr) {
                    $btn.prop('disabled', false);
                    $('#aura-dv-submit-progress').hide();
                    var msg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message)
                        ? xhr.responseJSON.data.message
                        : cfg.i18n.error;
                    toast(msg, 'error');
                }
            });
        });

        // Media selector + Guardado de Settings
        $('#aura-dv-pick-logo').on('click', function () {
            if (!window.wp || !wp.media) return;
            var frame = wp.media({ title: 'Seleccionar Logo Institucional', multiple: false, library: { type: 'image' } });
            frame.on('select', function () {
                var att = frame.state().get('selection').first().toJSON();
                if (att && att.url) {
                    $('#dv-org-logo').val(att.url);
                }
            });
            frame.open();
        });

        $('#dv-physical-sheet-closing').on('change', function () {
            $('#aura-dv-digital-seal-wrap').toggle($(this).val() === 'signature_digital_seal');
        });

        $('#aura-dv-pick-seal').on('click', function () {
            if (!window.wp || !wp.media) return;
            var frame = wp.media({ title: 'Seleccionar Sello Digital Institucional (PNG)', multiple: false, library: { type: 'image' } });
            frame.on('select', function () {
                var att = frame.state().get('selection').first().toJSON();
                if (att && att.url) {
                    $('#dv-org-seal').val(att.url);
                    $('#aura-dv-clear-seal').show();
                }
            });
            frame.open();
        });

        $('#aura-dv-clear-seal').on('click', function () {
            $('#dv-org-seal').val('');
            $(this).hide();
        });

        $('#aura-docverify-settings-form').on('submit', function (e) {
            e.preventDefault();
            var data = $(this).serializeArray();
            data.push({ name: 'action', value: 'aura_docverify_save_settings' });
            data.push({ name: 'nonce', value: cfg.nonce });

            $.post(cfg.ajaxurl, data, function (res) {
                if (res && res.success) {
                    toast(res.data.message, 'success');
                } else {
                    toast((res && res.data && res.data.message) ? res.data.message : cfg.i18n.error, 'error');
                }
            }).fail(function () {
                toast(cfg.i18n.error, 'error');
            });
        });

        function refreshUrlPreview() {
            var $mode = $('#dv-route-mode');
            var $prev = $('#aura-dv-url-preview');
            if (!$mode.length || !$prev.length) return;
            var mode = $mode.val();
            if (mode === 'wp_page') {
                var pageUrl = String($mode.data('pageUrl') || '/verificar-documento/');
                var sep = pageUrl.indexOf('?') === -1 ? '?' : '&';
                $prev.text(pageUrl + sep + 'doc=INV-2026-0001&t=abc123...');
            } else {
                var homeUrl = String($mode.data('homeUrl') || '');
                var slug = $.trim($('#dv-verify-slug').val() || 'verificar-documento').replace(/^\/+|\/+$/g, '') || 'verificar-documento';
                $prev.text(homeUrl + '/' + slug + '/INV-2026-0001?t=abc123...');
            }
        }

        $('#dv-route-mode').on('change', refreshUrlPreview);
        $('#dv-verify-slug').on('input', refreshUrlPreview);

        $('#aura-dv-sync-urls-btn').on('click', function () {
            if (!window.confirm(cfg.i18n.confirmSyncUrls || '¿Guardar cambios y recalcular las URLs y códigos QR de todos los documentos creados?')) {
                return;
            }
            var $btn = $(this);
            var origHtml = $btn.html();
            var $out = $('#aura-dv-sync-urls-result');
            var restamp = $('#aura-dv-sync-restamp').is(':checked') ? 1 : 0;

            $btn.prop('disabled', true);
            $out.text(cfg.i18n.syncingUrls || 'Actualizando URLs y regenerando códigos QR…');

            var savePayload = $('#aura-docverify-settings-form').serializeArray();
            savePayload.push({ name: 'action', value: 'aura_docverify_save_settings' });
            savePayload.push({ name: 'nonce', value: cfg.nonce });

            $.post(cfg.ajaxurl, savePayload).done(function (saveRes) {
                if (!saveRes || !saveRes.success) {
                    toast((saveRes && saveRes.data && saveRes.data.message) ? saveRes.data.message : cfg.i18n.error, 'error');
                    $btn.prop('disabled', false).html(origHtml);
                    $out.text('');
                    return;
                }
                $.post(cfg.ajaxurl, {
                    action: 'aura_docverify_sync_urls',
                    nonce: cfg.nonce,
                    restamp_pdfs: restamp
                }, function (syncRes) {
                    $btn.prop('disabled', false).html(origHtml);
                    if (syncRes && syncRes.success) {
                        $out.text(syncRes.data.message);
                        toast(syncRes.data.message, 'success');
                    } else {
                        var err = (syncRes && syncRes.data && syncRes.data.message) ? syncRes.data.message : cfg.i18n.error;
                        $out.text(err);
                        toast(err, 'error');
                    }
                }).fail(function () {
                    $btn.prop('disabled', false).html(origHtml);
                    $out.text('');
                    toast(cfg.i18n.error, 'error');
                });
            }).fail(function () {
                $btn.prop('disabled', false).html(origHtml);
                $out.text('');
                toast(cfg.i18n.error, 'error');
            });
        });
    });
})(jQuery);
