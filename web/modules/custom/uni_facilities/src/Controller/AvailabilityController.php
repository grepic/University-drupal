<?php

declare(strict_types=1);

namespace Drupal\uni_facilities\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\node\NodeInterface;

/**
 * GET /api/uni/facilities/{node}/availability: busy times only, no names.
 */
final class AvailabilityController extends ControllerBase {

  public function busy(NodeInterface $node): CacheableJsonResponse {
    $status = $node->bundle() === 'uni_facility' ? 200 : 404;
    $res = new CacheableJsonResponse($status === 200 ? ['facility' => (int) $node->id(), 'busy' => uni_facilities_busy((int) $node->id())] : ['message' => 'not_found'], $status);
    $res->addCacheableDependency((new CacheableMetadata())->setCacheTags(['node_list:uni_booking'])->setCacheMaxAge(3600));
    return $res;
  }

}
