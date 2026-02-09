<?php
// 1. Define context
define('GLPI_ROOT', '../../..');
include (GLPI_ROOT . "/inc/includes.php");

// 2. Set Headers
header('Content-Type: application/json; charset=UTF-8');

// 3. DEBUG: Comment this out temporarily to bypass session blocking
// Session::checkLoginUser(); 

// 4. Get Input
$raw_input = file_get_contents('php://input');
$input = json_decode($raw_input, true);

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

// 5. Logic
if ($mode === 'handover') {
    $new_loc = $target_loc_id;
    $new_user = $target_user_id;
} else {
    $new_loc = 23; 
    $new_user = 0; 
}

$table_map = [
    'Computer' => 'glpi_computers',
    'Laptop' => 'glpi_computers',
    'Monitor' => 'glpi_monitors',
    'NetworkEquipment' => 'glpi_networkequipments',
    'Printer' => 'glpi_printers',
    'Peripheral' => 'glpi_peripherals'
];

foreach ($assets as $asset) {
    $type = $asset['type'];
    $id = $asset['id'];
    
    if(isset($table_map[$type])) {
        $table = $table_map[$type];
        
        // Run Update
        $query = "UPDATE $table SET locations_id = '$new_loc', users_id = '$new_user' WHERE id = '$id'";
        
        if (!$DB->query($query)) {
            $success = false;
            $errors[] = "DB Error on ID $id: " . $DB->error();
        }
    }
}

echo json_encode(['success' => $success, 'errors' => $errors]);
?>