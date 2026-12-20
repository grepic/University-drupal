<?php

declare(strict_types=1);

namespace Drupal\uni_core\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\Request;

/**
 * GET /api/uni/page?path=/report-a-concern: which published node a path alias
 * points to, so a headless front end can show standalone pages.
 */
final class PageLookupController extends ControllerBase {

  public function lookup(Request $request): CacheableJsonResponse {
    $path = '/' . trim((string) $request->query->get('path', ''), '/');
    $meta = (new CacheableMetadata())->addCacheContexts(['url.query_args:path'])->setCacheTags(['node_list:page']);
    $found = NULL;
    if (preg_match('#^/[a-z0-9-]{1,100}$#', $path)) {
      $internal = \Drupal::service('path_alias.manager')->getPathByAlias($path);
      if (preg_match('#^/node/(\d+)$#', $internal, $m)) {
        $node = $this->entityTypeManager()->getStorage('node')->load((int) $m[1]);
        if ($node && $node->access('view')) {
          $found = ['nid' => (int) $node->id(), 'type' => $node->bundle()];
          $meta->addCacheableDependency($node);
        }
      }
    }
    $res = new CacheableJsonResponse($found ?? ['message' => 'not_found'], $found ? 200 : 404);
    $res->addCacheableDependency($meta);
    return $res;
  }

}
