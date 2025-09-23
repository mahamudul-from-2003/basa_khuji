<?php
// Enable error reporting for debugging (REMOVE IN PRODUCTION)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Set JSON content type
header("Content-Type: application/json; charset=UTF-8");

// Enable error logging
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_errors.log');

// Log the request
error_log("=== PROCESS REQUEST ===");
error_log("Method: " . $_SERVER["REQUEST_METHOD"]);

// Database configuration
$servername = "localhost";
$username = "root";
$password = "";  // Empty password for default XAMPP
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
if (empty($_POST)) {
    $response['message'] = "No form data received";
    $response['errors']['general'] = "Empty form submission";
    echo json_encode($response);
    exit;
}

// Log POST data
error_log("POST Data Received: " . print_r($_POST, true));

// Check if it's a login request
if (isset($_POST['action']) && $_POST['action'] === 'login') {
    // Handle login request
    $login_email = trim($_POST['email'] ?? '');
    $login_password = $_POST['password'] ?? '';
    
    // Basic validation
    $login_errors = array();
    
    if (empty($login_email)) {
        $login_errors['email'] = "Email is required";
    } elseif (!filter_var($login_email, FILTER_VALIDATE_EMAIL)) {
        $login_errors['email'] = "Please enter a valid email address";
    }
    
    if (empty($login_password)) {
        $login_errors['password'] = "Password is required";
    }
    
    // If validation errors, return them
    if (!empty($login_errors)) {
        $response['message'] = "Please fix the errors below";
        $response['errors'] = $login_errors;
        error_log("Login validation errors: " . print_r($login_errors, true));
        echo json_encode($response, JSON_PRETTY_PRINT);
        exit;
    }
    
    // Proceed with login authentication
    $conn = null;
    try {
        error_log("Attempting login for: " . $login_email);
        
        // Create database connection
        $conn = new mysqli($servername, $username, $password, $dbname);
        
        // Check connection
        if ($conn->connect_error) {
            throw new Exception("Connection failed: " . $conn->connect_error);
        }
        
        $conn->set_charset("utf8mb4");
        
        // ✅ FIXED: Updated login query to use first_name instead of name
        $loginSql = "SELECT id, first_name, last_name, email, password, phone FROM users WHERE email = ?";
        $loginStmt = $conn->prepare($loginSql);
        
        if (!$loginStmt) {
            throw new Exception("Login prepare failed: " . $conn->error);
        }
        
        $loginStmt->bind_param("s", $login_email);
        $loginStmt->execute();
        $loginResult = $loginStmt->get_result();
        
        if ($loginResult->num_rows === 0) {
            $login_errors['email'] = "No account found with this email";
            $response['message'] = "Login failed";
            $response['errors'] = $login_errors;
            echo json_encode($response, JSON_PRETTY_PRINT);
            exit;
        }
        
        $user = $loginResult->fetch_assoc();
        
        // Verify password
        if (!password_verify($login_password, $user['password'])) {
            $login_errors['password'] = "Incorrect password";
            $response['message'] = "Login failed";
            $response['errors'] = $login_errors;
            echo json_encode($response, JSON_PRETTY_PRINT);
            exit;
        }
        
        // ✅ FIXED: Use first_name and last_name for display
        $fullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: $user['email'];
        
        // Login successful
        $response['success'] = true;
        $response['message'] = "Login successful! Welcome back, " . $fullName . "!";
        $response['user'] = array(
            'id' => $user['id'],
            'firstName' => $user['first_name'] ?? '',
            'lastName' => $user['last_name'] ?? '',
            'email' => $user['email'],
            'phone' => $user['phone'],
            'fullName' => $fullName
        );
        
        error_log("✅ Login successful for: " . $login_email . " (Display name: " . $fullName . ")");
        
        $loginStmt->close();
        $conn->close();
        
    } catch (Exception $e) {
        $error_message = $e->getMessage();
        $response['message'] = "Login failed. Please try again later.";
        $response['errors']['database'] = $error_message;
        
        error_log("❌ Login Exception: " . $error_message);
    }
    
    // Return JSON response
    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// If not login, then it's a registration request
// ✅ FIXED: Now expect first_name and last_name separately
$firstName = trim($_POST['first_name'] ?? '');
$lastName = trim($_POST['last_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$password_input = $_POST['password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';
$terms = isset($_POST['terms']) && $_POST['terms'] === 'on';

// Basic validation
$errors = array();

if (empty($firstName)) {
    $errors['first_name'] = "First name is required";
}

if (empty($email)) {
    $errors['email'] = "Email is required";
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = "Please enter a valid email address";
}

if (empty($phone)) {
    $errors['phone'] = "Phone number is required";
} elseif (!preg_match('/^[0-9+\-\s()]{10,15}$/', $phone)) {
    $errors['phone'] = "Please enter a valid phone number";
}

if (empty($password_input)) {
    $errors['password'] = "Password is required";
} elseif (strlen($password_input) < 6) {
    $errors['password'] = "Password must be at least 6 characters long";
}

if (empty($confirm_password)) {
    $errors['confirm_password'] = "Please confirm your password";
} elseif ($password_input !== $confirm_password) {
    $errors['confirm_password'] = "Passwords do not match";
}

if (!$terms) {
    $errors['terms'] = "You must agree to the Terms & Conditions";
}

// If validation errors, return them
if (!empty($errors)) {
    $response['message'] = "Please fix the errors below";
    $response['errors'] = $errors;
    error_log("Validation errors: " . print_r($errors, true));
    echo json_encode($response, JSON_PRETTY_PRINT);
    exit;
}

// Proceed with database operations for registration
$conn = null;
try {
    error_log("Attempting database connection...");
    error_log("DB Config - Server: $servername, User: $username, DB: $dbname, Password: " . (empty($password) ? 'EMPTY' : 'SET'));
    
    // Create database connection with detailed error reporting
    $conn = new mysqli($servername, $username, $password, $dbname);
    
    // Check connection with detailed error
    if ($conn->connect_error) {
        $error_msg = "Connection failed: " . $conn->connect_error;
        error_log("❌ DB Connection Error: " . $error_msg);
        
        // Provide helpful error messages
        if (strpos($conn->connect_error, 'Access denied') !== false) {
            throw new Exception("❌ DATABASE LOGIN FAILED: Invalid username or password. 

**FIX THIS:**
1. Check if MySQL is running in XAMPP
2. Default XAMPP uses: username='root', password='' (empty)
3. If you set a password, update the PHP file
4. Try accessing phpMyAdmin at: http://192.168.28.165/phpmyadmin");
        } else {
            throw new Exception($error_msg);
        }
    }
    
    error_log("✅ Database connection successful");
    
    // Set character set
    $conn->set_charset("utf8mb4");
    
    // Check if database exists
    $dbCheck = $conn->query("SELECT DATABASE()");
    if ($dbCheck === false) {
        throw new Exception("Cannot access database '$dbname'. It may not exist.");
    }
    
    // Check if users table exists with correct structure
    $tableCheck = $conn->query("SHOW TABLES LIKE 'users'");
    if ($tableCheck === false) {
        throw new Exception("Cannot query tables. Check database permissions.");
    }
    
    if ($tableCheck->num_rows === 0) {
        // ✅ FIXED: Create table with first_name and last_name
        $createTableSQL = "
        CREATE TABLE `users` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `first_name` varchar(255) NOT NULL,
            `last_name` varchar(255) DEFAULT NULL,
            `email` varchar(255) NOT NULL UNIQUE,
            `password` varchar(255) NOT NULL,
            `phone` varchar(20) NOT NULL,
            `bio` text DEFAULT NULL,
            `address` varchar(500) DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";
        
        if (!$conn->query($createTableSQL)) {
            throw new Exception("Failed to create users table: " . $conn->error);
        }
        error_log("✅ Users table created with first_name and last_name");
    } else {
        // Check if table has first_name and last_name columns
        $columnCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'first_name'");
        if ($columnCheck->num_rows === 0) {
            // Add missing columns
            $conn->query("ALTER TABLE users ADD COLUMN first_name VARCHAR(255) NOT NULL AFTER id");
            $conn->query("ALTER TABLE users ADD COLUMN last_name VARCHAR(255) NULL AFTER first_name");
            $conn->query("ALTER TABLE users ADD COLUMN bio TEXT NULL AFTER phone");
            $conn->query("ALTER TABLE users ADD COLUMN address VARCHAR(500) NULL AFTER bio");
            error_log("✅ Added missing columns to users table");
        }
    }
    
    // Check if email already exists
    $checkSql = "SELECT id, email FROM users WHERE email = ?";
    $checkStmt = $conn->prepare($checkSql);
    
    if (!$checkStmt) {
        throw new Exception("Email check prepare failed: " . $conn->error);
    }
    
    $checkStmt->bind_param("s", $email);
    $checkStmt->execute();
    $checkStmt->store_result();
    
    if ($checkStmt->num_rows > 0) {
        $errors['email'] = "This email is already registered";
        $response['message'] = "Account already exists";
        $response['errors'] = $errors;
        $checkStmt->close();
        echo json_encode($response, JSON_PRETTY_PRINT);
        exit;
    }
    
    $checkStmt->close();
    
    // Hash the password
    $hashed_password = password_hash($password_input, PASSWORD_DEFAULT);
    
    // ✅ FIXED: Insert with first_name and last_name
    $insertSql = "INSERT INTO users (first_name, last_name, email, phone, password, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())";
    $insertStmt = $conn->prepare($insertSql);
    
    if (!$insertStmt) {
        throw new Exception("Insert prepare failed: " . $conn->error);
    }
    
    // Bind parameters: first_name, last_name, email, phone, password
    $insertStmt->bind_param("sssss", $firstName, $lastName, $email, $phone, $hashed_password);
    
    if ($insertStmt->execute()) {
        $response['success'] = true;
        $response['message'] = "Registration successful! Welcome to Basa Khuji! 🎉";
        $response['user_id'] = $conn->insert_id;
        $response['data'] = array(
            'firstName' => $firstName,
            'lastName' => $lastName,
            'email' => $email,
            'phone' => $phone
        );
        
        error_log("✅ User registered successfully: " . $email . " (ID: " . $conn->insert_id . ", Name: " . $firstName . " " . $lastName . ")");
    } else {
        $mysql_error = $insertStmt->error;
        error_log("❌ Insert failed: " . $mysql_error);
        
        // Handle duplicate entry error
        if (strpos($mysql_error, 'Duplicate entry') !== false) {
            $errors['email'] = "Email already exists. Please use a different email.";
        } else {
            $errors['database'] = "Failed to save user data";
        }
        
        throw new Exception("Database insert error: " . $mysql_error);
    }
    
    $insertStmt->close();
    
} catch (Exception $e) {
    $error_message = $e->getMessage();
    $response['message'] = "Registration failed. Please try again later.";
    $response['errors']['database'] = $error_message;
    
    // Log detailed error
    error_log("❌ Registration Exception: " . $error_message);
    error_log("Stack trace: " . $e->getTraceAsString());
    
    // Show user-friendly error
    if (strpos($error_message, 'Access denied') !== false) {
        $response['errors']['database'] = "Database connection failed. Please check XAMPP MySQL service.";
    } elseif (strpos($error_message, 'table') !== false) {
        $response['errors']['database'] = "Database table setup required.";
    }
    
} finally {
    if ($conn) {
        $conn->close();
    }
}

// If there are errors, set the message
if (!empty($response['errors'])) {
    $response['message'] = "Please fix the errors below";
}

// Return JSON response
echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>