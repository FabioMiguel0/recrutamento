<?php
require_once __DIR__ . '/../models/Job.php';

class JobController {

    public function index() {
        $job = new Job();
        return $job->getAll();
    }

    public function store($data) {
        $job = new Job();
        return $job->create($data);
    }
}
