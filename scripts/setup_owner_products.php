<?php

/**
 * @file
 * Owner-approved products: the 8 Al-Baron stone types (EN + AR).
 *
 * The owner's 9 finishes become Finish filter terms. Finishes are assigned only
 * where the document supports it: the company's own Beit Fajjar stones (owner:
 * "Palestinian stone offered in a variety of finishes"), and Qishra (itself a
 * split-face product). Other stones await per-product data from the owner.
 *
 * Idempotent: deletes existing products (and their media) then recreates.
 * Run: ddev drush php:script scripts/setup_owner_products.php
 */

use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;

$etm = \Drupal::entityTypeManager();
$node_storage = $etm->getStorage('node');
$term_storage = $etm->getStorage('taxonomy_term');
$fs = \Drupal::service('file_system');

// Find or create a term; always set the owner's Arabic name.
$term = static function (string $vid, string $en, string $ar) use ($term_storage): int {
  $found = $term_storage->loadByProperties(['vid' => $vid, 'name' => $en]);
  $t = $found ? reset($found) : Term::create(['vid' => $vid, 'name' => $en, 'langcode' => 'en']);
  $t->save();
  if ($t->hasTranslation('ar')) {
    $t->getTranslation('ar')->set('name', $ar)->save();
  }
  else {
    $t->addTranslation('ar', ['name' => $ar])->save();
  }
  return (int) $t->id();
};

$make_media = static function (?string $src, string $alt) use ($fs): ?int {
  if (!$src || !file_exists($src)) {
    return NULL;
  }
  $dir = 'public://products';
  $fs->prepareDirectory($dir, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY);
  $uri = $fs->copy($src, $dir . '/' . basename($src), \Drupal\Core\File\FileExists::Replace);
  $file = File::create(['uri' => $uri, 'status' => 1]);
  $file->save();
  $media = Media::create([
    'bundle' => 'image',
    'name' => $alt,
    'field_media_image' => ['target_id' => $file->id(), 'alt' => $alt],
    'status' => 1,
  ]);
  $media->save();
  return (int) $media->id();
};

// Remove existing products and the media they own.
$ids = $node_storage->getQuery()->accessCheck(FALSE)->condition('type', 'product')->execute();
if ($ids) {
  $media_ids = [];
  foreach ($node_storage->loadMultiple($ids) as $old) {
    foreach ($old->get('field_images') as $item) {
      $media_ids[] = (int) $item->target_id;
    }
  }
  $node_storage->delete($node_storage->loadMultiple($ids));
  if ($media_ids) {
    $media_storage = $etm->getStorage('media');
    $media_storage->delete($media_storage->loadMultiple(array_unique($media_ids)));
  }
  print 'Deleted ' . count($ids) . " product(s)\n";
}

// Owner's finish list (section 5 of the document).
$finishes = [
  'Bush-hammered' => 'تلطيش',
  'Brushed' => 'فرشاية',
  'Pecked' => 'مسمسم',
  'Honed' => 'مط',
  'Polished' => 'مجلي',
  'Matabba' => 'مطبة',
  'Tabzeh' => 'طبزة',
  'Split-face' => 'قشرة',
  'Sandblasted' => 'مضروب رمل',
];
$finish_tids = [];
foreach ($finishes as $en => $ar) {
  $finish_tids[$en] = $term('finish', $en, $ar);
}
$all_finishes = array_values($finish_tids);

$limestone = $term('stone_family', 'Limestone', 'حجر جيري');
$basalt = $term('stone_family', 'Basalt', 'بازلت');
$white = $term('color', 'White', 'أبيض');
$cream = $term('color', 'Cream', 'كريمي');
$black = $term('color', 'Black', 'أسود');

// [EN, AR, code, family, colors, finishes, EN summary, AR summary]
$products = [
  ['Beit Fajjar White Stone', 'حجر أبيض بيت فجار', 'AB-BF-01', $limestone, [$white], $all_finishes,
    'White Palestinian stone from Al-Baron’s own quarries in Beit Fajjar, available in a range of finishes and custom sizes.',
    'حجر فلسطيني أبيض من محاجر البارون الخاصة في بيت فجار، متوفر بتشطيبات متنوعة ومقاسات حسب الطلب.'],
  ['Beit Fajjar Cream Stone', 'حجر كريمي بيت فجار', 'AB-BF-02', $limestone, [$cream], $all_finishes,
    'Cream Palestinian stone from Al-Baron’s own quarries in Beit Fajjar, available in a range of finishes and custom sizes.',
    'حجر فلسطيني كريمي من محاجر البارون الخاصة في بيت فجار، متوفر بتشطيبات متنوعة ومقاسات حسب الطلب.'],
  ['Beit Fajjar Marawi Stone', 'حجر مراوي بيت فجار', 'AB-BF-03', $limestone, [], $all_finishes,
    'Marawi Palestinian stone from Al-Baron’s own quarries in Beit Fajjar, available in a range of finishes and custom sizes.',
    'حجر مراوي فلسطيني من محاجر البارون الخاصة في بيت فجار، متوفر بتشطيبات متنوعة ومقاسات حسب الطلب.'],
  ['Black Basalt Stone', 'حجر بازلت أسود', 'AB-BS-04', $basalt, [$black], [],
    'Black basalt stone supplied by Al-Baron, with sizes and specifications on request.',
    'حجر بازلت أسود من البارون، بمقاسات ومواصفات حسب الطلب.'],
  ['Birzeit Stone', 'حجر بيرزيت', 'AB-BZ-05', $limestone, [], [],
    'Birzeit Palestinian stone supplied by Al-Baron, with sizes and specifications on request.',
    'حجر بيرزيت الفلسطيني من البارون، بمقاسات ومواصفات حسب الطلب.'],
  ['Kaakouli Stone', 'حجر كعكولي', 'AB-KK-06', $limestone, [], [],
    'Kaakouli Palestinian stone supplied by Al-Baron, with sizes and specifications on request.',
    'حجر كعكولي فلسطيني من البارون، بمقاسات ومواصفات حسب الطلب.'],
  ['Talyani Stone', 'حجر طلياني', 'AB-TL-07', $limestone, [], [],
    'Talyani Palestinian stone supplied by Al-Baron, with sizes and specifications on request.',
    'حجر طلياني فلسطيني من البارون، بمقاسات ومواصفات حسب الطلب.'],
  ['Qishra Split-Face Stone', 'قشرة', 'AB-QS-08', $limestone, [], [$finish_tids['Split-face']],
    'Qishra split-face Palestinian stone with a natural broken surface, supplied by Al-Baron.',
    'حجر قشرة فلسطيني بوجه طبيعي مكسور من البارون.'],
];

$images = glob('/var/www/html/_source-assets/images/*.jpg') ?: [];
sort($images);

$refs = static fn(array $tids): array => array_map(static fn($t) => ['target_id' => $t], $tids);
foreach ($products as $i => [$en, $ar, $code, $family, $colors, $fins, $en_sum, $ar_sum]) {
  $mid = $make_media($images ? $images[$i % count($images)] : NULL, $en);
  $node = Node::create([
    'type' => 'product',
    'title' => $en,
    'langcode' => 'en',
    'status' => 1,
    'field_product_code' => $code,
    'field_summary' => $en_sum,
    'field_stone_family' => ['target_id' => $family],
    'field_color' => $refs($colors),
    'field_finish' => $refs($fins),
    'field_images' => $mid ? [['target_id' => $mid]] : [],
    'field_featured' => $i < 3 ? 1 : 0,
  ]);
  $node->save();
  $node->addTranslation('ar', ['title' => $ar, 'field_summary' => $ar_sum])->save();
  print "Product: $en / $ar\n";
}
