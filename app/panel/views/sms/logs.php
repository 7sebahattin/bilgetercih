<?php /* SMS & WhatsApp Logları */ ?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem">
    <h1 style="font-size:1.375rem;font-weight:700;margin:0">SMS & WhatsApp Logları</h1>
    <a href="<?= $base ?>/panel/sms/ayarlar" class="btn btn-secondary btn-sm">Ayarlar</a>
</div>

<!-- Filtre -->
<div class="card" style="margin-bottom:1rem">
    <div class="card-body" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:end">
        <form data-buyuk-harf="hayir" method="get" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:end">
            <div>
                <label class="form-label" style="font-size:.8rem">Kanal</label>
                <select name="kanal" class="form-control" style="width:auto">
                    <option value="">Tümü</option>
                    <option value="sms" <?= $channel === 'sms' ? 'selected' : '' ?>>SMS</option>
                    <option value="whatsapp" <?= $channel === 'whatsapp' ? 'selected' : '' ?>>WhatsApp</option>
                </select>
            </div>
            <div>
                <label class="form-label" style="font-size:.8rem">Durum</label>
                <select name="durum" class="form-control" style="width:auto">
                    <option value="">Tümü</option>
                    <option value="sent" <?= $status === 'sent' ? 'selected' : '' ?>>Gönderildi</option>
                    <option value="failed" <?= $status === 'failed' ? 'selected' : '' ?>>Başarısız</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Tarih</th>
                    <th>Kanal</th>
                    <th>Telefon</th>
                    <th>Mesaj</th>
                    <th>Durum</th>
                    <th>Gönderen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                <tr><td colspan="6" class="text-muted text-center">Henüz log kaydı yok.</td></tr>
                <?php else: foreach ($logs as $l): ?>
                <tr>
                    <td style="white-space:nowrap;font-size:.8rem"><?= date('d.m.Y H:i', strtotime($l['created_at'])) ?></td>
                    <td>
                        <?php if ($l['channel'] === 'whatsapp'): ?>
                            <span style="color:#25D366;font-weight:600">WA</span>
                        <?php else: ?>
                            <span style="color:#0d6efd;font-weight:600">SMS</span>
                        <?php endif; ?>
                    </td>
                    <td style="font-family:monospace;font-size:.85rem"><?= htmlspecialchars(Phone::display($l['phone'])) ?></td>
                    <td style="max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:.85rem"
                        title="<?= htmlspecialchars($l['message']) ?>">
                        <?= htmlspecialchars(mb_substr($l['message'], 0, 80)) ?>
                    </td>
                    <td>
                        <?php if ($l['status'] === 'sent'): ?>
                            <span class="badge badge-success">Gönderildi</span>
                        <?php else: ?>
                            <span class="badge badge-danger">Başarısız</span>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:.85rem"><?= htmlspecialchars(($l['first_name'] ?? '') . ' ' . ($l['last_name'] ?? '')) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
<div class="pagination" style="margin-top:1rem;display:flex;justify-content:center;gap:.25rem">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
    <a href="?sayfa=<?= $i ?>&kanal=<?= urlencode($channel) ?>&durum=<?= urlencode($status) ?>"
       class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-secondary' ?>"><?= $i ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>
