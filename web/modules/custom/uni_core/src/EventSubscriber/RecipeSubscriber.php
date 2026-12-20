<?php

declare(strict_types=1);

namespace Drupal\uni_core\EventSubscriber;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Recipe\RecipeAppliedEvent;
use Drupal\uni_core\ModelManager;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Builds feature content models after a recipe is applied.
 *
 * Recipes install modules in config-syncing mode, in which
 * hook_modules_installed() leaves the model alone. Building is idempotent,
 * so running it for every enabled module after a recipe is safe.
 */
final class RecipeSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly ModelManager $models,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  public static function getSubscribedEvents(): array {
    return [RecipeAppliedEvent::class => 'onRecipeApplied'];
  }

  public function onRecipeApplied(RecipeAppliedEvent $event): void {
    foreach (array_keys($this->moduleHandler->getModuleList()) as $module) {
      $this->models->install($module);
    }
    // Let features react once every model exists (e.g. attach workflows).
    $this->moduleHandler->invokeAll('uni_models_built');
  }

}
