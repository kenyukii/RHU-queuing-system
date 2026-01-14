<?php
// Database connection class

class Database {
    private $host = 'localhost';
    private $username = 'root';
    private $password = '';
    private $database = 'queuing_system';
    private $conn;

    public function __construct() {
        try {
            // Make sure errors are raised as exceptions
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            
            $this->conn = new mysqli($this->host, $this->username, $this->password, $this->database);
            
            if ($this->conn->connect_error) {
                throw new Exception("Database connection failed: " . $this->conn->connect_error);
            }
            
            $this->conn->set_charset("utf8mb4");
        } catch (Exception $e) {
            error_log("Database connection error: " . $e->getMessage());
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => 'Database connection failed. Please try again later.']);
            exit;
        }
    }

    public function getConnection() {
        return $this->conn;
    }

    public function closeConnection() {
        if ($this->conn) {
            $this->conn->close();
        }
    }
    
    public function beginTransaction() {
        $this->conn->begin_transaction();
    }
    
    public function commitTransaction() {
        $this->conn->commit();
    }
    
    public function rollbackTransaction() {
        $this->conn->rollback();
    }
    
    public function inTransaction() {
        // Check if we're in a transaction
        return $this->conn->autocommit === false;
    }
    
    public function prepareStatement($sql) {
        return $this->conn->prepare($sql);
    }
    
    public function getLastInsertId() {
        return $this->conn->insert_id;
    }
    
    public function getError() {
        return $this->conn->error;
    }
}
?> 