<?php

declare(strict_types=1);

namespace Drupal\uni_forms\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\uni_forms\Processor;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * GET /api/uni/forms/{node}: the form's fields. POST: {"values": {...}} submits,
 * as JSON or as multipart/form-data with "values" as JSON text and files named "file_<field>".
 */
final class ApiController extends ControllerBase {

  public function handle(NodeInterface $node, Request $request): JsonResponse {
    if ($node->bundle() !== 'uni_form') {
      return new JsonResponse(['ok' => FALSE, 'errors' => ['form' => 'not_found']], 404);
    }
    if ($request->getMethod() !== 'POST') {
      return new JsonResponse([
        'id' => (int) $node->id(),
        'title' => $node->label(),
        'intro' => trim(strip_tags((string) ($node->hasField('field_uni_summary') ? $node->get('field_uni_summary')->value : ''))),
        'fields' => Processor::fields($node),
        'full' => Processor::isFull($node),
      ]);
    }
    $flood = \Drupal::flood();
    if (!$flood->isAllowed('uni_forms.api', 20, 3600)) {
      return new JsonResponse(['ok' => FALSE, 'errors' => ['form' => 'too_many']], 429);
    }
    $flood->register('uni_forms.api', 3600);
    $multipart = str_starts_with((string) $request->headers->get('Content-Type'), 'multipart/form-data');
    $data = $multipart ? $request->request->all() : json_decode((string) $request->getContent(), TRUE);
    $data = is_array($data) ? $data : [];
    if (is_string($data['values'] ?? NULL)) {
      $data['values'] = json_decode($data['values'], TRUE);
    }
    if (trim((string) ($data['website'] ?? '')) !== '') {
      return new JsonResponse(['ok' => TRUE, 'errors' => []], 201);
    }
    $files = [];
    foreach ($request->files->all() as $key => $file) {
      if ($file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile && str_starts_with((string) $key, 'file_')) {
        $files[substr((string) $key, 5)] = ['name' => $file->getClientOriginalName(), 'size' => (int) $file->getSize(), 'error' => $file->getError(), 'tmp_name' => $file->getPathname()];
      }
    }
    $result = Processor::process($node, is_array($data['values'] ?? NULL) ? $data['values'] : [], $files, (int) ($data['context'] ?? 0));
    return new JsonResponse(['ok' => $result['ok'], 'errors' => $result['errors'], 'message' => $result['message'], 'ref' => $result['ref']], $result['ok'] ? 201 : 422);
  }

  /**
   * GET /api/uni/requests/{ref}: status of a tracked request, without personal answers.
   */
  public function status(string $ref): JsonResponse {
    $flood = \Drupal::flood();
    if (!$flood->isAllowed('uni_forms.status', 60, 3600)) {
      return new JsonResponse(['message' => 'too_many'], 429);
    }
    $flood->register('uni_forms.status', 3600);
    $s = Processor::status($ref);
    return $s ? new JsonResponse($s) : new JsonResponse(['message' => 'not_found'], 404);
  }

}
