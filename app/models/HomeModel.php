<?php
// Dosya: /app/models/HomeModel.php

// Bir üst klasöre değil, ana dizine kadar çıkıp core/Model.php'yi bulmasını sağlıyoruz
require_once __DIR__ . '/../../core/Model.php';

class HomeModel extends Model {
    public function getStudents() {
        $stmt = $this->db->query("SELECT * FROM featured_students WHERE is_active=1 ORDER BY id DESC LIMIT 6");
        return $stmt->fetchAll();
    }

    public function getTestimonials() {
        $stmt = $this->db->query("SELECT * FROM testimonials ORDER BY id DESC LIMIT 3");
        return $stmt->fetchAll();
    }

    public function getGallery() {
        $stmt = $this->db->query("SELECT * FROM gallery ORDER BY id DESC");
        return $stmt->fetchAll();
    }

    public function getPublishedExams() {
        // is_published=1 → admin tarafından elle yayından kaldırılmamış
        // registration_open_at  <= NOW() → başvuru dönemi başlamış
        // registration_close_at >= NOW() → başvuru dönemi bitmemiş (NULL ise süresiz)
        $stmt = $this->db->query("
            SELECT e.*,
                   (SELECT GROUP_CONCAT(ef.field_name ORDER BY ef.sort_order SEPARATOR ', ')
                    FROM exam_fields ef WHERE ef.exam_id=e.id) AS fields
            FROM exams e
            WHERE e.is_published = 1
              AND (e.registration_open_at  IS NULL OR e.registration_open_at  <= NOW())
              AND (e.registration_close_at IS NULL OR e.registration_close_at >= NOW())
            ORDER BY e.date_start ASC
        ");
        return $stmt->fetchAll();
    }
}