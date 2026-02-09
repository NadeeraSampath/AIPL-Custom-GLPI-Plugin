<?php
// plugins/transferform/setup.php

function plugin_init_transferform() {
   global $PLUGIN_HOOKS;

   //$PLUGIN_HOOKS['csrf_compliant']['transferform'] = true;
   $PLUGIN_HOOKS['redefine_menus']['transferform'] = 'plugin_transferform_redefine_menus';
}

function plugin_version_transferform() {
   return [
      'name'           => 'Transfer Form',
      'version'        => '1.0.4',
      'author'         => 'Nadeera Sampath Wijekoon',
      'license'        => 'GPLv2+',
      'requirements'   => ['glpi' => ['min' => '10.0.0']]
   ];
}
