<?php

declare(strict_types=1);

namespace Drupal\uni_core\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\uni_core\Demo;
use Drupal\uni_core\DemoImport;
use Drupal\uni_core\Importer;
use Drupal\uni_core\ModelManager;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drush: uni:features, uni:enable, uni:disable, uni:profile, uni:demo, uni:import-site.
 */
final class UniCommands extends DrushCommands {

  public function __construct(
    private readonly ModelManager $model,
    private readonly ModuleInstallerInterface $installer,
  ) {
    parent::__construct();
  }

  public static function create(ContainerInterface $container): static {
    return new static($container->get('uni_core.model'), $container->get('module_installer'));
  }

  /**
   * List university features and whether they are on.
   */
  #[CLI\Command(name: 'uni:features')]
  #[CLI\FieldLabels(labels: ['feature' => 'Feature', 'group' => 'Group', 'status' => 'Status', 'required' => 'Required'])]
  public function features(array $options = ['format' => 'table']): RowsOfFields {
    $rows = [];
    foreach ($this->model->features() as $name => $f) {
      $rows[] = ['feature' => $name, 'group' => $f['group'], 'status' => $f['installed'] ? 'on' : 'off', 'required' => $f['required'] ? 'yes' : ''];
    }
    return new RowsOfFields($rows);
  }

  /**
   * Switch features on.
   */
  #[CLI\Command(name: 'uni:enable')]
  #[CLI\Argument(name: 'features', description: 'Feature modules, e.g. uni_events uni_meetings.')]
  public function enable(array $features): void {
    $this->installer->install($features);
    $this->logger()->success('Switched on: ' . implode(', ', $features));
  }

  /**
   * Switch features off (uninstalls the modules and removes their content types).
   */
  #[CLI\Command(name: 'uni:disable')]
  #[CLI\Argument(name: 'features', description: 'Feature modules.')]
  #[CLI\Option(name: 'force', description: 'Also switch off required features.')]
  public function disable(array $features, array $options = ['force' => FALSE]): void {
    $all = $this->model->features();
    $features = array_values(array_filter($features, fn($f) => isset($all[$f]) && ($options['force'] || !$all[$f]['required'])));
    if ($features) {
      $this->installer->uninstall($features);
    }
    $this->logger()->success('Switched off: ' . (implode(', ', $features) ?: 'nothing'));
  }

  /**
   * Apply a site profile (a recipe in recipes/) to the feature set.
   *
   * Switches on the uni_* modules the recipe installs and, unless --keep,
   * switches off other optional university features that have no content.
   */
  #[CLI\Command(name: 'uni:profile')]
  #[CLI\Argument(name: 'recipe', description: 'Recipe folder name, e.g. uni_municipal_standard.')]
  #[CLI\Option(name: 'keep', description: 'Keep features the profile does not list.')]
  #[CLI\Option(name: 'dry-run', description: 'Only print the plan.')]
  public function profile(string $recipe, array $options = ['keep' => FALSE, 'dry-run' => FALSE]): void {
    $file = DRUPAL_ROOT . '/../recipes/' . basename($recipe) . '/recipe.yml';
    if (!is_file($file)) {
      throw new \RuntimeException("Recipe $recipe not found in recipes/.");
    }
    $wanted = self::recipeModules($file);
    $all = $this->model->features();
    $enable = array_values(array_filter($wanted, fn($m) => isset($all[$m]) && !$all[$m]['installed']));
    $disable = [];
    if (!$options['keep']) {
      foreach ($all as $name => $f) {
        if ($f['installed'] && !$f['required'] && !in_array($name, $wanted, TRUE)) {
          $disable[] = $name;
        }
      }
    }
    $this->io()->writeln('Switch on: ' . (implode(', ', $enable) ?: '-'));
    $this->io()->writeln('Switch off: ' . (implode(', ', $disable) ?: '-'));
    if ($options['dry-run']) {
      return;
    }
    if ($enable) {
      $this->installer->install($enable);
    }
    if ($disable) {
      $this->installer->uninstall($disable);
    }
    $this->logger()->success("Profile $recipe applied.");
  }

  /**
   * Fill the site with demo content from a JSON file, or remove it.
   *
   * The same file works for uni-wordpress (wp uni demo) and the Next.js frontend (UNI_DEMO_FILE).
   */
  #[CLI\Command(name: 'uni:demo')]
  #[CLI\Argument(name: 'file', description: 'Demo file, e.g. web/modules/custom/uni_core/demo/riverton.json.')]
  #[CLI\Option(name: 'remove', description: 'Delete what an earlier run created.')]
  public function demo(string $file, array $options = ['remove' => FALSE]): void {
    if ($options['remove']) {
      $this->logger()->success(sprintf('Removed %d demo items.', DemoImport::remove()));
      return;
    }
    if (!is_readable($file)) {
      throw new \RuntimeException("Cannot read $file.");
    }
    [$data, $errors] = Demo::parse((string) file_get_contents($file));
    if ($errors) {
      throw new \RuntimeException("Fix the demo file first:\n" . implode("\n", $errors));
    }
    $all = $this->model->features();
    $enable = array_values(array_filter(DemoImport::modules($data['features']), fn($m) => isset($all[$m]) && !$all[$m]['installed']));
    if ($enable) {
      $this->installer->install($enable);
      $this->io()->writeln('Switched on: ' . implode(', ', $enable));
    }
    $result = DemoImport::run($data);
    foreach ($result['skipped'] as $msg) {
      $this->logger()->warning($msg);
    }
    $this->logger()->success(sprintf('Demo content ready: %d items.', $result['created']));
  }

  /**
   * Copy pages from an old website through its sitemap: main text only, unpublished, with redirects.
   */
  #[CLI\Command(name: 'uni:import-site')]
  #[CLI\Argument(name: 'url', description: 'Old site address or its sitemap.xml.')]
  #[CLI\Option(name: 'limit', description: 'Most pages to copy.')]
  #[CLI\Option(name: 'bundle', description: 'Content type for the copies.')]
  #[CLI\Option(name: 'publish', description: 'Publish instead of keeping them unpublished.')]
  #[CLI\Option(name: 'dry-run', description: 'Only list what would be copied.')]
  public function importSite(string $url, array $options = ['limit' => 50, 'bundle' => 'page', 'publish' => FALSE, 'dry-run' => FALSE]): void {
    $etm = \Drupal::entityTypeManager();
    if (!preg_match('#^https?://#', $url) || !$etm->getStorage('node_type')->load((string) $options['bundle'])) {
      throw new \RuntimeException('Give the old site address and an existing content type.');
    }
    $client = \Drupal::httpClient();
    $fetch = static function (string $u) use ($client): string {
      try {
        $res = $client->get($u, ['timeout' => 20, 'http_errors' => FALSE]);
        return $res->getStatusCode() === 200 ? (string) $res->getBody() : '';
      }
      catch (\Throwable) {
        return '';
      }
    };
    $limit = max(1, (int) $options['limit']);
    $queue = [str_ends_with((string) parse_url($url, PHP_URL_PATH), '.xml') ? $url : rtrim($url, '/') . '/sitemap.xml'];
    $pages = [];
    $seen = 0;
    $found = 0;
    while ($queue && $found < $limit && $seen < 25) {
      $seen++;
      $map = Importer::sitemap($fetch(array_shift($queue)));
      $queue = array_merge($queue, $map['sitemaps']);
      $pages = array_merge($pages, $map['pages']);
      $found = count($pages);
    }
    $pages = array_slice(array_values(array_unique($pages)), 0, $limit);
    if (!$pages) {
      throw new \RuntimeException('No pages found in the sitemap.');
    }
    $storage = $etm->getStorage('node');
    $done = 0;
    foreach ($pages as $page) {
      $p = Importer::extract($fetch($page), $page);
      if ($p['title'] === '' || trim(strip_tags($p['html'])) === '') {
        $this->logger()->warning("$page: no main text found.");
        continue;
      }
      $alias = '/' . Importer::slug($p['path']);
      if ($options['dry-run']) {
        $this->io()->writeln($p['path'] . ' → ' . $alias . ' (' . $p['title'] . ')');
        continue;
      }
      $node = $storage->create(['type' => $options['bundle'], 'title' => $p['title'], 'status' => $options['publish'] ? 1 : 0, 'uid' => 1]);
      if ($node->hasField('field_uni_summary')) {
        $node->set('field_uni_summary', $p['description']);
      }
      if ($node->hasField('field_uni_body')) {
        $node->set('field_uni_body', ['value' => $p['html'], 'format' => 'basic_html']);
      }
      if ($node->hasField('path')) {
        $node->set('path', ['alias' => $alias]);
      }
      $node->save();
      if ($p['path'] !== '/' && \Drupal::moduleHandler()->moduleExists('uni_redirects')) {
        $source = \Drupal\uni_redirects\Normalizer::normalize($p['path']);
        \Drupal::database()->merge('uni_redirects')->key('source', $source)->fields(['target' => $alias, 'code' => 301])->execute();
      }
      $done++;
    }
    $this->logger()->success($options['dry-run'] ? sprintf('%d pages would be copied.', count($pages)) : sprintf('Copied %d pages. Check them, then publish.', $done));
  }


  /**
   * uni_* modules a recipe installs, following its included recipes.
   */
  public static function recipeModules(string $file): array {
    $data = Yaml::decode((string) file_get_contents($file));
    $modules = array_values(array_filter($data['install'] ?? [], fn($m) => str_starts_with($m, 'uni_')));
    foreach ($data['recipes'] ?? [] as $sub) {
      $subFile = dirname($file, 2) . '/' . basename($sub) . '/recipe.yml';
      if (is_file($subFile)) {
        $modules = array_merge($modules, self::recipeModules($subFile));
      }
    }
    return array_values(array_unique($modules));
  }

}
