<?php

declare(strict_types=1);

namespace Drupal\uni_calendar\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\Response;

/**
 * /academic-calendar/calendar.ics – every calendar date as all-day events.
 */
final class CalendarController extends ControllerBase {

  public function ics(): Response {
    $body = uni_calendar_ics(uni_calendar_dates(), (string) \Drupal::request()->getHost());
    return new Response($body, 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'inline; filename="academic-calendar.ics"']);
  }

}
