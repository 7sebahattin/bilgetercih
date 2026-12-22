<?php /* Yeni Mesaj / Yanıtla */ ?>
<?php
// Kullanıcıları ve sınıfları JS'e aktarmak için JSON hazırla
$usersJson = json_encode(array_map(fn($u) => [
    'id'   => (int)$u['id'],
    'name' => $u['name'],
    'role' => $u['role_name'],
    'slug' => $u['role_slug'],
], $users), JSON_UNESCAPED_UNICODE);

$classesJson = json_encode(array_map(fn($c) => [
    'id'   => (int)$c['id'],
    'name' => $c['name'],
    'sids' => $c['student_ids'] ? array_map('intval', explode(',', $c['student_ids'])) : [],
], $classes ?? []), JSON_UNESCAPED_UNICODE);
?>

<div class="d-flex align-center justify-between mb-4">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0"><?= $page_title ?></h1>
    <a href="<?= $base ?>/panel/mesajlar" class="btn btn-secondary btn-sm">&larr; Geri</a>
</div>

<div class="alert alert-warning mb-4" style="max-width:720px"><span>Mesajlar bölümü yalnız Süper Admin'e açıktır: öğretmen, öğrenci, veli ve diğer personel gönderdiğiniz mesajı göremez. Onlara ulaşmak için <a href="<?= $base ?>/panel/duyuru/yeni">Duyuru</a> ya da SMS kullanın.</span></div>

<div class="card" style="max-width:720px">
    <div class="card-body">
        <form data-buyuk-harf="hayir" method="POST" action="<?= $base ?>/panel/mesaj/gonder" id="composeForm">
            <?= CSRF::field() ?>
            <?php if ($replyTo): ?>
            <input type="hidden" name="parent_id" value="<?= $replyTo['id'] ?>">
            <?php endif; ?>

            <!-- ── Alıcılar ── -->
            <div class="form-group mb-3">
                <label class="form-label">Alıcı <span class="req">*</span></label>

                <!-- Hızlı Seçim Butonları -->
                <div id="quickBtns" style="display:flex;flex-wrap:wrap;gap:.375rem;margin-bottom:.625rem">
                    <button type="button" class="btn btn-sm btn-secondary" data-role="ogretmen">Tüm Öğretmenler</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-role="ogrenci">Tüm Öğrenciler</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-role="veli">Tüm Veliler</button>
                    <?php foreach ($classes ?? [] as $c): ?>
                    <?php if ($c['student_ids']): ?>
                    <button type="button" class="btn btn-sm btn-secondary" data-class="<?= $c['id'] ?>">
                        <?= htmlspecialchars($c['name']) ?>
                    </button>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <!-- Seçilen Alıcılar -->
                <div id="selectedWrap"
                     style="display:flex;flex-wrap:wrap;gap:.375rem;padding:.5rem .625rem;
                            min-height:42px;border:1.5px solid var(--border);border-radius:var(--r-md);
                            background:var(--card-bg);cursor:text;margin-bottom:.375rem"
                     onclick="document.getElementById('searchInput').focus()">
                    <input type="text" id="searchInput" placeholder="Kişi ara..."
                           autocomplete="off"
                           style="border:none;outline:none;background:transparent;flex:1;min-width:120px;
                                  font-size:.9rem;padding:2px 0;color:var(--text-primary)">
                </div>

                <!-- Arama Sonuçları Dropdown -->
                <div id="searchResults"
                     style="display:none;position:relative;z-index:50">
                    <div id="resultsList"
                         style="position:absolute;top:0;left:0;right:0;max-height:220px;overflow-y:auto;
                                background:var(--card-bg);border:1.5px solid var(--border);border-radius:var(--r-md);
                                box-shadow:0 8px 24px rgba(0,0,0,.12)">
                    </div>
                </div>

                <!-- Hidden inputs (form submit için) -->
                <div id="hiddenInputs"></div>
                <div id="recipientCount" class="text-xs text-muted" style="margin-top:.25rem"></div>
            </div>

            <!-- Konu -->
            <div class="form-group mb-3">
                <label class="form-label">Konu</label>
                <input type="text" name="subject" class="form-control" maxlength="300"
                       value="<?= htmlspecialchars($replyTo ? 'Re: '.($replyTo['subject'] ?? '') : '') ?>">
            </div>

            <!-- İçerik -->
            <div class="form-group mb-4">
                <label class="form-label">Mesaj <span class="req">*</span></label>
                <textarea name="body" class="form-control" rows="8" required
                          style="resize:vertical"></textarea>
            </div>

            <div class="d-flex justify-end" style="gap:.5rem">
                <a href="<?= $base ?>/panel/mesajlar" class="btn btn-secondary">İptal</a>
                <button type="submit" class="btn btn-primary" id="sendBtn">Gönder</button>
            </div>
        </form>
    </div>
</div>

<script>
(function(){
    const ALL_USERS = <?= $usersJson ?>;
    const CLASSES   = <?= $classesJson ?>;
    const selected  = new Map(); // id => {id, name, role}

    const searchInput   = document.getElementById('searchInput');
    const selectedWrap  = document.getElementById('selectedWrap');
    const searchResults = document.getElementById('searchResults');
    const resultsList   = document.getElementById('resultsList');
    const hiddenInputs  = document.getElementById('hiddenInputs');
    const countEl       = document.getElementById('recipientCount');

    // ── Chip oluştur ──
    function addUser(user) {
        if (selected.has(user.id)) return;
        selected.set(user.id, user);

        const chip = document.createElement('span');
        chip.dataset.id = user.id;
        chip.style.cssText = 'display:inline-flex;align-items:center;gap:.25rem;padding:.15rem .5rem .15rem .625rem;'
            + 'background:var(--primary-faint,#eff6ff);color:var(--primary);border-radius:999px;font-size:.8rem;'
            + 'font-weight:500;white-space:nowrap;line-height:1.5';
        chip.innerHTML = escHtml(user.name)
            + '<span style="cursor:pointer;font-size:.7rem;opacity:.6;margin-left:.125rem" '
            + 'onclick="event.stopPropagation();window._msgRemoveUser('+user.id+')">&times;</span>';

        // Chip'i input'tan önce ekle
        selectedWrap.insertBefore(chip, searchInput);

        // Hidden input
        const inp = document.createElement('input');
        inp.type = 'hidden'; inp.name = 'recipient_id[]'; inp.value = user.id;
        inp.id = 'hid-' + user.id;
        hiddenInputs.appendChild(inp);

        updateCount();
    }

    window._msgRemoveUser = function(id) {
        selected.delete(id);
        const chip = selectedWrap.querySelector('[data-id="'+id+'"]');
        if (chip) chip.remove();
        const hid = document.getElementById('hid-'+id);
        if (hid) hid.remove();
        updateCount();
        updateQuickBtns();
    };

    function clearAll() {
        selected.clear();
        selectedWrap.querySelectorAll('[data-id]').forEach(el => el.remove());
        hiddenInputs.innerHTML = '';
        updateCount();
    }

    function updateCount() {
        const n = selected.size;
        countEl.textContent = n > 0 ? n + ' kişi seçildi' : '';
    }

    // ── Arama ──
    searchInput.addEventListener('input', function() {
        const q = this.value.trim().toLowerCase();
        if (q.length < 1) { searchResults.style.display = 'none'; return; }

        const matches = ALL_USERS.filter(u =>
            !selected.has(u.id) && (u.name.toLowerCase().includes(q) || u.role.toLowerCase().includes(q))
        ).slice(0, 15);

        if (!matches.length) {
            resultsList.innerHTML = '<div style="padding:.625rem .875rem;color:var(--text-muted);font-size:.85rem">Sonuç bulunamadı</div>';
        } else {
            resultsList.innerHTML = matches.map(u =>
                '<div class="msg-result-item" data-uid="'+u.id+'" style="padding:.5rem .875rem;cursor:pointer;'
                + 'font-size:.875rem;display:flex;justify-content:space-between;align-items:center;'
                + 'border-bottom:1px solid var(--border)">'
                + '<span>'+escHtml(u.name)+'</span>'
                + '<span style="font-size:.7rem;color:var(--text-muted)">'+escHtml(u.role)+'</span>'
                + '</div>'
            ).join('');
        }
        searchResults.style.display = 'block';
    });

    // Sonuç tıklama
    resultsList.addEventListener('click', function(e) {
        const item = e.target.closest('[data-uid]');
        if (!item) return;
        const uid = parseInt(item.dataset.uid);
        const user = ALL_USERS.find(u => u.id === uid);
        if (user) addUser(user);
        searchInput.value = '';
        searchResults.style.display = 'none';
        searchInput.focus();
    });

    // Dışarı tıklayınca dropdown kapat
    document.addEventListener('click', function(e) {
        if (!searchResults.contains(e.target) && e.target !== searchInput) {
            searchResults.style.display = 'none';
        }
    });

    // Enter ile ilk sonucu seç
    searchInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const first = resultsList.querySelector('[data-uid]');
            if (first) first.click();
        }
        if (e.key === 'Backspace' && this.value === '' && selected.size > 0) {
            // Son chip'i sil
            const lastChip = selectedWrap.querySelector('[data-id]:last-of-type');
            if (lastChip) window._msgRemoveUser(parseInt(lastChip.dataset.id));
        }
    });

    // ── Hızlı Seçim Butonları ──
    document.getElementById('quickBtns').addEventListener('click', function(e) {
        const btn = e.target.closest('[data-role],[data-class]');
        if (!btn) return;

        if (btn.dataset.role) {
            const slug = btn.dataset.role;
            const isActive = btn.classList.contains('btn-primary');
            if (isActive) {
                // Kaldır
                ALL_USERS.filter(u => u.slug === slug).forEach(u => window._msgRemoveUser(u.id));
                btn.classList.remove('btn-primary');
                btn.classList.add('btn-secondary');
            } else {
                ALL_USERS.filter(u => u.slug === slug).forEach(u => addUser(u));
                btn.classList.remove('btn-secondary');
                btn.classList.add('btn-primary');
            }
        }

        if (btn.dataset.class) {
            const classId = parseInt(btn.dataset.class);
            const cls = CLASSES.find(c => c.id === classId);
            if (!cls) return;
            const isActive = btn.classList.contains('btn-primary');
            if (isActive) {
                cls.sids.forEach(sid => { if (selected.has(sid)) window._msgRemoveUser(sid); });
                btn.classList.remove('btn-primary');
                btn.classList.add('btn-secondary');
            } else {
                cls.sids.forEach(sid => {
                    const user = ALL_USERS.find(u => u.id === sid);
                    if (user) addUser(user);
                });
                btn.classList.remove('btn-secondary');
                btn.classList.add('btn-primary');
            }
        }
        updateQuickBtns();
    });

    function updateQuickBtns() {
        document.querySelectorAll('#quickBtns [data-role]').forEach(btn => {
            const slug = btn.dataset.role;
            const roleUsers = ALL_USERS.filter(u => u.slug === slug);
            const allSelected = roleUsers.length > 0 && roleUsers.every(u => selected.has(u.id));
            btn.classList.toggle('btn-primary', allSelected);
            btn.classList.toggle('btn-secondary', !allSelected);
        });
        document.querySelectorAll('#quickBtns [data-class]').forEach(btn => {
            const cls = CLASSES.find(c => c.id === parseInt(btn.dataset.class));
            if (!cls || !cls.sids.length) return;
            const allSelected = cls.sids.every(sid => selected.has(sid));
            btn.classList.toggle('btn-primary', allSelected);
            btn.classList.toggle('btn-secondary', !allSelected);
        });
    }

    // ── Form gönder ──
    document.getElementById('composeForm').addEventListener('submit', function(e) {
        if (selected.size === 0) {
            e.preventDefault();
            selectedWrap.style.borderColor = 'var(--danger)';
            setTimeout(() => selectedWrap.style.borderColor = '', 2000);
            return;
        }
        document.getElementById('sendBtn').disabled = true;
        document.getElementById('sendBtn').textContent = 'Gönderiliyor...';
    });

    function escHtml(str) {
        const d = document.createElement('div');
        d.textContent = str;
        return d.innerHTML;
    }
})();
</script>
