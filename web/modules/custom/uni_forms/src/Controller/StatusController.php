<?php

declare(strict_types=1);

namespace Drupal\uni_forms\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\uni_forms\Processor;
use Symfony\Component\HttpFoundation\Request;

/**
 * /request-status: a box for the reference number and the status of that request.
 */
final class StatusController extends ControllerBase {

  public function page(Request $request): array {
    $ref = trim((string) $request->query->get('ref', ''));
    $box = '<form class="uni-request-status" method="get" role="search"><div class="form-item"><label for="uni-ref">' . $this->t('Reference number') . '</label><div class="description" id="uni-ref-hint">' . $this->t('It is in the email we sent you, for example 1234-ABCD.') . '</div><input id="uni-ref" name="ref" value="' . Html::escape($ref) . '" aria-describedby="uni-ref-hint" autocomplete="off" class="form-text"></div><button type="submit" class="button">' . $this->t('Check status') . '</button></form>';
    $result = '';
    if ($ref !== '') {
      $s = Processor::status($ref);
      $result = $s
        ? '<div class="uni-request-result" role="status"><dl><dt>' . $this->t('Request') . '</dt><dd>' . Html::escape($s['form'] . ' ' . $s['ref']) . '</dd><dt>' . $this->t('Status') . '</dt><dd><strong>' . Html::escape($s['label']) . '</strong></dd><dt>' . $this->t('Sent') . '</dt><dd>' . Html::escape(substr($s['submitted'], 0, 10)) . '</dd><dt>' . $this->t('Last update') . '</dt><dd>' . Html::escape(substr($s['updated'], 0, 10)) . '</dd></dl></div>'
        : '<div class="messages messages--error" role="alert">' . $this->t('We could not find a request with that number. Check the number in your email.') . '</div>';
    }
    return ['#markup' => $box . $result, '#cache' => ['max-age' => 0], '#allowed_tags' => ['form', 'div', 'label', 'input', 'button', 'dl', 'dt', 'dd', 'strong']];
  }

}
