<?php

declare(strict_types=1);

namespace Drupal\uni_analytics\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * GA4 measurement ID and consent mode.
 */
final class SettingsForm extends ConfigFormBase {

  protected function getEditableConfigNames(): array {
    return ['uni_analytics.settings'];
  }

  public function getFormId(): string {
    return 'uni_analytics_settings';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('uni_analytics.settings');
    $form['ga4'] = ['#type' => 'textfield', '#title' => $this->t('GA4 measurement ID'), '#default_value' => $config->get('ga4'), '#placeholder' => 'G-XXXXXXX'];
    $form['consent'] = [
      '#type' => 'radios',
      '#title' => $this->t('Consent'),
      '#options' => [
        'banner' => $this->t('Ask visitors first (consent banner, Google Consent Mode)'),
        'none' => $this->t('No banner (only where the law allows)'),
      ],
      '#default_value' => $config->get('consent') ?: 'banner',
    ];
    return parent::buildForm($form, $form_state);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $id = trim((string) $form_state->getValue('ga4'));
    if ($id !== '' && uni_analytics_clean_id($id) === '') {
      $form_state->setErrorByName('ga4', $this->t('Enter an ID like G-ABC1234.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('uni_analytics.settings')
      ->set('ga4', uni_analytics_clean_id((string) $form_state->getValue('ga4')))
      ->set('consent', $form_state->getValue('consent') === 'none' ? 'none' : 'banner')
      ->save();
    parent::submitForm($form, $form_state);
  }

}
