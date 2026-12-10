<?php
/**
 * Birebir / Etüt Randevu — Kurulum Ekranı, Öğrenci ve Veli Görünümü
 * GET /panel/etut
 */
$base = defined('APP_BASE') ? APP_BASE : '';
$e    = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');

$trDays = [
    1 => 'Pazartesi',
    2 => 'Salı',
    3 => 'Çarşamba',
    4 => 'Perşembe',
    5 => 'Cuma',
    6 => 'Cumartesi',
    7 => 'Pazar',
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

<?php if (empty($tablesReady)): ?>
<!-- ── KURULUM BEKLENİYOR EKRANI ─────────────────────────────────── -->
<div class="page-header mb-4">
    <div class="page-header-left">
        <h1>Birebir / Etüt Randevu Sistemi</h1>
        <p>Öğrenci — öğretmen birebir etüt ve soru çözüm randevuları</p>
    </div>
</div>

<div class="card">
    <div class="empty-state" style="max-width:560px;margin:0 auto;padding:3rem 1.5rem">
        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
            <line x1="16" y1="2" x2="16" y2="6"/>
            <line x1="8" y1="2" x2="8" y2="6"/>
            <line x1="3" y1="10" x2="21" y2="10"/>
            <path d="M12 14v4"/>
            <path d="M10 16h4"/>
        </svg>
        <h3>Birebir / Etüt Modülü Kurulumu Bekleniyor</h3>
        <p class="mb-4">
            Bu modülün veritabanı tabloları (<code>etut_slots</code> ve <code>etut_bookings</code>) henüz oluşturulmamış.
            <?php if (!empty($isAdmin)): ?>
                Süper Admin Kontrollü Migrasyon Merkezi üzerinden <strong>etut_system</strong> kartını tek tıkla uygulayabilirsiniz.
            <?php else: ?>
                Kurulumun tamamlanması için lütfen kurum yöneticiniz veya sistem yöneticinizle iletişime geçin.
            <?php endif; ?>
        </p>
        <?php if (!empty($isAdmin)): ?>
        <a href="<?= $e($base) ?>/panel/super-admin/migrasyon" class="btn btn-primary">
            Kontrollü Migrasyon Merkezine Git
        </a>
        <?php endif; ?>
    </div>
</div>

<?php elseif (($mode ?? '') === 'student'): ?>
<!-- ── ÖĞRENCİ GÖRÜNÜMÜ ──────────────────────────────────────────── -->
<?php
$quotaUsed  = (int) ($stats['weekly_used'] ?? 0);
$quotaMax   = (int) ($stats['weekly_quota'] ?? 5);
$quotaFull  = $quotaUsed >= $quotaMax;
?>

<div class="page-header mb-4">
    <div class="page-header-left">
        <h1>Birebir / Etüt Randevularım</h1>
        <p>Müsait öğretmen saatlerinden birebir veya etüt randevusu alın, öğretmen geri bildirimlerini takip edin</p>
    </div>
</div>

<!-- İstatistik Kartları -->
<div class="stats-grid stats-grid-4 mb-4">
    <div class="stat-card blue">
        <div class="stat-card-label">Müsait Etüt Saati</div>
        <div class="stat-card-value"><?= (int) ($stats['available'] ?? 0) ?></div>
        <div class="stat-card-sub">Kontenjanı açık yaklaşan saatler</div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Yaklaşan Randevularım</div>
        <div class="stat-card-value"><?= (int) ($stats['upcoming'] ?? 0) ?></div>
        <div class="stat-card-sub">Onay bekleyen ve onaylı</div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">Tamamlanan Birebir</div>
        <div class="stat-card-value"><?= (int) ($stats['completed'] ?? 0) ?></div>
        <div class="stat-card-sub">Katılım sağlanan görüşmeler</div>
    </div>
    <div class="stat-card <?= $quotaFull ? 'red' : 'purple' ?>">
        <div class="stat-card-label">Bu Haftaki Kota</div>
        <div class="stat-card-value"><?= $quotaUsed ?> / <?= $quotaMax ?></div>
        <div class="stat-card-sub"><?= $quotaFull ? 'Haftalık aktif kota doldu' : 'Haftalık en fazla ' . $quotaMax . ' aktif randevu' ?></div>
    </div>
</div>

<!-- Filtreler -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= $e($base) ?>/panel/etut" class="d-flex align-center" style="gap:.625rem;flex-wrap:wrap;align-items:flex-end">
            <div class="form-group mb-0" style="min-width:180px;flex:1">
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
            <div class="form-group mb-0" style="min-width:180px;flex:1">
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
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
                <?php if (!empty($filterCourse) || !empty($filterTeacher)): ?>
                <a href="<?= $e($base) ?>/panel/etut" class="btn btn-secondary btn-sm">Temizle</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Müsait Yaklaşan Birebir / Etüt Saatleri -->
<div class="card mb-4">
    <div class="card-header">
        <h2 class="card-title">Müsait Yaklaşan Birebir / Etüt Saatleri</h2>
        <span class="badge badge-blue no-dot"><?= count($availableSlots ?? []) ?> saat</span>
    </div>
    <?php if (empty($availableSlots)): ?>
    <div class="empty-state">
        <h3>Şu anda müsait etüt saati bulunmuyor</h3>
        <p>Öğretmenleriniz yeni birebir/etüt saatleri açtığında burada listelenecektir.</p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Tarih & Saat</th>
                    <th>Öğretmen</th>
                    <th>Ders</th>
                    <th>Derslik</th>
                    <th>Kontenjan</th>
                    <th>Açıklama</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($availableSlots as $s):
                $booked    = (int) ($s['booked_count'] ?? 0);
                $maxSt     = (int) ($s['max_students'] ?? 1);
                $remaining = max(0, $maxSt - $booked);
                $colorHex  = $s['color_hex'] ?? '#2563eb';
                $myStatus  = $s['my_booking_status'] ?? null;
                $slotLabel = date('d.m.Y', strtotime((string) $s['slot_date'])) . ' ' . $fmtTime($s['start_time'], $s['end_time']) . ' — ' . ($s['teacher_name'] ?? '');
            ?>
                <tr>
                    <td data-label="Tarih & Saat">
                        <div class="fw-600"><?= $e($fmtDate($s['slot_date'])) ?></div>
                        <div class="text-xs text-muted"><?= $e($fmtTime($s['start_time'], $s['end_time'])) ?></div>
                    </td>
                    <td data-label="Öğretmen">
                        <strong><?= $e($s['teacher_name']) ?></strong>
                    </td>
                    <td data-label="Ders">
                        <?php if (!empty($s['course_name'])): ?>
                        <span class="badge no-dot" style="background:<?= $e($colorHex) ?>18;color:<?= $e($colorHex) ?>">
                            <?= $e($s['course_name']) ?>
                        </span>
                        <?php else: ?>
                        <span class="text-muted text-sm">Genel Birebir</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Derslik" class="text-sm text-muted">
                        <?= $e($s['classroom'] ?: '—') ?>
                    </td>
                    <td data-label="Kontenjan">
                        <span class="badge badge-<?= $remaining <= 1 ? 'amber' : 'green' ?> no-dot">
                            <?= $booked ?> / <?= $maxSt ?> (<?= $remaining ?> boş)
                        </span>
                    </td>
                    <td data-label="Açıklama" class="text-sm text-muted">
                        <?= $e($s['notes'] ?: '—') ?>
                    </td>
                    <td data-label="" class="td-actions">
                        <?php if ($myStatus !== null):
                            $ms = $statusMeta[$myStatus] ?? ['label' => $myStatus, 'badge' => 'gray'];
                        ?>
                        <span class="badge badge-<?= $e($ms['badge']) ?>"><?= $e($ms['label']) ?></span>
                        <?php else: ?>
                        <button type="button"
                                class="btn btn-primary btn-sm"
                                onclick="openStudentBookModal(<?= (int) $s['id'] ?>, <?= $e(json_encode($slotLabel, JSON_UNESCAPED_UNICODE)) ?>, <?= $e(json_encode((string) ($s['course_name'] ?: 'Genel Birebir'), JSON_UNESCAPED_UNICODE)) ?>)">
                            Randevu Al
                        </button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Yaklaşan Aktif Randevularım -->
<div class="card mb-4">
    <div class="card-header">
        <h2 class="card-title">Yaklaşan Randevularım</h2>
        <span class="badge badge-amber no-dot"><?= count($upcomingBookings ?? []) ?></span>
    </div>
    <?php if (empty($upcomingBookings)): ?>
    <div class="empty-state" style="padding:2rem 1rem">
        <p class="mb-0">Aktif yaklaşan birebir / etüt randevunuz bulunmuyor.</p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Tarih & Saat</th>
                    <th>Öğretmen & Ders</th>
                    <th>Derslik</th>
                    <th>Konu</th>
                    <th>Durum</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($upcomingBookings as $b):
                $st = $statusMeta[$b['status']] ?? ['label' => $b['status'], 'badge' => 'gray'];
            ?>
                <tr>
                    <td data-label="Tarih & Saat">
                        <div class="fw-600"><?= $e($fmtDate($b['slot_date'])) ?></div>
                        <div class="text-xs text-muted"><?= $e($fmtTime($b['start_time'], $b['end_time'])) ?></div>
                    </td>
                    <td data-label="Öğretmen & Ders">
                        <strong><?= $e($b['teacher_name']) ?></strong>
                        <div class="text-xs text-muted"><?= $e($b['course_name'] ?: 'Genel Birebir') ?></div>
                    </td>
                    <td data-label="Derslik" class="text-sm text-muted"><?= $e($b['classroom'] ?: '—') ?></td>
                    <td data-label="Konu" class="text-sm"><?= $e($b['topic'] ?: '—') ?></td>
                    <td data-label="Durum">
                        <span class="badge badge-<?= $e($st['badge']) ?>"><?= $e($st['label']) ?></span>
                    </td>
                    <td data-label="" class="td-actions">
                        <?php if (!empty($b['can_cancel'])): ?>
                        <form method="POST" action="<?= $e($base) ?>/panel/etut/randevu/<?= (int) $b['id'] ?>/iptal" style="margin:0"
                              onsubmit="return confirm('Bu birebir / etüt randevusunu iptal etmek istediğinize emin misiniz?')">
                            <?= CSRF::field() ?>
                            <button type="submit" class="btn btn-secondary btn-xs" style="color:var(--danger)">İptal Et</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Geçmiş Randevular & Öğretmen Notları -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Geçmiş Randevular & Öğretmen Değerlendirmeleri</h2>
        <span class="badge badge-gray no-dot"><?= count($pastBookings ?? []) ?></span>
    </div>
    <?php if (empty($pastBookings)): ?>
    <div class="empty-state" style="padding:2rem 1rem">
        <p class="mb-0">Henüz geçmiş birebir / etüt kaydınız yok.</p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Tarih & Saat</th>
                    <th>Öğretmen & Ders</th>
                    <th>Çalışılan Konu</th>
                    <th>Durum</th>
                    <th>Öğretmen "Konu Kapandı" Notu</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($pastBookings as $b):
                $st = $statusMeta[$b['status']] ?? ['label' => $b['status'], 'badge' => 'gray'];
            ?>
                <tr>
                    <td data-label="Tarih & Saat">
                        <div class="fw-600"><?= $e($fmtDate($b['slot_date'])) ?></div>
                        <div class="text-xs text-muted"><?= $e($fmtTime($b['start_time'], $b['end_time'])) ?></div>
                    </td>
                    <td data-label="Öğretmen & Ders">
                        <strong><?= $e($b['teacher_name']) ?></strong>
                        <div class="text-xs text-muted"><?= $e($b['course_name'] ?: 'Genel Birebir') ?></div>
                    </td>
                    <td data-label="Çalışılan Konu" class="text-sm"><?= $e($b['topic'] ?: '—') ?></td>
                    <td data-label="Durum">
                        <span class="badge badge-<?= $e($st['badge']) ?>"><?= $e($st['label']) ?></span>
                    </td>
                    <td data-label="Öğretmen Notu" class="text-sm">
                        <?php if (!empty($b['teacher_note'])): ?>
                        <div style="background:var(--content-bg);border-left:3px solid var(--success);padding:.45rem .65rem;border-radius:var(--r-sm);text-align:left">
                            <?= nl2br($e($b['teacher_note'])) ?>
                        </div>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Öğrenci Randevu Al Modal (btModal) -->
<div id="studentBookModal" class="modal-backdrop">
    <div class="modal" style="max-width:480px">
        <div class="modal-header">
            <h3 class="modal-title">Birebir / Etüt Randevusu Al</h3>
            <button type="button" class="modal-close" data-modal-close="studentBookModal" aria-label="Kapat">✕</button>
        </div>
        <form method="POST" action="<?= $e($base) ?>/panel/etut/randevu-al" data-submit-once>
            <?= CSRF::field() ?>
            <input type="hidden" name="slot_id" id="studentBookSlotId" value="">
            <div class="modal-body">
                <div style="background:var(--content-bg);border:1px solid var(--border);border-radius:var(--r-md);padding:.75rem 1rem;margin-bottom:1rem">
                    <div class="text-xs text-muted fw-600 mb-1">Seçilen Birebir / Etüt Saati</div>
                    <div class="fw-700" id="studentBookSlotSummary">—</div>
                    <div class="text-xs text-muted mt-1" id="studentBookSlotCourse"></div>
                </div>
                <div class="form-group mb-0">
                    <label class="form-label" for="studentBookTopic">Çalışmak İstediğiniz Konu / Eksik Başlık</label>
                    <textarea id="studentBookTopic" name="topic" class="form-control" rows="3" maxlength="255"
                              placeholder="Örn: Türev uygulamaları — ekstremum soruları çözülecek"></textarea>
                    <div class="form-hint">Öğretmeniniz bu konuyu görerek randevunuzu onaylayacaktır.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="studentBookModal">Vazgeç</button>
                <button type="submit" class="btn btn-primary">Randevu Talebi Gönder</button>
            </div>
        </form>
    </div>
</div>

<script>
function openStudentBookModal(slotId, summary, courseName) {
    var idInput  = document.getElementById('studentBookSlotId');
    var sumEl    = document.getElementById('studentBookSlotSummary');
    var courseEl = document.getElementById('studentBookSlotCourse');
    var topicEl  = document.getElementById('studentBookTopic');
    if (idInput)  idInput.value = String(slotId);
    if (sumEl)    sumEl.textContent = summary || '';
    if (courseEl) courseEl.textContent = courseName ? ('Ders: ' + courseName) : '';
    if (topicEl)  topicEl.value = '';
    if (window.btModal) {
        window.btModal.open('studentBookModal');
    } else {
        var m = document.getElementById('studentBookModal');
        if (m) m.classList.add('open');
    }
}
</script>

<?php elseif (($mode ?? '') === 'parent'): ?>
<!-- ── VELİ GÖRÜNÜMÜ ─────────────────────────────────────────────── -->
<div class="page-header mb-4">
    <div class="page-header-left">
        <h1>Birebir / Etüt Takibi</h1>
        <p>Öğrencinizin yaklaşan ve tamamlanmış birebir etüt randevuları ile öğretmen değerlendirme notları</p>
    </div>
</div>

<!-- İstatistik Kartları -->
<div class="stats-grid stats-grid-4 mb-4">
    <div class="stat-card blue">
        <div class="stat-card-label">Bağlı Öğrenci</div>
        <div class="stat-card-value"><?= (int) ($stats['children'] ?? 0) ?></div>
        <div class="stat-card-sub">Takip edilen öğrenci sayısı</div>
    </div>
    <div class="stat-card amber">
        <div class="stat-card-label">Yaklaşan Randevu</div>
        <div class="stat-card-value"><?= (int) ($stats['upcoming'] ?? 0) ?></div>
        <div class="stat-card-sub">Bekleyen ve onaylı birebirler</div>
    </div>
    <div class="stat-card green">
        <div class="stat-card-label">Tamamlanan Etüt</div>
        <div class="stat-card-value"><?= (int) ($stats['completed'] ?? 0) ?></div>
        <div class="stat-card-sub">Tamamlanan birebir oturumlar</div>
    </div>
    <div class="stat-card purple">
        <div class="stat-card-label">Değerlendirme Notu</div>
        <div class="stat-card-value"><?= (int) ($stats['noted'] ?? 0) ?></div>
        <div class="stat-card-sub">Öğretmen notu girilmiş görüşme</div>
    </div>
</div>

<?php if (count($linkedChildren ?? []) > 1): ?>
<div class="card mb-4">
    <div class="card-body d-flex align-center gap-2" style="flex-wrap:wrap">
        <span class="text-sm fw-600 text-muted">Öğrenci Filtresi:</span>
        <a href="<?= $e($base) ?>/panel/etut"
           class="btn btn-sm <?= empty($selectedChildId) ? 'btn-primary' : 'btn-secondary' ?>">
            Tümü (<?= count($linkedChildren) ?>)
        </a>
        <?php foreach ($linkedChildren as $ch): ?>
        <a href="<?= $e($base) ?>/panel/etut?cocuk=<?= (int) $ch['id'] ?>"
           class="btn btn-sm <?= (int) ($selectedChildId ?? 0) === (int) $ch['id'] ? 'btn-primary' : 'btn-secondary' ?>">
            <?= $e($ch['name']) ?><?= !empty($ch['class_name']) ? ' · ' . $e($ch['class_name']) : '' ?>
        </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php if (empty($linkedChildren)): ?>
<div class="card">
    <div class="empty-state">
        <h3>Bağlı öğrenci kaydı bulunamadı</h3>
        <p>Hesabınıza bağlı öğrenci tanımlaması için kurum yönetimi ile iletişime geçebilirsiniz.</p>
    </div>
</div>
<?php else: ?>

<!-- Yaklaşan Randevular -->
<div class="card mb-4">
    <div class="card-header">
        <h2 class="card-title">Yaklaşan Birebir / Etüt Randevuları</h2>
        <span class="badge badge-blue no-dot"><?= count($upcomingBookings ?? []) ?></span>
    </div>
    <?php if (empty($upcomingBookings)): ?>
    <div class="empty-state" style="padding:2rem 1rem">
        <p class="mb-0">Yaklaşan aktif birebir / etüt randevusu bulunmuyor.</p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Öğrenci</th>
                    <th>Tarih & Saat</th>
                    <th>Öğretmen & Ders</th>
                    <th>Derslik</th>
                    <th>Konu</th>
                    <th>Durum</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($upcomingBookings as $b):
                $st = $statusMeta[$b['status']] ?? ['label' => $b['status'], 'badge' => 'gray'];
            ?>
                <tr>
                    <td data-label="Öğrenci"><strong><?= $e($b['student_name']) ?></strong></td>
                    <td data-label="Tarih & Saat">
                        <div class="fw-600"><?= $e($fmtDate($b['slot_date'])) ?></div>
                        <div class="text-xs text-muted"><?= $e($fmtTime($b['start_time'], $b['end_time'])) ?></div>
                    </td>
                    <td data-label="Öğretmen & Ders">
                        <strong><?= $e($b['teacher_name']) ?></strong>
                        <div class="text-xs text-muted"><?= $e($b['course_name'] ?: 'Genel Birebir') ?></div>
                    </td>
                    <td data-label="Derslik" class="text-sm text-muted"><?= $e($b['classroom'] ?: '—') ?></td>
                    <td data-label="Konu" class="text-sm"><?= $e($b['topic'] ?: '—') ?></td>
                    <td data-label="Durum">
                        <span class="badge badge-<?= $e($st['badge']) ?>"><?= $e($st['label']) ?></span>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Tamamlanmış & Geçmiş Randevular + Öğretmen Değerlendirme Notları -->
<div class="card">
    <div class="card-header">
        <h2 class="card-title">Tamamlanan & Geçmiş Birebirler (Öğretmen Notları)</h2>
        <span class="badge badge-gray no-dot"><?= count($pastBookings ?? []) ?></span>
    </div>
    <?php if (empty($pastBookings)): ?>
    <div class="empty-state" style="padding:2rem 1rem">
        <p class="mb-0">Henüz tamamlanmış veya geçmiş birebir / etüt kaydı bulunmuyor.</p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table bt-responsive-table">
            <thead>
                <tr>
                    <th>Öğrenci</th>
                    <th>Tarih & Saat</th>
                    <th>Öğretmen & Ders</th>
                    <th>Konu</th>
                    <th>Durum</th>
                    <th>Öğretmen Değerlendirme Notu</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($pastBookings as $b):
                $st = $statusMeta[$b['status']] ?? ['label' => $b['status'], 'badge' => 'gray'];
            ?>
                <tr>
                    <td data-label="Öğrenci"><strong><?= $e($b['student_name']) ?></strong></td>
                    <td data-label="Tarih & Saat">
                        <div class="fw-600"><?= $e($fmtDate($b['slot_date'])) ?></div>
                        <div class="text-xs text-muted"><?= $e($fmtTime($b['start_time'], $b['end_time'])) ?></div>
                    </td>
                    <td data-label="Öğretmen & Ders">
                        <strong><?= $e($b['teacher_name']) ?></strong>
                        <div class="text-xs text-muted"><?= $e($b['course_name'] ?: 'Genel Birebir') ?></div>
                    </td>
                    <td data-label="Konu" class="text-sm"><?= $e($b['topic'] ?: '—') ?></td>
                    <td data-label="Durum">
                        <span class="badge badge-<?= $e($st['badge']) ?>"><?= $e($st['label']) ?></span>
                    </td>
                    <td data-label="Öğretmen Notu" class="text-sm">
                        <?php if (!empty($b['teacher_note'])): ?>
                        <div style="background:var(--content-bg);border-left:3px solid var(--success);padding:.45rem .65rem;border-radius:var(--r-sm);text-align:left">
                            <?= nl2br($e($b['teacher_note'])) ?>
                        </div>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php endif; ?>
