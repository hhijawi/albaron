<?php

namespace Drupal\albaron_core\EventSubscriber;

use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Makes /admin open the Al-Baron dashboard (or the login form first).
 */
class AdminDashboardRedirect implements EventSubscriberInterface {

  public function __construct(protected AccountInterface $currentUser) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After routing (32) so the matched route is known.
    return [
      KernelEvents::REQUEST => ['onRequest', 30],
      // Anonymous users are denied during routing, before onRequest runs.
      KernelEvents::EXCEPTION => ['onException', 80],
    ];
  }

  /**
   * Send anonymous visitors of /admin (or a dashboard page) to the login form.
   */
  public function onException(ExceptionEvent $event): void {
    $request = $event->getRequest();
    if (!$event->getThrowable() instanceof AccessDeniedHttpException || !$this->currentUser->isAnonymous()) {
      return;
    }
    $path = rtrim($request->getPathInfo(), '/');
    $prefix = \Drupal::languageManager()->getCurrentLanguage()->isDefault() ? '' : '/' . \Drupal::languageManager()->getCurrentLanguage()->getId();
    $route = (string) $request->attributes->get('_route');
    $is_dashboard_page = str_starts_with($route, 'albaron_core.') && $request->isMethod('GET') && !str_contains($path, '/api/');
    if (!$is_dashboard_page && !in_array($path, ['/admin', $prefix . '/admin'], TRUE)) {
      return;
    }
    // Dashboard pages (e.g. the inbox link): log in, then come back to them.
    $destination = $is_dashboard_page ? $request->getPathInfo() : Url::fromRoute('albaron_core.dashboard')->toString();
    $login = Url::fromRoute('user.login', [], ['query' => ['destination' => $destination], 'absolute' => TRUE])->toString();
    $event->setResponse(new TrustedRedirectResponse($login, 302));
  }

  /**
   * Redirect the bare admin index to the dashboard.
   */
  public function onRequest(RequestEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }
    $request = $event->getRequest();
    // Projects are an unnamed photo gallery: single project pages go there.
    $node = $request->attributes->get('node');
    if ($request->attributes->get('_route') === 'entity.node.canonical' && $node instanceof \Drupal\node\NodeInterface && $node->bundle() === 'project') {
      $event->setResponse(new TrustedRedirectResponse(Url::fromRoute('albaron_core.projects')->setAbsolute()->toString(), 301));
      return;
    }
    if ($request->attributes->get('_route') !== 'system.admin') {
      $this->redirectNativeForms($event);
      return;
    }
    $dashboard = Url::fromRoute('albaron_core.dashboard');
    if ($this->currentUser->isAnonymous()) {
      $url = Url::fromRoute('user.login', [], ['query' => ['destination' => $dashboard->toString()]]);
    }
    elseif ($this->currentUser->hasPermission('access albaron dashboard')) {
      $url = $dashboard;
    }
    else {
      return;
    }
    $response = new TrustedRedirectResponse($url->setAbsolute()->toString(), 302);
    $response->getCacheableMetadata()->addCacheContexts(['user.permissions', 'user.roles:anonymous']);
    $event->setResponse($response);
  }

  /**
   * Drupal's own add/edit forms for dashboard-managed content open the
   * matching popup in the dashboard instead.
   */
  private function redirectNativeForms(RequestEvent $event): void {
    if (!$this->currentUser->hasPermission('access albaron dashboard')) {
      return;
    }
    $request = $event->getRequest();
    $route = (string) $request->attributes->get('_route');
    $type = NULL;
    $fragment = NULL;
    if ($route === 'node.add') {
      $node_type = $request->attributes->get('node_type');
      $type = is_object($node_type) ? $node_type->id() : (string) $node_type;
      $fragment = "add-$type";
    }
    elseif (in_array($route, ['entity.node.edit_form', 'entity.node.content_translation_overview', 'entity.node.content_translation_add', 'entity.node.content_translation_edit'], TRUE)) {
      $node = $request->attributes->get('node');
      if ($node instanceof \Drupal\node\NodeInterface) {
        $type = $node->bundle();
        $fragment = "edit-$type-" . $node->id();
      }
    }
    elseif ($route === 'entity.taxonomy_term.add_form' && $this->paramId($request, 'taxonomy_vocabulary') === 'finish') {
      $type = 'finish';
      $fragment = 'add-finish';
    }
    elseif ($route === 'entity.taxonomy_term.edit_form') {
      $term = $request->attributes->get('taxonomy_term');
      if ($term && $term->bundle() === 'finish') {
        $type = 'finish';
        $fragment = 'edit-finish-' . $term->id();
      }
    }
    if (!$type || !\Drupal\albaron_core\AdminSchema::type($type)) {
      return;
    }
    $url = Url::fromRoute('albaron_core.admin_list', ['type' => $type], ['fragment' => $fragment, 'absolute' => TRUE]);
    $response = new TrustedRedirectResponse($url->toString(), 302);
    $response->getCacheableMetadata()->setCacheMaxAge(0);
    $event->setResponse($response);
  }

  private function paramId($request, string $name): string {
    $value = $request->attributes->get($name);
    return is_object($value) ? (string) $value->id() : (string) $value;
  }

}
