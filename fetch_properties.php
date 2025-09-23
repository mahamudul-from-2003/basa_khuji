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

    // Simple query - just get user's properties with existing is_booked status
    $stmt = $pdo->prepare("
        SELECT id, title, type, bedrooms, bathrooms, address, city, state, zip_code, 
               rent_amount, security_deposit, lease_term, description, amenities, 
               photos, status, is_booked, created_at, updated_at
        FROM properties 
        WHERE user_email = ?
        ORDER BY created_at DESC
    ");
    
    $stmt->execute([$email]);
    $properties = $stmt->fetchAll(PDO::FETCH_ASSOC);

    error_log("fetch_properties.php - Found " . count($properties) . " properties for: " . $email);

    echo json_encode([
        'success' => true, 
        'properties' => $properties,
        'count' => count($properties)
    ]);

} catch (PDOException $e) {
    error_log("fetch_properties.php - Database error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Exception $e) {
    error_log("fetch_properties.php - Server error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
?>