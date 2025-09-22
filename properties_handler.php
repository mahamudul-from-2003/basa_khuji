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

// Handle requests
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        
        if ($action === 'fetch_properties') {
            // Build SQL query with filters - only show available properties
            $sql = "SELECT * FROM properties WHERE status = 'published' AND is_booked = 0";
            
            // Add filters if provided
            if (!empty($_POST['property_type'])) {
                $property_type = $conn->real_escape_string($_POST['property_type']);
                $sql .= " AND type = '$property_type'";
            }
            
            if (!empty($_POST['bedrooms'])) {
                $bedrooms = intval($_POST['bedrooms']);
                $sql .= " AND bedrooms >= $bedrooms";
            }
            
            if (!empty($_POST['price_range'])) {
                $price_range = $conn->real_escape_string($_POST['price_range']);
                if ($price_range === '0-1000') {
                    $sql .= " AND rent_amount <= 1000";
                } elseif ($price_range === '1000-2000') {
                    $sql .= " AND rent_amount BETWEEN 1000 AND 2000";
                } elseif ($price_range === '2000-3000') {
                    $sql .= " AND rent_amount BETWEEN 2000 AND 3000";
                } elseif ($price_range === '3000+') {
                    $sql .= " AND rent_amount >= 3000";
                }
            }
            
            $sql .= " ORDER BY created_at DESC";
            
            $result = $conn->query($sql);
            
            if ($result) {
                if ($result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()) {
                        $response['properties'][] = $row;
                    }
                    $response['success'] = true;
                    $response['message'] = "Properties fetched successfully";
                } else {
                    $response['success'] = true;
                    $response['message'] = "No properties found";
                }
            } else {
                $response['message'] = "Error executing query: " . $conn->error;
            }
            
        } elseif ($action === 'fetch_property') {
            if (isset($_POST['id'])) {
                $id = intval($_POST['id']);
                $sql = "SELECT * FROM properties WHERE id = $id AND status = 'published' AND is_booked = 0 LIMIT 1";
                
                $result = $conn->query($sql);
                
                if ($result && $result->num_rows > 0) {
                    $response['property'] = $result->fetch_assoc();
                    $response['success'] = true;
                    $response['message'] = "Property fetched successfully";
                } else {
                    $response['message'] = "Property not found or already booked";
                }
            } else {
                $response['message'] = "Property ID required";
            }
            
        } elseif ($action === 'book_property') {
            // Get user email from session or localStorage (in real app, use session)
            $userEmail = $_POST['user_email'] ?? '';
            $propertyId = intval($_POST['property_id']);
            $transactionId = $conn->real_escape_string($_POST['transaction_id']);
            
            if (empty($userEmail)) {
                $response['message'] = "User email is required";
            } elseif (empty($transactionId)) {
                $response['message'] = "Transaction ID is required";
            } else {
                // Start transaction
                $conn->begin_transaction();
                
                try {
                    // Check if property exists and is available
                    $checkSql = "SELECT id, title FROM properties WHERE id = $propertyId AND status = 'published' AND is_booked = 0";
                    $checkResult = $conn->query($checkSql);
                    
                    if ($checkResult && $checkResult->num_rows > 0) {
                        // Mark property as booked
                        $updateSql = "UPDATE properties SET is_booked = 1, status = 'booked' WHERE id = $propertyId";
                        if ($conn->query($updateSql)) {
                            // Add to booked table
                            $insertSql = "INSERT INTO booked (user_email, property_id, transaction_id) VALUES (?, ?, ?)";
                            $stmt = $conn->prepare($insertSql);
                            $stmt->bind_param("sis", $userEmail, $propertyId, $transactionId);
                            
                            if ($stmt->execute()) {
                                $conn->commit();
                                $response['success'] = true;
                                $response['message'] = "Property booked successfully!";
                                $response['booked_id'] = $conn->insert_id;
                            } else {
                                $conn->rollback();
                                $response['message'] = "Error adding to booked table: " . $conn->error;
                            }
                            $stmt->close();
                        } else {
                            $conn->rollback();
                            $response['message'] = "Error updating property status: " . $conn->error;
                        }
                    } else {
                        $conn->rollback();
                        $response['message'] = "Property not found or already booked";
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    $response['message'] = "Transaction failed: " . $e->getMessage();
                }
            }
            
        } elseif ($action === 'add_to_wishlist') {
            $userEmail = $_POST['user_email'] ?? '';
            $propertyId = intval($_POST['property_id']);
            
            if (empty($userEmail)) {
                $response['message'] = "User email is required";
            } else {
                // Check if already in wishlist
                $checkSql = "SELECT id FROM wishlist WHERE user_email = ? AND property_id = ?";
                $stmt = $conn->prepare($checkSql);
                $stmt->bind_param("si", $userEmail, $propertyId);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $response['message'] = "Property already in your wishlist";
                } else {
                    // Add to wishlist
                    $insertSql = "INSERT INTO wishlist (user_email, property_id) VALUES (?, ?)";
                    $stmt = $conn->prepare($insertSql);
                    $stmt->bind_param("si", $userEmail, $propertyId);
                    
                    if ($stmt->execute()) {
                        $response['success'] = true;
                        $response['message'] = "Property added to wishlist successfully!";
                    } else {
                        $response['message'] = "Error adding to wishlist: " . $conn->error;
                    }
                }
                $stmt->close();
            }
            
        } elseif ($action === 'remove_from_wishlist') {
            $userEmail = $_POST['user_email'] ?? '';
            $propertyId = intval($_POST['property_id']);
            
            if (empty($userEmail)) {
                $response['message'] = "User email is required";
            } else {
                $deleteSql = "DELETE FROM wishlist WHERE user_email = ? AND property_id = ?";
                $stmt = $conn->prepare($deleteSql);
                $stmt->bind_param("si", $userEmail, $propertyId);
                
                if ($stmt->execute()) {
                    if ($stmt->affected_rows > 0) {
                        $response['success'] = true;
                        $response['message'] = "Property removed from wishlist successfully!";
                    } else {
                        $response['message'] = "Property not found in your wishlist";
                    }
                } else {
                    $response['message'] = "Error removing from wishlist: " . $conn->error;
                }
                $stmt->close();
            }
            
        } else {
            $response['message'] = "Invalid action";
        }
    } else {
        $response['message'] = "No action specified";
    }
} else {
    $response['message'] = "Invalid request method";
}

// Close connection
$conn->close();

// Return JSON response
echo json_encode($response);
?>