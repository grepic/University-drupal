<?php

declare(strict_types=1);

namespace Drupal\uni_core\Plugin\Filter;

use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\filter\Attribute\Filter;
use Drupal\filter\FilterProcessResult;
use Drupal\filter\Plugin\FilterBase;
use Drupal\filter\Plugin\FilterInterface;

/**
 * Replaces [uni_…] codes in text with what the feature modules build, so the
 * same page text works in WordPress (shortcodes) and Drupal.
 */
#[Filter(
  id: 'uni_shortcodes',
  title: new TranslatableMarkup('University Site codes such as [uni_program_finder]'),
  type: FilterInterface::TYPE_TRANSFORM_REVERSIBLE,
  weight: 100,
)]
final class ShortcodeFilter extends FilterBase {

  public function process($text, $langcode): FilterProcessResult {
    $result = new FilterProcessResult((string) $text);
    if (!str_contains((string) $text, '[uni_')) {
      return $result;
    }
    $metadata = new BubbleableMetadata();
    $out = preg_replace_callback(
      '#(?:<p>\s*)?\[(uni_[a-z_]{1,40})\](?:\s*</p>)?#',
      static function (array $m) use ($metadata): string {
        $build = uni_core_shortcode($m[1]);
        if ($build === NULL) {
          return $m[0];
        }
        $html = (string) \Drupal::service('renderer')->renderInIsolation($build);
        $metadata->addCacheableDependency(BubbleableMetadata::createFromRenderArray($build));
        return $html;
      },
      (string) $text
    );
    $result->setProcessedText((string) $out);
    $result->merge($metadata);
    return $result;
  }

}
