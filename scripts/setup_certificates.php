<?php

/**
 * @file
 * Certificates gallery on the Certifications page (EN + AR).
 *
 * Source images live in _source-assets/certificates/images (rendered from the
 * owner's PDFs). They are attached to the page's field_images only while that
 * field is empty, so certificates managed later from the admin UI are kept.
 *
 * Idempotent. Run: ddev drush php:script scripts/setup_certificates.php
 */

use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\file\Entity\File;
use Drupal\image\Entity\ImageStyle;
use Drupal\media\Entity\Media;

$etm = \Drupal::entityTypeManager();
$fs = \Drupal::service('file_system');
$source_dir = dirname(__DIR__) . '/_source-assets/certificates/images';

// ---------------------------------------------------------------------------
// 1. Image styles: card thumbnail and full-size lightbox view (WebP).
// ---------------------------------------------------------------------------
$styles = [
  'certificate' => ['label' => 'Certificate', 'width' => 720, 'height' => 720],
  'certificate_full' => ['label' => 'Certificate (full)', 'width' => 2000, 'height' => 2000],
];
foreach ($styles as $name => $def) {
  $style = ImageStyle::load($name) ?? ImageStyle::create(['name' => $name, 'label' => $def['label']]);
  foreach ($style->getEffects() as $effect) {
    $style->deleteImageEffect($effect);
  }
  $style->addImageEffect(['id' => 'image_scale', 'data' => ['width' => $def['width'], 'height' => $def['height'], 'upscale' => FALSE]]);
  $style->addImageEffect(['id' => 'image_convert', 'data' => ['extension' => 'webp']]);
  $style->save();
  print "Image style ready: $name\n";
}

// ---------------------------------------------------------------------------
// 2. Translatable image media (alt text per language, shared file).
// ---------------------------------------------------------------------------
\Drupal::service('content_translation.manager')->setEnabled('media', 'image', TRUE);
$media_field = FieldConfig::loadByName('media', 'image', 'field_media_image');
if ($media_field && !$media_field->isTranslatable()) {
  $media_field->setTranslatable(TRUE);
  $media_field->setThirdPartySetting('content_translation', 'translation_sync', ['alt' => 'alt', 'title' => 'title']);
  $media_field->save();
  print "Field translatable (alt/title only): media.image.field_media_image\n";
}

// ---------------------------------------------------------------------------
// 3. Images field on Basic page (shared across languages, hidden in display;
//    the theme renders it as the certificates gallery).
// ---------------------------------------------------------------------------
if (!FieldConfig::loadByName('node', 'page', 'field_images')) {
  FieldConfig::create([
    'field_name' => 'field_images',
    'entity_type' => 'node',
    'bundle' => 'page',
    'label' => 'Gallery images',
    'description' => 'Shown as a framed gallery (e.g. certificates). Order here is the display order.',
    'translatable' => FALSE,
    'settings' => [
      'handler' => 'default:media',
      'handler_settings' => ['target_bundles' => ['image' => 'image']],
    ],
  ])->save();
  print "Field instance created: page.field_images\n";
}
EntityFormDisplay::load('node.page.default')
  ?->setComponent('field_images', ['type' => 'media_library_widget', 'weight' => 2])
  ->save();
EntityViewDisplay::load('node.page.default')
  ?->removeComponent('field_images')
  ->save();

// ---------------------------------------------------------------------------
// 4. Certificate media.
// ---------------------------------------------------------------------------
// Names and issuing bodies as listed in the catalogue (p.3), in catalogue
// order; the Chamber membership is not in the catalogue and goes last.
// [EN name, AR name, EN issuer, AR issuer]
$certificates = [
  '01-iso.jpg' => ['ISO 9001:2015', 'شهادة الأيزو لنظام إدارة الجودة', 'GCL International', 'GCL International'],
  '02-palestinian-quality.jpg' => ['Palestinian Quality Certificate', 'شهادة الجودة الفلسطينية', 'Palestine Standards Institution', 'مؤسسة المواصفات والمقاييس الفلسطينية'],
  '04-industrial-facility-license.jpg' => ['Industrial Establishment License', 'رخصة إقامة منشأة صناعية', 'Ministry of National Economy', 'وزارة الاقتصاد الوطني'],
  '05-environmental-approval.jpg' => ['Environmental Approval', 'الموافقة البيئية', 'Environment Quality Authority', 'سلطة جودة البيئة'],
  '06-public-safety-supervisor.jpg' => ['Occupational Health & Safety Assessment', 'شهادة اجتياز تقييم السلامة والصحة المهنية', 'Union of Stone & Marble Industry', 'اتحاد صناعة الحجر والرخام'],
  '03-chamber-of-commerce-2025.jpg' => ['Chamber of Commerce & Industry Membership 2025', 'عضوية غرفة تجارة وصناعة 2025', 'Bethlehem Chamber of Commerce & Industry', 'غرفة تجارة وصناعة محافظة بيت لحم'],
];
$dir = 'public://certificates';
$fs->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY);
$media_storage = $etm->getStorage('media');
$mids = [];
foreach ($certificates as $filename => [$en, $ar, $en_issuer, $ar_issuer]) {
  $found = $media_storage->loadByProperties(['bundle' => 'image', 'name' => $en]);
  $media = $found ? reset($found) : NULL;
  if (!$media) {
    $src = "$source_dir/$filename";
    if (!file_exists($src)) {
      print "Missing source image: $src\n";
      continue;
    }
    $uri = $fs->copy($src, "$dir/$filename", FileExists::Replace);
    $file = File::create(['uri' => $uri, 'status' => 1]);
    $file->save();
    $media = Media::create([
      'bundle' => 'image',
      'name' => $en,
      'langcode' => 'en',
      'status' => 1,
      'field_media_image' => ['target_id' => $file->id(), 'alt' => $en, 'title' => $en_issuer],
    ]);
    $media->save();
    print "Media created: $en\n";
  }
  if (!$media->hasTranslation('ar')) {
    $media->addTranslation('ar', [
      'name' => $ar,
      'status' => 1,
      'field_media_image' => ['target_id' => $media->get('field_media_image')->target_id, 'alt' => $ar, 'title' => $ar_issuer],
    ])->save();
    print "Media translated: $ar\n";
  }
  $mids[] = $media->id();
}

// ---------------------------------------------------------------------------
// 5. Attach to the Certifications page.
// ---------------------------------------------------------------------------
$found = $etm->getStorage('node')->loadByProperties(['type' => 'page', 'title' => 'Certifications']);
$page = $found ? reset($found) : NULL;
if (!$page) {
  print "Certifications page not found; run setup_company_pages.php first.\n";
  return;
}
if ($page->get('field_images')->isEmpty()) {
  $page->set('field_images', array_map(static fn ($id) => ['target_id' => $id], $mids));
  $page->save();
  print "Attached " . count($mids) . " certificates to the Certifications page\n";
}
// Drop the "coming soon" placeholder now that the page has real content.
$placeholders = ['<p>Content coming soon.</p>', '<p>المحتوى قيد الإعداد.</p>'];
foreach ($page->getTranslationLanguages() as $langcode => $language) {
  $translation = $page->getTranslation($langcode);
  if (in_array($translation->get('body')->value, $placeholders, TRUE)) {
    $translation->set('body', NULL)->save();
    print "Placeholder body removed ($langcode)\n";
  }
}

drupal_flush_all_caches();
print "Certificates ready.\n";
