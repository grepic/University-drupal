<?php

declare(strict_types=1);

namespace Drupal\uni_stats\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * "By the numbers" band.
 */
#[Block(id: 'uni_stats', admin_label: new TranslatableMarkup('Facts & figures'))]
final class StatsBlock extends BlockBase {

  public function build(): array {
    return uni_stats_build();
  }

}
