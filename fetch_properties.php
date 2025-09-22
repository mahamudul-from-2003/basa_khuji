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

    // First get user_id from email
    $userStmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $userStmt->execute([$email]);
    $user = $userStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }

    $user_id = $user['id'];

    $stmt = $pdo->prepare("
        SELECT p.*, 
               CASE WHEN COUNT(b.id) > 0 THEN 1 ELSE 0 END as is_booked
        FROM properties p 
        LEFT JOIN booked b ON p.id = b.property_id 
        WHERE p.user_id = ? 
        GROUP BY p.id
    ");
    $stmt->execute([$user_id]);
    $properties = $stmt->fetchAll(PDO::FETCH_ASSOC);

    error_log("fetch_properties.php - Found " . count($properties) . " properties for user_id: " . $user_id);

    echo json_encode(['success' => true, 'properties' => $properties]);
} catch (PDOException $e) {
    error_log("fetch_properties.php - Database error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    error_log("fetch_properties.php - Server error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
?>