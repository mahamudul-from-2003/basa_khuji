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
$amenities = isset($_POST['amenities']) ? implode(",", $_POST['amenities']) : '';
$action = $_POST['action'] ?? 'draft';
$user_id = 1; // Default user ID - you should get this from session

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

// Handle file uploads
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
    }
    
    for ($i = 0; $i < count($_FILES['property-photos']['name']); $i++) {
        // Skip empty file inputs
        if ($_FILES['property-photos']['error'][$i] == UPLOAD_ERR_NO_FILE) {
            continue;
        }
        
        // Check for upload errors
        if ($_FILES['property-photos']['error'][$i] !== UPLOAD_ERR_OK) {
            error_log("File upload error: " . $_FILES['property-photos']['error'][$i]);
            continue;
        }
        
        $original_name = basename($_FILES['property-photos']['name'][$i]);
        $file_extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
        $file_name = time() . '_' . $i . '.' . $file_extension;
        $target_file = $target_dir . $file_name;
        
        // Check if file is an actual image
        $check = getimagesize($_FILES['property-photos']['tmp_name'][$i]);
        if ($check === false) {
            error_log("File is not an image: " . $original_name);
            continue;
        }
        
        // Check file size (max 5MB)
        if ($_FILES['property-photos']['size'][$i] > 5000000) {
            error_log("File too large: " . $original_name);
            continue;
        }
        
        // Allow certain file formats
        $allowed_extensions = array("jpg", "jpeg", "png", "gif");
        if (!in_array($file_extension, $allowed_extensions)) {
            error_log("Invalid file type: " . $original_name);
            continue;
        }
        
        // Try to upload file
        if (move_uploaded_file($_FILES['property-photos']['tmp_name'][$i], $target_file)) {
            // Store relative path for database
            $uploaded_files[] = "uploads/" . $file_name;
            error_log("File uploaded successfully: " . $target_file);
        } else {
            error_log("Failed to upload file: " . $original_name);
        }
    }
}

$photos = implode(",", $uploaded_files);
$status = ($action == 'publish') ? 'published' : 'draft';

// Proceed with database operations
$conn = null;
try {
    error_log("Attempting database connection...");
    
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
        $createDbSQL = "CREATE DATABASE IF NOT EXISTS $dbname CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
        if ($conn->query($createDbSQL)) {
            $conn->select_db($dbname);
            error_log("✅ Database created successfully");
        } else {
            throw new Exception("Failed to create database: " . $conn->error);
        }
    }
    
    // Check if properties table exists with the correct structure
    $tableCheck = $conn->query("SHOW TABLES LIKE 'properties'");
    if ($tableCheck === false || $tableCheck->num_rows === 0) {
        // Create table with your structure
        $createTableSQL = "CREATE TABLE `properties` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `user_id` int(11) NOT NULL,
            `title` varchar(255) NOT NULL,
            `type` varchar(50) NOT NULL,
            `bedrooms` varchar(10) NOT NULL,
            `bathrooms` varchar(10) NOT NULL,
            `address` text NOT NULL,
            `city` varchar(100) NOT NULL,
            `state` varchar(100) NOT NULL,
            `zip_code` varchar(20) NOT NULL,
            `rent_amount` decimal(10,2) NOT NULL,
            `security_deposit` decimal(10,2) DEFAULT 0,
            `lease_term` varchar(20) DEFAULT NULL,
            `description` text NOT NULL,
            `amenities` text,
            `photos` text,
            `status` varchar(20) DEFAULT 'draft',
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        
        if (!$conn->query($createTableSQL)) {
            throw new Exception("Failed to create properties table: " . $conn->error);
        }
        error_log("✅ Properties table created automatically");
    }
    
    // Prepare and bind with user_id - FIXED: 16 parameters for 16 values
    $stmt = $conn->prepare("INSERT INTO properties (user_id, title, type, bedrooms, bathrooms, address, city, state, zip_code, rent_amount, security_deposit, lease_term, description, amenities, photos, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    
    // Bind parameters - FIXED: 16 parameters to match the 16 placeholders
    $stmt->bind_param("issssssssdssssss", $user_id, $property_title, $property_type, $bedrooms, $bathrooms, $address, $city, $state, $zip, $rent_amount, $security_deposit, $lease_term, $description, $amenities, $photos, $status);
    
    // Execute the statement
    if ($stmt->execute()) {
        $response['success'] = true;
        $response['message'] = "Property saved successfully!";
        $response['property_id'] = $conn->insert_id;
        
        error_log("✅ Property saved successfully: " . $property_title . " (ID: " . $conn->insert_id . ")");
    } else {
        throw new Exception("Execute failed: " . $stmt->error);
    }
    
    $stmt->close();
    
} catch (Exception $e) {
    $error_message = $e->getMessage();
    $response['message'] = "Failed to save property. Please try again later.";
    $response['errors']['database'] = $error_message;
    
    // Log detailed error
    error_log("❌ Property save Exception: " . $error_message);
    error_log("Stack trace: " . $e->getTraceAsString());
    
} finally {
    if ($conn) {
        $conn->close();
    }
}

// Return JSON response
echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>