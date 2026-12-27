<?php

/**
 * @file
 * Smoke test run inside Drupal: drush php:script tests/smoke.php
 *
 * Expects uni_core and all uni_* modules installed (tests/run.sh does that).
 */

declare(strict_types=1);

use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\uni_accessibility\Checker;
use Drupal\uni_core\ModelManager;
use Drupal\uni_events\Ical;
use Drupal\uni_redirects\Normalizer;
use Drupal\uni_search\Synonyms;
use Drupal\node\Entity\Node;
use Symfony\Component\HttpFoundation\Request;

$failures = 0;
$checks = 0;
$ok = static function (bool $cond, string $what) use (&$failures, &$checks): void {
  $checks++;
  if (!$cond) {
    $failures++;
    fwrite(STDERR, "FAIL: $what\n");
  }
};

$etm = \Drupal::entityTypeManager();

// 1. Content model.
foreach (['uni_news', 'uni_event', 'uni_department', 'uni_service', 'uni_person', 'uni_document', 'uni_meeting', 'uni_alert', 'uni_bid', 'uni_faq', 'uni_job', 'uni_location', 'uni_degree', 'uni_course', 'uni_term_date', 'uni_disclosure'] as $bundle) {
  $ok((bool) $etm->getStorage('node_type')->load($bundle), "node type $bundle exists");
}
$ok((bool) $etm->getStorage('field_config')->load('node.uni_event.field_event_start'), 'event start field');
$ok((bool) $etm->getStorage('field_config')->load('node.uni_meeting.field_public_body'), 'meeting public body reference');
$ok(count($etm->getStorage('taxonomy_term')->loadByProperties(['vid' => 'uni_public_body'])) === 4, 'default terms seeded');
$ok(strlen(ModelManager::fieldName('uni_department', 'processing_time')) <= 32, 'field names fit 32 characters');

// 2. Config schema of everything uni_core created.
$checker = new class {
  use SchemaCheckTrait;

  public function check(string $name, array $data) {
    return $this->checkConfigSchema(\Drupal::service('config.typed'), $name, $data);
  }

};
foreach (\Drupal::configFactory()->listAll() as $name) {
  if (preg_match('/(uni_|field_uni_|\.uni_)/', $name)) {
    $result = $checker->check($name, \Drupal::config($name)->get());
    $ok($result === TRUE, "config schema: $name " . (is_array($result) ? json_encode(array_slice($result, 0, 3)) : ''));
  }
}

// 3. Events: listing shows only upcoming, iCal feed.
$future = (new DrupalDateTime('+10 days', 'UTC'))->format('Y-m-d\TH:i:s');
$past = (new DrupalDateTime('-10 days', 'UTC'))->format('Y-m-d\TH:i:s');
$e1 = Node::create(['type' => 'uni_event', 'title' => 'Future concert', 'status' => 1, 'moderation_state' => 'published', 'field_event_start' => $future]);
$e1->save();
Node::create(['type' => 'uni_event', 'title' => 'Past fair', 'status' => 1, 'moderation_state' => 'published', 'field_event_start' => $past])->save();
$view = \Drupal\views\Views::getView('uni_event');
$view->setDisplay('page_1');
$view->execute();
$titles = array_map(fn($r) => $r->_entity->label(), $view->result);
$ok($titles === ['Future concert'], 'events listing shows upcoming only: ' . json_encode($titles));
$ics = \Drupal::classResolver(\Drupal\uni_events\Controller\IcalController::class)->feed()->getContent();
$ok(substr_count($ics, 'BEGIN:VEVENT') === 1 && str_contains($ics, 'SUMMARY:Future concert'), 'iCal feed');
$ok(str_contains(Ical::fold(str_repeat('x', 200)), "\r\n "), 'iCal folding');

// 4. Alerts.
$a1 = Node::create(['type' => 'uni_alert', 'title' => 'Boil water notice', 'status' => 1, 'field_alert_severity' => 'emergency']);
$a1->save();
Node::create(['type' => 'uni_alert', 'title' => 'Old closure', 'status' => 1, 'field_alert_severity' => 'info', 'field_alert_expires' => $past])->save();
$active = array_map(fn($n) => $n->label(), uni_alerts_active());
$ok($active === ['Boil water notice'], 'only unexpired alerts: ' . json_encode($active));

// 5. Bids close after the deadline.
Node::create(['type' => 'uni_bid', 'title' => 'Website RFP', 'status' => 1, 'moderation_state' => 'published', 'field_bid_number' => '27-01', 'field_bid_status' => 'open', 'field_bid_due' => $past])->save();
$ok(uni_bids_close_expired() === 1, 'expired bid closed');

// 6. Accessibility check on save.
$page = Node::create(['type' => 'uni_news', 'title' => 'Budget', 'status' => 1, 'moderation_state' => 'published', 'field_uni_body' => ['value' => '<p><img src="x.jpg"> <a href="/b.pdf">click here</a></p>', 'format' => 'plain_text']]);
$page->save();
$codes = array_column(uni_accessibility_issues((int) $page->id()), 'code');
$ok(in_array('img-alt-missing', $codes, TRUE) && in_array('link-generic', $codes, TRUE), 'accessibility issues stored: ' . json_encode($codes));
$ok(Checker::check('<h2>Parks</h2><p><a href="/parks">All parks</a></p>') === [], 'clean content passes');

// 7. Redirects.
\Drupal::database()->merge('uni_redirects')->key('source', Normalizer::normalize('/Departments/Parks.aspx'))->fields(['target' => '/departments/parks', 'code' => 301])->execute();
$ok((bool) \Drupal::database()->select('uni_redirects', 'r')->fields('r', ['id'])->condition('source', Normalizer::normalize('/departments/PARKS.aspx'))->execute()->fetchField(), 'redirect lookup is case-insensitive');

// 8. Search API with synonyms.
\Drupal::configFactory()->getEditable('uni_search.settings')->set('synonyms', 'trash pickup = solid waste')->save();
Node::create(['type' => 'uni_service', 'title' => 'Solid waste collection', 'status' => 1, 'moderation_state' => 'published'])->save();
$res = json_decode(\Drupal::classResolver(\Drupal\uni_search\Controller\SearchController::class)->api(Request::create('/api/uni/search', 'GET', ['q' => 'trash pickup']))->getContent(), TRUE);
$ok(($res['results'][0]['title'] ?? '') === 'Solid waste collection', 'search API uses synonyms');
$ok(Synonyms::rewrite('garbage', Synonyms::parse('garbage = solid waste')) === 'solid waste', 'synonym parser');

// 9. Structured data.
$schema = uni_seo_node_schema($e1, 'https://example.org/e');
$ok(($schema['@type'] ?? '') === 'Event' && !empty($schema['startDate']), 'Event JSON-LD');

// 10. Workflow covers university types.
$wf = \Drupal\workflows\Entity\Workflow::load('uni_editorial');
$ok($wf && $wf->getTypePlugin()->appliesToEntityTypeAndBundle('node', 'uni_event') && !$wf->getTypePlugin()->appliesToEntityTypeAndBundle('node', 'uni_alert'), 'editorial workflow on university types');

// 11. Switching a feature off.
$validator = \Drupal::service('uni_core.uninstall_validator');
$ok($validator->validate('uni_events') !== [], 'cannot switch off a feature that has content');
$ok($validator->validate('uni_faq') === [], 'empty feature can be switched off');
\Drupal::service('module_installer')->uninstall(['uni_faq']);
$etm->getStorage('node_type')->resetCache();
$ok(!$etm->getStorage('node_type')->load('uni_faq') && !\Drupal\views\Views::getView('uni_faq'), 'switching off removes the content type and its listing');
\Drupal::service('module_installer')->install(['uni_faq']);
$ok((bool) $etm->getStorage('node_type')->load('uni_faq'), 'switching on again recreates it');


// Locale queues a translation import batch when features switch on; a CLI
// test has no batch runner, so drop it before submitting forms.
$pending_batch = &batch_get();
$pending_batch = [];

// Forms: definition, validation, stored entry, email.
\Drupal::configFactory()->getEditable('system.mail')->set('interface.default', 'test_mail_collector')->save();
\Drupal::state()->set('system.test_mail_collector', []);
$form = Node::create(['type' => 'uni_form', 'title' => 'Report a streetlight', 'status' => 1, 'moderation_state' => 'published', 'field_form_spec' => "text | Your name | required\nemail | Email | required\nselect | Problem | required | Out, Flickering", 'field_form_recipients' => 'works@city.test']);
$form->save();
$fs = new \Drupal\Core\Form\FormState();
$fs->setValues(['fields' => ['your_name' => 'Ana', 'email' => 'bad', 'problem' => 'Out']]);
\Drupal::formBuilder()->submitForm(\Drupal\uni_forms\Form\UniForm::class, $fs, $form);
$ok(isset($fs->getErrors()['fields][email']), 'form rejects bad email');
$fs = new \Drupal\Core\Form\FormState();
$fs->setValues(['fields' => ['your_name' => 'Ana', 'email' => 'ana@example.com', 'problem' => 'Out']]);
$fs->setUserInput(['started' => (string) (time() - 60), 'website' => '']);
\Drupal::formBuilder()->submitForm(\Drupal\uni_forms\Form\UniForm::class, $fs, $form);
$entries = $etm->getStorage('node')->loadByProperties(['type' => 'uni_form_entry']);
$entry = reset($entries);
$ok($entry && !$entry->isPublished() && str_contains((string) $entry->get('field_form_entry_data')->value, 'Problem: Out'), 'form entry stored unpublished');
$mails = \Drupal::state()->get('system.test_mail_collector', []);
$ok(count($mails) === 1 && $mails[0]['to'] === 'works@city.test', 'form emails recipients');

// Analytics: nothing without an ID, GA4 + consent banner with one.
$att = [];
uni_analytics_page_attachments($att);
$ok(empty($att['#attached']), 'no analytics without an ID');
\Drupal::configFactory()->getEditable('uni_analytics.settings')->set('ga4', 'G-TEST1234')->save();
$att = [];
uni_analytics_page_attachments($att);
$heads = json_encode($att['#attached']['html_head'] ?? []);
$ok(str_contains($heads, "analytics_storage:'denied'") && str_contains($heads, 'G-TEST1234') && in_array('uni_analytics/consent', $att['#attached']['library'] ?? [], TRUE), 'GA4 with consent mode');
$ok(uni_analytics_clean_id('g-abc123') === 'G-ABC123' && uni_analytics_clean_id('UA-1') === '', 'GA4 id validation');

// Portal: members-only content is hidden from anonymous visitors and listings.
$secret = Node::create(['type' => 'uni_news', 'title' => 'Members briefing', 'status' => 1, 'moderation_state' => 'published', 'field_uni_members_only' => 1]);
$secret->save();
$anon = \Drupal\user\Entity\User::getAnonymousUser();
$ok(!$secret->access('view', $anon), 'members-only hidden from anonymous');
$member = \Drupal\user\Entity\User::create(['name' => 'member', 'status' => 1, 'roles' => ['uni_member']]);
$member->save();
$ok($secret->access('view', $member), 'members can view members-only');
$switcher = \Drupal::service('account_switcher');
$switcher->switchTo($anon);
$visible = \Drupal::entityQuery('node')->accessCheck(TRUE)->condition('type', 'uni_news')->execute();
$switcher->switchBack();
$ok(!in_array($secret->id(), $visible, TRUE) && !in_array((string) $secret->id(), $visible, TRUE), 'members-only left out of anonymous queries');
file_put_contents('public://board-packet.txt', 'packet');
$packetFile = \Drupal\file\Entity\File::create(['uri' => 'public://board-packet.txt', 'status' => 1]);
$packetFile->save();
$packetDoc = Node::create(['type' => 'uni_document', 'title' => 'Board packet file', 'status' => 1, 'moderation_state' => 'published', 'field_document_file' => $packetFile->id(), 'field_uni_members_only' => 1]);
$packetDoc->save();
$packetFile = $etm->getStorage('file')->loadUnchanged($packetFile->id());
$ok(str_starts_with($packetFile->getFileUri(), 'private://uni_portal/') && !file_exists('public://board-packet.txt'), 'file of members-only content is private');
$ok(!$packetFile->access('download', $anon) && $packetFile->access('download', $member), 'only members can download it');
$packetDoc->delete();


// Testimonials (student quotes).
$ok((bool) $etm->getStorage('node_type')->load('uni_testimonial'), 'testimonial type');
$quote = Node::create(['type' => 'uni_testimonial', 'title' => 'Quote', 'status' => 1, 'moderation_state' => 'published', 'field_testimonial_person' => 'Ana']);
$quote->save();
$ok(!Node::load($quote->id())->isPublished(), 'testimonial without consent stays unpublished');
$quote2 = Node::create(['type' => 'uni_testimonial', 'title' => 'Quote 2', 'status' => 1, 'moderation_state' => 'published', 'field_testimonial_person' => 'Ben', 'field_testimonial_consent' => 1]);
$quote2->save();
$ok(Node::load($quote2->id())->isPublished(), 'testimonial with consent can be published');

// Newsletter: double opt-in with signed links.
\Drupal::state()->set('system.test_mail_collector', []);
$nl = \Drupal::service('uni_newsletter.manager');
$ok($nl->subscribe('x', ['news']) === 'email' && $nl->subscribe('a@b.edu', ['nope']) === 'lists', 'newsletter validation');
$ok($nl->subscribe('Ana@City.edu', ['news', 'events']) === '' && $nl->find('ana@city.edu')['status'] === 'pending', 'newsletter pending until confirmed');
$mails = \Drupal::state()->get('system.test_mail_collector', []);
$ok(count($mails) === 1 && str_contains(implode("\n", (array) $mails[0]['body']), '/newsletter/confirm'), 'confirm email sent');
$ok($nl->verify('confirm', 'ana@city.edu', \Drupal\uni_newsletter\Newsletter::token('confirm', 'ana@city.edu', 'wrong')) === FALSE, 'forged link rejected');
preg_match('/t=([a-f0-9]+)/', $nl->link('confirm', 'ana@city.edu'), $m);
$ctl = \Drupal::classResolver(\Drupal\uni_newsletter\Controller\NewsletterController::class);
$ctl->link('confirm', Request::create('/newsletter/confirm', 'GET', ['e' => 'ana@city.edu', 't' => $m[1]]));
$ok($nl->find('ana@city.edu')['status'] === 'confirmed', 'confirm link works');
try {
  $ctl->link('unsubscribe', Request::create('/newsletter/unsubscribe', 'GET', ['e' => 'ana@city.edu', 't' => 'bad']));
  $rejected = FALSE;
}
catch (\Symfony\Component\HttpKernel\Exception\BadRequestHttpException) {
  $rejected = TRUE;
}
$ok($rejected && $nl->find('ana@city.edu')['status'] === 'confirmed', 'bad unsubscribe link rejected');
$api = \Drupal\uni_newsletter\Controller\ApiController::create(\Drupal::getContainer());
$res = $api->subscribe(Request::create('/api/uni/subscribe', 'POST', [], [], [], [], json_encode(['email' => 'lee@city.edu', 'lists' => ['news']])));
$ok($res->getStatusCode() === 422 && str_contains((string) $res->getContent(), 'consent_required'), 'API sign-up needs consent');
$res = $api->subscribe(Request::create('/api/uni/subscribe', 'POST', [], [], [], [], json_encode(['email' => 'lee@city.edu', 'lists' => ['news'], 'consent' => '1'])));
$ok($res->getStatusCode() === 201 && ($nl->find('lee@city.edu')['status'] ?? '') === 'pending', 'API sign-up stored as pending');

// Multilingual.
$ok((bool) \Drupal\language\Entity\ConfigurableLanguage::load('es'), 'Spanish added');
$ok(\Drupal::service('content_translation.manager')->isEnabled('node', 'uni_event'), 'events translatable');
$ok(\Drupal\field\Entity\FieldConfig::loadByName('node', 'uni_event', 'field_event_location')->isTranslatable() && !\Drupal\field\Entity\FieldConfig::loadByName('node', 'uni_event', 'field_event_start')->isTranslatable(), 'text translated, dates shared');

// SSO: button only once configured; claims checks.
$fs = new \Drupal\Core\Form\FormState();
$login = \Drupal::formBuilder()->buildForm('Drupal\user\Form\UserLoginForm', $fs);
$ok(!isset($login['uni_sso']), 'no SSO button until configured');
\Drupal::configFactory()->getEditable('uni_sso.settings')->set('issuer', 'https://idp.test')->set('client_id', 'c')->set('client_secret', 's')->save();
$fs = new \Drupal\Core\Form\FormState();
$login = \Drupal::formBuilder()->buildForm('Drupal\user\Form\UserLoginForm', $fs);
$ok(isset($login['uni_sso']), 'SSO button on login form');
$now = time();
$ok(\Drupal\uni_sso\Oidc::check_claims(['iss' => 'https://idp.test', 'aud' => 'c', 'exp' => $now + 60, 'nonce' => 'n', 'sub' => '1'], 'https://idp.test/', 'c', 'n', $now) === [], 'valid claims accepted');
$ok(in_array('nonce', \Drupal\uni_sso\Oidc::check_claims(['iss' => 'https://idp.test', 'aud' => 'c', 'exp' => $now + 60, 'nonce' => 'x', 'sub' => '1'], 'https://idp.test', 'c', 'n', $now), TRUE), 'nonce mismatch rejected');
$res = \Drupal::service('http_kernel')->handle(Request::create('/sso/callback', 'GET', ['state' => 'forged', 'code' => 'x']));
$ok($res->getStatusCode() === 302 && str_contains((string) $res->headers->get('Location'), '/user/login'), 'forged SSO callback refused');

// City features from closed RFPs: facilities, programs, boards, giving, history, slides.
foreach (['uni_facility', 'uni_program', 'uni_board', 'uni_campaign', 'uni_milestone', 'uni_slide'] as $bundle) {
  $ok((bool) $etm->getStorage('node_type')->load($bundle), "city type $bundle");
}

// Forms: routing by answer, limits, drafts of other content, JSON API.
\Drupal::state()->set('system.test_mail_collector', []);
$req = Node::create(['type' => 'uni_form', 'title' => 'Service request', 'status' => 1, 'moderation_state' => 'published',
  'field_form_spec' => "text | Your name | required\nselect | Problem | required | Pothole, Streetlight\ntextarea | Details",
  'field_form_recipients' => 'clerk@city.test', 'field_form_routing' => "Pothole = roads@city.test\nStreetlight = power@city.test"]);
$req->save();
$r = \Drupal\uni_forms\Processor::process($req, ['your_name' => 'Ana', 'problem' => 'Pothole', 'details' => 'Main St']);
$mails = \Drupal::state()->get('system.test_mail_collector', []);
$ok($r['ok'] && count($mails) === 1 && $mails[0]['to'] === 'roads@city.test', 'service request routed to the right department');
$class = Node::create(['type' => 'uni_form', 'title' => 'Swim class', 'status' => 1, 'moderation_state' => 'published',
  'field_form_spec' => "text | Your name | required", 'field_form_limit' => 1, 'field_form_full' => 'Class is full.']);
$class->save();
$ok(\Drupal\uni_forms\Processor::process($class, ['your_name' => 'A'])['ok'], 'first registration accepted');
$r2 = \Drupal\uni_forms\Processor::process($class, ['your_name' => 'B']);
$ok(!$r2['ok'] && ($r2['errors']['form'] ?? '') === 'Class is full.', 'registration closes when full');
$suggest = Node::create(['type' => 'uni_form', 'title' => 'Suggest an event', 'status' => 1, 'moderation_state' => 'published',
  'field_form_spec' => "text | Event title | required\ntextarea | Description", 'field_form_creates' => 'uni_event']);
$suggest->save();
\Drupal\uni_forms\Processor::process($suggest, ['event_title' => 'Farmers market', 'description' => 'Saturdays']);
$drafts = $etm->getStorage('node')->loadByProperties(['type' => 'uni_event', 'title' => 'Farmers market']);
$draft = reset($drafts);
$ok($draft && !$draft->isPublished(), 'suggested event saved as unpublished draft');
$fapi = \Drupal::classResolver(\Drupal\uni_forms\Controller\ApiController::class);
$res = $fapi->handle($req, Request::create('/api/uni/forms/' . $req->id(), 'GET'));
$json = json_decode((string) $res->getContent(), TRUE);
$ok(count($json['fields'] ?? []) === 3 && $json['full'] === FALSE, 'forms API lists fields');
$res = $fapi->handle($req, Request::create('/api/uni/forms/' . $req->id(), 'POST', [], [], [], [], json_encode(['values' => ['your_name' => 'Ben']])));
$ok($res->getStatusCode() === 422, 'forms API validates');
$res = $fapi->handle($req, Request::create('/api/uni/forms/' . $req->id(), 'POST', [], [], [], [], json_encode(['values' => ['your_name' => 'Ben', 'problem' => 'Streetlight']])));
$ok($res->getStatusCode() === 201, 'forms API accepts a valid submission');

// Unpublish on a date.
$old = Node::create(['type' => 'uni_news', 'title' => 'Old notice', 'status' => 1, 'moderation_state' => 'published']);
$old->save();
uni_workflow_set_expiry((int) $old->id(), date('Y-m-d', strtotime('-1 day')));
$ok(uni_workflow_expire() >= 1 && !Node::load($old->id())->isPublished(), 'expired content unpublished');

// Redirect API and search log.
$res = \Drupal::classResolver(\Drupal\uni_redirects\Controller\RedirectApi::class)->lookup(Request::create('/api/uni/redirect', 'GET', ['path' => '/Departments/Parks.aspx']));
$ok($res->getStatusCode() === 200 && (json_decode((string) $res->getContent(), TRUE)['target'] ?? '') === '/departments/parks', 'redirect API finds old address');
uni_search_log('Zebra Crossing Paint', 0);
uni_search_log('zebra crossing paint', 0);
$row = \Drupal::database()->select('uni_search_log', 'l')->fields('l')->condition('query', 'zebra crossing paint')->execute()->fetchAssoc();
$ok($row && (int) $row['n'] === 2, 'search words are counted');

// Publishing news emails confirmed subscribers of that topic.
\Drupal::configFactory()->getEditable('uni_newsletter.settings')->set('send', TRUE)->save();
\Drupal::state()->set('system.test_mail_collector', []);
$fresh = Node::create(['type' => 'uni_news', 'title' => 'Road closed', 'status' => 1, 'moderation_state' => 'published']);
$fresh->save();
$fresh->save();
$mails = array_values(array_filter(\Drupal::state()->get('system.test_mail_collector', []), static fn($m) => $m['key'] === 'announce'));
$ok(count($mails) === 1 && $mails[0]['to'] === 'ana@city.edu' && str_contains(implode("\n", (array) $mails[0]['body']), '/newsletter/unsubscribe'), 'published news emailed once, with unsubscribe link');

// Social, giving, slides, translate.
$ok(count(\Drupal\uni_social\Share::links('https://city.test/a', 'A')) === 5, 'share links');
$view = $etm->getViewBuilder('node')->view(Node::load($fresh->id()), 'full');
$view = \Drupal::service('renderer')->renderInIsolation($view);
$ok(str_contains((string) $view, 'facebook.com/sharer'), 'share links on pages');
$ok(uni_donations_progress(1000, 250) === 25 && uni_donations_progress(0, 5) === 0, 'giving progress');
$theme = \Drupal::config('system.theme')->get('default');
$ok((bool) \Drupal\block\Entity\Block::load($theme . '_uni_slides') && (bool) \Drupal\block\Entity\Block::load($theme . '_uni_social_profiles'), 'slides and social blocks placed');
$tb = \Drupal::service('plugin.manager.block')->createInstance('uni_translate', []);
$ok(isset($tb->build()['button']), 'translate button');

// Round 3: attachments, tracked requests, bookings, department calendars, media, business, figures,
// academics, quick links, accessibility report, llms.txt, pure helpers, demo files.
foreach (['uni_album', 'uni_stat', 'uni_degree', 'uni_course', 'uni_center', 'uni_booking', 'uni_sponsor', 'page'] as $bundle) {
  $ok((bool) $etm->getStorage('node_type')->load($bundle), "node type $bundle exists");
}
foreach (['field_person_expertise', 'field_person_publications', 'field_person_cv', 'field_school', 'field_subject'] as $f) {
  $ok((bool) $etm->getStorage('field_config')->load('node.uni_person.' . $f), "faculty field $f on directory");
}
$ok((bool) $etm->getStorage('field_config')->load('node.uni_event.field_event_department'), 'department calendar field');
$ok((bool) $etm->getStorage('field_config')->load('node.uni_facility.field_facility_tour_url'), 'virtual tour field');
$ok((bool) $etm->getStorage('field_config')->load('node.page.field_page_form'), 'page form field');

$ref = \Drupal\uni_forms\Spec::ref(77, 'x');
$ok(\Drupal\uni_forms\Spec::ref_id($ref, 'x') === 77 && \Drupal\uni_forms\Spec::ref_id($ref, 'y') === 0, 'reference numbers');
$ok(\Drupal\uni_forms\Spec::overlaps('2030-01-01T10:00', '2030-01-01T12:00', [['2030-01-01T11:00', '']]), 'booking overlap');
$ok(str_contains(\Drupal\uni_core\Llms::build(['name' => 'A', 'description' => '', 'url' => 'https://a/'], [], [['title' => 'T', 'url' => 'https://a/t']]), '- [T](https://a/t)'), 'llms builder');
$ok(\Drupal\uni_core\Importer::slug('/Departments/Parks.aspx') === 'parks', 'import slug');
$ok(\Drupal\uni_core\Demo::when('today+1', new \DateTimeImmutable('2030-01-01')) === '2030-01-02', 'relative demo dates');

\Drupal::state()->set('uni_forms.allow_local_files', TRUE);
\Drupal::state()->set('system.test_mail_collector', []);
$tmp = tempnam(sys_get_temp_dir(), 'uni');
file_put_contents($tmp, 'jpeg');
$tracked = Node::create(['type' => 'uni_form', 'title' => 'Report a concern', 'status' => 1, 'moderation_state' => 'published', 'field_form_spec' => "select | Problem | required | Pothole, Streetlight\nemail | Email | required\nfile | Photo", 'field_form_recipients' => 'clerk@city.edu', 'field_form_track' => 1]);
$tracked->save();
$bad = \Drupal\uni_forms\Processor::process($tracked, ['problem' => 'Pothole', 'email' => 'ana@example.com'], ['photo' => ['name' => 'x.exe', 'size' => 1, 'error' => 0, 'tmp_name' => $tmp]]);
$ok(!$bad['ok'] && isset($bad['errors']['photo']), 'bad attachment refused');
$r = \Drupal\uni_forms\Processor::process($tracked, ['problem' => 'Pothole', 'email' => 'ana@example.com'], ['photo' => ['name' => 'Hole on 5th.JPG', 'size' => 4, 'error' => 0, 'tmp_name' => $tmp]]);
$ok($r['ok'] && preg_match('/^\d+-[A-Z2-9]{4}$/', $r['ref']) === 1 && str_contains($r['message'], $r['ref']), 'tracked request gets a reference number');
$entry = Node::load((int) $r['ref']);
$ok($entry && $entry->get('field_form_entry_files')->count() === 1 && $entry->get('field_form_entry_files')->entity->getFilename() === 'Hole on 5th.JPG', 'attachment stored with the submission');
$mails = \Drupal::state()->get('system.test_mail_collector', []);
$ok(count(array_filter($mails, static fn($m) => $m['key'] === 'received' && $m['to'] === 'ana@example.com')) === 1, 'resident gets the reference number by email');
$res = \Drupal::service('http_kernel')->handle(Request::create('/api/uni/requests/' . $r['ref']));
$data = json_decode((string) $res->getContent(), TRUE);
$ok($res->getStatusCode() === 200 && ($data['label'] ?? '') === 'Received' && !str_contains((string) $res->getContent(), 'ana@'), 'status API without personal answers');
$res = \Drupal::service('http_kernel')->handle(Request::create('/api/uni/requests/' . ((int) $r['ref'] + 1) . '-AAAA'));
$ok($res->getStatusCode() === 404, 'wrong reference number not found');
\Drupal::state()->set('system.test_mail_collector', []);
$entry->set('field_form_entry_status', 'in_progress')->save();
$mails = array_values(array_filter(\Drupal::state()->get('system.test_mail_collector', []), static fn($m) => $m['key'] === 'status'));
$ok(count($mails) === 1 && str_contains((string) $mails[0]['subject'], 'In progress'), 'resident hears about status change');
$res = \Drupal::service('http_kernel')->handle(Request::create('/request-status', 'GET', ['ref' => $r['ref']]));
$ok($res->getStatusCode() === 200 && str_contains((string) $res->getContent(), 'In progress'), 'request status page');

$facility = Node::create(['type' => 'uni_facility', 'title' => 'Lakeside Pavilion', 'status' => 1, 'moderation_state' => 'published']);
$facility->save();
$day = date('Y-m-d', strtotime('+10 days'));
Node::create(['type' => 'uni_booking', 'title' => 'Smith reunion', 'status' => 1, 'moderation_state' => 'published', 'field_booking_facility' => $facility->id(), 'field_booking_start' => $day . 'T10:00:00', 'field_booking_end' => $day . 'T14:00:00'])->save();
$bookingForm = Node::create(['type' => 'uni_form', 'title' => 'Reserve', 'status' => 1, 'moderation_state' => 'published', 'field_form_spec' => "text | Name | required\nemail | Email | required\ntext | Start | required\ntext | End", 'field_form_creates' => 'uni_booking']);
$bookingForm->save();
$clash = \Drupal\uni_forms\Processor::process($bookingForm, ['name' => 'Lee party', 'email' => 'lee@example.com', 'start' => $day . 'T13:00', 'end' => $day . 'T16:00'], [], (int) $facility->id());
$ok(!$clash['ok'] && isset($clash['errors']['start']), 'taken time refused');
$fine = \Drupal\uni_forms\Processor::process($bookingForm, ['name' => 'Lee party', 'email' => 'lee@example.com', 'start' => $day . 'T15:00', 'end' => $day . 'T18:00'], [], (int) $facility->id());
$ok($fine['ok'], 'free time accepted');
$pending = $etm->getStorage('node')->loadByProperties(['type' => 'uni_booking', 'title' => 'Lee party']);
$pending = reset($pending);
$ok($pending && !$pending->isPublished() && (int) $pending->get('field_booking_facility')->target_id === (int) $facility->id(), 'booking waits for staff, tied to the facility');
\Drupal::state()->set('system.test_mail_collector', []);
$pending->setPublished()->set('moderation_state', 'published')->save();
$mails = array_values(array_filter(\Drupal::state()->get('system.test_mail_collector', []), static fn($m) => $m['key'] === 'approved'));
$ok(count($mails) === 1 && $mails[0]['to'] === 'lee@example.com' && str_contains(implode("\n", (array) $mails[0]['body']), 'Lakeside Pavilion'), 'booking confirmed by email');
$res = \Drupal::service('http_kernel')->handle(Request::create('/api/uni/facilities/' . $facility->id() . '/availability'));
$data = json_decode((string) $res->getContent(), TRUE);
$ok(count($data['busy'] ?? []) === 2 && !str_contains((string) $res->getContent(), 'Lee'), 'availability API: busy times only');
$ok(!$pending->access('view', new \Drupal\Core\Session\AnonymousUserSession()), 'bookings hidden from the public');
$html = (string) \Drupal::service('renderer')->renderInIsolation($etm->getViewBuilder('node')->view(Node::load($facility->id()), 'full'));
$ok(str_contains($html, 'Already booked'), 'facility page lists booked times');

$parks = Node::create(['type' => 'uni_department', 'title' => 'Parks', 'status' => 1, 'moderation_state' => 'published']);
$parks->save();
Node::create(['type' => 'uni_event', 'title' => 'Tree planting', 'status' => 1, 'moderation_state' => 'published', 'field_event_start' => $day . 'T10:00:00', 'field_event_department' => $parks->id()])->save();
Node::create(['type' => 'uni_event', 'title' => 'Budget hearing', 'status' => 1, 'moderation_state' => 'published', 'field_event_start' => $day . 'T18:00:00'])->save();
$res = \Drupal::service('http_kernel')->handle(Request::create('/events', 'GET', ['department' => $parks->id()]));
$ok(str_contains((string) $res->getContent(), 'Tree planting') && !str_contains((string) $res->getContent(), 'Budget hearing'), 'department calendar');
$res = \Drupal::service('http_kernel')->handle(Request::create('/events/calendar.ics', 'GET', ['department' => $parks->id()]));
$ok(str_contains((string) $res->getContent(), 'Tree planting') && !str_contains((string) $res->getContent(), 'Budget hearing'), 'department calendar file');

$story = Node::create(['type' => 'uni_album', 'title' => 'My SOIC years', 'status' => 1, 'moderation_state' => 'published', 'field_album_kind' => 'oral_history']);
$story->save();
$ok(!Node::load($story->id())->isPublished(), 'stories need consent');
$story = Node::load($story->id());
$story->set('field_album_consent', 1)->setPublished()->set('moderation_state', 'published')->save();
$ok(Node::load($story->id())->isPublished(), 'story published with consent');

Node::create(['type' => 'uni_stat', 'title' => 'residents', 'status' => 1, 'moderation_state' => 'published', 'field_stat_value' => '18,400'])->save();
$ok(str_contains((string) \Drupal::service('renderer')->renderInIsolation(uni_stats_build()), '18,400'), 'figures band');
$svc = Node::create(['type' => 'uni_service', 'title' => 'Pay a water bill', 'status' => 1, 'moderation_state' => 'published', 'field_service_icon' => 'pay']);
$svc->save();
$ql = (string) \Drupal::service('renderer')->renderInIsolation(uni_departments_quick_links_build());
$ok(str_contains($ql, 'Pay a water bill') && str_contains($ql, '<svg'), 'quick links with icons');
$ok((bool) \Drupal\block\Entity\Block::load($theme . '_uni_quick_links') && (bool) \Drupal\block\Entity\Block::load($theme . '_uni_stats'), 'quick links and figures blocks placed');

Node::create(['type' => 'page', 'title' => 'Broken image page', 'status' => 1, 'moderation_state' => 'published', 'field_uni_body' => ['value' => '<img src="a.jpg">', 'format' => 'basic_html']])->save();
$sum = uni_accessibility_scan_all();
$ok($sum['scanned'] > 5 && $sum['with_issues'] >= 1, 'whole-site accessibility scan');
$res = \Drupal::service('http_kernel')->handle(Request::create('/llms.txt'));
$ok($res->getStatusCode() === 200 && str_contains((string) $res->getContent(), 'Pay a water bill'), 'llms.txt lists services');

// Demo file: the same file as WordPress.
[$demo, $errors] = \Drupal\uni_core\Demo::parse((string) file_get_contents(\Drupal::service('extension.list.module')->getPath('uni_core') . '/demo/northfield-university.json'));
$ok($errors === [], 'demo file is valid');
$result = \Drupal\uni_core\DemoImport::run($demo);
$ok($result['skipped'] === [] && \Drupal::config('system.site')->get('name') === 'Northfield University', 'demo content created: ' . implode('; ', $result['skipped']));
$apply = Node::load($result['ids']['apply']);
$ok($apply && (int) $apply->get('field_service_department')->target_id === $result['ids']['admissions'], 'demo references resolved');
$ok($apply && $apply->get('path')->alias === '/services/apply', 'demo addresses match WordPress');
$page = Node::load($result['ids']['request-information']);
$ok($page && (int) $page->get('field_page_form')->target_id === $result['ids']['request-information-form'], 'page shows its form');
$res = \Drupal::service('http_kernel')->handle(Request::create('/request-information'));
$ok($res->getStatusCode() === 200 && str_contains((string) $res->getContent(), 'Start term'), 'request-information form shown on the page');
$lookup = json_decode((string) \Drupal::classResolver(\Drupal\uni_core\Controller\PageLookupController::class)->lookup(Request::create('/api/uni/page', 'GET', ['path' => '/request-information']))->getContent(), TRUE);
$ok(($lookup['nid'] ?? 0) === $result['ids']['request-information'] && ($lookup['type'] ?? '') === 'page', 'page lookup API finds a page by its address');
$missing = \Drupal::classResolver(\Drupal\uni_core\Controller\PageLookupController::class)->lookup(Request::create('/api/uni/page', 'GET', ['path' => '/no-such-page']));
$ok($missing->getStatusCode() === 404, 'page lookup API answers 404 for unknown addresses');
$qlApi = json_decode((string) \Drupal::classResolver(\Drupal\uni_departments\Controller\QuickLinksController::class)->links()->getContent(), TRUE);
$ok(($qlApi['links'][1]['label'] ?? '') === 'Request info' && ($qlApi['links'][1]['url'] ?? '') === '/request-information/', 'quick links API serves the demo file list');

// University features on the demo content.
$res = \Drupal::service('http_kernel')->handle(Request::create('/find-a-program', 'GET', ['pf_format' => 'online']));
$html = (string) $res->getContent();
$ok($res->getStatusCode() === 200 && str_contains($html, '1 program') && str_contains($html, 'Data Analytics') && !str_contains($html, '>Nursing<'), 'program finder filters by format');
$ok(str_contains($html, '<label for="pf-interest">'), 'program finder fields are labelled');
$res = \Drupal::service('http_kernel')->handle(Request::create('/find-an-expert'));
$html = (string) $res->getContent();
$ok(str_contains($html, 'Dr. Ana Reyes') && !str_contains($html, 'Dr. Lee Chen'), 'experts lists only faculty available to the media');
$res = \Drupal::service('http_kernel')->handle(Request::create('/consumer-information'));
$html = (string) $res->getContent();
$ok(str_contains($html, 'Annual Security and Fire Safety Report (Clery Act)') && str_contains($html, 'Updated '), 'disclosures hub grouped by requirement');
$cal = (string) \Drupal::service('renderer')->renderInIsolation(uni_calendar_build());
$ok(str_contains($cal, 'Spring break') && str_contains($cal, 'Holiday or break') && str_contains($cal, '<h2>Spring</h2>'), 'academic calendar grouped by term');
$res = \Drupal::service('http_kernel')->handle(Request::create('/academic-calendar/calendar.ics'));
$ok($res->getStatusCode() === 200 && str_contains((string) $res->getContent(), 'SUMMARY:Commencement'), 'academic calendar .ics');
$nav = (string) \Drupal::service('renderer')->renderInIsolation(uni_audiences_nav());
$ok(strpos($nav, 'Future students') !== FALSE && strpos($nav, 'Future students') < strpos($nav, 'Alumni'), 'audience menu in order');
$ok((bool) $etm->getStorage('field_config')->load('node.uni_degree.field_audience') && (bool) $etm->getStorage('field_config')->load('node.page.field_audience'), 'audiences on programs and pages');
$late = Node::create(['type' => 'uni_disclosure', 'title' => 'Old net price', 'status' => 1, 'moderation_state' => 'published', 'field_disclosure_kind' => 'cost_attendance', 'field_disclosure_review_by' => '2026-01-01']);
$late->save();
$ok(in_array((int) $late->id(), array_map('intval', uni_disclosures_overdue('2027-01-01')), TRUE), 'disclosure past its review date is flagged');
$late->delete();

$again = \Drupal\uni_core\DemoImport::run($demo);
$ok($again['ids'] === $result['ids'], 'demo runs again without duplicates');
$ok(\Drupal\uni_core\DemoImport::remove() === count($result['ids']), 'demo content removed');
$portalDemo = \Drupal\uni_core\DemoImport::run(['site' => [], 'items' => [['type' => 'uni_document', 'title' => 'Board packet', 'slug' => 'board-packet', 'fields' => ['members_only' => '1']]]]);
$packet = Node::load($portalDemo['ids']['board-packet'] ?? 0);
$ok($packet && $packet->hasField('field_uni_members_only') && (bool) $packet->get('field_uni_members_only')->value, 'demo file can mark board-portal documents members-only');
\Drupal\uni_core\DemoImport::remove();

// CRM: mapping, payload and https only.
$ok(\Drupal\uni_crm\Crm::mapping("first_name = FirstName\nbad line") === ['first_name' => 'FirstName'], 'CRM mapping');
$ok(\Drupal\uni_crm\Crm::tracking(['utm_source' => 'google', 'utm_campaign' => '<b>']) === ['utm_source' => 'google'], 'CRM tracking whitelist');
$crmForm = Node::create(['type' => 'uni_form', 'title' => 'RFI', 'status' => 1, 'moderation_state' => 'published', 'field_form_spec' => 'text | First name', 'field_form_crm' => 1]);
$crmForm->save();
\Drupal::configFactory()->getEditable('uni_crm.settings')->set('endpoint', 'http://insecure.example.edu')->save();
$ok(uni_crm_send($crmForm, ['first_name' => 'Ana']) === FALSE, 'CRM refuses a non-https endpoint');
\Drupal::configFactory()->getEditable('uni_crm.settings')->set('endpoint', 'https://127.0.0.1:9/in')->save();
\Drupal::state()->set('uni_crm.log', []);
$ok(uni_crm_send($crmForm, ['first_name' => 'Ana']) === FALSE && count(\Drupal::state()->get('uni_crm.log', [])) === 1, 'CRM failure is logged');

// SSO through the web server reads server variables only.
$req = Request::create('/sso/server', 'GET', [], [], [], ['mail' => 'ana@northfield.example.edu', 'HTTP_X_EMAIL' => 'evil@example.com', 'REDIRECT_isMemberOf' => 'faculty;web-editors']);
$ok(\Drupal\uni_sso\Controller\SsoController::serverAttr($req, 'mail') === 'ana@northfield.example.edu', 'server attribute read');
$ok(\Drupal\uni_sso\Controller\SsoController::serverAttr($req, 'HTTP_X_EMAIL') === '', 'HTTP header attribute refused');
$ok(\Drupal\uni_sso\Controller\SsoController::serverAttr($req, 'isMemberOf') === 'faculty;web-editors', 'REDIRECT_ attribute read');

// Admin experience: roles, Field UI, admin theme, interface translation.
$mh = \Drupal::moduleHandler();
foreach (['field_ui', 'views_ui', 'toolbar', 'menu_ui', 'locale'] as $m) {
  $ok($mh->moduleExists($m), "$m is on");
}
$ok(\Drupal::config('system.theme')->get('admin') === 'default_admin', 'admin theme set');
$editor = \Drupal\user\Entity\Role::load('content_editor');
$ok($editor && $editor->hasPermission('create uni_news content') && $editor->hasPermission('edit any uni_news content'), 'content editor can create and edit uni_news');
$ok(\Drupal\user\Entity\Role::load('administrator') !== NULL, 'administrator role exists');
$author = \Drupal\user\Entity\Role::load('uni_author');
$ok($author && $author->hasPermission('create uni_news content') && !$author->hasPermission('edit any uni_news content'), 'department author creates but edits only own uni_news');
$ok(\Drupal::entityTypeManager()->getStorage('image_style')->load('thumbnail') !== NULL, 'image preview style exists');

// Designs: one theme setting picks the look; every design is in designs.css.
$theme_path = \Drupal::service('extension.list.theme')->getPath('uni_base');
$designs_css = (string) file_get_contents(DRUPAL_ROOT . '/' . $theme_path . '/css/designs.css');
foreach (['civic-clear', 'destination', 'institutional', 'business-hub'] as $d) {
  $ok(str_contains($designs_css, '[data-design="' . $d . '"]'), "design $d in designs.css");
}
$ok(in_array((string) \Drupal::config('uni_base.settings')->get('design'), ['civic-clear', 'destination', 'institutional', 'business-hub'], TRUE), 'a design is chosen');
$vars = ['html_attributes' => new \Drupal\Core\Template\Attribute()];

if (!function_exists('uni_base_preprocess_html')) {
  require_once DRUPAL_ROOT . '/' . $theme_path . '/uni_base.theme';
}
uni_base_preprocess_html($vars);
$ok(in_array((string) $vars['html_attributes']['data-design'], ['civic-clear', 'destination', 'institutional', 'business-hub'], TRUE), 'page carries data-design');

// Automatic SEO, alt text drafts and speed.
$ok(\Drupal\uni_media\AltText::fromFilename('city-hall-at-sunset.jpg') === 'City hall at sunset', 'alt draft from a file name');
$ok(\Drupal\uni_media\AltText::fromFilename('IMG_4821.jpg') === '' && \Drupal\uni_media\AltText::fromFilename('PXL_20261220_101530.jpg') === '', 'no alt draft from camera names');
$ok(mb_strlen(\Drupal\uni_seo\AutoMeta::clip(str_repeat('word ', 60))) <= 155, 'descriptions are cut at 155 characters');
$perf = \Drupal::config('system.performance');
$ok($perf->get('css.preprocess') && $perf->get('js.preprocess') && (int) $perf->get('cache.page.max_age') > 0, 'aggregation and page cache on');
$ok(\Drupal::moduleHandler()->moduleExists('page_cache') && \Drupal::moduleHandler()->moduleExists('big_pipe'), 'page cache and BigPipe on');
foreach (\Drupal::entityTypeManager()->getStorage('image_style')->loadMultiple() as $style) {
  $webp = FALSE;
  foreach ($style->getEffects() as $effect) {
    $webp = $webp || $effect->getPluginId() === 'image_convert';
  }
  $ok($webp, 'image style ' . $style->id() . ' saves WebP');
}
if (\Drupal\uni_seo\ShareImage::supported()) {
  $share = \Drupal\uni_seo\ShareImage::url('Budget hearing on February 12', 'Meeting');
  $real = \Drupal::service('file_system')->realpath('public://uni-share/' . basename(parse_url($share, PHP_URL_PATH)));
  $size = $real ? getimagesize($real) : [0, 0];
  $ok($size[0] === 1200 && $size[1] === 630, 'share image is 1200 by 630');
}
$sitemap = (new \Drupal\uni_seo\Controller\SitemapController())->build();
$ok(str_contains((string) $sitemap->getContent(), '<urlset'), 'sitemap.xml builds');

echo "$checks checks, $failures failures\n";
if ($failures) {
  throw new \RuntimeException("$failures smoke check(s) failed.");
}
