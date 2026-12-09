<?php
// Dosya: /app/controllers/HomeController.php

class HomeController extends Controller {
    
    public function index() {
        $homeModel = $this->model('HomeModel');
        $data = [
            'students' => $homeModel->getStudents(),
            'testimonials' => $homeModel->getTestimonials()
        ];
        $this->view('header');
        $this->view('home', $data);
        $this->view('footer');
    }

    public function gallery() {
        $homeModel = $this->model('HomeModel');
        $data = ['gallery' => $homeModel->getGallery()];
        $this->view('header');
        $this->view('gallery', $data);
        $this->view('footer');
    }

    public function yks() {
        $homeModel = $this->model('HomeModel');
        
        $data = [
            'students' => $homeModel->getStudents() 
        ];

        $this->view('header');
        $this->view('yks', $data);
        $this->view('footer');
    }

    public function iletisim() {
        $this->view('header');
        $this->view('iletisim');
        $this->view('footer');
    }

    public function sinav() {
        $homeModel = $this->model('HomeModel');
        $data = ['exams' => $homeModel->getPublishedExams()];
        $this->view('header');
        $this->view('sinav', $data);
        $this->view('footer');
    }

} // Bütün fonksiyonlar bu kapanış parantezinin İÇİNDE yer almalıdır.