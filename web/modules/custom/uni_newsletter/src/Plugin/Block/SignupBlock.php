<?php

declare(strict_types=1);

namespace Drupal\uni_newsletter\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\uni_newsletter\Form\SignupForm;

/**
 * Email updates sign-up form as a block.
 */
#[Block(id: 'uni_newsletter_signup', admin_label: new TranslatableMarkup('Email updates sign-up'))]
final class SignupBlock extends BlockBase {

  public function build(): array {
    return \Drupal::formBuilder()->getForm(SignupForm::class);
  }

}
