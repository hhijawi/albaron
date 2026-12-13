<?php

namespace Drupal\albaron_core;

use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Drupal\Core\Url;
use Drupal\image\Entity\ImageStyle;
use Drupal\node\NodeInterface;

/**
 * Helper utilities for extracting product presentation data.
 */
class ProductHelper {

  /**
   * Build a lightweight card array for a product node.
   */
  public static function card(NodeInterface $node): array {
    return [
      'title' => $node->label(),
      'url' => $node->toUrl()->toString(),
      'code' => self::scalar($node, 'field_product_code'),
      'summary' => self::scalar($node, 'field_summary'),
      'family' => self::firstTerm($node, 'field_stone_family'),
      'finishes' => self::terms($node, 'field_finish'),
      'colors' => self::terms($node, 'field_color'),
      'applications' => self::terms($node, 'field_application'),
      'dimensions' => self::scalar($node, 'field_dimensions'),
      'thickness' => self::scalar($node, 'field_thickness'),
      'origin' => self::scalar($node, 'field_origin'),
      'uses' => self::listKeys($node, 'field_uses'),
      'image' => self::catalogImage($node, 'stone') ?? self::images($node, 'product_card')[0] ?? NULL,
    ];
  }

  /**
   * Catalogue presentation data for a product (mirrors its catalogue page).
   */
  public static function catalog(NodeInterface $node): array {
    $specs = [];
    $spec_fields = [
      'water' => 'field_spec_water',
      'gravity' => 'field_spec_gravity',
      'comp_dry' => 'field_spec_comp_dry',
      'comp_wet' => 'field_spec_comp_wet',
      'flexural' => 'field_spec_flexural',
      'groove' => 'field_spec_groove',
    ];
    foreach ($spec_fields as $key => $field) {
      $specs[$key] = self::scalar($node, $field);
    }
    $finishes = [];
    if ($node->hasField('field_finish_options')) {
      $allowed = $node->get('field_finish_options')->getFieldDefinition()->getSetting('allowed_values');
      foreach (self::listKeys($node, 'field_finish_options') as $key) {
        $finishes[] = [
          'label' => $allowed[$key] ?? $key,
          'image' => self::catalogImage($node, 'finish-' . str_replace('_', '-', $key)),
        ];
      }
    }
    return [
      'origin' => self::scalar($node, 'field_origin') ?? 'quarry',
      'specs' => $specs,
      'uses' => self::listKeys($node, 'field_uses'),
      'cut_to_size' => (bool) self::scalar($node, 'field_cut_to_size'),
      'finishes' => $finishes,
      'description' => self::scalar($node, 'field_summary'),
      // The catalogue prints both languages together.
      'description_en' => self::scalar($node->getUntranslated(), 'field_summary'),
      'description_ar' => $node->hasTranslation('ar') ? self::scalar($node->getTranslation('ar'), 'field_summary') : NULL,
      'stone' => self::catalogImage($node, 'stone'),
      'project' => self::catalogImage($node, 'project'),
      'folder' => self::catalogFolder($node),
    ];
  }

  /**
   * Keys of a list (options) field.
   */
  public static function listKeys(NodeInterface $node, string $field): array {
    if (!$node->hasField($field)) {
      return [];
    }
    return array_column($node->get($field)->getValue(), 'value');
  }

  /**
   * Theme folder holding a product's catalogue images, named after its URL.
   */
  public static function catalogFolder(NodeInterface $node): string {
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($node->getUntranslated()->label())), '-');
    return \Drupal::service('extension.list.theme')->getPath('albaron') . '/images/products/' . $slug;
  }

  /**
   * A catalogue image dropped into the product's folder (any common format).
   */
  public static function catalogImage(NodeInterface $node, string $name): ?array {
    $field = ['stone' => 'field_stone_image', 'project' => 'field_project_image'][$name] ?? NULL;
    if ($field && $node->hasField($field) && !$node->get($field)->isEmpty()) {
      return self::fieldImage($node->get($field)->first(), $node->label());
    }
    return self::folderImage(self::catalogFolder($node), $name, $node->label());
  }

  /**
   * Describe an uploaded image field item for templates (resized WebP).
   */
  public static function fieldImage($item, string $alt = '', string $style = 'content_large'): ?array {
    $file = $item?->entity;
    if (!$file) {
      return NULL;
    }
    $uri = $file->getFileUri();
    $generator = \Drupal::service('file_url_generator');
    $image_style = ImageStyle::load($style);
    $card_style = ImageStyle::load('content_card');
    $src = $image_style ? $generator->transformRelative($image_style->buildUrl($uri)) : $generator->generateString($uri);
    return [
      'src' => $src,
      'card' => $card_style ? $generator->transformRelative($card_style->buildUrl($uri)) : $src,
      'large' => $src,
      'alt' => $item->alt ?: $alt,
      'width' => $item->width,
      'height' => $item->height,
    ];
  }

  /**
   * All images of a multi-value image field.
   */
  public static function fieldImages(NodeInterface $node, string $field, string $alt = ''): array {
    $out = [];
    if ($node->hasField($field)) {
      foreach ($node->get($field) as $item) {
        if ($image = self::fieldImage($item, $alt)) {
          $out[] = $image;
        }
      }
    }
    return $out;
  }

  /**
   * Find "<dir>/<name>.(jpg|jpeg|png|webp)" and describe it for templates.
   */
  public static function folderImage(string $dir, string $name, string $alt = ''): ?array {
    foreach (['webp', 'jpg', 'jpeg', 'png', 'JPG', 'JPEG', 'PNG'] as $ext) {
      $path = DRUPAL_ROOT . "/$dir/$name.$ext";
      if (is_file($path)) {
        $size = @getimagesize($path) ?: [NULL, NULL];
        // Cache-bust with the file time so replaced images show immediately.
        $src = base_path() . "$dir/$name.$ext?v=" . filemtime($path);
        return ['src' => $src, 'large' => $src, 'alt' => $alt, 'width' => $size[0], 'height' => $size[1]];
      }
    }
    return NULL;
  }

  /**
   * Get a scalar field value.
   */
  public static function scalar(NodeInterface $node, string $field): ?string {
    if ($node->hasField($field) && !$node->get($field)->isEmpty()) {
      return $node->get($field)->value;
    }
    return NULL;
  }

  /**
   * Get the first referenced term label.
   */
  public static function firstTerm(NodeInterface $node, string $field): ?string {
    $terms = self::terms($node, $field);
    return $terms[0] ?? NULL;
  }

  /**
   * Get referenced term labels.
   */
  public static function terms(NodeInterface $node, string $field): array {
    $out = [];
    if ($node->hasField($field)) {
      $list = $node->get($field);
      if ($list instanceof EntityReferenceFieldItemListInterface) {
        $repository = \Drupal::service('entity.repository');
        foreach ($list->referencedEntities() as $term) {
          $out[] = $repository->getTranslationFromContext($term)->label();
        }
      }
    }
    return $out;
  }

  /**
   * Get image URLs (given style) from a product's media field.
   */
  public static function images(NodeInterface $node, string $style = 'large'): array {
    $urls = [];
    if (!$node->hasField('field_images')) {
      return $urls;
    }
    $list = $node->get('field_images');
    if (!$list instanceof EntityReferenceFieldItemListInterface) {
      return $urls;
    }
    $image_style = ImageStyle::load($style);
    foreach ($list->referencedEntities() as $media) {
      if (!$media instanceof \Drupal\Core\Entity\FieldableEntityInterface) {
        continue;
      }
      $media = \Drupal::service('entity.repository')->getTranslationFromContext($media);
      if (!$media->hasField('field_media_image') || $media->get('field_media_image')->isEmpty()) {
        continue;
      }
      $file = $media->get('field_media_image')->entity;
      if (!$file) {
        continue;
      }
      $uri = $file->getFileUri();
      $urls[] = [
        'src' => $image_style ? $image_style->buildUrl($uri) : \Drupal::service('file_url_generator')->generateAbsoluteString($uri),
        'large' => ImageStyle::load('product_wide') ? ImageStyle::load('product_wide')->buildUrl($uri) : \Drupal::service('file_url_generator')->generateAbsoluteString($uri),
        'alt' => $media->get('field_media_image')->alt ?: $node->label(),
      ];
    }
    return $urls;
  }

  /**
   * Get referenced nodes as [['title' => ..., 'url' => ...]].
   */
  public static function linkedNodes(NodeInterface $node, string $field): array {
    $out = [];
    if ($node->hasField($field)) {
      $list = $node->get($field);
      if ($list instanceof EntityReferenceFieldItemListInterface) {
        $repository = \Drupal::service('entity.repository');
        foreach ($list->referencedEntities() as $entity) {
          $entity = $repository->getTranslationFromContext($entity);
          $out[] = [
            'title' => $entity->label(),
            'url' => $entity->toUrl()->toString(),
          ];
        }
      }
    }
    return $out;
  }

  /**
   * Load taxonomy terms of a vocabulary as [tid => name] for filters.
   */
  public static function vocabularyOptions(string $vid): array {
    $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')
      ->loadByProperties(['vid' => $vid]);
    $out = [];
    foreach ($terms as $term) {
      $translated = \Drupal::service('entity.repository')->getTranslationFromContext($term);
      $out[$term->id()] = $translated->label();
    }
    asort($out);
    return $out;
  }

  /**
   * Build a filter link preserving other active filters.
   */
  public static function filterUrl(string $key, $value, array $active): string {
    $query = $active;
    if ($value === NULL) {
      unset($query[$key]);
    }
    else {
      $query[$key] = $value;
    }
    return Url::fromRoute('albaron_core.products', [], ['query' => $query])->toString();
  }

  /**
   * Build a products URL from a multi-select active-filter map ([key => [tids]]).
   */
  public static function activeUrl(array $active): string {
    $query = [];
    foreach ($active as $key => $tids) {
      if (!empty($tids)) {
        $query[$key] = implode(',', $tids);
      }
    }
    return Url::fromRoute('albaron_core.products', [], $query ? ['query' => $query] : [])->toString();
  }

  /**
   * Toggle a term within a facet (add if absent, remove if present).
   */
  public static function toggleUrl(array $active, string $key, int $tid): string {
    $set = $active[$key] ?? [];
    if (in_array($tid, $set, TRUE)) {
      $set = array_values(array_diff($set, [$tid]));
    }
    else {
      $set[] = $tid;
    }
    if ($set) {
      $active[$key] = $set;
    }
    else {
      unset($active[$key]);
    }
    return self::activeUrl($active);
  }

}
