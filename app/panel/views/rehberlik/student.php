<?php /* Öğrenci Rehberlik Sayfası */ ?>
<?php
$catLabels = ['akademik'=>'Akademik','psikolojik'=>'Psikolojik','kariyer'=>'Kariyer',
              'devamsizlik'=>'Devamsızlık','diger'=>'Diğer'];
$catColors = ['akademik'=>'blue','psikolojik'=>'purple','kariyer'=>'green',
              'devamsizlik'=>'amber','diger'=>'gray'];
$typeLabels = ['bireysel'=>'Bireysel','grup'=>'Grup',
               'veli_gorusmesi'=>'Veli Görüşmesi','telefon'=>'Telefon'];
$initials = strtoupper(mb_substr($student['first_name'],0,1).mb_substr($student['last_name'],0,1));
?>

<!-- Öğrenci Başlık -->
<div class="card mb-4" style="background:linear-gradient(135deg,#4f46e5,#7c3aed);border:none;color:#fff">
    <div class="card-body d-flex align-center justify-between" style="flex-wrap:wrap;gap:1rem">
        <div class="d-flex align-center" style="gap:1rem">
            <?php if ($student['photo_path']): ?>
                <img src="<?= htmlspecialchars($student['photo_path']) ?>"
                     style="width:64px;height:64px;border-radius:50%;object-fit:cover;border:3px solid rgba(255,255,255,.3)" alt="">
            <?php else: ?>
                <div style="width:64px;height:64px;border-radius:50%;background:rgba(255,255,255,.2);
                            display:flex;align-items:center;justify-content:center;
                            font-size:1.5rem;font-weight:700;flex-shrink:0">
                    <?= $initials ?>
                </div>
            <?php endif; ?>
            <div>
                <div style="font-size:1.25rem;font-weight:700">
                    <?= htmlspecialchars($student['first_name'].' '.$student['last_name']) ?>
                </div>
                <div style="opacity:.8;font-size:.875rem;margin-top:.25rem">
                    <?= htmlspecialchars($student['student_number'] ?? '—') ?>
                    <?php if ($student['class_name']): ?> · <?= htmlspecialchars($student['class_name']) ?><?php endif; ?>
                    <?php if ($student['school_grade']): ?> · <?= htmlspecialchars($student['school_grade']) ?><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="d-flex" style="gap:.625rem">
            <a href="<?= $base ?>/panel/ogrenci/<?= $student['id'] ?>" style="color:rgba(255,255,255,.85);text-decoration:none;font-size:.875rem">
                Tam Profil →
            </a>
        </div>
    </div>
</div>

<div class="grid-2" style="gap:1rem;align-items:start">

    <!-- Sol: Özet + Yeni Not Formu -->
    <div style="display:flex;flex-direction:column;gap:1rem">

        <!-- Devamsızlık Özeti -->
        <div class="card">
            <div class="card-header"><h2 class="card-title">Son 60 Gün Devamsızlık</h2></div>
            <div class="card-body">
                <?php if (!empty($attendance['total'])): ?>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.625rem">
                    <?php
                    $attItems = [
                        ['Katıldı',    $attendance['present'] ?? 0, 'green'],
                        ['Gelmedi',    $attendance['absent']  ?? 0, 'red'],
                        ['Geç Geldi',  $attendance['late']    ?? 0, 'amber'],
                        ['Mazeretli',  $attendance['excused'] ?? 0, 'blue'],
                    ];
                    foreach ($attItems as [$lbl, $val, $clr]):
                    ?>
                    <div style="text-align:center;padding:.625rem;border-radius:var(--r-md);background:var(--content-bg)">
                        <div class="text-xl fw-700" style="color:var(--<?= $clr === 'green' ? 'success' : ($clr === 'red' ? 'danger' : ($clr === 'amber' ? 'warning' : 'primary')) ?>)">
                            <?= $val ?>
                        </div>
                        <div class="text-xs text-muted"><?= $lbl ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="text-sm text-muted" style="text-align:center;padding:1rem">Yoklama verisi yok</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Kategori Dağılımı -->
        <?php if (!empty($catStats)): ?>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Görüşme Kategorileri</h2></div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:.5rem">
                <?php
                $total = array_sum($catStats);
                foreach ($catStats as $cat => $cnt):
                    $pct = $total > 0 ? round($cnt / $total * 100) : 0;
                    $cc  = $catColors[$cat] ?? 'gray';
                ?>
                <div>
                    <div class="d-flex justify-between" style="margin-bottom:.25rem">
                        <span class="text-sm"><?= $catLabels[$cat] ?? $cat ?></span>
                        <span class="text-sm text-muted"><?= $cnt ?></span>
                    </div>
                    <div class="progress">
                        <div class="progress-bar <?= $cc ?>" style="width:<?= $pct ?>%"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Veli Bilgisi -->
        <?php if (!empty($guardians)): ?>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Veliler</h2></div>
            <?php foreach ($guardians as $g): ?>
            <div class="list-item">
                <div class="avatar avatar-sm avatar-purple"><?= strtoupper(mb_substr($g['first_name'],0,1)) ?></div>
                <div class="list-item-body">
                    <div class="list-item-title"><?= htmlspecialchars($g['first_name'].' '.$g['last_name']) ?></div>
                    <div class="list-item-sub"><?= htmlspecialchars($g['relationship']) ?></div>
                </div>
                <div class="list-item-right">
                    <a href="tel:<?= htmlspecialchars(Phone::telHref($g['phone'])) ?>" class="btn btn-secondary btn-sm">
                        <?= htmlspecialchars(Phone::display($g['phone'])) ?>
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Yeni Görüşme Formu -->
        <?php if ($canEdit): ?>
        <div class="card">
            <div class="card-header"><h2 class="card-title">Yeni Görüşme Notu</h2></div>
            <div class="card-body">
                <form method="POST" action="<?= $base ?>/panel/rehberlik/not/kaydet">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="student_id" value="<?= $student['id'] ?>">

                    <div class="form-row cols-2">
                        <div class="form-group">
                            <label class="form-label">Görüşme Tarihi</label>
                            <input type="date" name="session_date" class="form-control"
                                   value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Görüşme Türü</label>
                            <select name="session_type" class="form-control">
                                <option value="bireysel">Bireysel</option>
                                <option value="grup">Grup</option>
                                <option value="veli_gorusmesi">Veli Görüşmesi</option>
                                <option value="telefon">Telefon</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Kategori</label>
                        <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
                            <?php foreach ($catLabels as $cv => $cl):
                                $cc = $catColors[$cv];
                            ?>
                            <label style="cursor:pointer">
                                <input type="radio" name="category" value="<?= $cv ?>"
                                       <?= $cv === 'diger' ? 'checked' : '' ?>
                                       style="position:absolute;opacity:0;width:0"
                                       class="cat-radio">
                                <span class="badge badge-<?= $cc ?> no-dot cat-label"
                                      style="cursor:pointer;opacity:.4;transition:opacity .1s;padding:.375rem .75rem">
                                    <?= $cl ?>
                                </span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Görüşme Notu <span class="req">*</span></label>
                        <textarea name="note" class="form-control" rows="4" required
                                  placeholder="Görüşme detayları, öğrencinin durumu..."></textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Alınan Önlem / Aksiyon</label>
                        <textarea name="action_taken" class="form-control" rows="2"
                                  placeholder="Yapılan yönlendirme, alınan kararlar..."></textarea>
                    </div>

                    <div class="form-row cols-2">
                        <div class="form-group">
                            <label class="form-label">Takip Tarihi</label>
                            <input type="date" name="follow_up_date" class="form-control">
                        </div>
                        <div class="form-group d-flex align-center" style="gap:.5rem;padding-top:1.75rem">
                            <input type="checkbox" name="is_confidential" id="isConfidential"
                                   value="1" checked style="width:18px;height:18px">
                            <label for="isConfidential" class="form-label" style="margin:0;cursor:pointer;font-size:.8rem">
                                Gizli not
                            </label>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                        Görüşme Notunu Kaydet
                    </button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Sağ: Görüşme Geçmişi -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Görüşme Geçmişi</h2>
            <span class="badge badge-purple no-dot"><?= count($notes) ?></span>
        </div>

        <?php if (empty($notes)): ?>
            <div class="empty-state">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                <h3>Görüşme notu yok</h3>
                <p>Henüz bu öğrenci için görüşme kaydı oluşturulmamış.</p>
            </div>
        <?php else: ?>

        <?php foreach ($notes as $n):
            $cc = $catColors[$n['category']] ?? 'gray';
        ?>
        <div style="padding:1rem 1.25rem;border-bottom:1px solid var(--border-color)">
            <!-- Not Başlık -->
            <div class="d-flex align-center justify-between" style="margin-bottom:.5rem;flex-wrap:wrap;gap:.375rem">
                <div class="d-flex align-center" style="gap:.375rem;flex-wrap:wrap">
                    <span class="badge badge-<?= $cc ?> no-dot"><?= htmlspecialchars($catLabels[$n['category']] ?? $n['category']) ?></span>
                    <span class="badge badge-blue no-dot"><?= htmlspecialchars($typeLabels[$n['session_type']] ?? $n['session_type']) ?></span>
                    <?php if ($n['is_confidential']): ?>
                    <span class="badge badge-red no-dot" style="font-size:.65rem">Gizli</span>
                    <?php endif; ?>
                </div>
                <div class="d-flex align-center" style="gap:.5rem">
                    <span class="text-sm text-muted nowrap"><?= date('d.m.Y', strtotime($n['session_date'])) ?></span>
                    <?php if (!empty($canUpdate)): ?>
                    <a href="<?= $base ?>/panel/rehberlik/not/<?= $n['id'] ?>/duzenle"
                       class="btn btn-secondary btn-sm" title="Düzenle">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                    </a>
                    <?php endif; ?>
                    <?php if (!empty($canDelete)): ?>
                    <form method="POST" action="<?= $base ?>/panel/rehberlik/not/<?= $n['id'] ?>/sil"
                          style="display:inline"
                          onsubmit="return confirm('Bu notu silmek istediğinizden emin misiniz?')">
                        <?= CSRF::field() ?>
                        <button type="submit" class="btn btn-sm" style="color:var(--danger);background:none;border:1px solid var(--danger)" title="Sil">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Not İçeriği -->
            <p class="text-sm" style="margin:0 0 .5rem;line-height:1.6;white-space:pre-line">
                <?= htmlspecialchars($n['note']) ?>
            </p>

            <!-- Aksiyon -->
            <?php if (!empty($n['action_taken'])): ?>
            <div style="background:var(--content-bg);border-radius:var(--r-md);padding:.5rem .75rem;margin-bottom:.5rem">
                <div class="text-xs text-muted" style="margin-bottom:.25rem">Alınan Önlem:</div>
                <div class="text-sm"><?= htmlspecialchars($n['action_taken']) ?></div>
            </div>
            <?php endif; ?>

            <!-- Alt Satır -->
            <div class="d-flex justify-between align-center" style="flex-wrap:wrap;gap:.375rem">
                <span class="text-xs text-muted"><?= htmlspecialchars($n['counselor_name']) ?></span>
                <?php if ($n['follow_up_date']): ?>
                <?php
                $daysLeft = (int) ceil((strtotime($n['follow_up_date']) - time()) / 86400);
                $isPast   = $daysLeft < 0;
                ?>
                <span class="badge badge-<?= $isPast ? 'gray' : ($daysLeft <= 2 ? 'red' : 'amber') ?> no-dot" style="font-size:.7rem">
                    Takip: <?= date('d.m.Y', strtotime($n['follow_up_date'])) ?>
                    <?= $isPast ? '(geçti)' : "($daysLeft gün)" ?>
                </span>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <?php endif; ?>
    </div>

</div><!-- /grid-2 -->

<script>
// Kategori radio butonları
document.querySelectorAll('.cat-radio').forEach(r => {
    r.addEventListener('change', function() {
        document.querySelectorAll('.cat-label').forEach(l => l.style.opacity = '.4');
        this.nextElementSibling.style.opacity = '1';
    });
    if (r.checked) r.nextElementSibling.style.opacity = '1';
});
</script>
