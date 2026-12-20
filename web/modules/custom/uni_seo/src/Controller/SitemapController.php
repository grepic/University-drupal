<?php

declare(strict_types=1);

namespace Drupal\uni_seo\Controller;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\Core\Url;

/**
 * /sitemap.xml: every published page of every language, with its other
 * languages as hreflang links, and nothing an editor hid from search engines.
 */
final class SitemapController {

  public const LIMIT = 5000;

  public function build(): CacheableResponse {
    $storage = \Drupal::entityTypeManager()->getStorage('node');
    $ids = \Drupal::entityQuery('node')->accessCheck(TRUE)->condition('status', 1)->sort('changed', 'DESC')->range(0, self::LIMIT)->execute();
    $hidden = array_keys(array_filter(\Drupal::keyValue('uni_seo')->getAll(), static fn($v) => !empty($v['noindex'])));
    $out = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'];
    $front = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();
    $out[] = '<url><loc>' . htmlspecialchars($front, ENT_XML1) . '</loc></url>';
    foreach (array_chunk($ids, 100) as $chunk) {
      foreach ($storage->loadMultiple($chunk) as $node) {
        if (str_ends_with($node->bundle(), '_form_entry') || str_ends_with($node->bundle(), '_request')) {
          continue;
        }
        $langs = array_keys($node->getTranslationLanguages());
        $urls = [];
        foreach ($langs as $lc) {
          $tr = $node->getTranslation($lc);
          if (!$tr->isPublished() || in_array($node->id() . ':' . $lc, $hidden, TRUE)) {
            continue;
          }
          $urls[$lc] = $tr->toUrl('canonical', ['absolute' => TRUE, 'language' => \Drupal::languageManager()->getLanguage($lc)])->toString();
        }
        foreach ($urls as $lc => $loc) {
          $line = '<url><loc>' . htmlspecialchars($loc, ENT_XML1) . '</loc><lastmod>' . date('c', (int) $node->getTranslation($lc)->getChangedTime()) . '</lastmod>';
          if (count($urls) > 1) {
            foreach ($urls as $alc => $aloc) {
              $line .= '<xhtml:link rel="alternate" hreflang="' . htmlspecialchars($alc, ENT_XML1) . '" href="' . htmlspecialchars($aloc, ENT_XML1) . '"/>';
            }
          }
          $out[] = $line . '</url>';
        }
      }
    }
    $out[] = '</urlset>';
    $response = new CacheableResponse(implode("\n", $out), 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    $response->addCacheableDependency((new CacheableMetadata())->setCacheTags(['node_list'])->setCacheMaxAge(3600));
    return $response;
  }

}
