<?php
include ("../../../inc/includes.php");
header('Content-Type: application/json');
Session::checkLoginUser();

$epf = $_GET['epf'] ?? '';

global $DB;
// Query: Find user by name (EPF), join usertitles and locations
$iterator = $DB->request([
    'SELECT' => [
        'glpi_users.id', 
        'glpi_users.realname', 
        'glpi_users.firstname', 
        'glpi_users.registration_number', 
        'glpi_users.locations_id',
        'glpi_usertitles.name AS designation',
        'glpi_locations.building',
        'glpi_locations.state AS floor',
        'glpi_locations.name AS room'
    ],
    'FROM'   => 'glpi_users',
    'LEFT JOIN' => [
        'glpi_usertitles' => ['FKEY' => ['glpi_users' => 'usertitles_id', 'glpi_usertitles' => 'id']],
        'glpi_locations'  => ['FKEY' => ['glpi_users' => 'locations_id', 'glpi_locations' => 'id']]
    ],
    'WHERE'  => ['glpi_users.name' => $epf]
]);

if (count($iterator)) {
    $data = $iterator->current();
    echo json_encode([
        'found' => true,
        'id' => $data['id'],
        'fullname' => $data['realname'] . " " . $data['firstname'],
        'designation' => $data['designation'],
        'department' => $data['registration_number'],
        'location_id' => $data['locations_id'],
        'building' => $data['building'],
        'floor' => $data['floor'],
        'room' => $data['room']
    ]);
} else {
    echo json_encode(['found' => false]);
}