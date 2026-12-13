<?php

namespace Drupal\albaron_core\Controller;

use Drupal\albaron_core\ProductHelper;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;

/**
 * Projects page: a photo gallery of projects built with Al-Baron stone.
 */
class ProjectsController extends ControllerBase {

  /**
   * Builds the projects listing page.
   */
  public function view(): array {
    $storage = $this->entityTypeManager()->getStorage('node');
    $repository = \Drupal::service('entity.repository');

    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'project')
      ->condition('status', 1)
      ->sort('created', 'ASC')
      ->sort('nid', 'ASC')
      ->execute();

    // Photos only: the owner supplied project images without names.
    $items = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      foreach ($node->get('field_images')->referencedEntities() as $media) {
        $image = $media->hasField('field_media_image') ? ProductHelper::fieldImage($media->get('field_media_image')->first(), (string) $this->t('Al-Baron stone project')) : NULL;
        if ($image) {
          $items[] = ['src' => $image['card'], 'large' => $image['large'], 'alt' => $image['alt'], 'width' => $image['width'], 'height' => $image['height']];
        }
      }
    }

    $build = [
      '#theme' => 'albaron_projects',
      '#items' => $items,
    ];

    $cache = new CacheableMetadata();
    $cache->addCacheTags(['node_list:project', 'media_list']);
    $cache->addCacheContexts(['languages:language_content']);
    $cache->applyTo($build);

    return $build;
  }

}
