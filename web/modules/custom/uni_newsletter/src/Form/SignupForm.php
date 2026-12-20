<?php

declare(strict_types=1);

namespace Drupal\uni_newsletter\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Email updates sign-up.
 */
final class SignupForm extends FormBase {

  public function getFormId(): string {
    return 'uni_newsletter_signup';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $lists = \Drupal::service('uni_newsletter.manager')->lists();
    $form['email'] = ['#type' => 'email', '#title' => $this->t('Email'), '#required' => TRUE, '#attributes' => ['autocomplete' => 'email']];
    $form['lists'] = ['#type' => 'checkboxes', '#title' => $this->t('Topics'), '#options' => $lists, '#default_value' => array_keys($lists)];
    $form['consent'] = ['#type' => 'checkbox', '#title' => $this->t('I agree to receive these emails. I can unsubscribe at any time.'), '#required' => TRUE];
    $form['website'] = ['#type' => 'textfield', '#title' => 'Website', '#attributes' => ['autocomplete' => 'off', 'tabindex' => '-1'], '#wrapper_attributes' => ['class' => ['visually-hidden'], 'aria-hidden' => 'true']];
    $form['actions'] = ['#type' => 'actions', 'submit' => ['#type' => 'submit', '#value' => $this->t('Sign up')]];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!array_filter((array) $form_state->getValue('lists'))) {
      $form_state->setErrorByName('lists', $this->t('Choose at least one topic.'));
    }
    $flood = \Drupal::flood();
    if (!$flood->isAllowed('uni_newsletter.signup', 10, 3600)) {
      $form_state->setErrorByName('email', $this->t('Too many sign-ups from your connection. Try again later.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    \Drupal::flood()->register('uni_newsletter.signup', 3600);
    if (trim((string) ($form_state->getUserInput()['website'] ?? '')) === '') {
      \Drupal::service('uni_newsletter.manager')->subscribe((string) $form_state->getValue('email'), array_keys(array_filter((array) $form_state->getValue('lists'))));
    }
    $this->messenger()->addStatus($this->t('Almost done. Check your email and click the link to confirm.'));
  }

}
