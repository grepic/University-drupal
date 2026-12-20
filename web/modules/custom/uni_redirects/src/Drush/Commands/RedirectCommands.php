<?php

declare(strict_types=1);

namespace Drupal\uni_redirects\Drush\Commands;

use Drupal\Core\Database\Connection;
use Drupal\uni_redirects\Normalizer;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * drush uni:redirects-import old-site-map.csv
 */
final class RedirectCommands extends DrushCommands {

  public function __construct(private readonly Connection $db) {
    parent::__construct();
  }

  public static function create(ContainerInterface $container): static {
    return new static($container->get('database'));
  }

  /**
   * Import redirects from a CSV with columns source,target[,code].
   */
  #[CLI\Command(name: 'uni:redirects-import')]
  #[CLI\Argument(name: 'file', description: 'CSV file.')]
  public function import(string $file): void {
    $count = 0;
    foreach (Normalizer::parse_csv((string) file_get_contents($file)) as $r) {
      $this->db->merge('uni_redirects')->key('source', $r['source'])->fields(['target' => $r['target'], 'code' => $r['code']])->execute();
      $count++;
    }
    $this->logger()->success("Imported $count redirects.");
  }

}
