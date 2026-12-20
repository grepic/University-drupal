<?php

declare(strict_types=1);

namespace Drupal\uni_sso\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Identity provider settings.
 */
final class SettingsForm extends ConfigFormBase {

  protected function getEditableConfigNames(): array {
    return ['uni_sso.settings'];
  }

  public function getFormId(): string {
    return 'uni_sso_settings';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $c = $this->config('uni_sso.settings');
    $form['help'] = ['#markup' => '<p>' . $this->t('Redirect URI to register with the identity provider: <code>@uri</code>', ['@uri' => Url::fromRoute('uni_sso.callback', [], ['absolute' => TRUE])->toString()]) . '</p>'];
    $form['issuer'] = ['#type' => 'url', '#title' => $this->t('Issuer URL'), '#default_value' => $c->get('issuer'), '#placeholder' => 'https://login.microsoftonline.com/TENANT/v2.0'];
    $form['client_id'] = ['#type' => 'textfield', '#title' => $this->t('Client ID'), '#default_value' => $c->get('client_id')];
    $form['client_secret'] = ['#type' => 'password', '#title' => $this->t('Client secret'), '#description' => $c->get('client_secret') ? $this->t('Saved. Leave empty to keep it.') : ''];
    $form['domains'] = ['#type' => 'textarea', '#rows' => 2, '#title' => $this->t('Email domains that may create an account (one per line)'), '#default_value' => $c->get('domains')];
    $form['mapping'] = ['#type' => 'textarea', '#rows' => 4, '#title' => $this->t('Group to role mapping (one "group = role" per line)'), '#default_value' => $c->get('mapping')];
    $form['groups_claim'] = ['#type' => 'textfield', '#title' => $this->t('Groups claim'), '#default_value' => $c->get('groups_claim') ?: 'groups'];
    $form['server'] = ['#type' => 'details', '#open' => (bool) $c->get('server_email'), '#title' => $this->t('Shibboleth, SAML or CAS through the web server'), '#description' => $this->t('Protect <code>/sso/server</code> with mod_shib, mod_auth_mellon or mod_auth_cas and name the attributes it sets.')];
    $form['server']['server_email'] = ['#type' => 'textfield', '#title' => $this->t('Email attribute (e.g. mail or eppn)'), '#default_value' => $c->get('server_email')];
    $form['server']['server_groups'] = ['#type' => 'textfield', '#title' => $this->t('Groups attribute (e.g. isMemberOf or affiliation)'), '#default_value' => $c->get('server_groups')];
    $form['button'] = ['#type' => 'textfield', '#title' => $this->t('Button text'), '#default_value' => $c->get('button')];
    return parent::buildForm($form, $form_state);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $issuer = trim((string) $form_state->getValue('issuer'));
    if ($issuer !== '' && !str_starts_with($issuer, 'https://')) {
      $form_state->setErrorByName('issuer', $this->t('The issuer must use https.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $c = $this->config('uni_sso.settings');
    foreach (['issuer', 'client_id', 'domains', 'mapping', 'button'] as $k) {
      $c->set($k, trim((string) $form_state->getValue($k)));
    }
    foreach (['server_email', 'server_groups'] as $k) {
      $v = trim((string) $form_state->getValue($k));
      $c->set($k, preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/', $v) && stripos($v, 'HTTP') !== 0 ? $v : '');
    }
    $c->set('groups_claim', preg_replace('/[^A-Za-z0-9_:\/.-]/', '', (string) $form_state->getValue('groups_claim')) ?: 'groups');
    if (($secret = trim((string) $form_state->getValue('client_secret'))) !== '') {
      $c->set('client_secret', $secret);
    }
    $c->save();
    parent::submitForm($form, $form_state);
  }

}
