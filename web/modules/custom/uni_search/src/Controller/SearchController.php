<?php

declare(strict_types=1);

namespace Drupal\uni_search\Controller;

use Drupal\Core\Cache\CacheableJsonResponse;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\ControllerBase;
use Drupal\uni_search\Synonyms;
use Symfony\Component\HttpFoundation\Request;
use Drupal\uni_core\Llms;
use Symfony\Component\HttpFoundation\Response;

/**
 * Search API and llms.txt.
 */
final class SearchController extends ControllerBase {

  /**
   * GET /api/uni/search?q=trash+pickup
   */
  public function api(Request $request): CacheableJsonResponse {
    $q = mb_substr(trim((string) $request->query->get('q', '')), 0, 200);
    $rewritten = Synonyms::rewrite($q, Synonyms::parse((string) $this->config('uni_search.settings')->get('synonyms')));
    $results = [];
    if ($rewritten !== '') {
      $storage = $this->entityTypeManager()->getStorage('node');
      $query = $storage->getQuery()->accessCheck(TRUE)->condition('status', 1)->range(0, 20)->sort('changed', 'DESC');
      $or = $query->orConditionGroup();
      foreach (array_slice(preg_split('/\s+/', $rewritten), 0, 6) as $word) {
        $or->condition('title', $word, 'CONTAINS');
      }
      foreach ($storage->loadMultiple($query->condition($or)->execute()) as $node) {
        $results[] = [
          'id' => (int) $node->id(),
          'title' => $node->label(),
          'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(),
          'type' => $node->bundle(),
          'summary' => $node->hasField('field_uni_summary') ? (string) $node->get('field_uni_summary')->value : '',
          'changed' => date(DATE_ATOM, (int) $node->getChangedTime()),
        ];
      }
    }
    uni_search_log($q, count($results));
    // Not cached, so the search report counts every search.
    \Drupal::service('page_cache_kill_switch')->trigger();
    $response = new CacheableJsonResponse(['query' => $q, 'results' => $results]);
    $response->addCacheableDependency((new CacheableMetadata())->setCacheMaxAge(0));
    return $response;
  }

  /**
   * /llms.txt – plain-text map of the site for AI assistants.
   */
  public function llms(): Response {
    $site = $this->config('system.site');
    $base = \Drupal::request()->getSchemeAndHttpHost();
    $sections = [];
    foreach ($this->entityTypeManager()->getStorage('view')->loadByProperties(['tag' => 'uni']) as $view) {
      $path = $view->getDisplay('page_1')['display_options']['path'] ?? '';
      if ($path) {
        $sections[] = ['label' => (string) $view->label(), 'url' => $base . '/' . $path];
      }
    }
    $items = [];
    $storage = $this->entityTypeManager()->getStorage('node');
    $types = $this->entityTypeManager()->getStorage('node_type');
    // The things people ask a chatbot about most: services, departments, FAQs and current news.
    foreach (['uni_service' => 40, 'uni_department' => 40, 'uni_faq' => 40, 'uni_degree' => 40, 'uni_facility' => 40, 'uni_news' => 10, 'page' => 30] as $bundle => $limit) {
      $type = $types->load($bundle);
      if (!$type) {
        continue;
      }
      $ids = $storage->getQuery()->accessCheck(TRUE)->condition('type', $bundle)->condition('status', 1)->sort('changed', 'DESC')->range(0, $limit)->execute();
      foreach ($storage->loadMultiple($ids) as $node) {
        $items[] = [
          'title' => (string) $node->label(),
          'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(),
          'summary' => $node->hasField('field_uni_summary') ? (string) $node->get('field_uni_summary')->value : '',
          'section' => $bundle === 'page' ? 'Key pages' : (string) $type->label(),
        ];
      }
    }
    $text = Llms::build(['name' => (string) $site->get('name'), 'description' => (string) $site->get('slogan'), 'url' => $base . '/'], $sections, $items);
    return new Response($text . "\nSearch API (JSON): " . $base . "/api/uni/search?q=\n", 200, ['Content-Type' => 'text/plain; charset=utf-8', 'X-Robots-Tag' => 'noindex']);
  }

  /**
   * Admin report: what people search for and what finds nothing.
   */
  public function report(): array {
    $rows = [];
    foreach (\Drupal::database()->select('uni_search_log', 'l')->fields('l')->orderBy('n', 'DESC')->range(0, 100)->execute() as $r) {
      $rows[] = [$r->query, $r->n, $r->zero];
    }
    return ['#type' => 'table', '#header' => [$this->t('Search'), $this->t('Times'), $this->t('Found nothing')], '#rows' => $rows, '#empty' => $this->t('No searches yet.')];
  }

}
