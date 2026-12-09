<?php
// Dosya: /core/Controller.php

class Controller {
    // Modeli yükler
    public function model($model) {
        // __DIR__ bulunduğumuz klasördür (core).
        // app klasörüne gitmek için bir üst klasöre çıkmalıyız: __DIR__ . '/../app/models/'
        $modelPath = __DIR__ . '/../app/models/' . $model . '.php';
        
        if (file_exists($modelPath)) {
            require_once $modelPath;
            return new $model();
        } else {
            die("Model dosyası bulunamadı: " . $modelPath);
        }
    }

    // View (görünüm) dosyasını yükler ve verileri gönderir
    public function view($view, $data = []) {
        $viewPath = __DIR__ . '/../app/views/' . $view . '.php';
        
        if (file_exists($viewPath)) {
            require_once $viewPath;
        } else {
            die("Görünüm dosyası bulunamadı: " . $viewPath);
        }
    }
}