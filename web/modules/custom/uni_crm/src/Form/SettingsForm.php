<?php

declare(strict_types=1);

namespace Drupal\uni_crm\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Where request-information answers go.
 */
final class SettingsForm extends ConfigFormBase {

  public function getFormId(): string {
    return 'uni_crm_settings';
  }

  protected function getEditableConfigNames(): array {
    return ['uni_crm.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $c = $this->config('uni_crm.settings');
    $form['endpoint'] = ['#type' => 'url', '#title' => $this->t('Endpoint (https)'), '#default_value' => $c->get('endpoint'), '#description' => $this->t('Slate: the URL of a JSON source format. Salesforce: the Web-to-Lead address with format "form". HubSpot: the forms submission API.')];
    $form['format'] = ['#type' => 'select', '#title' => $this->t('Format'), '#options' => ['json' => 'JSON', 'form' => $this->t('Form post')], '#default_value' => $c->get('format')];
    $form['header'] = ['#type' => 'textfield', '#title' => $this->t('Authorization header (optional)'), '#default_value' => $c->get('header'), '#placeholder' => 'Authorization: Basic …', '#maxlength' => 600];
    $form['mapping'] = ['#type' => 'textarea', '#title' => $this->t('Field mapping, one per line: our_field = crm_field'), '#default_value' => $c->get('mapping'), '#rows' => 8];
    $log = array_reverse((array) \Drupal::state()->get('uni_crm.log', []));
    if ($log) {
      $form['log'] = ['#theme' => 'item_list', '#title' => $this->t('Recent failed sends'), '#items' => array_map(static fn($l) => $l['time'] . ' · form ' . $l['form'] . ' · HTTP ' . $l['code'] . ' ' . $l['err'], $log)];
    }
    return parent::buildForm($form, $form_state);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $url = (string) $form_state->getValue('endpoint');
    if ($url !== '' && !str_starts_with($url, 'https://')) {
      $form_state->setErrorByName('endpoint', $this->t('Use an https address.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('uni_crm.settings')
      ->set('endpoint', (string) $form_state->getValue('endpoint'))
      ->set('format', $form_state->getValue('format') === 'form' ? 'form' : 'json')
      ->set('header', trim((string) $form_state->getValue('header')))
      ->set('mapping', (string) $form_state->getValue('mapping'))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
