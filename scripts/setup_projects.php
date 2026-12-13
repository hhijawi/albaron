<?php

/**
 * @file
 * Projects = the 7 photos of catalogue page 32 ("Our Projects").
 *
 * The owner supplied photos only (no names), so projects are shown as an
 * unnamed photo gallery. Removes all existing projects (and their media,
 * including the old "Placeholder:" images) and creates one project per photo.
 *
 * Run: ddev drush php:script scripts/setup_projects.php
 */

use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;

$etm = \Drupal::entityTypeManager();
$node_storage = $etm->getStorage('node');
$media_storage = $etm->getStorage('media');
$fs = \Drupal::service('file_system');

$old = $node_storage->loadByProperties(['type' => 'project']);
$media_ids = [];
foreach ($old as $project) {
  foreach ($project->get('field_images') as $item) {
    $media_ids[] = $item->target_id;
  }
}
if ($old) {
  $node_storage->delete($old);
  print 'Deleted ' . count($old) . " project(s)\n";
}
// Placeholder media created for projects (and anything orphaned above).
$placeholder_ids = $media_storage->getQuery()->accessCheck(FALSE)->condition('name', 'Placeholder:%', 'LIKE')->execute();
$media_ids = array_unique(array_merge($media_ids, $placeholder_ids));
if ($media_ids) {
  $media_storage->delete($media_storage->loadMultiple($media_ids));
  print 'Deleted ' . count($media_ids) . " media item(s)\n";
}

$source = dirname(__DIR__) . '/_source-assets/projects';
$dir = 'public://projects';
$fs->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
$files = glob("$source/project-*.jpg") ?: [];
natsort($files);
$time = \Drupal::time()->getRequestTime();
$n = 0;
foreach ($files as $path) {
  $n++;
  $uri = $fs->copy($path, "$dir/" . basename($path), FileExists::Replace);
  $file = File::create(['uri' => $uri, 'status' => 1]);
  $file->save();
  $media = Media::create(['bundle' => 'image', 'name' => "Al-Baron project $n", 'status' => 1, 'field_media_image' => ['target_id' => $file->id(), 'alt' => 'Al-Baron stone project']]);
  $media->save();
  // Older "created" = earlier in the gallery, keeping the catalogue order.
  $node = Node::create(['type' => 'project', 'title' => 'Project', 'langcode' => 'en', 'status' => 1, 'created' => $time - 100 + $n, 'field_images' => [['target_id' => $media->id()]]]);
  $node->save();
  $node->addTranslation('ar', ['title' => 'مشروع', 'status' => 1])->save();
  print "Project photo $n\n";
}
drupal_flush_all_caches();
print "Projects ready.\n";
