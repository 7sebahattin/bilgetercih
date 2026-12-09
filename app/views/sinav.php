<?php $b = defined('BASE_URL') ? BASE_URL : ''; ?>
<style>
    .sinav-hero { background: linear-gradient(135deg, var(--lacivert) 0%, #0d1627 100%); color: #fff; padding: 4rem 5%; text-align: center; }
    .sinav-hero h1 { font-size: 2.8rem; color: var(--sari); font-weight: 900; margin-bottom: 1rem; }
    .sinav-hero p { font-size: 1.2rem; opacity: .85; max-width: 600px; margin: 0 auto; }

    .sinav-listesi { padding: 4rem 5%; max-width: 900px; margin: 0 auto; }
    .sinav-kart {
        background: #fff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,.08);
        margin-bottom: 1.5rem; border-left: 6px solid var(--bordo);
        display: flex; align-items: stretch; overflow: hidden;
    }
    .sinav-kart-afis {
        flex-shrink: 0; width: 200px;
        background: var(--lacivert);
    }
    .sinav-kart-afis img {
        width: 100%; height: 100%; object-fit: cover; display: block;
    }
    .sinav-kart-icerik {
        flex: 1; padding: 1.75rem; display: flex; justify-content: space-between;
        align-items: center; gap: 1.5rem; flex-wrap: wrap;
    }
    .sinav-kart-bilgi h3 { font-size: 1.4rem; color: var(--lacivert); font-weight: 800; margin-bottom: .4rem; }
    .sinav-kart-bilgi .meta { display: flex; gap: 1rem; flex-wrap: wrap; font-size: .9rem; color: #555; margin-top: .5rem; }
    .sinav-kart-bilgi .meta span { display: flex; align-items: center; gap: .3rem; }
    .sinav-kart-bilgi .dersler { margin-top: .6rem; font-size: .875rem; color: #777; }

    .sinav-badge { display: inline-block; background: var(--sari); color: var(--lacivert); font-weight: 800; font-size: .75rem; padding: 3px 10px; border-radius: 20px; margin-bottom: .5rem; }

    .btn-basvur { background: var(--bordo); color: #fff; padding: .75rem 1.75rem; border-radius: 8px; text-decoration: none; font-weight: 700; font-size: 1rem; transition: all .2s; white-space: nowrap; }
    .btn-basvur:hover { background: #a31942; transform: translateY(-2px); box-shadow: 0 6px 20px rgba(139,21,56,.35); }

    .bos-durum { text-align: center; padding: 4rem 2rem; color: #888; }
    .bos-durum p { font-size: 1.1rem; margin-top: 1rem; }

    @media (max-width: 600px) {
        .sinav-hero h1 { font-size: 2rem; }
        .sinav-kart { flex-direction: column; }
        .sinav-kart-afis { width: 100%; height: 180px; }
        .sinav-kart-icerik { flex-direction: column; align-items: flex-start; }
    }
</style>

<section class="sinav-hero">
    <h1>📝 Deneme Sınavları</h1>
    <p>Bilge Tercih Eğitim Kurumu olarak düzenlediğimiz Türkiye Geneli Deneme Sınavlarına kayıt olmak için aşağıdan başvurunuzu yapabilirsiniz.</p>
</section>

<section class="sinav-listesi">
    <?php $exams = $data['exams'] ?? []; ?>
    <?php if (empty($exams)): ?>
        <div class="bos-durum">
            <div style="font-size:3rem">📅</div>
            <p>Şu anda aktif deneme sınavı bulunmamaktadır.<br>Yakında yeni sınavlar eklenecektir.</p>
        </div>
    <?php else: ?>
        <?php foreach ($exams as $exam):
            $regOpen  = $exam['registration_open_at']  ? strtotime($exam['registration_open_at'])  : 0;
            $regClose = $exam['registration_close_at'] ? strtotime($exam['registration_close_at']) : 0;
            $now      = time();
            $kayitAcik = $regOpen <= $now && $now <= $regClose;
        ?>
        <div class="sinav-kart">
            <?php if (!empty($exam['poster_path'])): ?>
            <div class="sinav-kart-afis">
                <img src="<?= $b ?>/<?= htmlspecialchars($exam['poster_path']) ?>"
                     alt="<?= htmlspecialchars($exam['title']) ?> Afişi"
                     loading="lazy">
            </div>
            <?php endif; ?>
            <div class="sinav-kart-icerik">
                <div class="sinav-kart-bilgi">
                    <div><span class="sinav-badge"><?= htmlspecialchars($exam['exam_type']) ?></span></div>
                    <h3><?= htmlspecialchars($exam['title']) ?></h3>
                    <div class="meta">
                        <span>📅 Sınav: <strong><?= date('d.m.Y', strtotime($exam['date_start'])) ?></strong></span>
                        <?php if ($regClose): ?>
                        <span>⏰ Son Kayıt: <strong><?= date('d.m.Y', $regClose) ?></strong></span>
                        <?php endif; ?>
                        <?php if ($exam['max_participants']): ?>
                        <span>👥 Kontenjan: <strong><?= $exam['max_participants'] ?></strong></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($exam['fields']): ?>
                    <div class="dersler">📚 Oturumlar: <?= htmlspecialchars($exam['fields']) ?></div>
                    <?php endif; ?>
                </div>
                <div>
                    <?php if ($kayitAcik): ?>
                        <a href="<?= $b ?>/panel/sinav-basvuru" class="btn-basvur">Başvur →</a>
                    <?php elseif ($regClose > 0 && $now > $regClose): ?>
                        <span style="color:#dc2626;font-size:.875rem;font-weight:600">Kayıt kapandı</span>
                    <?php elseif ($regOpen > 0 && $now < $regOpen): ?>
                        <span style="color:#f59e0b;font-size:.875rem;font-weight:600">
                            Kayıt <?= date('d.m.Y H:i', $regOpen) ?>'de açılacak
                        </span>
                    <?php else: ?>
                        <a href="<?= $b ?>/panel/sinav-basvuru" class="btn-basvur">Başvur →</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
