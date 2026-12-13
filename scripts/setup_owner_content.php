<?php

/**
 * @file
 * Apply the owner-approved content (from البارون-نموذج-المحتوى-النهائي.docx).
 *
 * - Site slogan.
 * - Main menu reduced to: Home, Company (About Us, Certifications), Products,
 *   Projects, News, Contact (Gallery and Capabilities removed from the site).
 * - Products: the 18 catalogue products (see setup_catalog_products.php).
 * - Projects replaced with the owner's real project names (EN + AR).
 * - News replaced with the owner's exhibitions article (EN + AR).
 *
 * Idempotent: products/projects/news of each type are deleted then recreated.
 *
 * Run: ddev drush php:script scripts/setup_owner_content.php
 */

use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;

$etm = \Drupal::entityTypeManager();
$node_storage = $etm->getStorage('node');
$term_storage = $etm->getStorage('taxonomy_term');
$fs = \Drupal::service('file_system');

// ---------------------------------------------------------------------------
// Helpers.
// ---------------------------------------------------------------------------

/** Return a term id in a vocabulary, creating it (EN + AR) if missing. */
$term = static function (string $vid, string $en, ?string $ar = NULL) use ($term_storage): int {
  $found = $term_storage->loadByProperties(['vid' => $vid, 'name' => $en]);
  $t = $found ? reset($found) : NULL;
  if (!$t) {
    $t = Term::create(['vid' => $vid, 'name' => $en, 'langcode' => 'en']);
    $t->save();
  }
  if ($ar && !$t->hasTranslation('ar')) {
    $t->addTranslation('ar', ['name' => $ar])->save();
  }
  return (int) $t->id();
};

/** Create a media image from a source path. */
$make_media = static function (?string $src, string $alt) use ($fs): ?int {
  if (!$src || !file_exists($src)) {
    return NULL;
  }
  $dir = 'public://products';
  $fs->prepareDirectory($dir, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY);
  $dest = $dir . '/' . basename($src);
  $uri = $fs->copy($src, $dest, \Drupal\Core\File\FileExists::Replace);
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

/** Delete every node of a bundle. */
$wipe = static function (string $bundle) use ($node_storage): void {
  $ids = $node_storage->getQuery()->accessCheck(FALSE)->condition('type', $bundle)->execute();
  if ($ids) {
    $node_storage->delete($node_storage->loadMultiple($ids));
    print "Deleted " . count($ids) . " $bundle node(s)\n";
  }
};

// Source photos for product cards (cycled).
$images = glob('/var/www/html/_source-assets/images/*.jpg') ?: [];
sort($images);

// ---------------------------------------------------------------------------
// 1. Site slogan (EN + AR).
// ---------------------------------------------------------------------------
\Drupal::configFactory()->getEditable('system.site')
  ->set('slogan', 'From Our Roots to the World')
  ->save();
\Drupal::languageManager()
  ->getLanguageConfigOverride('ar', 'system.site')
  ->set('slogan', 'من جذورنا إلى العالم')
  ->save();
print "Slogan set\n";

// ---------------------------------------------------------------------------
// 2. Main menu — keep only Home, Products, Projects, News, Contact.
// ---------------------------------------------------------------------------
$keep = [
  'Home' => ['uri' => 'internal:/home', 'weight' => -50, 'ar' => 'الرئيسية'],
  'Products' => ['uri' => 'internal:/products', 'weight' => -40, 'ar' => 'المنتجات'],
  'Projects' => ['uri' => 'internal:/projects', 'weight' => -30, 'ar' => 'المشاريع'],
  'News' => ['uri' => 'internal:/news', 'weight' => -20, 'ar' => 'الأخبار'],
  'Contact' => ['uri' => 'internal:/contact', 'weight' => 0, 'ar' => 'اتصل بنا'],
];
// The install profile's static "Home" (<front>) link duplicates our /home link.
$menu_link_manager = \Drupal::service('plugin.manager.menu.link');
if ($menu_link_manager->hasDefinition('standard.front_page')) {
  $menu_link_manager->updateDefinition('standard.front_page', ['enabled' => FALSE]);
  print "Disabled menu link: standard.front_page\n";
}
$mlc_storage = $etm->getStorage('menu_link_content');
// Managed by setup_company_pages.php.
$company_links = ['Company', 'About Us', 'Certifications'];
foreach ($mlc_storage->loadByProperties(['menu_name' => 'main']) as $link) {
  $title = $link->label();
  if (in_array($title, $company_links, TRUE)) {
    continue;
  }
  if (!isset($keep[$title])) {
    $link->delete();
    print "Removed menu link: $title\n";
    continue;
  }
  $def = $keep[$title];
  $link->set('link', ['uri' => $def['uri']]);
  $link->set('weight', $def['weight']);
  $link->set('enabled', TRUE);
  if ($link->hasTranslation('ar')) {
    $link->getTranslation('ar')->set('title', $def['ar'])->save();
  }
  else {
    $link->addTranslation('ar', ['title' => $def['ar']])->save();
  }
  $link->save();
  unset($keep[$title]);
  print "Updated menu link: $title\n";
}
// Create any missing links.
foreach ($keep as $title => $def) {
  $ml = MenuLinkContent::create([
    'title' => $title,
    'link' => ['uri' => $def['uri']],
    'menu_name' => 'main',
    'weight' => $def['weight'],
    'langcode' => 'en',
  ]);
  $ml->save();
  $ml->addTranslation('ar', ['title' => $def['ar']])->save();
  print "Created menu link: $title\n";
}
require __DIR__ . '/setup_company_pages.php';

// ---------------------------------------------------------------------------
// 3. Products — the catalogue's quarry and imported stones.
// ---------------------------------------------------------------------------
require __DIR__ . '/setup_catalog_products.php';

// ---------------------------------------------------------------------------
// 4. Projects — owner's real project names (names only).
// ---------------------------------------------------------------------------
$projects = [
  ['Majdi Karajah Villa', 'فيلا مجدي كرجة'],
  ['Iyad Mashhour Villa', 'فيلا اياد مشهور'],
  ['Hamdan Villa', 'فيلا حمدان'],
  ['Queen Alia Airport Expansion', 'مشروع توسعة مطار الملكة علياء'],
  ['Robin Al-Joulani Villa', 'فيلا روبين الجولاني'],
  ['Al-Nabali Advertising Company', 'شركة النبالي للدعاية'],
  ['Al-Nabali & Al-Fares Projects', 'مشاريع النبالي والفارس'],
  ['Al-Salmiyah School — Madmak Company', 'مشروع المدرسة السلمية — شركة مدماك'],
  ['Faculty of Arts Building — Birzeit University', 'مبنى الآداب — جامعة بيرزيت'],
];
$wipe('project');
foreach ($projects as $pr) {
  [$en, $ar] = $pr;
  $node = Node::create([
    'type' => 'project',
    'title' => $en,
    'langcode' => 'en',
    'status' => 1,
  ]);
  $node->save();
  $node->addTranslation('ar', ['title' => $ar])->save();
  print "Project: $en / $ar\n";
}
require __DIR__ . '/setup_owner_project_images.php';

// ---------------------------------------------------------------------------
// 5. News — one article per exhibition.
// ---------------------------------------------------------------------------
require __DIR__ . '/setup_owner_news.php';

print "\nOwner content applied.\n";

// Admin-manageable content, Site Manager role and admin styling.
require __DIR__ . '/setup_admin.php';
