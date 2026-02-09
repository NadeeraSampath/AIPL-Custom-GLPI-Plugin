<?php
// 0. Define this as an AJAX request (Prevents HTML headers)
define('GLPI_AJAX', 1);

// 1. Load GLPI Core
include ("../../../inc/includes.php");

// 2. Set Headers to force JSON response
header('Content-Type: application/json; charset=UTF-8'');

// 3. Security Check
Session::checkLoginUser();

// 4. Get Raw Input (Crucial for JSON)
$raw_input = file_get_contents('php://input');
$input = json_decode($raw_input, true);

// Debug: If input is empty, stop here
if (!$input) {
    echo json_encode(['success' => false, 'message' => 'No JSON data received']);
    exit;
}

$mode = $input['mode'];
$target_user_id = $input['target_user_id'];
$target_loc_id = $input['target_loc_id'];
$assets = $input['assets'];

global $DB;
$success = true;
$errors = [];

// 5. Logic: Define Values
if ($mode === 'handover') {
    // Giving to User
    $new_loc = $target_loc_id;
    $new_user = $target_user_id;
} else {
    // Returning to IT
    $new_loc = 23; // IT Location ID
    $new_user = 0; // 0 usually means "No User" in GLPI
}

// 6. Security Map (Prevents SQL Injection)
$table_map = [
    'Computer' => 'glpi_computers',
    'Laptop' => 'glpi_computers',
    'Monitor' => 'glpi_monitors',
    'NetworkEquipment' => 'glpi_networkequipments',
    'Printer' => 'glpi_printers',
    'Peripheral' => 'glpi_peripherals'
];

// 7. Loop and Update
foreach ($assets as $asset) {
    $type = $asset['type'];
    $id = $asset['id'];
    
    if(isset($table_map[$type])) {
        $table = $table_map[$type];
        
        // Use Standard SQL Update for maximum compatibility
        $query = "UPDATE $table 
                  SET locations_id = '$new_loc', users_id = '$new_user' 
                  WHERE id = '$id'";
        
        if (!$DB->query($query)) {
            $success = false;
            $errors[] = "Failed to update ID $id in $table. SQL Error: " . $DB->error();
        }
    }
}

// 8. Return Result
echo json_encode(['success' => $success, 'errors' => $errors]);
?>