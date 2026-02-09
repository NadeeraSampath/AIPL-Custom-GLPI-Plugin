<?php
// plugins/transferform/hook.php

function plugin_transferform_install() { return true; }
function plugin_transferform_uninstall() { return true; }

function plugin_transferform_redefine_menus($menu) {
   if (isset($menu['assets']['content'])) {
      $new_item = [
         'transferform' => [
            'title' => 'Transfer Form',
            'page'  => '/plugins/transferform/front/index.php',
            'icon'  => 'fas fa-exchange-alt',
         ]
      ];
      
      // Merge new item at the beginning of the existing content array
      $menu['assets']['content'] = $new_item + $menu['assets']['content'];
   }
   return $menu;
}