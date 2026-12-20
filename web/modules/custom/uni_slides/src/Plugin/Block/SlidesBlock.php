<?php

declare(strict_types=1);

namespace Drupal\uni_slides\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Home page slides.
 */
#[Block(id: 'uni_slides', admin_label: new TranslatableMarkup('Home page slides'))]
final class SlidesBlock extends BlockBase {

  public function defaultConfiguration(): array {
    return ['autoplay' => FALSE];
  }

  public function blockForm($form, FormStateInterface $form_state): array {
    $form['autoplay'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Move to the next slide every 7 seconds (with a Pause button; off for visitors who ask for reduced motion)'),
      '#default_value' => $this->configuration['autoplay'],
    ];
    return $form;
  }

  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['autoplay'] = (bool) $form_state->getValue('autoplay');
  }

  public function build(): array {
    return uni_slides_build((bool) $this->configuration['autoplay']);
  }

}
