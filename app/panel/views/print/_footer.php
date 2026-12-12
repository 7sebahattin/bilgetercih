<?php
/**
 * Evrensel Yazdırma Motoru — Ortak Alt Bölüm
 *
 * İsteğe bağlı değişkenler:
 *   $withSignature   bool   — imza alanı gösterilsin mi (varsayılan: false)
 *   $sigLabels       array  — ['Sol İmza', 'Sağ İmza'] (varsayılan aşağıda)
 */
$withSignature = $withSignature ?? false;
$sigLabels     = $sigLabels ?? ['Hazırlayan', 'Onaylayan / Yetkili'];
$instName      = $settings['institution_name'] ?? (class_exists('SystemSettings') ? SystemSettings::get('institution_name') : 'Bilge Tercih Eğitim Kurumu');
?>

<?php if ($withSignature): ?>
<!-- İMZA ALANI -->
<div style="display:flex;gap:16pt;margin-top:24pt;padding-top:10pt;border-top:.75pt solid #cbd5e1"
     class="no-break">
    <?php foreach ($sigLabels as $lbl): ?>
    <div style="flex:1;text-align:center">
        <div style="border-top:.75pt solid #0f172a;margin:0 10pt 4pt"></div>
        <div style="font-size:8.5pt;color:#64748b"><?= htmlspecialchars($lbl) ?></div>
        <div style="font-size:8pt;color:#94a3b8;margin-top:12pt">Ad / İmza</div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- FOOTER -->
<div style="margin-top:14pt;padding-top:6pt;border-top:.5pt solid #e2e8f0;
            text-align:center;font-size:7.5pt;color:#94a3b8">
    <?= htmlspecialchars($instName) ?> &bull; Bu belge sistem tarafından otomatik üretilmiştir. &bull; <?= date('d.m.Y H:i') ?>
</div>

</div><!-- /pw -->

<!-- EKRAN ÇUBUĞU -->
<div class="screen-bar no-print">
    <button class="btn-p" onclick="window.print()">🖨️ Yazdır / PDF Kaydet</button>
    <button class="btn-c" onclick="window.close()">✕ Kapat</button>
</div>

<script>
// Otomatik print dialog (isteğe bağlı — etkinleştirmek için yorum kaldırın)
// window.addEventListener('load', () => setTimeout(() => window.print(), 500));
</script>
</body>
</html>
