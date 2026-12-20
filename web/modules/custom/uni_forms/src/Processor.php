<?php

declare(strict_types=1);

namespace Drupal\uni_forms;

use Drupal\Core\Site\Settings;
use Drupal\file\FileInterface;
use Drupal\node\NodeInterface;

/**
 * Handles one submission of a uni_form: validation, attachments, the place limit,
 * storage with a reference number, routing to the right department, facility bookings
 * without double booking and drafts suggested by the public.
 * Used by the page form and the JSON API.
 */
final class Processor {

  /**
   * Field value of the form node, or ''.
   */
  private static function value(NodeInterface $form, string $key): string {
    $name = 'field_form_' . $key;
    return $form->hasField($name) ? trim((string) $form->get($name)->value) : '';
  }

  public static function fields(NodeInterface $form): array {
    return Spec::parse(self::value($form, 'spec'));
  }

  public static function count(NodeInterface $form): int {
    return (int) \Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', 'uni_form_entry')->condition('field_form_entry_form', $form->id())->count()->execute();
  }

  public static function isFull(NodeInterface $form): bool {
    $limit = (int) self::value($form, 'limit');
    return $limit > 0 && self::count($form) >= $limit;
  }

  public static function fullMessage(NodeInterface $form): string {
    return self::value($form, 'full') ?: (string) t('Sorry, there are no places left.');
  }

  public static function successMessage(NodeInterface $form): string {
    return self::value($form, 'success') ?: (string) t('Thank you. We have received your form.');
  }

  /**
   * Secret for reference numbers.
   */
  public static function secret(): string {
    return Settings::getHashSalt() . 'uni-forms-ref';
  }

  /**
   * Status page address for a reference number.
   */
  public static function statusUrl(string $ref = ''): string {
    return \Drupal\Core\Url::fromRoute('uni_forms.status', [], ['absolute' => TRUE, 'query' => $ref !== '' ? ['ref' => $ref] : []])->toString();
  }

  /**
   * Public status of a tracked submission, or NULL. Personal answers are never included.
   */
  public static function status(string $ref): ?array {
    $id = Spec::ref_id($ref, self::secret());
    $entry = $id ? \Drupal::entityTypeManager()->getStorage('node')->load($id) : NULL;
    if (!$entry instanceof NodeInterface || $entry->bundle() !== 'uni_form_entry' || trim((string) $entry->get('field_form_entry_ref')->value) === '') {
      return NULL;
    }
    $status = (string) ($entry->get('field_form_entry_status')->value ?: 'new');
    $labels = $entry->getFieldDefinition('field_form_entry_status')->getFieldStorageDefinition()->getSetting('allowed_values');
    $form = $entry->get('field_form_entry_form')->entity;
    return [
      'ref' => (string) $entry->get('field_form_entry_ref')->value,
      'status' => $status,
      'label' => (string) ($labels[$status] ?? $status),
      'form' => $form ? (string) $form->label() : '',
      'submitted' => date('c', (int) $entry->getCreatedTime()),
      'updated' => date('c', (int) $entry->getChangedTime()),
    ];
  }

  /**
   * Confirmed bookings of a facility: published uni_booking nodes.
   *
   * @return array<int,array{0:string,1:string}>
   */
  public static function bookings(int $facility): array {
    if (!\Drupal::entityTypeManager()->getStorage('node_type')->load('uni_booking')) {
      return [];
    }
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $ids = \Drupal::entityQuery('node')->accessCheck(FALSE)->condition('type', 'uni_booking')->condition('status', 1)->condition('field_booking_facility', $facility)->range(0, 500)->execute();
    $out = [];
    foreach ($storage->loadMultiple($ids) as $b) {
      $out[] = [substr((string) $b->get('field_booking_start')->value, 0, 16), substr((string) $b->get('field_booking_end')->value, 0, 16)];
    }
    return $out;
  }

  /**
   * Saves one checked upload as a file entity, out of public reach where the site has private files.
   */
  private static function saveFile(array $upload): ?FileInterface {
    $fs = \Drupal::service('file_system');
    $private = \Drupal::service('stream_wrapper_manager')->isValidScheme('private') && Settings::get('file_private_path');
    $dir = $private ? 'private://uni_forms' : 'public://uni_forms';
    $fs->prepareDirectory($dir, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY | \Drupal\Core\File\FileSystemInterface::MODIFY_PERMISSIONS);
    if (!$private && !is_file($dir . '/.htaccess')) {
      file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    $tmp = (string) ($upload['tmp_name'] ?? '');
    $name = Spec::stored_name((string) $upload['name'], bin2hex(random_bytes(8)));
    $dest = $dir . '/' . $name;
    $ok = is_uploaded_file($tmp) ? $fs->moveUploadedFile($tmp, $dest) : (\Drupal::state()->get('uni_forms.allow_local_files', FALSE) && is_file($tmp) && copy($tmp, $fs->realpath($dir) . '/' . $name));
    if (!$ok) {
      return NULL;
    }
    $file = \Drupal::entityTypeManager()->getStorage('file')->create(['uri' => $dest, 'filename' => basename(str_replace(['\\', '/'], '-', (string) $upload['name'])), 'status' => 1, 'uid' => 0]);
    $file->save();
    return $file;
  }

  /**
   * First email answer, or ''.
   */
  private static function emailOf(array $fields, array $values): string {
    foreach ($fields as $f) {
      if ($f['type'] === 'email' && !empty($values[$f['name']])) {
        return (string) $values[$f['name']];
      }
    }
    return '';
  }

  /**
   * @param array $files Uploads keyed by field name: ['name', 'size', 'error', 'tmp_name'].
   * @param int $context The node the form was shown on (a facility for bookings), or 0.
   *
   * @return array{ok:bool,errors:array<string,string>,values:array<string,mixed>,message:string,ref:string}
   */
  public static function process(NodeInterface $form, array $raw, array $files = [], int $context = 0): array {
    $fields = self::fields($form);
    [$values, $errors] = Spec::validate($fields, $raw);
    foreach ($fields as $f) {
      if ($f['type'] === 'file' && ($err = Spec::upload_error($f, $files[$f['name']] ?? NULL)) !== '') {
        $errors[$f['name']] = $err;
      }
    }
    $fail = static fn(array $e) => ['ok' => FALSE, 'errors' => $e, 'values' => $values, 'message' => '', 'ref' => ''];
    if ($errors) {
      return $fail($errors);
    }
    if (self::isFull($form)) {
      return $fail(['form' => self::fullMessage($form)]);
    }
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $bundle = self::value($form, 'creates');
    $contextNode = $context ? $storage->load($context) : NULL;
    $facility = ($contextNode instanceof NodeInterface && $contextNode->bundle() === 'uni_facility' && $bundle === 'uni_booking') ? (int) $contextNode->id() : 0;
    $draft = NULL;
    $definitions = [];
    $short = preg_replace('/^uni_/', '', $bundle);
    if ($bundle !== '' && \Drupal::entityTypeManager()->getStorage('node_type')->load($bundle)) {
      $definitions = \Drupal::service('entity_field.manager')->getFieldDefinitions('node', $bundle);
      $keys = [];
      foreach (array_keys($definitions) as $name) {
        if (str_starts_with($name, 'field_' . $short . '_')) {
          $keys[] = substr($name, strlen('field_' . $short . '_'));
        }
      }
      $draft = Spec::draft($fields, $values, $keys);
      if ($facility && !empty($draft['fields']['start']) && Spec::overlaps($draft['fields']['start'], $draft['fields']['end'] ?? '', self::bookings($facility))) {
        return $fail(['start' => (string) t('That time is already booked. Choose another date or time.')]);
      }
    }

    $lines = [];
    foreach ($fields as $f) {
      $lines[] = $f['label'] . ': ' . ($f['type'] === 'file' ? (string) ($files[$f['name']]['name'] ?? '') : ($values[$f['name']] ?? ''));
    }
    $saved = [];
    foreach ($fields as $f) {
      if ($f['type'] === 'file' && !empty($files[$f['name']]['name'])) {
        $file = self::saveFile($files[$f['name']]);
        if (!$file) {
          return $fail([$f['name'] => (string) t('The file could not be saved. Try again.')]);
        }
        $saved[] = ['target_id' => $file->id(), 'display' => 1, 'description' => $f['label']];
      }
    }
    $track = self::value($form, 'track') === '1';
    $email = self::emailOf($fields, $values);
    $entry = $storage->create([
      'type' => 'uni_form_entry',
      'title' => mb_substr($form->label() . ' – ' . date('Y-m-d H:i'), 0, 255),
      'status' => 0,
      'uid' => 0,
      'field_form_entry_form' => $form->id(),
      'field_form_entry_status' => 'new',
      'field_form_entry_data' => implode("\n", $lines),
    ]);
    if ($saved && $entry->hasField('field_form_entry_files')) {
      $entry->set('field_form_entry_files', $saved);
    }
    if ($entry->hasField('moderation_state')) {
      $entry->set('moderation_state', 'draft');
    }
    $entry->save();
    $ref = '';
    if ($track && $entry->hasField('field_form_entry_ref')) {
      $ref = Spec::ref((int) $entry->id(), self::secret());
      $entry->set('field_form_entry_ref', $ref);
      $entry->setNewRevision(FALSE);
      $entry->save();
      if ($email !== '') {
        \Drupal::keyValue('uni_forms_email')->set((string) $entry->id(), $email);
      }
    }

    if ($draft && $draft['title'] !== '') {
      $node = $storage->create(['type' => $bundle, 'title' => $draft['title'], 'status' => 0, 'uid' => 0]);
      if ($node->hasField('field_uni_body') && $draft['body'] !== '') {
        $node->set('field_uni_body', ['value' => nl2br(htmlspecialchars($draft['body'])), 'format' => 'basic_html']);
      }
      foreach ($draft['fields'] as $k => $v) {
        $name = 'field_' . $short . '_' . $k;
        if ($node->hasField($name)) {
          $type = $definitions[$name]->getType();
          if ($type === 'datetime') {
            $v = str_contains($v, 'T') || strlen($v) > 10 ? str_replace(' ', 'T', substr($v, 0, 16)) . ':00' : $v;
          }
          elseif ($type === 'boolean') {
            $v = $v !== '' ? 1 : 0;
          }
          elseif ($type === 'entity_reference') {
            continue;
          }
          $node->set($name, $type === 'link' ? ['uri' => $v] : $v);
        }
      }
      if ($facility && $node->hasField('field_booking_facility')) {
        $node->set('field_booking_facility', $facility);
      }
      if ($node->hasField('moderation_state')) {
        $node->set('moderation_state', 'review');
      }
      $node->save();
      if ($email !== '') {
        \Drupal::keyValue('uni_forms_requester')->set((string) $node->id(), $email);
      }
    }

    $to = Spec::route(self::value($form, 'routing'), $values, self::value($form, 'recipients'));
    $lang = \Drupal::languageManager()->getDefaultLanguage()->getId();
    $mail = \Drupal::service('plugin.manager.mail');
    if ($to) {
      if ($ref !== '') {
        array_unshift($lines, 'Reference: ' . $ref, '');
      }
      $lines[] = '';
      $lines[] = $entry->toUrl('edit-form', ['absolute' => TRUE])->toString();
      $mail->mail('uni_forms', 'submission', implode(', ', $to), $lang, ['form' => $form->label() . ($ref !== '' ? ' ' . $ref : ''), 'lines' => $lines]);
    }
    $message = self::successMessage($form);
    if ($ref !== '') {
      $message .= ' ' . t('Your reference number is @ref. You can check its status on the request status page.', ['@ref' => $ref]);
      if ($email !== '') {
        $mail->mail('uni_forms', 'received', $email, $lang, ['form' => $form->label(), 'ref' => $ref, 'url' => self::statusUrl($ref)]);
      }
    }
    \Drupal::moduleHandler()->invokeAll('uni_forms_submitted', [$form, $values]);
    return ['ok' => TRUE, 'errors' => [], 'values' => [], 'message' => $message, 'ref' => $ref];
  }

}
