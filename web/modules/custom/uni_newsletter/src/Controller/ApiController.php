<?php

declare(strict_types=1);

namespace Drupal\uni_newsletter\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Flood\FloodInterface;
use Drupal\uni_newsletter\Manager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * POST /api/uni/subscribe: newsletter sign-up for a headless frontend.
 *
 * Body: {"email": "...", "lists": ["news"], "consent": "1"}. The confirmation
 * email goes out as with the sign-up form (double opt-in).
 */
final class ApiController extends ControllerBase {

  public function __construct(
    private readonly Manager $manager,
    private readonly FloodInterface $flood,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('uni_newsletter.manager'), $container->get('flood'));
  }

  public function subscribe(Request $request): JsonResponse {
    if (!$this->flood->isAllowed('uni_newsletter.api', 10, 3600)) {
      return new JsonResponse(['ok' => FALSE, 'errors' => ['form' => 'too_many']], 429);
    }
    $this->flood->register('uni_newsletter.api', 3600);
    $data = json_decode((string) $request->getContent(), TRUE);
    $data = is_array($data) ? $data : [];
    if (trim((string) ($data['website'] ?? '')) !== '') {
      return new JsonResponse(['ok' => TRUE, 'errors' => []], 201);
    }
    if (empty($data['consent'])) {
      return new JsonResponse(['ok' => FALSE, 'errors' => ['consent' => 'consent_required']], 422);
    }
    $lists = array_values(array_filter(array_map('strval', (array) ($data['lists'] ?? [])), static fn($l) => (bool) preg_match('/^[a-z0-9_-]{1,40}$/', $l)));
    $error = $this->manager->subscribe(mb_substr((string) ($data['email'] ?? ''), 0, 190), $lists);
    return $error === ''
      ? new JsonResponse(['ok' => TRUE, 'errors' => []], 201)
      : new JsonResponse(['ok' => FALSE, 'errors' => [$error => $error]], 422);
  }

}
