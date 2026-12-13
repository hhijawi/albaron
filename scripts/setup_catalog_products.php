<?php

/**
 * @file
 * Catalogue products (Canva catalogue pages 9–21 and 23–27), EN + AR.
 *
 * - Adds catalogue fields to Product: origin (quarry/imported), the six
 *   technical results, "where it works" uses, cut-to-size, finish options and
 *   catalogue order.
 * - Replaces every existing product with the 18 catalogue products.
 *
 * Images are not stored on the nodes: the theme reads them from
 * web/themes/custom/albaron/images/products/<slug>/ (see README.txt there).
 *
 * Idempotent: products are deleted and recreated on every run.
 * Run: ddev drush php:script scripts/setup_catalog_products.php
 */

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;

$etm = \Drupal::entityTypeManager();
$node_storage = $etm->getStorage('node');

// ---------------------------------------------------------------------------
// 1. Fields.
// ---------------------------------------------------------------------------
$fields = [
  'field_origin' => ['list_string', 'Catalogue section', 1, ['allowed_values' => ['quarry' => 'Our Quarry Products', 'imported' => 'Imported Products']]],
  'field_spec_water' => ['string', 'Water absorption (%)', 1, ['max_length' => 32]],
  'field_spec_gravity' => ['string', 'Specific Gravity', 1, ['max_length' => 32]],
  'field_spec_comp_dry' => ['string', 'Compressive strength (Dry), MPa', 1, ['max_length' => 32]],
  'field_spec_comp_wet' => ['string', 'Compressive strength (Wet), MPa', 1, ['max_length' => 32]],
  'field_spec_flexural' => ['string', 'Flexural Strength (MPa)', 1, ['max_length' => 32]],
  'field_spec_groove' => ['string', 'Groove Length (mm)', 1, ['max_length' => 32]],
  'field_uses' => ['list_string', 'Where it works', -1, ['allowed_values' => ['floors' => 'Floors', 'wall_cladding' => 'Wall cladding', 'stairs' => 'Stairs', 'kitchen_top' => 'Kitchen top']]],
  'field_cut_to_size' => ['boolean', 'Cut to size', 1, []],
  'field_finish_options' => ['list_string', 'Finishes', -1, ['allowed_values' => ['bush_hammered' => 'Bush Hammered', 'polished' => 'Polished', 'tobbzeh' => 'Tobbzeh']]],
  'field_catalog_order' => ['integer', 'Catalogue order', 1, []],
];
$form = EntityFormDisplay::load('node.product.default');
$weight = 50;
foreach ($fields as $name => [$type, $label, $cardinality, $settings]) {
  if (!FieldStorageConfig::loadByName('node', $name)) {
    $storage_settings = in_array($type, ['list_string', 'string'], TRUE) ? $settings : [];
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'type' => $type,
      'cardinality' => $cardinality,
      'settings' => $storage_settings,
    ])->save();
  }
  if (!FieldConfig::loadByName('node', 'product', $name)) {
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'node',
      'bundle' => 'product',
      'label' => $label,
      // Technical data is language-neutral: Arabic shares the English values.
      'translatable' => FALSE,
    ])->save();
    print "Field created: product.$name\n";
  }
  $widget = match ($type) {
    'list_string' => $cardinality === 1 ? 'options_select' : 'options_buttons',
    'boolean' => 'boolean_checkbox',
    'integer' => 'number',
    default => 'string_textfield',
  };
  $form?->setComponent($name, ['type' => $widget, 'weight' => $weight++]);
}
$form?->save();

$summary = FieldConfig::loadByName('node', 'product', 'field_summary');
if ($summary && !$summary->isTranslatable()) {
  $summary->setTranslatable(TRUE)->save();
}

// ---------------------------------------------------------------------------
// 2. Catalogue data.
//    [title, origin, [water, gravity, dry, wet, flexural, groove], uses,
//     cut to size, finishes, EN description, AR description]
// ---------------------------------------------------------------------------
$all_uses = ['floors', 'wall_cladding', 'stairs'];
$products = [
  // Our Quarry Products (catalogue pages 9–21).
  ['Regal', 'quarry', ['0.27', '2.663', '96', '92.9', '5.4', '20.4'], $all_uses, TRUE],
  ['Sky Azure', 'quarry', ['0.71', '2.642', '103.8', '90', '8.33', '22.7'], $all_uses, TRUE],
  ['Al-Baron', 'quarry', ['1', '2.615', '76.5', '59', '7.12', '23.4'], [...$all_uses, 'kitchen_top'], TRUE],
  ['Oro', 'quarry', ['2.02', '2.475', '149.8', '110.2', '10.38', '22.3'], $all_uses, TRUE],
  ['Pero White', 'quarry', ['0.3', '2.664', '112.2', '96.6', '8.07', '23.8'], [...$all_uses, 'kitchen_top'], TRUE],
  ['Pero Crema', 'quarry', ['1.68', '2.552', '106.4', '78.5', '7.01', '26'], $all_uses, TRUE],
  ['Marvon', 'quarry', ['0.9', '2.62', '126.3', '87', '6.78', '20.8'], $all_uses, TRUE],
  ['Hujja', 'quarry', ['0.66', '2.637', '150.6', '153.1', '8.55', '21.8'], $all_uses, TRUE],
  ['Mid Night', 'quarry', ['1.08', '2.626', '186.2', '180.8', '10.68', '19.3'], $all_uses, TRUE],
  ['Golden Shell', 'quarry', ['2.5', '2.542', '139.7', '135.1', '9.16', '22.4'], $all_uses, TRUE],
  ['Viva', 'quarry', ['0.38', '2.731', '216.5', '216.1', '21.09', '18.2'], $all_uses, TRUE],
  ['Mocha', 'quarry', ['0.27', '2.663', '96', '92.9', '5.4', '20.4'], $all_uses, TRUE],
  ['Carmel', 'quarry', ['2.95', '2.467', '104.2', '61.9', '9', '24.3'], $all_uses, TRUE],
  // Imported Products (catalogue pages 23–27).
  ['Basalt', 'imported', ['0.98', '2.856', '153', '', '16.8', ''], [], TRUE, ['bush_hammered', 'polished', 'tobbzeh'],
    'Dense dark volcanic stone with fine grain and lasting durability.',
    'حجر بركاني داكن كثيف بحبيبات ناعمة ومتانة عالية، مثالي للواجهات العصرية والأرضيات.'],
  ['Granite', 'imported', ['0.3', '2.63', '159', '', '14.6', ''], [...$all_uses, 'kitchen_top'], FALSE, [],
    'Hard speckled granite with a timeless look and great strength.',
    'غرانيت صلب منقط بمظهر كلاسيكي لا يموت وقوة تحمّل استثنائية.'],
  ['Omani', 'imported', ['0.63', '2.60', '161', '', '', ''], $all_uses, FALSE, [],
    'Soft sand-grey Omani stone, calm and refined for any space.',
    'حجر عُماني بلون رمادي رملي هادئ، أنيق لكل مساحة.'],
  ['Travertine', 'imported', ['0.89', '2.475', '90.7', '', '12.5', ''], $all_uses, FALSE, [],
    'Warm banded travertine with natural veining and character.',
    'ترافرتين دافئ بتدرجات طبيعية وعروق مميّزة تمنح المكان شخصية.'],
  ['King', 'imported', ['0.16', '2.69', '127.0', '', '23 – 24', ''], ['floors', 'stairs'], FALSE, [],
    'Soft beige marble with fine natural veining and a refined look.',
    'رخام بيج ناعم بعروق طبيعية دقيقة ومظهر راقٍ.'],
];

// ---------------------------------------------------------------------------
// 3. Replace existing products.
// ---------------------------------------------------------------------------
$old = $node_storage->loadByProperties(['type' => 'product']);
if ($old) {
  $media_ids = [];
  foreach ($old as $node) {
    foreach ($node->get('field_images') as $item) {
      $media_ids[] = $item->target_id;
    }
  }
  $node_storage->delete($old);
  if ($media_ids) {
    $media_storage = $etm->getStorage('media');
    $media_storage->delete($media_storage->loadMultiple($media_ids));
  }
  print 'Deleted ' . count($old) . " old product(s)\n";
}

$spec_fields = ['field_spec_water', 'field_spec_gravity', 'field_spec_comp_dry', 'field_spec_comp_wet', 'field_spec_flexural', 'field_spec_groove'];
foreach ($products as $order => $def) {
  [$title, $origin, $specs, $uses, $cut] = $def;
  $finishes = $def[5] ?? [];
  $values = [
    'type' => 'product',
    'title' => $title,
    'langcode' => 'en',
    'status' => 1,
    'field_origin' => $origin,
    'field_uses' => $uses,
    'field_cut_to_size' => $cut,
    'field_finish_options' => $finishes,
    'field_catalog_order' => $order + 1,
    'field_featured' => in_array($title, ['Regal', 'Sky Azure', 'Pero White'], TRUE),
    'field_summary' => $def[6] ?? NULL,
  ];
  foreach ($spec_fields as $i => $field) {
    $values[$field] = $specs[$i] !== '' ? $specs[$i] : NULL;
  }
  $node = Node::create($values);
  $node->save();
  $node->addTranslation('ar', [
    'title' => $title,
    'status' => 1,
    'field_summary' => $def[7] ?? NULL,
  ])->save();
  print "Product: $title ($origin)\n";
}

drupal_flush_all_caches();
print "Catalogue products ready.\n";
