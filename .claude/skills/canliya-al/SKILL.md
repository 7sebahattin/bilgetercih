---
name: canliya-al
description: >-
  "Canlıya al" akışı — sözdizimi kontrolü, sürüm artırımı ve main'e merge/push.
  main'e her merge GitHub push webhook'u ile bilgetercih.com'a otomatik deploy edilir.
argument-hint: "[PR / commit başlığı (isteğe bağlı)]"
disable-model-invocation: true
---

# Canlıya Al — Bilge Tercih

Kaynak: `docs/DEPLOY_WORKFLOW.md`.

**`main`'e merge = canlıya çıktı.** GitHub push webhook'u `https://bilgetercih.com/deploy.php` adresini tetikler ve dosyalar dakikalar içinde canlıya iner. `deploy.php` sunucudaki mevcut `config/database.php`, `config/bursluluk.local.php`, `deploy.php`, `.htaccess` ve `uploads/` dosyalarını korur.

## 1. Ön Kontroller

1. **Çalışma ağacı:** `git status` temiz olmalı; `config/database.php` içinde canlı şifre bulunmamalı (`DB_PASS = ''`).
2. **PHP Sözdizimi:** `php scripts/lint.php` hatasız geçmeli.
3. **Sürüm Senkronu:** `config/version.php` (`APP_VERSION`) = `sw.js` (`CACHE_NAME = 'bilgetercih-vN'`) = `CLAUDE.md` sürüm satırı. Önceki `main` sürümünden büyük olmalı; değilse bir artırıp commit'le.

## 2. Yayın

- Feature dalındaysan: commit + push → `main`'e PR aç ve merge et.
- `main` dalındaysan: commit + `git push origin main`.

## 3. Doğrulama

Kullanıcıya yeni sürümü bildir ve ekle:
"Birkaç dakika içinde `Ctrl+Shift+R` ile yenileyin; panel sidebar altında yeni `APP_VERSION` görünmelidir."

Yansımadıysa sırayla kontrol et:
1. GitHub → Settings → Webhooks → Recent Deliveries (`Deploy tamamlandı: …`)
2. Sunucu → `storage/deploy.log`
