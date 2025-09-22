<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Database configuration
$host = 'localhost';
$dbname = 'basa_khuji';
$username = 'root';
$password = '';

try {
    // Create connection
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Get email from request - handle both JSON and form data
    $email = '';
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Check if it's JSON
        $contentType = isset($_SERVER["CONTENT_TYPE"]) ? trim($_SERVER["CONTENT_TYPE"]) : '';
        
        if (strpos($contentType, 'application/json') !== false) {
            // Get JSON input
            $input = json_decode(file_get_contents('php://input'), true);
            $email = trim($input['email'] ?? '');
        } else {
            // Get form data
            $email = trim($_POST['email'] ?? '');
        }
    } elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Get from query parameter
        $email = trim($_GET['email'] ?? '');
    }
    
    // Log the request for debugging
    error_log("fetch_user.php - Email requested: " . $email);
    
    if (empty($email)) {
        echo json_encode([
            'success' => false,
            'message' => 'Email is required'
        ]);
        exit;
    }
    
    // ✅ FIXED: Query the correct table structure with first_name and last_name
    $stmt = $pdo->prepare("
        SELECT 
            first_name, 
            last_name, 
            email, 
            phone, 
            bio, 
            address, 
            created_at, 
            updated_at 
        FROM users 
        WHERE email = ? 
        LIMIT 1
    ");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Log the query result for debugging
    error_log("fetch_user.php - User found: " . ($user ? 'YES' : 'NO') . " for email: " . $email);
    if ($user) {
        error_log("fetch_user.php - User data: " . print_r($user, true));
    }
    
    if ($user) {
        // ✅ FIXED: Use the actual first_name and last_name from database
        $firstName = $user['first_name'] ?? '';
        $lastName = $user['last_name'] ?? '';
        
        // Sanitize and prepare response data
        $response = [
            'success' => true,
            'message' => 'User data fetched successfully',
            'user' => [
                'firstName' => htmlspecialchars($firstName),
                'lastName' => htmlspecialchars($lastName),
                'email' => htmlspecialchars($user['email'] ?? ''),
                'phone' => htmlspecialchars($user['phone'] ?? ''),
                'bio' => htmlspecialchars($user['bio'] ?? ''),
                'address' => htmlspecialchars($user['address'] ?? ''),
                'createdAt' => $user['created_at'] ?? '',
                'updatedAt' => $user['updated_at'] ?? '',
                'avatar' => 'https://randomuser.me/api/portraits/men/32.jpg'
            ]
        ];
        
        echo json_encode($response);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'User not found'
        ]);
    }
    
} catch (PDOException $e) {
    error_log("fetch_user.php - Database error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    error_log("fetch_user.php - Server error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ]);
}
?>