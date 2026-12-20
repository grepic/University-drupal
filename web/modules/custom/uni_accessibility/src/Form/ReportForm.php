<?php

declare(strict_types=1);

namespace Drupal\uni_accessibility\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\uni_accessibility\Checker;

/**
 * Whole-site accessibility report with a "scan now" button.
 */
final class ReportForm extends FormBase {

  public function getFormId(): string {
    return 'uni_accessibility_report';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $last = (array) \Drupal::state()->get('uni_accessibility.last_scan', []);
    if ($last) {
      $form['summary'] = ['#markup' => '<p>' . $this->t('Last scan @date: @n pages checked, @w with problems, @i problems in all.', ['@date' => date('Y-m-d H:i', (int) $last['time']), '@n' => $last['scanned'], '@w' => $last['with_issues'], '@i' => $last['issues']]) . '</p>'];
    }
    $form['scan'] = ['#type' => 'submit', '#value' => $this->t('Scan the whole site now'), '#suffix' => ' ' . $this->t('The site is also scanned every week.')];
    $rows = [];
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    foreach (\Drupal::keyValue('uni_accessibility')->getAll() as $nid => $issues) {
      $node = $storage->load($nid);
      if (!$node || !$node->isPublished() || !$issues) {
        continue;
      }
      $rows[] = [
        ['data' => ['#type' => 'link', '#title' => $node->label(), '#url' => $node->toUrl('edit-form')]],
        implode('; ', array_unique(array_map(static fn($i) => Checker::message($i['code']), (array) $issues))),
      ];
    }
    $form['table'] = ['#type' => 'table', '#header' => [$this->t('Page'), $this->t('Problems')], '#rows' => $rows, '#empty' => $this->t('No problems found.')];
    $form['#cache']['max-age'] = 0;
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $sum = uni_accessibility_scan_all();
    $this->messenger()->addStatus($this->t('Checked @n pages.', ['@n' => $sum['scanned']]));
  }

}
