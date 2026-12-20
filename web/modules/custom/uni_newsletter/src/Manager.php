<?php

declare(strict_types=1);

namespace Drupal\uni_newsletter;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\PrivateKey;
use Drupal\Core\Site\Settings;
use Drupal\Core\Url;
use GuzzleHttp\ClientInterface;

/**
 * Stores subscribers, sends confirm emails and calls the webhook.
 */
final class Manager {

  public const TABLE = 'uni_newsletter_subscriber';

  public function __construct(
    private readonly Connection $db,
    private readonly ConfigFactoryInterface $config,
    private readonly MailManagerInterface $mail,
    private readonly ClientInterface $http,
    private readonly TimeInterface $time,
    private readonly PrivateKey $privateKey,
  ) {}

  public function lists(): array {
    return Newsletter::lists((string) $this->config->get('uni_newsletter.settings')->get('lists'));
  }

  private function secret(): string {
    return $this->privateKey->get() . Settings::getHashSalt() . 'uni_newsletter';
  }

  public function link(string $action, string $email): string {
    return Url::fromRoute('uni_newsletter.link', ['action' => $action], [
      'absolute' => TRUE,
      'query' => ['e' => $email, 't' => Newsletter::token($action, $email, $this->secret())],
    ])->toString();
  }

  public function verify(string $action, string $email, string $token): bool {
    return Newsletter::verify($action, $email, $token, $this->secret());
  }

  public function find(string $email): ?array {
    $row = $this->db->select(self::TABLE, 's')->fields('s')->condition('email', strtolower($email))->execute()->fetchAssoc();
    return $row ?: NULL;
  }

  /**
   * Starts a subscription. Returns '' or an error code.
   */
  public function subscribe(string $email, array $wanted): string {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      return 'email';
    }
    $lists = Newsletter::pick($wanted, $this->lists());
    if (!$lists) {
      return 'lists';
    }
    $row = $this->find($email);
    $this->db->merge(self::TABLE)->key('email', $email)
      ->insertFields(['email' => $email, 'lists' => implode(',', $lists), 'status' => 'pending', 'created' => $this->time->getRequestTime()])
      ->updateFields(['lists' => implode(',', $lists)])
      ->execute();
    if (!$row || $row['status'] !== 'confirmed') {
      $this->mail->mail('uni_newsletter', 'confirm', $email, \Drupal::languageManager()->getDefaultLanguage()->getId(), ['url' => $this->link('confirm', $email)]);
    }
    return '';
  }

  public function setStatus(string $email, string $status): ?array {
    $row = $this->find($email);
    if (!$row) {
      return NULL;
    }
    $fields = ['status' => $status];
    if ($status === 'confirmed') {
      $fields['confirmed'] = $this->time->getRequestTime();
    }
    $this->db->update(self::TABLE)->fields($fields)->condition('id', $row['id'])->execute();
    $this->webhook($status === 'confirmed' ? 'subscribed' : 'unsubscribed', $email, $status === 'confirmed' ? array_filter(explode(',', $row['lists'])) : []);
    return $row;
  }

  public function confirmed(): array {
    return $this->db->select(self::TABLE, 's')->fields('s', ['email', 'lists', 'confirmed'])->condition('status', 'confirmed')->orderBy('email')->execute()->fetchAll(\PDO::FETCH_ASSOC);
  }

  /**
   * Content type => topic map from the settings.
   */
  public function notifyMap(): array {
    return Newsletter::notify_map((string) $this->config->get('uni_newsletter.settings')->get('notify'), $this->lists());
  }

  /**
   * Tells the mailing tool, and optionally subscribers, about new content.
   *
   * Returns how many subscribers were emailed.
   */
  public function announce(string $topic, string $title, string $url, string $text): int {
    $this->post(['event' => 'published', 'topic' => $topic, 'title' => $title, 'url' => $url, 'text' => $text]);
    if (!$this->config->get('uni_newsletter.settings')->get('send')) {
      return 0;
    }
    $sent = 0;
    $lang = \Drupal::languageManager()->getDefaultLanguage()->getId();
    foreach ($this->confirmed() as $row) {
      if (Newsletter::wants((string) $row['lists'], $topic)) {
        $this->mail->mail('uni_newsletter', 'announce', $row['email'], $lang, [
          'title' => $title,
          'url' => $url,
          'text' => $text,
          'topic' => $this->lists()[$topic] ?? $topic,
          'unsubscribe' => $this->link('unsubscribe', $row['email']),
        ]);
        $sent++;
      }
    }
    return $sent;
  }

  private function webhook(string $event, string $email, array $lists): void {
    $this->post(['event' => $event, 'email' => $email, 'lists' => array_values($lists)]);
  }

  private function post(array $payload): void {
    $url = (string) $this->config->get('uni_newsletter.settings')->get('webhook');
    if (!str_starts_with($url, 'https://')) {
      return;
    }
    try {
      $this->http->request('POST', $url, ['timeout' => 5, 'json' => $payload]);
    }
    catch (\Throwable $e) {
      \Drupal::logger('uni_newsletter')->warning('Webhook failed: @m', ['@m' => $e->getMessage()]);
    }
  }

}
