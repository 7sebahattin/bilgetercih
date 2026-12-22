<?php
/**
 * Öğrenci Kartı — İdareci Notları (yalnız Süper Admin, Müdür, Kurucu, Önbüro)
 *
 * `students/show.php` Genel Bilgiler sekmesinde Kişisel Bilgiler kartının altında yer alır.
 * Doğrudan not eklenir; her not satır içinde düzenlenebilir ve (silme yetkisi varsa) silinebilir.
 */
$notesList   = is_array($adminNotes ?? null) ? $adminNotes : [];
$notesReady  = !empty($adminNotesReady);
$canNoteEdit = !empty($canEditAdminNotes);
$canNoteDel  = !empty($canDeleteAdminNotes);
$stuId       = (int) ($student['id'] ?? 0);
$noteBase    = (string) ($base ?? '');
?>
<div class="card card-head-color head-amber sp-anotes"
     id="spAdminNotes"
     data-student-id="<?= $stuId ?>"
     data-base="<?= htmlspecialchars($noteBase, ENT_QUOTES, 'UTF-8') ?>"
     data-can-edit="<?= $canNoteEdit ? '1' : '0' ?>"
     data-can-delete="<?= $canNoteDel ? '1' : '0' ?>"
     data-max-len="<?= StudentNotes::MAX_LENGTH ?>">
    <div class="card-header">
        <h2 class="card-title">İdareci Notları</h2>
        <?php if ($notesReady): ?>
        <span class="sp-anotes-count" id="spAdminNotesCount"><?= count($notesList) ?> not</span>
        <?php endif; ?>
    </div>

    <?php if (!$notesReady): ?>
    <div class="card-body sp-anotes-setup">
        <?php if (Auth::role() === 'admin'): ?>
        <p class="text-sm text-muted" style="margin:0 0 .5rem">
            İdareci notlarını etkinleştirmek için Migrasyon Merkezi'nden <strong>Öğrenci Kartı — İdareci Notları</strong> kartını çalıştırın.
        </p>
        <a href="<?= htmlspecialchars($noteBase, ENT_QUOTES, 'UTF-8') ?>/panel/super-admin/migrasyon" class="btn btn-secondary btn-sm">Migrasyon Merkezi</a>
        <?php else: ?>
        <p class="text-sm text-muted" style="margin:0">İdareci notları henüz etkinleştirilmemiş.</p>
        <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="sp-anotes-body">
        <?php if ($canNoteEdit): ?>
        <form method="POST"
              action="<?= htmlspecialchars($noteBase, ENT_QUOTES, 'UTF-8') ?>/panel/ogrenci/<?= $stuId ?>/not/ekle"
              class="sp-anotes-add"
              id="spAdminNoteAddForm"
              data-tekrar-gonder>
            <?= CSRF::field() ?>
            <textarea name="note"
                      id="spAdminNoteInput"
                      class="form-control sp-anotes-input"
                      rows="2"
                      maxlength="<?= StudentNotes::MAX_LENGTH ?>"
                      placeholder="Öğrenci hakkında idareci notu yazın..."
                      aria-label="Yeni idareci notu"
                      required></textarea>
            <div class="sp-anotes-add-foot">
                <span class="sp-anotes-hint">Yalnızca idareciler görür · Ctrl+Enter ile eklenir</span>
                <button type="submit" class="btn btn-primary btn-sm" id="spAdminNoteAddBtn">Not Ekle</button>
            </div>
        </form>
        <?php endif; ?>

        <div class="sp-anotes-list" id="spAdminNotesList">
            <div class="sp-empty sp-anotes-empty" id="spAdminNotesEmpty"<?= $notesList ? ' hidden' : '' ?>>
                Henüz idareci notu eklenmemiş.
            </div>
            <?php foreach ($notesList as $n):
                $nid = (int) $n['id'];
                $editedTitle = '';
                if (!empty($n['is_edited'])) {
                    $editedBy    = (string) ($n['editor_name'] ?: $n['author_name']);
                    $editedTitle = 'Düzenleyen: ' . $editedBy . ' · ' . (string) $n['updated_at_tr'];
                }
            ?>
            <article class="sp-anote" data-note-id="<?= $nid ?>">
                <div class="sp-anote-view">
                    <div class="sp-anote-text"><?= htmlspecialchars((string) $n['note'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="sp-anote-foot">
                        <div class="sp-anote-meta">
                            <span class="sp-anote-author"><?= htmlspecialchars((string) $n['author_name'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="sp-anote-sep" aria-hidden="true">·</span>
                            <span class="sp-anote-date"><?= htmlspecialchars((string) $n['created_at_tr'], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php if (!empty($n['is_edited'])): ?>
                            <span class="sp-anote-edited" title="<?= htmlspecialchars($editedTitle, ENT_QUOTES, 'UTF-8') ?>">Düzenlendi</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($canNoteEdit || $canNoteDel): ?>
                        <div class="sp-anote-actions">
                            <?php if ($canNoteEdit): ?>
                            <button type="button" class="sp-anote-btn" data-anote-edit>Düzenle</button>
                            <?php endif; ?>
                            <?php if ($canNoteDel): ?>
                            <form method="POST"
                                  action="<?= htmlspecialchars($noteBase, ENT_QUOTES, 'UTF-8') ?>/panel/ogrenci/<?= $stuId ?>/not/<?= $nid ?>/sil"
                                  class="sp-anote-del-form"
                                  data-anote-delete-form
                                  data-tekrar-gonder>
                                <?= CSRF::field() ?>
                                <button type="submit" class="sp-anote-btn is-danger">Sil</button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($canNoteEdit): ?>
                <form method="POST"
                      action="<?= htmlspecialchars($noteBase, ENT_QUOTES, 'UTF-8') ?>/panel/ogrenci/<?= $stuId ?>/not/<?= $nid ?>/guncelle"
                      class="sp-anote-edit"
                      data-anote-edit-form
                      data-tekrar-gonder
                      hidden>
                    <?= CSRF::field() ?>
                    <textarea name="note"
                              class="form-control sp-anotes-input"
                              rows="3"
                              maxlength="<?= StudentNotes::MAX_LENGTH ?>"
                              aria-label="Notu düzenle"
                              required><?= htmlspecialchars((string) $n['note'], ENT_QUOTES, 'UTF-8') ?></textarea>
                    <div class="sp-anote-edit-foot">
                        <button type="button" class="btn btn-secondary btn-sm" data-anote-cancel>Vazgeç</button>
                        <button type="submit" class="btn btn-primary btn-sm">Kaydet</button>
                    </div>
                </form>
                <?php endif; ?>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
    <script src="<?= htmlspecialchars($noteBase, ENT_QUOTES, 'UTF-8') ?>/assets/panel/js/student-notes.js?v=<?= urlencode(APP_VERSION) ?>"></script>
    <?php endif; ?>
</div>
