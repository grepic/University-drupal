<?php

declare(strict_types=1);

namespace Drupal\uni_seo;

/**
 * Share image for pages without a picture: a 1200×630 PNG with the site name,
 * the page title and its content type, in the header colours of the chosen
 * design. Files live in public://uni-share, named by a hash of what they show.
 */
final class ShareImage {

  public const W = 1200;
  public const H = 630;

  /** Header colours of the design picked in the theme settings. */
  public static function colors(): array {
    $theme = (string) \Drupal::config('system.theme')->get('default');
    $design = (string) (\Drupal::config($theme . '.settings')->get('design') ?? '');
    $path = \Drupal::service('extension.list.theme')->exists($theme) ? DRUPAL_ROOT . '/' . \Drupal::service('extension.list.theme')->getPath($theme) . '/css/designs.css' : '';
    $bg = '#1e3a8a';
    $fg = '#ffffff';
    if ($design !== '' && $path && is_readable($path)) {
      $css = (string) file_get_contents($path);
      if (preg_match('/\[data-design="' . preg_quote($design, '/') . '"\]\s*\{([^}]*)\}/', $css, $m)) {
        if (preg_match('/--[a-z]+-header-bg:\s*(#[0-9a-f]{6})/i', $m[1], $b)) {
          $bg = $b[1];
        }
        if (preg_match('/--[a-z]+-header-fg:\s*(#[0-9a-f]{6})/i', $m[1], $f)) {
          $fg = $f[1];
        }
      }
    }
    return [strtolower($bg), strtolower($fg)];
  }

  public static function font(): string {
    return dirname(__DIR__) . '/assets/DejaVuSans-Bold.ttf';
  }

  public static function supported(): bool {
    return function_exists('imagecreatetruecolor') && function_exists('imagettftext') && is_readable(self::font());
  }

  /** Absolute URL of the share image for a title, made on first use. */
  public static function url(string $title, string $label = ''): string {
    if (!self::supported()) {
      return '';
    }
    $site = (string) \Drupal::config('system.site')->get('name');
    [$bg, $fg] = self::colors();
    $hash = substr(md5(json_encode([$title, $label, $site, $bg, $fg, 2])), 0, 16);
    $uri = 'public://uni-share/' . $hash . '.png';
    $fs = \Drupal::service('file_system');
    $real = $fs->realpath($uri) ?: '';
    if (!$real || !file_exists($real)) {
      $dir = 'public://uni-share';
      $fs->prepareDirectory($dir, \Drupal\Core\File\FileSystemInterface::CREATE_DIRECTORY);
      $real = $fs->realpath($dir) . '/' . $hash . '.png';
      if (!self::render($real, $title, $label, $site, $bg, $fg)) {
        return '';
      }
    }
    return \Drupal::service('file_url_generator')->generateAbsoluteString($uri);
  }

  /** Splits text into lines that fit $width pixels. */
  public static function wrap(string $text, float $size, int $width, int $max): array {
    $lines = [];
    $line = '';
    foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
      $try = $line === '' ? $word : $line . ' ' . $word;
      $box = imagettfbbox($size, 0, self::font(), $try);
      if (abs($box[2] - $box[0]) > $width && $line !== '') {
        $lines[] = $line;
        $line = $word;
      }
      else {
        $line = $try;
      }
    }
    if ($line !== '') {
      $lines[] = $line;
    }
    if (count($lines) > $max) {
      $lines = array_slice($lines, 0, $max);
      $lines[$max - 1] = rtrim($lines[$max - 1], ' ,.;:') . '…';
    }
    return $lines;
  }

  public static function render(string $file, string $title, string $label, string $site, string $bg, string $fg): bool {
    $im = imagecreatetruecolor(self::W, self::H);
    $rgb = static fn(string $h) => [hexdec(substr($h, 1, 2)), hexdec(substr($h, 3, 2)), hexdec(substr($h, 5, 2))];
    [$br, $bgc, $bb] = $rgb($bg);
    [$fr, $fgc, $fb] = $rgb($fg);
    $back = imagecolorallocate($im, $br, $bgc, $bb);
    $text = imagecolorallocate($im, $fr, $fgc, $fb);
    $soft = imagecolorallocatealpha($im, $fr, $fgc, $fb, 50);
    imagefilledrectangle($im, 0, 0, self::W, self::H, $back);
    imagefilledrectangle($im, 80, 92, 200, 100, $text);
    imagettftext($im, 30, 0, 80, 160, $soft, self::font(), $site);
    $size = mb_strlen($title) > 60 ? 50 : 62;
    $y = 260;
    foreach (self::wrap($title !== '' ? $title : $site, $size, self::W - 160, 4) as $line) {
      imagettftext($im, $size, 0, 80, $y, $text, self::font(), $line);
      $y += (int) ($size * 1.35);
    }
    if ($label !== '') {
      imagettftext($im, 28, 0, 80, self::H - 70, $soft, self::font(), $label);
    }
    $ok = imagepng($im, $file, 6);
    imagedestroy($im);
    return $ok;
  }

}
