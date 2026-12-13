<?php

namespace Drupal\albaron_core\Controller;

use Drupal\albaron_core\Inbox;
use Drupal\Core\Controller\ControllerBase;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Inbox for contact-form inquiries, inside the Al-Baron dashboard.
 */
class MessagesController extends ControllerBase {

  /**
   * Field keys shown in the message view, in order.
   */
  private const FIELDS = ['name', 'company', 'email', 'phone', 'country', 'product', 'finish', 'quantity'];

  /**
   * Inbox page.
   */
  public function page(): array {
    $ar = $this->languageManager()->getCurrentLanguage()->getId() === 'ar';
    $labels = $this->labels($ar);
    $formatter = \Drupal::service('date.formatter');
    $storage = $this->entityTypeManager()->getStorage('webform_submission');

    $messages = [];
    foreach ($storage->loadMultiple(Inbox::ids()) as $submission) {
      assert($submission instanceof WebformSubmissionInterface);
      $data = $submission->getData();
      $sid = (int) $submission->id();
      $fields = [];
      foreach (self::FIELDS as $key) {
        $value = trim((string) ($data[$key] ?? ''));
        if ($value !== '') {
          $fields[] = ['key' => $key, 'label' => $labels[$key], 'value' => $value];
        }
      }
      $phone = preg_replace('/\D+/', '', (string) ($data['phone'] ?? ''));
      $email = (string) ($data['email'] ?? '');
      $created = (int) $submission->getCreatedTime();
      $messages[] = [
        'id' => $sid,
        'read' => Inbox::isRead($sid),
        'name' => (string) ($data['name'] ?? '') ?: $email,
        'email' => $email,
        'country' => (string) ($data['country'] ?? ''),
        'excerpt' => mb_strimwidth(preg_replace('/\s+/', ' ', (string) ($data['message'] ?? '')), 0, 110, '…'),
        'message' => (string) ($data['message'] ?? ''),
        'fields' => $fields,
        'date' => $formatter->format($created, 'custom', 'j M Y, H:i'),
        'ago' => $formatter->formatTimeDiffSince($created, ['granularity' => 1]),
        'lang' => $submission->language()->getId(),
        'reply' => $email ? 'mailto:' . rawurlencode($email) . '?subject=' . rawurlencode(($ar ? 'رد على استفسارك – البارون' : 'Re: your inquiry – Al-Baron')) : NULL,
        'whatsapp' => strlen($phone) >= 8 ? 'https://wa.me/' . ltrim($phone, '0') : NULL,
      ];
    }

    return [
      '#theme' => 'albaron_messages',
      '#messages' => $messages,
      '#unread' => count(array_filter($messages, static fn ($m) => !$m['read'])),
      '#attached' => ['library' => ['albaron_core/dashboard']],
      '#cache' => [
        'tags' => [Inbox::CACHE_TAG, 'webform_submission_list'],
        'contexts' => ['user.permissions', 'languages:language_interface'],
      ],
    ];
  }

  /**
   * Page title.
   */
  public function title(): string {
    return $this->languageManager()->getCurrentLanguage()->getId() === 'ar' ? 'الرسائل' : 'Messages';
  }

  /**
   * JSON: mark a message as read.
   */
  public function read(int $sid): JsonResponse {
    $this->submission($sid);
    Inbox::markRead($sid);
    return new JsonResponse(['ok' => TRUE, 'unread' => Inbox::unreadCount()]);
  }

  /**
   * JSON: delete a message.
   */
  public function delete(int $sid): JsonResponse {
    $this->submission($sid)->delete();
    Inbox::forget($sid);
    return new JsonResponse(['ok' => TRUE]);
  }

  /**
   * Loads an inquiry submission or 404s.
   */
  private function submission(int $sid): WebformSubmissionInterface {
    $submission = $this->entityTypeManager()->getStorage('webform_submission')->load($sid);
    if (!$submission instanceof WebformSubmissionInterface || $submission->getWebform()->id() !== Inbox::WEBFORM) {
      throw new NotFoundHttpException();
    }
    return $submission;
  }

  /**
   * Field labels in the dashboard language.
   */
  private function labels(bool $ar): array {
    return $ar ? [
      'name' => 'الاسم',
      'company' => 'الشركة',
      'email' => 'البريد الإلكتروني',
      'phone' => 'الهاتف / واتساب',
      'country' => 'الدولة',
      'product' => 'المنتج المطلوب',
      'finish' => 'التشطيب المفضّل',
      'quantity' => 'الكمية / حجم المشروع',
    ] : [
      'name' => 'Name',
      'company' => 'Company',
      'email' => 'Email',
      'phone' => 'Phone / WhatsApp',
      'country' => 'Country',
      'product' => 'Product of interest',
      'finish' => 'Preferred finish',
      'quantity' => 'Quantity / project size',
    ];
  }

}
