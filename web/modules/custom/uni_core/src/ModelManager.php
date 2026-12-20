<?php

declare(strict_types=1);

namespace Drupal\uni_core;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Turns a module's *.uni_model.yml into node types, fields, vocabularies,
 * default terms, form/view displays and listing views.
 *
 * Everything created carries an enforced dependency on the declaring module,
 * so uninstalling the module (switching the feature off) removes it again.
 *
 * Model format (see any uni_* module):
 *
 * @code
 * types:
 *   uni_event:
 *     label: Event
 *     description: '...'
 *     path: events            # listing page (optional)
 *     sort: { field: start, order: ASC }
 *     upcoming: start          # only future items in the listing (optional)
 *     vocabularies: [uni_event_type]
 *     fields:
 *       start: { type: datetime, label: Starts, required: true }
 *       photos: { type: attachment, label: Files, multiple: true }
 * vocabularies:
 *   uni_event_type: { label: 'Event types', terms: [Community, Workshop] }
 * extend:                    # fields and vocabularies added to another feature's type
 *   uni_person:
 *     fields: { expertise: { type: textarea, label: Expertise } }
 *     vocabularies: [uni_school]
 * @endcode
 */
final class ModelManager {

  /**
   * Field type map: model type => [field type, storage settings, field settings].
   */
  private const TYPES = [
    'text' => ['string', ['max_length' => 255], []],
    'textarea' => ['string_long', [], []],
    'url' => ['link', [], ['link_type' => 17, 'title' => 0]],
    'email' => ['email', [], []],
    'tel' => ['telephone', [], []],
    'date' => ['datetime', ['datetime_type' => 'date'], []],
    'datetime' => ['datetime', ['datetime_type' => 'datetime'], []],
    'number' => ['decimal', ['precision' => 12, 'scale' => 6], []],
    'select' => ['list_string', [], []],
    'checkbox' => ['boolean', [], []],
    'attachment' => ['file', [], ['file_extensions' => 'pdf doc docx xls xlsx ppt pptx csv txt odt ods', 'file_directory' => 'documents/[date:custom:Y]-[date:custom:m]']],
    'post' => ['entity_reference', ['target_type' => 'node'], []],
    // Needs core Image; modules with image fields depend on drupal:image.
    'image' => ['image', [], ['file_extensions' => 'png jpg jpeg webp', 'alt_field' => TRUE, 'alt_field_required' => FALSE, 'file_directory' => 'images/[date:custom:Y]-[date:custom:m]']],
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleExtensionList $moduleList,
    private readonly EntityDisplayRepositoryInterface $displayRepository,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Reads a module's model, or NULL when it has none.
   */
  public function load(string $module): ?array {
    if (!$this->moduleList->exists($module)) {
      return NULL;
    }
    $file = $this->moduleList->getPath($module) . '/' . $module . '.uni_model.yml';
    if (!is_file($file)) {
      return NULL;
    }
    $model = Yaml::decode((string) file_get_contents($file));
    return is_array($model) ? $model : NULL;
  }

  /**
   * All university feature modules on disk: [name => ['installed' => bool, 'required' => bool, ...]].
   */
  public function features(): array {
    $out = [];
    foreach ($this->moduleList->getList() as $name => $ext) {
      if (!str_starts_with($name, 'uni_') || $name === 'uni_core') {
        continue;
      }
      $info = $ext->info;
      $out[$name] = [
        'name' => $info['name'] ?? $name,
        'description' => $info['description'] ?? '',
        'group' => $info['uni_group'] ?? 'Content',
        'required' => !empty($info['uni_required']),
        'installed' => $this->moduleHandler->moduleExists($name),
      ];
    }
    ksort($out);
    return $out;
  }

  /**
   * Node bundles a module declares.
   */
  public function bundles(string $module): array {
    return array_keys($this->load($module)['types'] ?? []);
  }

  /**
   * Field machine name for a model field. Max 32 characters.
   */
  public static function fieldName(string $bundle, string $key): string {
    $name = 'field_' . preg_replace('/^uni_/', '', $bundle) . '_' . $key;
    return substr($name, 0, 32);
  }

  /**
   * Field machine name for a vocabulary reference.
   */
  public static function vocabField(string $vid): string {
    return substr('field_' . preg_replace('/^uni_/', '', $vid), 0, 32);
  }

  /**
   * Builds the model of a module. Safe to run twice.
   */
  public function install(string $module): void {
    $model = $this->load($module);
    if (!$model) {
      return;
    }
    $enforced = ['enforced' => ['module' => [$module]]];

    foreach ($model['vocabularies'] ?? [] as $vid => $v) {
      $this->vocabulary($vid, $v, $enforced);
    }

    foreach ($model['types'] ?? [] as $bundle => $t) {
      $storage = $this->entityTypeManager->getStorage('node_type');
      if (!$storage->load($bundle)) {
        $type = $storage->create([
          'type' => $bundle,
          'name' => $t['label'] ?? $bundle,
          'description' => $t['description'] ?? '',
          'new_revision' => TRUE,
          'display_submitted' => FALSE,
          'preview_mode' => 1,
        ]);
        $type->set('dependencies', $enforced);
        $type->save();
      }

      $this->field('field_uni_summary', $bundle, 'Summary', 'string_long', [], [], FALSE, $enforced, 'Short summary shown in listings and search results.');
      $this->field('field_uni_body', $bundle, 'Body', 'text_long', [], [], FALSE, $enforced);

      $form = $this->displayRepository->getFormDisplay('node', $bundle);
      $view = $this->displayRepository->getViewDisplay('node', $bundle);
      $teaser = $this->displayRepository->getViewDisplay('node', $bundle, 'teaser');
      $form->setComponent('title', ['weight' => -10]);
      $form->setComponent('field_uni_summary', ['weight' => -9, 'type' => 'string_textarea', 'settings' => ['rows' => 3]]);
      $form->setComponent('field_uni_body', ['weight' => 50]);
      $view->setComponent('field_uni_body', ['label' => 'hidden', 'weight' => 50]);
      $teaser->setComponent('field_uni_summary', ['label' => 'hidden', 'weight' => 0]);

      $this->addFields($bundle, $t['fields'] ?? [], $t['vocabularies'] ?? [], $enforced, $form, $view, 0);

      $form->save();
      $view->save();
      $teaser->save();
      $this->grantEditor($bundle, $t['vocabularies'] ?? []);

      if (!empty($t['path'])) {
        $this->listing($module, $bundle, $t);
      }
    }

    // Fields this module adds to other features' types, and fields other installed modules add to this one's.
    foreach ($model['extend'] ?? [] as $bundle => $ext) {
      $this->extend($module, (string) $bundle, (array) $ext);
    }
    foreach (array_keys($this->moduleHandler->getModuleList()) as $other) {
      if ($other === $module || !str_starts_with($other, 'uni_')) {
        continue;
      }
      foreach ($this->load($other)['extend'] ?? [] as $bundle => $ext) {
        if (isset($model['types'][$bundle])) {
          $this->extend($other, (string) $bundle, (array) $ext);
        }
      }
    }
  }

  /**
   * Adds a module's extra fields and vocabularies to a type another module owns, if it exists.
   */
  private function extend(string $module, string $bundle, array $ext): void {
    if (!$this->entityTypeManager->getStorage('node_type')->load($bundle)) {
      return;
    }
    $form = $this->displayRepository->getFormDisplay('node', $bundle);
    $view = $this->displayRepository->getViewDisplay('node', $bundle);
    $this->addFields($bundle, $ext['fields'] ?? [], $ext['vocabularies'] ?? [], ['enforced' => ['module' => [$module]]], $form, $view, 20);
    $form->save();
    $view->save();
  }

  /**
   * Creates model fields and vocabulary references on a bundle and places them on the displays.
   */
  private function addFields(string $bundle, array $fields, array $vocabularies, array $enforced, $form, $view, int $weight): void {
    foreach ($fields as $key => $f) {
      $name = self::fieldName($bundle, (string) $key);
      [$type, $storageSettings, $fieldSettings] = self::TYPES[$f['type'] ?? 'text'] ?? self::TYPES['text'];
      if (($f['type'] ?? '') === 'select') {
        // Runtime format (value => label); Drupal converts it to config format on save.
        $storageSettings['allowed_values'] = [];
        foreach ($f['options'] ?? [] as $value => $label) {
          $storageSettings['allowed_values'][(string) $value] = (string) $label;
        }
      }
      if (($f['type'] ?? '') === 'post') {
        $fieldSettings['handler'] = 'default:node';
        $fieldSettings['handler_settings'] = ['target_bundles' => [($f['bundle'] ?? 'page') => ($f['bundle'] ?? 'page')]];
      }
      if (!empty($f['extensions'])) {
        $fieldSettings['file_extensions'] = (string) $f['extensions'];
      }
      if (!empty($f['uri_scheme'])) {
        $storageSettings['uri_scheme'] = (string) $f['uri_scheme'];
      }
      if ($type === 'image') {
        $this->ensureImageStyles();
      }
      $this->field($name, $bundle, $f['label'] ?? $key, $type, $storageSettings, $fieldSettings, !empty($f['required']), $enforced, $f['help'] ?? '', !empty($f['multiple']) ? -1 : 1);
      $weight++;
      $form->setComponent($name, ['weight' => $weight]);
      if (empty($f['hidden'])) {
        $view->setComponent($name, ['label' => 'inline', 'weight' => $weight] + $this->formatter($f['type'] ?? 'text'));
      }
    }
    foreach ($vocabularies as $vid) {
      $name = self::vocabField($vid);
      $this->field($name, $bundle, $this->vocabLabel($vid), 'entity_reference', ['target_type' => 'taxonomy_term'], [
        'handler' => 'default:taxonomy_term',
        'handler_settings' => ['target_bundles' => [$vid => $vid], 'auto_create' => FALSE],
      ], FALSE, $enforced, '', -1);
      $form->setComponent($name, ['type' => 'options_select', 'weight' => 40]);
      $view->setComponent($name, ['label' => 'inline', 'weight' => 45, 'type' => 'entity_reference_label']);
    }
  }

  /**
   * Lets the editing roles work with a feature's content.
   *
   * Content editor comes from the core recipe; Department author and Approver
   * from the uni_workflow feature. A role that does not exist is skipped.
   */
  private function grantEditor(string $bundle, array $vocabularies): void {
    $roles = [
      'content_editor' => ['create %s content', 'edit any %s content', 'edit own %s content', 'delete own %s content', 'view %s revisions', 'revert %s revisions'],
      'uni_author' => ['create %s content', 'edit own %s content', 'delete own %s content', 'view %s revisions'],
      'uni_approver' => ['create %s content', 'edit any %s content', 'edit own %s content', 'delete any %s content', 'view %s revisions', 'revert %s revisions'],
    ];
    foreach ($roles as $id => $patterns) {
      $role = $this->entityTypeManager->getStorage('user_role')->load($id);
      if (!$role) {
        continue;
      }
      foreach ($patterns as $pattern) {
        $role->grantPermission(sprintf($pattern, $bundle));
      }
      if ($id !== 'uni_author') {
        foreach ($vocabularies as $vid) {
          $role->grantPermission('create terms in ' . $vid);
          $role->grantPermission('edit terms in ' . $vid);
        }
      }
      $role->save();
    }
  }

  /**
   * Makes sure the image styles the image widget and pages use exist.
   *
   * Core Image ships them, but a site built from recipes can lack them, and
   * the edit form of an item with a picture then fails on the preview.
   */
  private function ensureImageStyles(): void {
    $storage = $this->entityTypeManager->getStorage('image_style');
    foreach (['thumbnail' => [100, 'Thumbnail (100×100)'], 'medium' => [220, 'Medium (220×220)'], 'large' => [480, 'Large (480×480)'], 'wide' => [1090, 'Wide (1090)']] as $id => [$size, $label]) {
      if ($storage->load($id)) {
        continue;
      }
      /** @var \Drupal\image\ImageStyleInterface $style */
      $style = $storage->create(['name' => $id, 'label' => $label]);
      $style->addImageEffect([
        'id' => 'image_scale',
        'weight' => 0,
        'data' => ['width' => $size, 'height' => $id === 'wide' ? NULL : $size, 'upscale' => FALSE],
      ]);
      $style->save();
    }
  }

  /**
   * Creates storage (if missing) and the bundle field.
   */
  private function field(string $name, string $bundle, string $label, string $type, array $storageSettings, array $fieldSettings, bool $required, array $enforced, string $help = '', int $cardinality = 1): void {
    $storages = $this->entityTypeManager->getStorage('field_storage_config');
    if (!$storages->load('node.' . $name)) {
      $storage = $storages->create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => $type,
        'settings' => $storageSettings,
        'cardinality' => $cardinality,
      ]);
      $storage->set('dependencies', $enforced);
      $storage->save();
    }
    $fields = $this->entityTypeManager->getStorage('field_config');
    if (!$fields->load('node.' . $bundle . '.' . $name)) {
      $field = $fields->create([
        'field_name' => $name,
        'entity_type' => 'node',
        'bundle' => $bundle,
        'label' => $label,
        'required' => $required,
        'description' => $help,
        'settings' => $fieldSettings,
      ]);
      $field->set('dependencies', $enforced);
      $field->save();
    }
  }

  private function formatter(string $type): array {
    return match ($type) {
      'datetime' => ['type' => 'datetime_default', 'settings' => ['format_type' => 'medium']],
      'date' => ['type' => 'datetime_default', 'settings' => ['format_type' => 'html_date']],
      'email' => ['type' => 'email_mailto'],
      'tel' => ['type' => 'telephone_link'],
      'post' => ['type' => 'entity_reference_label'],
      'attachment' => ['type' => 'file_default'],
      'image' => ['type' => 'image', 'settings' => ['image_style' => '']],
      default => [],
    };
  }

  private function vocabulary(string $vid, array $v, array $enforced): void {
    $storage = $this->entityTypeManager->getStorage('taxonomy_vocabulary');
    if (!$storage->load($vid)) {
      $vocab = $storage->create([
        'vid' => $vid,
        'name' => $v['label'] ?? $vid,
        'description' => $v['description'] ?? '',
      ]);
      $vocab->set('dependencies', $enforced);
      $vocab->save();
      $terms = $this->entityTypeManager->getStorage('taxonomy_term');
      foreach ($v['terms'] ?? [] as $weight => $name) {
        $terms->create(['vid' => $vid, 'name' => $name, 'weight' => $weight])->save();
      }
    }
  }

  private function vocabLabel(string $vid): string {
    $vocab = $this->entityTypeManager->getStorage('taxonomy_vocabulary')->load($vid);
    return $vocab ? (string) $vocab->label() : $vid;
  }

  /**
   * Creates a listing page view from the bundled template.
   */
  private function listing(string $module, string $bundle, array $t): void {
    $id = 'uni_' . preg_replace('/^uni_/', '', $bundle);
    $views = $this->entityTypeManager->getStorage('view');
    if ($views->load($id)) {
      return;
    }
    $data = Yaml::decode((string) file_get_contents(__DIR__ . '/../assets/listing-view.yml'));
    $data['id'] = $id;
    $data['label'] = $t['label_plural'] ?? ($t['label'] ?? $bundle);
    $data['description'] = 'Listing of ' . ($t['label'] ?? $bundle) . ' (uni_core).';
    $data['module'] = 'views';
    $data['tag'] = 'uni';
    $data['dependencies'] = ['enforced' => ['module' => [$module]]];

    $opts = &$data['display']['default']['display_options'];
    $opts['title'] = $data['label'];
    $opts['empty']['area_text_custom']['content'] = 'Nothing has been published yet.';
    unset($opts['empty']['node_listing_empty'], $opts['filters']['promote'], $opts['sorts']['sticky']);
    $opts['filters']['type'] = [
      'id' => 'type',
      'table' => 'node_field_data',
      'field' => 'type',
      'entity_type' => 'node',
      'entity_field' => 'type',
      'plugin_id' => 'bundle',
      'operator' => 'in',
      'value' => [$bundle => $bundle],
      'group' => 1,
    ];
    if (!empty($t['sort']['field'])) {
      $sortField = $t['sort']['field'];
      $order = strtoupper($t['sort']['order'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';
      if ($sortField === 'title') {
        $opts['sorts'] = ['title' => ['id' => 'title', 'table' => 'node_field_data', 'field' => 'title', 'entity_type' => 'node', 'entity_field' => 'title', 'plugin_id' => 'standard', 'order' => $order]];
      }
      else {
        $name = self::fieldName($bundle, $sortField);
        $opts['sorts'] = [$name . '_value' => ['id' => $name . '_value', 'table' => 'node__' . $name, 'field' => $name . '_value', 'plugin_id' => in_array($t['fields'][$sortField]['type'] ?? '', ['date', 'datetime'], TRUE) ? 'datetime' : 'standard', 'order' => $order] + (in_array($t['fields'][$sortField]['type'] ?? '', ['date', 'datetime'], TRUE) ? ['granularity' => 'second'] : [])];
      }
    }
    if (!empty($t['upcoming'])) {
      $name = self::fieldName($bundle, $t['upcoming']);
      $opts['filters'][$name . '_value'] = [
        'id' => $name . '_value',
        'table' => 'node__' . $name,
        'field' => $name . '_value',
        'plugin_id' => 'datetime',
        'operator' => '>=',
        'value' => ['min' => '', 'max' => '', 'value' => 'now', 'type' => 'offset'],
        'group' => 1,
      ];
    }
    $data['display']['page_1']['display_options']['path'] = $t['path'];
    $view = $views->create($data);
    $view->save();
  }

}
