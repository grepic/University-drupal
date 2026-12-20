<?php

declare(strict_types=1);

namespace Drupal\uni_forms\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\uni_forms\Processor;
use Drupal\uni_forms\Spec;
use Drupal\node\NodeInterface;

/**
 * Renders a uni_form node's field definitions as a Drupal form.
 */
final class UniForm extends FormBase {

  public function getFormId(): string {
    return 'uni_forms_fill';
  }

  public static function title(NodeInterface $node): string {
    return (string) $node->label();
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL, ?NodeInterface $context = NULL): array {
    if (!$node || $node->bundle() !== 'uni_form') {
      return $form;
    }
    $form_state->set('uni_form', $node->id());
    $form_state->set('uni_context', $context ? (int) $context->id() : 0);
    if (Processor::isFull($node)) {
      return ['full' => ['#markup' => '<div class="uni-form-full" role="status"><p>' . htmlspecialchars(Processor::fullMessage($node)) . '</p></div>'], '#cache' => ['max-age' => 0]];
    }
    $map = ['text' => 'textfield', 'email' => 'email', 'tel' => 'tel', 'number' => 'number', 'date' => 'date', 'textarea' => 'textarea', 'select' => 'select', 'radio' => 'radios', 'checkbox' => 'checkbox', 'file' => 'file'];
    $form['#attributes']['novalidate'] = 'novalidate';
    $form['#attributes']['class'][] = 'uni-form';
    $form['fields'] = ['#tree' => TRUE];
    foreach (Spec::parse((string) $node->get('field_form_spec')->value) as $f) {
      $el = ['#type' => $map[$f['type']], '#title' => $f['label'], '#required' => $f['required']];
      if ($f['type'] === 'file') {
        // Checked by Spec::upload_error(); Drupal's own required check does not see raw uploads.
        $el['#required'] = FALSE;
        $el['#description'] = $this->t('PDF, photo, Word, Excel or text file, up to 10 MB.') . ($f['required'] ? ' ' . $this->t('Required.') : '');
        $el['#attributes']['accept'] = '.' . implode(',.', Spec::FILE_TYPES);
        $form['#attributes']['enctype'] = 'multipart/form-data';
      }
      if ($f['options']) {
        $el['#options'] = array_combine($f['options'], $f['options']);
        if ($f['type'] === 'select') {
          $el['#empty_option'] = $this->t('- Choose -');
        }
      }
      $form['fields'][$f['name']] = $el;
    }
    // Spam traps: a hidden field that must stay empty and a minimum fill-in time.
    $form['website'] = ['#type' => 'textfield', '#title' => 'Website', '#attributes' => ['autocomplete' => 'off', 'tabindex' => '-1'], '#wrapper_attributes' => ['class' => ['visually-hidden'], 'aria-hidden' => 'true']];
    $form['started'] = ['#type' => 'hidden', '#value' => (string) \Drupal::time()->getRequestTime()];
    $form['actions'] = ['#type' => 'actions', 'submit' => ['#type' => 'submit', '#value' => $this->t('Send')]];
    $form['#cache']['max-age'] = 0;
    return $form;
  }

  private function node(FormStateInterface $form_state): ?NodeInterface {
    $node = \Drupal::entityTypeManager()->getStorage('node')->load($form_state->get('uni_form'));
    return $node instanceof NodeInterface ? $node : NULL;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $node = $this->node($form_state);
    if (!$node) {
      return;
    }
    $fields = Spec::parse((string) $node->get('field_form_spec')->value);
    [, $errors] = Spec::validate($fields, (array) $form_state->getValue('fields'));
    $uploads = self::uploads();
    foreach ($fields as $f) {
      if ($f['type'] === 'file' && ($err = Spec::upload_error($f, $uploads[$f['name']] ?? NULL)) !== '') {
        $errors[$f['name']] = $err;
      }
    }
    foreach ($errors as $name => $msg) {
      $form_state->setErrorByName('fields][' . $name, $msg);
    }
  }

  /**
   * Raw uploads of this request keyed by form field name.
   */
  private static function uploads(): array {
    $out = [];
    foreach ((array) \Drupal::request()->files->get('files', []) as $key => $file) {
      if ($file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile && str_starts_with((string) $key, 'fields_')) {
        $out[substr((string) $key, 7)] = ['name' => $file->getClientOriginalName(), 'size' => (int) $file->getSize(), 'error' => $file->getError(), 'tmp_name' => $file->getPathname()];
      }
    }
    return $out;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $node = $this->node($form_state);
    $input = $form_state->getUserInput();
    $spam = trim((string) ($input['website'] ?? '')) !== '' || (\Drupal::time()->getRequestTime() - (int) ($input['started'] ?? 0)) < 3;
    if ($node && !$spam) {
      $result = Processor::process($node, (array) $form_state->getValue('fields'), self::uploads(), (int) $form_state->get('uni_context'));
      if (!$result['ok']) {
        $this->messenger()->addError(implode(' ', $result['errors']));
        return;
      }
      $this->messenger()->addStatus($result['message']);
    }
    else {
      $msg = $node ? trim((string) $node->get('field_form_success')->value) : '';
      $this->messenger()->addStatus($msg !== '' ? $msg : $this->t('Thank you. We have received your form.'));
    }
    $context = (int) $form_state->get('uni_context');
    $back = $context ? \Drupal::entityTypeManager()->getStorage('node')->load($context) : $node;
    if ($back instanceof NodeInterface) {
      $form_state->setRedirectUrl($back->toUrl());
    }
  }

}
