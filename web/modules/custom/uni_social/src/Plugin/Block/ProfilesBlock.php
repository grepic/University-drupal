<?php

declare(strict_types=1);

namespace Drupal\uni_social\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Links to the city's social media profiles.
 */
#[Block(id: 'uni_social_profiles', admin_label: new TranslatableMarkup('Social media profiles'))]
final class ProfilesBlock extends BlockBase {

  public function build(): array {
    return uni_social_profiles_build();
  }

}
