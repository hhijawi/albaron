<?php

/**
 * @file
 * Admin-manageable content for Al-Baron + the "Site Manager" role.
 *
 * Turns what used to be hard-coded or folder-based into editable content:
 * - Product: stone image + project reference image upload fields.
 * - Exhibition (new content type): name, location, order, optional photos.
 * - Cladding style (new content type): name, order, photos.
 * - Finish (taxonomy): swatch image; replaced with the catalogue's 8 finishes.
 * Existing theme-folder images are copied into the new fields once.
 *
 * Idempotent: only fills empty fields / creates missing items.
 * Run: ddev drush php:script scripts/setup_admin.php
 */

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Term;
use Drupal\user\Entity\Role;

$etm = \Drupal::entityTypeManager();
$fs = \Drupal::service('file_system');
$ctm = \Drupal::service('content_translation.manager');
$theme_dir = DRUPAL_ROOT . '/' . \Drupal::service('extension.list.theme')->getPath('albaron') . '/images';

$image_settings = static fn (string $dir) => [
  'file_extensions' => 'png jpg jpeg webp',
  'file_directory' => $dir,
  'alt_field' => TRUE,
  'alt_field_required' => FALSE,
  'max_filesize' => '20 MB',
];

/** Ensure a field storage + instance. */
$field = static function (string $entity, string $bundle, string $name, string $type, string $label, int $cardinality = 1, array $settings = [], bool $translatable = FALSE, string $description = ''): void {
  if (!FieldStorageConfig::loadByName($entity, $name)) {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => $entity,
      'type' => $type,
      'cardinality' => $cardinality,
    ])->save();
  }
  if (!FieldConfig::loadByName($entity, $bundle, $name)) {
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => $entity,
      'bundle' => $bundle,
      'label' => $label,
      'description' => $description,
      'settings' => $settings,
      'translatable' => $translatable,
    ])->save();
    print "Field: $entity.$bundle.$name\n";
  }
};

/** Copy a theme image into public:// and return a file entity id. */
$import_file = static function (string $path, string $dir) use ($fs): ?int {
  if (!is_file($path)) {
    return NULL;
  }
  $dest = "public://$dir";
  $fs->prepareDirectory($dest, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
  $uri = $fs->copy($path, $dest . '/' . basename($path), FileExists::Rename);
  $file = File::create(['uri' => $uri, 'status' => 1]);
  $file->save();
  return (int) $file->id();
};

/** First image named <name>.<ext> in a folder. */
$find = static function (string $dir, string $name): ?string {
  foreach (['webp', 'jpg', 'jpeg', 'png'] as $ext) {
    if (is_file("$dir/$name.$ext")) {
      return "$dir/$name.$ext";
    }
  }
  return NULL;
};

/** All images in a folder, sorted. */
$all_images = static function (string $dir): array {
  $files = glob("$dir/*.{webp,jpg,jpeg,png}", GLOB_BRACE) ?: [];
  sort($files);
  return $files;
};

// ---------------------------------------------------------------------------
// 1. Content types.
// ---------------------------------------------------------------------------
foreach ([
  'exhibition' => ['Exhibition', 'A trade exhibition Al-Baron takes part in (About Us page).'],
  'cladding' => ['Cladding style', 'An exterior cladding style in the Signature Collection (Products page).'],
] as $type => [$name, $desc]) {
  if (!NodeType::load($type)) {
    NodeType::create(['type' => $type, 'name' => $name, 'description' => $desc, 'new_revision' => TRUE, 'display_submitted' => FALSE])->save();
    print "Content type: $type\n";
  }
  $ctm->setEnabled('node', $type, TRUE);
}

// ---------------------------------------------------------------------------
// 2. Fields.
// ---------------------------------------------------------------------------
$field('node', 'product', 'field_stone_image', 'image', 'Stone image', 1, $image_settings('products'), FALSE, 'The stone texture shown at the top of the product page and on its card.');
$field('node', 'product', 'field_project_image', 'image', 'Project reference image', 1, $image_settings('products'), FALSE, 'Quarry products only: the "Project reference" photo.');
$field('node', 'exhibition', 'field_location', 'string', 'Location', 1, [], TRUE, 'City and country, e.g. "Dubai, UAE".');
$field('node', 'exhibition', 'field_catalog_order', 'integer', 'Order', 1, [], FALSE, 'Lower numbers appear first.');
$field('node', 'exhibition', 'field_photos', 'image', 'Photos', -1, $image_settings('exhibitions'), FALSE, 'Optional stand photos; shown in the exhibitions gallery on About Us.');
$field('node', 'cladding', 'field_catalog_order', 'integer', 'Order', 1, [], FALSE, 'Lower numbers appear first.');
$field('node', 'cladding', 'field_photos', 'image', 'Photos', -1, $image_settings('cladding'), FALSE, 'The first photo is shown large.');
$field('taxonomy_term', 'finish', 'field_swatch', 'image', 'Swatch image', 1, $image_settings('finishes'), FALSE, 'Shown in the Finishes section of the Products page.');

$summary = FieldConfig::loadByName('node', 'product', 'field_summary');
$summary?->setLabel('Description')->setDescription('Imported products: the short description shown next to the specifications.')->save();
FieldConfig::loadByName('node', 'product', 'field_origin')?->setRequired(TRUE)->save();

// ---------------------------------------------------------------------------
// 3. Clean, ordered edit forms.
// ---------------------------------------------------------------------------
$forms = [
  'node.product.default' => [
    'title' => ['string_textfield', 0],
    'field_origin' => ['options_select', 1],
    'field_stone_image' => ['image_image', 2],
    'field_project_image' => ['image_image', 3],
    'field_summary' => ['string_textarea', 4],
    'field_uses' => ['options_buttons', 5],
    'field_cut_to_size' => ['boolean_checkbox', 6],
    'field_finish_options' => ['options_buttons', 7],
    'field_spec_water' => ['string_textfield', 8],
    'field_spec_gravity' => ['string_textfield', 9],
    'field_spec_comp_dry' => ['string_textfield', 10],
    'field_spec_comp_wet' => ['string_textfield', 11],
    'field_spec_flexural' => ['string_textfield', 12],
    'field_spec_groove' => ['string_textfield', 13],
    'field_catalog_order' => ['number', 14],
    'field_featured' => ['boolean_checkbox', 15],
    'langcode' => ['language_select', 16],
    'status' => ['boolean_checkbox', 20],
  ],
  'node.exhibition.default' => [
    'title' => ['string_textfield', 0],
    'field_location' => ['string_textfield', 1],
    'field_catalog_order' => ['number', 2],
    'field_photos' => ['image_image', 3],
    'langcode' => ['language_select', 4],
    'status' => ['boolean_checkbox', 20],
  ],
  'node.cladding.default' => [
    'title' => ['string_textfield', 0],
    'field_photos' => ['image_image', 1],
    'field_catalog_order' => ['number', 2],
    'langcode' => ['language_select', 3],
    'status' => ['boolean_checkbox', 20],
  ],
  'taxonomy_term.finish.default' => [
    'name' => ['string_textfield', 0],
    'field_swatch' => ['image_image', 1],
    'langcode' => ['language_select', 2],
    'status' => ['boolean_checkbox', 20],
  ],
];
foreach ($forms as $id => $components) {
  [$entity, $bundle] = explode('.', $id);
  $display = EntityFormDisplay::load($id) ?? EntityFormDisplay::create(['targetEntityType' => $entity, 'bundle' => $bundle, 'mode' => 'default', 'status' => TRUE]);
  foreach (array_keys($display->getComponents()) as $name) {
    if (!isset($components[$name]) && !in_array($name, ['translation', 'path', 'url_redirects'], TRUE)) {
      $display->removeComponent($name);
    }
  }
  foreach ($components as $name => [$widget, $weight]) {
    $settings = $widget === 'image_image' ? ['preview_image_style' => 'medium', 'progress_indicator' => 'throbber'] : [];
    $display->setComponent($name, ['type' => $widget, 'weight' => $weight, 'settings' => $settings]);
  }
  $display->save();
}
print "Edit forms configured.\n";

// ---------------------------------------------------------------------------
// 4. Data: product images.
// ---------------------------------------------------------------------------
$node_storage = $etm->getStorage('node');
foreach ($node_storage->loadByProperties(['type' => 'product']) as $product) {
  $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($product->getUntranslated()->label())), '-');
  $changed = FALSE;
  foreach (['field_stone_image' => 'stone', 'field_project_image' => 'project'] as $f => $name) {
    if ($product->get($f)->isEmpty() && ($src = $find("$theme_dir/products/$slug", $name)) && ($fid = $import_file($src, 'products'))) {
      $product->set($f, ['target_id' => $fid, 'alt' => $product->getUntranslated()->label()]);
      $changed = TRUE;
    }
  }
  if ($changed) {
    $product->save();
    print 'Product images: ' . $product->label() . "\n";
  }
}

// ---------------------------------------------------------------------------
// 5. Data: exhibitions (EN + AR).
// ---------------------------------------------------------------------------
if (!$node_storage->loadByProperties(['type' => 'exhibition'])) {
  $exhibitions = [
    ['The Big 5 Exhibition', 'Dubai, UAE', 'معرض الخمس الكبار', 'دبي، الإمارات العربية المتحدة'],
    ['Baghdad International Fair', 'Iraq', 'معرض بغداد الدولي', 'العراق'],
    ['Jordan Build Exhibition', 'Jordan', 'معرض الأردن للبناء', 'الأردن'],
    ['Izmir Stone & Marble Fair', 'Türkiye', 'معرض إزمير للحجر والرخام', 'تركيا'],
    ['Verona Exhibition', 'Italy', 'معرض فيرونا', 'إيطاليا'],
  ];
  $stand_photos = $all_images("$theme_dir/about");
  $stand_photos = array_values(array_filter($stand_photos, static fn ($p) => str_contains(basename($p), 'exhibition-')));
  foreach ($exhibitions as $i => [$en, $place, $ar, $ar_place]) {
    $photos = [];
    // The catalogue's 4 stand photos are not tied to a show: keep them on the first one.
    if ($i === 0) {
      foreach ($stand_photos as $p) {
        if ($fid = $import_file($p, 'exhibitions')) {
          $photos[] = ['target_id' => $fid, 'alt' => $en];
        }
      }
    }
    $node = Node::create(['type' => 'exhibition', 'title' => $en, 'langcode' => 'en', 'status' => 1, 'field_location' => $place, 'field_catalog_order' => $i + 1, 'field_photos' => $photos]);
    $node->save();
    $node->addTranslation('ar', ['title' => $ar, 'field_location' => $ar_place, 'status' => 1])->save();
    print "Exhibition: $en\n";
  }
}

// ---------------------------------------------------------------------------
// 6. Data: cladding styles.
// ---------------------------------------------------------------------------
if (!$node_storage->loadByProperties(['type' => 'cladding'])) {
  $styles = ['crazy-art' => 'Crazy Art', 'veneer' => 'Veneer', 'civiva' => 'Civiva', 'al-baron-storm' => 'Al Baron Storm'];
  $i = 0;
  foreach ($styles as $slug => $name) {
    $photos = [];
    foreach ($all_images("$theme_dir/products/_cladding/$slug") as $p) {
      if ($fid = $import_file($p, 'cladding')) {
        $photos[] = ['target_id' => $fid, 'alt' => $name];
      }
    }
    Node::create(['type' => 'cladding', 'title' => $name, 'langcode' => 'en', 'status' => 1, 'field_catalog_order' => ++$i, 'field_photos' => $photos])->save();
    print "Cladding style: $name (" . count($photos) . " photos)\n";
  }
}

// ---------------------------------------------------------------------------
// 7. Data: finishes (replace the old placeholder terms with the catalogue's 8).
// ---------------------------------------------------------------------------
$term_storage = $etm->getStorage('taxonomy_term');
$finishes = ['brushed' => 'Brushed', 'bush-hammered' => 'Bush-hammered', 'furrowed' => 'Furrowed', 'maat' => 'Maat', 'polished' => 'Polished', 'rough-chiseled' => 'Rough-chiseled', 'scratched' => 'Scratched', 'tabbouzeh' => 'Tabbouzeh'];
$existing = $term_storage->loadByProperties(['vid' => 'finish']);
$has_swatches = array_filter($existing, static fn ($t) => $t->hasField('field_swatch') && !$t->get('field_swatch')->isEmpty());
if (!$has_swatches) {
  if ($existing) {
    $term_storage->delete($existing);
    print 'Removed ' . count($existing) . " old finish terms\n";
  }
  $w = 0;
  foreach ($finishes as $slug => $name) {
    $values = ['vid' => 'finish', 'name' => $name, 'langcode' => 'en', 'weight' => $w++];
    if (($src = $find("$theme_dir/products/_finishes", $slug)) && ($fid = $import_file($src, 'finishes'))) {
      $values['field_swatch'] = ['target_id' => $fid, 'alt' => $name];
    }
    Term::create($values)->save();
    print "Finish: $name\n";
  }
}

// ---------------------------------------------------------------------------
// 8. Site Manager role: content only.
// ---------------------------------------------------------------------------
$role = Role::load('site_manager') ?? Role::create(['id' => 'site_manager', 'label' => 'Site Manager']);
// Everything is managed from the custom dashboard; Drupal's own admin
// screens (content/media/taxonomy overviews, toolbar, edit pencils) are not
// needed and stay unreachable for this role.
$wanted = [
  'access albaron dashboard', 'view the administration theme',
  'access content', 'view own unpublished content',
  'create terms in finish', 'edit terms in finish', 'delete terms in finish',
  'translate any entity', 'create content translations', 'update content translations', 'delete content translations',
  'view media', 'create image media', 'edit any image media', 'delete any image media',
  'use text format basic_html',
];
$unwanted = [
  'access administration pages', 'access toolbar', 'access content overview', 'access taxonomy overview',
  'access media overview', 'access contextual links', 'view all revisions', 'revert all revisions', 'access user profiles',
];
foreach (['news', 'product', 'project', 'exhibition', 'cladding'] as $type) {
  foreach (['create %s content', 'edit any %s content', 'delete any %s content', 'edit own %s content', 'delete own %s content'] as $pattern) {
    $wanted[] = sprintf($pattern, $type);
  }
  foreach (['view %s revisions', 'revert %s revisions'] as $pattern) {
    $unwanted[] = sprintf($pattern, $type);
  }
}
$available = array_keys(\Drupal::service('user.permissions')->getPermissions());
foreach (array_intersect($wanted, $available) as $permission) {
  $role->grantPermission($permission);
}
foreach ($unwanted as $permission) {
  if ($role->hasPermission($permission)) {
    $role->revokePermission($permission);
  }
}
$role->save();
print 'Site Manager role: ' . count($role->getPermissions()) . " permissions\n";

// ---------------------------------------------------------------------------
// 9. Image styles for uploaded images (resized, WebP).
// ---------------------------------------------------------------------------
foreach (['content_large' => ['Content large', 1920], 'content_card' => ['Content card', 900]] as $name => [$label, $width]) {
  $style = \Drupal\image\Entity\ImageStyle::load($name) ?? \Drupal\image\Entity\ImageStyle::create(['name' => $name, 'label' => $label]);
  foreach ($style->getEffects() as $effect) {
    $style->deleteImageEffect($effect);
  }
  $style->addImageEffect(['id' => 'image_scale', 'data' => ['width' => $width, 'height' => NULL, 'upscale' => FALSE]]);
  $style->addImageEffect(['id' => 'image_convert', 'data' => ['extension' => 'webp']]);
  $style->save();
}

// ---------------------------------------------------------------------------
// 11. Arabic labels for the admin forms (config translations).
// ---------------------------------------------------------------------------
$ar_config = [
  'node.type.product' => ['name' => 'منتج', 'description' => 'حجر من محاجرنا أو حجر مستورد ضمن كتالوج التصدير.'],
  'node.type.news' => ['name' => 'خبر'],
  'node.type.project' => ['name' => 'مشروع'],
  'node.type.exhibition' => ['name' => 'معرض', 'description' => 'معرض تجاري تشارك فيه البارون (صفحة من نحن).'],
  'node.type.cladding' => ['name' => 'نمط كسوة', 'description' => 'نمط من أحجار الكسوة الخارجية في المجموعة المميّزة (صفحة المنتجات).'],
  'node.type.page' => ['name' => 'صفحة'],
  'taxonomy.vocabulary.finish' => ['name' => 'التشطيبات'],
  'field.field.node.product.field_origin' => ['label' => 'قسم الكتالوج'],
  'field.field.node.product.field_stone_image' => ['label' => 'صورة الحجر', 'description' => 'صورة الحجر في أعلى صفحة المنتج وعلى بطاقته.'],
  'field.field.node.product.field_project_image' => ['label' => 'صورة المشروع المرجعي', 'description' => 'لمنتجات المحاجر فقط: صورة «مشروع مرجعي».'],
  'field.field.node.product.field_summary' => ['label' => 'الوصف', 'description' => 'للمنتجات المستوردة: الوصف القصير بجانب المواصفات.'],
  'field.field.node.product.field_uses' => ['label' => 'مجالات الاستخدام'],
  'field.field.node.product.field_cut_to_size' => ['label' => 'قصّ حسب المقاس'],
  'field.field.node.product.field_finish_options' => ['label' => 'التشطيبات'],
  'field.field.node.product.field_spec_water' => ['label' => 'امتصاص الماء (%)'],
  'field.field.node.product.field_spec_gravity' => ['label' => 'الكثافة النوعية'],
  'field.field.node.product.field_spec_comp_dry' => ['label' => 'مقاومة الضغط (جاف)، ميغاباسكال'],
  'field.field.node.product.field_spec_comp_wet' => ['label' => 'مقاومة الضغط (رطب)، ميغاباسكال'],
  'field.field.node.product.field_spec_flexural' => ['label' => 'مقاومة الانحناء (ميغاباسكال)'],
  'field.field.node.product.field_spec_groove' => ['label' => 'طول أخدود التآكل (مم)'],
  'field.field.node.product.field_catalog_order' => ['label' => 'الترتيب'],
  'field.field.node.product.field_featured' => ['label' => 'مميّز في الصفحة الرئيسية'],
  'field.field.node.exhibition.field_location' => ['label' => 'الموقع', 'description' => 'المدينة والدولة، مثل «دبي، الإمارات العربية المتحدة».'],
  'field.field.node.exhibition.field_catalog_order' => ['label' => 'الترتيب', 'description' => 'الأرقام الأصغر تظهر أولاً.'],
  'field.field.node.exhibition.field_photos' => ['label' => 'الصور', 'description' => 'صور اختيارية للجناح تظهر في معرض صور صفحة من نحن.'],
  'field.field.node.cladding.field_catalog_order' => ['label' => 'الترتيب', 'description' => 'الأرقام الأصغر تظهر أولاً.'],
  'field.field.node.cladding.field_photos' => ['label' => 'الصور', 'description' => 'الصورة الأولى تظهر بحجم كبير.'],
  'field.field.taxonomy_term.finish.field_swatch' => ['label' => 'صورة العيّنة', 'description' => 'تظهر في قسم التشطيبات بصفحة المنتجات.'],
  'field.storage.node.field_origin' => ['settings' => ['allowed_values' => [['label' => 'منتجات محاجرنا'], ['label' => 'المنتجات المستوردة']]]],
  'field.storage.node.field_finish_options' => ['settings' => ['allowed_values' => [['label' => 'مطبّة'], ['label' => 'مصقول'], ['label' => 'طبزة']]]],
  'field.storage.node.field_uses' => ['settings' => ['allowed_values' => [['label' => 'الأرضيات'], ['label' => 'تلبيس الجدران'], ['label' => 'الدرج'], ['label' => 'أسطح المطبخ']]]],
];
$language_manager = \Drupal::languageManager();
foreach ($ar_config as $name => $values) {
  if (\Drupal::configFactory()->get($name)->isNew()) {
    continue;
  }
  $override = $language_manager->getLanguageConfigOverride('ar', $name);
  foreach ($values as $key => $value) {
    $override->set($key, $value);
  }
  $override->save();
}
print "Arabic admin labels saved.\n";

// ---------------------------------------------------------------------------
// 12. Al-Baron admin theme (replaces Gin) + its blocks.
// ---------------------------------------------------------------------------
\Drupal::service('theme_installer')->install(['albaron_admin']);
\Drupal::configFactory()->getEditable('system.theme')->set('admin', 'albaron_admin')->save();
$block_storage = $etm->getStorage('block');
foreach ($block_storage->loadByProperties(['theme' => 'albaron_admin']) as $existing_block) {
  $existing_block->delete();
}
$admin_blocks = [
  'albaron_admin_breadcrumbs' => ['system_breadcrumb_block', 'breadcrumb', 0, []],
  'albaron_admin_page_title' => ['page_title_block', 'header', -30, []],
  'albaron_admin_primary_local_tasks' => ['local_tasks_block', 'header', 0, ['primary' => TRUE, 'secondary' => FALSE]],
  'albaron_admin_secondary_local_tasks' => ['local_tasks_block', 'pre_content', 0, ['primary' => FALSE, 'secondary' => TRUE]],
  'albaron_admin_messages' => ['system_messages_block', 'highlighted', 0, []],
  'albaron_admin_help' => ['help_block', 'help', 0, []],
  'albaron_admin_local_actions' => ['local_actions_block', 'content', -10, []],
  'albaron_admin_content' => ['system_main_block', 'content', 0, []],
];
foreach ($admin_blocks as $id => [$plugin, $region, $weight, $settings]) {
  $block_storage->create([
    'id' => $id,
    'theme' => 'albaron_admin',
    'region' => $region,
    'plugin' => $plugin,
    'weight' => $weight,
    'settings' => ['label' => $id, 'label_display' => '0'] + $settings,
  ])->save();
}
print "Admin theme: albaron_admin\n";

drupal_flush_all_caches();
print "Admin content ready.\n";

// ---------------------------------------------------------------------------
// No admin UI on the public site: tabs (View/Edit/Delete/Translate…), local
// actions and help stay in the admin dashboard only.
// ---------------------------------------------------------------------------
foreach (['albaron_local_tasks', 'albaron_primary_local_tasks', 'albaron_secondary_local_tasks', 'albaron_primary_admin_actions', 'albaron_help'] as $block_id) {
  if (($block = \Drupal\block\Entity\Block::load($block_id)) && $block->status()) {
    $block->disable()->save();
    print "Frontend admin block disabled: $block_id\n";
  }
}

