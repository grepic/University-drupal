<?php

/**
 * @file
 * Design picker on the theme settings page.
 */

declare(strict_types=1);

use Drupal\Core\Form\FormStateInterface;

/**
 * Implements hook_form_system_theme_settings_alter().
 */
function uni_base_form_system_theme_settings_alter(array &$form, FormStateInterface $form_state): void {
  require_once __DIR__ . '/uni_base.theme';
  $options = [];
  $notes = [];
  foreach (uni_base_designs() as $id => $d) {
    $options[$id] = $d['label'];
    $notes[] = $d['label'] . ': ' . $d['note'];
  }
  $form['uni_base_design'] = [
    '#type' => 'details',
    '#title' => t('Design'),
    '#open' => TRUE,
    '#weight' => -20,
    'design' => [
      '#type' => 'radios',
      '#title' => t('Design'),
      '#options' => $options,
      '#default_value' => theme_get_setting('design', 'uni_base') ?: 'institutional',
      '#description' => t('Same pages and content, another look. Every design meets WCAG 2.1 AA contrast.') . ' ' . implode(' ', $notes),
    ],
  ];
}
