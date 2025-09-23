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
    'properties' => array(),
    'search_info' => array()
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
    
    // Split by comma and clean up
    $photoPaths = array_map('trim', explode(',', $photosString));
    
    foreach ($photoPaths as $index => $photoPath) {
        $photoPath = trim($photoPath);
        if (!empty($photoPath)) {
            // Clean up any extra spaces or quotes
            $photoPath = preg_replace('/^["\']|["\']$/', '', $photoPath);
            
            // Ensure proper path format - YOUR PATHS ALREADY HAVE "uploads/"
            // Just validate they're not empty and don't double-add prefix
            if (strpos($photoPath, 'uploads/') === 0 || preg_match('/^http/', $photoPath)) {
                // Path is already correct
                $cleanPath = $photoPath;
            } else {
                // Only add prefix if truly needed (rare case)
                $cleanPath = 'uploads/' . $photoPath;
            }
            
            // Remove any double slashes
            $cleanPath = str_replace('uploads//', 'uploads/', $cleanPath);
            
            $images[] = array(
                'path' => $cleanPath,
                'is_primary' => ($index === 0), // First image is primary
                'sort_order' => $index,
                'filename' => basename($photoPath)
            );
        }
    }
    
    return $images;
}

// Handle requests
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        
        if ($action === 'fetch_properties') {
            // Build SQL query with filters - only show available properties
            $sql = "SELECT * FROM properties WHERE status = 'published' AND is_booked = 0";
            $hasFilters = false;
            
            // Add search keywords filter
            if (!empty($_POST['search_keywords'])) {
                $search_keywords = $conn->real_escape_string(trim($_POST['search_keywords']));
                $sql .= " AND (title LIKE '%$search_keywords%' 
                              OR description LIKE '%$search_keywords%' 
                              OR address LIKE '%$search_keywords%' 
                              OR city LIKE '%$search_keywords%')";
                $response['search_info']['keywords'] = $search_keywords;
                $hasFilters = true;
            }
            
            // Add property type filter
            if (!empty($_POST['property_type'])) {
                $property_type = $conn->real_escape_string($_POST['property_type']);
                $sql .= " AND type = '$property_type'";
                $response['search_info']['type'] = $property_type;
                $hasFilters = true;
            }
            
            // Add bedrooms filter
            if (!empty($_POST['bedrooms'])) {
                $bedrooms = intval($_POST['bedrooms']);
                $sql .= " AND bedrooms >= $bedrooms";
                $response['search_info']['bedrooms'] = $bedrooms . '+';
                $hasFilters = true;
            }
            
            // Add price range filter
            if (!empty($_POST['price_range'])) {
                $price_range = $conn->real_escape_string($_POST['price_range']);
                if ($price_range === '0-1000') {
                    $sql .= " AND rent_amount <= 1000";
                    $response['search_info']['price'] = 'Under $1,000';
                } elseif ($price_range === '1000-2000') {
                    $sql .= " AND rent_amount BETWEEN 1000 AND 2000";
                    $response['search_info']['price'] = '$1,000 - $2,000';
                } elseif ($price_range === '2000-3000') {
                    $sql .= " AND rent_amount BETWEEN 2000 AND 3000";
                    $response['search_info']['price'] = '$2,000 - $3,000';
                } elseif ($price_range === '3000+') {
                    $sql .= " AND rent_amount >= 3000";
                    $response['search_info']['price'] = 'Over $3,000';
                }
                $hasFilters = true;
            }
            
            $sql .= " ORDER BY created_at DESC LIMIT 50";
            
            $result = $conn->query($sql);
            
            if ($result) {
                if ($result->num_rows > 0) {
                    $processedCount = 0;
                    while ($row = $result->fetch_assoc()) {
                        // PARSE MULTIPLE IMAGES - THIS IS THE KEY FIX
                        $images = parsePropertyPhotos($row['photos']);
                        
                        // Debug: Log first property's images
                        if ($processedCount === 0) {
                            error_log("Property " . $row['id'] . " photos string: " . $row['photos']);
                            error_log("Parsed images: " . json_encode($images));
                        }
                        
                        // Add images data to property
                        $row['images'] = $images;
                        $row['image_count'] = count($images);
                        
                        // Set primary image for quick access
                        $row['primary_image'] = '';
                        if (!empty($images)) {
                            // Find primary image (first one or marked as primary)
                            foreach ($images as $img) {
                                if ($img['is_primary']) {
                                    $row['primary_image'] = $img['path'];
                                    break;
                                }
                            }
                            // If no primary marked, use first image
                            if (empty($row['primary_image'])) {
                                $row['primary_image'] = $images[0]['path'];
                            }
                        }
                        
                        $response['properties'][] = $row;
                        $processedCount++;
                    }
                    
                    $response['success'] = true;
                    $response['message'] = "Found $processedCount properties with " . ($processedCount > 0 ? count($images) : 0) . " images each";
                    
                    if ($hasFilters) {
                        $response['search_info']['applied'] = true;
                        $response['search_info']['count'] = $processedCount;
                    }
                } else {
                    $response['success'] = true;
                    $response['message'] = "No properties found" . ($hasFilters ? " matching your criteria" : "");
                    $response['search_info']['applied'] = $hasFilters;
                    $response['search_info']['count'] = 0;
                }
            } else {
                $response['message'] = "Error executing query: " . $conn->error;
                error_log("SQL Error: " . $sql);
            }
            
        } elseif ($action === 'fetch_property') {
            if (isset($_POST['id'])) {
                $id = intval($_POST['id']);
                $sql = "SELECT * FROM properties WHERE id = $id AND status = 'published' AND is_booked = 0 LIMIT 1";
                
                $result = $conn->query($sql);
                
                if ($result && $result->num_rows > 0) {
                    $row = $result->fetch_assoc();
                    
                    // PARSE IMAGES FOR SINGLE PROPERTY VIEW
                    $images = parsePropertyPhotos($row['photos']);
                    $row['images'] = $images;
                    $row['image_count'] = count($images);
                    
                    // Set primary image
                    $row['primary_image'] = '';
                    if (!empty($images)) {
                        foreach ($images as $img) {
                            if ($img['is_primary']) {
                                $row['primary_image'] = $img['path'];
                                break;
                            }
                        }
                        if (empty($row['primary_image'])) {
                            $row['primary_image'] = $images[0]['path'];
                        }
                    }
                    
                    $response['property'] = $row;
                    $response['success'] = true;
                    $response['message'] = "Property fetched with " . count($images) . " images";
                } else {
                    $response['message'] = "Property not found or already booked";
                }
            } else {
                $response['message'] = "Property ID required";
            }
            
        } elseif ($action === 'book_property') {
            // Your original code - unchanged
            $userEmail = $_POST['user_email'] ?? '';
            $propertyId = intval($_POST['property_id']);
            $transactionId = $conn->real_escape_string($_POST['transaction_id'] ?? '');
            
            if (empty($userEmail)) {
                $response['message'] = "User email is required";
            } elseif (empty($transactionId)) {
                $response['message'] = "Transaction ID is required";
            } else {
                $conn->begin_transaction();
                
                try {
                    $checkSql = "SELECT id, title FROM properties WHERE id = ? AND status = 'published' AND is_booked = 0";
                    $stmt = $conn->prepare($checkSql);
                    $stmt->bind_param("i", $propertyId);
                    $stmt->execute();
                    $checkResult = $stmt->get_result();
                    
                    if ($checkResult && $checkResult->num_rows > 0) {
                        $updateSql = "UPDATE properties SET is_booked = 1, status = 'booked' WHERE id = ?";
                        $stmt = $conn->prepare($updateSql);
                        $stmt->bind_param("i", $propertyId);
                        
                        if ($stmt->execute()) {
                            $insertSql = "INSERT INTO booked (user_email, property_id, transaction_id, booked_at) VALUES (?, ?, ?, NOW())";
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
                } finally {
                    if (isset($stmt)) $stmt->close();
                }
            }
            
        } elseif ($action === 'add_to_wishlist') {
            // Your original code - unchanged
            $userEmail = $_POST['user_email'] ?? '';
            $propertyId = intval($_POST['property_id']);
            
            if (empty($userEmail)) {
                $response['message'] = "User email is required";
            } else {
                $checkSql = "SELECT id FROM wishlist WHERE user_email = ? AND property_id = ?";
                $stmt = $conn->prepare($checkSql);
                $stmt->bind_param("si", $userEmail, $propertyId);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $response['message'] = "Property already in your wishlist";
                } else {
                    $insertSql = "INSERT INTO wishlist (user_email, property_id, added_at) VALUES (?, ?, NOW())";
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
            // Your original code - unchanged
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