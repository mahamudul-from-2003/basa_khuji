<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Database configuration
$host = 'localhost';
$dbname = 'basa_khuji';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Create wishlist table if not exists
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS wishlist (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_email VARCHAR(255) NOT NULL,
            property_id INT NOT NULL,
            added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_wish (user_email, property_id),
            INDEX idx_user_email (user_email),
            INDEX idx_property_id (property_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $email = trim($_GET['email'] ?? '');

    if (empty($email)) {
        echo json_encode(['success' => false, 'message' => 'Email required']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT p.*, w.added_at 
        FROM wishlist w 
        JOIN properties p ON w.property_id = p.id 
        WHERE w.user_email = ?
        ORDER BY w.added_at DESC
    ");
    $stmt->execute([$email]);
    $wishlist = $stmt->fetchAll(PDO::FETCH_ASSOC);

    error_log("fetch_wishlist.php - Found " . count($wishlist) . " wishlist items for: " . $email);

    echo json_encode(['success' => true, 'wishlist' => $wishlist]);
} catch (PDOException $e) {
    error_log("fetch_wishlist.php - Database error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    error_log("fetch_wishlist.php - Server error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
?>