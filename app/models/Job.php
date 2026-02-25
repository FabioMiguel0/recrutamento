<?php
require_once __DIR__ . '/../config/Database.php';

class Job {

    private $conn;
    private $table = "jobs";

    public function __construct() {
        $database = new Database();
        $this->conn = $database->connect();
    }

    public function getAll() {
        $query = "SELECT * FROM {$this->table} WHERE is_active = 1 ORDER BY created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create($data) {

        $query = "INSERT INTO {$this->table}
                  (title, description, location, created_by)
                  VALUES
                  (:title, :description, :location, :created_by)";

        $stmt = $this->conn->prepare($query);

        return $stmt->execute([
            ":title" => $data['title'],
            ":description" => $data['description'],
            ":location" => $data['location'],
            ":created_by" => $_SESSION['user']['id']
        ]);
    }
}
