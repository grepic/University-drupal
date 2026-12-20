<?php

declare(strict_types=1);

namespace Drupal\uni_timeline\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\uni_core\ModelManager;

/**
 * The organization's history as a timeline.
 */
#[Block(id: 'uni_timeline', admin_label: new TranslatableMarkup('History timeline'))]
final class TimelineBlock extends BlockBase {

  public function build(): array {
    $year = ModelManager::fieldName('uni_milestone', 'year');
    $label = ModelManager::fieldName('uni_milestone', 'date_label');
    $ids = \Drupal::entityQuery('node')->accessCheck(TRUE)->condition('type', 'uni_milestone')->condition('status', 1)->sort($year)->execute();
    $items = [];
    foreach (\Drupal::entityTypeManager()->getStorage('node')->loadMultiple($ids) as $m) {
      $date = (string) $m->get($label)->value ?: (string) $m->get($year)->value;
      $items[] = [
        'date' => ['#type' => 'html_tag', '#tag' => 'p', '#value' => $date, '#attributes' => ['class' => ['uni-timeline-date']]],
        'title' => ['#type' => 'html_tag', '#tag' => 'h3', '#value' => $m->toLink()->toString()],
      ];
    }
    return [
      '#theme' => 'item_list',
      '#list_type' => 'ol',
      '#items' => $items,
      '#attributes' => ['class' => ['uni-timeline']],
      '#cache' => ['tags' => ['node_list:uni_milestone']],
    ];
  }

}
