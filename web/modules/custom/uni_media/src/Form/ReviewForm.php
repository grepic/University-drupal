<?php

declare(strict_types=1);

namespace Drupal\uni_media\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\uni_media\AltText;
use Drupal\node\Entity\Node;

/**
 * Content > Alt text to check: automatic alt text, images without it and
 * videos that need captions, with the alt text editable in place.
 */
final class ReviewForm extends FormBase {

  public function getFormId(): string {
    return 'uni_media_review';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['intro'] = ['#markup' => '<p>' . $this->t('Alt text filled in automatically is a first draft. Describe what the image shows and why it is on the page; tick Decorative for images that add nothing.') . '</p>'];
    $groups = ['auto' => $this->t('Filled in automatically'), 'missing' => $this->t('No alt text yet'), 'captions' => $this->t('Videos that need captions')];
    $entries = AltText::entries();
    $form['items'] = ['#tree' => TRUE];
    foreach ($groups as $state => $heading) {
      $rows = array_filter($entries, static fn($e) => $e['state'] === $state);
      $form[$state . '_heading'] = ['#markup' => '<h2>' . $heading . ' (' . count($rows) . ')</h2>'];
      if (!$rows) {
        $form[$state . '_empty'] = ['#markup' => '<p>' . $this->t('Nothing to check.') . '</p>'];
        continue;
      }
      foreach ($rows as $key => $e) {
        $id = md5($key);
        $form['items'][$id] = ['#type' => 'container'];
        $form['items'][$id]['key'] = ['#type' => 'value', '#value' => $key];
        $form['items'][$id]['what'] = ['#markup' => '<p><strong>' . htmlspecialchars((string) $e['file']) . '</strong> · ' . ($e['nid'] ? '<a href="/node/' . (int) $e['nid'] . '/edit">' . htmlspecialchars((string) $e['label']) . '</a>' : htmlspecialchars((string) $e['label'])) . '</p>'];
        if ($state === 'captions') {
          $form['items'][$id]['done'] = ['#type' => 'checkbox', '#title' => $this->t('Captions or a transcript are added')];
        }
        else {
          $form['items'][$id]['alt'] = ['#type' => 'textfield', '#title' => $this->t('Alt text'), '#default_value' => $e['alt'], '#maxlength' => 150];
          $form['items'][$id]['decorative'] = ['#type' => 'checkbox', '#title' => $this->t('Decorative (no alt text)')];
        }
      }
    }
    $form['actions'] = ['#type' => 'actions', 'submit' => ['#type' => 'submit', '#value' => $this->t('Save checked items')]];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $store = \Drupal::keyValue(AltText::STORE);
    foreach ((array) $form_state->getValue('items') as $row) {
      $key = (string) ($row['key'] ?? '');
      $entry = $store->get($key);
      if (!$entry) {
        continue;
      }
      if ($entry['state'] === 'captions') {
        if (!empty($row['done'])) {
          $store->delete($key);
          $store->set($key . ':done', TRUE);
        }
        continue;
      }
      $decorative = !empty($row['decorative']);
      $alt = $decorative ? '' : trim((string) ($row['alt'] ?? ''));
      [, $field, $delta] = explode(':', $key);
      $node = $entry['nid'] ? Node::load((int) $entry['nid']) : NULL;
      if ($node && $node->hasField($field) && $node->access('update') && isset($node->get($field)[(int) $delta])) {
        $node->get($field)[(int) $delta]->alt = $alt;
        $store->set($key, ['state' => $decorative ? 'decorative' : 'checked'] + $entry);
        $node->save();
      }
      if ($decorative) {
        $store->set($key, ['state' => 'decorative'] + $entry);
      }
      elseif ($alt !== '') {
        $store->delete($key);
      }
    }
    $this->messenger()->addStatus($this->t('Saved.'));
  }

}
