<?php

namespace Drupal\albaron_core;

use Drupal\Core\Cache\Cache;

/**
 * Contact-form inbox: read/unread state for inquiry submissions.
 */
final class Inbox {

  public const WEBFORM = 'inquiry';

  /**
   * Cache tag for anything that shows inbox counts.
   */
  public const CACHE_TAG = 'albaron_inbox';

  private const STORE = 'albaron_core.inbox_read';

  /**
   * Submission IDs of the inquiry form, newest first.
   */
  public static function ids(): array {
    return array_values(\Drupal::entityQuery('webform_submission')
      ->accessCheck(FALSE)
      ->condition('webform_id', self::WEBFORM)
      ->condition('in_draft', 0)
      ->sort('created', 'DESC')
      ->execute());
  }

  /**
   * Whether a submission has been opened in the inbox.
   */
  public static function isRead(int $sid): bool {
    return (bool) self::store()->get((string) $sid);
  }

  /**
   * Marks a submission as read (once).
   */
  public static function markRead(int $sid): void {
    if (!self::isRead($sid)) {
      self::store()->set((string) $sid, \Drupal::time()->getRequestTime());
      Cache::invalidateTags([self::CACHE_TAG]);
    }
  }

  /**
   * Drops the read flag of a deleted submission.
   */
  public static function forget(int $sid): void {
    self::store()->delete((string) $sid);
    Cache::invalidateTags([self::CACHE_TAG]);
  }

  /**
   * Number of unread inquiries.
   */
  public static function unreadCount(): int {
    $ids = self::ids();
    if (!$ids) {
      return 0;
    }
    $read = self::store()->getMultiple(array_map('strval', $ids));
    return count($ids) - count(array_filter($read));
  }

  private static function store() {
    return \Drupal::keyValue(self::STORE);
  }

}
