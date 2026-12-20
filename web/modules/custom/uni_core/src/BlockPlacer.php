<?php

declare(strict_types=1);

namespace Drupal\uni_core;

use Drupal\block\Entity\Block;

/**
 * Places a feature's block in a region of the default theme once, removed with the feature.
 */
final class BlockPlacer {

  public static function place(string $module, string $plugin, string $region, int $weight, string $pages = '<front>', array $settings = []): void {
    $theme = (string) \Drupal::config('system.theme')->get('default');
    $id = $theme . '_' . $plugin;
    if (!\Drupal::moduleHandler()->moduleExists('block') || Block::load($id) || !in_array($region, array_keys(system_region_list($theme)), TRUE)) {
      return;
    }
    Block::create([
      'id' => $id,
      'theme' => $theme,
      'region' => $region,
      'weight' => $weight,
      'plugin' => $plugin,
      'settings' => $settings + ['label' => $plugin, 'label_display' => '0'],
      'visibility' => $pages !== '' ? ['request_path' => ['id' => 'request_path', 'pages' => $pages, 'negate' => FALSE]] : [],
      'dependencies' => ['enforced' => ['module' => [$module]]],
    ])->save();
  }

}
