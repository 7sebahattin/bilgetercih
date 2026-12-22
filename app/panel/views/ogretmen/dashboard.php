<?php $canNote = Auth::can('guidance_create'); // rehberliğe not bırakma yetkisi (v85) ?>
<?php /* Öğretmen Dashboard */ ?>

<div class="card mb-4" style="background:linear-gradient(135deg,#1e40af,#0891b2);border:none;color:#fff">
    <div class="card-body d-flex align-center justify-between" style="gap:1rem;flex-wrap:wrap">
        <div class="d-flex align-center" style="gap:1rem">
            <div style="font-size:2.5rem">📚</div>
            <div>
                <div style="font-size:1.125rem;font-weight:700">Merhaba, <?= htmlspecialchars(Auth::user()['first_name'] ?? '') ?>!</div>
                <div style="opacity:.8;font-size:.875rem">Bugün <?= $dayName ?> — <?= date_tr('d F Y') ?></div>
            </div>
        </div>
        <?php if ($canNote): ?>
        <button type="button" class="btn btn-sm"
                style="background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.35)"
                onclick="openTeacherGuidanceModal()">
            📝 Rehberliğe Gözlem Notu Bırak
        </button>
        <?php endif; ?>
    </div>
</div>

<!-- Aylık Ders / Puantaj Özeti -->
<?php
$weeklyCnt    = (int) ($weeklyLessonCount ?? 0);
$monthlyDone  = (int) ($monthlySessionsDone ?? 0);
$estMonthly   = $weeklyCnt * 4;
$puantajPct   = $estMonthly > 0 ? min(100, (int) round($monthlyDone / $estMonthly * 100)) : 0;
$studentTotal = count($myStudents ?? []);
?>
<div class="card mb-4">
    <div class="card-header d-flex align-center justify-between" style="flex-wrap:wrap;gap:.5rem">
        <div>
            <h2 class="card-title" style="margin:0">Aylık Ders / Puantaj Özeti</h2>
            <div class="text-xs text-muted"><?= date_tr('F Y') ?> dönemi ders yükü ve yoklama takibi</div>
        </div>
        <?php if ($canNote): ?>
        <button type="button" class="btn btn-secondary btn-sm" onclick="openTeacherGuidanceModal()">
            + Rehberliğe Hızlı Gözlem Notu Bırak
        </button>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <div class="stats-grid stats-grid-4" style="margin-bottom:.75rem">
            <div class="stat-card blue">
                <div class="stat-card-label">Haftalık Ders Saati</div>
                <div class="stat-card-value"><?= $weeklyCnt ?></div>
            </div>
            <div class="stat-card green">
                <div class="stat-card-label">Bu Ay İşlenen Oturum</div>
                <div class="stat-card-value"><?= $monthlyDone ?></div>
            </div>
            <div class="stat-card amber">
                <div class="stat-card-label">Aylık Tahmini Hedef</div>
                <div class="stat-card-value"><?= $estMonthly ?></div>
            </div>
            <div class="stat-card purple">
                <div class="stat-card-label">Şubelerimdeki Öğrenci</div>
                <div class="stat-card-value"><?= $studentTotal ?></div>
            </div>
        </div>
        <?php if ($estMonthly > 0): ?>
        <div>
            <div class="d-flex justify-between text-xs text-muted" style="margin-bottom:.25rem">
                <span>Aylık puantaj gerçekleşme oranı (yoklaması alınan dersler)</span>
                <strong>%<?= $puantajPct ?> (<?= $monthlyDone ?> / ~<?= $estMonthly ?> oturum)</strong>
            </div>
            <div class="progress">
                <div class="progress-bar <?= $puantajPct >= 75 ? 'green' : ($puantajPct >= 40 ? 'blue' : 'amber') ?>"
                     style="width:<?= $puantajPct ?>%"></div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="grid-2" style="gap:1rem">

    <!-- Bugünkü Dersler -->
    <div class="card">
        <div class="card-header"><h2 class="card-title">Bugünkü Derslerim</h2><a href="<?= $base ?>/panel/program" class="btn btn-secondary btn-sm">Tüm Program</a></div>
        <?php if (empty($todaySchedule)): ?>
            <div class="empty-state"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/></svg><h3>Bugün ders yok</h3></div>
        <?php else: foreach ($todaySchedule as $cls): ?>
            <div class="list-item">
                <div style="width:4px;height:44px;background:<?= htmlspecialchars($cls['color_hex'] ?? '#2563eb') ?>;border-radius:2px;flex-shrink:0"></div>
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($cls['course_name']) ?></div>
                    <div class="list-item-sub"><?= htmlspecialchars($cls['class_name']) ?><?= $cls['classroom'] ? ' · ' . htmlspecialchars($cls['classroom']) : '' ?></div>
                </div>
                <div class="list-item-right d-flex" style="gap:.5rem;flex-direction:column;align-items:flex-end">
                    <span class="badge badge-blue no-dot"><?= date('H:i', strtotime($cls['time_start'])) ?> – <?= date('H:i', strtotime($cls['time_end'])) ?></span>
                    <a href="<?= $base ?>/panel/yoklama?program_id=<?= $cls['id'] ?>" class="btn btn-primary btn-sm">Yoklama Al</a>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- Alınmamış Yoklamalar -->
    <div class="card">
        <div class="card-header"><h2 class="card-title">Alınmamış Yoklamalar</h2><a href="<?= $base ?>/panel/yoklama" class="btn btn-secondary btn-sm">Tümü</a></div>
        <?php if (empty($pendingAttendance)): ?>
            <div class="empty-state"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg><h3>Tüm yoklamalar alındı</h3></div>
        <?php else: foreach ($pendingAttendance as $pa): ?>
            <div class="list-item">
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($pa['class_name']) ?> — <?= htmlspecialchars($pa['course_name']) ?></div>
                    <div class="list-item-sub"><?= htmlspecialchars($pa['session_date_str']) ?></div>
                </div>
                <div class="list-item-right">
                    <a href="<?= $base ?>/panel/yoklama?program_id=<?= $pa['schedule_id'] ?>&tarih=<?= $pa['d'] ?>" class="btn btn-warning btn-sm">Yoklama Al</a>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- Ödevlerim -->
    <div class="card" style="grid-column:1/-1">
        <div class="card-header"><h2 class="card-title">Yaklaşan Ödev Teslim Tarihleri</h2><a href="<?= $base ?>/panel/odevler" class="btn btn-secondary btn-sm">Tüm Ödevler</a></div>
        <?php if (empty($myAssignments)): ?>
            <div class="empty-state"><p>Yaklaşan ödev yok.</p></div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Ödev Başlığı</th><th>Sınıf</th><th>Ders</th><th>Son Tarih</th><th>Teslim</th></tr></thead>
                <tbody>
                <?php foreach ($myAssignments as $a):
                    $pct = $a['total_students'] > 0 ? round($a['submitted_count']/$a['total_students']*100) : 0;
                ?>
                    <tr>
                        <td><a href="<?= $base ?>/panel/odev/<?= (int) $a['id'] ?>" style="color:inherit;text-decoration:none"><strong><?= htmlspecialchars($a['title']) ?></strong></a></td>
                        <td><?= htmlspecialchars($a['class_name']) ?></td>
                        <td><?= htmlspecialchars($a['course_name']) ?></td>
                        <td class="nowrap"><?= date('d.m.Y', strtotime($a['due_date'])) ?></td>
                        <td>
                            <div class="d-flex align-center" style="gap:.5rem">
                                <div class="progress" style="width:60px"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
                                <span class="text-xs text-muted"><?= $a['submitted_count'] ?>/<?= $a['total_students'] ?></span>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        <div class="card-footer"><?php if (Auth::can('assignments_create')): ?><a href="<?= $base ?>/panel/odevler" class="btn btn-primary btn-sm">+ Yeni Ödev Ver</a><?php endif; ?></div>
    </div>

</div>

<?php if ($canNote): ?>
<!-- Rehberliğe Hızlı Gözlem Notu Modalı (btModal) -->
<div id="teacherGuidanceModal" class="modal-backdrop">
    <div class="modal" style="max-width:520px;width:100%">
        <div class="modal-header">
            <h3 class="modal-title">Rehberliğe Hızlı Gözlem Notu Bırak</h3>
            <button type="button" class="modal-close" onclick="closeTeacherGuidanceModal()" aria-label="Kapat">✕</button>
        </div>
        <form method="POST" action="<?= $base ?>/panel/rehberlik/not/kaydet">
            <?= CSRF::field() ?>
            <input type="hidden" name="return_to" value="/panel/ogretmen">
            <div class="modal-body">
                <?php if (empty($myStudents)): ?>
                    <div class="text-sm text-muted">
                        Ders programınızda aktif şube/öğrenci kaydı bulunamadı.
                    </div>
                <?php else: ?>
                <div class="form-group mb-3">
                    <label class="form-label">Öğrenci <span class="req">*</span></label>
                    <select name="student_id" class="form-control" required>
                        <option value="">— Öğrenci Seçin —</option>
                        <?php foreach ($myStudents as $st): ?>
                        <option value="<?= (int) $st['id'] ?>">
                            <?= htmlspecialchars($st['first_name'] . ' ' . $st['last_name']) ?>
                            <?= !empty($st['class_name']) ? ' (' . htmlspecialchars($st['class_name']) . ')' : '' ?>
                            <?= !empty($st['student_number']) ? ' · #' . htmlspecialchars($st['student_number']) : '' ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row cols-2">
                    <div class="form-group">
                        <label class="form-label">Kategori</label>
                        <select name="category" class="form-control">
                            <option value="akademik">Akademik</option>
                            <option value="devamsizlik">Devamsızlık</option>
                            <option value="psikolojik">Psikolojik / Davranış</option>
                            <option value="kariyer">Kariyer / Hedef</option>
                            <option value="diger">Diğer</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Tarih</label>
                        <input type="date" name="session_date" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                </div>
                <input type="hidden" name="session_type" value="bireysel">
                <div class="form-group mb-3">
                    <label class="form-label">Gözlem Notu <span class="req">*</span></label>
                    <textarea name="note" class="form-control" rows="4" required
                              placeholder="Öğrenciyle ilgili ders içi gözleminizi veya rehberlik birimine iletmek istediğiniz durumu yazın..."></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">Önerilen Aksiyon <span class="text-xs text-muted">(İsteğe bağlı)</span></label>
                    <input type="text" name="action_taken" class="form-control"
                           placeholder="Örn: Veli görüşmesi, etüt desteği, birebir takip...">
                </div>
                <div class="text-xs text-muted" style="margin-top:.5rem">
                    Not: Öğretmen gözlem notları rehberlik biriminin erişimine açık (gizli olmayan) kayıt olarak eklenir.
                </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeTeacherGuidanceModal()">İptal</button>
                <?php if (!empty($myStudents)): ?>
                <button type="submit" class="btn btn-primary">Rehberliğe Gönder</button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<script>
function openTeacherGuidanceModal() {
    var el = document.getElementById('teacherGuidanceModal');
    if (!el) return;
    if (window.btModal && typeof window.btModal.open === 'function') {
        window.btModal.open('teacherGuidanceModal');
    } else if (typeof openModal === 'function') {
        openModal('teacherGuidanceModal');
    } else {
        el.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
}
function closeTeacherGuidanceModal() {
    var el = document.getElementById('teacherGuidanceModal');
    if (!el) return;
    if (window.btModal && typeof window.btModal.close === 'function') {
        window.btModal.close('teacherGuidanceModal');
    } else if (typeof closeModal === 'function') {
        closeModal('teacherGuidanceModal');
    } else {
        el.classList.remove('open');
        document.body.style.overflow = '';
    }
}
</script>
<?php endif; ?>
