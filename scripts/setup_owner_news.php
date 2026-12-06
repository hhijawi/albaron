<?php

/**
 * @file
 * Owner-approved news: one article per exhibition (EN + AR).
 *
 * The owner gave no event dates, so none are stated. Created timestamps are
 * staggered only to keep the owner's listed order (first = newest).
 *
 * Idempotent: deletes existing news (and their media) then recreates.
 * Run: ddev drush php:script scripts/setup_owner_news.php
 */

use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;

$etm = \Drupal::entityTypeManager();
$node_storage = $etm->getStorage('node');
$fs = \Drupal::service('file_system');

$ids = $node_storage->getQuery()->accessCheck(FALSE)->condition('type', 'news')->execute();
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
  print 'Deleted ' . count($ids) . " news item(s)\n";
}

// [EN title, AR title, EN exhibition, AR exhibition]
$exhibitions = [
  ['Al-Baron at The Big 5 — Dubai', 'البارون في معرض الخمس الكبار – دبي',
    'The Big 5 exhibition in Dubai, United Arab Emirates', 'معرض الخمس الكبار في دبي، الإمارات العربية المتحدة'],
  ['Al-Baron at the Baghdad International Fair', 'البارون في معرض بغداد الدولي',
    'the Baghdad International Fair in Iraq', 'معرض بغداد الدولي في العراق'],
  ['Al-Baron at the Jordan Construction Exhibition', 'البارون في معرض الأردن للبناء',
    'the Jordan Construction Exhibition', 'معرض الأردن للبناء'],
  ['Al-Baron at the Izmir Stone & Marble Fair — Türkiye', 'البارون في معرض إزمير للحجر والرخام – تركيا',
    'the Izmir Stone &amp; Marble Fair in Türkiye', 'معرض إزمير للحجر والرخام في تركيا'],
  ['Al-Baron at the Verona Fair — Italy', 'البارون في معرض فيرونا – إيطاليا',
    'the Verona fair in Italy', 'معرض فيرونا في إيطاليا'],
];

// Owner's shared paragraphs, reused in every article.
$en_intro = 'Al-Baron for Stone &amp; Marble is keen to strengthen its presence in regional and international markets through participation in specialised trade exhibitions and by connecting with companies, suppliers and clients from around the world — helping to expand horizons of cooperation and open new markets for Palestinian stone.';
$ar_intro = 'تحرص شركة البارون للحجر والرخام على تعزيز حضورها في الأسواق الإقليمية والدولية من خلال المشاركة في المعارض التجارية المتخصصة، والتواصل مع الشركات والموردين والعملاء من مختلف أنحاء العالم، بما يسهم في توسيع آفاق التعاون وفتح أسواق جديدة للحجر الفلسطيني.';
$en_close = 'Our participation reflects our commitment to showcasing the quality of Palestinian stone, presenting our production and manufacturing capabilities, and building sustainable trade relationships with our partners across different markets.';
$ar_close = 'تعكس مشاركاتنا التزامنا بالتعريف بجودة الحجر الفلسطيني، واستعراض إمكاناتنا الإنتاجية والتصنيعية، وبناء علاقات تجارية مستدامة مع شركائنا في مختلف الأسواق.';
$en_tag = '<p><em>Al-Baron for Stone &amp; Marble — from the land of Palestine to global markets.</em></p>';
$ar_tag = '<p><em>البارون للحجر والرخام — من أرض فلسطين إلى الأسواق العالمية.</em></p>';

$images = glob('/var/www/html/_source-assets/images/*.jpg') ?: [];
sort($images);

$make_media = static function (?string $src, string $alt) use ($fs): ?int {
  if (!$src || !file_exists($src)) {
    return NULL;
  }
  $dir = 'public://news';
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

$now = \Drupal::time()->getRequestTime();
foreach ($exhibitions as $i => [$en_title, $ar_title, $en_ex, $ar_ex]) {
  $en_summary = 'Al-Baron for Stone & Marble took part in ' . html_entity_decode($en_ex) . ', presenting Palestinian stone to companies, suppliers and clients from the region and beyond.';
  $ar_summary = 'شاركت شركة البارون للحجر والرخام في ' . $ar_ex . '، لتعريف الشركات والموردين والعملاء بالحجر الفلسطيني.';
  $en_body = '<p>Al-Baron for Stone &amp; Marble took part in ' . $en_ex . '.</p><p>' . $en_intro . '</p><p>' . $en_close . '</p>' . $en_tag;
  $ar_body = '<p>شاركت شركة البارون للحجر والرخام في ' . $ar_ex . '.</p><p>' . $ar_intro . '</p><p>' . $ar_close . '</p>' . $ar_tag;

  $src = $images ? $images[($i + 3) % count($images)] : NULL;
  $mid = $make_media($src, $en_title);
  $created = $now - $i * 60;
  $node = Node::create([
    'type' => 'news',
    'title' => $en_title,
    'langcode' => 'en',
    'status' => 1,
    'created' => $created,
    'field_summary' => $en_summary,
    'body' => ['value' => $en_body, 'format' => 'basic_html'],
    'field_images' => $mid ? [['target_id' => $mid]] : [],
  ]);
  $node->save();
  $node->addTranslation('ar', [
    'title' => $ar_title,
    'created' => $created,
    'field_summary' => $ar_summary,
    'body' => ['value' => $ar_body, 'format' => 'basic_html'],
  ])->save();
  print "News: $en_title / $ar_title\n";
}
