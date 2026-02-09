<?php
include ("../../../inc/includes.php");
header('Content-Type: application/json');
Session::checkLoginUser();

$type = $_GET['type'] ?? 'Computer';
$input = $_GET['input'] ?? ''; // We now accept a single 'input' that could be ID or Serial

// Map dropdown values to DB tables
$table_map = [
    'Computer' => ['table' => 'glpi_computers', 'model_table' => 'glpi_computermodels', 'fk' => 'computermodels_id'],
    'Laptop'   => ['table' => 'glpi_computers', 'model_table' => 'glpi_computermodels', 'fk' => 'computermodels_id'],
    'Monitor'  => ['table' => 'glpi_monitors', 'model_table' => 'glpi_monitormodels', 'fk' => 'monitormodels_id'],
    'NetworkEquipment' => ['table' => 'glpi_networkequipments', 'model_table' => 'glpi_networkequipmentmodels', 'fk' => 'networkequipmentmodels_id'],
    'Printer'  => ['table' => 'glpi_printers', 'model_table' => 'glpi_printermodels', 'fk' => 'printermodels_id'],
    'Peripheral' => ['table' => 'glpi_peripherals', 'model_table' => 'glpi_peripheralmodels', 'fk' => 'peripheralmodels_id'],
];

if (!isset($table_map[$type]) || empty($input)) { die(json_encode(['found' => false])); }

$info = $table_map[$type];
$table = $info['table'];
$model_table = $info['model_table'];
$fk = $info['fk'];

global $DB;

// Query: Check if Input matches Name OR Serial
$iterator = $DB->request([
    'SELECT' => ["$table.id", "$table.name", "$table.serial", "$table.otherserial", "$model_table.name AS model"],
    'FROM'   => $table,
    'LEFT JOIN' => [$model_table => ['FKEY' => [$table => $fk, $model_table => 'id']]],
    'WHERE'  => [
        'OR' => [
            "$table.name" => $input,
            "$table.serial" => $input
        ]
    ]
]);

if (count($iterator)) {
    $row = $iterator->current();
    echo json_encode([
        'found' => true,
        'id' => $row['id'],
        'name' => $row['name'], // GLPI ID
        'serial' => $row['serial'],
        'otherserial' => $row['otherserial'], // FA ID
        'model' => $row['model']
    ]);
} else {
    echo json_encode(['found' => false]);
}