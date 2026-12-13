<?php

/**
 * @file
 * "Company" dropdown in the main menu: About Us and Certifications (EN + AR).
 *
 * Pages are Basic page nodes with placeholder text, to be filled in later from
 * the admin UI. Existing pages (matched by English title) are never
 * overwritten, so edited content is preserved.
 *
 * Idempotent. Run: ddev drush php:script scripts/setup_company_pages.php
 */

use Drupal\field\Entity\FieldConfig;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;

$etm = \Drupal::entityTypeManager();
$node_storage = $etm->getStorage('node');
$mlc_storage = $etm->getStorage('menu_link_content');

$body_field = FieldConfig::loadByName('node', 'page', 'body');
if ($body_field && !$body_field->isTranslatable()) {
  $body_field->setTranslatable(TRUE)->save();
  print "Field translatable: node.page.body\n";
}

$pages = [
  'about' => [
    'en' => 'About Us',
    'ar' => 'من نحن',
    'alias' => '/company/about-us',
  ],
  'certifications' => [
    'en' => 'Certifications',
    'ar' => 'الشهادات',
    'alias' => '/company/certifications',
  ],
];
$placeholder = [
  'en' => '<p>Content coming soon.</p>',
  'ar' => '<p>المحتوى قيد الإعداد.</p>',
];

$nids = [];
foreach ($pages as $key => $def) {
  $existing = $node_storage->loadByProperties(['type' => 'page', 'title' => $def['en']]);
  $node = $existing ? reset($existing) : NULL;
  if (!$node) {
    $node = Node::create([
      'type' => 'page',
      'title' => $def['en'],
      'langcode' => 'en',
      'status' => 1,
      'body' => ['value' => $placeholder['en'], 'format' => 'basic_html'],
      'path' => ['alias' => $def['alias'], 'pathauto' => 0],
    ]);
    $node->save();
    print "Page created: {$def['en']} -> {$def['alias']}\n";
  }
  if (!$node->hasTranslation('ar')) {
    $node->addTranslation('ar', [
      'title' => $def['ar'],
      'status' => 1,
      'body' => ['value' => $placeholder['ar'], 'format' => 'basic_html'],
      'path' => ['alias' => $def['alias'], 'pathauto' => 0],
    ])->save();
    print "Page translated: {$def['ar']}\n";
  }
  $nids[$key] = $node->id();
}

// About Us is rendered by the theme's node--page--about template (Chairman's
// message, factory, exhibitions), so it needs no placeholder text.
\Drupal::state()->set('albaron.about_nid', (int) $nids['about']);
$about = $node_storage->load($nids['about']);
foreach ($about->getTranslationLanguages() as $langcode => $language) {
  $translation = $about->getTranslation($langcode);
  if (in_array($translation->get('body')->value, $placeholder, TRUE)) {
    $translation->set('body', NULL)->save();
    print "About Us placeholder body removed ($langcode)\n";
  }
}

/**
 * Create or update a main menu link (EN title + AR translation).
 */
$ensure_link = static function (string $en, string $ar, string $uri, int $weight, ?string $parent = NULL) use ($mlc_storage): MenuLinkContent {
  $found = $mlc_storage->loadByProperties(['menu_name' => 'main', 'title' => $en]);
  $link = $found ? reset($found) : MenuLinkContent::create(['menu_name' => 'main', 'title' => $en, 'langcode' => 'en']);
  $link->set('link', ['uri' => $uri]);
  $link->set('weight', $weight);
  $link->set('parent', $parent ?? '');
  $link->set('expanded', TRUE);
  $link->set('enabled', TRUE);
  $link->save();
  if ($link->hasTranslation('ar')) {
    $link->getTranslation('ar')->set('title', $ar)->save();
  }
  else {
    $link->addTranslation('ar', ['title' => $ar])->save();
  }
  print "Menu link: $en / $ar\n";
  return $link;
};

$company = $ensure_link('Company', 'الشركة', 'route:<nolink>', -45);
$ensure_link('About Us', 'من نحن', 'entity:node/' . $nids['about'], 0, $company->getPluginId());
$ensure_link('Certifications', 'الشهادات', 'entity:node/' . $nids['certifications'], 1, $company->getPluginId());

drupal_flush_all_caches();
print "Company menu ready.\n";

require __DIR__ . '/setup_certificates.php';
