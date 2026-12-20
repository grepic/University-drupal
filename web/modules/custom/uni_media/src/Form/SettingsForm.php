<?php

declare(strict_types=1);

namespace Drupal\uni_media\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Optional AI drafts of alt text.
 */
final class SettingsForm extends ConfigFormBase {

  public function getFormId(): string {
    return 'uni_media_settings';
  }

  protected function getEditableConfigNames(): array {
    return ['uni_media.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $c = $this->config('uni_media.settings');
    $form['intro'] = ['#markup' => '<p>' . $this->t('With a key, new images are sent to the AI service for a first draft of the alt text. Images leave your site, so check your privacy rules first. Drafts still go on the list to check.') . '</p>'];
    $form['provider'] = ['#type' => 'checkbox', '#title' => $this->t('Use Anthropic (Claude) for alt text drafts'), '#default_value' => $c->get('provider') === 'anthropic'];
    $form['key'] = ['#type' => 'password', '#title' => $this->t('API key'), '#description' => $c->get('key') ? $this->t('A key is saved. Leave empty to keep it.') : ''];
    $form['model'] = ['#type' => 'textfield', '#title' => $this->t('Model'), '#default_value' => $c->get('model'), '#attributes' => ['placeholder' => 'claude-haiku-5-5']];
    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $c = $this->config('uni_media.settings')
      ->set('provider', $form_state->getValue('provider') ? 'anthropic' : '')
      ->set('model', trim((string) $form_state->getValue('model')));
    if ((string) $form_state->getValue('key') !== '') {
      $c->set('key', trim((string) $form_state->getValue('key')));
    }
    $c->save();
    parent::submitForm($form, $form_state);
  }

}
