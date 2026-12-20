<?php

/**
 * @file
 * Hooks provided by University Core.
 */

/**
 * Runs after a recipe was applied and every feature model has been built.
 *
 * Use it for work that needs the content types of other features, such as
 * attaching them to a workflow.
 */
function hook_uni_models_built(): void {
}
