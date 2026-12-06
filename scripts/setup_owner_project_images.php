<?php

/**
 * @file
 * Placeholder images for projects until the owner supplies real photos.
 *
 * Only fills projects with no images, so real photos are never overwritten.
 * Media names start with "Placeholder:" so they are easy to find and replace.
 * Run: ddev drush php:script scripts/setup_owner_project_images.php
 */

use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;

$node_storage = \Drupal::entityTypeManager()->getStorage('node');
$fs = \Drupal::service('file_system');

$images = glob('/var/www/html/_source-assets/images/*.jpg') ?: [];
sort($images);
if (!$images) {
  print "No source images found\n";
  return;
}

$dir = 'public://projects';
$fs->prepareDirectory($dir, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY);

$ids = $node_storage->getQuery()
  ->accessCheck(FALSE)
  ->condition('type', 'project')
  ->sort('nid')
  ->execute();

$i = 0;
foreach ($node_storage->loadMultiple($ids) as $project) {
  if (!$project->get('field_images')->isEmpty()) {
    $i++;
    continue;
  }
  $media_ids = [];
  // Two photos per project so the detail gallery has thumbnails.
  foreach ([0, 1] as $k) {
    $src = $images[($i * 2 + $k + 5) % count($images)];
    $uri = $fs->copy($src, $dir . '/' . basename($src), \Drupal\Core\File\FileExists::Replace);
    $file = File::create(['uri' => $uri, 'status' => 1]);
    $file->save();
    $media = Media::create([
      'bundle' => 'image',
      'name' => 'Placeholder: ' . $project->label(),
      'field_media_image' => ['target_id' => $file->id(), 'alt' => $project->label()],
      'status' => 1,
    ]);
    $media->save();
    $media_ids[] = ['target_id' => $media->id()];
  }
  $project->set('field_images', $media_ids)->save();
  print 'Images added: ' . $project->label() . "\n";
  $i++;
}
