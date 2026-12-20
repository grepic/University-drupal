<?php

declare(strict_types=1);

namespace Drupal\uni_events\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\uni_events\Ical;
use Symfony\Component\HttpFoundation\Response;

/**
 * /events/calendar.ics – upcoming events as iCalendar; ?department=12 for one department.
 */
final class IcalController extends ControllerBase {

  public function feed(): Response {
    $tz = $this->config('system.date')->get('timezone.default') ?: 'UTC';
    $now = (new DrupalDateTime('now', 'UTC'))->format('Y-m-d\TH:i:s');
    $storage = $this->entityTypeManager()->getStorage('node');
    $q = $storage->getQuery()->accessCheck(TRUE)->condition('type', 'uni_event')->condition('status', 1)
      ->condition('field_event_start', $now, '>=')->sort('field_event_start')->range(0, 200);
    $dept = uni_events_department();
    if ($dept) {
      $q->condition('field_event_department', $dept);
    }
    $ids = $q->execute();
    $local = fn(?string $utc) => $utc ? (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($tz))->format('Y-m-d\TH:i') : '';
    $events = [];
    foreach ($storage->loadMultiple($ids) as $node) {
      $events[] = [
        'uid' => $node->id() . '@' . \Drupal::request()->getHost(),
        'title' => $node->label(),
        'start' => $local($node->get('field_event_start')->value),
        'end' => $local($node->get('field_event_end')->value),
        'location' => trim($node->get('field_event_location')->value . ' ' . $node->get('field_event_address')->value),
        'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(),
        'description' => (string) $node->get('field_uni_summary')->value,
        'modified' => $node->getChangedTime(),
      ];
    }
    return new Response(Ical::build($events, (string) $this->config('system.site')->get('name'), $tz), 200, [
      'Content-Type' => 'text/calendar; charset=utf-8',
      'Content-Disposition' => 'attachment; filename="events.ics"',
    ]);
  }

}
