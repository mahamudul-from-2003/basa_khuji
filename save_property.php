<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Set JSON content type
header("Content-Type: application/json; charset=UTF-8");

// Enable error logging
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_errors.log');

// Start session to access user data (for fallback)
session_start();

// Log the request
error_log("=== PROPERTY SAVE REQUEST ===");
error_log("Method: " . $_SERVER["REQUEST_METHOD"]);

// Database configuration
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "basa_khuji";

// Initialize response array
$response = array(
    'success' => false, 
    'message' => '', 
    'errors' => array(),
    'timestamp' => date('Y-m-d H:i:s')
);

// Handle non-POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    $response['message'] = "Only POST requests are allowed";
    http_response_code(405);
    echo json_encode($response);
    exit;
}

// Check if POST data received
if (empty($_POST) && empty($_FILES)) {
    $response['message'] = "No form data received";
    $response['errors']['general'] = "Empty form submission";
    echo json_encode($response);
    exit;
}

// Get user email - Priority: POST (localStorage) > Session > Fallback
$user_email = '';
if (isset($_POST['user_email']) && !empty(trim($_POST['user_email']))) {
    $user_email = trim($_POST['user_email']);
    // Store in session for consistency across requests
    $_SESSION['user_email'] = $user_email;
    error_log("✅ User email from POST (localStorage): " . $user_email);
} elseif (isset($_SESSION['user_email']) && !empty($_SESSION['user_email'])) {
    $user_email = $_SESSION['user_email'];
    error_log("✅ User email from session: " . $user_email);
} else {
    $response['message'] = "User email is required. Please log in.";
    $response['errors']['user_email'] = "No valid user email found";
    echo json_encode($response);
    exit;
}

// Validate email format
if (!filter_var($user_email, FILTER_VALIDATE_EMAIL)) {
    $response['message'] = "Invalid email format";
    $response['errors']['user_email'] = "Please provide a valid email address";
    echo json_encode($response);
    exit;
}

// Log POST data
error_log("POST Data: " . print_r($_POST, true));
if (!empty($_FILES)) {
    error_log("FILES Data: " . print_r($_FILES, true));
}

// Get form data
$property_title = trim($_POST['property-title'] ?? '');
$property_type = trim($_POST['property-type'] ?? '');
$bedrooms = trim($_POST['bedrooms'] ?? '');
$bathrooms = trim($_POST['bathrooms'] ?? '');
$address = trim($_POST['address'] ?? '');
$city = trim($_POST['city'] ?? '');
$state = trim($_POST['state'] ?? '');
$zip = trim($_POST['zip'] ?? '');
$rent_amount = floatval($_POST['rent-amount'] ?? 0);
$security_deposit = floatval($_POST['security-deposit'] ?? 0);
$lease_term = trim($_POST['lease-term'] ?? '');
$description = trim($_POST['description'] ?? '');
$amenities = isset($_POST['amenities']) ? (is_array($_POST['amenities']) ? implode(",", $_POST['amenities']) : $_POST['amenities']) : '';
$action = $_POST['action'] ?? 'draft';

// Basic validation
$errors = array();

if (empty($property_title)) {
    $errors['property-title'] = "Property title is required";
}

if (empty($property_type)) {
    $errors['property-type'] = "Property type is required";
}

if (empty($bedrooms)) {
    $errors['bedrooms'] = "Number of bedrooms is required";
}

if (empty($bathrooms)) {
    $errors['bathrooms'] = "Number of bathrooms is required";
}

if (empty($address)) {
    $errors['address'] = "Address is required";
}

if (empty($city)) {
    $errors['city'] = "City is required";
}

if (empty($state)) {
    $errors['state'] = "State is required";
}

if (empty($zip)) {
    $errors['zip'] = "ZIP code is required";
}

if ($rent_amount <= 0) {
    $errors['rent-amount'] = "Valid rent amount is required";
}

if (empty($description)) {
    $errors['description'] = "Description is required";
}

// If validation errors, return them
if (!empty($errors)) {
    $response['message'] = "Please fix the errors below";
    $response['errors'] = $errors;
    error_log("Validation errors: " . print_r($errors, true));
    echo json_encode($response, JSON_PRETTY_PRINT);
    exit;
}

// Handle file uploads (keeping your existing upload logic)
$uploaded_files = array();
if (!empty($_FILES['property-photos']['name'][0])) {
    $target_dir = __DIR__ . "/uploads/";
    
    // Create uploads directory if it doesn't exist
    if (!file_exists($target_dir)) {
        if (!mkdir($target_dir, 0777, true)) {
            $response['message'] = "Failed to create upload directory";
            echo json_encode($response);
            exit;
        }
        error_log("✅ Created uploads directory");
    }
    
    for ($i = 0; $i < count($_FILES['property-photos']['name']); $i++) {
        // Skip empty file inputs
        if ($_FILES['property-photos']['error'][$i] == UPLOAD_ERR_NO_FILE) {
            continue;
        }
        
        // Check for upload errors
        if ($_FILES['property-photos']['error'][$i] !== UPLOAD_ERR_OK) {
            error_log("File upload error for file " . $i . ": " . $_FILES['property-photos']['error'][$i]);
            continue;
        }
        
        $original_name = basename($_FILES['property-photos']['name'][$i]);
        $file_extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
        $timestamp = time();
        $file_name = $timestamp . '_' . $i . '.' . $file_extension;
        $target_file = $target_dir . $file_name;
        
        // Check if file is an actual image
        $check = getimagesize($_FILES['property-photos']['tmp_name'][$i]);
        if ($check === false) {
            error_log("File is not an image: " . $original_name);
            continue;
        }
        
        // Check file size (max 5MB)
        if ($_FILES['property-photos']['size'][$i] > 5000000) {
            error_log("File too large (" . $_FILES['property-photos']['size'][$i] . " bytes): " . $original_name);
            continue;
        }
        
        // Allow certain file formats
        $allowed_extensions = array("jpg", "jpeg", "png", "gif");
        if (!in_array($file_extension, $allowed_extensions)) {
            error_log("Invalid file type (" . $file_extension . "): " . $original_name);
            continue;
        }
        
        // Try to upload file
        if (move_uploaded_file($_FILES['property-photos']['tmp_name'][$i], $target_file)) {
            // Store relative path for database
            $uploaded_files[] = "uploads/" . $file_name;
            error_log("✅ File uploaded successfully: " . $file_name . " (" . $_FILES['property-photos']['size'][$i] . " bytes)");
        } else {
            error_log("❌ Failed to upload file: " . $original_name . " -> " . $target_file);
        }
    }
}

$photos = implode(",", $uploaded_files);
$status = ($action == 'publish') ? 'published' : 'draft';

error_log("📁 Photos to save: " . $photos);
error_log("📧 User email: " . $user_email);
error_log("📝 Action: " . $action);
error_log("📊 Status: " . $status);

// Proceed with database operations
$conn = null;
try {
    error_log("🔗 Attempting database connection...");
    
    // Create database connection
    $conn = new mysqli($servername, $username, $password, $dbname);
    
    // Check connection
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    error_log("✅ Database connection successful");
    
    // Set character set
    $conn->set_charset("utf8mb4");
    
    // Check if database exists, create if not
    if (!$conn->select_db($dbname)) {
        $createDbSQL = "CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
        if ($conn->query($createDbSQL)) {
            $conn->select_db($dbname);
            error_log("✅ Database created/selected successfully");
        } else {
            throw new Exception("Failed to create/select database: " . $conn->error);
        }
    }
    
    // Check if properties table exists with correct structure
    $tableCheck = $conn->query("SHOW TABLES LIKE 'properties'");
    if ($tableCheck === false || $tableCheck->num_rows === 0) {
        // Create table with user_email field
        $createTableSQL = "CREATE TABLE `properties` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `user_email` varchar(255) NOT NULL COMMENT 'Email of the property owner',
            `title` varchar(255) NOT NULL,
            `type` varchar(50) NOT NULL,
            `bedrooms` varchar(10) NOT NULL,
            `bathrooms` varchar(10) NOT NULL,
            `address` text NOT NULL,
            `city` varchar(100) NOT NULL,
            `state` varchar(100) NOT NULL,
            `zip_code` varchar(20) NOT NULL,
            `rent_amount` decimal(10,2) NOT NULL,
            `security_deposit` decimal(10,2) DEFAULT 0.00,
            `lease_term` varchar(20) DEFAULT NULL,
            `description` text NOT NULL,
            `amenities` text,
            `photos` text,
            `status` varchar(20) DEFAULT 'draft',
            `is_booked` tinyint(1) DEFAULT 0,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `user_email` (`user_email`),
            KEY `status` (`status`),
            KEY `is_booked` (`is_booked`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        
        if (!$conn->query($createTableSQL)) {
            throw new Exception("Failed to create properties table: " . $conn->error);
        }
        error_log("✅ Properties table created with user_email field");
    } else {
        // Ensure user_email column exists and has correct structure
        $columnCheck = $conn->query("SHOW COLUMNS FROM properties LIKE 'user_email'");
        if ($columnCheck === false || $columnCheck->num_rows === 0) {
            // If user_email doesn't exist, try to rename user_id if it exists
            $oldColumnCheck = $conn->query("SHOW COLUMNS FROM properties LIKE 'user_id'");
            if ($oldColumnCheck && $oldColumnCheck->num_rows > 0) {
                // Rename user_id to user_email
                if (!$conn->query("ALTER TABLE properties CHANGE COLUMN user_id user_email VARCHAR(255) NOT NULL COMMENT 'Email of the property owner'")) {
                    error_log("⚠️ Failed to rename user_id to user_email: " . $conn->error);
                } else {
                    error_log("✅ Renamed user_id column to user_email");
                }
            } else {
                // Add user_email column
                if (!$conn->query("ALTER TABLE properties ADD COLUMN user_email VARCHAR(255) NOT NULL COMMENT 'Email of the property owner' AFTER id")) {
                    error_log("⚠️ Failed to add user_email column: " . $conn->error);
                } else {
                    error_log("✅ Added user_email column");
                }
            }
        }
        
        // Ensure user_email is not null
        $conn->query("ALTER TABLE properties MODIFY COLUMN user_email VARCHAR(255) NOT NULL COMMENT 'Email of the property owner'");
    }
    
    // Prepare and bind - 16 parameters for 16 values (including is_booked=0)
    $stmt = $conn->prepare("INSERT INTO properties (user_email, title, type, bedrooms, bathrooms, address, city, state, zip_code, rent_amount, security_deposit, lease_term, description, amenities, photos, status, is_booked) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)");
    
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    
    // Bind parameters - 16 parameters to match the 16 placeholders + default is_booked=0
    $stmt->bind_param("sssssssssdssssss", $user_email, $property_title, $property_type, $bedrooms, $bathrooms, $address, $city, $state, $zip, $rent_amount, $security_deposit, $lease_term, $description, $amenities, $photos, $status);
    
    // Execute the statement
    if ($stmt->execute()) {
        $property_id = $conn->insert_id;
        $response['success'] = true;
        $response['message'] = "Property '$property_title' saved successfully by $user_email!";
        $response['property_id'] = $property_id;
        $response['photos_saved'] = count($uploaded_files);
        $response['user_email'] = $user_email; // Include in response for debugging
        
        error_log("✅ Property saved successfully: " . $property_title . " (ID: $property_id) by $user_email");
        error_log("📸 " . count($uploaded_files) . " photos uploaded");
        
    } else {
        throw new Exception("Execute failed: " . $stmt->error);
    }
    
    $stmt->close();
    
} catch (Exception $e) {
    $error_message = $e->getMessage();
    $response['message'] = "Failed to save property: $error_message";
    $response['errors']['database'] = $error_message;
    
    // Log detailed error
    error_log("❌ Property save Exception: " . $error_message);
    error_log("Stack trace: " . $e->getTraceAsString());
    
} finally {
    if ($conn) {
        $conn->close();
        error_log("🔌 Database connection closed");
    }
}

// Log completion
error_log("=== PROPERTY SAVE REQUEST COMPLETED ===");

// Return JSON response
echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>