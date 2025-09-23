<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Set JSON content type
header("Content-Type: application/json; charset=UTF-8");

// Database configuration
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "basa_khuji";

// Initialize response array
$response = array(
    'success' => false,
    'message' => '',
    'properties' => array()
);

// Create database connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    $response['message'] = "Connection failed: " . $conn->connect_error;
    echo json_encode($response);
    exit;
}

// Set character set
$conn->set_charset("utf8mb4");

// Function to parse comma-separated photos into image array
function parsePropertyPhotos($photosString) {
    $images = array();
    if (empty($photosString) || trim($photosString) === '') {
        return $images;
    }
    $photoPaths = array_map('trim', explode(',', $photosString));
    foreach ($photoPaths as $index => $photoPath) {
        $photoPath = trim($photoPath);
        if (!empty($photoPath)) {
            $photoPath = preg_replace('/^["\']|["\']$/', '', $photoPath);
            $cleanPath = (strpos($photoPath, 'uploads/') === 0 || preg_match('/^http/', $photoPath)) ? $photoPath : 'uploads/' . $photoPath;
            $cleanPath = str_replace('uploads//', 'uploads/', $cleanPath);
            $images[] = array(
                'path' => $cleanPath,
                'is_primary' => ($index === 0),
                'sort_order' => $index,
                'filename' => basename($photoPath)
            );
        }
    }
    return $images;
}

// Fetch all unbooked properties
$sql = "SELECT * FROM properties WHERE is_booked = 0 AND status = 'published' ORDER BY created_at DESC LIMIT 50";
$result = $conn->query($sql);

if ($result) {
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $images = parsePropertyPhotos($row['photos']);
            $row['images'] = $images;
            $row['image_count'] = count($images);
            $row['primary_image'] = !empty($images) ? $images[0]['path'] : 'https://via.placeholder.com/400x200?text=No+Image+Available';
            $response['properties'][] = $row;
        }
        $response['success'] = true;
        $response['message'] = "Found " . $result->num_rows . " unbooked properties";
    } else {
        $response['success'] = true;
        $response['message'] = "No unbooked properties found";
    }
} else {
    $response['message'] = "Error executing query: " . $conn->error;
}

// Close connection
$conn->close();

// Return JSON response
echo json_encode($response);
?>