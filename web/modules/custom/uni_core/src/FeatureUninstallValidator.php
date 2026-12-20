<?php

declare(strict_types=1);

namespace Drupal\uni_core;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleUninstallValidatorInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;

/**
 * Stops a feature from being switched off while its content type has content,
 * because switching off deletes the content type and its fields.
 */
final class FeatureUninstallValidator implements ModuleUninstallValidatorInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly ModelManager $model,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    TranslationInterface $translation,
  ) {
    $this->stringTranslation = $translation;
  }

  public function validate($module): array {
    $reasons = [];
    foreach ($this->model->bundles($module) as $bundle) {
      $count = (int) $this->entityTypeManager->getStorage('node')->getQuery()
        ->accessCheck(FALSE)
        ->condition('type', $bundle)
        ->count()
        ->execute();
      if ($count > 0) {
        $reasons[] = $this->t('There are @count @bundle items. Delete them before switching this feature off.', ['@count' => $count, '@bundle' => $bundle]);
      }
    }
    return $reasons;
  }

}
