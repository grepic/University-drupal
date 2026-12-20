<?php

declare(strict_types=1);

namespace Drupal\uni_multilingual\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A "Translate" button that loads Google Translate only when pressed.
 *
 * For languages the city does not translate by hand. Nothing is loaded from
 * Google until a visitor presses the button.
 */
#[Block(id: 'uni_translate', admin_label: new TranslatableMarkup('Machine translation button'))]
final class TranslateBlock extends BlockBase {

  public function defaultConfiguration(): array {
    return ['languages' => 'es,vi,zh-CN,ko,tl,ar,fr,ht,ru'];
  }

  public function blockForm($form, FormStateInterface $form_state): array {
    $form['languages'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Language codes, comma separated'),
      '#default_value' => $this->configuration['languages'],
      '#description' => $this->t('For example es,vi,zh-CN.'),
    ];
    return $form;
  }

  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['languages'] = preg_replace('/[^A-Za-z,-]/', '', (string) $form_state->getValue('languages'));
  }

  public function build(): array {
    $langs = (string) $this->configuration['languages'];
    if ($langs === '') {
      return [];
    }
    $page = \Drupal::languageManager()->getCurrentLanguage()->getId();
    return [
      'button' => [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#value' => $this->t('Translate'),
        '#attributes' => ['type' => 'button', 'class' => ['uni-translate-button'], 'data-languages' => $langs, 'data-page-language' => $page],
      ],
      'widget' => ['#type' => 'html_tag', '#tag' => 'div', '#value' => '', '#attributes' => ['id' => 'uni-translate-widget']],
      'note' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Machine translation by Google may contain errors.'),
        '#attributes' => ['class' => ['uni-translate-note'], 'hidden' => 'hidden'],
      ],
      '#prefix' => '<div class="uni-translate">',
      '#suffix' => '</div>',
      '#attached' => ['library' => ['uni_multilingual/translate']],
      '#cache' => ['contexts' => ['languages:language_interface']],
    ];
  }

}
