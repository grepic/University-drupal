<?php

declare(strict_types=1);

namespace Drupal\uni_departments\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * "I want to…" icon tiles for the most used tasks.
 */
#[Block(id: 'uni_quick_links', admin_label: new TranslatableMarkup('Quick links with icons'))]
final class QuickLinksBlock extends BlockBase {

  public function build(): array {
    return uni_departments_quick_links_build();
  }

}
