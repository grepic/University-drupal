<?php

declare(strict_types=1);

namespace Drupal\uni_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\uni_core\ModelManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists university features and their state.
 */
final class FeaturesController extends ControllerBase {

  public function __construct(private readonly ModelManager $model) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('uni_core.model'));
  }

  public function list(): array {
    $rows = [];
    foreach ($this->model->features() as $name => $f) {
      $rows[] = [
        ['data' => ['#markup' => '<strong>' . htmlspecialchars($f['name']) . '</strong><br><small>' . htmlspecialchars($f['description']) . '</small>']],
        $f['group'],
        $f['installed'] ? $this->t('On') : $this->t('Off'),
        $f['required'] ? $this->t('Required') : '',
        "drush uni:" . ($f['installed'] ? 'disable ' : 'enable ') . $name,
      ];
    }
    return [
      'links' => [
        '#type' => 'link',
        '#title' => $this->t('Switch features on the Extend page'),
        '#url' => Url::fromRoute('system.modules_list'),
      ],
      'table' => [
        '#type' => 'table',
        '#caption' => $this->t('Installed university features'),
        '#header' => [$this->t('Feature'), $this->t('Group'), $this->t('Status'), '', $this->t('Drush')],
        '#rows' => $rows,
      ],
    ];
  }

}
