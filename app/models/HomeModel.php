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
}