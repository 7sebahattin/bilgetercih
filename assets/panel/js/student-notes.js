/**
 * Bilge Tercih — Öğrenci Kartı İdareci Notları
 * Doğrudan ekleme, satır içi düzenleme ve silme (AJAX + form geri dönüşlü).
 */
(function () {
    'use strict';

    var root = document.getElementById('spAdminNotes');
    if (!root || !window.fetch) return;

    var studentId = root.getAttribute('data-student-id') || '';
    var base      = root.getAttribute('data-base') || '';
    var canEdit   = root.getAttribute('data-can-edit') === '1';
    var canDelete = root.getAttribute('data-can-delete') === '1';
    var maxLen    = parseInt(root.getAttribute('data-max-len') || '2000', 10) || 2000;

    var addForm   = document.getElementById('spAdminNoteAddForm');
    var addInput  = document.getElementById('spAdminNoteInput');
    var addBtn    = document.getElementById('spAdminNoteAddBtn');
    var listEl    = document.getElementById('spAdminNotesList');
    var emptyEl   = document.getElementById('spAdminNotesEmpty');
    var countEl   = document.getElementById('spAdminNotesCount');

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) return meta.content;
        var inp = root.querySelector('input[name="_csrf_token"]');
        return inp ? inp.value : '';
    }

    function toast(msg, type) {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type || 'info');
        }
    }

    function updateCount() {
        if (!listEl) return;
        var items = listEl.querySelectorAll('article.sp-anote');
        var n = items.length;
        if (countEl) countEl.textContent = n + ' not';
        if (emptyEl) emptyEl.hidden = n > 0;
    }

    function postForm(url, formData) {
        return fetch(url, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        }).then(function (r) {
            return r.json().catch(function () {
                return { success: false, error: 'Sunucudan geçersiz yanıt alındı.' };
            }).then(function (data) {
                if (!r.ok && data && data.success !== false) {
                    data.success = false;
                }
                return data;
            });
        });
    }

    function buildNoteCard(n) {
        var nid = String(n.id || '');
        var article = document.createElement('article');
        article.className = 'sp-anote';
        article.setAttribute('data-note-id', nid);

        // Görünüm bloğu
        var view = document.createElement('div');
        view.className = 'sp-anote-view';

        var textEl = document.createElement('div');
        textEl.className = 'sp-anote-text';
        textEl.textContent = String(n.note || '');
        view.appendChild(textEl);

        var foot = document.createElement('div');
        foot.className = 'sp-anote-foot';

        var meta = document.createElement('div');
        meta.className = 'sp-anote-meta';

        var author = document.createElement('span');
        author.className = 'sp-anote-author';
        author.textContent = String(n.author_name || 'Sistem');
        meta.appendChild(author);

        var sep = document.createElement('span');
        sep.className = 'sp-anote-sep';
        sep.setAttribute('aria-hidden', 'true');
        sep.textContent = '·';
        meta.appendChild(sep);

        var dateEl = document.createElement('span');
        dateEl.className = 'sp-anote-date';
        dateEl.textContent = String(n.created_at_tr || '');
        meta.appendChild(dateEl);

        if (n.is_edited) {
            var ed = document.createElement('span');
            ed.className = 'sp-anote-edited';
            ed.textContent = 'Düzenlendi';
            ed.title = 'Düzenleyen: ' + String(n.editor_name || n.author_name || '') + ' · ' + String(n.updated_at_tr || '');
            meta.appendChild(ed);
        }
        foot.appendChild(meta);

        if (canEdit || canDelete) {
            var actions = document.createElement('div');
            actions.className = 'sp-anote-actions';

            if (canEdit) {
                var editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.className = 'sp-anote-btn';
                editBtn.setAttribute('data-anote-edit', '');
                editBtn.textContent = 'Düzenle';
                actions.appendChild(editBtn);
            }
            if (canDelete) {
                var delForm = document.createElement('form');
                delForm.method = 'POST';
                delForm.action = base + '/panel/ogrenci/' + studentId + '/not/' + nid + '/sil';
                delForm.className = 'sp-anote-del-form';
                delForm.setAttribute('data-anote-delete-form', '');
                delForm.setAttribute('data-tekrar-gonder', '');

                var delCsrf = document.createElement('input');
                delCsrf.type = 'hidden';
                delCsrf.name = '_csrf_token';
                delCsrf.value = csrfToken();
                delForm.appendChild(delCsrf);

                var delBtn = document.createElement('button');
                delBtn.type = 'submit';
                delBtn.className = 'sp-anote-btn is-danger';
                delBtn.textContent = 'Sil';
                delForm.appendChild(delBtn);

                actions.appendChild(delForm);
            }
            foot.appendChild(actions);
        }

        view.appendChild(foot);
        article.appendChild(view);

        // Satır içi düzenleme formu
        if (canEdit) {
            var editForm = document.createElement('form');
            editForm.method = 'POST';
            editForm.action = base + '/panel/ogrenci/' + studentId + '/not/' + nid + '/guncelle';
            editForm.className = 'sp-anote-edit';
            editForm.setAttribute('data-anote-edit-form', '');
            editForm.setAttribute('data-tekrar-gonder', '');
            editForm.hidden = true;

            var editCsrf = document.createElement('input');
            editCsrf.type = 'hidden';
            editCsrf.name = '_csrf_token';
            editCsrf.value = csrfToken();
            editForm.appendChild(editCsrf);

            var ta = document.createElement('textarea');
            ta.name = 'note';
            ta.className = 'form-control sp-anotes-input';
            ta.rows = 3;
            ta.maxLength = maxLen;
            ta.required = true;
            ta.setAttribute('aria-label', 'Notu düzenle');
            ta.value = String(n.note || '');
            editForm.appendChild(ta);

            var editFoot = document.createElement('div');
            editFoot.className = 'sp-anote-edit-foot';

            var cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.className = 'btn btn-secondary btn-sm';
            cancelBtn.setAttribute('data-anote-cancel', '');
            cancelBtn.textContent = 'Vazgeç';
            editFoot.appendChild(cancelBtn);

            var saveBtn = document.createElement('button');
            saveBtn.type = 'submit';
            saveBtn.className = 'btn btn-primary btn-sm';
            saveBtn.textContent = 'Kaydet';
            editFoot.appendChild(saveBtn);

            editForm.appendChild(editFoot);
            article.appendChild(editForm);
        }

        return article;
    }

    function openEdit(article) {
        var view = article.querySelector('.sp-anote-view');
        var form = article.querySelector('[data-anote-edit-form]');
        var text = article.querySelector('.sp-anote-text');
        if (!view || !form) return;
        var ta = form.querySelector('textarea[name="note"]');
        if (ta && text) {
            ta.value = text.textContent || '';
        }
        view.hidden = true;
        form.hidden = false;
        article.classList.add('is-editing');
        if (ta) {
            ta.focus();
            try { ta.setSelectionRange(ta.value.length, ta.value.length); } catch (_) {}
        }
    }

    function closeEdit(article) {
        var view = article.querySelector('.sp-anote-view');
        var form = article.querySelector('[data-anote-edit-form]');
        if (!view || !form) return;
        form.hidden = true;
        view.hidden = false;
        article.classList.remove('is-editing');
    }

    // ── Not ekle ────────────────────────────────────────────────
    if (addForm && addInput) {
        addInput.addEventListener('keydown', function (ev) {
            if ((ev.ctrlKey || ev.metaKey) && ev.key === 'Enter') {
                ev.preventDefault();
                if (typeof addForm.requestSubmit === 'function') addForm.requestSubmit();
                else addForm.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
            }
        });

        var addBusy = false;
        addForm.addEventListener('submit', function (ev) {
            ev.preventDefault();
            if (addBusy) return;
            var val = addInput.value.trim();
            if (!val) {
                toast('Not metni boş olamaz.', 'error');
                addInput.focus();
                return;
            }
            addBusy = true;
            if (addBtn) addBtn.disabled = true;

            postForm(addForm.action, new FormData(addForm))
                .then(function (res) {
                    if (res && res.submit_id) {
                        var sid = addForm.querySelector('input[name="_submit_id"]');
                        if (sid) sid.value = res.submit_id;
                    }
                    if (!res || !res.success || !res.note) {
                        toast((res && res.error) || 'Not eklenemedi.', 'error');
                        return;
                    }
                    addInput.value = '';
                    var card = buildNoteCard(res.note);
                    if (emptyEl && emptyEl.parentNode === listEl) {
                        emptyEl.insertAdjacentElement('afterend', card);
                    } else if (listEl) {
                        listEl.prepend(card);
                    }
                    updateCount();
                    toast(res.message || 'Not eklendi.', 'success');
                })
                .catch(function () {
                    toast('Bağlantı hatası.', 'error');
                })
                .then(function () {
                    addBusy = false;
                    if (addBtn) addBtn.disabled = false;
                });
        });
    }

    // ── Liste içi düzenleme ve silme ────────────────────────────
    if (listEl) {
        listEl.addEventListener('click', function (ev) {
            var editTrigger = ev.target.closest ? ev.target.closest('[data-anote-edit]') : null;
            if (editTrigger) {
                var art = editTrigger.closest('article.sp-anote');
                if (art) openEdit(art);
                return;
            }
            var cancelTrigger = ev.target.closest ? ev.target.closest('[data-anote-cancel]') : null;
            if (cancelTrigger) {
                var art2 = cancelTrigger.closest('article.sp-anote');
                if (art2) closeEdit(art2);
            }
        });

        listEl.addEventListener('keydown', function (ev) {
            var form = ev.target.closest ? ev.target.closest('[data-anote-edit-form]') : null;
            if (!form) return;
            if (ev.key === 'Escape') {
                ev.preventDefault();
                var art = form.closest('article.sp-anote');
                if (art) closeEdit(art);
            } else if ((ev.ctrlKey || ev.metaKey) && ev.key === 'Enter') {
                ev.preventDefault();
                if (typeof form.requestSubmit === 'function') form.requestSubmit();
                else form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
            }
        });

        listEl.addEventListener('submit', function (ev) {
            var editForm = ev.target.closest ? ev.target.closest('[data-anote-edit-form]') : null;
            if (editForm) {
                ev.preventDefault();
                if (editForm.dataset.busy === '1') return;
                var ta = editForm.querySelector('textarea[name="note"]');
                if (!ta || !ta.value.trim()) {
                    toast('Not metni boş olamaz.', 'error');
                    if (ta) ta.focus();
                    return;
                }
                editForm.dataset.busy = '1';
                var saveBtn = editForm.querySelector('button[type="submit"]');
                if (saveBtn) saveBtn.disabled = true;

                postForm(editForm.action, new FormData(editForm))
                    .then(function (res) {
                        if (!res || !res.success || !res.note) {
                            toast((res && res.error) || 'Not güncellenemedi.', 'error');
                            return;
                        }
                        var art = editForm.closest('article.sp-anote');
                        if (art) {
                            var textEl = art.querySelector('.sp-anote-text');
                            if (textEl) textEl.textContent = String(res.note.note || '');
                            if (res.note.is_edited) {
                                var meta = art.querySelector('.sp-anote-meta');
                                var badge = art.querySelector('.sp-anote-edited');
                                if (!badge && meta) {
                                    badge = document.createElement('span');
                                    badge.className = 'sp-anote-edited';
                                    badge.textContent = 'Düzenlendi';
                                    meta.appendChild(badge);
                                }
                                if (badge) {
                                    badge.title = 'Düzenleyen: ' + String(res.note.editor_name || res.note.author_name || '') + ' · ' + String(res.note.updated_at_tr || '');
                                }
                            }
                            closeEdit(art);
                        }
                        if (!res.unchanged) {
                            toast(res.message || 'Not güncellendi.', 'success');
                        }
                    })
                    .catch(function () {
                        toast('Bağlantı hatası.', 'error');
                    })
                    .then(function () {
                        editForm.dataset.busy = '0';
                        if (saveBtn) saveBtn.disabled = false;
                    });
                return;
            }

            var delForm = ev.target.closest ? ev.target.closest('[data-anote-delete-form]') : null;
            if (delForm) {
                ev.preventDefault();
                if (delForm.dataset.busy === '1') return;
                if (!window.confirm('Bu not silinecek. Emin misiniz?')) return;

                delForm.dataset.busy = '1';
                var delBtn = delForm.querySelector('button[type="submit"]');
                if (delBtn) delBtn.disabled = true;

                postForm(delForm.action, new FormData(delForm))
                    .then(function (res) {
                        if (!res || !res.success) {
                            toast((res && res.error) || 'Not silinemedi.', 'error');
                            return;
                        }
                        var art = delForm.closest('article.sp-anote');
                        if (art) art.remove();
                        updateCount();
                        toast(res.message || 'Not silindi.', 'success');
                    })
                    .catch(function () {
                        toast('Bağlantı hatası.', 'error');
                    })
                    .then(function () {
                        delForm.dataset.busy = '0';
                        if (delBtn) delBtn.disabled = false;
                    });
            }
        });
    }
})();
