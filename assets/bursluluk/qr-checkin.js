/**
 * Bilge Tercih — Bursluluk Karekod Okutma & Sınav Giriş İstemcisi
 * ──────────────────────────────────────────────────────────────
 * Sıfır harici CDN bağımlılığı (CSP uyumlu):
 *   1. Tarayıcı destekliyorsa yerleşik `BarcodeDetector` (qr_code)
 *   2. Desteklemiyorsa lokal `assets/bursluluk/jsQR.min.js` (`window.jsQR`)
 *
 * USB/Bluetooth karekod okuyucular ve manuel TC / BTB-... girişleriyle
 * aynı AJAX uçlarını kullanır.
 */
(function () {
    'use strict';

    var cfgEl = document.getElementById('bursQrConfig');
    if (!cfgEl) return;

    var cfg;
    try {
        cfg = JSON.parse(cfgEl.textContent || '{}');
    } catch (err) {
        return;
    }

    var sessionSel   = document.getElementById('bursQrSession');
    var engineBadge  = document.getElementById('bursQrEngineBadge');
    var statePill    = document.getElementById('bursQrStatePill');
    var stageEl      = document.getElementById('bursQrStage');
    var videoEl      = document.getElementById('bursQrVideo');
    var canvasEl     = document.getElementById('bursQrCanvas');
    var camStatusEl  = document.getElementById('bursQrCamStatus');

    var btnStart     = document.getElementById('bursQrStart');
    var btnStop      = document.getElementById('bursQrStop');
    var btnFlip      = document.getElementById('bursQrFlip');
    var btnTorch     = document.getElementById('bursQrTorch');
    var chkAuto      = document.getElementById('bursQrAuto');
    var chkSound     = document.getElementById('bursQrSound');

    var manualForm   = document.getElementById('bursQrManualForm');
    var manualInput  = document.getElementById('bursQrInput');
    var manualSubmit = document.getElementById('bursQrSubmit');
    var resultEl     = document.getElementById('bursQrResult');

    var statTotal    = document.getElementById('bursStatTotal');
    var statEntered  = document.getElementById('bursStatEntered');
    var statWaiting  = document.getElementById('bursStatWaiting');
    var statRate     = document.getElementById('bursStatRate');
    var recentCount  = document.getElementById('bursQrRecentCount');
    var recentBody   = document.getElementById('bursQrRecentBody');

    var csrfToken    = cfg.csrfToken || '';
    var currentSeans = cfg.selectedSeans || '';

    var mediaStream  = null;
    var activeTrack  = null;
    var facingMode   = 'environment';
    var torchOn      = false;
    var scanning     = false;
    var rafId        = 0;
    var lastDecodeAt = 0;
    var requestBusy  = false;
    var queuedScan   = null;
    var heartbeatId  = 0;
    var lastScanVal  = '';
    var lastScanAt   = 0;
    var audioCtx     = null;
    var detector     = null;
    var engineMode   = 'none';

    var ctx2d = canvasEl ? canvasEl.getContext('2d', { willReadFrequently: true }) : null;

    function createEl(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function clearEl(node) {
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }
    }

    function setCamStatus(msg, level) {
        if (!camStatusEl) return;
        camStatusEl.textContent = msg;
        camStatusEl.className = 'burs-qr-cam-status' + (level ? ' is-' + level : '');
    }

    function setStatePill(label, cls) {
        if (!statePill) return;
        statePill.textContent = label;
        statePill.className = 'burs-badge ' + (cls || 'b-gray');
    }

    // ── Sesli Geri Bildirim (Web Audio API, dış bağımlılık yok) ──────
    function ensureAudio() {
        try {
            var AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return null;
            if (!audioCtx) audioCtx = new AC();
            if (audioCtx.state === 'suspended') {
                audioCtx.resume().catch(function () {});
            }
            return audioCtx;
        } catch (e) {
            return null;
        }
    }

    function tone(ctx, freq, startOffset, duration, type, volume) {
        var osc  = ctx.createOscillator();
        var gain = ctx.createGain();
        osc.type = type || 'sine';
        osc.frequency.setValueAtTime(freq, ctx.currentTime + startOffset);
        gain.gain.setValueAtTime(0.0001, ctx.currentTime + startOffset);
        gain.gain.exponentialRampToValueAtTime(volume || 0.16, ctx.currentTime + startOffset + 0.015);
        gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + startOffset + duration);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(ctx.currentTime + startOffset);
        osc.stop(ctx.currentTime + startOffset + duration + 0.02);
    }

    function playFeedback(kind) {
        if (!chkSound || !chkSound.checked) return;
        var ctx = ensureAudio();
        if (!ctx) return;
        try {
            if (kind === 'success') {
                tone(ctx, 880, 0, 0.10, 'sine', 0.16);
                tone(ctx, 1175, 0.11, 0.14, 'sine', 0.16);
            } else if (kind === 'info') {
                tone(ctx, 660, 0, 0.14, 'sine', 0.13);
            } else if (kind === 'warning') {
                tone(ctx, 520, 0, 0.12, 'triangle', 0.15);
                tone(ctx, 440, 0.14, 0.15, 'triangle', 0.15);
            } else {
                tone(ctx, 210, 0, 0.24, 'sawtooth', 0.11);
            }
        } catch (e) {}
    }

    // ── QR Motor Seçimi: Önce BarcodeDetector, sonra lokal jsQR ──────
    function detectEngine() {
        var hasJsQr = typeof window.jsQR === 'function';
        if ('BarcodeDetector' in window && typeof window.BarcodeDetector.getSupportedFormats === 'function') {
            return window.BarcodeDetector.getSupportedFormats().then(function (formats) {
                if (Array.isArray(formats) && formats.indexOf('qr_code') !== -1) {
                    try {
                        detector = new window.BarcodeDetector({ formats: ['qr_code'] });
                        engineMode = 'barcode';
                        if (engineBadge) engineBadge.textContent = 'Motor: Yerleşik BarcodeDetector';
                        return engineMode;
                    } catch (err) {
                        detector = null;
                    }
                }
                if (hasJsQr) {
                    engineMode = 'jsqr';
                    if (engineBadge) engineBadge.textContent = 'Motor: Lokal jsQR';
                } else {
                    engineMode = 'none';
                    if (engineBadge) engineBadge.textContent = 'Motor bulunamadı';
                }
                return engineMode;
            }).catch(function () {
                if (hasJsQr) {
                    engineMode = 'jsqr';
                    if (engineBadge) engineBadge.textContent = 'Motor: Lokal jsQR';
                } else {
                    engineMode = 'none';
                    if (engineBadge) engineBadge.textContent = 'Motor bulunamadı';
                }
                return engineMode;
            });
        }

        if (hasJsQr) {
            engineMode = 'jsqr';
            if (engineBadge) engineBadge.textContent = 'Motor: Lokal jsQR';
        } else {
            engineMode = 'none';
            if (engineBadge) engineBadge.textContent = 'Motor bulunamadı';
        }
        return Promise.resolve(engineMode);
    }

    var engineReady = detectEngine();

    // ── İstatistik ve Son Giriş Listesi Güncelleme ───────────────────
    function updateStats(stats) {
        if (!stats || typeof stats !== 'object') return;
        if (statTotal && stats.total !== undefined) statTotal.textContent = String(stats.total);
        if (statEntered && stats.entered !== undefined) statEntered.textContent = String(stats.entered);
        if (statWaiting && stats.waiting !== undefined) statWaiting.textContent = String(stats.waiting);
        if (statRate && stats.rate !== undefined) {
            var formatted = Number(stats.rate).toFixed(1).replace('.', ',');
            statRate.textContent = '%' + formatted;
        }
    }

    function methodClass(code) {
        if (code === 'qr') return 'm-qr';
        if (code === 'tc') return 'm-tc';
        if (code === 'kod') return 'm-kod';
        return '';
    }

    function formatRoomText(row) {
        var parts = [];
        if (row.room_floor) parts.push(row.room_floor);
        if (row.room_name) parts.push(row.room_name);
        if (row.seat_no && Number(row.seat_no) > 0) parts.push('Sıra #' + row.seat_no);
        return parts.join(' · ');
    }

    function updateRecent(rows) {
        if (!recentBody || !Array.isArray(rows)) return;
        clearEl(recentBody);
        if (recentCount) recentCount.textContent = rows.length + ' kayıt';

        if (rows.length === 0) {
            var emptyTr = document.createElement('tr');
            var emptyTd = createEl('td', 'burs-qr-recent-empty', 'Henüz bu kapsamda giriş yapan öğrenci yok.');
            emptyTd.colSpan = 8;
            emptyTr.appendChild(emptyTd);
            recentBody.appendChild(emptyTr);
            return;
        }

        rows.forEach(function (row) {
            var tr = document.createElement('tr');
            tr.setAttribute('data-app-id', String(row.id || ''));

            var tdTime = createEl('td', '', row.checked_in_label || '-');
            tdTime.style.whiteSpace = 'nowrap';
            tdTime.style.fontWeight = '800';
            tr.appendChild(tdTime);

            var tdStudent = document.createElement('td');
            var nameDiv = createEl('div', '', '');
            nameDiv.style.fontWeight = '800';
            nameDiv.style.color = 'var(--b-dark-text)';
            nameDiv.appendChild(document.createTextNode(row.ad_soyad || ''));
            if (row.is_internal) {
                var intBadge = createEl('span', 'burs-badge b-orange', 'Kurum İçi');
                intBadge.style.marginLeft = '4px';
                intBadge.style.fontSize = '10px';
                nameDiv.appendChild(document.createTextNode(' '));
                nameDiv.appendChild(intBadge);
            }
            tdStudent.appendChild(nameDiv);
            var appNoDiv = createEl('div', '', row.application_no || '');
            appNoDiv.style.fontSize = '11px';
            appNoDiv.style.color = 'var(--text-muted)';
            tdStudent.appendChild(appNoDiv);
            tr.appendChild(tdStudent);

            var tdSinif = document.createElement('td');
            tdSinif.style.whiteSpace = 'nowrap';
            tdSinif.appendChild(document.createTextNode(row.sinif || ''));
            if (row.sube) {
                var subeDiv = createEl('div', '', row.sube);
                subeDiv.style.fontSize = '11px';
                subeDiv.style.color = 'var(--text-muted)';
                tdSinif.appendChild(subeDiv);
            }
            tr.appendChild(tdSinif);

            var tdSeans = createEl('td', '', row.seans || 'Atanmamış');
            tdSeans.style.minWidth = '140px';
            tdSeans.style.fontSize = '12px';
            tr.appendChild(tdSeans);

            var roomTxt = formatRoomText(row);
            var tdRoom = document.createElement('td');
            tdRoom.style.whiteSpace = 'nowrap';
            tdRoom.style.fontWeight = '700';
            if (roomTxt) {
                tdRoom.textContent = roomTxt;
            } else {
                var rMuted = createEl('span', '', 'Atanmamış');
                rMuted.style.color = 'var(--text-muted)';
                tdRoom.appendChild(rMuted);
            }
            tr.appendChild(tdRoom);

            var tdMethod = document.createElement('td');
            var mTag = createEl('span', 'burs-qr-method-tag ' + methodClass(row.checkin_method || ''), row.checkin_method_label || '-');
            tdMethod.appendChild(mTag);
            tr.appendChild(tdMethod);

            var tdChecker = createEl('td', '', row.checked_in_by_name || '-');
            tdChecker.style.whiteSpace = 'nowrap';
            tdChecker.style.fontSize = '12px';
            tr.appendChild(tdChecker);

            var tdAct = document.createElement('td');
            var undoBtn = createEl('button', 'burs-btn burs-btn-outline burs-btn-sm js-burs-undo', 'Geri Al');
            undoBtn.type = 'button';
            undoBtn.setAttribute('data-app-id', String(row.id || ''));
            undoBtn.setAttribute('data-student', row.ad_soyad || '');
            tdAct.appendChild(undoBtn);
            tr.appendChild(tdAct);

            recentBody.appendChild(tr);
        });
    }

    // ── Anlık Sonuç Kartı ────────────────────────────────────────────
    function renderResult(data) {
        if (!resultEl) return;
        clearEl(resultEl);

        var tone = data.tone || (data.success ? 'info' : 'danger');
        resultEl.className = 'burs-qr-result tone-' + tone;

        var iconMap = {
            success: '✅',
            info: 'ℹ️',
            warning: '⚠️',
            danger: '⛔'
        };

        var head = createEl('div', 'burs-qr-res-head');
        var headLeft = createEl('div');
        var fallbackTitles = {
            success: 'İşlem Başarılı',
            info: 'Bilgi',
            warning: 'Uyarı',
            danger: 'İşlem Tamamlanamadı'
        };
        var title = createEl('div', 'burs-qr-res-title', (iconMap[tone] || '•') + ' ' + (data.title || fallbackTitles[tone] || 'Bilgi'));
        headLeft.appendChild(title);
        if (data.message) {
            headLeft.appendChild(createEl('div', 'burs-qr-res-msg', data.message));
        }
        head.appendChild(headLeft);

        if (data.method) {
            var mLabels = { qr: 'QR Okutma', kod: 'Başvuru Kodu', tc: 'TC Kimlik No' };
            head.appendChild(createEl('span', 'burs-badge b-gray', mLabels[data.method] || data.method));
        }
        resultEl.appendChild(head);

        if (data.linkUrl) {
            var errActions = createEl('div', 'burs-qr-res-actions');
            var linkEl = createEl('a', 'burs-btn burs-btn-outline', data.linkLabel || 'Sayfayı Aç');
            linkEl.href = String(data.linkUrl);
            errActions.appendChild(linkEl);
            resultEl.appendChild(errActions);
        }

        var st = data.student || null;
        if (!st) return;

        var card = createEl('div', 'burs-qr-res-student');
        card.appendChild(createEl('div', 'burs-qr-res-name', st.ad_soyad || '-'));

        var sub = createEl('div', 'burs-qr-res-sub');
        sub.appendChild(createEl('span', 'burs-badge b-blue', st.application_no || '-'));
        if (st.sinif) {
            sub.appendChild(createEl('span', 'burs-badge b-gray', st.sinif + (st.sube ? ' · ' + st.sube : '')));
        }
        if (st.is_internal) {
            sub.appendChild(createEl('span', 'burs-badge b-orange', 'Kurum Öğrencisi'));
        }
        card.appendChild(sub);

        // Dev okunaklı Kat / Salon / Sıra No rozetleri
        if (st.room_name) {
            var roomGrid = createEl('div', 'burs-qr-room-grid');

            var floorBox = createEl('div', 'burs-qr-room-box is-floor');
            floorBox.appendChild(createEl('div', 'lbl', '📍 Kat'));
            floorBox.appendChild(createEl('div', 'val', st.room_floor || '-'));
            roomGrid.appendChild(floorBox);

            var roomBox = createEl('div', 'burs-qr-room-box is-room');
            roomBox.appendChild(createEl('div', 'lbl', '🏫 Salon'));
            roomBox.appendChild(createEl('div', 'val', st.room_name));
            roomGrid.appendChild(roomBox);

            var seatBox = createEl('div', 'burs-qr-room-box is-seat');
            seatBox.appendChild(createEl('div', 'lbl', '💺 Sıra No'));
            seatBox.appendChild(createEl('div', 'val', st.seat_no > 0 ? '#' + st.seat_no : '-'));
            roomGrid.appendChild(seatBox);

            card.appendChild(roomGrid);
        } else {
            card.appendChild(createEl('div', 'burs-qr-room-empty', 'Salon / sıra ataması henüz yapılmamış.'));
        }

        // Alt bilgiler
        var meta = createEl('div', 'burs-qr-meta-grid');
        function addMeta(label, value) {
            if (!value) return;
            var box = createEl('div');
            box.appendChild(document.createTextNode(label + ': '));
            box.appendChild(createEl('strong', '', value));
            meta.appendChild(box);
        }
        addMeta('Seans', st.seans || 'Atanmamış');
        addMeta('Öğrenci Tel', st.ogrenci_telefon || '');
        addMeta('Veli', st.veli_ad_soyad || '');
        addMeta('Veli Tel', st.veli_telefon || '');
        if (st.status === 'sinava_girdi' && st.checked_in_label) {
            addMeta('Giriş Saati', st.checked_in_label);
        }
        if (st.checked_in_by_name) {
            addMeta('İşlem Yapan', st.checked_in_by_name);
        }
        card.appendChild(meta);
        resultEl.appendChild(card);

        // Eylem düğmeleri
        var actions = createEl('div', 'burs-qr-res-actions');
        if (data.can_confirm) {
            var confirmLabel = data.needs_force ? '⚠️ Yine de Girişi Onayla' : '✅ Girişi Onayla';
            var confirmCls = data.needs_force ? 'burs-btn burs-btn-orange' : 'burs-btn burs-btn-green';
            var btnConfirm = createEl('button', confirmCls, confirmLabel);
            btnConfirm.type = 'button';
            btnConfirm.addEventListener('click', function () {
                sendConfirm(st.id, data.method || 'kod', !!data.needs_force);
            });
            actions.appendChild(btnConfirm);
        }

        if (st.status === 'sinava_girdi') {
            var btnUndo = createEl('button', 'burs-btn burs-btn-outline', '↩ Girişi Geri Al');
            btnUndo.type = 'button';
            btnUndo.addEventListener('click', function () {
                sendUndo(st.id, st.ad_soyad || '');
            });
            actions.appendChild(btnUndo);
        }

        if (actions.childNodes.length > 0) {
            resultEl.appendChild(actions);
        }
    }

    function focusManualInput() {
        if (!manualInput) return;
        try {
            manualInput.focus({ preventScroll: true });
        } catch (e) {
            manualInput.focus();
        }
    }

    function drainQueuedScan() {
        if (requestBusy || !queuedScan) return;
        var next = queuedScan;
        queuedScan = null;
        sendLookup(next.value, next.source);
    }

    function sendHeartbeat() {
        if (!scanning || document.hidden) return;
        var hbUrl = cfg.heartbeatUrl || '/panel/kilit/nabiz';
        var fd = new FormData();
        fd.append('_csrf_token', csrfToken);
        fetch(hbUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrfToken
            },
            body: fd
        }).then(function (resp) {
            if (resp.redirected || resp.status === 401 || resp.status === 423) {
                stopHeartbeat();
                if (resp.status === 423) {
                    setCamStatus('Ekran PIN ile kilitlendi. Kilidi açmak için sayfayı yenileyin veya kilit ekranına gidin.', 'warn');
                }
            }
        }).catch(function () {});
    }

    function startHeartbeat() {
        stopHeartbeat();
        if (!scanning || document.hidden) return;
        heartbeatId = window.setInterval(sendHeartbeat, 90000);
    }

    function stopHeartbeat() {
        if (heartbeatId) {
            window.clearInterval(heartbeatId);
            heartbeatId = 0;
        }
    }

    function postJson(url, fields) {
        var fd = new FormData();
        fd.append('_csrf_token', csrfToken);
        Object.keys(fields).forEach(function (key) {
            fd.append(key, fields[key]);
        });
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrfToken
            },
            body: fd
        }).then(function (resp) {
            if (resp.redirected) {
                stopHeartbeat();
                return {
                    success: false,
                    tone: 'danger',
                    title: 'Oturum Süresi Doldu',
                    message: 'Oturumunuz sonlandı veya giriş sayfasına yönlendirildiniz. Lütfen yeniden giriş yapın.',
                    linkUrl: cfg.loginUrl || '/panel/giris',
                    linkLabel: 'Giriş Sayfasına Git'
                };
            }
            return resp.json().catch(function () {
                return null;
            }).then(function (json) {
                if (json && json.csrf_token) {
                    csrfToken = json.csrf_token;
                }
                if (resp.status === 423) {
                    stopHeartbeat();
                    return {
                        success: false,
                        tone: 'warning',
                        title: 'Ekran PIN ile Kilitli',
                        message: (json && json.error) || 'Ekran güvenliği için PIN kilidi devreye girdi. Kilidi açıp sayfayı yenileyin.',
                        linkUrl: cfg.lockUrl || '/panel/kilit',
                        linkLabel: 'PIN Kilidini Aç'
                    };
                }
                if (resp.status === 401) {
                    stopHeartbeat();
                    return {
                        success: false,
                        tone: 'danger',
                        title: 'Oturum Süresi Doldu',
                        message: (json && json.error) || 'Oturum süreniz doldu. Lütfen tekrar giriş yapın.',
                        linkUrl: cfg.loginUrl || '/panel/giris',
                        linkLabel: 'Giriş Sayfasına Git'
                    };
                }
                if (resp.status === 419) {
                    return {
                        success: false,
                        tone: 'danger',
                        title: 'Oturum Süresi Doldu',
                        message: 'Güvenlik jetonu geçersiz. Lütfen sayfayı yenileyip tekrar deneyin.'
                    };
                }
                if (resp.status === 403 && (!json || !json.title)) {
                    return {
                        success: false,
                        tone: 'danger',
                        title: 'Yetkisiz İşlem',
                        message: (json && json.error) || 'Bu işlem için yetkiniz bulunmuyor.'
                    };
                }
                if (resp.status === 500 || resp.status === 503) {
                    if (json && json.title && json.message) {
                        return json;
                    }
                    return {
                        success: false,
                        tone: 'danger',
                        title: resp.status === 503 ? 'Sistem Bakımda / Hazır Değil' : 'Sunucu Hatası',
                        message: (json && (json.error || json.message)) || 'Sunucu isteği tamamlayamadı (HTTP ' + resp.status + '). Lütfen tekrar deneyin.'
                    };
                }
                if (!json || typeof json !== 'object') {
                    return {
                        success: false,
                        tone: 'danger',
                        title: 'Sunucu Hatası',
                        message: 'Yanıt okunamadı (HTTP ' + resp.status + '). Sayfayı yenileyip tekrar deneyin.'
                    };
                }
                return json;
            });
        }).catch(function () {
            return {
                success: false,
                tone: 'danger',
                title: 'Bağlantı Hatası',
                message: 'Sunucuya ulaşılamadı. İnternet bağlantınızı kontrol edip tekrar deneyin.'
            };
        });
    }

    function applyServerResponse(data) {
        if (data.stats) updateStats(data.stats);
        if (Array.isArray(data.recent)) updateRecent(data.recent);
        renderResult(data);
        playFeedback(data.tone || (data.success ? 'info' : 'danger'));
    }

    function sendLookup(rawValue, source) {
        var val = String(rawValue || '').trim();
        if (!val) {
            renderResult({
                success: false,
                tone: 'warning',
                title: 'Giriş Boş',
                message: 'Lütfen karekod okutun, BTB-... başvuru no ya da 11 haneli TC Kimlik No girin.'
            });
            playFeedback('warning');
            return;
        }
        if (requestBusy) {
            if (source === 'manual') {
                queuedScan = { value: val, source: 'manual' };
                if (manualInput) manualInput.value = '';
                focusManualInput();
            }
            return;
        }
        requestBusy = true;
        if (manualSubmit) manualSubmit.disabled = true;

        lastScanVal = val;
        lastScanAt = Date.now();

        if (source === 'manual' && manualInput) {
            manualInput.value = '';
        }

        postJson(cfg.lookupUrl, {
            scan_input: val,
            seans: currentSeans,
            auto_confirm: chkAuto && chkAuto.checked ? '1' : '0',
            input_source: source || 'manual'
        }).then(function (data) {
            applyServerResponse(data);
            if (source === 'manual' && manualInput && window.innerWidth >= 900) {
                focusManualInput();
            }
        }).finally(function () {
            requestBusy = false;
            if (manualSubmit) manualSubmit.disabled = false;
            drainQueuedScan();
        });
    }

    function sendConfirm(appId, method, forceSession) {
        if (requestBusy) return;
        requestBusy = true;
        postJson(cfg.confirmUrl, {
            app_id: String(appId),
            seans: currentSeans,
            method: method || 'kod',
            force_session: forceSession ? '1' : '0'
        }).then(function (data) {
            applyServerResponse(data);
        }).finally(function () {
            requestBusy = false;
            focusManualInput();
            drainQueuedScan();
        });
    }

    function sendUndo(appId, studentName) {
        if (requestBusy) return;
        var label = studentName ? studentName + ' için ' : '';
        if (!window.confirm(label + 'sınava giriş kaydını geri almak istiyor musunuz?')) {
            return;
        }
        requestBusy = true;
        postJson(cfg.undoUrl, {
            app_id: String(appId),
            seans: currentSeans
        }).then(function (data) {
            applyServerResponse(data);
        }).finally(function () {
            requestBusy = false;
            drainQueuedScan();
        });
    }

    // ── Kamera Kontrolü & Karekod Çözümleme Döngüsü ──────────────────
    function stopCamera() {
        scanning = false;
        stopHeartbeat();
        if (rafId) {
            cancelAnimationFrame(rafId);
            rafId = 0;
        }
        if (mediaStream) {
            mediaStream.getTracks().forEach(function (t) {
                try { t.stop(); } catch (e) {}
            });
            mediaStream = null;
        }
        activeTrack = null;
        torchOn = false;
        if (videoEl) videoEl.srcObject = null;
        if (stageEl) stageEl.classList.remove('is-running');
        if (btnStart) btnStart.style.display = '';
        if (btnStop) btnStop.style.display = 'none';
        if (btnTorch) btnTorch.style.display = 'none';
        setStatePill('Durduruldu', 'b-gray');
    }

    function cameraErrorMessage(err) {
        var name = err && err.name ? err.name : '';
        if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
            return 'Kamera izni reddedildi. Tarayıcının adres çubuğundaki kilit simgesinden kamera iznini açıp tekrar deneyin.';
        }
        if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
            return 'Bu cihazda kullanılabilir kamera bulunamadı. Sağdaki manuel kutudan TC Kimlik No veya el okuyucu kullanabilirsiniz.';
        }
        if (name === 'NotReadableError' || name === 'TrackStartError') {
            return 'Kamera başka bir uygulama tarafından kullanılıyor olabilir. Diğer uygulamayı kapatıp tekrar deneyin.';
        }
        if (name === 'OverconstrainedError') {
            return 'Seçilen kamera modu desteklenmiyor. "Ön / Arka Kamera" ile diğer kamerayı deneyin.';
        }
        return 'Kamera açılamadı (' + (err && err.message ? err.message : 'bilinmeyen hata') + '). Manuel kutudan devam edebilirsiniz.';
    }

    function startCamera() {
        ensureAudio();
        if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setCamStatus('Kamera erişimi için HTTPS bağlantısı ve modern tarayıcı gereklidir. Sağdaki kutudan TC Kimlik No, BTB-... veya el okuyucu ile devam edebilirsiniz.', 'warn');
            setStatePill('HTTPS Gerekli', 'b-orange');
            return;
        }

        engineReady.then(function (mode) {
            if (mode === 'none') {
                setCamStatus('Karekod çözümleyici yüklenemedi. Sayfayı yenileyin veya sağdaki manuel kutuyu kullanın.', 'err');
                setStatePill('Hata', 'b-orange');
                return;
            }

            stopCamera();
            setCamStatus('Kamera açılıyor, lütfen izin sorulursa onaylayın...', '');
            setStatePill('Açılıyor', 'b-orange');

            navigator.mediaDevices.getUserMedia({
                audio: false,
                video: {
                    facingMode: { ideal: facingMode },
                    width: { ideal: 1280 },
                    height: { ideal: 720 }
                }
            }).then(function (stream) {
                mediaStream = stream;
                activeTrack = stream.getVideoTracks()[0] || null;
                if (videoEl) {
                    videoEl.srcObject = stream;
                    return videoEl.play().catch(function () {});
                }
            }).then(function () {
                if (!mediaStream) return;
                if (stageEl) stageEl.classList.add('is-running');
                if (btnStart) btnStart.style.display = 'none';
                if (btnStop) btnStop.style.display = '';
                setStatePill('Okunuyor', 'b-green');
                setCamStatus('Kamera aktif. Belgedeki karekodu sarı çerçevenin içine tutun.', 'ok');

                // Fener desteği kontrolü
                if (activeTrack && typeof activeTrack.getCapabilities === 'function' && btnTorch) {
                    try {
                        var caps = activeTrack.getCapabilities();
                        if (caps && caps.torch) {
                            btnTorch.style.display = '';
                            btnTorch.textContent = '🔦 Fener';
                        } else {
                            btnTorch.style.display = 'none';
                        }
                    } catch (e) {
                        btnTorch.style.display = 'none';
                    }
                }

                scanning = true;
                startHeartbeat();
                rafId = requestAnimationFrame(scanTick);
            }).catch(function (err) {
                stopCamera();
                setCamStatus(cameraErrorMessage(err), 'err');
                setStatePill('Kamera Yok', 'b-orange');
            });
        });
    }

    function handleDecoded(rawText) {
        var val = String(rawText || '').trim();
        if (!val || requestBusy) return;
        var now = Date.now();
        if (val === lastScanVal && (now - lastScanAt) < 2500) {
            return;
        }
        sendLookup(val, 'camera');
    }

    function decodeWithJsQr() {
        if (!videoEl || !canvasEl || !ctx2d || typeof window.jsQR !== 'function') return;
        var vw = videoEl.videoWidth || 0;
        var vh = videoEl.videoHeight || 0;
        if (vw < 10 || vh < 10) return;

        var scale = Math.min(1, 640 / vw);
        var tw = Math.max(1, Math.round(vw * scale));
        var th = Math.max(1, Math.round(vh * scale));
        if (canvasEl.width !== tw || canvasEl.height !== th) {
            canvasEl.width = tw;
            canvasEl.height = th;
        }
        ctx2d.drawImage(videoEl, 0, 0, tw, th);
        var img = ctx2d.getImageData(0, 0, tw, th);
        var code = window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
        if (code && code.data) {
            handleDecoded(code.data);
        }
    }

    function scanTick(ts) {
        if (!scanning) return;
        if (!requestBusy && (ts - lastDecodeAt) >= 120 && videoEl && videoEl.readyState >= 2) {
            lastDecodeAt = ts;
            if (engineMode === 'barcode' && detector) {
                detector.detect(videoEl).then(function (codes) {
                    if (scanning && Array.isArray(codes) && codes.length > 0 && codes[0].rawValue) {
                        handleDecoded(codes[0].rawValue);
                    }
                }).catch(function () {
                    if (typeof window.jsQR === 'function') {
                        engineMode = 'jsqr';
                        if (engineBadge) engineBadge.textContent = 'Motor: Lokal jsQR';
                        decodeWithJsQr();
                    }
                }).finally(function () {
                    if (scanning) rafId = requestAnimationFrame(scanTick);
                });
                return;
            } else {
                try {
                    decodeWithJsQr();
                } catch (e) {}
            }
        }
        rafId = requestAnimationFrame(scanTick);
    }

    // ── Olay Dinleyicileri ───────────────────────────────────────────
    if (btnStart) {
        btnStart.addEventListener('click', startCamera);
    }

    if (btnStop) {
        btnStop.addEventListener('click', function () {
            stopCamera();
            setCamStatus('Kamera durduruldu. Tekrar başlatmak için "Kamerayı Başlat" düğmesine basın.', '');
        });
    }

    if (btnFlip) {
        btnFlip.addEventListener('click', function () {
            facingMode = facingMode === 'environment' ? 'user' : 'environment';
            if (scanning) {
                startCamera();
            } else {
                setCamStatus('Kamera yönü değiştirildi: ' + (facingMode === 'environment' ? 'Arka kamera' : 'Ön kamera') + '.', '');
            }
        });
    }

    if (btnTorch) {
        btnTorch.addEventListener('click', function () {
            if (!activeTrack || typeof activeTrack.applyConstraints !== 'function') return;
            var next = !torchOn;
            activeTrack.applyConstraints({ advanced: [{ torch: next }] }).then(function () {
                torchOn = next;
                btnTorch.textContent = torchOn ? '🔦 Feneri Kapat' : '🔦 Fener';
            }).catch(function () {
                setCamStatus('Bu cihazda fener kontrolü kullanılamıyor.', 'warn');
            });
        });
    }

    if (manualForm) {
        manualForm.addEventListener('submit', function (e) {
            e.preventDefault();
            ensureAudio();
            sendLookup(manualInput ? manualInput.value : '', 'manual');
        });
    }

    if (sessionSel) {
        sessionSel.addEventListener('change', function () {
            var next = sessionSel.value || '';
            var target = cfg.pageUrl + (next ? '?seans=' + encodeURIComponent(next) : '');
            window.location.href = target;
        });
    }

    if (recentBody) {
        recentBody.addEventListener('click', function (e) {
            var btn = e.target.closest('.js-burs-undo');
            if (!btn) return;
            var appId = btn.getAttribute('data-app-id');
            var student = btn.getAttribute('data-student') || '';
            if (appId) sendUndo(Number(appId), student);
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            stopHeartbeat();
        } else if (scanning) {
            startHeartbeat();
        }
    });

    window.addEventListener('pagehide', stopCamera);
    window.addEventListener('beforeunload', stopCamera);
})();
