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

    $email = trim($_GET['email'] ?? '');

    if (empty($email)) {
        echo json_encode(['success' => false, 'message' => 'Email required']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT p.*, b.booked_at, b.transaction_id 
        FROM booked b 
        JOIN properties p ON b.property_id = p.id 
        WHERE b.user_email = ?
    ");
    $stmt->execute([$email]);
    $booked = $stmt->fetchAll(PDO::FETCH_ASSOC);

    error_log("fetch_booked.php - Found " . count($booked) . " booked properties for: " . $email);

    echo json_encode(['success' => true, 'booked' => $booked]);
} catch (PDOException $e) {
    error_log("fetch_booked.php - Database error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    error_log("fetch_booked.php - Server error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
?>