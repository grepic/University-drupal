<?php

declare(strict_types=1);

namespace Drupal\uni_security\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adds security headers to every response. CSP is left to the host.
 */
final class SecurityHeaders implements EventSubscriberInterface {

  public static function getSubscribedEvents(): array {
    return [KernelEvents::RESPONSE => ['onResponse', -10]];
  }

  public function onResponse(ResponseEvent $event): void {
    if (!$event->isMainRequest()) {
      return;
    }
    $headers = $event->getResponse()->headers;
    $headers->set('X-Content-Type-Options', 'nosniff');
    $headers->set('X-Frame-Options', 'SAMEORIGIN');
    $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
    $headers->set('Permissions-Policy', 'camera=(), microphone=(), payment=(), usb=()');
    $headers->remove('X-Generator');
    if ($event->getRequest()->isSecure()) {
      $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
  }

}
