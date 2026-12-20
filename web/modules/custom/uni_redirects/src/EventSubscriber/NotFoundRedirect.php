<?php

declare(strict_types=1);

namespace Drupal\uni_redirects\EventSubscriber;

use Drupal\Core\Database\Connection;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\uni_redirects\Normalizer;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Redirects old URLs, but only when the request would be a 404.
 */
final class NotFoundRedirect implements EventSubscriberInterface {

  public function __construct(private readonly Connection $db) {}

  public static function getSubscribedEvents(): array {
    return [KernelEvents::EXCEPTION => ['onException', 100]];
  }

  public function onException(ExceptionEvent $event): void {
    if (!$event->getThrowable() instanceof NotFoundHttpException) {
      return;
    }
    $source = Normalizer::normalize($event->getRequest()->getRequestUri());
    $row = $this->db->select('uni_redirects', 'r')->fields('r', ['id', 'target', 'code'])->condition('source', $source)->execute()->fetchAssoc();
    if (!$row) {
      return;
    }
    $this->db->update('uni_redirects')->expression('hits', 'hits + 1')->condition('id', $row['id'])->execute();
    $event->setResponse(new TrustedRedirectResponse($row['target'], (int) $row['code']));
  }

}
