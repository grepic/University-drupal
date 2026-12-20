<?php

declare(strict_types=1);

namespace Drupal\uni_core;

use Drupal\node\NodeInterface;

/**
 * Creates the content of a demo file (see Demo.php) in Drupal. Used by `drush uni:demo`.
 *
 * The same file fills the WordPress starter and the Next.js frontend. Each item gets the
 * address it has in WordPress: /<listing path>/<slug>, pages /<slug>.
 */
final class DemoImport {

  private const STATE = 'uni_core.demo_ids';

  /**
   * Drupal module names for the WordPress feature slugs in a demo file.
   */
  public static function modules(array $features): array {
    return array_values(array_unique(array_map(static fn($f) => str_replace('-', '_', (string) $f), $features)));
  }

  /**
   * @return array{created:int,ids:array<string,int>,skipped:string[]}
   */
  public static function run(array $data): array {
    $site = (array) ($data['site'] ?? []);
    $config = \Drupal::configFactory()->getEditable('system.site');
    if (!empty($site['name'])) {
      $config->set('name', (string) $site['name']);
    }
    if (isset($site['tagline'])) {
      $config->set('slogan', (string) $site['tagline']);
    }
    $config->save();
    if (!empty($data['quick_links'])) {
      \Drupal::state()->set('uni_quick_links', array_map(static fn($l) => ['label' => (string) $l['label'], 'url' => (string) $l['url'], 'icon' => (string) ($l['icon'] ?? 'info')], $data['quick_links']));
      \Drupal::service('cache_tags.invalidator')->invalidateTags(['uni_quick_links']);
    }

    $etm = \Drupal::entityTypeManager();
    $storage = $etm->getStorage('node');
    $types = $etm->getStorage('node_type');
    $fieldManager = \Drupal::service('entity_field.manager');
    $known = (array) \Drupal::state()->get(self::STATE, []);
    $now = new \DateTimeImmutable('now', new \DateTimeZone(\Drupal::config('system.date')->get('timezone.default') ?: 'UTC'));
    $out = ['created' => 0, 'ids' => [], 'skipped' => []];
    $items = (array) ($data['items'] ?? []);
    $paths = self::paths();

    foreach ($items as $item) {
      if (!$types->load($item['type'])) {
        $out['skipped'][] = "Skipped {$item['type']} \"{$item['title']}\": that feature is off.";
        continue;
      }
      $key = $item['type'] . '/' . $item['slug'];
      $node = isset($known[$key]) ? $storage->load($known[$key]) : NULL;
      if (!$node instanceof NodeInterface) {
        $node = $storage->create(['type' => $item['type'], 'uid' => 1]);
      }
      $node->setTitle(mb_substr((string) $item['title'], 0, 255));
      $node->setPublished(($item['status'] ?? 'publish') === 'publish' && $item['type'] !== 'uni_form_entry');
      if ($node->hasField('moderation_state')) {
        $node->set('moderation_state', $node->isPublished() ? 'published' : 'draft');
      }
      if ($node->hasField('field_uni_summary')) {
        $node->set('field_uni_summary', (string) ($item['summary'] ?? ''));
      }
      $body = (string) ($item['body'] ?? '');
      foreach (['field_uni_body', 'body'] as $bodyField) {
        if ($body !== '' && $node->hasField($bodyField)) {
          $node->set($bodyField, ['value' => $body, 'format' => 'basic_html']);
          break;
        }
      }
      $defs = $fieldManager->getFieldDefinitions('node', $item['type']);
      foreach ((array) ($item['fields'] ?? []) as $k => $value) {
        $name = ModelManager::fieldName($item['type'], (string) $k);
        if ($k === 'members_only' && $node->hasField('field_uni_members_only')) {
          // uni_portal: shared field on every portal-enabled bundle.
          $node->set('field_uni_members_only', (bool) $value);
          continue;
        }
        if (!isset($defs[$name]) || Demo::ref($value) !== NULL) {
          continue;
        }
        $value = Demo::when($value, $now);
        $node->set($name, self::value($defs[$name]->getType(), $value, (string) ($defs[$name]->getSetting('datetime_type') ?? ''), $now->getTimezone()));
      }
      foreach ((array) ($item['terms'] ?? []) as $vid => $names) {
        $field = ModelManager::vocabField((string) $vid);
        if (!$node->hasField($field)) {
          continue;
        }
        $tids = [];
        foreach ((array) $names as $termName) {
          $found = $etm->getStorage('taxonomy_term')->loadByProperties(['vid' => $vid, 'name' => $termName]);
          $term = $found ? reset($found) : $etm->getStorage('taxonomy_term')->create(['vid' => $vid, 'name' => $termName]);
          if ($term->isNew()) {
            $term->save();
          }
          $tids[] = ['target_id' => $term->id()];
        }
        $node->set($field, $tids);
      }
      if ($node->hasField('path')) {
        $node->set('path', ['alias' => rtrim('/' . ($paths[$item['type']] ?? ''), '/') . '/' . $item['slug'], 'pathauto' => 0]);
      }
      $node->save();
      $known[$key] = (int) $node->id();
      $out['ids'][$item['slug']] = (int) $node->id();
      $out['created']++;
    }

    // Second pass: references by slug, and addresses for forms that stand in for pages.
    foreach ($items as $item) {
      $nid = $out['ids'][$item['slug']] ?? NULL;
      $node = $nid ? $storage->load($nid) : NULL;
      if ($node instanceof NodeInterface) {
        $changed = FALSE;
        foreach ((array) ($item['fields'] ?? []) as $k => $value) {
          $ref = Demo::ref($value);
          $name = ModelManager::fieldName($item['type'], (string) $k);
          if ($ref !== NULL && isset($out['ids'][$ref]) && $node->hasField($name)) {
            $node->set($name, $out['ids'][$ref]);
            $changed = TRUE;
          }
        }
        if ($changed) {
          $node->save();
        }
      }
    }
    \Drupal::state()->set(self::STATE, $known);
    return $out;
  }

  /**
   * Listing path of each bundle, from the installed feature models.
   */
  private static function paths(): array {
    $model = \Drupal::service('uni_core.model');
    $out = [];
    foreach (array_keys(\Drupal::moduleHandler()->getModuleList()) as $module) {
      foreach (($model->load($module)['types'] ?? []) as $bundle => $t) {
        $out[$bundle] = (string) ($t['path'] ?? '');
      }
    }
    return $out;
  }

  /**
   * A demo value in the shape a field type takes.
   */
  private static function value(string $type, $value, string $datetimeType, \DateTimeZone $tz) {
    $value = is_bool($value) ? ($value ? '1' : '') : (string) $value;
    return match ($type) {
      'boolean' => $value !== '' && $value !== '0' ? 1 : 0,
      'link' => ['uri' => str_starts_with($value, '/') ? 'internal:' . $value : $value],
      // Demo times are local wall-clock times; Drupal stores date-times in UTC.
      'datetime' => $datetimeType === 'date' ? substr($value, 0, 10) : (new \DateTimeImmutable(strlen($value) === 10 ? $value . ' 00:00' : str_replace('T', ' ', $value), $tz))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\\TH:i:s'),
      'decimal', 'integer', 'float' => is_numeric($value) ? $value : NULL,
      default => $value,
    };
  }

  /**
   * Deletes what demo files created; returns how many nodes.
   */
  public static function remove(): int {
    $known = (array) \Drupal::state()->get(self::STATE, []);
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $nodes = $storage->loadMultiple(array_values($known));
    $storage->delete($nodes);
    \Drupal::state()->delete(self::STATE);
    \Drupal::state()->delete('uni_quick_links');
    return count($nodes);
  }

}
