<?php
// Dosya: /app/views/footer.php
$b = defined('BASE_URL') ? BASE_URL : '';
?>
    <footer id="iletisim">
        <p>&copy; <?= date('Y') ?> Bilge Tercih Eğitim Kurumu | Aşağı Pazarcı Mahallesi 1003. Sk. No.:11 Manavgat / Antalya</p>
        <p style="margin-top: 10px; font-size: 0.9em;">
            İletişim: 0553 827 51 07 | bilgetercih@gmail.com |
            <a href="<?= $b ?>/kvkk" style="color: var(--sari); text-decoration: underline;">KVKK Aydınlatma Metni</a>
        </p>
    </footer>
</body>
</html>