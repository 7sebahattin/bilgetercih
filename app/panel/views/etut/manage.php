<?php
/**
 * Birebir / Etüt Randevu Yönetimi — Öğretmen, İdare, Rehberlik, Ortak & Kurucu Görünümü
 * GET /panel/etut
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');

$trDays = [
    1 => 'Pzt',
    2 => 'Sal',
    3 => 'Çar',
    4 => 'Per',
    5 => 'Cum',
    6 => 'Cmt',
    7 => 'Paz',
];
$fmtDate = static function (?string $dateStr) use ($trDays): string {
    if (!$dateStr) return '—';
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    $dow = $trDays[(int) date('N', $ts)] ?? '';
    return date('d.m.Y', $ts) . ($dow !== '' ? ' · ' . $dow : '');
};
$fmtTime = static fn(?string $s, ?string $end): string =>
    substr((string) ($s ?? ''), 0, 5) . ' – ' . substr((string) ($end ?? ''), 0, 5);
?>

<div class="page-header mb-4">
    <div class="page-header-left">
        <h1><?= !empty($isTeacherOnly) ? 'Birebir / Etüt Programım' : 'Birebir / Etüt Yönetimi' ?></h1>
        <p>
            <?php if (!empty($canManage)): ?>
                Müsait birebir saatlerini yönetin, gelen talepleri onaylayın ve "Konu Kapandı" geri bildirimlerini kaydedin
            <?php else: ?>
                Kurum genelindeki birebir ve etüt randevu takibini salt okuma modunda görüntüleyin
            <?php endif; ?>
        </p>
    </div>
    <?php if (!empty($canManage) && Auth::can('etut_create')): ?>
    <div class="page-header-right d-flex gap-2" style="flex-wrap:wrap">
        <button type="button" class="btn btn-secondary btn-sm" onclick="openAssignModal(0)"
                <?= empty($assignableSlots) ? 'disabled title="Önce müsait bir etüt saati ekleyin"' : '' ?>>
            + Öğrenciye Randevu Ata
        </button>
        <button type="button" class="btn btn-primary btn-sm" onclick="openSlotModal()">
            + Yeni Müsait Saat Ekle
        </button>
    </div>
    <?php endif; ?>
</div>

<!-- İstatistik Kartları -->
<div class="stats-grid stats-grid-4 mb-4">
    <div class="stat-card blue">
        <div class="stat-card-label">Aktif Etüt Saati</div>
        <div class="stat-card-value"><?= (int) ($stats['active_slots'] ?? 0) ?></div>
        <div class="stat-card-sub">Yaklaşan açık birebir slotları</div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Onay Bekleyen Talep</div>
        <div class="stat-card-value"><?= (int) ($stats['pending'] ?? 0) ?></div>
        <div class="stat-card-sub">Yanıt bekleyen öğrenci talepleri</div>
    </div>
    <div class="stat-card cyan">
        <div class="stat-card-label">Onaylı Yaklaşan</div>
        <div class="stat-card-value"><?= (int) ($stats['approved_upcoming'] ?? 0) ?></div>
        <div class="stat-card-sub">Planlanmış birebir randevular</div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">Tamamlanan Birebir</div>
        <div class="stat-card-value"><?= (int) ($stats['completed'] ?? 0) ?></div>
        <div class="stat-card-sub">Konu değerlendirmesi yapılanlar</div>
    </div>
</div>

<!-- Filtre Çubuğu -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= $e($base) ?>/panel/etut" class="d-flex" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">
            <?php if (empty($isTeacherOnly)): ?>
            <div class="form-group mb-0" style="min-width:170px;flex:1">
                <label class="form-label text-xs">Öğretmen</label>
                <select name="ogretmen" class="form-control">
                    <option value="">Tüm Öğretmenler</option>
                    <?php foreach ($teachers ?? [] as $t): ?>
                    <option value="<?= (int) $t['id'] ?>" <?= (int) ($filterTeacher ?? 0) === (int) $t['id'] ? 'selected' : '' ?>>
                        <?= $e($t['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="form-group mb-0" style="min-width:150px;flex:1">
                <label class="form-label text-xs">Ders</label>
                <select name="ders" class="form-control">
                    <option value="">Tüm Dersler</option>
                    <?php foreach ($courses ?? [] as $co): ?>
                    <option value="<?= (int) $co['id'] ?>" <?= (int) ($filterCourse ?? 0) === (int) $co['id'] ? 'selected' : '' ?>>
                        <?= $e($co['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-0" style="min-width:140px">
                <label class="form-label text-xs">Durum</label>
                <select name="durum" class="form-control">
                    <option value="">Tüm Durumlar</option>
                    <?php foreach ($statusMeta ?? [] as $sk => $sm): ?>
                    <option value="<?= $e($sk) ?>" <?= ($filterStatus ?? '') === $sk ? 'selected' : '' ?>>
                        <?= $e($sm['label']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-0" style="min-width:140px">
                <label class="form-label text-xs">Tarih Aralığı</label>
                <select name="aralik" class="form-control">
                    <option value="upcoming" <?= ($filterRange ?? 'upcoming') === 'upcoming' ? 'selected' : '' ?>>Yaklaşan</option>
                    <option value="today"    <?= ($filterRange ?? '') === 'today' ? 'selected' : '' ?>>Bugün</option>
                    <option value="week"     <?= ($filterRange ?? '') === 'week' ? 'selected' : '' ?>>Gelecek 7 Gün</option>
                    <option value="all"      <?= ($filterRange ?? '') === 'all' ? 'selected' : '' ?>>Tümü (Geçmiş Dahil)</option>
                </select>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm">Uygula</button>
                <a href="<?= $e($base) ?>/panel/etut" class="btn btn-secondary btn-sm">Sıfırla</a>
            </div>
        </form>
    </div>
</div>

<!-- 1. GELEN RANDEVU TALEPLERİ & KAYITLAR -->
<div class="card mb-4">
    <div class="card-header">
        <h2 class="card-title">Birebir / Etüt Randevuları</h2>
        <span class="badge badge-blue no-dot"><?= count($bookings ?? []) ?> kayıt</span>
    </div>
    <?php if (empty($bookings)): ?>
    <div class="empty-state" style="padding:2.25rem 1rem">
        <h3>Seçili filtrelere uygun randevu bulunamadı</h3>
        <p class="mb-0">Yeni randevu talepleri geldiğinde veya öğrenciye randevu atadığınızda burada listelenir.</p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table" id="etutBookingsTable">
            <thead>
                <tr>
                    <th>Tarih & Saat</th>
                    <th>Öğrenci</th>
                    <?php if (empty($isTeacherOnly)): ?><th>Öğretmen</th><?php endif; ?>
                    <th>Ders & Konu</th>
                    <th>Durum</th>
                    <th>Öğretmen Notu</th>
                    <?php if (!empty($canManage)): ?><th>İşlemler</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($bookings as $b):
                $st         = $statusMeta[$b['status']] ?? ['label' => $b['status'], 'badge' => 'gray'];
                $canActRow  = !empty($canManage) && (empty($isTeacherOnly) || (int) $b['teacher_id'] === (int) ($currentUserId ?? 0));
                $summaryStr = ($b['student_name'] ?? '') . ' · ' . date('d.m.Y', strtotime((string) $b['slot_date'])) . ' ' . $fmtTime($b['start_time'], $b['end_time']);
            ?>
                <tr>
                    <td data-label="Tarih & Saat" class="nowrap">
                        <div class="fw-600"><?= $e($fmtDate($b['slot_date'])) ?></div>
                        <div class="text-xs text-muted">
                            <?= $e($fmtTime($b['start_time'], $b['end_time'])) ?>
                            <?= !empty($b['classroom']) ? ' · ' . $e($b['classroom']) : '' ?>
                        </div>
                    </td>
                    <td data-label="Öğrenci">
                        <strong><?= $e($b['student_name']) ?></strong>
                        <?php if (!empty($b['class_name']) || !empty($b['student_number'])): ?>
                        <div class="text-xs text-muted">
                            <?= $e(implode(' · ', array_filter([$b['class_name'] ?? '', !empty($b['student_number']) ? '#' . $b['student_number'] : '']))) ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <?php if (empty($isTeacherOnly)): ?>
                    <td data-label="Öğretmen" class="text-sm"><?= $e($b['teacher_name']) ?></td>
                    <?php endif; ?>
                    <td data-label="Ders & Konu">
                        <div class="text-xs fw-600" style="color:<?= $e($b['color_hex'] ?: 'var(--primary)') ?>">
                            <?= $e($b['course_name'] ?: 'Genel Birebir') ?>
                        </div>
                        <div class="text-sm"><?= $e($b['topic'] ?: '—') ?></div>
                    </td>
                    <td data-label="Durum">
                        <span class="badge badge-<?= $e($st['badge']) ?>"><?= $e($st['label']) ?></span>
                    </td>
                    <td data-label="Öğretmen Notu" class="text-sm">
                        <?php if (!empty($b['teacher_note'])): ?>
                        <div style="max-width:240px;white-space:normal;text-align:left;background:var(--content-bg);border-left:3px solid var(--success);padding:.35rem .55rem;border-radius:var(--r-sm)">
                            <?= nl2br($e($b['teacher_note'])) ?>
                        </div>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <?php if (!empty($canManage)): ?>
                    <td data-label="" class="td-actions">
                        <?php if ($canActRow): ?>
                        <div class="d-flex gap-1" style="flex-wrap:wrap;justify-content:flex-end">
                            <?php if ($b['status'] === 'pending' && Auth::can('etut_update')): ?>
                            <form method="POST" action="<?= $e($base) ?>/panel/etut/randevu/<?= (int) $b['id'] ?>/durum" style="margin:0">
                                <?= CSRF::field() ?>
                                <input type="hidden" name="status" value="approved">
                                <button type="submit" class="btn btn-success btn-xs">Onayla</button>
                            </form>
                            <?php endif; ?>

                            <?php if (in_array($b['status'], ['pending', 'approved', 'completed', 'absent'], true) && Auth::can('etut_update')): ?>
                            <button type="button"
                                    class="btn btn-primary btn-xs"
                                    onclick="openStatusModal(<?= (int) $b['id'] ?>, <?= $e(json_encode($summaryStr, JSON_UNESCAPED_UNICODE)) ?>, <?= $e(json_encode($b['status'] === 'pending' ? 'completed' : $b['status'], JSON_UNESCAPED_UNICODE)) ?>, <?= $e(json_encode((string) ($b['teacher_note'] ?? ''), JSON_UNESCAPED_UNICODE)) ?>)">
                                <?= $b['status'] === 'completed' ? 'Notu Düzenle' : 'Tamamla / Not' ?>
                            </button>
                            <?php endif; ?>

                            <?php if (in_array($b['status'], ['pending', 'approved'], true) && Auth::can('etut_delete')): ?>
                            <form method="POST" action="<?= $e($base) ?>/panel/etut/randevu/<?= (int) $b['id'] ?>/iptal" style="margin:0"
                                  onsubmit="return confirm('Bu randevuyu iptal etmek istediğinize emin misiniz?')">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-secondary btn-xs" style="color:var(--danger)">İptal</button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- 2. AÇILMIŞ MÜSAİT ETÜT SAATLERİ (SLOTLAR) -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Açılmış Birebir / Etüt Saatleri</h2>
        <span class="badge badge-gray no-dot"><?= count($slots ?? []) ?> slot</span>
    </div>
    <?php if (empty($slots)): ?>
    <div class="empty-state" style="padding:2.25rem 1rem">
        <h3>Henüz etüt saati tanımlanmamış</h3>
        <p class="mb-0">
            <?php if (!empty($canManage)): ?>
                Sağ üstteki <strong>+ Yeni Müsait Saat Ekle</strong> butonuna basarak birebir veya grup etüt saati açabilirsiniz.
            <?php else: ?>
                Seçilen filtrelere uygun açık etüt saati bulunmuyor.
            <?php endif; ?>
        </p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Tarih & Saat</th>
                    <?php if (empty($isTeacherOnly)): ?><th>Öğretmen</th><?php endif; ?>
                    <th>Ders</th>
                    <th>Derslik</th>
                    <th>Doluluk</th>
                    <th>Durum</th>
                    <th>Not</th>
                    <?php if (!empty($canManage)): ?><th>İşlemler</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($slots as $s):
                $booked   = (int) ($s['booked_count'] ?? 0);
                $maxSt    = (int) ($s['max_students'] ?? 1);
                $isActive = (int) ($s['is_active'] ?? 1) === 1;
                $isFull   = $booked >= $maxSt;
                $isPast   = ($s['slot_date'] < date('Y-m-d')) || ($s['slot_date'] === date('Y-m-d') && $s['end_time'] <= date('H:i:s'));
                $canEdit  = !empty($canManage) && (empty($isTeacherOnly) || (int) $s['teacher_id'] === (int) ($currentUserId ?? 0));
                $colorHex = $s['color_hex'] ?? '#2563eb';
            ?>
                <tr style="<?= !$isActive ? 'opacity:.6' : '' ?>">
                    <td data-label="Tarih & Saat" class="nowrap">
                        <div class="fw-600"><?= $e($fmtDate($s['slot_date'])) ?></div>
                        <div class="text-xs text-muted"><?= $e($fmtTime($s['start_time'], $s['end_time'])) ?></div>
                    </td>
                    <?php if (empty($isTeacherOnly)): ?>
                    <td data-label="Öğretmen"><strong><?= $e($s['teacher_name']) ?></strong></td>
                    <?php endif; ?>
                    <td data-label="Ders">
                        <?php if (!empty($s['course_name'])): ?>
                        <span class="badge no-dot" style="background:<?= $e($colorHex) ?>18;color:<?= $e($colorHex) ?>">
                            <?= $e($s['course_name']) ?>
                        </span>
                        <?php else: ?>
                        <span class="text-muted text-sm">Genel Birebir</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Derslik" class="text-sm text-muted"><?= $e($s['classroom'] ?: '—') ?></td>
                    <td data-label="Doluluk">
                        <span class="badge badge-<?= $isFull ? 'red' : ($booked > 0 ? 'amber' : 'green') ?> no-dot">
                            <?= $booked ?> / <?= $maxSt ?>
                        </span>
                        <?php if ((int) ($s['pending_count'] ?? 0) > 0): ?>
                        <span class="text-xs text-warning fw-600" style="margin-left:.25rem">
                            (<?= (int) $s['pending_count'] ?> bekliyor)
                        </span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Durum">
                        <?php if (!$isActive): ?>
                        <span class="badge badge-gray">Pasif</span>
                        <?php elseif ($isPast): ?>
                        <span class="badge badge-gray">Geçmiş</span>
                        <?php elseif ($isFull): ?>
                        <span class="badge badge-red">Dolu</span>
                        <?php else: ?>
                        <span class="badge badge-green">Müsait</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Not" class="text-sm text-muted"><?= $e($s['notes'] ?: '—') ?></td>
                    <?php if (!empty($canManage)): ?>
                    <td data-label="" class="td-actions">
                        <?php if ($canEdit): ?>
                        <div class="d-flex gap-1" style="flex-wrap:wrap;justify-content:flex-end">
                            <?php if ($isActive && !$isPast && !$isFull && Auth::can('etut_create')): ?>
                            <button type="button" class="btn btn-secondary btn-xs"
                                    onclick="openAssignModal(<?= (int) $s['id'] ?>)">
                                Öğrenci Ata
                            </button>
                            <?php endif; ?>
                            <?php if ($isActive && Auth::can('etut_delete')): ?>
                            <form method="POST" action="<?= $e($base) ?>/panel/etut/slot/<?= (int) $s['id'] ?>/sil" style="margin:0"
                                  onsubmit="return confirm('Bu etüt saatini silmek / kapatmak istediğinize emin misiniz? Aktif randevusu varsa pasife alınacaktır.')">
                                <?= CSRF::field() ?>
                                <button type="submit" class="btn btn-secondary btn-xs" style="color:var(--danger)">
                                    <?= $booked > 0 ? 'Kapat' : 'Sil' ?>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php if (!empty($canManage)): ?>
<!-- ── MODAL 1: YENİ MÜSAİT SAAT (SLOT) EKLE ─────────────────────── -->
<div id="slotModal" class="modal-backdrop">
    <div class="modal" style="max-width:540px">
        <div class="modal-header">
            <h3 class="modal-title">Yeni Müsait Birebir / Etüt Saati</h3>
            <button type="button" class="modal-close" data-modal-close="slotModal" aria-label="Kapat">✕</button>
        </div>
        <form method="POST" action="<?= $e($base) ?>/panel/etut/slot-ekle" data-submit-once>
            <?= CSRF::field() ?>
            <div class="modal-body">
                <div class="form-row cols-2">
                    <?php if (empty($isTeacherOnly)): ?>
                    <div class="form-group">
                        <label class="form-label">Öğretmen <span class="req">*</span></label>
                        <select name="teacher_id" class="form-control" required>
                            <option value="">— Öğretmen Seçin —</option>
                            <?php foreach ($teachers ?? [] as $t): ?>
                            <option value="<?= (int) $t['id'] ?>" <?= (int) ($currentUserId ?? 0) === (int) $t['id'] ? 'selected' : '' ?>>
                                <?= $e($t['name']) ?><?= !empty($t['role_label']) ? ' (' . $e($t['role_label']) . ')' : '' ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php else: ?>
                    <input type="hidden" name="teacher_id" value="<?= (int) ($currentUserId ?? 0) ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label class="form-label">Ders (Opsiyonel)</label>
                        <select name="course_id" class="form-control">
                            <option value="">— Genel Birebir —</option>
                            <?php foreach ($courses ?? [] as $co): ?>
                            <option value="<?= (int) $co['id'] ?>"><?= $e($co['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Tarih <span class="req">*</span></label>
                        <input type="date" name="slot_date" class="form-control" required
                               min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Derslik / Salon</label>
                        <input type="text" name="classroom" class="form-control" maxlength="60" placeholder="Örn: Etüt-2 / B-104">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Başlangıç Saati <span class="req">*</span></label>
                        <input type="time" name="start_time" class="form-control" required value="15:00">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Bitiş Saati <span class="req">*</span></label>
                        <input type="time" name="end_time" class="form-control" required value="15:40">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Maksimum Öğrenci <span class="req">*</span></label>
                        <input type="number" name="max_students" class="form-control" required min="1" max="15" value="1">
                        <div class="form-hint">1 = Birebir, 2–15 = Grup Etüt</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Kısa Açıklama</label>
                        <input type="text" name="notes" class="form-control" maxlength="255" placeholder="Örn: TYT Matematik soru çözümü">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="slotModal">İptal</button>
                <button type="submit" class="btn btn-primary">Saati Kaydet</button>
            </div>
        </form>
    </div>
</div>

<!-- ── MODAL 2: ÖĞRENCİ ADINA RANDEVU ATA ────────────────────────── -->
<div id="assignModal" class="modal-backdrop">
    <div class="modal" style="max-width:520px">
        <div class="modal-header">
            <h3 class="modal-title">Öğrenci Adına Randevu Ata</h3>
            <button type="button" class="modal-close" data-modal-close="assignModal" aria-label="Kapat">✕</button>
        </div>
        <form method="POST" action="<?= $e($base) ?>/panel/etut/randevu-al" data-submit-once>
            <?= CSRF::field() ?>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Birebir / Etüt Saati <span class="req">*</span></label>
                    <select name="slot_id" id="assignSlotSelect" class="form-control" required>
                        <option value="">— Müsait Saat Seçin —</option>
                        <?php foreach ($assignableSlots ?? [] as $as):
                            $rem = max(0, (int) $as['max_students'] - (int) $as['booked_count']);
                            $lbl = date('d.m.Y', strtotime((string) $as['slot_date']))
                                 . ' ' . $fmtTime($as['start_time'], $as['end_time'])
                                 . ' — ' . ($as['teacher_name'] ?? '')
                                 . (!empty($as['course_name']) ? ' (' . $as['course_name'] . ')' : '')
                                 . " [{$rem} boş]";
                        ?>
                        <option value="<?= (int) $as['id'] ?>"><?= $e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Öğrenci Ara & Seç <span class="req">*</span></label>
                    <input type="text" id="assignStudentFilter" class="form-control mb-2"
                           placeholder="İsim, sınıf veya öğrenci no ile filtrele...">
                    <select name="student_id" id="assignStudentSelect" class="form-control" required>
                        <option value="">— Öğrenci Seçin —</option>
                        <?php foreach ($students ?? [] as $stu):
                            $stuLabel = $stu['name']
                                . (!empty($stu['class_name']) ? ' · ' . $stu['class_name'] : '')
                                . (!empty($stu['student_number']) ? ' (#' . $stu['student_number'] . ')' : '');
                        ?>
                        <option value="<?= (int) $stu['id'] ?>"><?= $e($stuLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label class="form-label">Çalışılacak Konu / Hedef</label>
                    <textarea name="topic" class="form-control" rows="3" maxlength="255"
                              placeholder="Örn: Paragraf hız tekniği / Deneme analizi"></textarea>
                    <div class="form-hint">Personel tarafından atanan randevular doğrudan <strong>Onaylandı</strong> olarak kaydedilir.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="assignModal">İptal</button>
                <button type="submit" class="btn btn-primary">Randevuyu Oluştur</button>
            </div>
        </form>
    </div>
</div>

<!-- ── MODAL 3: DURUM & "KONU KAPANDI" NOTU GÜNCELLE ─────────────── -->
<div id="statusModal" class="modal-backdrop">
    <div class="modal" style="max-width:520px">
        <div class="modal-header">
            <h3 class="modal-title">Randevu Durumu & Öğretmen Notu</h3>
            <button type="button" class="modal-close" data-modal-close="statusModal" aria-label="Kapat">✕</button>
        </div>
        <form method="POST" action="" id="statusUpdateForm" data-submit-once>
            <?= CSRF::field() ?>
            <div class="modal-body">
                <div style="background:var(--content-bg);border:1px solid var(--border);border-radius:var(--r-md);padding:.75rem 1rem;margin-bottom:1rem">
                    <div class="text-xs text-muted fw-600 mb-1">Seçilen Randevu</div>
                    <div class="fw-700" id="statusModalSummary">—</div>
                </div>

                <div class="form-group">
                    <label class="form-label">Randevu Durumu <span class="req">*</span></label>
                    <select name="status" id="statusModalSelect" class="form-control" required>
                        <option value="approved">Onaylandı</option>
                        <option value="completed">Tamamlandı</option>
                        <option value="absent">Gelmedi</option>
                        <option value="cancelled">İptal Edildi</option>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label class="form-label" for="statusModalNote">Öğretmen Değerlendirme / "Konu Kapandı" Notu</label>
                    <div class="d-flex gap-1 mb-2" style="flex-wrap:wrap">
                        <button type="button" class="btn btn-secondary btn-xs" onclick="appendStatusPreset('Konu kapandı — eksikler giderildi.')">+ Konu Kapandı</button>
                        <button type="button" class="btn btn-secondary btn-xs" onclick="appendStatusPreset('Ek soru çözümü ve tekrar önerildi.')">+ Ek Tekrar Önerildi</button>
                        <button type="button" class="btn btn-secondary btn-xs" onclick="appendStatusPreset('Öğrenci randevuya katılım sağlamadı.')">+ Katılmadı</button>
                    </div>
                    <textarea id="statusModalNote" name="teacher_note" class="form-control" rows="4" maxlength="2000"
                              placeholder="Konunun anlaşılma durumu, çözülen sorular ve veliye/öğrenciye notunuz..."></textarea>
                    <div class="form-hint">Kaydedildiğinde öğrenciye ve bağlı velilerine uygulama içi bildirim gönderilir.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="statusModal">Vazgeç</button>
                <button type="submit" class="btn btn-primary">Kaydet & Bildir</button>
            </div>
        </form>
    </div>
</div>

<script>
(function() {
    var basePath = <?= json_encode($base, JSON_UNESCAPED_UNICODE) ?>;

    function showEtutModal(id) {
        if (window.btModal && typeof window.btModal.open === 'function') {
            window.btModal.open(id);
        } else {
            var el = document.getElementById(id);
            if (el) el.classList.add('open');
        }
    }

    window.openSlotModal = function() {
        showEtutModal('slotModal');
    };

    window.openAssignModal = function(slotId) {
        var sel = document.getElementById('assignSlotSelect');
        if (sel && slotId > 0) {
            sel.value = String(slotId);
        }
        var filterInput = document.getElementById('assignStudentFilter');
        if (filterInput) {
            filterInput.value = '';
            filterStudentOptions('');
        }
        showEtutModal('assignModal');
    };

    window.openStatusModal = function(bookingId, summary, currentStatus, currentNote) {
        var form = document.getElementById('statusUpdateForm');
        var sum  = document.getElementById('statusModalSummary');
        var sel  = document.getElementById('statusModalSelect');
        var note = document.getElementById('statusModalNote');
        if (form) form.action = basePath + '/panel/etut/randevu/' + String(bookingId) + '/durum';
        if (sum)  sum.textContent = summary || '';
        if (sel)  sel.value = currentStatus || 'completed';
        if (note) note.value = currentNote || '';
        showEtutModal('statusModal');
    };

    window.appendStatusPreset = function(text) {
        var note = document.getElementById('statusModalNote');
        if (!note) return;
        var existing = note.value.trim();
        note.value = existing ? (existing + '\n' + text) : text;
        note.focus();
    };

    var stuFilter = document.getElementById('assignStudentFilter');
    var stuSelect = document.getElementById('assignStudentSelect');
    var allStudentOptions = [];
    if (stuSelect) {
        allStudentOptions = Array.prototype.slice.call(stuSelect.options).map(function(opt) {
            return { value: opt.value, text: opt.text };
        });
    }

    function filterStudentOptions(q) {
        if (!stuSelect) return;
        var needle = (q || '').toLowerCase().trim();
        var prev   = stuSelect.value;
        stuSelect.innerHTML = '';
        allStudentOptions.forEach(function(item, idx) {
            if (idx === 0 || needle === '' || item.text.toLowerCase().indexOf(needle) !== -1) {
                var o = document.createElement('option');
                o.value = item.value;
                o.textContent = item.text;
                if (item.value === prev && prev !== '') o.selected = true;
                stuSelect.appendChild(o);
            }
        });
    }

    if (stuFilter) {
        stuFilter.addEventListener('input', function() {
            filterStudentOptions(this.value);
        });
    }
})();
</script>
<?php endif; ?>
