<?php

namespace Drupal\albaron_core\Controller;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Al-Baron content dashboard (/admin/albaron).
 */
class DashboardController extends ControllerBase {

  /**
   * Managed sections: key => [label, description, icon, entity type, bundle].
   */
  private const SECTIONS = [
    'product' => ['Products', 'Quarry and imported stones with their specifications and images.', 'stone', 'node', 'product'],
    'cladding' => ['Cladding styles', 'Signature Collection exterior cladding with photo galleries.', 'wall', 'node', 'cladding'],
    'finish' => ['Finishes', 'Surface finishes and their swatch images.', 'swatch', 'taxonomy_term', 'finish'],
    'news' => ['News', 'Company news articles.', 'news', 'node', 'news'],
    'project' => ['Projects', 'Project references with photos.', 'building', 'node', 'project'],
    'exhibition' => ['Exhibitions', 'Participating exhibitions shown on About Us.', 'globe', 'node', 'exhibition'],
  ];

  /**
   * Dashboard page.
   */
  public function view(): array {
    $cache = new CacheableMetadata();
    $cache->addCacheContexts(['user.permissions', 'languages:language_interface', 'url.path']);
    $sections = [];
    $recent = [];

    foreach (self::SECTIONS as $key => [$label, $description, $icon, $entity_type, $bundle]) {
      $storage = $this->entityTypeManager()->getStorage($entity_type);
      $bundle_key = $entity_type === 'node' ? 'type' : 'vid';
      $count = (int) $storage->getQuery()->accessCheck(FALSE)->condition($bundle_key, $bundle)->count()->execute();
      $cache->addCacheTags([$entity_type === 'node' ? "node_list:$bundle" : 'taxonomy_term_list']);

      if ($entity_type === 'node') {
        $add = Url::fromRoute('node.add', ['node_type' => $bundle]);
        $manage = Url::fromRoute('system.admin_content', [], ['query' => ['type' => $bundle]]);
        $public = match ($bundle) {
          'product', 'cladding' => Url::fromRoute('albaron_core.products'),
          'news' => Url::fromRoute('albaron_core.news'),
          'project' => Url::fromRoute('albaron_core.projects'),
          default => $this->aboutUrl(),
        };
      }
      else {
        $add = Url::fromRoute('entity.taxonomy_term.add_form', ['taxonomy_vocabulary' => $bundle]);
        $manage = Url::fromRoute('entity.taxonomy_vocabulary.overview_form', ['taxonomy_vocabulary' => $bundle]);
        $public = Url::fromRoute('albaron_core.products', [], ['fragment' => 'finishes']);
      }

      $create_access = $this->entityTypeManager()->getAccessControlHandler($entity_type)->createAccess($bundle);
      $sections[] = [
        'key' => $key,
        'can_add' => $create_access,
        'list' => Url::fromRoute('albaron_core.admin_list', ['type' => $key])->toString(),
        'label' => $this->t($label),
        'description' => $this->t($description),
        'icon' => $icon,
        'count' => $count,
        'add' => $add->access() ? $add->toString() : NULL,
        'manage' => $manage->access() ? $manage->toString() : NULL,
        'public' => $public?->toString(),
      ];

      // Latest edits across node sections.
      if ($entity_type === 'node') {
        $ids = $storage->getQuery()->accessCheck(TRUE)->condition('type', $bundle)->sort('changed', 'DESC')->range(0, 3)->execute();
        foreach ($storage->loadMultiple($ids) as $node) {
          $node = $node->hasTranslation($this->languageManager()->getCurrentLanguage()->getId()) ? $node->getTranslation($this->languageManager()->getCurrentLanguage()->getId()) : $node;
          $recent[] = [
            'key' => $key,
            'id' => $node->id(),
            'title' => $node->label(),
            'type' => $this->t($label),
            'changed' => $node->getChangedTime(),
            'edit' => $node->toUrl('edit-form')->toString(),
            'published' => $node->isPublished(),
          ];
        }
      }
    }

    usort($recent, static fn ($a, $b) => $b['changed'] <=> $a['changed']);
    $formatter = \Drupal::service('date.formatter');
    foreach ($recent as &$item) {
      $item['ago'] = $formatter->formatTimeDiffSince($item['changed'], ['granularity' => 1]);
    }

    $build = [
      '#theme' => 'albaron_dashboard',
      '#user_name' => $this->currentUser()->getDisplayName(),
      '#sections' => $sections,
      '#recent' => array_slice($recent, 0, 8),
      '#site_url' => Url::fromRoute('<front>')->toString(),
      '#switch' => $this->languageSwitch(),
      '#languages_tip' => $this->t('Every item has an English and an Arabic version: after saving, open the <strong>Translate</strong> tab to edit the other language.'),
      '#inbox' => [
        'unread' => \Drupal\albaron_core\Inbox::unreadCount(),
        'total' => count(\Drupal\albaron_core\Inbox::ids()),
        'url' => Url::fromRoute('albaron_core.messages')->toString(),
      ],
      '#attached' => ['library' => ['albaron_core/dashboard']],
    ];
    $cache->addCacheTags([\Drupal\albaron_core\Inbox::CACHE_TAG, 'webform_submission_list']);
    $cache->applyTo($build);
    return $build;
  }

  /**
   * Landing page after a popup form is saved: tells the parent page to close.
   */
  public function modalDone(): Response {
    $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><script>'
      . 'if (window.parent && window.parent !== window) { window.parent.postMessage({ type: "aba:done" }, window.location.origin); }'
      . 'else { window.location.href = ' . json_encode(Url::fromRoute('albaron_core.dashboard')->toString()) . '; }'
      . '</script></body></html>';
    $response = new Response($html);
    $response->setPrivate();
    $response->headers->set('Cache-Control', 'no-store');
    return $response;
  }

  /**
   * Link to this dashboard in the other language (Arabic <-> English).
   */
  private function languageSwitch(): array {
    $manager = \Drupal::languageManager();
    $other = $manager->getCurrentLanguage()->getId() === 'ar' ? 'en' : 'ar';
    return [
      'url' => Url::fromRoute('albaron_core.dashboard', [], ['language' => $manager->getLanguage($other)])->toString(),
      'label' => $other === 'ar' ? 'العربية' : 'English',
      'lang' => $other,
    ];
  }

  /**
   * Public URL of the About Us page (exhibitions live there).
   */
  private function aboutUrl(): ?Url {
    $nid = \Drupal::state()->get('albaron.about_nid');
    return $nid ? Url::fromRoute('entity.node.canonical', ['node' => $nid]) : NULL;
  }

}
