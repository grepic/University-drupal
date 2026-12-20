<?php

declare(strict_types=1);

namespace Drupal\uni_seo;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

/**
 * Automatic metadata on top of what the module already prints: description
 * and canonical link where missing, Open Graph image, X cards, article times,
 * robots, breadcrumbs, titles with the content type, editor overrides, and
 * a sitemap. Everything comes from the content.
 */
final class AutoMeta {

  /** Bundles whose items read as dated articles. */
  public const ARTICLES = ['article', 'uni_news', 'uni_story', 'uni_press', 'uni_notice', 'uni_alert'];

  /** Editor overrides for a node translation. */
  public static function overrides(NodeInterface $node): array {
    $v = \Drupal::keyValue('uni_seo')->get($node->id() . ':' . $node->language()->getId(), []);
    return is_array($v) ? $v + ['title' => '', 'description' => '', 'noindex' => FALSE] : ['title' => '', 'description' => '', 'noindex' => FALSE];
  }

  public static function currentNode(): ?NodeInterface {
    $route = \Drupal::routeMatch();
    $node = $route->getParameter('node');
    return $node instanceof NodeInterface && $route->getRouteName() === 'entity.node.canonical' ? $node : NULL;
  }

  /** Plain text cut at a word boundary. */
  public static function clip(string $text, int $max = 155): string {
    $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($text, ENT_QUOTES, 'UTF-8'))));
    if (mb_strlen($text) <= $max) {
      return $text;
    }
    $cut = mb_substr($text, 0, $max - 1);
    $space = mb_strrpos($cut, ' ');
    return rtrim($space !== FALSE && $space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, " ,.;:–-") . '…';
  }

  public static function description(NodeInterface $node): string {
    $o = self::overrides($node);
    if ($o['description'] !== '') {
      return self::clip($o['description']);
    }
    foreach (['field_uni_summary', 'field_venue_tagline'] as $f) {
      if ($node->hasField($f) && !$node->get($f)->isEmpty()) {
        return self::clip((string) $node->get($f)->value);
      }
    }
    foreach (['field_uni_body', 'body'] as $f) {
      if ($node->hasField($f) && !$node->get($f)->isEmpty()) {
        return self::clip((string) $node->get($f)->value);
      }
    }
    return '';
  }

  public static function typeLabel(NodeInterface $node): string {
    if (in_array($node->bundle(), ['page', 'rest_venue'], TRUE)) {
      return '';
    }
    $type = \Drupal::entityTypeManager()->getStorage('node_type')->load($node->bundle());
    return $type ? (string) $type->label() : '';
  }

  /** First image on the node: [url, width, height, alt] or NULL. */
  public static function image(NodeInterface $node): ?array {
    foreach ($node->getFieldDefinitions() as $name => $def) {
      if ($def->getType() !== 'image' || $node->get($name)->isEmpty()) {
        continue;
      }
      $item = $node->get($name)->first();
      $file = $item->entity;
      if (!$file) {
        continue;
      }
      $etm = \Drupal::entityTypeManager();
      $style = $etm->hasDefinition('image_style') ? $etm->getStorage('image_style')->load('large') : NULL;
      $uri = $file->getFileUri();
      $url = $style ? $style->buildUrl($uri) : \Drupal::service('file_url_generator')->generateAbsoluteString($uri);
      return [$url, (int) $item->width, (int) $item->height, (string) $item->alt];
    }
    return NULL;
  }

  public static function isArticle(NodeInterface $node): bool {
    return in_array($node->bundle(), self::ARTICLES, TRUE);
  }

  /**
   * Adds the tags that are not already on the page.
   */
  public static function alter(array &$attachments): void {
    if (\Drupal::service('router.admin_context')->isAdminRoute()) {
      return;
    }
    $head = $attachments['#attached']['html_head'] ?? [];
    $has = [];
    foreach ($head as $item) {
      $attr = $item[0]['#attributes'] ?? [];
      $has[$attr['name'] ?? $attr['property'] ?? ''] = TRUE;
    }
    $links = $attachments['#attached']['html_head_link'] ?? [];
    $hasCanonical = FALSE;
    foreach ($links as $l) {
      if (($l[0]['rel'] ?? '') === 'canonical') {
        $hasCanonical = TRUE;
      }
    }
    $site = (string) \Drupal::config('system.site')->get('name');
    $node = self::currentNode();
    $front = \Drupal::service('path.matcher')->isFrontPage();
    $tags = [];
    $title = $node ? (string) $node->label() : $site;
    $desc = $node ? self::description($node) : self::clip((string) \Drupal::config('system.site')->get('slogan'));
    $url = $node ? $node->toUrl('canonical', ['absolute' => TRUE])->toString() : ($front ? Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString() : '');
    $noindex = $node && self::overrides($node)['noindex'];
    if ($desc !== '') {
      $tags[] = ['name', 'description', $desc];
      $tags[] = ['property', 'og:description', $desc];
      $tags[] = ['name', 'twitter:description', $desc];
    }
    $tags[] = ['property', 'og:title', $title];
    $tags[] = ['name', 'twitter:title', $title];
    $tags[] = ['property', 'og:site_name', $site];
    $tags[] = ['property', 'og:type', $node && self::isArticle($node) ? 'article' : ($node && $node->bundle() === 'rest_venue' ? 'restaurant.restaurant' : 'website')];
    if ($url !== '') {
      $tags[] = ['property', 'og:url', $url];
    }
    $img = $node ? self::image($node) : NULL;
    if (!$img) {
      $share = ShareImage::url($title, $node ? self::typeLabel($node) : '');
      $img = $share ? [$share, ShareImage::W, ShareImage::H, $title] : NULL;
    }
    if ($img) {
      $tags[] = ['property', 'og:image', $img[0]];
      if ($img[1]) {
        $tags[] = ['property', 'og:image:width', (string) $img[1]];
        $tags[] = ['property', 'og:image:height', (string) $img[2]];
      }
      if ($img[3] !== '') {
        $tags[] = ['property', 'og:image:alt', $img[3]];
      }
      $tags[] = ['name', 'twitter:image', $img[0]];
    }
    $tags[] = ['name', 'twitter:card', $img ? 'summary_large_image' : 'summary'];
    if ($node && self::isArticle($node)) {
      $tags[] = ['property', 'article:published_time', date(DATE_ATOM, (int) $node->getCreatedTime())];
      $tags[] = ['property', 'article:modified_time', date(DATE_ATOM, (int) $node->getChangedTime())];
    }
    $search = str_starts_with((string) \Drupal::routeMatch()->getRouteName(), 'search.') || str_contains((string) \Drupal::routeMatch()->getRouteName(), '_search.');
    $tags[] = ['name', 'robots', $noindex || $search ? 'noindex, follow' : 'max-image-preview:large'];
    foreach ($tags as [$attr, $key, $value]) {
      if (!empty($has[$key])) {
        continue;
      }
      $has[$key] = TRUE;
      $attachments['#attached']['html_head'][] = [['#tag' => 'meta', '#attributes' => [$attr => $key, 'content' => $value]], 'uni_seo_auto_' . str_replace(':', '_', $key)];
    }
    if ($url !== '' && !$hasCanonical && !$noindex) {
      $attachments['#attached']['html_head_link'][] = [['rel' => 'canonical', 'href' => $url], TRUE];
    }
    if ($node) {
      $crumbs = [[$site, Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString()]];
      $crumbs[] = [$title, $url];
      $list = [];
      foreach ($crumbs as $i => [$name, $link]) {
        $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $link];
      }
      $json = json_encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
      $attachments['#attached']['html_head'][] = [['#tag' => 'script', '#attributes' => ['type' => 'application/ld+json'], '#value' => \Drupal\Core\Render\Markup::create($json)], 'uni_seo_breadcrumbs'];
    }
    $attachments['#cache']['contexts'][] = 'url.path';
    $attachments['#cache']['contexts'][] = 'languages:language_interface';
  }

  /** Browser tab title: "Item – Type | Site", or the editor's title. */
  public static function title(array &$variables): void {
    $node = self::currentNode();
    if (!$node || \Drupal::service('path.matcher')->isFrontPage()) {
      return;
    }
    $o = self::overrides($node);
    if ($o['title'] !== '') {
      $variables['head_title']['title'] = $o['title'];
      return;
    }
    $label = self::typeLabel($node);
    $current = (string) ($variables['head_title']['title'] ?? $node->label());
    if ($label !== '' && stripos(strip_tags($current), $label) === FALSE) {
      $variables['head_title']['title'] = strip_tags($current) . ' – ' . $label;
    }
  }

  /** "Search and sharing" on every node form. */
  public static function form(array &$form, FormStateInterface $form_state): void {
    $node = $form_state->getFormObject()->getEntity();
    if (!$node instanceof NodeInterface) {
      return;
    }
    $o = $node->isNew() ? ['title' => '', 'description' => '', 'noindex' => FALSE] : self::overrides($node);
    $form['uni_seo_box'] = [
      '#type' => 'details',
      '#title' => t('Search and sharing'),
      '#group' => 'advanced',
      '#weight' => 90,
      '#description' => t('Filled in automatically from the content. Type here only to change it.'),
      'uni_seo_title' => ['#type' => 'textfield', '#title' => t('Title in search results'), '#maxlength' => 70, '#default_value' => $o['title'], '#attributes' => ['placeholder' => (string) $node->label()]],
      'uni_seo_description' => ['#type' => 'textarea', '#rows' => 2, '#title' => t('Description'), '#maxlength' => 160, '#default_value' => $o['description'], '#attributes' => ['placeholder' => $node->isNew() ? '' : self::description($node)]],
      'uni_seo_noindex' => ['#type' => 'checkbox', '#title' => t('Hide from search engines and the sitemap'), '#default_value' => (bool) $o['noindex']],
    ];
    foreach (array_keys($form['actions']) as $action) {
      if ($action !== 'preview' && isset($form['actions'][$action]['#type']) && $form['actions'][$action]['#type'] === 'submit') {
        $form['actions'][$action]['#submit'][] = [self::class, 'save'];
      }
    }
  }

  public static function save(array $form, FormStateInterface $form_state): void {
    $node = $form_state->getFormObject()->getEntity();
    if (!$node instanceof NodeInterface || !$node->id()) {
      return;
    }
    $value = [
      'title' => trim((string) $form_state->getValue('uni_seo_title')),
      'description' => trim((string) $form_state->getValue('uni_seo_description')),
      'noindex' => (bool) $form_state->getValue('uni_seo_noindex'),
    ];
    $key = $node->id() . ':' . $node->language()->getId();
    if ($value['title'] === '' && $value['description'] === '' && !$value['noindex']) {
      \Drupal::keyValue('uni_seo')->delete($key);
    }
    else {
      \Drupal::keyValue('uni_seo')->set($key, $value);
    }
    \Drupal\Core\Cache\Cache::invalidateTags(['node:' . $node->id()]);
  }

}
