<?php

declare(strict_types=1);

namespace Drupal\uni_newsletter\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Confirm and unsubscribe links, CSV export.
 */
final class NewsletterController extends ControllerBase {

  public function link(string $action, Request $request): array {
    $manager = \Drupal::service('uni_newsletter.manager');
    $email = strtolower(trim((string) $request->query->get('e', '')));
    if (!$manager->verify($action, $email, (string) $request->query->get('t', ''))) {
      throw new BadRequestHttpException('Invalid link.');
    }
    $row = $manager->setStatus($email, $action === 'confirm' ? 'confirmed' : 'unsubscribed');
    $text = $action === 'confirm' && $row
      ? $this->t('Thank you. Your email updates are on.')
      : $this->t('You will not get email updates from us any more.');
    return ['#markup' => '<p>' . $text . '</p>', '#title' => $this->t('Email updates'), '#cache' => ['max-age' => 0]];
  }

  public function export(): Response {
    $out = fopen('php://temp', 'w+');
    fputcsv($out, ['email', 'lists', 'confirmed_utc']);
    foreach (\Drupal::service('uni_newsletter.manager')->confirmed() as $r) {
      $r['confirmed'] = $r['confirmed'] ? gmdate('Y-m-d H:i', (int) $r['confirmed']) : '';
      fputcsv($out, array_map(static fn($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v, $r));
    }
    rewind($out);
    return new Response((string) stream_get_contents($out), 200, [
      'Content-Type' => 'text/csv; charset=utf-8',
      'Content-Disposition' => 'attachment; filename="subscribers-' . gmdate('Y-m-d') . '.csv"',
    ]);
  }

}
