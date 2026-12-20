<?php

declare(strict_types=1);

namespace Drupal\uni_redirects\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\uni_redirects\Normalizer;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * GET /api/uni/redirect?path=/old/page.aspx – for headless frontends before they show "not found".
 */
final class RedirectApi extends ControllerBase {

  public function lookup(Request $request): JsonResponse {
    $source = Normalizer::normalize((string) $request->query->get('path', ''));
    $row = \Drupal::database()->select('uni_redirects', 'r')->fields('r', ['id', 'target', 'code'])->condition('source', $source)->execute()->fetchAssoc();
    if (!$row) {
      return new JsonResponse(['target' => NULL], 404);
    }
    \Drupal::database()->update('uni_redirects')->expression('hits', 'hits + 1')->condition('id', $row['id'])->execute();
    return new JsonResponse(['target' => $row['target'], 'code' => (int) $row['code']]);
  }

}
