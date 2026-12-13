<?php

namespace Drupal\albaron_core\Controller;

use Drupal\albaron_core\ProductHelper;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;

/**
 * Products page: the catalogue's quarry and imported products, plus finishes.
 */
class ProductsController extends ControllerBase {

  /**
   * Full products page.
   */
  public function view(): array {
    $storage = $this->entityTypeManager()->getStorage('node');
    $repository = \Drupal::service('entity.repository');
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'product')
      ->condition('status', 1)
      ->sort('field_catalog_order')
      ->sort('title')
      ->execute();

    $groups = ['quarry' => [], 'imported' => []];
    foreach ($storage->loadMultiple($ids) as $node) {
      $node = $repository->getTranslationFromContext($node);
      $card = ProductHelper::card($node);
      $groups[$card['origin'] === 'imported' ? 'imported' : 'quarry'][] = $card;
    }

    $finishes = [];
    $term_storage = $this->entityTypeManager()->getStorage('taxonomy_term');
    $tids = $term_storage->getQuery()->accessCheck(TRUE)->condition('vid', 'finish')->condition('status', 1)->sort('weight')->sort('name')->execute();
    foreach ($term_storage->loadMultiple($tids) as $term) {
      $term = $repository->getTranslationFromContext($term);
      $finishes[] = [
        'label' => $term->label(),
        'image' => $term->hasField('field_swatch') ? ProductHelper::fieldImage($term->get('field_swatch')->first(), $term->label(), 'content_card') : NULL,
      ];
    }

    $build = [
      '#theme' => 'albaron_products',
      '#quarry' => $groups['quarry'],
      '#imported' => $groups['imported'],
      '#cladding' => $this->cladding(),
      '#finishes' => $finishes,
    ];
    $cache = new CacheableMetadata();
    $cache->addCacheContexts(['languages:language_content']);
    $cache->addCacheTags(['node_list:product', 'node_list:cladding', 'taxonomy_term_list:finish']);
    $cache->applyTo($build);
    return $build;
  }

  /**
   * Exterior cladding styles (Cladding style content), each with its photos.
   */
  private function cladding(): array {
    $storage = $this->entityTypeManager()->getStorage('node');
    $repository = \Drupal::service('entity.repository');
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('type', 'cladding')->condition('status', 1)->sort('field_catalog_order')->sort('title')->execute();
    $items = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      $node = $repository->getTranslationFromContext($node);
      $items[] = ['name' => $node->label(), 'photos' => ProductHelper::fieldImages($node, 'field_photos', $node->label())];
    }
    return $items;
  }

}
