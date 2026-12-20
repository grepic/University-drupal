<?php

declare(strict_types=1);

namespace Drupal\uni_media;

use Drupal\node\NodeInterface;

/**
 * Alt text for images saved without it, and the list of what editors still
 * need to check. Automatic text is a first draft; only a person can say what
 * an image means on its page (WCAG 2.1, 1.1.1).
 */
final class AltText {

  public const STORE = 'uni_media.review';

  /**
   * Words from a file name, or '' for camera and screenshot names that say
   * nothing about the picture (IMG_1234, DSC01234, PXL_2026…, Screenshot…).
   */
  public static function fromFilename(string $name): string {
    $base = (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', basename($name));
    $base = (string) preg_replace('/(_\d+|-(scaled|rotated|\d+x\d+))$/i', '', $base);
    if (preg_match('/^(img|dsc|dscn|dcim|pxl|mvimg|gopr|dji|vid|mov|photo|image|screenshot|screen shot|scan|untitled|whatsapp)[\s_-]?[\d\s_.-]*/i', $base, $m) && strlen(trim((string) preg_replace('/[\d\s_.()-]+/', '', substr($base, strlen($m[0]))))) < 3) {
      return '';
    }
    $words = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[_\-.]+|(?<=[a-z])(?=[A-Z])/', ' ', $base)));
    $words = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/\b\d{6,}\b|\b(final|edit|copy|web|hi ?res|lo ?res|v\d+)\b/i', '', $words)));
    if (strlen((string) preg_replace('/[^a-z]/i', '', $words)) < 3) {
      return '';
    }
    return ucfirst(mb_strtolower($words));
  }

  /**
   * Fills empty alt text on a node's images and keeps the review list.
   */
  public static function presave(NodeInterface $node): void {
    $store = \Drupal::keyValue(self::STORE);
    foreach ($node->getFieldDefinitions() as $name => $def) {
      $type = $def->getType();
      if (!in_array($type, ['image', 'file'], TRUE) || $node->get($name)->isEmpty()) {
        continue;
      }
      foreach ($node->get($name) as $delta => $item) {
        $file = $item->entity;
        if (!$file) {
          continue;
        }
        $key = $node->uuid() . ':' . $name . ':' . $delta;
        $mime = (string) $file->getMimeType();
        if ($type === 'file') {
          if (str_starts_with($mime, 'video/') && !$store->has($key . ':done')) {
            $store->set($key, ['state' => 'captions', 'nid' => $node->id(), 'label' => $node->label(), 'file' => $file->getFilename(), 'alt' => '']);
          }
          continue;
        }
        $known = $store->get($key);
        $alt = trim((string) $item->alt);
        if ($alt === '' && ($known['state'] ?? '') === 'decorative') {
          continue;
        }
        if ($alt !== '') {
          // Changed by an editor: checked.
          if ($known && ($known['alt'] ?? '') !== $alt) {
            $store->delete($key);
          }
          continue;
        }
        $draft = self::ai((string) $file->getFileUri(), (string) $node->label()) ?: self::fromFilename((string) $file->getFilename());
        if ($draft !== '') {
          $item->alt = mb_substr($draft, 0, 150);
          $store->set($key, ['state' => 'auto', 'nid' => $node->id(), 'label' => $node->label(), 'file' => $file->getFilename(), 'alt' => $item->alt]);
        }
        elseif (!$known || ($known['state'] ?? '') !== 'decorative') {
          $store->set($key, ['state' => 'missing', 'nid' => $node->id(), 'label' => $node->label(), 'file' => $file->getFilename(), 'alt' => '']);
        }
      }
    }
  }

  /** A new node gets its id on the entries made before it had one. */
  public static function insert(NodeInterface $node): void {
    $store = \Drupal::keyValue(self::STORE);
    foreach ($store->getAll() as $key => $v) {
      if (is_array($v) && str_starts_with((string) $key, $node->uuid() . ':') && empty($v['nid'])) {
        $store->set($key, ['nid' => $node->id()] + $v);
      }
    }
  }

  /** Review entries still to check. */
  public static function entries(): array {
    $all = \Drupal::keyValue(self::STORE)->getAll();
    return array_filter($all, static fn($v) => is_array($v) && in_array($v['state'] ?? '', ['auto', 'missing', 'captions'], TRUE));
  }

  /** Optional AI draft; off unless an admin adds a key. */
  public static function ai(string $uri, string $page): string {
    $c = \Drupal::config('uni_media.settings');
    if ($c->get('provider') !== 'anthropic' || !$c->get('key')) {
      return '';
    }
    $path = \Drupal::service('file_system')->realpath($uri);
    if (!$path || !is_readable($path) || filesize($path) > 4 * 1024 * 1024) {
      return '';
    }
    $mime = mime_content_type($path) ?: 'image/jpeg';
    try {
      $res = \Drupal::httpClient()->post('https://api.anthropic.com/v1/messages', [
        'timeout' => 20,
        'headers' => ['x-api-key' => (string) $c->get('key'), 'anthropic-version' => '2023-06-01', 'content-type' => 'application/json'],
        'json' => [
          'model' => (string) ($c->get('model') ?: 'claude-haiku-5-5'),
          'max_tokens' => 100,
          'messages' => [[
            'role' => 'user',
            'content' => [
              ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode((string) file_get_contents($path))]],
              ['type' => 'text', 'text' => 'Write alt text for this image on a public website' . ($page !== '' ? ' (page: ' . $page . ')' : '') . '. One plain sentence, at most 125 characters, no "image of". Reply with the alt text only.'],
            ],
          ]],
        ],
      ]);
      $body = json_decode((string) $res->getBody(), TRUE);
      return mb_substr(strip_tags(trim((string) ($body['content'][0]['text'] ?? ''), " \"'\n")), 0, 150);
    }
    catch (\Throwable $e) {
      \Drupal::logger('uni_media')->warning('AI alt text failed: @m', ['@m' => $e->getMessage()]);
      return '';
    }
  }

}
