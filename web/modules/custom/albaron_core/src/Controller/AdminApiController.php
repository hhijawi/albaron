<?php

namespace Drupal\albaron_core\Controller;

use Drupal\albaron_core\AdminSchema;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Url;
use Drupal\file\Entity\File;
use Drupal\image\Entity\ImageStyle;
use Drupal\media\Entity\Media;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Custom Al-Baron admin: list pages + JSON endpoints behind the custom forms.
 */
class AdminApiController extends ControllerBase {

  private const MAX_UPLOAD = 20 * 1024 * 1024;
  private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

  // ---------------------------------------------------------------------------
  // List page.
  // ---------------------------------------------------------------------------

  /**
   * Title callback for the list page.
   */
  public function listTitle(string $type): string {
    return $this->def($type)['plural'][$this->lang()];
  }

  /**
   * Custom list page: cards with thumbnail, status and edit / delete actions.
   */
  public function listPage(string $type): array {
    $def = $this->def($type);
    $lang = $this->lang();
    $storage = $this->entityTypeManager()->getStorage($def['entity']);
    $is_term = $def['entity'] === 'taxonomy_term';

    $query = $storage->getQuery()->accessCheck(TRUE)->condition($is_term ? 'vid' : 'type', $def['bundle']);
    if ($is_term) {
      $query->sort('weight')->sort('name');
    }
    elseif (in_array('order', array_column($def['fields'], 'key'), TRUE)) {
      $query->sort('field_catalog_order')->sort('title');
    }
    else {
      $query->sort('created', 'DESC');
    }

    $items = [];
    foreach ($storage->loadMultiple($query->execute()) as $entity) {
      $translated = $entity->hasTranslation($lang) ? $entity->getTranslation($lang) : $entity;
      $subtitle = '';
      if ($type === 'product') {
        $subtitle = $def['fields'][1]['options'][$entity->get('field_origin')->value ?? 'quarry'][$lang] ?? '';
      }
      elseif ($entity->hasField('field_location')) {
        $subtitle = (string) $translated->get('field_location')->value;
      }
      $items[] = [
        'id' => $entity->id(),
        'title' => $translated->label(),
        'subtitle' => $subtitle,
        'thumb' => $this->thumb($entity, $def),
        'published' => method_exists($entity, 'isPublished') ? $entity->isPublished() : TRUE,
        'translated' => $entity->hasTranslation('ar') && $entity->hasTranslation('en'),
        'view' => $is_term ? NULL : $translated->toUrl()->toString(),
        'can_edit' => $entity->access('update'),
        'can_delete' => $entity->access('delete'),
      ];
    }

    $access = $this->entityTypeManager()->getAccessControlHandler($def['entity'])->createAccess($def['bundle']);
    $build = [
      '#theme' => 'albaron_admin_list',
      '#type_key' => $type,
      '#label' => $def['label'][$lang],
      '#plural' => $def['plural'][$lang],
      '#icon' => $def['icon'],
      '#items' => $items,
      '#can_add' => $access,
      '#attached' => ['library' => ['albaron_core/dashboard']],
    ];
    $cache = new CacheableMetadata();
    $cache->addCacheTags([$is_term ? 'taxonomy_term_list' : 'node_list:' . $def['bundle']]);
    $cache->addCacheContexts(['user.permissions', 'languages:language_interface']);
    $cache->applyTo($build);
    return $build;
  }

  // ---------------------------------------------------------------------------
  // JSON: load.
  // ---------------------------------------------------------------------------

  /**
   * Schema + current values for the form.
   */
  public function load(string $type, string $id): JsonResponse {
    $def = $this->def($type);
    $entity = $this->entity($def, $id, $id === 'new' ? 'create' : 'update');
    $lang = $this->lang();

    $fields = [];
    foreach ($def['fields'] as $field) {
      $out = [
        'key' => $field['key'],
        'type' => $field['type'],
        'tr' => !empty($field['tr']),
        'required' => !empty($field['required']),
        'ltr' => !empty($field['ltr']),
        'section' => $field['section'],
        'label' => $field['label'][$lang],
        'help' => $field['help'][$lang] ?? '',
      ];
      if (!empty($field['options'])) {
        $out['options'] = array_map(static fn ($k, $v) => ['value' => $k, 'label' => $v[$lang]], array_keys($field['options']), $field['options']);
      }
      if ($field['type'] === 'node_refs') {
        $out['options'] = $this->nodeOptions($field['bundle']);
      }
      $out['value'] = $this->readValue($entity, $field);
      $fields[] = $out;
    }

    $sections = [];
    foreach ($def['sections'] as $key => $label) {
      $sections[] = ['key' => $key, 'label' => $label[$lang]];
    }

    $is_new = $entity->isNew();
    return $this->json([
      'type' => $type,
      'id' => $is_new ? NULL : $entity->id(),
      'title' => ($is_new ? ($lang === 'ar' ? 'إضافة ' : 'Add ') : ($lang === 'ar' ? 'تعديل ' : 'Edit ')) . $def['label'][$lang],
      'subtitle' => $is_new ? '' : ($entity->hasTranslation($lang) ? $entity->getTranslation($lang)->label() : $entity->label()),
      'view' => (!$is_new && $def['entity'] === 'node') ? $entity->toUrl()->toString() : NULL,
      'can_delete' => !$is_new && $entity->access('delete'),
      'sections' => $sections,
      'fields' => $fields,
    ]);
  }

  // ---------------------------------------------------------------------------
  // JSON: save.
  // ---------------------------------------------------------------------------

  /**
   * Save the form (multipart: values[...] + files[...] + keep[...]).
   */
  public function save(string $type, string $id, Request $request): JsonResponse {
    $def = $this->def($type);
    $entity = $this->entity($def, $id, $id === 'new' ? 'create' : 'update');
    $values = $request->request->all('values');
    $keep = $request->request->all('keep');
    $files = $request->files->all('files');
    // Accept files[key] (single) as well as files[key][] (list).
    foreach ($files as $key => $list) {
      $files[$key] = is_array($list) ? $list : [$list];
    }
    $lang = $this->lang();
    $errors = [];

    // Titles: at least one language; the other falls back to it. Types with
    // an automatic title (projects) have no title field.
    $auto_title = $def['auto_title'] ?? NULL;
    $title_field = $auto_title ? ['key' => '_title', 'field' => $def['entity'] === 'node' ? 'title' : 'name', 'type' => 'text', 'tr' => TRUE] : $def['fields'][0];
    $titles = $auto_title ?: array_map('trim', (array) ($values[$title_field['key']] ?? []));
    if (($titles['ar'] ?? '') === '' && ($titles['en'] ?? '') === '') {
      $errors[$title_field['key']] = $lang === 'ar' ? 'الاسم مطلوب (بالعربية أو الإنجليزية على الأقل).' : 'A name is required (in Arabic or English at least).';
    }
    foreach ($def['fields'] as $field) {
      if (!empty($field['required']) && in_array($field['type'], ['image', 'images', 'media_images'], TRUE)) {
        if (empty($keep[$field['key']]) && empty(array_filter((array) ($files[$field['key']] ?? [])))) {
          $errors[$field['key']] = $lang === 'ar' ? 'أضف صورة واحدة على الأقل.' : 'Add at least one photo.';
        }
        continue;
      }
      if (!empty($field['required']) && empty($field['tr']) && trim((string) ($values[$field['key']] ?? '')) === '') {
        $errors[$field['key']] = $lang === 'ar' ? 'هذا الحقل مطلوب.' : 'This field is required.';
      }
    }
    // Validate uploads up-front.
    foreach ($files as $key => $list) {
      foreach ((array) $list as $upload) {
        if (!$upload) {
          continue;
        }
        $ext = strtolower($upload->getClientOriginalExtension());
        if (!in_array($ext, self::EXTENSIONS, TRUE) || $upload->getSize() > self::MAX_UPLOAD || !@getimagesize($upload->getPathname())) {
          $errors[$key] = $lang === 'ar' ? 'الصور فقط (JPG أو PNG أو WebP) وبحجم أقصى 20 ميغابايت.' : 'Images only (JPG, PNG or WebP), up to 20 MB.';
        }
      }
    }
    if ($errors) {
      return $this->json(['ok' => FALSE, 'errors' => $errors], 422);
    }

    $titles['ar'] = ($titles['ar'] ?? '') !== '' ? $titles['ar'] : $titles['en'];
    $titles['en'] = ($titles['en'] ?? '') !== '' ? $titles['en'] : $titles['ar'];

    // The original language: existing items keep theirs; new ones start in English.
    if ($entity->isNew()) {
      $entity->set('langcode', 'en');
    }
    $source = $entity->getUntranslated();
    $source_lang = $source->language()->getId();
    $other_lang = $source_lang === 'ar' ? 'en' : 'ar';

    if ($auto_title) {
      $source->set($title_field['field'], $titles[$source_lang]);
    }
    foreach ($def['fields'] as $field) {
      $key = $field['key'];
      if (!empty($field['tr'])) {
        $per_lang = $key === $title_field['key'] ? $titles : (array) ($values[$key] ?? []);
        $this->writeValue($source, $field, $per_lang[$source_lang] ?? '');
        continue;
      }
      $this->writeValue($source, $field, $values[$key] ?? NULL, $files[$key] ?? [], $keep[$key] ?? [], $titles[$source_lang]);
    }
    $source->save();

    // The other language: translatable fields only.
    $translation = $source->hasTranslation($other_lang) ? $source->getTranslation($other_lang) : $source->addTranslation($other_lang);
    if ($auto_title) {
      $translation->set($title_field['field'], $titles[$other_lang]);
    }
    foreach ($def['fields'] as $field) {
      if (!empty($field['tr'])) {
        $per_lang = $field['key'] === $title_field['key'] ? $titles : (array) ($values[$field['key']] ?? []);
        $this->writeValue($translation, $field, $per_lang[$other_lang] ?? '');
      }
    }
    if (method_exists($translation, 'setPublished')) {
      $translation->set('status', $source->get('status')->value);
    }
    $translation->save();

    $this->messenger()->addStatus($lang === 'ar' ? 'تم الحفظ: ' . $titles['ar'] : 'Saved: ' . $titles['en']);
    return $this->json(['ok' => TRUE, 'id' => $source->id()]);
  }

  /**
   * Delete an item.
   */
  public function delete(string $type, string $id): JsonResponse {
    $def = $this->def($type);
    $entity = $this->entity($def, $id, 'delete');
    $label = $entity->hasTranslation($this->lang()) ? $entity->getTranslation($this->lang())->label() : $entity->label();
    $entity->delete();
    $this->messenger()->addStatus(($this->lang() === 'ar' ? 'تم الحذف: ' : 'Deleted: ') . $label);
    return $this->json(['ok' => TRUE]);
  }

  // ---------------------------------------------------------------------------
  // Helpers.
  // ---------------------------------------------------------------------------

  /**
   * Type definition or 404.
   */
  private function def(string $type): array {
    return AdminSchema::type($type) ?? throw new NotFoundHttpException();
  }

  /**
   * Current interface language (ar|en).
   */
  private function lang(): string {
    return $this->languageManager()->getCurrentLanguage()->getId() === 'en' ? 'en' : 'ar';
  }

  /**
   * Load (or create) the entity and check access.
   */
  private function entity(array $def, string $id, string $op): ContentEntityInterface {
    $storage = $this->entityTypeManager()->getStorage($def['entity']);
    if ($id === 'new') {
      if (!$this->entityTypeManager()->getAccessControlHandler($def['entity'])->createAccess($def['bundle'])) {
        throw new AccessDeniedHttpException();
      }
      return $storage->create($def['entity'] === 'node' ? ['type' => $def['bundle']] : ['vid' => $def['bundle']]);
    }
    $entity = ctype_digit($id) ? $storage->load($id) : NULL;
    $bundle_ok = $entity && $entity->bundle() === $def['bundle'];
    if (!$bundle_ok) {
      throw new NotFoundHttpException();
    }
    if (!$entity->access($op)) {
      throw new AccessDeniedHttpException();
    }
    return $entity;
  }

  /**
   * Field value for the form (per language for translatable fields).
   */
  private function readValue(ContentEntityInterface $entity, array $field): mixed {
    $name = $field['field'];
    if (!empty($field['tr'])) {
      $out = [];
      foreach (AdminSchema::LANGS as $lc) {
        $t = $entity->isNew() ? NULL : ($entity->hasTranslation($lc) ? $entity->getTranslation($lc) : NULL);
        $raw = $t ? $t->get($name)->value : '';
        $out[$lc] = $field['type'] === 'richtext' ? $this->htmlToText((string) $raw) : (string) $raw;
      }
      return $out;
    }
    $list = $entity->get($name);
    return match ($field['type']) {
      'toggle' => $entity->isNew() ? !empty($field['default']) : (bool) $list->value,
      'checkboxes' => array_column($list->getValue(), 'value'),
      'node_refs' => array_map('intval', array_column($list->getValue(), 'target_id')),
      'image', 'images' => array_values(array_filter(array_map(fn ($item) => $this->fileInfo($item->entity, (int) $item->target_id), iterator_to_array($list)))),
      'media_images' => array_values(array_filter(array_map(function ($item) {
        $media = $item->entity;
        $file = $media && $media->hasField('field_media_image') ? $media->get('field_media_image')->entity : NULL;
        return $file ? $this->fileInfo($file, (int) $media->id()) : NULL;
      }, iterator_to_array($list)))),
      'select' => $entity->isNew() ? ($field['default'] ?? '') : (string) $list->value,
      default => (string) $list->value,
    };
  }

  /**
   * Write one field from the submitted form.
   */
  private function writeValue(ContentEntityInterface $entity, array $field, mixed $value, mixed $uploads = [], mixed $keep = [], string $alt = ''): void {
    $name = $field['field'];
    switch ($field['type']) {
      case 'text':
      case 'textarea':
        $entity->set($name, trim((string) $value) !== '' ? trim((string) $value) : NULL);
        break;

      case 'richtext':
        $text = trim((string) $value);
        $entity->set($name, $text === '' ? NULL : ['value' => $this->textToHtml($text), 'format' => 'basic_html']);
        break;

      case 'number':
        $entity->set($name, is_numeric($value) ? (int) $value : ($name === 'weight' ? 0 : NULL));
        break;

      case 'select':
        $entity->set($name, isset($field['options'][$value]) ? $value : NULL);
        break;

      case 'checkboxes':
        $entity->set($name, array_values(array_intersect((array) $value, array_keys($field['options']))));
        break;

      case 'toggle':
        $entity->set($name, !empty($value) && $value !== '0');
        break;

      case 'node_refs':
        $entity->set($name, array_map(static fn ($nid) => ['target_id' => (int) $nid], array_filter((array) $value, 'ctype_digit')));
        break;

      case 'image':
      case 'images':
        $items = [];
        foreach ((array) $keep as $fid) {
          if (ctype_digit((string) $fid) && File::load($fid)) {
            $items[] = ['target_id' => (int) $fid, 'alt' => $alt];
          }
        }
        foreach ((array) $uploads as $upload) {
          if ($upload && ($file = $this->storeUpload($upload, $field['dir']))) {
            $items[] = ['target_id' => $file->id(), 'alt' => $alt];
          }
        }
        $entity->set($name, $field['type'] === 'image' ? array_slice($items, -1) : $items);
        break;

      case 'media_images':
        $items = [];
        foreach ((array) $keep as $mid) {
          if (ctype_digit((string) $mid) && Media::load($mid)) {
            $items[] = ['target_id' => (int) $mid];
          }
        }
        foreach ((array) $uploads as $upload) {
          if ($upload && ($file = $this->storeUpload($upload, $field['dir']))) {
            $media = Media::create(['bundle' => 'image', 'name' => $alt, 'status' => 1, 'field_media_image' => ['target_id' => $file->id(), 'alt' => $alt]]);
            $media->save();
            $items[] = ['target_id' => $media->id()];
          }
        }
        $entity->set($name, $items);
        break;
    }
  }

  /**
   * Move an upload to public://<dir> and return a permanent file entity.
   */
  private function storeUpload($upload, string $dir): ?File {
    $fs = \Drupal::service('file_system');
    $directory = 'public://' . $dir;
    $fs->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
    $name = preg_replace('/[^a-z0-9._-]+/', '-', strtolower($upload->getClientOriginalName()));
    $uri = $fs->move($upload->getPathname(), "$directory/$name", FileExists::Rename);
    $file = File::create(['uri' => $uri, 'status' => 1, 'uid' => $this->currentUser()->id()]);
    $file->setPermanent();
    $file->save();
    return $file;
  }

  /**
   * Preview info for an image (id = fid or media id).
   */
  private function fileInfo($file, int $id): ?array {
    if (!$file) {
      return NULL;
    }
    $style = ImageStyle::load('content_card');
    $uri = $file->getFileUri();
    $url = $style ? $style->buildUrl($uri) : \Drupal::service('file_url_generator')->generateString($uri);
    return ['id' => $id, 'url' => \Drupal::service('file_url_generator')->transformRelative($url), 'name' => $file->getFilename()];
  }

  /**
   * Thumbnail for the list page.
   */
  private function thumb(ContentEntityInterface $entity, array $def): ?string {
    foreach ($def['fields'] as $field) {
      if ($field['key'] === $def['thumb']) {
        $value = $this->readValue($entity, $field);
        return $value[0]['url'] ?? NULL;
      }
    }
    return NULL;
  }

  /**
   * Products as checkbox options.
   */
  private function nodeOptions(string $bundle): array {
    $storage = $this->entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(TRUE)->condition('type', $bundle)->sort('field_catalog_order')->sort('title')->execute();
    $lang = $this->lang();
    return array_values(array_map(static fn ($n) => ['value' => (int) $n->id(), 'label' => $n->hasTranslation($lang) ? $n->getTranslation($lang)->label() : $n->label()], $storage->loadMultiple($ids)));
  }

  /**
   * Stored HTML → plain paragraphs for the textarea.
   */
  private function htmlToText(string $html): string {
    $html = preg_replace('#</(p|h[1-6]|li|div)>\s*#i', "\n\n", $html);
    $html = preg_replace('#<br\s*/?>#i', "\n", $html);
    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
  }

  /**
   * Plain paragraphs → safe HTML.
   */
  private function textToHtml(string $text): string {
    $paragraphs = preg_split('/\n\s*\n/', str_replace("\r", '', $text));
    return implode("\n", array_map(static fn ($p) => '<p>' . nl2br(htmlspecialchars(trim($p), ENT_QUOTES, 'UTF-8'), FALSE) . '</p>', array_filter($paragraphs, static fn ($p) => trim($p) !== '')));
  }

  /**
   * Uncached JSON response.
   */
  private function json(array $data, int $status = 200): JsonResponse {
    $response = new JsonResponse($data, $status);
    $response->headers->set('Cache-Control', 'no-store, private');
    return $response;
  }

}
