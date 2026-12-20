<?php

declare(strict_types=1);

namespace Drupal\uni_social\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Profile links and the share links switch.
 */
final class SettingsForm extends ConfigFormBase {

  public function getFormId(): string {
    return 'uni_social_settings';
  }

  protected function getEditableConfigNames(): array {
    return ['uni_social.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $c = $this->config('uni_social.settings');
    $form['profiles'] = ['#type' => 'textarea', '#title' => $this->t('Social media profiles (one https link per line)'), '#default_value' => $c->get('profiles')];
    $form['share'] = ['#type' => 'checkbox', '#title' => $this->t('Show share links under pages'), '#default_value' => (bool) $c->get('share')];
    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('uni_social.settings')
      ->set('profiles', (string) $form_state->getValue('profiles'))
      ->set('share', (bool) $form_state->getValue('share'))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
